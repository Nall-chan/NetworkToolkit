<?php

declare(strict_types=1);

/**
 * Auswertung von Syslog-Meldungen (RFC 3164, RFC 5424) und TCP-Rahmung (RFC 6587), ohne Symcon-Abhängigkeit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\Syslog;

/**
 * Eine ausgewertete Syslog-Meldung.
 */
class Message
{
    /** @var string IP-Adresse des Absenders (aus dem Socket) */
    public string $Host = '';
    /** @var string Hostname aus der Meldung, leer wenn nicht enthalten */
    public string $HostName = '';
    /** @var int Facility 0–23 */
    public int $Facility = 1;
    /** @var int Schweregrad 0–7 */
    public int $Severity = Severity::Notice;
    /** @var int Zeitpunkt aus der Meldung (Unix-Zeit), sonst Empfangszeit */
    public int $Timestamp = 0;
    /** @var string Programm (TAG bzw. APP-NAME) */
    public string $AppName = '';
    /** @var string Prozess-ID */
    public string $ProcID = '';
    /** @var string Meldungs-ID (nur RFC 5424) */
    public string $MsgID = '';
    /** @var string Structured Data (nur RFC 5424), roh */
    public string $StructuredData = '';
    /** @var string Meldungstext */
    public string $Message = '';
    /** @var string Empfangene Zeile */
    public string $Raw = '';

    /**
     * Felder für den Datenfluss.
     *
     * @return array<string, int|string>
     */
    public function ToArray(): array
    {
        return [
            Field::Host      => $this->Host,
            Field::HostName  => $this->HostName,
            Field::Facility  => $this->Facility,
            Field::Severity  => $this->Severity,
            Field::Timestamp => $this->Timestamp,
            Field::AppName   => $this->AppName,
            Field::ProcID    => $this->ProcID,
            Field::MsgID     => $this->MsgID,
            Field::Message   => $this->Message,
            Field::Raw       => $this->Raw
        ];
    }
}

/**
 * Wertet eine Syslog-Zeile aus.
 */
class Parser
{
    /** Monatsnamen in RFC 3164 */
    private const Months = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6, 'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];

    /**
     * Wertet eine Meldung aus. Fehlende Teile werden ergänzt (Priorität 13 = user.notice, Zeitpunkt = $Now).
     *
     * @param string $Line Meldung ohne Rahmung
     * @param string $Host IP-Adresse des Absenders
     * @param int $Now Empfangszeit (Unix-Zeit), 0 = jetzt
     */
    public static function Parse(string $Line, string $Host, int $Now = 0): Message
    {
        $Now = ($Now > 0) ? $Now : time();
        $Line = self::ToUTF8(rtrim($Line, "\r\n\0"));
        $Message = new Message();
        $Message->Host = $Host;
        $Message->Raw = $Line;
        $Message->Timestamp = $Now;
        $Rest = $Line;
        if (preg_match('/^<(\d{1,3})>/', $Rest, $Match) && ((int) $Match[1] <= 191)) {
            $Priority = (int) $Match[1];
            $Message->Facility = $Priority >> 3;
            $Message->Severity = $Priority & 7;
            $Rest = substr($Rest, strlen($Match[0]));
        }
        if (str_starts_with($Rest, '1 ')) {
            self::ParseRFC5424(substr($Rest, 2), $Message);
        } else {
            self::ParseRFC3164($Rest, $Message, $Now);
        }
        return $Message;
    }

    /**
     * Zerlegt Structured Data in Elemente: ID => [Name => Wert].
     *
     * @return array<string, array<string, string>>
     */
    public static function ParseStructuredData(string $Data): array
    {
        $Result = [];
        if (!preg_match_all('/\[([^\s\]=]+)((?:\s+[^\s=\]]+="(?:[^"\\\\]|\\\\.)*")*)\s*\]/', $Data, $Elements, PREG_SET_ORDER)) {
            return $Result;
        }
        foreach ($Elements as $Element) {
            $Params = [];
            preg_match_all('/([^\s=\]]+)="((?:[^"\\\\]|\\\\.)*)"/', $Element[2], $Pairs, PREG_SET_ORDER);
            foreach ($Pairs as $Pair) {
                $Params[$Pair[1]] = stripcslashes($Pair[2]);
            }
            $Result[$Element[1]] = $Params;
        }
        return $Result;
    }

    /**
     * RFC 5424: TIMESTAMP HOSTNAME APP-NAME PROCID MSGID STRUCTURED-DATA [MSG]
     */
    private static function ParseRFC5424(string $Rest, Message $Message): void
    {
        $Parts = explode(' ', $Rest, 6);
        if (count($Parts) < 6) {
            $Message->Message = $Rest;
            return;
        }
        [$Time, $HostName, $AppName, $ProcID, $MsgID, $Rest] = $Parts;
        if ($Time !== '-') {
            try {
                $Message->Timestamp = (new \DateTimeImmutable($Time))->getTimestamp();
            } catch (\Exception) {
                // Zeitpunkt bleibt die Empfangszeit.
            }
        }
        $Message->HostName = self::Nil($HostName);
        $Message->AppName = self::Nil($AppName);
        $Message->ProcID = self::Nil($ProcID);
        $Message->MsgID = self::Nil($MsgID);
        [$Message->StructuredData, $Text] = self::SplitStructuredData($Rest);
        // UTF-8-BOM vor dem Text entfernen.
        if (str_starts_with($Text, "\xEF\xBB\xBF")) {
            $Text = substr($Text, 3);
        }
        $Message->Message = $Text;
    }

    /**
     * Trennt Structured Data vom Text. Werte in Anführungszeichen dürfen \" \\ \] enthalten.
     *
     * @return array{0: string, 1: string}
     */
    private static function SplitStructuredData(string $Rest): array
    {
        if (str_starts_with($Rest, '-')) {
            return ['', ltrim(substr($Rest, 1), ' ')];
        }
        $Length = strlen($Rest);
        $Pos = 0;
        while (($Pos < $Length) && ($Rest[$Pos] === '[')) {
            $InQuote = false;
            for ($Pos++; $Pos < $Length; $Pos++) {
                $Char = $Rest[$Pos];
                if ($InQuote && ($Char === '\\')) {
                    $Pos++;
                    continue;
                }
                if ($Char === '"') {
                    $InQuote = !$InQuote;
                } elseif (!$InQuote && ($Char === ']')) {
                    $Pos++;
                    break;
                }
            }
        }
        return [substr($Rest, 0, $Pos), ltrim(substr($Rest, $Pos), ' ')];
    }

    /**
     * RFC 3164: TIMESTAMP HOSTNAME TAG: MSG, in der Praxis oft ohne Hostname oder mit ISO-Zeitstempel.
     */
    private static function ParseRFC3164(string $Rest, Message $Message, int $Now): void
    {
        $HasTime = false;
        if (preg_match('/^([A-Z][a-z]{2}) {1,2}(\d{1,2}) (\d{2}):(\d{2}):(\d{2}) /', $Rest, $Match) && isset(self::Months[$Match[1]])) {
            $Year = (int) date('Y', $Now);
            $Time = mktime((int) $Match[3], (int) $Match[4], (int) $Match[5], self::Months[$Match[1]], (int) $Match[2], $Year);
            // Ohne Jahreszahl: Meldungen aus der Zukunft gehören zum Vorjahr (Jahreswechsel).
            if ($Time > $Now + 86400) {
                $Time = mktime((int) $Match[3], (int) $Match[4], (int) $Match[5], self::Months[$Match[1]], (int) $Match[2], $Year - 1);
            }
            $Message->Timestamp = (int) $Time;
            $Rest = substr($Rest, strlen($Match[0]));
            $HasTime = true;
        } elseif (preg_match('/^(\d{4}-\d{2}-\d{2}T\S+) /', $Rest, $Match)) {
            try {
                $Message->Timestamp = (new \DateTimeImmutable($Match[1]))->getTimestamp();
                $Rest = substr($Rest, strlen($Match[0]));
                $HasTime = true;
            } catch (\Exception) {
                // Kein Zeitstempel, alles ist Text.
            }
        }
        // Nach dem Zeitstempel folgt der Hostname, außer das nächste Wort ist schon der TAG.
        if ($HasTime && preg_match('/^(\S+) (.*)$/s', $Rest, $Match) && !preg_match('/(:|\])$/', $Match[1]) && !str_contains($Match[1], '[')) {
            $Message->HostName = $Match[1];
            $Rest = $Match[2];
        }
        if (preg_match('/^([^\s:\[\]]{1,48})(?:\[([^\]]*)\])?: ?(.*)$/s', $Rest, $Match)) {
            $Message->AppName = $Match[1];
            $Message->ProcID = $Match[2];
            $Rest = $Match[3];
        }
        $Message->Message = $Rest;
    }

    /**
     * NILVALUE "-" wird zu einem leeren Text.
     */
    private static function Nil(string $Value): string
    {
        return ($Value === '-') ? '' : $Value;
    }

    /**
     * Ungültiges UTF-8 als ISO-8859-1 deuten, damit json_encode nicht scheitert.
     */
    private static function ToUTF8(string $Text): string
    {
        return mb_check_encoding($Text, 'UTF-8') ? $Text : mb_convert_encoding($Text, 'UTF-8', 'ISO-8859-1');
    }
}

/**
 * Zerlegt einen TCP-Datenstrom in Meldungen (RFC 6587: Octet Counting oder Zeilenende).
 */
class StreamFrame
{
    /**
     * Entnimmt alle vollständigen Meldungen aus dem Puffer, der Rest bleibt im Puffer.
     *
     * @param string $Buffer Empfangene, noch nicht ausgewertete Daten
     * @param int $MaxBuffer Höchstgröße; darüber wird der Puffer als eine Meldung ausgegeben
     * @return string[]
     */
    public static function Extract(string &$Buffer, int $MaxBuffer = Limits::StreamBuffer): array
    {
        $Frames = [];
        while ($Buffer !== '') {
            // Octet Counting: "<Länge> <Meldung>"
            if (preg_match('/^([1-9]\d{0,8}) /', $Buffer, $Match)) {
                $Start = strlen($Match[0]);
                $Length = (int) $Match[1];
                if (strlen($Buffer) < $Start + $Length) {
                    break;
                }
                $Frames[] = substr($Buffer, $Start, $Length);
                $Buffer = substr($Buffer, $Start + $Length);
                continue;
            }
            // Non-Transparent Framing: Zeilenende (LF, auch NUL)
            $End = strcspn($Buffer, "\n\0");
            if ($End === strlen($Buffer)) {
                break;
            }
            $Frame = rtrim(substr($Buffer, 0, $End), "\r");
            $Buffer = substr($Buffer, $End + 1);
            if ($Frame !== '') {
                $Frames[] = $Frame;
            }
        }
        if (strlen($Buffer) > $MaxBuffer) {
            $Frames[] = $Buffer;
            $Buffer = '';
        }
        return $Frames;
    }
}

/**
 * Filter des Syslog Device für den Datenfluss (SetReceiveDataFilter).
 */
class ReceiveFilter
{
    /**
     * Filter aus Absender und Schweregrad, damit Symcon unpassende Meldungen gar nicht erst zustellt.
     *
     * Der Server sendet die Felder immer in der Reihenfolge Host, HostName, Facility, Severity, … (Message::ToArray).
     * Anführungszeichen in Texten sind im JSON maskiert, ein Meldungstext kann den Filter daher nicht treffen.
     *
     * @param string $Host IP-Adresse des Absenders, leer = alle
     * @param int $MaxSeverity Höchster ausgewerteter Schweregrad (0–7)
     * @return string Leer = alle Meldungen
     */
    public static function Build(string $Host, int $MaxSeverity): string
    {
        $Filter = '';
        if ($Host !== '') {
            $Filter .= '.*"' . Field::Host . '":"' . preg_quote($Host) . '"';
        }
        if (($MaxSeverity >= Severity::Emergency) && ($MaxSeverity < Severity::Debug)) {
            $Filter .= '.*"' . Field::Severity . '":[0-' . $MaxSeverity . '],';
        }
        return ($Filter === '') ? '' : $Filter . '.*';
    }
}
