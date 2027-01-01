<?php

declare(strict_types=1);

/**
 * Hilfsfunktionen des WebHook Reverse Proxy ohne Symcon-Abhängigkeit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\HookProxy;

/**
 * Ergebnis der Auflösung einer angeforderten Datei.
 */
class Resolved
{
    /** HTTP-Status: 200 = Datei gefunden, 301 = Schrägstrich fehlt (Ordner), 400, 403, 404 */
    public int $Status;
    /** Absoluter Pfad der Datei (bei 200) */
    public string $File = '';

    public function __construct(int $Status, string $File = '')
    {
        $this->Status = $Status;
        $this->File = $File;
    }
}

/**
 * Auflösung von Pfaden innerhalb eines Basisordners.
 */
class PathResolver
{
    /** Dateien, die bei Aufruf eines Ordners ausgeliefert werden */
    public const IndexFiles = ['index.html', 'index.htm'];

    /**
     * Prüft einen vom Nutzer eingetragenen Unterordner (relativ, ohne ..).
     *
     * @return string|null Normalisierter Unterordner (a/b, leer = Wurzel) oder null, wenn ungültig.
     */
    public static function NormalizeSubFolder(string $SubFolder): ?string
    {
        $SubFolder = trim(str_replace('\\', '/', trim($SubFolder)), '/');
        if ($SubFolder === '') {
            return '';
        }
        if (str_contains($SubFolder, ':') || str_contains($SubFolder, "\0")) {
            return null;
        }
        foreach (explode('/', $SubFolder) as $Segment) {
            if (($Segment === '') || ($Segment === '.') || ($Segment === '..')) {
                return null;
            }
        }
        return $SubFolder;
    }

    /**
     * Löst einen angeforderten Pfad innerhalb des Basisordners auf.
     * Verhindert das Verlassen des Basisordners (.., Symlinks) und liefert keine versteckten Dateien (.name).
     *
     * @param string $BaseFolder  Absoluter Basisordner.
     * @param string $RequestPath Angeforderter Pfad ab dem Hook (URL-kodiert, z.B. /bilder/a%20b.png).
     */
    public static function Resolve(string $BaseFolder, string $RequestPath): Resolved
    {
        // @symcon Nur lesende Prüfung innerhalb der Ordner user und HookProxy im Datenverzeichnis, aus denen der Nutzer
        // Dateien über einen WebHook bereitstellt (siehe HookReverseProxy/module.php, DeliverFile).
        $Base = realpath($BaseFolder);
        if (($Base === false) || !is_dir($Base)) {
            return new Resolved(404);
        }
        $Path = rawurldecode($RequestPath);
        if (str_contains($Path, "\0")) {
            return new Resolved(400);
        }
        $Path = str_replace('\\', '/', $Path);
        foreach (explode('/', $Path) as $Segment) {
            if ($Segment === '..') {
                return new Resolved(403);
            }
            if (($Segment !== '') && ($Segment[0] === '.')) {
                return new Resolved(404);
            }
        }
        $Full = realpath($Base . DIRECTORY_SEPARATOR . ltrim($Path, '/'));
        if ($Full === false) {
            return new Resolved(404);
        }
        if (($Full !== $Base) && !str_starts_with($Full, rtrim($Base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return new Resolved(403);
        }
        if (is_dir($Full)) {
            if (!str_ends_with($Path, '/') && ($Path !== '')) {
                return new Resolved(301);
            }
            foreach (self::IndexFiles as $Index) {
                if (is_file($Full . DIRECTORY_SEPARATOR . $Index)) {
                    return new Resolved(200, $Full . DIRECTORY_SEPARATOR . $Index);
                }
            }
            return new Resolved(403);
        }
        if (!is_file($Full) || !is_readable($Full)) {
            return new Resolved(404);
        }
        return new Resolved(200, $Full);
    }
}

/**
 * MIME-Typen nach Dateiendung.
 */
class MimeType
{
    /** @var array<string,string> */
    public const Types = [
        'html'  => 'text/html; charset=utf-8',
        'htm'   => 'text/html; charset=utf-8',
        'css'   => 'text/css; charset=utf-8',
        'js'    => 'text/javascript; charset=utf-8',
        'mjs'   => 'text/javascript; charset=utf-8',
        'json'  => 'application/json',
        'map'   => 'application/json',
        'txt'   => 'text/plain; charset=utf-8',
        'csv'   => 'text/csv; charset=utf-8',
        'xml'   => 'application/xml',
        'svg'   => 'image/svg+xml',
        'png'   => 'image/png',
        'jpg'   => 'image/jpeg',
        'jpeg'  => 'image/jpeg',
        'gif'   => 'image/gif',
        'webp'  => 'image/webp',
        'avif'  => 'image/avif',
        'bmp'   => 'image/bmp',
        'ico'   => 'image/x-icon',
        'mp3'   => 'audio/mpeg',
        'wav'   => 'audio/wav',
        'ogg'   => 'audio/ogg',
        'oga'   => 'audio/ogg',
        'm4a'   => 'audio/mp4',
        'flac'  => 'audio/flac',
        'mp4'   => 'video/mp4',
        'm4v'   => 'video/mp4',
        'webm'  => 'video/webm',
        'ogv'   => 'video/ogg',
        'm3u8'  => 'application/vnd.apple.mpegurl',
        'pdf'   => 'application/pdf',
        'zip'   => 'application/zip',
        'woff'  => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf'   => 'font/ttf',
        'otf'   => 'font/otf',
        'wasm'  => 'application/wasm'
    ];

    /**
     * Liefert den MIME-Typ zu einem Dateinamen.
     */
    public static function Get(string $FileName): string
    {
        return self::Types[strtolower(pathinfo($FileName, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }
}

/**
 * Token und Prüfungen einer Anfrage.
 */
class RequestCheck
{
    /** Größte Länge einer Antwort auf einen Teilabruf; Player fordern den Rest mit weiteren Teilabrufen an */
    public const MaxRangeLength = 524288;
    /** Standardwert des Spezialschalters ScriptOutputBufferLimit in Byte */
    public const DefaultOutputLimit = 1048576;

    /**
     * Pfade der Visualisierungen neben der Wurzel /. Live geprüft (Chrome, Symcon 9.1): Die Kachel-Visualisierung
     * sendet den Referer http://host:3777/tile/, das WebFront (http://host:3777/#ID) nur http://host:3777/
     * (der Teil nach # wird nie gesendet), auch für Inhalte in iframes (srcdoc). Was unter / ausgeliefert wird
     * (WebFront oder Kachel-Visualisierung), legt der Spezialschalter DefaultVisualization fest; / gilt daher immer.
     */
    public const VisuPaths = ['/tile/'];

    /**
     * Berechnet das Token eines Hooks aus dem Geheimnis der Instanz.
     *
     * @return string 22 Zeichen (Base64url, 128 Bit).
     */
    public static function Token(string $Secret, string $Hook): string
    {
        return rtrim(strtr(base64_encode(substr(hash_hmac('sha256', $Hook, $Secret, true), 0, 16)), '+/', '-_'), '=');
    }

    /**
     * Prüft, ob die Anfrage von einer Seite der Visualisierung desselben Servers stammt (Referer).
     * Nur Komfort für den Browser: Der Referer lässt sich außerhalb eines Browsers fälschen.
     *
     * @param array $Server $_SERVER der Anfrage.
     */
    public static function IsVisuRequest(array $Server): bool
    {
        $Referer = (string) ($Server['HTTP_REFERER'] ?? '');
        $Host = strtolower((string) ($Server['HTTP_HOST'] ?? ''));
        if (($Referer === '') || ($Host === '')) {
            return false;
        }
        if (isset($Server['HTTP_SEC_FETCH_SITE']) && ($Server['HTTP_SEC_FETCH_SITE'] !== 'same-origin')) {
            return false;
        }
        $Parts = parse_url($Referer);
        if (($Parts === false) || !isset($Parts['host'])) {
            return false;
        }
        $RefererHost = strtolower($Parts['host'] . (isset($Parts['port']) ? ':' . $Parts['port'] : ''));
        if ($RefererHost !== $Host) {
            return false;
        }
        $Path = $Parts['path'] ?? '/';
        if (($Path === '/') || ($Path === '/index.html')) {
            return true;
        }
        foreach (self::VisuPaths as $VisuPath) {
            if (str_starts_with($Path . '/', $VisuPath)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Liefert die Adresse des Aufrufers für Debug und Log.
     * Über Symcon Connect kommt jede Anfrage von 127.0.0.1, die echte Adresse steht in X-Forwarded-For (live geprüft).
     * Der Header wird nur bei Anfragen von der eigenen Maschine ausgewertet, sonst ließe er sich von außen fälschen.
     *
     * @param array $Server $_SERVER der Anfrage.
     */
    public static function ClientAddress(array $Server): string
    {
        $Remote = (string) ($Server['REMOTE_ADDR'] ?? '');
        $Forwarded = trim(explode(',', (string) ($Server['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (in_array($Remote, ['127.0.0.1', '::1'], true) && (filter_var($Forwarded, FILTER_VALIDATE_IP) !== false)) {
            return $Forwarded . ' (via ' . $Remote . ')';
        }
        return $Remote;
    }

    /**
     * Wertet einen Range-Header (ein Bereich) aus.
     *
     * @return array{0:int,1:int}|false|null [Start, Ende] inklusive, null = kein/ignorierter Range-Header, false = nicht erfüllbar (416).
     */
    public static function ParseRange(string $Header, int $Size): array|false|null
    {
        if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($Header), $Match) !== 1) {
            return null;
        }
        if (($Match[1] === '') && ($Match[2] === '')) {
            return null;
        }
        if ($Match[1] === '') {
            // Die letzten n Bytes.
            $Length = (int) $Match[2];
            if (($Length === 0) || ($Size === 0)) {
                return false;
            }
            return [max(0, $Size - $Length), $Size - 1];
        }
        $Start = (int) $Match[1];
        $End = ($Match[2] === '') ? $Size - 1 : min((int) $Match[2], $Size - 1);
        if (($Start >= $Size) || ($Start > $End)) {
            return false;
        }
        return [$Start, $End];
    }

    /**
     * Kürzt einen Bereich auf die größte Länge einer Antwort. Der Server darf weniger liefern als angefordert,
     * der Client erkennt es an Content-Range (RFC 9110, 14.2 und 15.3.7).
     *
     * @param array{0:int,1:int} $Range [Start, Ende] inklusive
     * @param int $OutputLimit Größte Ausgabe von Symcon in Byte
     * @return array{0:int,1:int}
     */
    public static function LimitRange(array $Range, int $OutputLimit): array
    {
        return [$Range[0], min($Range[1], $Range[0] + min(self::MaxRangeLength, $OutputLimit) - 1)];
    }
}
