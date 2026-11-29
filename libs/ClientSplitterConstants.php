<?php

declare(strict_types=1);

/**
 * Konstanten des Client Splitter.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\ClientSplitter;

/**
 * Namen der Eigenschaften.
 */
class Property
{
    /** IP-Adresse des Clients, dessen Daten weitergeleitet werden */
    public const ClientIP = 'ClientIP';
}

/**
 * Namen der Semaphoren.
 */
class Locks
{
    /** Liste der verbundenen Ports */
    public const Ports = 'Ports';
}

/**
 * Statuscodes der Instanz.
 */
class Status
{
    /** Keine oder ungültige IP-Adresse eingetragen */
    public const InvalidIP = 201;
}
