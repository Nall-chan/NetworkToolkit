<?php

declare(strict_types=1);

/**
 * Konstanten und Hilfsklassen des WebHook Receiver, ohne Symcon-Abhängigkeit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 */

namespace NetworkToolkit\WebHookReceiver;

/**
 * GUIDs des Moduls und des Datenflusses.
 */
class GUID
{
    /** Modul WebHook Receiver */
    public const Module = '{0563CA7F-C90A-41DC-9F18-9F1D5DA1D00C}';
    /** Einfache Schnittstelle zu den Kindern */
    public const SimpleReceive = '{018EF6B5-AB94-40C6-AA53-46943E824ACF}';
    /** Eigene Schnittstelle zu den Kindern (ganze Anfrage) */
    public const RequestReceive = '{51DAD13C-F793-4E7A-845B-F53DC91877AA}';
    /** Einfache Schnittstelle der Kinder zum Empfänger */
    public const SimpleSend = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';
    /** Eigene Schnittstelle der Kinder zum Empfänger */
    public const RequestSend = '{F900ADD6-3621-4BE5-8698-6F00D623BD49}';
    /** Modul HTTP Server */
    public const HTTPServer = '{E8121497-E0CE-4932-9B9E-F9712854199F}';
    /** Modul HTTP Request Splitter */
    public const RequestSplitter = '{3D651BD4-1C81-4828-90C1-0CBB47B8B2BE}';
    /** Server Socket */
    public const ServerSocket = '{8062CF2B-600E-41D6-AD4B-1BA66C32D6ED}';
    /** Server Socket → Kind (Erweitert Socket) */
    public const SocketReceive = '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}';
    /** Kind → Server Socket (Erweitert Socket) */
    public const SocketSend = '{C8792760-65CF-4C53-B5C7-A30FCC84FEFE}';
}

/**
 * Namen der Eigenschaften.
 */
class Property
{
    /** Name des Hooks (/hook/<Name>) */
    public const Hook = 'Hook';
    /** Nutzdaten für einfache Kinder, siehe Payload */
    public const Payload = 'Payload';
    /** Erlaubte Methoden (JSON-Liste) */
    public const Methods = 'Methods';
    /** Alle Methoden erlauben */
    public const AllowAllMethods = 'AllowAllMethods';
    /** Erlaubte Absender (IP-Adressen oder Netze, durch Komma getrennt), leer = alle */
    public const AllowedNetworks = 'AllowedNetworks';
    /** Authentifizierung, siehe AuthMode */
    public const Auth = 'Auth';
    /** Benutzername für Basic */
    public const Username = 'Username';
    /** Passwort für Basic */
    public const Password = 'Password';
    /** Geheimnis der HMAC-Signatur, leer = keine Prüfung */
    public const SignatureSecret = 'SignatureSecret';
    /** Header mit der HMAC-Signatur */
    public const SignatureHeader = 'SignatureHeader';
    /** Statuscode der Antwort */
    public const ResponseCode = 'ResponseCode';
    /** Content-Type der Antwort */
    public const ResponseType = 'ResponseType';
    /** Text der Antwort */
    public const ResponseBody = 'ResponseBody';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** Geheimnis, aus dem das Token berechnet wird */
    public const TokenSecret = 'TokenSecret';
}

/**
 * Werte der Eigenschaft Payload.
 */
class Payload
{
    /** Body, bei leerem Body die Query als JSON */
    public const Auto = 0;
    /** Nur der Body */
    public const Body = 1;
    /** Nur die Query als JSON */
    public const Query = 2;
    /** Die ganze Anfrage als JSON */
    public const Request = 3;

    /**
     * Baut die Nutzdaten für einfache Kinder.
     *
     * @param int $Mode Wert der Eigenschaft Payload
     * @param array $Request Anfrage, siehe Request::ToArray
     */
    public static function Build(int $Mode, array $Request): string
    {
        $Query = json_encode((object) $Request['Query'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return match ($Mode) {
            self::Body    => $Request['Body'],
            self::Query   => $Query,
            self::Request => json_encode(['Body' => self::ToUTF8($Request['Body'])] + $Request, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            default       => ($Request['Body'] !== '') ? $Request['Body'] : $Query
        };
    }

    /**
     * Body für JSON: ungültiges UTF-8 (Binärdaten) als Base64.
     */
    private static function ToUTF8(string $Body): string
    {
        return mb_check_encoding($Body, 'UTF-8') ? $Body : base64_encode($Body);
    }
}

/**
 * Authentifizierung.
 */
class AuthMode
{
    public const None = 0;
    public const Basic = 1;
    /** Token als erster Pfadteil: /hook/<Name>/<Token> */
    public const PathToken = 2;
    /** Token im Header: Authorization: Bearer <Token> */
    public const BearerToken = 3;
}

/**
 * HTTP-Methoden.
 */
class Method
{
    /** Vorgeschlagene Methoden (die Liste ist erweiterbar) */
    public const All = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
    /** Gültiger Methodenname (HTTP-Token) */
    public const Pattern = '/^[A-Z][A-Z0-9_-]*$/';
    /** Vorgabe */
    public const Default = ['GET', 'POST'];

    /**
     * Zeilen der Liste im Formular (Spalten Method, Allowed).
     *
     * @param string[] $Allowed
     */
    public static function Rows(array $Allowed): array
    {
        return array_map(fn ($Method) => ['Method' => $Method, 'Allowed' => in_array($Method, $Allowed, true)], self::All);
    }

    /**
     * Erlaubte Methoden aus der Eigenschaft (Liste mit Method/Allowed).
     *
     * @return string[]
     */
    public static function Allowed(string $Property): array
    {
        $Rows = json_decode($Property, true);
        if (!is_array($Rows)) {
            return self::Default;
        }
        $Result = [];
        foreach ($Rows as $Row) {
            $Method = strtoupper(trim((string) ($Row['Method'] ?? '')));
            if (($Row['Allowed'] ?? false) && preg_match(self::Pattern, $Method) && !in_array($Method, $Result, true)) {
                $Result[] = $Method;
            }
        }
        return $Result;
    }
}

/**
 * Statuscodes der Instanz.
 */
class Status
{
    /** Slave einer Replikation im StandBy (wie IO-Instanzen von Symcon) */
    public const Standby = 106;
    /** Ungültiger Hook-Name */
    public const InvalidHook = 201;
    /** Ungültiger Eintrag im IP-Filter */
    public const InvalidNetworks = 202;
    /** Basic ohne Benutzername */
    public const MissingUsername = 203;
}

/**
 * Interne Aktionen (RequestAction).
 */
class Action
{
    /** Neues Token erzeugen */
    public const RenewToken = 'RenewToken';
    /** Sichtbarkeit der Felder im Formular anpassen */
    public const UpdateForm = 'UpdateForm';
    /** Popup mit einer Adresse zum Kopieren öffnen */
    public const ShowAddress = 'ShowAddress';
}

/**
 * Eine eingegangene Anfrage.
 */
class Request
{
    /**
     * Liest die Anfrage aus den Server-Variablen.
     *
     * @param array $Server $_SERVER
     * @param array $Get $_GET
     * @param string $Body Roher Body (php://input)
     * @param string $Rest Pfad nach dem Hook (ohne Token)
     * @return array{Method: string, Path: string, Query: array, Headers: array, Body: string, ClientIP: string}
     */
    public static function FromServer(array $Server, array $Get, string $Body, string $Rest): array
    {
        $Headers = [];
        foreach ($Server as $Key => $Value) {
            if (str_starts_with((string) $Key, 'HTTP_')) {
                $Headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr((string) $Key, 5)))))] = (string) $Value;
            } elseif (in_array($Key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $Headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', (string) $Key))))] = (string) $Value;
            }
        }
        // Zugangsdaten nicht an die Kinder weitergeben.
        unset($Headers['Authorization']);
        return [
            'Method'   => strtoupper((string) ($Server['REQUEST_METHOD'] ?? 'GET')),
            'Path'     => $Rest,
            'Query'    => $Get,
            'Headers'  => $Headers,
            'Body'     => $Body,
            'ClientIP' => self::ClientIP($Server)
        ];
    }

    /**
     * Paket der eigenen Schnittstelle zu den Kindern.
     *
     * @param array $Request Anfrage, siehe FromServer
     */
    public static function ToDataFlow(array $Request): array
    {
        return [
            'DataID'   => GUID::RequestReceive,
            'Method'   => $Request['Method'],
            'Path'     => $Request['Path'],
            'Query'    => (object) $Request['Query'],
            'Headers'  => (object) $Request['Headers'],
            'ClientIP' => $Request['ClientIP'],
            'Buffer'   => bin2hex($Request['Body'])
        ];
    }

    /**
     * Anfrage aus einem Paket der eigenen Schnittstelle (Gegenstück zu ToDataFlow).
     *
     * @return array{Method: string, Path: string, Query: array, Headers: array, Body: string, ClientIP: string}
     */
    public static function FromDataFlow(array $Data): array
    {
        return [
            'Method'   => (string) ($Data['Method'] ?? 'GET'),
            'Path'     => (string) ($Data['Path'] ?? ''),
            'Query'    => (array) ($Data['Query'] ?? []),
            'Headers'  => (array) ($Data['Headers'] ?? []),
            'Body'     => (string) @hex2bin((string) ($Data['Buffer'] ?? '')),
            'ClientIP' => (string) ($Data['ClientIP'] ?? '')
        ];
    }

    /**
     * IP-Adresse des Aufrufers. Über Symcon Connect kommt jede Anfrage von 127.0.0.1, die echte Adresse steht
     * in X-Forwarded-For (live geprüft). Der Header zählt nur bei Anfragen von der eigenen Maschine.
     */
    public static function ClientIP(array $Server): string
    {
        $Remote = (string) ($Server['REMOTE_ADDR'] ?? '');
        $Forwarded = trim(explode(',', (string) ($Server['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (in_array($Remote, ['127.0.0.1', '::1'], true) && (filter_var($Forwarded, FILTER_VALIDATE_IP) !== false)) {
            return $Forwarded;
        }
        return $Remote;
    }

    /**
     * Bearer-Token aus dem Header Authorization.
     */
    public static function BearerToken(array $Server): string
    {
        $Header = (string) ($Server['HTTP_AUTHORIZATION'] ?? $Server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        return preg_match('/^Bearer\s+(\S+)$/i', trim($Header), $Match) ? $Match[1] : '';
    }

    /**
     * Wert eines Headers aus $_SERVER (Name wie im HTTP, z.B. X-Hub-Signature-256).
     */
    public static function Header(array $Server, string $Name): string
    {
        return (string) ($Server['HTTP_' . strtoupper(str_replace('-', '_', $Name))] ?? '');
    }
}

/**
 * Erlaubte Absender (IPv4 und IPv6, einzeln oder als Netz in CIDR-Schreibweise).
 */
class IPFilter
{
    /**
     * Zerlegt die Eingabe in Einträge.
     *
     * @return string[]|null null bei einem ungültigen Eintrag
     */
    public static function Parse(string $List): ?array
    {
        $Entries = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $List)), fn ($Entry) => $Entry !== ''));
        foreach ($Entries as $Entry) {
            if (!self::IsValidEntry($Entry)) {
                return null;
            }
        }
        return $Entries;
    }

    /**
     * Prüft, ob die Adresse in einem der Einträge liegt. Eine leere Liste erlaubt alle.
     *
     * @param string[] $Entries
     */
    public static function Allows(array $Entries, string $IP): bool
    {
        if (count($Entries) === 0) {
            return true;
        }
        $Address = @inet_pton($IP);
        if ($Address === false) {
            return false;
        }
        foreach ($Entries as $Entry) {
            [$Network, $Bits] = array_pad(explode('/', $Entry, 2), 2, null);
            $Net = inet_pton($Network);
            if (strlen($Net) !== strlen($Address)) {
                continue;
            }
            $Bits = ($Bits === null) ? strlen($Net) * 8 : (int) $Bits;
            $Bytes = intdiv($Bits, 8);
            if (substr($Net, 0, $Bytes) !== substr($Address, 0, $Bytes)) {
                continue;
            }
            $Remainder = $Bits % 8;
            if ($Remainder === 0) {
                return true;
            }
            $Mask = (0xFF << (8 - $Remainder)) & 0xFF;
            if ((ord($Net[$Bytes]) & $Mask) === (ord($Address[$Bytes]) & $Mask)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ein Eintrag: Adresse oder Adresse/Präfixlänge.
     */
    private static function IsValidEntry(string $Entry): bool
    {
        [$Network, $Bits] = array_pad(explode('/', $Entry, 2), 2, null);
        $Net = @inet_pton($Network);
        if ($Net === false) {
            return false;
        }
        return ($Bits === null) || (ctype_digit($Bits) && ((int) $Bits <= strlen($Net) * 8));
    }
}

/**
 * HMAC-Signatur des Body (z.B. GitHub X-Hub-Signature-256: "sha256=<hex>").
 */
class Signature
{
    /**
     * Prüft die Signatur. Erlaubt sind "sha256=<hex>", "<hex>" und Base64 von HMAC-SHA256.
     */
    public static function Verify(string $Secret, string $Body, string $HeaderValue): bool
    {
        $Value = trim($HeaderValue);
        if (($Secret === '') || ($Value === '')) {
            return false;
        }
        if (stripos($Value, 'sha256=') === 0) {
            $Value = substr($Value, 7);
        }
        $Raw = hash_hmac('sha256', $Body, $Secret, true);
        if (ctype_xdigit($Value) && (strlen($Value) === 64)) {
            return hash_equals(bin2hex($Raw), strtolower($Value));
        }
        return hash_equals(base64_encode($Raw), $Value);
    }
}

/**
 * Antwort an den Aufrufer.
 */
class Response
{
    /**
     * Erste nicht leere Rückgabe eines Kindes. Ein JSON-Objekt mit "Body" (und optional "Code", "ContentType")
     * setzt die ganze Antwort, jeder andere Text wird als Body gesendet.
     *
     * @param array $Results Rückgaben von SendDataToChildren
     * @param array{Code: int, ContentType: string, Body: string} $Default
     * @return array{Code: int, ContentType: string, Body: string}
     */
    public static function FromChildren(array $Results, array $Default): array
    {
        foreach ($Results as $Result) {
            if (!is_string($Result) || ($Result === '')) {
                continue;
            }
            $Data = json_decode($Result, true);
            if (is_array($Data) && array_key_exists('Body', $Data)) {
                return [
                    'Code'        => (int) ($Data['Code'] ?? $Default['Code']),
                    'ContentType' => (string) ($Data['ContentType'] ?? $Default['ContentType']),
                    'Body'        => (string) $Data['Body']
                ];
            }
            return ['Code' => $Default['Code'], 'ContentType' => $Default['ContentType'], 'Body' => $Result];
        }
        return $Default;
    }
}

/**
 * Auswahl von Anfragen nach Pfad und Query-Parameter (HTTP Request Splitter).
 */
class RequestMatch
{
    /**
     * Vereinheitlicht einen Pfad: führender Schrägstrich, kein abschließender (außer /).
     */
    public static function NormalizePath(string $Path): string
    {
        $Path = '/' . trim(trim($Path), '/');
        return $Path;
    }

    /**
     * Prüft den Pfad.
     *
     * @param string $Filter Gewünschter Pfad, leer oder / = alle
     * @param bool $SubPaths Auch Unterpfade (/wetter/garten bei /wetter)
     * @return string|null Restpfad nach dem Filter (für "Pfad abschneiden") oder null, wenn er nicht passt
     */
    public static function Path(string $Path, string $Filter, bool $SubPaths): ?string
    {
        $Path = self::NormalizePath($Path);
        $Filter = self::NormalizePath($Filter);
        if ($Filter === '/') {
            return $Path;
        }
        if (strcasecmp($Path, $Filter) === 0) {
            return '';
        }
        if ($SubPaths && (stripos($Path, $Filter . '/') === 0)) {
            return substr($Path, strlen($Filter));
        }
        return null;
    }

    /**
     * Prüft einen Query-Parameter.
     *
     * @param string $Name Name des Parameters, leer = keine Prüfung
     * @param string $Value Erwarteter Wert, leer = Parameter muss nur vorhanden sein
     */
    public static function Query(array $Query, string $Name, string $Value): bool
    {
        if ($Name === '') {
            return true;
        }
        if (!array_key_exists($Name, $Query)) {
            return false;
        }
        return ($Value === '') || (is_scalar($Query[$Name]) && ((string) $Query[$Name] === $Value));
    }
}
