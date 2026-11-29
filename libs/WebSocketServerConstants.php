<?php

declare(strict_types=1);

/**
 * Konstanten des WebSocket-Servers und seiner Schnittstellen im Datenfluss.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       5.0
 */

namespace NetworkToolkit\WebSocketServer;

/**
 * GUIDs der Module und Datenpakete.
 */
class DataID
{
    /** Modul Server Socket */
    public const ServerSocketModule = '{8062CF2B-600E-41D6-AD4B-1BA66C32D6ED}';
    /** Erweitert (Socket) RX: Server Socket bzw. WebSocket-Server zu Child */
    public const SocketRX = '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}';
    /** Erweitert (Socket) TX: Child zu Server Socket bzw. WebSocket-Server */
    public const SocketTX = '{C8792760-65CF-4C53-B5C7-A30FCC84FEFE}';
    /** Einfach RX */
    public const SimpleRX = '{018EF6B5-AB94-40C6-AA53-46943E824ACF}';
    /** Einfach TX */
    public const SimpleTX = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';
    /** WebSocket RX: WebSocket-Server zu Child, mit FrameTyp */
    public const WebSocketRX = '{8F1F6C32-B1AD-4B7F-8DFB-1244A96FCACF}';
    /** WebSocket TX: Child zu WebSocket-Server, mit FrameTyp und Fin */
    public const WebSocketTX = '{714B71FB-3D11-41D1-AFAC-E06F1E983E09}';
}

/**
 * Namen der Properties.
 */
class Property
{
    public const URI = 'URI';
    public const Interval = 'Interval';
    public const BasicAuth = 'BasisAuth';
    public const Username = 'Username';
    public const Password = 'Password';
    public const Origins = 'Origins';
    public const Protocols = 'Protocols';
}

/**
 * Namen der Timer.
 */
class Timer
{
    public const KeepAlive = 'KeepAlive';
}

/**
 * Idents für RequestAction.
 */
class Action
{
    public const KeepAlive = 'KeepAlive';
    public const RefreshClients = 'RefreshClients';
}

/**
 * Namen der Semaphoren.
 */
class Locks
{
    public const Clients = 'Clients';
}

/**
 * Zeitgrenzen und Größen.
 */
class Limits
{
    /** Kleinstes erlaubtes Ping-Intervall in Sekunden */
    public const MinInterval = 5;
    /** Wartezeit auf ein Pong in Sekunden */
    public const PongTimeout = 5;
    /** Wartezeit auf die Antwort auf ein Close in Sekunden */
    public const CloseTimeout = 2;
    /** Wartezeit auf einen vollständigen Handshake in Sekunden */
    public const HandshakeTimeout = 10;
    /** Maximale Größe einer Nachricht in Byte */
    public const MaxMessageSize = 4194304;
    /** Wartezeit von WSS_SendPing auf das Pong in Millisekunden */
    public const PingWait = 2500;
}

/**
 * Instanzstatus.
 */
class Status
{
    /** Ping-Intervall kleiner als Limits::MinInterval */
    public const IntervalTooSmall = 204;
}
