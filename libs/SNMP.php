<?php

declare(strict_types=1);

/**
 * Auswertung von SNMP-Traps und -Informs (SNMPv1, v2c, v3 mit USM), ohne Symcon-Abhängigkeit.
 *
 * Grundlagen: RFC 1157 (v1), RFC 3416 (PDUs), RFC 3584 (Umsetzung v1-Trap → snmpTrapOID),
 * RFC 3414 (USM: Schlüsselableitung, HMAC-MD5/SHA, DES), RFC 7860 (HMAC-SHA-2), RFC 3826 (AES-128),
 * draft-blumenthal-aes-usm-04 (AES-192/256, Schlüsselverlängerung wie net-snmp „AES192/AES256“),
 * draft-reeder-snmpv3-usm-3desede-00 (Schlüsselverlängerung wie Cisco bzw. net-snmp „AES192C/AES256C“).
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\SNMP;

/**
 * Fehler beim Auswerten eines Pakets (Text englisch, nur für Debug).
 */
class ParseException extends \RuntimeException
{
}

/**
 * Kodierung nach ASN.1 BER (nur was SNMP braucht).
 */
class BER
{
    public const Integer = 0x02;
    public const OctetString = 0x04;
    public const Null = 0x05;
    public const ObjectIdentifier = 0x06;
    public const Sequence = 0x30;
    public const IpAddress = 0x40;
    public const Counter32 = 0x41;
    public const Gauge32 = 0x42;
    public const TimeTicks = 0x43;
    public const Opaque = 0x44;
    public const Counter64 = 0x46;
    public const NoSuchObject = 0x80;
    public const NoSuchInstance = 0x81;
    public const EndOfMibView = 0x82;

    /**
     * Liest ein Element (Tag, Länge, Inhalt) ab $Pos.
     *
     * @return array{0: int, 1: string, 2: int} Tag, Inhalt, Position des Inhalts in $Data
     */
    public static function Read(string $Data, int &$Pos): array
    {
        $Length = strlen($Data);
        if ($Pos + 2 > $Length) {
            throw new ParseException('truncated element');
        }
        $Tag = ord($Data[$Pos++]);
        $Size = ord($Data[$Pos++]);
        if ($Size & 0x80) {
            $Bytes = $Size & 0x7F;
            if (($Bytes === 0) || ($Bytes > 4) || ($Pos + $Bytes > $Length)) {
                throw new ParseException('invalid length');
            }
            $Size = 0;
            for ($i = 0; $i < $Bytes; $i++) {
                $Size = ($Size << 8) | ord($Data[$Pos++]);
            }
        }
        if ($Pos + $Size > $Length) {
            throw new ParseException('truncated content');
        }
        $Start = $Pos;
        $Pos += $Size;
        return [$Tag, substr($Data, $Start, $Size), $Start];
    }

    /**
     * Alle Elemente eines zusammengesetzten Inhalts.
     *
     * @return array<int, array{0: int, 1: string, 2: int}>
     */
    public static function Children(string $Content): array
    {
        $Result = [];
        $Pos = 0;
        while ($Pos < strlen($Content)) {
            $Result[] = self::Read($Content, $Pos);
        }
        return $Result;
    }

    /**
     * Liest ein Element mit erwartetem Tag.
     */
    public static function Expect(array $Element, int $Tag, string $Name): string
    {
        if ($Element[0] !== $Tag) {
            throw new ParseException(sprintf('%s: tag 0x%02X, expected 0x%02X', $Name, $Element[0], $Tag));
        }
        return $Element[1];
    }

    /**
     * INTEGER (Zweierkomplement).
     */
    public static function Int(string $Content): int
    {
        if (($Content === '') || (strlen($Content) > 8)) {
            throw new ParseException('invalid integer');
        }
        $Value = (ord($Content[0]) & 0x80) ? -1 : 0;
        foreach (str_split($Content) as $Byte) {
            $Value = ($Value << 8) | ord($Byte);
        }
        return $Value;
    }

    /**
     * Vorzeichenlose Zahl (Counter, Gauge, TimeTicks, Counter64). Größer als PHP_INT_MAX als Text.
     */
    public static function UInt(string $Content): int|string
    {
        $Content = ltrim($Content, "\x00");
        if (strlen($Content) < 8) {
            $Value = 0;
            foreach (str_split($Content) as $Byte) {
                $Value = ($Value << 8) | ord($Byte);
            }
            return $Value;
        }
        // Dezimal per Hand, damit weder GMP noch BCMath nötig sind.
        $Digits = '0';
        foreach (str_split($Content) as $Byte) {
            $Carry = ord($Byte);
            $Result = '';
            for ($i = strlen($Digits) - 1; $i >= 0; $i--) {
                $Sum = ((int) $Digits[$i]) * 256 + $Carry;
                $Result = ($Sum % 10) . $Result;
                $Carry = intdiv($Sum, 10);
            }
            while ($Carry > 0) {
                $Result = ($Carry % 10) . $Result;
                $Carry = intdiv($Carry, 10);
            }
            $Digits = ltrim($Result, '0') ?: '0';
        }
        return (strlen($Digits) < 19) ? (int) $Digits : $Digits;
    }

    /**
     * OBJECT IDENTIFIER als Punktschreibweise.
     */
    public static function OID(string $Content): string
    {
        if ($Content === '') {
            throw new ParseException('empty oid');
        }
        $Parts = [];
        $Value = 0;
        foreach (str_split($Content) as $Index => $Char) {
            $Byte = ord($Char);
            $Value = ($Value << 7) | ($Byte & 0x7F);
            if ($Byte & 0x80) {
                continue;
            }
            if (count($Parts) === 0) {
                // Erstes Byte: X * 40 + Y
                $First = min(intdiv($Value, 40), 2);
                $Parts[] = $First;
                $Parts[] = $Value - $First * 40;
            } else {
                $Parts[] = $Value;
            }
            $Value = 0;
        }
        return implode('.', $Parts);
    }

    /**
     * Element kodieren.
     */
    public static function Encode(int $Tag, string $Content): string
    {
        $Length = strlen($Content);
        if ($Length < 0x80) {
            return chr($Tag) . chr($Length) . $Content;
        }
        $Bytes = ltrim(pack('N', $Length), "\x00");
        return chr($Tag) . chr(0x80 | strlen($Bytes)) . $Bytes . $Content;
    }

    /**
     * INTEGER kodieren.
     */
    public static function EncodeInt(int $Value): string
    {
        $Bytes = pack('J', $Value);
        // Führende Bytes entfernen, solange das Vorzeichen erhalten bleibt.
        while ((strlen($Bytes) > 1) && ((($Bytes[0] === "\x00") && (ord($Bytes[1]) < 0x80)) || (($Bytes[0] === "\xFF") && (ord($Bytes[1]) >= 0x80)))) {
            $Bytes = substr($Bytes, 1);
        }
        return self::Encode(self::Integer, $Bytes);
    }
}

/**
 * Typen der PDU.
 */
class PDUType
{
    public const Response = 0xA2;
    public const TrapV1 = 0xA4;
    public const InformRequest = 0xA6;
    public const TrapV2 = 0xA7;
    public const Report = 0xA8;

    /** Namen für Debug und Datenfluss */
    public const Names = [self::Response => 'Response', self::TrapV1 => 'Trap', self::InformRequest => 'Inform', self::TrapV2 => 'Trap', self::Report => 'Report'];
}

/**
 * Bekannte OIDs.
 */
class OID
{
    /** sysUpTime.0 */
    public const SysUpTime = '1.3.6.1.2.1.1.3.0';
    /** snmpTrapOID.0 */
    public const SnmpTrapOID = '1.3.6.1.6.3.1.1.4.1.0';
    /** snmpTrapEnterprise.0 */
    public const SnmpTrapEnterprise = '1.3.6.1.6.3.1.1.4.3.0';
    /** snmpTraps (generische Traps v1: coldStart = .1 … enterpriseSpecific) */
    public const SnmpTraps = '1.3.6.1.6.3.1.1.5';
}

/**
 * Ein Wert einer Variablenbindung.
 */
class Value
{
    /** Namen der Typen */
    public const Types = [
        BER::Integer          => 'Integer',
        BER::OctetString      => 'OctetString',
        BER::Null             => 'Null',
        BER::ObjectIdentifier => 'ObjectIdentifier',
        BER::IpAddress        => 'IpAddress',
        BER::Counter32        => 'Counter32',
        BER::Gauge32          => 'Gauge32',
        BER::TimeTicks        => 'TimeTicks',
        BER::Opaque           => 'Opaque',
        BER::Counter64        => 'Counter64',
        BER::NoSuchObject     => 'NoSuchObject',
        BER::NoSuchInstance   => 'NoSuchInstance',
        BER::EndOfMibView     => 'EndOfMibView'
    ];

    /**
     * Wandelt einen BER-Wert in Typ und Wert. Texte bleiben Text, Binärdaten werden zu 0x…-Hex.
     *
     * @return array{Type: string, Value: int|string}
     */
    public static function Decode(int $Tag, string $Content): array
    {
        $Type = self::Types[$Tag] ?? sprintf('0x%02X', $Tag);
        $Value = match ($Tag) {
            BER::Integer                                                         => BER::Int($Content),
            BER::OctetString                                                     => self::Octets($Content),
            BER::ObjectIdentifier                                                => BER::OID($Content),
            BER::IpAddress                                                       => (strlen($Content) === 4) ? (string) inet_ntop($Content) : '0x' . strtoupper(bin2hex($Content)),
            BER::Counter32, BER::Gauge32, BER::TimeTicks, BER::Counter64         => BER::UInt($Content),
            BER::Null, BER::NoSuchObject, BER::NoSuchInstance, BER::EndOfMibView => '',
            default                                                              => '0x' . strtoupper(bin2hex($Content))
        };
        return ['Type' => $Type, 'Value' => $Value];
    }

    /**
     * OCTET STRING: lesbarer Text bleibt Text, sonst 0x…-Hex (z.B. MAC-Adressen).
     */
    public static function Octets(string $Content): string
    {
        if (mb_check_encoding($Content, 'UTF-8') && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $Content)) {
            return $Content;
        }
        return '0x' . strtoupper(bin2hex($Content));
    }
}

/**
 * Ein ausgewerteter Trap bzw. Inform.
 */
class Trap
{
    /** @var string Version: 1, 2c oder 3 */
    public string $Version = '';
    /** @var string Community (v1/v2c) */
    public string $Community = '';
    /** @var string Benutzer (v3) */
    public string $User = '';
    /** @var string Sicherheitsstufe (v3): noAuthNoPriv, authNoPriv, authPriv */
    public string $SecurityLevel = '';
    /** @var string Engine-ID des Absenders (v3, Hex) */
    public string $EngineID = '';
    /** @var int Typ der PDU, siehe PDUType */
    public int $PDUType = 0;
    /** @var int Request-ID (v2c/v3) */
    public int $RequestID = 0;
    /** @var string OID des Traps (bei v1 nach RFC 3584 umgesetzt) */
    public string $TrapOID = '';
    /** @var int Laufzeit des Absenders in Hundertstelsekunden (sysUpTime) */
    public int $Uptime = 0;
    /** @var string Enterprise (v1) */
    public string $Enterprise = '';
    /** @var string Agent-Adresse (v1) */
    public string $AgentAddress = '';
    /** @var int Generic Trap (v1), -1 bei v2c/v3 */
    public int $GenericTrap = -1;
    /** @var int Specific Trap (v1), -1 bei v2c/v3 */
    public int $SpecificTrap = -1;
    /** @var array<int, array{OID: string, Type: string, Value: int|string}> Variablenbindungen ohne sysUpTime und snmpTrapOID */
    public array $Variables = [];
    /** @var string Variablenbindungen roh (für die Antwort auf einen Inform) */
    public string $RawVarBinds = '';

    /**
     * Felder für den Datenfluss.
     */
    public function ToArray(): array
    {
        return [
            'Version'       => $this->Version,
            'User'          => $this->User,
            'SecurityLevel' => $this->SecurityLevel,
            'PDU'           => PDUType::Names[$this->PDUType] ?? '',
            'TrapOID'       => $this->TrapOID,
            'Uptime'        => $this->Uptime,
            'Enterprise'    => $this->Enterprise,
            'AgentAddress'  => $this->AgentAddress,
            'GenericTrap'   => $this->GenericTrap,
            'SpecificTrap'  => $this->SpecificTrap,
            'Variables'     => $this->Variables
        ];
    }
}

/**
 * Ein SNMPv3-Benutzer.
 */
class User
{
    /** Hash-Verfahren: Name => [PHP-Algorithmus, Länge der Prüfsumme im Paket] */
    public const AuthProtocols = [
        'MD5'    => ['md5', 12],
        'SHA'    => ['sha1', 12],
        'SHA224' => ['sha224', 16],
        'SHA256' => ['sha256', 24],
        'SHA384' => ['sha384', 32],
        'SHA512' => ['sha512', 48]
    ];
    /** Verschlüsselung: Name => [Schlüssellänge, Verfahren, Schlüsselverlängerung] */
    public const PrivProtocols = [
        'DES'     => [8, 'des', ''],
        'AES'     => [16, 'aes', ''],
        'AES192'  => [24, 'aes', 'blumenthal'],
        'AES256'  => [32, 'aes', 'blumenthal'],
        'AES192C' => [24, 'aes', 'reeder'],
        'AES256C' => [32, 'aes', 'reeder']
    ];

    /**
     * @param string $Name Benutzername
     * @param string $AuthProtocol '' = keine, sonst Schlüssel aus AuthProtocols
     * @param string $AuthPassword Passwort für die Authentifizierung
     * @param string $PrivProtocol '' = keine, sonst Schlüssel aus PrivProtocols
     * @param string $PrivPassword Passwort für die Verschlüsselung
     */
    public function __construct(
        public string $Name,
        public string $AuthProtocol = '',
        public string $AuthPassword = '',
        public string $PrivProtocol = '',
        public string $PrivPassword = ''
    ) {
    }
}

/**
 * User-based Security Model (RFC 3414) für empfangene Nachrichten.
 */
class USM
{
    /** @var array<string, string> Zwischenspeicher der Schlüssel (Ableitung braucht 1 MB Hash je Passwort) */
    private static array $Keys = [];

    /**
     * Schlüssel aus Passwort (RFC 3414 A.2.1): Hash über 1 048 576 Byte des wiederholten Passworts.
     */
    public static function PasswordToKey(string $Password, string $Algo): string
    {
        if ($Password === '') {
            throw new ParseException('empty password');
        }
        $Context = hash_init($Algo);
        $Block = str_repeat($Password, intdiv(64, strlen($Password)) + 2);
        $Done = 0;
        while ($Done < 1048576) {
            $Offset = $Done % strlen($Password);
            $Chunk = substr($Block, $Offset, 64);
            hash_update($Context, $Chunk);
            $Done += 64;
        }
        return hash_final($Context, true);
    }

    /**
     * Lokalisierter Schlüssel (RFC 3414 A.2.1): H(Ku || engineID || Ku).
     */
    public static function LocalizeKey(string $Key, string $EngineID, string $Algo): string
    {
        return hash($Algo, $Key . $EngineID . $Key, true);
    }

    /**
     * Lokalisierter Schlüssel mit Zwischenspeicher.
     */
    public static function LocalizedKey(string $Password, string $EngineID, string $Algo): string
    {
        $Cache = hash('sha256', $Algo . "\0" . $EngineID . "\0" . $Password);
        if (!isset(self::$Keys[$Cache])) {
            if (count(self::$Keys) > 200) {
                self::$Keys = [];
            }
            self::$Keys[$Cache] = self::LocalizeKey(self::PasswordToKey($Password, $Algo), $EngineID, $Algo);
        }
        return self::$Keys[$Cache];
    }

    /**
     * Verlängert einen lokalisierten Schlüssel (Blumenthal, wie net-snmp AES192/AES256): Kul || H(Kul) …
     */
    public static function ExtendKey(string $Key, int $Length, string $Algo): string
    {
        while (strlen($Key) < $Length) {
            $Key .= hash($Algo, $Key, true);
        }
        return substr($Key, 0, $Length);
    }

    /**
     * Verlängert einen lokalisierten Schlüssel nach Reeder (wie Cisco, net-snmp AES192C/AES256C):
     * der zuletzt angehängte Teil wird als Passwort erneut abgeleitet und lokalisiert.
     */
    public static function ExtendKeyReeder(string $Key, int $Length, string $Algo, string $EngineID): string
    {
        $Last = $Key;
        while (strlen($Key) < $Length) {
            $Last = self::LocalizeKey(self::PasswordToKey($Last, $Algo), $EngineID, $Algo);
            $Key .= $Last;
        }
        return substr($Key, 0, $Length);
    }

    /**
     * Entschlüsselt die Scoped PDU.
     *
     * @param string $Key Lokalisierter Schlüssel der Verschlüsselung
     */
    public static function Decrypt(string $Protocol, string $Key, string $Algo, string $Data, string $PrivParams, int $Boots, int $Time, string $EngineID = ''): string
    {
        [$KeyLength, $Cipher, $Extension] = User::PrivProtocols[$Protocol];
        if (strlen($PrivParams) !== 8) {
            throw new ParseException('invalid privacy parameters');
        }
        if ($Cipher === 'des') {
            // DES (RFC 3414 8.1.1): Schlüssel = erste 8 Byte, Vor-IV = Byte 9–16, IV = Vor-IV XOR Salt.
            // OpenSSL 3 hat DES nur im Legacy-Provider; 3DES mit dreimal demselben Schlüssel ist DES.
            if ((strlen($Data) % 8) !== 0) {
                throw new ParseException('invalid DES ciphertext length');
            }
            $DESKey = substr($Key, 0, 8);
            $IV = substr($Key, 8, 8) ^ $PrivParams;
            $Plain = openssl_decrypt($Data, 'des-ede3-cbc', $DESKey . $DESKey . $DESKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $IV);
        } else {
            // AES-CFB (RFC 3826 3.1.2.1): IV = engineBoots || engineTime || Salt.
            $AESKey = ($Extension === 'reeder') ? self::ExtendKeyReeder($Key, $KeyLength, $Algo, $EngineID) : self::ExtendKey($Key, $KeyLength, $Algo);
            $IV = pack('N', $Boots) . pack('N', $Time) . $PrivParams;
            $Plain = openssl_decrypt($Data, 'aes-' . ($KeyLength * 8) . '-cfb', $AESKey, OPENSSL_RAW_DATA, $IV);
        }
        if ($Plain === false) {
            throw new ParseException('decryption failed');
        }
        return $Plain;
    }
}

/**
 * Wertet ein empfangenes SNMP-Paket aus.
 */
class Parser
{
    /**
     * @param string $Data UDP-Paket
     * @param User[] $Users Bekannte SNMPv3-Benutzer, Schlüssel = Benutzername
     * @throws ParseException bei ungültigen, unbekannten oder nicht authentifizierten Paketen
     */
    public static function Parse(string $Data, array $Users = []): Trap
    {
        $Pos = 0;
        $Message = BER::Read($Data, $Pos);
        BER::Expect($Message, BER::Sequence, 'message');
        $Parts = BER::Children($Message[1]);
        if (count($Parts) < 3) {
            throw new ParseException('incomplete message');
        }
        $Version = BER::Int(BER::Expect($Parts[0], BER::Integer, 'version'));
        $Trap = new Trap();
        switch ($Version) {
            case 0:
            case 1:
                $Trap->Version = ($Version === 0) ? '1' : '2c';
                $Trap->Community = BER::Expect($Parts[1], BER::OctetString, 'community');
                self::ParsePDU($Parts[2], $Trap);
                break;
            case 3:
                $Trap->Version = '3';
                self::ParseV3($Data, $Message[2], $Parts, $Users, $Trap);
                break;
            default:
                throw new ParseException('unsupported version ' . $Version);
        }
        return $Trap;
    }

    /**
     * Antwort auf einen Inform (v1/v2c): Response-PDU mit derselben Request-ID und denselben Variablenbindungen.
     */
    public static function BuildInformResponse(Trap $Trap): string
    {
        $PDU = BER::EncodeInt($Trap->RequestID) . BER::EncodeInt(0) . BER::EncodeInt(0) . $Trap->RawVarBinds;
        $Version = ($Trap->Version === '1') ? 0 : 1;
        return BER::Encode(BER::Sequence, BER::EncodeInt($Version) . BER::Encode(BER::OctetString, $Trap->Community) . BER::Encode(PDUType::Response, $PDU));
    }

    /**
     * SNMPv3: Kopfdaten, USM-Parameter, Authentifizierung, Entschlüsselung.
     *
     * @param int $Offset Position des Inhalts der äußeren SEQUENCE in $Data
     */
    private static function ParseV3(string $Data, int $Offset, array $Parts, array $Users, Trap $Trap): void
    {
        if (count($Parts) < 4) {
            throw new ParseException('incomplete v3 message');
        }
        $Global = BER::Children(BER::Expect($Parts[1], BER::Sequence, 'msgGlobalData'));
        if (count($Global) < 4) {
            throw new ParseException('incomplete msgGlobalData');
        }
        $Flags = ord(BER::Expect($Global[2], BER::OctetString, 'msgFlags') ?: "\x00");
        if (BER::Int(BER::Expect($Global[3], BER::Integer, 'msgSecurityModel')) !== 3) {
            throw new ParseException('unsupported security model');
        }
        $Auth = ($Flags & 0x01) !== 0;
        $Priv = ($Flags & 0x02) !== 0;
        $Trap->SecurityLevel = $Priv ? 'authPriv' : ($Auth ? 'authNoPriv' : 'noAuthNoPriv');

        $SecurityContent = BER::Expect($Parts[2], BER::OctetString, 'msgSecurityParameters');
        $Pos = 0;
        $Security = BER::Read($SecurityContent, $Pos);
        $USM = BER::Children(BER::Expect($Security, BER::Sequence, 'UsmSecurityParameters'));
        if (count($USM) < 6) {
            throw new ParseException('incomplete UsmSecurityParameters');
        }
        $EngineID = BER::Expect($USM[0], BER::OctetString, 'engineID');
        $Boots = BER::Int(BER::Expect($USM[1], BER::Integer, 'engineBoots'));
        $Time = BER::Int(BER::Expect($USM[2], BER::Integer, 'engineTime'));
        $Trap->User = BER::Expect($USM[3], BER::OctetString, 'userName');
        $AuthParams = BER::Expect($USM[4], BER::OctetString, 'authParameters');
        $PrivParams = BER::Expect($USM[5], BER::OctetString, 'privParameters');
        $Trap->EngineID = strtoupper(bin2hex($EngineID));

        $User = $Users[$Trap->User] ?? null;
        if ($User === null) {
            throw new ParseException('unknown user ' . $Trap->User);
        }
        if ($Auth !== ($User->AuthProtocol !== '') || ($Priv && ($User->PrivProtocol === ''))) {
            throw new ParseException('security level does not match user ' . $Trap->User);
        }
        $Algo = '';
        if ($Auth) {
            [$Algo, $MacLength] = User::AuthProtocols[$User->AuthProtocol];
            if (strlen($AuthParams) !== $MacLength) {
                throw new ParseException('invalid authentication parameters');
            }
            // Position der Prüfsumme im Paket: Inhalt der äußeren SEQUENCE → msgSecurityParameters → authParameters.
            $AuthOffset = $Offset + $Parts[2][2] + $Security[2] + $USM[4][2];
            $Zeroed = substr_replace($Data, str_repeat("\x00", $MacLength), $AuthOffset, $MacLength);
            $Key = USM::LocalizedKey($User->AuthPassword, $EngineID, $Algo);
            if (!hash_equals(substr(hash_hmac($Algo, $Zeroed, $Key, true), 0, $MacLength), $AuthParams)) {
                throw new ParseException('authentication failed for user ' . $Trap->User);
            }
        }
        if ($Priv) {
            $Encrypted = BER::Expect($Parts[3], BER::OctetString, 'encryptedPDU');
            $PrivKey = USM::LocalizedKey($User->PrivPassword, $EngineID, $Algo);
            $Plain = USM::Decrypt($User->PrivProtocol, $PrivKey, $Algo, $Encrypted, $PrivParams, $Boots, $Time, $EngineID);
            $Pos = 0;
            $Scoped = BER::Read($Plain, $Pos);
        } else {
            $Scoped = $Parts[3];
        }
        $ScopedParts = BER::Children(BER::Expect($Scoped, BER::Sequence, 'ScopedPDU'));
        if (count($ScopedParts) < 3) {
            throw new ParseException('incomplete ScopedPDU');
        }
        self::ParsePDU($ScopedParts[2], $Trap);
    }

    /**
     * Trap-PDU (v1), Trap-/Inform-PDU (v2c/v3).
     */
    private static function ParsePDU(array $PDU, Trap $Trap): void
    {
        $Trap->PDUType = $PDU[0];
        $Fields = BER::Children($PDU[1]);
        if ($PDU[0] === PDUType::TrapV1) {
            if (count($Fields) < 6) {
                throw new ParseException('incomplete v1 trap');
            }
            $Trap->Enterprise = BER::OID(BER::Expect($Fields[0], BER::ObjectIdentifier, 'enterprise'));
            $Address = BER::Expect($Fields[1], BER::IpAddress, 'agent-addr');
            $Trap->AgentAddress = (strlen($Address) === 4) ? (string) inet_ntop($Address) : '';
            $Trap->GenericTrap = BER::Int(BER::Expect($Fields[2], BER::Integer, 'generic-trap'));
            $Trap->SpecificTrap = BER::Int(BER::Expect($Fields[3], BER::Integer, 'specific-trap'));
            $Trap->Uptime = (int) BER::UInt(BER::Expect($Fields[4], BER::TimeTicks, 'time-stamp'));
            // RFC 3584 3.1: generische Traps auf snmpTraps.(n+1), enterpriseSpecific auf enterprise.0.specific.
            $Trap->TrapOID = ($Trap->GenericTrap === 6)
                ? $Trap->Enterprise . '.0.' . $Trap->SpecificTrap
                : OID::SnmpTraps . '.' . ($Trap->GenericTrap + 1);
            $Trap->Variables = self::ParseVarBinds($Fields[5]);
            return;
        }
        if (!in_array($PDU[0], [PDUType::TrapV2, PDUType::InformRequest], true)) {
            throw new ParseException(sprintf('unsupported pdu 0x%02X', $PDU[0]));
        }
        if (count($Fields) < 4) {
            throw new ParseException('incomplete pdu');
        }
        $Trap->RequestID = BER::Int(BER::Expect($Fields[0], BER::Integer, 'request-id'));
        $Trap->RawVarBinds = BER::Encode($Fields[3][0], $Fields[3][1]);
        foreach (self::ParseVarBinds($Fields[3]) as $VarBind) {
            if ($VarBind['OID'] === OID::SysUpTime) {
                $Trap->Uptime = (int) $VarBind['Value'];
            } elseif ($VarBind['OID'] === OID::SnmpTrapOID) {
                $Trap->TrapOID = (string) $VarBind['Value'];
            } else {
                $Trap->Variables[] = $VarBind;
            }
        }
    }

    /**
     * Variablenbindungen.
     *
     * @return array<int, array{OID: string, Type: string, Value: int|string}>
     */
    private static function ParseVarBinds(array $List): array
    {
        $Result = [];
        foreach (BER::Children(BER::Expect($List, BER::Sequence, 'variable-bindings')) as $VarBind) {
            $Pair = BER::Children(BER::Expect($VarBind, BER::Sequence, 'VarBind'));
            if (count($Pair) < 2) {
                throw new ParseException('incomplete VarBind');
            }
            $Result[] = ['OID' => BER::OID(BER::Expect($Pair[0], BER::ObjectIdentifier, 'name'))] + Value::Decode($Pair[1][0], $Pair[1][1]);
        }
        return $Result;
    }
}
