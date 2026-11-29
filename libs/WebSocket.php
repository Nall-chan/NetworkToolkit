<?php

declare(strict_types=1);

/**
 * Protokoll-Klassen für WebSocket (RFC 6455), ohne Abhängigkeit zu Symcon.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       5.0
 */

namespace NetworkToolkit\WebSocket;

/**
 * Typ eines Paketes im Datenfluss Extended (Socket).
 */
class SocketType
{
    public const Data = 0;
    public const Connected = 1;
    public const Disconnected = 2;

    /**
     * Liefert den Klartext zu einem Pakettyp.
     */
    public static function ToString(int $Type): string
    {
        return match ($Type) {
            self::Data         => 'Data',
            self::Connected    => 'Connected',
            self::Disconnected => 'Disconnected',
            default            => 'Unknown (' . $Type . ')'
        };
    }
}

/**
 * Verbindungszustand eines Clients.
 */
class State
{
    /** TCP verbunden, noch kein HTTP-Request */
    public const Init = 0;
    /** WebSocket-Verbindung aufgebaut */
    public const Connected = 1;
    /** Server hat Close gesendet und wartet auf die Antwort */
    public const CloseSent = 2;
    /** Verbindung beendet, TCP wird getrennt */
    public const Closed = 3;

    /**
     * Liefert den Klartext zu einem Zustand.
     */
    public static function ToString(int $State): string
    {
        return match ($State) {
            self::Init      => 'Handshake',
            self::Connected => 'Connected',
            self::CloseSent => 'Closing',
            self::Closed    => 'Closed',
            default         => 'Unknown (' . $State . ')'
        };
    }
}

/**
 * OpCodes eines WebSocket-Frames (RFC 6455, 5.2).
 */
class OpCode
{
    public const Continuation = 0x0;
    public const Text = 0x1;
    public const Binary = 0x2;
    public const Close = 0x8;
    public const Ping = 0x9;
    public const Pong = 0xA;

    /**
     * True bei Control-Frames (Close, Ping, Pong).
     */
    public static function IsControl(int $OpCode): bool
    {
        return ($OpCode & 0x8) === 0x8;
    }

    /**
     * True, wenn der OpCode in RFC 6455 definiert ist.
     */
    public static function IsValid(int $OpCode): bool
    {
        return in_array($OpCode, [self::Continuation, self::Text, self::Binary, self::Close, self::Ping, self::Pong], true);
    }

    /**
     * Liefert den Klartext zu einem OpCode.
     */
    public static function ToString(int $OpCode): string
    {
        return match ($OpCode) {
            self::Continuation => 'Continuation',
            self::Text         => 'Text',
            self::Binary       => 'Binary',
            self::Close        => 'Close',
            self::Ping         => 'Ping',
            self::Pong         => 'Pong',
            default            => sprintf('0x%X', $OpCode)
        };
    }
}

/**
 * Statuscodes eines Close-Frames (RFC 6455, 7.4.1).
 */
class CloseCode
{
    public const Normal = 1000;
    public const GoingAway = 1001;
    public const ProtocolError = 1002;
    public const UnsupportedData = 1003;
    public const NoStatus = 1005;
    public const InvalidPayload = 1007;
    public const PolicyViolation = 1008;
    public const MessageTooBig = 1009;
    public const InternalError = 1011;

    /**
     * Prüft, ob ein empfangener Statuscode gesendet werden darf (RFC 6455, 7.4).
     */
    public static function IsValidReceived(int $Code): bool
    {
        if (in_array($Code, [1000, 1001, 1002, 1003, 1007, 1008, 1009, 1010, 1011, 1012, 1013, 1014], true)) {
            return true;
        }
        return ($Code >= 3000) && ($Code <= 4999);
    }
}

/**
 * HTTP-Statuscodes für den Handshake.
 */
class HttpStatus
{
    public const SwitchingProtocols = 101;
    public const BadRequest = 400;
    public const Unauthorized = 401;
    public const Forbidden = 403;
    public const NotFound = 404;
    public const MethodNotAllowed = 405;
    public const UpgradeRequired = 426;
    public const HeaderTooLarge = 431;

    /**
     * Liefert die Statuszeile ohne Protokoll, z.B. '404 Not Found'.
     */
    public static function ToString(int $Code): string
    {
        return $Code . ' ' . match ($Code) {
            self::SwitchingProtocols => 'Switching Protocols',
            self::BadRequest         => 'Bad Request',
            self::Unauthorized       => 'Unauthorized',
            self::Forbidden          => 'Forbidden',
            self::NotFound           => 'Not Found',
            self::MethodNotAllowed   => 'Method Not Allowed',
            self::UpgradeRequired    => 'Upgrade Required',
            self::HeaderTooLarge     => 'Request Header Fields Too Large',
            default                  => 'Error'
        };
    }
}

/**
 * Verletzung des Protokolls, enthält den Close-Code für die Antwort.
 */
class ProtocolException extends \Exception
{
    /** Variabler Teil der Meldung (z.B. empfangener Code), nicht übersetzt */
    public string $Detail = '';

    /**
     * @param string $Message Fester, übersetzbarer Fehlertext.
     * @param int    $Code    Close-Code, mit dem die Verbindung beendet wird.
     * @param string $Detail  Variabler Teil der Meldung.
     */
    public function __construct(string $Message, int $Code, string $Detail = '')
    {
        parent::__construct($Message, $Code);
        $this->Detail = $Detail;
    }
}

/**
 * Ein einzelner WebSocket-Frame.
 */
class Frame
{
    /** Länge eines Control-Frame-Payloads (RFC 6455, 5.5) */
    public const MaxControlPayload = 125;

    public bool $Fin = true;
    public int $OpCode = OpCode::Text;
    public bool $Masked = false;
    public string $Payload = '';

    /**
     * Erzeugt einen Frame.
     */
    public function __construct(int $OpCode = OpCode::Text, string $Payload = '', bool $Fin = true)
    {
        $this->OpCode = $OpCode;
        $this->Payload = $Payload;
        $this->Fin = $Fin;
    }

    /**
     * Liest einen kompletten Frame vom Anfang des Puffers und entfernt ihn dort.
     *
     * @param string $Buffer         Empfangene Rohdaten, wird um den gelesenen Frame gekürzt.
     * @param int    $MaxPayload     Maximale Länge des Payloads.
     * @param bool   $RequireMasked  True, wenn der Frame maskiert sein muss (Client zu Server).
     *
     * @throws ProtocolException Bei einer Verletzung des Protokolls.
     *
     * @return Frame|null Der Frame oder null, wenn noch nicht genug Daten vorliegen.
     */
    public static function Parse(string &$Buffer, int $MaxPayload, bool $RequireMasked = true): ?self
    {
        $Length = strlen($Buffer);
        if ($Length < 2) {
            return null;
        }
        $Byte0 = ord($Buffer[0]);
        $Byte1 = ord($Buffer[1]);
        if (($Byte0 & 0x70) !== 0) {
            throw new ProtocolException('RSV bits set', CloseCode::ProtocolError);
        }
        $Frame = new self($Byte0 & 0x0F, '', ($Byte0 & 0x80) === 0x80);
        if (!OpCode::IsValid($Frame->OpCode)) {
            throw new ProtocolException('Unknown opcode', CloseCode::ProtocolError, OpCode::ToString($Frame->OpCode));
        }
        $Frame->Masked = ($Byte1 & 0x80) === 0x80;
        if ($RequireMasked && !$Frame->Masked) {
            throw new ProtocolException('Client frame not masked', CloseCode::ProtocolError);
        }
        $PayloadLength = $Byte1 & 0x7F;
        $Offset = 2;
        if ($PayloadLength === 126) {
            if ($Length < 4) {
                return null;
            }
            $PayloadLength = unpack('n', substr($Buffer, 2, 2))[1];
            $Offset = 4;
        } elseif ($PayloadLength === 127) {
            if ($Length < 10) {
                return null;
            }
            $PayloadLength = unpack('J', substr($Buffer, 2, 8))[1];
            if ($PayloadLength < 0) {
                throw new ProtocolException('Invalid payload length', CloseCode::ProtocolError);
            }
            $Offset = 10;
        }
        if (OpCode::IsControl($Frame->OpCode)) {
            if (!$Frame->Fin || ($PayloadLength > self::MaxControlPayload)) {
                throw new ProtocolException('Invalid control frame', CloseCode::ProtocolError);
            }
        }
        if ($PayloadLength > $MaxPayload) {
            throw new ProtocolException('Payload too big', CloseCode::MessageTooBig);
        }
        $MaskKey = '';
        if ($Frame->Masked) {
            $MaskKey = substr($Buffer, $Offset, 4);
            $Offset += 4;
        }
        if ($Length < $Offset + $PayloadLength) {
            return null;
        }
        $Payload = (string) substr($Buffer, $Offset, $PayloadLength);
        if ($Frame->Masked && ($PayloadLength > 0)) {
            $Payload = self::ApplyMask($Payload, $MaskKey);
        }
        $Frame->Payload = $Payload;
        $Buffer = (string) substr($Buffer, $Offset + $PayloadLength);
        return $Frame;
    }

    /**
     * Maskiert bzw. demaskiert einen Payload (XOR mit dem 4 Byte langen Schlüssel).
     */
    public static function ApplyMask(string $Payload, string $MaskKey): string
    {
        $Length = strlen($Payload);
        $Key = str_repeat($MaskKey, intdiv($Length, 4) + 1);
        return $Payload ^ substr($Key, 0, $Length);
    }

    /**
     * Liefert den Frame als Byte-String.
     *
     * @param string|null $MaskKey Schlüssel zum Maskieren (nur Client zu Server), null = unmaskiert.
     */
    public function Encode(?string $MaskKey = null): string
    {
        $Data = chr(($this->Fin ? 0x80 : 0x00) | ($this->OpCode & 0x0F));
        $Length = strlen($this->Payload);
        $MaskBit = is_null($MaskKey) ? 0x00 : 0x80;
        if ($Length > 0xFFFF) {
            $Data .= chr($MaskBit | 127) . pack('J', $Length);
        } elseif ($Length > 125) {
            $Data .= chr($MaskBit | 126) . pack('n', $Length);
        } else {
            $Data .= chr($MaskBit | $Length);
        }
        if (is_null($MaskKey)) {
            return $Data . $this->Payload;
        }
        return $Data . $MaskKey . self::ApplyMask($this->Payload, $MaskKey);
    }

    /**
     * Erzeugt den Payload eines Close-Frames.
     */
    public static function ClosePayload(int $Code, string $Reason = ''): string
    {
        return pack('n', $Code) . substr($Reason, 0, self::MaxControlPayload - 2);
    }
}

/**
 * Ergebnis der Auswertung eines HTTP-Upgrade-Requests.
 */
class HandshakeRequest
{
    /** HTTP-Status der Antwort, 101 bei Erfolg */
    public int $Status = HttpStatus::BadRequest;
    /** Grund der Ablehnung, fester übersetzbarer Text */
    public string $Error = '';
    /** Variabler Teil des Grundes (z.B. Pfad oder Origin), nicht übersetzt */
    public string $Detail = '';
    public string $Method = '';
    public string $Path = '';
    public string $Query = '';
    /** @var array<string,string> Header mit Namen in Kleinbuchstaben */
    public array $Headers = [];
    /** Ausgewähltes Subprotokoll, leer wenn keins */
    public string $Protocol = '';
}

/**
 * Auswertung des Handshakes und Aufbau der HTTP-Antwort (RFC 6455, 4.2).
 */
class Handshake
{
    public const Guid = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';
    public const MaxHeaderSize = 8192;
    public const ServerName = 'Network Toolkit WebSocket Server';

    /**
     * Prüft, ob der Puffer einen vollständigen HTTP-Header enthält.
     *
     * @return int Länge des Headers inkl. Leerzeile, 0 wenn unvollständig, -1 wenn zu groß.
     */
    public static function HeaderLength(string $Buffer): int
    {
        $Pos = strpos($Buffer, "\r\n\r\n");
        if ($Pos === false) {
            return (strlen($Buffer) > self::MaxHeaderSize) ? -1 : 0;
        }
        if ($Pos + 4 > self::MaxHeaderSize) {
            return -1;
        }
        return $Pos + 4;
    }

    /**
     * Liest den HTTP-Header.
     */
    public static function Parse(string $Header): HandshakeRequest
    {
        $Request = new HandshakeRequest();
        $Lines = explode("\r\n", rtrim($Header, "\r\n"));
        $RequestLine = array_shift($Lines);
        if (!preg_match('/^([A-Z]+) (\S+) HTTP\/(\d\.\d)$/', (string) $RequestLine, $Match)) {
            $Request->Error = 'Invalid request line';
            return $Request;
        }
        $Request->Method = $Match[1];
        $Target = $Match[2];
        $Version = $Match[3];
        $QueryPos = strpos($Target, '?');
        if ($QueryPos === false) {
            $Request->Path = $Target;
        } else {
            $Request->Path = substr($Target, 0, $QueryPos);
            $Request->Query = substr($Target, $QueryPos + 1);
        }
        foreach ($Lines as $Line) {
            $Pos = strpos($Line, ':');
            if ($Pos === false) {
                continue;
            }
            $Name = strtolower(trim(substr($Line, 0, $Pos)));
            $Value = trim(substr($Line, $Pos + 1));
            // Mehrfach vorhandene Header werden nach RFC 7230 mit Komma zusammengefasst.
            $Request->Headers[$Name] = isset($Request->Headers[$Name]) ? $Request->Headers[$Name] . ', ' . $Value : $Value;
        }
        if ($Request->Method !== 'GET') {
            $Request->Status = HttpStatus::MethodNotAllowed;
            $Request->Error = 'Method not allowed';
            return $Request;
        }
        if (version_compare($Version, '1.1', '<')) {
            $Request->Error = 'HTTP version too old';
            return $Request;
        }
        if (!self::HasToken($Request->Headers['upgrade'] ?? '', 'websocket')) {
            $Request->Status = HttpStatus::UpgradeRequired;
            $Request->Error = 'Upgrade: websocket missing';
            return $Request;
        }
        if (!self::HasToken($Request->Headers['connection'] ?? '', 'upgrade')) {
            $Request->Error = 'Connection: Upgrade missing';
            return $Request;
        }
        if (!self::HasToken($Request->Headers['sec-websocket-version'] ?? '', '13')) {
            $Request->Status = HttpStatus::UpgradeRequired;
            $Request->Error = 'Sec-WebSocket-Version 13 missing';
            return $Request;
        }
        $Key = base64_decode($Request->Headers['sec-websocket-key'] ?? '', true);
        if (($Key === false) || (strlen($Key) !== 16)) {
            $Request->Error = 'Sec-WebSocket-Key invalid';
            return $Request;
        }
        $Request->Status = HttpStatus::SwitchingProtocols;
        return $Request;
    }

    /**
     * Prüft, ob eine kommagetrennte Header-Liste ein Token enthält (ohne Groß-/Kleinschreibung).
     */
    public static function HasToken(string $HeaderValue, string $Token): bool
    {
        return in_array(strtolower($Token), self::SplitList(strtolower($HeaderValue)), true);
    }

    /**
     * Zerlegt eine kommagetrennte Liste, leere Einträge entfallen.
     *
     * @return string[]
     */
    public static function SplitList(string $List): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $List)), 'strlen'));
    }

    /**
     * Wählt das erste vom Client angefragte Subprotokoll, welches der Server anbietet.
     *
     * @param string   $Requested Wert des Headers Sec-WebSocket-Protocol.
     * @param string[] $Offered   Vom Server angebotene Subprotokolle.
     *
     * @return string|null Das Subprotokoll, '' wenn keins angefragt wurde, null wenn keins passt.
     */
    public static function SelectProtocol(string $Requested, array $Offered): ?string
    {
        $RequestedList = self::SplitList($Requested);
        if (count($RequestedList) === 0) {
            return '';
        }
        foreach ($RequestedList as $Protocol) {
            if (in_array($Protocol, $Offered, true)) {
                return $Protocol;
            }
        }
        return null;
    }

    /**
     * Berechnet Sec-WebSocket-Accept aus Sec-WebSocket-Key.
     */
    public static function AcceptKey(string $Key): string
    {
        return base64_encode(sha1(trim($Key) . self::Guid, true));
    }

    /**
     * Prüft die Basic-Authentifizierung zeitkonstant.
     */
    public static function CheckBasicAuth(string $AuthorizationHeader, string $Username, string $Password): bool
    {
        if (!preg_match('/^Basic\s+(\S+)$/i', trim($AuthorizationHeader), $Match)) {
            return false;
        }
        return hash_equals(base64_encode($Username . ':' . $Password), $Match[1]);
    }

    /**
     * Baut die HTTP-Antwort für einen erfolgreichen Handshake.
     */
    public static function BuildAcceptResponse(HandshakeRequest $Request, int $Now): string
    {
        $Header = [
            'HTTP/1.1 ' . HttpStatus::ToString(HttpStatus::SwitchingProtocols),
            'Date: ' . gmdate('D, d M Y H:i:s', $Now) . ' GMT',
            'Server: ' . self::ServerName,
            'Upgrade: websocket',
            'Connection: Upgrade',
            'Sec-WebSocket-Accept: ' . self::AcceptKey($Request->Headers['sec-websocket-key'])
        ];
        if ($Request->Protocol !== '') {
            $Header[] = 'Sec-WebSocket-Protocol: ' . $Request->Protocol;
        }
        return implode("\r\n", $Header) . "\r\n\r\n";
    }

    /**
     * Baut eine HTTP-Fehlerantwort.
     */
    public static function BuildErrorResponse(int $Status, int $Now): string
    {
        $Body = HttpStatus::ToString($Status);
        $Header = [
            'HTTP/1.1 ' . HttpStatus::ToString($Status),
            'Date: ' . gmdate('D, d M Y H:i:s', $Now) . ' GMT',
            'Server: ' . self::ServerName,
            'Content-Type: text/plain',
            'Content-Length: ' . strlen($Body),
            'Connection: close'
        ];
        if ($Status === HttpStatus::Unauthorized) {
            $Header[] = 'WWW-Authenticate: Basic realm="WebSocket"';
        }
        if ($Status === HttpStatus::UpgradeRequired) {
            $Header[] = 'Upgrade: websocket';
            $Header[] = 'Sec-WebSocket-Version: 13';
        }
        return implode("\r\n", $Header) . "\r\n\r\n" . $Body;
    }

    /**
     * Ersetzt die Zugangsdaten im Header für das Debug.
     */
    public static function MaskCredentials(string $Header): string
    {
        return (string) preg_replace('/^(Authorization:[ \t]*\S+[ \t]+)[^\r\n]*/mi', '$1***', $Header);
    }
}

/**
 * Zustand einer Client-Verbindung.
 */
class Client
{
    public string $IP;
    public int $Port;
    public int $State = State::Init;
    /** Noch nicht verarbeitete Rohdaten vom Socket */
    public string $ReceiveBuffer = '';
    /** OpCode der aktuell fragmentiert empfangenen Nachricht, 0 = keine */
    public int $FragmentOpCode = 0;
    /** Bisher empfangene Fragmente */
    public string $FragmentBuffer = '';
    /** OpCode der letzten empfangenen Nachricht, wird für Antworten ohne eigenen Typ genutzt */
    public int $LastOpCode = OpCode::Text;
    /** Zeitpunkt des Verbindungsaufbaus */
    public int $ConnectedSince = 0;
    /** Letzter Empfang von Daten */
    public int $LastActivity = 0;
    /** Zeitpunkt des letzten unbeantworteten Pings, 0 = keiner */
    public int $PingSent = 0;
    /** True, sobald ein Pong empfangen wurde (für WSS_SendPing) */
    public bool $PongReceived = false;
    /** Payload des zuletzt empfangenen Pong */
    public string $PongPayload = '';
    /** Zeitpunkt des Close vom Server, 0 = keiner */
    public int $CloseSent = 0;
    /** Ausgehandeltes Subprotokoll */
    public string $Protocol = '';
    /** Pfad samt Query ab der im Server eingestellten URI, z.B. /kueche?token=1 (mindestens /) */
    public string $URI = '/';

    /**
     * Erzeugt einen Client.
     */
    public function __construct(string $IP, int $Port)
    {
        $this->IP = $IP;
        $this->Port = $Port;
    }

    /**
     * Schlüssel des Clients in der Liste.
     */
    public static function Key(string $IP, int $Port): string
    {
        return $IP . ':' . $Port;
    }

    /**
     * Liefert den Pfad der URI ohne Query und ohne abschließenden Schrägstrich (/kueche, mindestens /).
     */
    public function URIPath(): string
    {
        return self::NormalizePath(explode('?', $this->URI, 2)[0]);
    }

    /**
     * Bringt einen Pfad in die Form /a/b (führender, kein abschließender Schrägstrich).
     */
    public static function NormalizePath(string $Path): string
    {
        return '/' . trim(trim($Path), '/');
    }

    /**
     * Liefert IP:Port für Debug und Log, IPv6-Adressen in eckigen Klammern ([::1]:50000).
     */
    public function Name(): string
    {
        return (str_contains($this->IP, ':') ? '[' . $this->IP . ']' : $this->IP) . ':' . $this->Port;
    }
}

/**
 * Liste aller Clients, Schlüssel ist IP:Port.
 */
class ClientList
{
    /** @var array<string,Client> */
    private array $Items = [];

    /**
     * Fügt einen Client hinzu oder ersetzt ihn.
     */
    public function Update(Client $Client): void
    {
        $this->Items[Client::Key($Client->IP, $Client->Port)] = $Client;
    }

    /**
     * Entfernt einen Client.
     */
    public function Remove(string $IP, int $Port): void
    {
        unset($this->Items[Client::Key($IP, $Port)]);
    }

    /**
     * Liefert einen Client oder null.
     */
    public function Get(string $IP, int $Port): ?Client
    {
        return $this->Items[Client::Key($IP, $Port)] ?? null;
    }

    /**
     * Liefert alle Clients.
     *
     * @return Client[]
     */
    public function GetAll(): array
    {
        return array_values($this->Items);
    }

    /**
     * Liefert alle verbundenen Clients, optional gefiltert nach IP und Port (Port 0 = alle Ports).
     *
     * @return Client[]
     */
    public function GetConnected(string $IP = '', int $Port = 0, string $URIPath = ''): array
    {
        return array_values(array_filter($this->Items, static function (Client $Client) use ($IP, $Port, $URIPath): bool
        {
            if ($Client->State !== State::Connected) {
                return false;
            }
            if (($URIPath !== '') && ($Client->URIPath() !== $URIPath)) {
                return false;
            }
            if (($IP !== '') && ($Client->IP !== $IP)) {
                return false;
            }
            return ($Port === 0) || ($Client->Port === $Port);
        }));
    }

    /**
     * Anzahl der Clients.
     */
    public function Count(): int
    {
        return count($this->Items);
    }
}
