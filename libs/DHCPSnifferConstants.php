<?php

declare(strict_types=1);

/**
 * Konstanten des DHCP Sniffer.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\DHCPSniffer;

/**
 * Namen der Eigenschaften.
 */
class Property
{
    /** MAC-Adresse des Geräts */
    public const Address = 'Address';
    /** Ausgewertete Protokolle, siehe Protocol */
    public const Protocol = 'Protocol';
    /** Art der Statusvariable, siehe Action */
    public const Action = 'Action';
}

/**
 * Werte der Eigenschaft Action.
 */
class Action
{
    /** Bei jeder Anfrage true */
    public const Event = 0;
    /** true, danach false */
    public const Impulse = 1;
    /** Wechselt bei jeder Anfrage */
    public const Toggle = 2;
}

/**
 * Idents und Namen der Statusvariablen, Index ist der Wert von Action.
 */
class Variables
{
    /** Ident je Action */
    public const Idents = [
        Action::Event   => 'EVENT',
        Action::Impulse => 'IMPULSE',
        Action::Toggle  => 'TOGGLE'
    ];
    /** Name (englisch, wird übersetzt) je Action */
    public const Names = [
        Action::Event   => 'Request received',
        Action::Impulse => 'Request impulse',
        Action::Toggle  => 'Request toggle'
    ];
    /** Anzeige von false und true (englisch, wird übersetzt) je Action */
    public const Captions = [
        Action::Event   => ['No', 'Yes'],
        Action::Impulse => ['No', 'Yes'],
        Action::Toggle  => ['Off', 'On']
    ];
}

/**
 * Statuscodes der Instanz.
 */
class Status
{
    /** Ungültige MAC-Adresse eingetragen */
    public const InvalidMac = 201;
}

/**
 * Namen der Semaphoren.
 */
class Locks
{
    /** Erkennung doppelter Pakete */
    public const Duplicate = 'Duplicate';
}

/**
 * Zeitwerte.
 */
class Timing
{
    /** Sekunden, in denen Pakete mit derselben Transaktions-ID nur einmal zählen */
    public const DuplicateWindow = 30;
}
