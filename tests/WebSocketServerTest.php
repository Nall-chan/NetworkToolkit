<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';

use NetworkToolkit\WebSocket\Frame;
use NetworkToolkit\WebSocket\OpCode;
use PHPUnit\Framework\TestCase;

/**
 * Datenfluss-Tests des WebSocket-Servers mit dem Server-Socket-Stub.
 */
class WebSocketServerTest extends TestCase
{
    private const ServerID = '{7869923C-6E1D-4E66-A0BD-627FAD1679C2}';
    private const ServerSocketID = '{8062CF2B-600E-41D6-AD4B-1BA66C32D6ED}';
    private const IP = '192.168.1.50';
    private const Port = 50123;
    private const MaskKey = "\x37\xfa\x21\x3d";

    private int $ServerSocket;
    private int $Server;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/IOStubs/library.json');
        parent::setUp();
        $this->ServerSocket = IPS_CreateInstance(self::ServerSocketID);
        IPS_SetConfiguration($this->ServerSocket, json_encode(['Open' => true, 'Port' => '8080']));
        IPS_ApplyChanges($this->ServerSocket);
        $this->Server = IPS_CreateInstance(self::ServerID);
        IPS_ConnectInstance($this->Server, $this->ServerSocket);
        IPS_SetConfiguration($this->Server, json_encode(['URI' => '/ws']));
        IPS_ApplyChanges($this->Server);
    }

    public function testStatusAndSummary(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Server)['InstanceStatus']);
    }

    public function testHandshakeAccepted(): void
    {
        $this->Connect();
        $Packet = $this->PopParent();
        $this->assertSame(0, $Packet['Type']);
        $this->assertStringStartsWith("HTTP/1.1 101 Switching Protocols\r\n", $Packet['Data']);
        $this->assertStringContainsString('Sec-WebSocket-Accept: s3pPLMBiTxaQ9kYGzzhZRbK+xOo=', $Packet['Data']);
        $Clients = $this->Intf()->GetClients();
        $this->assertCount(1, $Clients);
        $this->assertSame('Connected', $Clients[0]['State']);
    }

    public function testHandshakeInTwoParts(): void
    {
        $Request = $this->Request('/ws');
        $this->Receive(1, '');
        $this->Receive(0, substr($Request, 0, 20));
        $this->assertFalse($this->ServerSocketIntf()->HasPacket());
        $this->Receive(0, substr($Request, 20));
        $this->assertStringStartsWith('HTTP/1.1 101', $this->PopParent()['Data']);
    }

    public function testWrongUriIsRejected(): void
    {
        $this->Receive(1, '');
        $this->Receive(0, $this->Request('/other'));
        $this->assertStringStartsWith('HTTP/1.1 404', $this->PopParent()['Data']);
        $this->assertSame(2, $this->PopParent()['Type']);
        $this->assertCount(0, $this->Intf()->GetClients());
    }

    public function testErrorsAreLoggedButNotConnections(): void
    {
        IPS\LogServer::reset();
        // Normaler Aufbau und Abbau: nichts im Log, das meldet der Server Socket selbst.
        $this->Connect();
        $this->Receive(0, (new Frame(OpCode::Close, Frame::ClosePayload(1000)))->Encode(self::MaskKey));
        $this->Receive(2, '');
        $this->assertSame([], IPS\LogServer::getLogMessages((string) $this->Server));
        // Abgelehnter Handshake und Protokollfehler: als Fehler im Log.
        $this->Receive(1, '');
        $this->Receive(0, $this->Request('/other'));
        $this->Receive(2, '');
        $this->Connect();
        $this->Receive(0, (new Frame(OpCode::Text, 'x'))->Encode());
        $Log = IPS\LogServer::getLogMessages((string) $this->Server);
        $this->assertCount(2, $Log);
        $this->assertSame([KL_ERROR, KL_ERROR], array_column($Log, 'Type'));
        $Intf = $this->Intf();
        $this->assertSame('[' . self::IP . ':' . self::Port . '] ' . sprintf($Intf->Translate('Connection rejected (%s): %s'), '404 Not Found', $Intf->Translate('Wrong URI') . ' (/other)'), $Log[0]['Message']);
        $this->assertStringContainsString($Intf->Translate('Client frame not masked'), $Log[1]['Message']);
    }

    public function testDataAfterDisconnectIsDiscarded(): void
    {
        IPS\LogServer::reset();
        $this->Connect();
        $this->Receive(2, '');
        // Verspätetes Paket nach „getrennt“: kein neuer Client, kein Handshake-Timeout im Log.
        $this->Receive(0, (new Frame(OpCode::Text, 'spät'))->Encode(self::MaskKey));
        $this->assertCount(0, $this->Intf()->GetClients());
        $this->assertSame([], IPS\LogServer::getLogMessages((string) $this->Server));
        // Eine HTTP-Anfrage einer unbekannten Verbindung wird weiterhin angenommen.
        $this->ClearParent();
        $this->Receive(0, $this->Request('/ws'));
        $this->assertStringStartsWith('HTTP/1.1 101', $this->PopParent()['Data']);
    }

    public function testIPv6Client(): void
    {
        $IPv6 = ['ClientIP' => '::1', 'ClientPort' => 4711, 'DataID' => '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}'];
        $this->Intf()->ReceiveData(json_encode($IPv6 + ['Type' => 1, 'Buffer' => '']));
        $this->Intf()->ReceiveData(json_encode($IPv6 + ['Type' => 0, 'Buffer' => bin2hex($this->Request('/ws'))]));
        $this->assertStringStartsWith('HTTP/1.1 101', $this->PopParent()['Data']);
        $this->Intf()->ReceiveData(json_encode($IPv6 + ['Type' => 0, 'Buffer' => bin2hex((new Frame(OpCode::Ping, 'v6'))->Encode(self::MaskKey))]));
        $Packet = $this->PopParent();
        $this->assertSame('::1', $Packet['ClientIP']);
        $this->assertSame(OpCode::Pong, Frame::Parse($Packet['Data'], 1000, false)->OpCode);
        $this->Intf()->ReceiveData(json_encode($IPv6 + ['Type' => 2, 'Buffer' => '']));
        $this->assertCount(0, $this->Intf()->GetClients());
    }

    public function testSubPathsAndURIFilter(): void
    {
        $Child = IPS_CreateInstance('{FC11DB7C-4999-4EA7-B57A-82A878ADD273}');
        IPS_ConnectInstance($Child, $this->Server);
        $this->Intf()->MessageSink(0, $this->Server, FM_CHILDADDED, [$Child]);
        IPS_EnableDebug($Child, 60);
        // Eingestellt ist /ws: Unterpfade werden angenommen, /wsx nicht.
        $this->ConnectPort(50001, '/ws/kueche?token=1');
        $this->assertStringStartsWith('HTTP/1.1 101', $this->PopParent()['Data']);
        $this->ConnectPort(50002, '/ws/bad/');
        $this->assertStringStartsWith('HTTP/1.1 101', $this->PopParent()['Data']);
        $this->ConnectPort(50003, '/wsx');
        $this->assertStringStartsWith('HTTP/1.1 404', $this->PopParent()['Data']);
        $this->ClearParent();
        $URIs = array_column($this->Intf()->GetClients(), 'URI', 'Port');
        $this->assertSame([50001 => '/kueche?token=1', 50002 => '/bad'], $URIs);
        // URI im Paket an die WebSocket-Schnittstelle.
        $this->ReceivePort(50001, 0, (new Frame(OpCode::Text, 'Hallo'))->Encode(self::MaskKey));
        $Messages = array_column(IPS\DebugServer::getDebugMessages($Child), 'Data', 'Message');
        $this->assertSame('Hallo', $Messages['Receive ' . self::IP . ':50001 /kueche?token=1 Type 0 FrameTyp 1'] ?? null);
        // Rundruf nur an Clients unter /kueche.
        $this->Intf()->ForwardData(json_encode([
            'DataID'     => '{714B71FB-3D11-41D1-AFAC-E06F1E983E09}',
            'ClientIP'   => '',
            'ClientPort' => 0,
            'FrameTyp'   => OpCode::Text,
            'Fin'        => true,
            'URI'        => '/kueche/',
            'Buffer'     => bin2hex('nur Küche')
        ]));
        $Packet = $this->PopParent();
        $this->assertSame(50001, $Packet['ClientPort']);
        $this->assertFalse($this->ServerSocketIntf()->HasPacket());
    }

    public function testBasicAuth(): void
    {
        IPS_SetConfiguration($this->Server, json_encode(['BasisAuth' => true, 'Username' => 'user', 'Password' => 'secret']));
        IPS_ApplyChanges($this->Server);
        $this->Receive(1, '');
        $this->Receive(0, $this->Request('/ws'));
        $this->assertStringStartsWith('HTTP/1.1 401', $this->PopParent()['Data']);
        $this->ClearParent();
        $this->Receive(1, '');
        $this->Receive(0, $this->Request('/ws', ['Authorization: Basic ' . base64_encode('user:secret')]));
        $this->assertStringStartsWith('HTTP/1.1 101', $this->PopParent()['Data']);
    }

    public function testPingIsAnswered(): void
    {
        $this->Connect();
        $this->PopParent();
        $this->Receive(0, (new Frame(OpCode::Ping, 'abc'))->Encode(self::MaskKey));
        $Buffer = $this->PopParent()['Data'];
        $Frame = Frame::Parse($Buffer, 1000, false);
        $this->assertSame(OpCode::Pong, $Frame->OpCode);
        $this->assertSame('abc', $Frame->Payload);
    }

    public function testFragmentedMessageInSplitPackets(): void
    {
        $this->Connect();
        $this->PopParent();
        $Data = (new Frame(OpCode::Text, 'Hel', false))->Encode(self::MaskKey) . (new Frame(OpCode::Continuation, 'lo'))->Encode(self::MaskKey);
        // Antwort per Socket-Schnittstelle: OpCode der letzten Nachricht (Text) wird übernommen.
        $this->Receive(0, substr($Data, 0, 5));
        $this->Receive(0, substr($Data, 5));
        $this->Intf()->ForwardData(json_encode([
            'DataID'     => '{C8792760-65CF-4C53-B5C7-A30FCC84FEFE}',
            'Type'       => 0,
            'Buffer'     => bin2hex('World'),
            'ClientIP'   => self::IP,
            'ClientPort' => self::Port
        ]));
        $Buffer = $this->PopParent()['Data'];
        $Frame = Frame::Parse($Buffer, 1000, false);
        $this->assertSame(OpCode::Text, $Frame->OpCode);
        $this->assertSame('World', $Frame->Payload);
    }

    public function testUnmaskedFrameClosesConnection(): void
    {
        $this->Connect();
        $this->PopParent();
        $this->Receive(0, (new Frame(OpCode::Text, 'Hello'))->Encode());
        $Buffer = $this->PopParent()['Data'];
        $Frame = Frame::Parse($Buffer, 1000, false);
        $this->assertSame(OpCode::Close, $Frame->OpCode);
        $this->assertSame(pack('n', 1002), $Frame->Payload);
        $this->assertSame(2, $this->PopParent()['Type']);
        $this->assertCount(0, $this->Intf()->GetClients());
    }

    public function testCloseFromClientIsAnswered(): void
    {
        $this->Connect();
        $this->PopParent();
        $this->Receive(0, (new Frame(OpCode::Close, Frame::ClosePayload(1000, 'bye')))->Encode(self::MaskKey));
        $Buffer = $this->PopParent()['Data'];
        $Frame = Frame::Parse($Buffer, 1000, false);
        $this->assertSame(OpCode::Close, $Frame->OpCode);
        $this->assertSame(pack('n', 1000), $Frame->Payload);
        $this->assertSame(2, $this->PopParent()['Type']);
    }

    public function testSendTextAndBroadcast(): void
    {
        $this->Connect();
        $this->PopParent();
        $this->assertTrue($this->Intf()->SendText('', 0, 'to all'));
        $Buffer = $this->PopParent()['Data'];
        $this->assertSame('to all', Frame::Parse($Buffer, 1000, false)->Payload);
        $this->assertTrue($this->Intf()->DisconnectClient(self::IP, self::Port));
        $Buffer = $this->PopParent()['Data'];
        $this->assertSame(OpCode::Close, Frame::Parse($Buffer, 1000, false)->OpCode);
        $this->assertSame('Closing', $this->Intf()->GetClients()[0]['State']);
    }

    public function testWebSocketInterfaceChild(): void
    {
        $Child = IPS_CreateInstance('{FC11DB7C-4999-4EA7-B57A-82A878ADD273}');
        IPS_ConnectInstance($Child, $this->Server);
        // Die Stubs senden FM_CHILDADDED nicht selbst.
        $this->Intf()->MessageSink(0, $this->Server, FM_CHILDADDED, [$Child]);
        IPS_EnableDebug($Child, 60);
        $this->Connect();
        $this->PopParent();
        $this->Receive(0, (new Frame(OpCode::Text, 'Hallo'))->Encode(self::MaskKey));
        $Messages = array_column(IPS\DebugServer::getDebugMessages($Child), 'Data', 'Message');
        $this->assertSame('Hallo', $Messages['Receive ' . self::IP . ':' . self::Port . ' / Type 0 FrameTyp 1'] ?? null);
        IPS\InstanceManager::getInstanceInterface($Child)->SendFrame(self::IP, self::Port, OpCode::Binary, "\x00\xff", true);
        $Buffer = $this->PopParent()['Data'];
        $Frame = Frame::Parse($Buffer, 1000, false);
        $this->assertSame(OpCode::Binary, $Frame->OpCode);
        $this->assertSame("\x00\xff", $Frame->Payload);
    }

    public function testOnlyNeededChildInterfacesAreUsed(): void
    {
        $this->assertSame([], $this->Intf()->ChildInterfaces);
        $Splitter = IPS_CreateInstance('{7A107D38-75ED-47CB-83F9-F41228CAEEFA}');
        IPS_ConnectInstance($Splitter, $this->Server);
        $this->Intf()->MessageSink(0, $this->Server, FM_CHILDADDED, [$Splitter]);
        $this->assertSame(['{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}'], $this->Intf()->ChildInterfaces);
        $Child = IPS_CreateInstance('{FC11DB7C-4999-4EA7-B57A-82A878ADD273}');
        IPS_ConnectInstance($Child, $this->Server);
        $this->Intf()->MessageSink(0, $this->Server, FM_CHILDADDED, [$Child]);
        $Interfaces = $this->Intf()->ChildInterfaces;
        sort($Interfaces);
        $this->assertSame(['{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}', '{8F1F6C32-B1AD-4B7F-8DFB-1244A96FCACF}'], $Interfaces);
    }

    private function Connect(): void
    {
        $this->Receive(1, '');
        $this->Receive(0, $this->Request('/ws'));
    }

    private function ConnectPort(int $Port, string $Path): void
    {
        $this->ReceivePort($Port, 1, '');
        $this->ReceivePort($Port, 0, $this->Request($Path));
    }

    private function ReceivePort(int $Port, int $Type, string $Data): void
    {
        $this->Intf()->ReceiveData(json_encode([
            'DataID'     => '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}',
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => self::IP,
            'ClientPort' => $Port
        ]));
    }

    private function Receive(int $Type, string $Data): void
    {
        $this->Intf()->ReceiveData(json_encode([
            'DataID'     => '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}',
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => self::IP,
            'ClientPort' => self::Port
        ]));
    }

    private function PopParent(): array
    {
        $this->assertTrue($this->ServerSocketIntf()->HasPacket(), 'No packet sent to Server Socket');
        $Packet = $this->ServerSocketIntf()->PopPacket();
        // Die Stubs wandeln den Hex-Buffer des Strict-Moduls für den klassischen Server-Socket-Stub in Rohdaten um.
        $Packet['Data'] = $Packet['Buffer'];
        return $Packet;
    }

    private function ClearParent(): void
    {
        while ($this->ServerSocketIntf()->HasPacket()) {
            $this->ServerSocketIntf()->PopPacket();
        }
    }

    private function Intf(): WebsocketServer
    {
        return IPS\InstanceManager::getInstanceInterface($this->Server);
    }

    private function ServerSocketIntf(): ServerSocket
    {
        return IPS\InstanceManager::getInstanceInterface($this->ServerSocket);
    }

    private function Request(string $Path, array $Extra = []): string
    {
        return implode("\r\n", array_merge([
            'GET ' . $Path . ' HTTP/1.1',
            'Host: server',
            'Upgrade: websocket',
            'Connection: Upgrade',
            'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==',
            'Sec-WebSocket-Version: 13'
        ], $Extra)) . "\r\n\r\n";
    }
}
