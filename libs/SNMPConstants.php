<?php

declare(strict_types=1);

/**
 * Konstanten von SNMP Trap Server, SNMP Trap Device und SNMP Trap Configurator.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\SNMPTrap;

/**
 * GUIDs der Module und des Datenflusses.
 */
class GUID
{
    /** Modul SNMP Trap Server */
    public const Server = '{1DCECA75-1DEE-4A83-A904-C6D932B09969}';
    /** Modul SNMP Trap Device */
    public const Device = '{D9DEDACB-F23A-4221-85AB-4C2537FDE026}';
    /** Modul SNMP Trap Configurator */
    public const Configurator = '{51435FFD-7090-44AD-B805-E249D194C265}';
    /** Datenfluss Server → Kinder (ausgewerteter Trap) */
    public const ToChildren = '{12A49693-B916-4E17-B669-C60861E01DDD}';
    /** Datenfluss Kinder → Server (Anfragen) */
    public const ToServer = '{2DDFC474-9E08-461C-AC22-FBAA6A1F2DB1}';
    /** UDP Socket */
    public const UDPSocket = '{82347F20-F541-41E1-AC5B-A636FD3AE2D8}';
    /** Datenfluss UDP Socket → Kind (Erweitert UDP) */
    public const UDPReceive = '{9082C662-7864-D5CA-863F-53999200D897}';
    /** Datenfluss Kind → UDP Socket (Erweitert UDP) */
    public const UDPSend = '{8E4D9B23-E0F2-1E05-41D8-C21EA53B8706}';
}

/**
 * Eigenschaften des SNMP Trap Server.
 */
class ServerProperty
{
    /** Erlaubte Communities (v1/v2c), durch Komma getrennt, leer = alle */
    public const Communities = 'Communities';
    /** SNMPv3-Benutzer (Liste) */
    public const Users = 'Users';
}

/**
 * Spalten der Benutzerliste.
 */
class UserColumn
{
    public const Name = 'Name';
    public const AuthProtocol = 'AuthProtocol';
    public const AuthPassword = 'AuthPassword';
    public const PrivProtocol = 'PrivProtocol';
    public const PrivPassword = 'PrivPassword';
}

/**
 * Eigenschaften des SNMP Trap Device.
 */
class DeviceProperty
{
    /** IP-Adresse des Absenders, leer = alle */
    public const Host = 'Host';
    /** OID des Traps (exakt oder als Anfang), leer = alle */
    public const TrapOID = 'TrapOID';
    /** Ins Meldungsprotokoll: -1 = aus, sonst KL_* */
    public const LogType = 'LogType';
    /** Liste der Aktionen */
    public const Actions = 'Actions';
}

/**
 * Spalten der Aktionsliste.
 */
class ActionColumn
{
    public const Active = 'Active';
    public const Description = 'Description';
    public const Action = 'Action';
}

/**
 * Idents der Statusvariablen des SNMP Trap Device.
 */
class DeviceVariable
{
    public const TrapOID = 'TRAP_OID';
    public const Variables = 'VARIABLES';
    public const Timestamp = 'TIMESTAMP';
}

/**
 * Felder der Meldung im Datenfluss zu den Kindern (zusätzlich zu Trap::ToArray).
 */
class Field
{
    public const Host = 'Host';
    public const TrapOID = 'TrapOID';
}

/**
 * Funktionen der Anfragen an den Server.
 */
class ServerFunction
{
    /** Liste der bekannten Absender */
    public const GetSenders = 'GetSenders';
}

/**
 * Statuscodes.
 */
class Status
{
    /** Ungültiger Eintrag in der Benutzerliste */
    public const InvalidUser = 201;
}

/**
 * Grenzen.
 */
class Limits
{
    /** Höchstzahl gemerkter Absender im Server */
    public const MaxSenders = 200;
}

/**
 * Filter des SNMP Trap Device für den Datenfluss (SetReceiveDataFilter).
 */
class ReceiveFilter
{
    /**
     * Filter aus Absender und Trap-OID (exakt oder als Anfang an einer Punktgrenze).
     * Der Server sendet Host immer vor TrapOID; Anführungszeichen in Werten sind im JSON maskiert.
     *
     * @return string Leer = alle Traps
     */
    public static function Build(string $Host, string $TrapOID): string
    {
        $Filter = '';
        if ($Host !== '') {
            $Filter .= '.*"' . Field::Host . '":"' . preg_quote($Host) . '"';
        }
        $TrapOID = trim($TrapOID, ". \t");
        if ($TrapOID !== '') {
            $Filter .= '.*"' . Field::TrapOID . '":"' . preg_quote($TrapOID) . '(\.[0-9.]*)?"';
        }
        return ($Filter === '') ? '' : $Filter . '.*';
    }
}
