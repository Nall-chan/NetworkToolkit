<?php

declare(strict_types=1);

/**
 * Konstanten und Bewertung der Quellen von Network Presence, ohne Symcon-Abhängigkeit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\Presence;

/**
 * Namen der Eigenschaften.
 */
class Property
{
    /** Liste der beobachteten Variablen */
    public const Sources = 'Sources';
    /** Adresse für den eingebauten Ping, leer = aus */
    public const PingHost = 'PingHost';
    /** Abstand der Pings in Sekunden */
    public const PingInterval = 'PingInterval';
    /** Abwesend nach so vielen Minuten ohne Lebenszeichen, 0 = nie */
    public const AbsentTimeout = 'AbsentTimeout';
    /** Abwesend so viele Sekunden nach einem "geht"-Signal */
    public const GoDelay = 'GoDelay';
}

/**
 * Spalten der Quellenliste.
 */
class SourceColumn
{
    public const VariableID = 'VariableID';
    public const Rule = 'Rule';
    public const ComePattern = 'ComePattern';
    public const GoPattern = 'GoPattern';
}

/**
 * Regel, wie eine Variable gedeutet wird.
 */
class Rule
{
    /** Jede Aktualisierung ist ein Lebenszeichen */
    public const Update = 0;
    /** Wert an/wahr = anwesend, aus/falsch = geht */
    public const Value = 1;
    /** Text: Muster für "kommt" und "geht" */
    public const Text = 2;
}

/**
 * Ergebnis der Bewertung.
 */
class Signal
{
    /** Kein Hinweis */
    public const None = 0;
    /** Lebenszeichen */
    public const Come = 1;
    /** Ausdrückliche Abmeldung */
    public const Go = 2;
}

/**
 * Idents der Statusvariablen.
 */
class Variable
{
    public const Present = 'PRESENT';
    public const LastSeen = 'LAST_SEEN';
    public const LastSource = 'LAST_SOURCE';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** Zeitpunkt des letzten Lebenszeichens */
    public const LastSeen = 'LastSeen';
}

/**
 * Timer und interne Aktionen.
 */
class Timer
{
    public const Ping = 'Ping';
    public const Absent = 'Absent';
}

/**
 * Statuscodes.
 */
class Status
{
    /** Slave einer Replikation im StandBy (wie IO-Instanzen von Symcon) */
    public const Standby = 106;
    /** Ungültiges Muster in der Quellenliste */
    public const InvalidPattern = 201;
}

/**
 * Bewertung einer Quelle.
 */
class Evaluate
{
    /** Profil für Legacy-Darstellung (VARIABLE_PRESENTATION_LEGACY) */
    public const LegacyPresentation = '{4153A8D4-5C33-C65F-C1F3-7B61AAF99B1C}';

    /**
     * Bewertet einen neuen Wert.
     *
     * @param array $Presentation Wirksame Darstellung der Variable (IPS_GetVariablePresentation)
     */
    public static function Signal(int $Rule, mixed $Value, array $Presentation, string $ComePattern, string $GoPattern): int
    {
        switch ($Rule) {
            case Rule::Update:
                return Signal::Come;
            case Rule::Value:
                return self::IsOn($Value, $Presentation) ? Signal::Come : Signal::Go;
            case Rule::Text:
                $Text = (string) $Value;
                $Come = self::Pattern($ComePattern);
                if (is_string($Come) && ($Come !== '') && preg_match($Come, $Text)) {
                    return Signal::Come;
                }
                $Go = self::Pattern($GoPattern);
                if (is_string($Go) && ($Go !== '') && preg_match($Go, $Text)) {
                    return Signal::Go;
                }
                return Signal::None;
        }
        return Signal::None;
    }

    /**
     * Ist der Wert an/wahr? Profile auf ".Reversed" kehren Boolean um (Legacy-Darstellung),
     * Zahlen größer 0 gelten als an.
     */
    public static function IsOn(mixed $Value, array $Presentation): bool
    {
        if (is_bool($Value)) {
            $Reversed = (($Presentation['PRESENTATION'] ?? '') === self::LegacyPresentation) && str_ends_with((string) ($Presentation['PROFILE'] ?? ''), '.Reversed');
            return $Reversed ? !$Value : $Value;
        }
        if (is_int($Value) || is_float($Value)) {
            return $Value > 0;
        }
        return trim((string) $Value) !== '';
    }

    /**
     * Regulärer Ausdruck aus der Eingabe (ohne Begrenzungszeichen, Groß/Klein egal).
     *
     * @return string|false Leer ohne Muster, false bei ungültigem Ausdruck
     */
    public static function Pattern(string $Pattern): string|false
    {
        if (trim($Pattern) === '') {
            return '';
        }
        $Regex = '/' . str_replace('/', '\/', $Pattern) . '/iu';
        return (@preg_match($Regex, '') === false) ? false : $Regex;
    }
}
