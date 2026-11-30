<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/HTTPServer.php';
require_once __DIR__ . '/../libs/WebHookReceiver.php';

use NetworkToolkit\HTTPServer\ParseResult;
use NetworkToolkit\HTTPServer\RequestParser;
use NetworkToolkit\HTTPServer\ResponseBuilder;
use NetworkToolkit\WebHookReceiver\GUID;
use NetworkToolkit\WebHookReceiver\RequestMatch;
use PHPUnit\Framework\TestCase;

/**
 * Tests von HTTP Server (Parser, Datenfluss mit dem Server-Socket-Stub) und HTTP Request Splitter.
 */
class HTTPServerTest extends TestCase
{
    private const SimpleChildID = '{5E2D9A41-7B3C-4C8E-A1F6-0D9B2E7C4A35}';
    private const RequestChildID = '{7C3E1B52-9A4D-4F6E-8B21-5D0C3A9E7F14}';
    private const IP = '192.168.1.5';

    private int $Socket;
    private int $Server;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/IOStubs/library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestModules/library.json');
        parent::setUp();
        $this->Socket = IPS_CreateInstance(GUID::ServerSocket);
        IPS_SetConfiguration($this->Socket, json_encode(['Open' => true, 'Port' => '8080']));
        IPS_ApplyChanges($this->Socket);
        $this->Server = IPS_CreateInstance(GUID::HTTPServer);
        IPS_ConnectInstance($this->Server, $this->Socket);
        IPS_ApplyChanges($this->Server);
    }

    // --- Parser ---

    public function testParseGet(): void
    {
        $Buffer = "GET /wetter/garten?temp=21.5&hum=55 HTTP/1.1\r\nHost: x\r\nX-Test:  a b \r\n\r\nNEXT";
        $Result = RequestParser::Next($Buffer, self::IP);
        $this->assertSame(ParseResult::Complete, $Result->State);
        $this->assertSame('GET', $Result->Server['REQUEST_METHOD']);
        $this->assertSame('/wetter/garten?temp=21.5&hum=55', $Result->Server['REQUEST_URI']);
        $this->assertSame('/wetter/garten', $Result->Path);
        $this->assertSame(['temp' => '21.5', 'hum' => '55'], $Result->Get);
        $this->assertSame('a b', $Result->Server['HTTP_X_TEST']);
        $this->assertSame(self::IP, $Result->Server['REMOTE_ADDR']);
        $this->assertSame('', $Result->Body);
        $this->assertSame('NEXT', $Buffer);
    }

    public function testParsePostInParts(): void
    {
        $Buffer = "POST /api HTTP/1.1\r\nContent-Type: application/json\r\nContent-Length: 11\r\n\r\n{\"a\":";
        $this->assertSame(ParseResult::Incomplete, RequestParser::Next($Buffer, self::IP)->State);
        $Buffer .= '12345}';
        $Result = RequestParser::Next($Buffer, self::IP);
        $this->assertSame(ParseResult::Complete, $Result->State);
        $this->assertSame('{"a":12345}', $Result->Body);
        $this->assertSame('application/json', $Result->Server['CONTENT_TYPE']);
        $this->assertSame('', $Buffer);
    }

    public function testParseChunked(): void
    {
        $Buffer = "POST / HTTP/1.1\r\nTransfer-Encoding: chunked\r\n\r\n4\r\nWiki\r\n5;ext=1\r\npedia\r\n0\r\nTrailer: x\r\n\r\n";
        $Result = RequestParser::Next($Buffer, self::IP);
        $this->assertSame(ParseResult::Complete, $Result->State);
        $this->assertSame('Wikipedia', $Result->Body);
        $Buffer = "POST / HTTP/1.1\r\nTransfer-Encoding: chunked\r\n\r\n4\r\nWi";
        $this->assertSame(ParseResult::Incomplete, RequestParser::Next($Buffer, self::IP)->State);
    }

    public function testExpectContinue(): void
    {
        $Buffer = "PUT / HTTP/1.1\r\nContent-Length: 3\r\nExpect: 100-continue\r\n\r\n";
        $this->assertSame(ParseResult::Continue, RequestParser::Next($Buffer, self::IP)->State);
        $this->assertSame(ParseResult::Incomplete, RequestParser::Next($Buffer, self::IP, true)->State);
        $Buffer .= 'abc';
        $this->assertSame('abc', RequestParser::Next($Buffer, self::IP, true)->Body);
    }

    public function testBasicCredentials(): void
    {
        $Buffer = "GET / HTTP/1.0\r\nAuthorization: Basic " . base64_encode('user:pa:ss') . "\r\n\r\n";
        $Result = RequestParser::Next($Buffer, self::IP);
        $this->assertSame('user', $Result->Server['PHP_AUTH_USER']);
        $this->assertSame('pa:ss', $Result->Server['PHP_AUTH_PW']);
        $this->assertSame('HTTP/1.0', $Result->Server['SERVER_PROTOCOL']);
    }

    public function testParseErrors(): void
    {
        $Cases = [
            "GARBAGE\r\n\r\n"                                                     => 400,
            "GET / HTTP/2.0\r\n\r\n"                                              => 400,
            "GET / HTTP/1.1\r\nBad Header\r\n\r\n"                                => 400,
            "POST / HTTP/1.1\r\nContent-Length: x\r\n\r\n"                        => 400,
            "POST / HTTP/1.1\r\nContent-Length: 2000000\r\n\r\n"                  => 413,
            "POST / HTTP/1.1\r\nTransfer-Encoding: gzip\r\n\r\n"                  => 501,
            "POST / HTTP/1.1\r\nTransfer-Encoding: chunked\r\n\r\nZZ\r\n"         => 400,
            'GET / HTTP/1.1' . "\r\n" . str_repeat('X-A: b' . "\r\n", 3000)       => 431
        ];
        foreach ($Cases as $Request => $Code) {
            $Buffer = $Request;
            $Result = RequestParser::Next($Buffer, self::IP);
            $this->assertSame(ParseResult::Error, $Result->State, substr($Request, 0, 40));
            $this->assertSame($Code, $Result->Code, substr($Request, 0, 40));
        }
    }

    public function testResponseBuilder(): void
    {
        $Response = ResponseBuilder::Build(200, 'text/plain', 'OK', ["X-A: 1\r\nInjected: 1"]);
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\nContent-Type: text/plain\r\nContent-Length: 2\r\n", $Response);
        $this->assertStringContainsString("\r\nX-A: 1Injected: 1\r\n", $Response);
        $this->assertStringEndsWith("\r\n\r\nOK", $Response);
        $this->assertStringEndsWith("\r\n\r\n", ResponseBuilder::Build(200, 'text/plain', 'OK', [], true));
    }

    // --- Pfad und Query ---

    public function testRequestMatch(): void
    {
        $this->assertSame('', RequestMatch::Path('/wetter', '/wetter', true));
        $this->assertSame('', RequestMatch::Path('/wetter/', 'wetter', false));
        $this->assertSame('/garten', RequestMatch::Path('/Wetter/garten', '/wetter', true));
        $this->assertNull(RequestMatch::Path('/wetter/garten', '/wetter', false));
        $this->assertNull(RequestMatch::Path('/wetterstation', '/wetter', true));
        $this->assertSame('/x', RequestMatch::Path('/x', '', true));
        $this->assertTrue(RequestMatch::Query(['dev' => 'a'], 'dev', 'a'));
        $this->assertTrue(RequestMatch::Query(['dev' => ''], 'dev', ''));
        $this->assertFalse(RequestMatch::Query(['dev' => 'b'], 'dev', 'a'));
        $this->assertFalse(RequestMatch::Query([], 'dev', ''));
        $this->assertTrue(RequestMatch::Query([], '', ''));
    }

    // --- HTTP Server im Datenfluss ---

    public function testStatusAndSummary(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Server)['InstanceStatus']);
        $this->assertSame('HTTP 8080', IPS_GetObject($this->Server)['ObjectSummary']);
    }

    public function testRequestReachesChildrenAndResponse(): void
    {
        $Simple = $this->Child(self::SimpleChildID, $this->Server);
        $this->Clear();
        $this->Receive(1, '');
        $this->Receive(0, "POST /strom HTTP/1.1\r\nContent-Length: 9\r\n\r\n{\"p\":42}");
        $this->assertSame([], $this->Received($Simple));
        $this->Receive(0, "\n");
        $this->assertSame('{"p":42}' . "\n", hex2bin($this->Received($Simple)[0]['Buffer']));
        $Packets = $this->Packets();
        $this->assertCount(2, $Packets);
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $Packets[0]['Buffer']);
        $this->assertStringEndsWith("\r\n\r\nOK", $Packets[0]['Buffer']);
        $this->assertSame(2, $Packets[1]['Type']);
    }

    public function testExpectContinueIsAnswered(): void
    {
        $this->Clear();
        $this->Receive(0, "PUT / HTTP/1.1\r\nContent-Length: 2\r\nExpect: 100-continue\r\n\r\n");
        $Packets = $this->Packets();
        $this->assertSame("HTTP/1.1 100 Continue\r\n\r\n", $Packets[0]['Buffer']);
        $this->Receive(0, 'ok');
        $this->assertStringStartsWith('HTTP/1.1 405 ', $this->Packets()[0]['Buffer']);
    }

    public function testBadRequestClosesConnection(): void
    {
        $this->Clear();
        $this->Receive(0, "NOT HTTP\r\n\r\n");
        $Packets = $this->Packets();
        $this->assertStringStartsWith('HTTP/1.1 400 ', $Packets[0]['Buffer']);
        $this->assertSame(2, $Packets[1]['Type']);
    }

    public function testPathTokenOnServer(): void
    {
        IPS_SetConfiguration($this->Server, json_encode(array_merge(json_decode(IPS_GetConfiguration($this->Server), true), ['Auth' => 2])));
        IPS_ApplyChanges($this->Server);
        $Form = json_decode(IPS\InstanceManager::getInstanceInterface($this->Server)->GetConfigurationForm(), true);
        $Simple = $this->Child(self::SimpleChildID, $this->Server);
        $this->Clear();
        $this->Receive(0, "GET /wrong HTTP/1.1\r\n\r\n");
        $this->assertStringStartsWith('HTTP/1.1 404 ', $this->Packets()[0]['Buffer']);
        $this->assertSame([], $this->Received($Simple));
        $this->assertArrayHasKey('actions', $Form);
    }

    // --- HTTP Request Splitter ---

    public function testRequestSplitter(): void
    {
        $Weather = $this->Splitter(['Path' => '/wetter', 'StripPath' => true]);
        $Power = $this->Splitter(['Path' => '/strom', 'QueryName' => 'zaehler', 'QueryValue' => '1']);
        $WeatherChild = $this->Child(self::RequestChildID, $Weather);
        $WeatherJson = $this->Child(self::SimpleChildID, $Weather);
        $PowerChild = $this->Child(self::SimpleChildID, $Power);
        $this->Clear();
        $this->Receive(0, "GET /wetter/garten?temp=21 HTTP/1.1\r\n\r\n");
        $this->assertSame('/garten', $this->Received($WeatherChild)[0]['Path']);
        $this->assertSame('{"temp":"21"}', hex2bin($this->Received($WeatherJson)[0]['Buffer']));
        $this->assertSame([], $this->Received($PowerChild));
        $this->Receive(0, "GET /strom?zaehler=2 HTTP/1.1\r\n\r\n");
        $this->assertSame([], $this->Received($PowerChild));
        $this->Receive(0, "GET /strom?zaehler=1&p=5 HTTP/1.1\r\n\r\n");
        $this->assertSame('{"zaehler":"1","p":"5"}', hex2bin($this->Received($PowerChild)[0]['Buffer']));
        $this->assertSame('/strom/…?zaehler=1', IPS_GetObject($Power)['ObjectSummary']);
    }

    public function testRequestSplitterPassesChildResponse(): void
    {
        $Splitter = $this->Splitter(['Path' => '/api']);
        $this->Child(self::RequestChildID, $Splitter);
        $this->Clear();
        $this->Receive(0, "GET /api?reply=pong HTTP/1.1\r\n\r\n");
        $Response = $this->Packets()[0]['Buffer'];
        $this->assertStringStartsWith('HTTP/1.1 201 Created', $Response);
        $this->assertStringContainsString('Content-Type: application/json', $Response);
        $this->assertStringEndsWith('{"answer":"pong"}', $Response);
    }

    // --- Hilfsfunktionen ---

    private function Receive(int $Type, string $Data, int $Port = 50001): void
    {
        IPS\InstanceManager::getInstanceInterface($this->Server)->ReceiveData(json_encode([
            'DataID'     => GUID::SocketReceive,
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => self::IP,
            'ClientPort' => $Port
        ]));
    }

    private function Packets(): array
    {
        $Socket = IPS\InstanceManager::getInstanceInterface($this->Socket);
        $Result = [];
        while ($Socket->HasPacket()) {
            $Result[] = $Socket->PopPacket();
        }
        return $Result;
    }

    private function Clear(): void
    {
        $this->Packets();
    }

    private function Child(string $ModuleID, int $Parent): int
    {
        $Child = IPS_CreateInstance($ModuleID);
        IPS_ConnectInstance($Child, $Parent);
        return $Child;
    }

    private function Splitter(array $Config): int
    {
        $Splitter = IPS_CreateInstance(GUID::RequestSplitter);
        IPS_ConnectInstance($Splitter, $this->Server);
        IPS_SetConfiguration($Splitter, json_encode(array_merge(json_decode(IPS_GetConfiguration($Splitter), true), $Config)));
        IPS_ApplyChanges($Splitter);
        return $Splitter;
    }

    private function Received(int $Child): array
    {
        return IPS\InstanceManager::getInstanceInterface($Child)->Received;
    }
}
