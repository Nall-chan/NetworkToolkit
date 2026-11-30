<?php

declare(strict_types=1);

/**
 * Konstanten von Syslog Server, Syslog Device und Syslog Configurator.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\Syslog;

/**
 * GUIDs der Module und des Datenflusses.
 */
class GUID
{
    /** Modul Syslog Server */
    public const Server = '{3B9D11E1-5D9E-422E-8B87-A6D17A748977}';
    /** Modul Syslog Device */
    public const Device = '{78A26FF2-629E-41DB-8276-838CD8E81A04}';
    /** Modul Syslog Configurator */
    public const Configurator = '{8EA77FEF-0CAB-42F8-9EF6-3001111D103C}';
    /** Datenfluss Server → Kinder (ausgewertete Meldung) */
    public const ToChildren = '{01C8CFE3-F90A-4A40-9066-3E44E4D46B0A}';
    /** Datenfluss Kinder → Server (Anfragen) */
    public const ToServer = '{065CE25B-3BD3-45A6-9E58-BFEBF8499CA4}';
    /** UDP Socket */
    public const UDPSocket = '{82347F20-F541-41E1-AC5B-A636FD3AE2D8}';
    /** Server Socket */
    public const ServerSocket = '{8062CF2B-600E-41D6-AD4B-1BA66C32D6ED}';
    /** Datenfluss UDP Socket → Kind (Erweitert UDP) */
    public const UDPReceive = '{9082C662-7864-D5CA-863F-53999200D897}';
    /** Datenfluss Server Socket → Kind (Erweitert Socket) */
    public const SocketReceive = '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}';
}

/**
 * Felder der Meldung im Datenfluss zu den Kindern.
 */
class Field
{
    public const Host = 'Host';
    public const HostName = 'HostName';
    public const Facility = 'Facility';
    public const Severity = 'Severity';
    public const Timestamp = 'Timestamp';
    public const AppName = 'AppName';
    public const ProcID = 'ProcID';
    public const MsgID = 'MsgID';
    public const Message = 'Message';
    public const Raw = 'Raw';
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
 * Schweregrade (RFC 5424, Tabelle 2).
 */
class Severity
{
    public const Emergency = 0;
    public const Alert = 1;
    public const Critical = 2;
    public const Error = 3;
    public const Warning = 4;
    public const Notice = 5;
    public const Informational = 6;
    public const Debug = 7;

    /** Namen (englisch, werden übersetzt) */
    public const Names = [
        self::Emergency     => 'Emergency',
        self::Alert         => 'Alert',
        self::Critical      => 'Critical',
        self::Error         => 'Error',
        self::Warning       => 'Warning',
        self::Notice        => 'Notice',
        self::Informational => 'Informational',
        self::Debug         => 'Debug'
    ];

    /** Farben der Aufzählung in der Visualisierung */
    public const Colors = [
        self::Emergency     => 0x8B0000,
        self::Alert         => 0xB22222,
        self::Critical      => 0xDC143C,
        self::Error         => 0xF44336,
        self::Warning       => 0xFF9800,
        self::Notice        => 0x2196F3,
        self::Informational => 0x4CAF50,
        self::Debug         => 0x9E9E9E
    ];
}

/**
 * Namen der Eigenschaften des Syslog Device.
 */
class DeviceProperty
{
    /** IP-Adresse des Absenders, leer = alle */
    public const Host = 'Host';
    /** Meldungen bis zu diesem Schweregrad auswerten (0 = nur Notfall, 7 = alle) */
    public const MaxSeverity = 'MaxSeverity';
    /** Regulärer Ausdruck für den Meldungstext, leer = alle */
    public const Filter = 'Filter';
    /** Ins Meldungsprotokoll bis zu diesem Schweregrad, -1 = aus */
    public const LogSeverity = 'LogSeverity';
    /** Liste der Aktionen */
    public const Actions = 'Actions';
}

/**
 * Spalten der Aktionsliste.
 */
class ActionColumn
{
    public const Active = 'Active';
    public const MaxSeverity = 'MaxSeverity';
    public const Description = 'Description';
    public const Action = 'Action';
}

/**
 * Idents der Statusvariablen des Syslog Device.
 */
class DeviceVariable
{
    public const Message = 'MESSAGE';
    public const Severity = 'SEVERITY';
    public const AppName = 'APP_NAME';
    public const Timestamp = 'TIMESTAMP';
}

/**
 * Statuscodes.
 */
class Status
{
    /** Ungültiger regulärer Ausdruck im Filter */
    public const InvalidFilter = 201;
}

/**
 * Grenzen.
 */
class Limits
{
    /** Höchstzahl gemerkter Absender im Server */
    public const MaxSenders = 200;
    /** Höchstlänge der gemerkten letzten Meldung je Absender */
    public const SenderMessageLength = 200;
    /** Höchstgröße des TCP-Puffers je Verbindung in Byte */
    public const StreamBuffer = 65536;
}
