<?php

declare(strict_types=1);

/**
 * Konstanten und Magic Packet für Wake-on-LAN.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\WakeOnLan;

/**
 * Namen der Eigenschaften.
 */
class Property
{
    /** MAC-Adresse des Geräts */
    public const Address = 'Address';
    /** Zieladresse des Magic Packet (Broadcast) */
    public const Target = 'Target';
    /** UDP-Port des Magic Packet */
    public const Port = 'Port';
    /** Adresse für den Ping, leer = zuletzt per DHCP gesehene IP */
    public const PingHost = 'PingHost';
    /** Abstand der Pings in Sekunden, 0 = aus */
    public const PingInterval = 'PingInterval';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** Zuletzt per DHCP gesehene IP-Adresse */
    public const LastIP = 'LastIP';
}

/**
 * Idents der Statusvariablen.
 */
class Variable
{
    /** Schaltfläche Aufwecken */
    public const Wake = 'WAKE';
    /** Ergebnis des Pings */
    public const Reachable = 'REACHABLE';
    /** Zeitpunkt der letzten DHCP-Anfrage */
    public const LastRequest = 'LAST_REQUEST';
    /** IP-Adresse aus der letzten DHCP-Anfrage */
    public const IP = 'IP';
}

/**
 * Namen der Timer.
 */
class Timer
{
    /** Ping */
    public const Ping = 'Ping';
}

/**
 * Zeitwerte.
 */
class Timing
{
    /** Abstand der Pings nach dem Aufwecken in Sekunden */
    public const FastPingInterval = 5;
    /** Dauer der schnellen Pings nach dem Aufwecken in Sekunden */
    public const FastPingDuration = 120;
    /** Wartezeit auf die Antwort eines Pings in Millisekunden */
    public const PingTimeout = 1000;
}

/**
 * Statuscodes der Instanz.
 */
class Status
{
    /** Slave einer Replikation im StandBy (wie IO-Instanzen von Symcon) */
    public const Standby = 106;
    /** Ungültige MAC-Adresse */
    public const InvalidMac = 201;
    /** Ungültige Zieladresse */
    public const InvalidTarget = 202;
}

/**
 * Standardwerte.
 */
class Defaults
{
    /** Zieladresse: Broadcast im eigenen Netzwerksegment */
    public const Target = '255.255.255.255';
    /** Port: Discard, üblich für Wake-on-LAN (alternativ 7) */
    public const Port = 9;
    /** Ping-Intervall in Sekunden */
    public const PingInterval = 60;
}

/**
 * Magic Packet aufbauen und senden.
 */
class MagicPacket
{
    /**
     * Baut das Magic Packet: 6 × 0xFF, danach 16 × die MAC-Adresse.
     *
     * @param string $Mac vereinheitlichte MAC-Adresse (12 Hex-Zeichen)
     * @return string 102 Byte
     */
    public static function Build(string $Mac): string
    {
        return str_repeat("\xFF", 6) . str_repeat((string) hex2bin($Mac), 16);
    }

    /**
     * Prüft die Zieladresse (IPv4, auch gerichteter Broadcast wie 192.168.1.255).
     */
    public static function IsValidTarget(string $Target): bool
    {
        return filter_var($Target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    /**
     * Baut das Datenpaket „Erweitert (UDP)“, mit dem der UDP Socket (Parent) das Magic Packet sendet.
     *
     * Beim allgemeinen Broadcast (255.255.255.255) sendet der UDP Socket per Rundruf und ignoriert ClientIP;
     * jede andere Adresse (auch ein gerichteter Broadcast wie 192.168.1.255) geht als ClientIP an den Socket,
     * der dank „Rundruf erlaubt“ (SO_BROADCAST) auch dorthin senden darf.
     *
     * @param string $Packet Magic Packet (binär)
     * @param string $Target Zieladresse (IPv4)
     * @param int    $Port   Zielport
     * @return array<string, mixed>
     */
    public static function DataFlowPacket(string $Packet, string $Target, int $Port): array
    {
        $Broadcast = ($Target === Defaults::Target);
        return [
            'DataID'     => DataFlow::UdpTx,
            'Buffer'     => bin2hex($Packet),
            'ClientIP'   => $Broadcast ? '' : $Target,
            'ClientPort' => $Port,
            'Broadcast'  => $Broadcast
        ];
    }
}

/**
 * Datenfluss zum UDP Socket.
 */
class DataFlow
{
    /** TX-Paket „Erweitert (UDP)“ des UDP Socket (Buffer, ClientIP, ClientPort, Broadcast) */
    public const UdpTx = '{8E4D9B23-E0F2-1E05-41D8-C21EA53B8706}';
}
