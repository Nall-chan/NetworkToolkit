<?php

declare(strict_types=1);

/**
 * Gemeinsame Auswertung von DHCP- und BOOTP-Anfragen (DHCP Sniffer, Wake-on-LAN, DHCP Konfigurator) (RFC 951, RFC 2131, RFC 2132), ohne Symcon-Abhängigkeit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\DHCP;

/**
 * Ausgewertete Protokolle (Werte der Eigenschaft Protocol).
 */
class Protocol
{
    /** Nur DHCP */
    public const DHCP = 0;
    /** Nur BOOTP */
    public const BOOTP = 1;
    /** DHCP und BOOTP */
    public const Both = 2;
}

/**
 * Nachrichtentypen von DHCP (Option 53).
 */
class MessageType
{
    public const Discover = 1;
    public const Offer = 2;
    public const Request = 3;
    public const Decline = 4;
    public const Ack = 5;
    public const Nak = 6;
    public const Release = 7;
    public const Inform = 8;

    /** Typen, die zeigen, dass das Gerät gerade im Netz ist */
    public const Presence = [self::Discover, self::Request, self::Inform];

    /** Namen für die Debug-Ausgabe */
    public const Names = [
        self::Discover => 'DHCPDISCOVER',
        self::Offer    => 'DHCPOFFER',
        self::Request  => 'DHCPREQUEST',
        self::Decline  => 'DHCPDECLINE',
        self::Ack      => 'DHCPACK',
        self::Nak      => 'DHCPNAK',
        self::Release  => 'DHCPRELEASE',
        self::Inform   => 'DHCPINFORM'
    ];
}

/**
 * MAC-Adressen prüfen und vereinheitlichen.
 */
class Mac
{
    /**
     * Vereinheitlicht eine MAC-Adresse auf 12 Hex-Zeichen in Großbuchstaben.
     *
     * @param string $Mac Eingabe, Trennzeichen `:`, `-` und Leerzeichen erlaubt
     * @return string|null `''` bei leerer Eingabe, null bei ungültiger Eingabe
     */
    public static function Normalize(string $Mac): ?string
    {
        $Mac = strtoupper(str_replace([' ', ':', '-'], '', trim($Mac)));
        if ($Mac === '') {
            return '';
        }
        return preg_match('/^[0-9A-F]{12}$/', $Mac) ? $Mac : null;
    }

    /**
     * Filter für den Datenfluss: Anfrage eines Clients (op 1, Ethernet, Länge 6) mit dieser MAC im Feld chaddr.
     *
     * Der UDP Socket liefert den Inhalt als Hex in Großbuchstaben. chaddr beginnt bei Byte 28,
     * also nach "010106" und 50 weiteren Hex-Zeichen.
     *
     * @param string $Mac vereinheitlichte MAC-Adresse
     */
    public static function ReceiveFilter(string $Mac): string
    {
        return '.*"Buffer":"010106.{50}' . $Mac . '.*';
    }
}

/**
 * Eine empfangene DHCP- bzw. BOOTP-Anfrage.
 */
class Packet
{
    /** Länge des festen BOOTP-Kopfs bis einschließlich Feld file */
    private const HeaderLength = 236;
    /** Magic Cookie vor den DHCP-Optionen */
    private const MagicCookie = "\x63\x82\x53\x63";

    /** @var int Transaktions-ID */
    public int $Xid = 0;
    /** @var string MAC-Adresse aus chaddr, 12 Hex-Zeichen in Großbuchstaben */
    public string $Mac = '';
    /** @var bool true bei DHCP (Magic Cookie vorhanden), false bei BOOTP */
    public bool $IsDHCP = false;
    /** @var int|null Nachrichtentyp (Option 53), null wenn nicht vorhanden */
    public ?int $MessageType = null;
    /** @var string Hostname (Option 12) */
    public string $HostName = '';
    /** @var string Herstellerkennung (Option 60), z.B. android-dhcp-14 */
    public string $VendorClass = '';
    /** @var string Angefragte IP-Adresse (Option 50), sonst ciaddr */
    public string $IP = '';

    /**
     * Wertet ein Paket aus.
     *
     * @param string $Data Paketinhalt (binär)
     * @return Packet|null null, wenn es keine Anfrage eines Ethernet-Clients ist
     */
    public static function Parse(string $Data): ?self
    {
        if ((strlen($Data) < self::HeaderLength) || (substr($Data, 0, 3) !== "\x01\x01\x06")) {
            return null;
        }
        $Packet = new self();
        $Packet->Xid = unpack('N', substr($Data, 4, 4))[1];
        $Packet->Mac = strtoupper(bin2hex(substr($Data, 28, 6)));
        $ClientIP = substr($Data, 12, 4);
        if ($ClientIP !== "\x00\x00\x00\x00") {
            $Packet->IP = (string) inet_ntop($ClientIP);
        }
        $Packet->IsDHCP = (substr($Data, self::HeaderLength, 4) === self::MagicCookie);
        if ($Packet->IsDHCP) {
            $Options = self::ParseOptions(substr($Data, self::HeaderLength + 4));
            if (isset($Options[53]) && (strlen($Options[53]) === 1)) {
                $Packet->MessageType = ord($Options[53]);
            }
            if (isset($Options[12])) {
                $Packet->HostName = $Options[12];
            }
            if (isset($Options[60])) {
                $Packet->VendorClass = $Options[60];
            }
            if (isset($Options[50]) && (strlen($Options[50]) === 4)) {
                $Packet->IP = (string) inet_ntop($Options[50]);
            }
        }
        return $Packet;
    }

    /**
     * Zerlegt die DHCP-Optionen.
     *
     * @param string $Data Optionen hinter dem Magic Cookie
     * @return array<int, string> Wert je Optionsnummer
     */
    public static function ParseOptions(string $Data): array
    {
        $Options = [];
        $Length = strlen($Data);
        $Pos = 0;
        while ($Pos < $Length) {
            $Code = ord($Data[$Pos]);
            if ($Code === 255) { // End
                break;
            }
            if ($Code === 0) { // Pad
                $Pos++;
                continue;
            }
            if ($Pos + 1 >= $Length) {
                break;
            }
            $OptionLength = ord($Data[$Pos + 1]);
            if ($Pos + 2 + $OptionLength > $Length) {
                break; // abgeschnittenes Paket
            }
            $Value = substr($Data, $Pos + 2, $OptionLength);
            // Mehrfach vorkommende Optionen werden aneinandergehängt (RFC 3396).
            $Options[$Code] = ($Options[$Code] ?? '') . $Value;
            $Pos += 2 + $OptionLength;
        }
        return $Options;
    }

    /**
     * Prüft, ob das Paket für das gewählte Protokoll als Anwesenheit des Geräts zählt.
     *
     * @param int $Protocol Wert der Eigenschaft Protocol
     */
    public function Counts(int $Protocol): bool
    {
        $DHCP = $this->IsDHCP && in_array($this->MessageType, MessageType::Presence, true);
        $BOOTP = !$this->IsDHCP;
        return match ($Protocol) {
            Protocol::DHCP  => $DHCP,
            Protocol::BOOTP => $BOOTP,
            default         => $DHCP || $BOOTP
        };
    }

    /**
     * Kurzbeschreibung für die Debug-Ausgabe.
     */
    public function Describe(): string
    {
        if ($this->IsDHCP) {
            $Type = MessageType::Names[$this->MessageType] ?? 'DHCP type ' . var_export($this->MessageType, true);
        } else {
            $Type = 'BOOTP';
        }
        return sprintf('%s xid=%08X mac=%s ip=%s host=%s', $Type, $this->Xid, $this->Mac, $this->IP, $this->HostName);
    }
}
