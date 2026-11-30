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
     * Sendet das Paket per UDP-Broadcast.
     *
     * @return string Leer bei Erfolg, sonst die Fehlermeldung des Betriebssystems
     */
    public static function Send(string $Packet, string $Target, int $Port): string
    {
        $Socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if ($Socket === false) {
            return socket_strerror(socket_last_error());
        }
        $Error = '';
        if (!@socket_set_option($Socket, SOL_SOCKET, SO_BROADCAST, 1) || (@socket_sendto($Socket, $Packet, strlen($Packet), 0, $Target, $Port) !== strlen($Packet))) {
            $Error = socket_strerror(socket_last_error($Socket));
        }
        socket_close($Socket);
        return $Error;
    }
}
