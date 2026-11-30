<?php

declare(strict_types=1);

/**
 * HTTP/1.x über einen TCP-Datenstrom (RFC 9112): Anfragen zerlegen und Antworten bauen, ohne Symcon-Abhängigkeit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\HTTPServer;

/**
 * Ergebnis eines Zerlegungsschritts.
 */
class ParseResult
{
    /** Anfrage noch unvollständig */
    public const Incomplete = 0;
    /** Kopf vollständig, Client wartet auf "100 Continue" */
    public const Continue = 1;
    /** Anfrage vollständig */
    public const Complete = 2;
    /** Ungültige Anfrage, Fehlercode in $Code */
    public const Error = 3;

    /**
     * @param int $State Zustand, siehe Konstanten
     * @param int $Code HTTP-Fehlercode bei Error
     * @param array $Server Server-Variablen wie $_SERVER
     * @param array $Get Query-Parameter
     * @param string $Body Body
     * @param string $Path Pfad ohne Query
     */
    public function __construct(
        public int $State,
        public int $Code = 0,
        public array $Server = [],
        public array $Get = [],
        public string $Body = '',
        public string $Path = ''
    ) {
    }
}

/**
 * Zerlegt Anfragen aus dem Puffer einer Verbindung.
 */
class RequestParser
{
    /** Höchstgröße von Anfragezeile und Kopf */
    public const MaxHeader = 16384;
    /** Höchstgröße des Body */
    public const MaxBody = 1048576;

    /**
     * Entnimmt die nächste vollständige Anfrage aus dem Puffer.
     *
     * @param string $Buffer Empfangene Daten der Verbindung, wird um die Anfrage gekürzt
     * @param string $ClientIP Adresse des Aufrufers (REMOTE_ADDR)
     * @param bool $ContinueSent "100 Continue" wurde für die aktuelle Anfrage schon gesendet
     */
    public static function Next(string &$Buffer, string $ClientIP, bool $ContinueSent = false, int $MaxBody = self::MaxBody): ParseResult
    {
        // Leerzeilen vor einer Anfrage sind erlaubt (RFC 9112 2.2).
        $Buffer = ltrim($Buffer, "\r\n");
        $HeaderEnd = strpos($Buffer, "\r\n\r\n");
        $Separator = 4;
        if ($HeaderEnd === false) {
            $HeaderEnd = strpos($Buffer, "\n\n");
            $Separator = 2;
        }
        if ($HeaderEnd === false) {
            return new ParseResult((strlen($Buffer) > self::MaxHeader) ? ParseResult::Error : ParseResult::Incomplete, 431);
        }
        if ($HeaderEnd > self::MaxHeader) {
            return new ParseResult(ParseResult::Error, 431);
        }
        $Lines = preg_split('/\r?\n/', substr($Buffer, 0, $HeaderEnd));
        if (!preg_match('/^([!#$%&\'*+.^_`|~0-9A-Za-z-]+) (\S+) HTTP\/(1\.[01])$/', (string) array_shift($Lines), $Match)) {
            return new ParseResult(ParseResult::Error, 400);
        }
        [, $Method, $Target, $Version] = $Match;
        $Headers = [];
        foreach ($Lines as $Line) {
            if (!preg_match('/^([!#$%&\'*+.^_`|~0-9A-Za-z-]+):[ \t]*(.*?)[ \t]*$/', $Line, $Header)) {
                return new ParseResult(ParseResult::Error, 400);
            }
            $Name = strtolower($Header[1]);
            $Headers[$Name] = isset($Headers[$Name]) ? $Headers[$Name] . ', ' . $Header[2] : $Header[2];
        }
        $Rest = substr($Buffer, $HeaderEnd + $Separator);

        // Body: chunked oder Content-Length, sonst leer.
        $Chunked = isset($Headers['transfer-encoding']) && (strtolower(trim((string) $Headers['transfer-encoding'])) === 'chunked');
        if (isset($Headers['transfer-encoding']) && !$Chunked) {
            return new ParseResult(ParseResult::Error, 501);
        }
        $Expect = strtolower($Headers['expect'] ?? '') === '100-continue';
        if ($Chunked) {
            $Decoded = self::DecodeChunked($Rest, $MaxBody);
            if (is_int($Decoded)) {
                return new ParseResult(ParseResult::Error, $Decoded);
            }
            if ($Decoded === null) {
                return new ParseResult(($Expect && !$ContinueSent) ? ParseResult::Continue : ParseResult::Incomplete);
            }
            [$Body, $Used] = $Decoded;
        } else {
            $Length = $Headers['content-length'] ?? '0';
            if (!ctype_digit($Length)) {
                return new ParseResult(ParseResult::Error, 400);
            }
            $Length = (int) $Length;
            if ($Length > $MaxBody) {
                return new ParseResult(ParseResult::Error, 413);
            }
            if (strlen($Rest) < $Length) {
                return new ParseResult(($Expect && !$ContinueSent && ($Rest === '')) ? ParseResult::Continue : ParseResult::Incomplete);
            }
            $Body = substr($Rest, 0, $Length);
            $Used = $Length;
        }
        $Buffer = substr($Rest, $Used);

        $Path = (string) parse_url('http://x' . (str_starts_with($Target, '/') ? $Target : '/' . $Target), PHP_URL_PATH);
        $Query = (string) parse_url('http://x' . (str_starts_with($Target, '/') ? $Target : '/' . $Target), PHP_URL_QUERY);
        $Get = [];
        parse_str($Query, $Get);
        $Server = [
            'REQUEST_METHOD'  => strtoupper($Method),
            'REQUEST_URI'     => $Target,
            'QUERY_STRING'    => $Query,
            'SERVER_PROTOCOL' => 'HTTP/' . $Version,
            'REMOTE_ADDR'     => $ClientIP
        ];
        foreach ($Headers as $Name => $Value) {
            $Key = strtoupper(str_replace('-', '_', $Name));
            $Server[in_array($Key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $Key : 'HTTP_' . $Key] = $Value;
        }
        if (preg_match('/^Basic\s+(\S+)$/i', $Headers['authorization'] ?? '', $Auth)) {
            $Credentials = explode(':', (string) base64_decode($Auth[1], true), 2);
            $Server['PHP_AUTH_USER'] = $Credentials[0];
            $Server['PHP_AUTH_PW'] = $Credentials[1] ?? '';
        }
        return new ParseResult(ParseResult::Complete, 0, $Server, $Get, $Body, rawurldecode($Path));
    }

    /**
     * Dekodiert einen Body mit Transfer-Encoding: chunked.
     *
     * @return array{0: string, 1: int}|int|null Body und verbrauchte Bytes, null = unvollständig, sonst HTTP-Fehlercode
     */
    private static function DecodeChunked(string $Data, int $MaxBody): array|int|null
    {
        $Pos = 0;
        $Body = '';
        while (true) {
            $LineEnd = strpos($Data, "\r\n", $Pos);
            if ($LineEnd === false) {
                return null;
            }
            $SizeText = trim(explode(';', substr($Data, $Pos, $LineEnd - $Pos), 2)[0]);
            if (($SizeText === '') || !ctype_xdigit($SizeText) || (strlen($SizeText) > 8)) {
                return 400;
            }
            $Size = hexdec($SizeText);
            $Pos = $LineEnd + 2;
            if ($Size === 0) {
                // Trailer bis zur Leerzeile überspringen.
                $End = strpos($Data, "\r\n", $Pos);
                while (($End !== false) && ($End !== $Pos)) {
                    $Pos = $End + 2;
                    $End = strpos($Data, "\r\n", $Pos);
                }
                return ($End === false) ? null : [$Body, $End + 2];
            }
            if (strlen($Body) + $Size > $MaxBody) {
                return 413;
            }
            if (strlen($Data) < $Pos + $Size + 2) {
                return null;
            }
            $Body .= substr($Data, $Pos, $Size);
            $Pos += $Size + 2;
        }
    }
}

/**
 * Baut eine HTTP-Antwort.
 */
class ResponseBuilder
{
    /** Texte der Statuszeile */
    private const Reasons = [100 => 'Continue', 200 => 'OK', 201 => 'Created', 202 => 'Accepted', 204 => 'No Content', 400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 408 => 'Request Timeout', 411 => 'Length Required', 413 => 'Content Too Large', 431 => 'Request Header Fields Too Large', 500 => 'Internal Server Error', 501 => 'Not Implemented', 505 => 'HTTP Version Not Supported'];

    /**
     * @param string[] $Headers Weitere Header als "Name: Wert"
     * @param bool $HeadRequest Antwort auf HEAD: Content-Length wie bei GET, aber ohne Body
     */
    public static function Build(int $Code, string $ContentType, string $Body, array $Headers = [], bool $HeadRequest = false): string
    {
        $Lines = [
            'HTTP/1.1 ' . $Code . ' ' . (self::Reasons[$Code] ?? 'Status'),
            'Content-Type: ' . $ContentType,
            'Content-Length: ' . strlen($Body),
            'Cache-Control: no-store',
            'Connection: close'
        ];
        foreach ($Headers as $Header) {
            // Keine Zeilenumbrüche in Headern (Header-Injection).
            $Lines[] = str_replace(["\r", "\n"], '', $Header);
        }
        return implode("\r\n", $Lines) . "\r\n\r\n" . ($HeadRequest ? '' : $Body);
    }

    /**
     * Zwischenantwort "100 Continue".
     */
    public static function Continue(): string
    {
        return "HTTP/1.1 100 Continue\r\n\r\n";
    }
}
