<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/SNMP.php';

use NetworkToolkit\SNMP\BER;
use NetworkToolkit\SNMP\ParseException;
use NetworkToolkit\SNMP\Parser;
use NetworkToolkit\SNMP\PDUType;
use NetworkToolkit\SNMP\User;
use NetworkToolkit\SNMP\USM;
use PHPUnit\Framework\TestCase;

/**
 * Tests der SNMP-Auswertung.
 *
 * Testvektoren: RFC 3414 Anhang A.3 (Schlüsselableitung) und Pakete, die net-snmp 5.9.4 (snmptrap) erzeugt hat,
 * siehe tests/fixtures/snmp_traps.sh. Passwörter: authpass123 / privpass123, Engine-ID 0x8000000001020304.
 */
class SNMPParserTest extends TestCase
{
    private const Variables = [
        ['OID' => '1.3.6.1.2.1.2.2.1.1.2', 'Type' => 'Integer', 'Value' => 2],
        ['OID' => '1.3.6.1.2.1.2.2.1.2.2', 'Type' => 'OctetString', 'Value' => 'eth1'],
        ['OID' => '1.3.6.1.2.1.2.2.1.8.2', 'Type' => 'Integer', 'Value' => 2]
    ];

    // --- Schlüsselableitung (RFC 3414 A.3) ---

    public function testPasswordToKeyRfc3414(): void
    {
        $Engine = hex2bin('000000000000000000000002');
        $this->assertSame('9faf3283884e92834ebc9847d8edd963', bin2hex(USM::PasswordToKey('maplesyrup', 'md5')));
        $this->assertSame('526f5eed9fcce26f8964c2930787d82b', bin2hex(USM::LocalizeKey(USM::PasswordToKey('maplesyrup', 'md5'), $Engine, 'md5')));
        $this->assertSame('9fb5cc0381497b3793528939ff788d5d79145211', bin2hex(USM::PasswordToKey('maplesyrup', 'sha1')));
        $this->assertSame('6695febc9288e36282235fc7151f128497b38f3f', bin2hex(USM::LocalizeKey(USM::PasswordToKey('maplesyrup', 'sha1'), $Engine, 'sha1')));
    }

    // --- net-snmp-Pakete ---

    public function testV1EnterpriseSpecific(): void
    {
        $Trap = Parser::Parse($this->Packet('v1'));
        $this->assertSame('1', $Trap->Version);
        $this->assertSame('public', $Trap->Community);
        $this->assertSame(PDUType::TrapV1, $Trap->PDUType);
        $this->assertSame('1.3.6.1.4.1.8072.2.3', $Trap->Enterprise);
        $this->assertSame('192.0.2.1', $Trap->AgentAddress);
        $this->assertSame(6, $Trap->GenericTrap);
        $this->assertSame(17, $Trap->SpecificTrap);
        // RFC 3584 3.1: enterprise.0.specific
        $this->assertSame('1.3.6.1.4.1.8072.2.3.0.17', $Trap->TrapOID);
        $this->assertSame(1234, $Trap->Uptime);
        $this->assertSame([['OID' => '1.3.6.1.2.1.1.5.0', 'Type' => 'OctetString', 'Value' => 'test v1']], $Trap->Variables);
    }

    public function testV1Generic(): void
    {
        $Trap = Parser::Parse($this->Packet('v1cold'));
        // coldStart (0) → snmpTraps.1
        $this->assertSame('1.3.6.1.6.3.1.1.5.1', $Trap->TrapOID);
        $this->assertSame(55, $Trap->Uptime);
    }

    public function testV2c(): void
    {
        $Trap = Parser::Parse($this->Packet('v2c'));
        $this->assertSame('2c', $Trap->Version);
        $this->assertSame('public', $Trap->Community);
        $this->assertSame(PDUType::TrapV2, $Trap->PDUType);
        $this->assertSame('1.3.6.1.6.3.1.1.5.3', $Trap->TrapOID);
        $this->assertSame(4711, $Trap->Uptime);
        $this->assertSame(self::Variables, $Trap->Variables);
    }

    public static function V3Provider(): array
    {
        return [
            'noAuthNoPriv'   => ['v3none', 'noauth', '', '', 'noAuthNoPriv'],
            'MD5'            => ['v3md5', 'usermd5', 'MD5', '', 'authNoPriv'],
            'SHA'            => ['v3sha', 'usersha', 'SHA', '', 'authNoPriv'],
            'SHA-256'        => ['v3sha256', 'usersha256', 'SHA256', '', 'authNoPriv'],
            'SHA-512'        => ['v3sha512', 'usersha512', 'SHA512', '', 'authNoPriv'],
            'SHA DES'        => ['v3shades', 'usershades', 'SHA', 'DES', 'authPriv'],
            'MD5 DES'        => ['v3md5des', 'usermd5des', 'MD5', 'DES', 'authPriv'],
            'SHA AES'        => ['v3shaaes', 'usershaaes', 'SHA', 'AES', 'authPriv'],
            'SHA AES192'     => ['v3shaaes192', 'usershaaes192', 'SHA', 'AES192', 'authPriv'],
            'SHA AES256'     => ['v3shaaes256', 'usershaaes256', 'SHA', 'AES256', 'authPriv'],
            'SHA-256 AES256' => ['v3sha256aes256', 'usersha256aes256', 'SHA256', 'AES256', 'authPriv'],
            'SHA AES256C'    => ['v3shaaes256c', 'usershaaes256c', 'SHA', 'AES256C', 'authPriv']
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('V3Provider')]
    public function testV3(string $Packet, string $Name, string $Auth, string $Priv, string $Level): void
    {
        $Users = [$Name => new User($Name, $Auth, $Auth ? 'authpass123' : '', $Priv, $Priv ? 'privpass123' : '')];
        $Trap = Parser::Parse($this->Packet($Packet), $Users);
        $this->assertSame('3', $Trap->Version);
        $this->assertSame($Name, $Trap->User);
        $this->assertSame($Level, $Trap->SecurityLevel);
        $this->assertSame('8000000001020304', $Trap->EngineID);
        $this->assertSame('1.3.6.1.6.3.1.1.5.3', $Trap->TrapOID);
        $this->assertSame(4711, $Trap->Uptime);
        $this->assertSame(self::Variables, $Trap->Variables);
    }

    public function testV3WrongAuthPassword(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('authentication failed');
        Parser::Parse($this->Packet('v3sha'), ['usersha' => new User('usersha', 'SHA', 'wrongpass1')]);
    }

    public function testV3WrongPrivPassword(): void
    {
        $this->expectException(ParseException::class);
        Parser::Parse($this->Packet('v3shaaes'), ['usershaaes' => new User('usershaaes', 'SHA', 'authpass123', 'AES', 'wrongpass1')]);
    }

    public function testV3UnknownUser(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('unknown user');
        Parser::Parse($this->Packet('v3sha'));
    }

    public function testV3SecurityLevelMustMatchUser(): void
    {
        // Ein Benutzer mit Authentifizierung darf nicht ohne Authentifizierung senden.
        $this->expectException(ParseException::class);
        Parser::Parse($this->Packet('v3none'), ['noauth' => new User('noauth', 'SHA', 'authpass123')]);
    }

    public function testTamperedPacketFails(): void
    {
        $Data = $this->Packet('v3sha');
        $Data[strlen($Data) - 1] = chr(ord($Data[strlen($Data) - 1]) ^ 0x01);
        $this->expectException(ParseException::class);
        Parser::Parse($Data, ['usersha' => new User('usersha', 'SHA', 'authpass123')]);
    }

    public function testGarbage(): void
    {
        foreach (['', "\x30", "\x30\x05\x02\x01", random_bytes(40), "\x30\x03\x02\x01\x05"] as $Data) {
            try {
                Parser::Parse($Data);
                $this->fail('keine Ausnahme für ' . bin2hex($Data));
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // --- Inform ---

    public function testInformResponse(): void
    {
        // v2c-Trap zu einem Inform machen: PDU-Tag A7 → A6.
        $Data = $this->Packet('v2c');
        $Pos = strpos($Data, "\xA7");
        $Data[$Pos] = "\xA6";
        $Inform = Parser::Parse($Data);
        $this->assertSame(PDUType::InformRequest, $Inform->PDUType);
        $Response = Parser::BuildInformResponse($Inform);
        // Antwort: gleiche Version, Community, Request-ID und Variablen, PDU-Typ Response.
        $Pos = 0;
        $Parts = BER::Children(BER::Read($Response, $Pos)[1]);
        $this->assertSame(1, BER::Int($Parts[0][1]));
        $this->assertSame('public', $Parts[1][1]);
        $this->assertSame(PDUType::Response, $Parts[2][0]);
        $PDU = BER::Children($Parts[2][1]);
        $this->assertSame($Inform->RequestID, BER::Int($PDU[0][1]));
        $this->assertSame(0, BER::Int($PDU[1][1]));
        $this->assertSame($Inform->RawVarBinds, BER::Encode($PDU[3][0], $PDU[3][1]));
    }

    // --- BER ---

    public function testBerNumbers(): void
    {
        foreach ([0, 1, 127, 128, 255, 256, -1, -128, -129, 2147483647, -2147483648] as $Value) {
            $Pos = 0;
            $this->assertSame($Value, BER::Int(BER::Read(BER::EncodeInt($Value), $Pos)[1]), (string) $Value);
        }
        $this->assertSame(4294967295, BER::UInt("\x00\xFF\xFF\xFF\xFF"));
        $this->assertSame('18446744073709551615', BER::UInt(str_repeat("\xFF", 8)));
        $this->assertSame('1.3.6.1.4.1.8072.2.3', BER::OID(hex2bin('2b06010401bf08020' . '3')));
    }

    // --- Hilfsfunktionen ---

    private function Packet(string $Name): string
    {
        foreach (file(__DIR__ . '/fixtures/snmp_traps.txt', FILE_IGNORE_NEW_LINES) as $Line) {
            [$Key, $Hex] = explode(' ', trim($Line));
            if ($Key === $Name) {
                return hex2bin($Hex);
            }
        }
        $this->fail('Testpaket ' . $Name . ' fehlt');
    }
}
