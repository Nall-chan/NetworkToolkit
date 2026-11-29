<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/WebSocket.php';

use NetworkToolkit\WebSocket\Client;
use NetworkToolkit\WebSocket\ClientList;
use NetworkToolkit\WebSocket\CloseCode;
use NetworkToolkit\WebSocket\Frame;
use NetworkToolkit\WebSocket\Handshake;
use NetworkToolkit\WebSocket\HttpStatus;
use NetworkToolkit\WebSocket\OpCode;
use NetworkToolkit\WebSocket\ProtocolException;
use NetworkToolkit\WebSocket\State;
use PHPUnit\Framework\TestCase;

/**
 * Tests der Protokoll-Klassen mit den Beispielen aus RFC 6455.
 */
class WebSocketLibTest extends TestCase
{
    private const Max = 1048576;

    // RFC 6455, 5.7
    public function testUnmaskedTextFrame(): void
    {
        $Buffer = hex2bin('810548656c6c6f');
        $Frame = Frame::Parse($Buffer, self::Max, false);
        $this->assertNotNull($Frame);
        $this->assertTrue($Frame->Fin);
        $this->assertSame(OpCode::Text, $Frame->OpCode);
        $this->assertSame('Hello', $Frame->Payload);
        $this->assertSame('', $Buffer);
        $this->assertSame(hex2bin('810548656c6c6f'), (new Frame(OpCode::Text, 'Hello'))->Encode());
    }

    public function testMaskedTextFrame(): void
    {
        $Buffer = hex2bin('818537fa213d7f9f4d5158');
        $Frame = Frame::Parse($Buffer, self::Max);
        $this->assertSame('Hello', $Frame->Payload);
        $this->assertTrue($Frame->Masked);
        $this->assertSame(hex2bin('818537fa213d7f9f4d5158'), (new Frame(OpCode::Text, 'Hello'))->Encode(hex2bin('37fa213d')));
    }

    public function testFragmentedFrames(): void
    {
        $Buffer = hex2bin('010348656c' . '80026c6f');
        $First = Frame::Parse($Buffer, self::Max, false);
        $Second = Frame::Parse($Buffer, self::Max, false);
        $this->assertFalse($First->Fin);
        $this->assertSame(OpCode::Text, $First->OpCode);
        $this->assertSame('Hel', $First->Payload);
        $this->assertTrue($Second->Fin);
        $this->assertSame(OpCode::Continuation, $Second->OpCode);
        $this->assertSame('lo', $Second->Payload);
    }

    public function testPingAndMaskedPong(): void
    {
        $Buffer = hex2bin('890548656c6c6f');
        $this->assertSame(OpCode::Ping, Frame::Parse($Buffer, self::Max, false)->OpCode);
        $Buffer = hex2bin('8a8537fa213d7f9f4d5158');
        $Frame = Frame::Parse($Buffer, self::Max);
        $this->assertSame(OpCode::Pong, $Frame->OpCode);
        $this->assertSame('Hello', $Frame->Payload);
    }

    public function testExtendedLengths(): void
    {
        $Payload = str_repeat("\x01", 256);
        $Encoded = (new Frame(OpCode::Binary, $Payload))->Encode();
        $this->assertSame(hex2bin('827e0100'), substr($Encoded, 0, 4));
        $Payload = str_repeat("\x02", 65536);
        $Encoded = (new Frame(OpCode::Binary, $Payload))->Encode();
        $this->assertSame(hex2bin('827f0000000000010000'), substr($Encoded, 0, 10));
        $Frame = Frame::Parse($Encoded, self::Max, false);
        $this->assertSame($Payload, $Frame->Payload);
    }

    public function testIncompleteFrameKeepsBuffer(): void
    {
        $Full = hex2bin('818537fa213d7f9f4d5158');
        for ($Length = 0; $Length < strlen($Full); $Length++) {
            $Buffer = substr($Full, 0, $Length);
            $this->assertNull(Frame::Parse($Buffer, self::Max), 'Length ' . $Length);
            $this->assertSame(substr($Full, 0, $Length), $Buffer);
        }
        $Short = (new Frame(OpCode::Binary, str_repeat('x', 300)))->Encode(hex2bin('01020304'));
        $Buffer = substr($Short, 0, 3);
        $this->assertNull(Frame::Parse($Buffer, self::Max));
    }

    public function testTwoFramesInOneBuffer(): void
    {
        $Buffer = hex2bin('818537fa213d7f9f4d5158818537fa213d7f9f4d5158');
        $this->assertSame('Hello', Frame::Parse($Buffer, self::Max)->Payload);
        $this->assertSame('Hello', Frame::Parse($Buffer, self::Max)->Payload);
        $this->assertSame('', $Buffer);
    }

    public function testUnmaskedClientFrameIsRejected(): void
    {
        $this->expectProtocolError(hex2bin('810548656c6c6f'), CloseCode::ProtocolError);
    }

    public function testInvalidFramesAreRejected(): void
    {
        // RSV1 gesetzt
        $this->expectProtocolError(hex2bin('c18537fa213d7f9f4d5158'), CloseCode::ProtocolError);
    }

    public function testUnknownOpCodeIsRejected(): void
    {
        $this->expectProtocolError(hex2bin('838037fa213d'), CloseCode::ProtocolError);
    }

    public function testFragmentedControlFrameIsRejected(): void
    {
        $this->expectProtocolError(hex2bin('098037fa213d'), CloseCode::ProtocolError);
    }

    public function testLongControlFrameIsRejected(): void
    {
        $this->expectProtocolError(hex2bin('89fe007e37fa213d') . str_repeat('x', 126), CloseCode::ProtocolError);
    }

    public function testTooBigPayloadIsRejected(): void
    {
        $Buffer = (new Frame(OpCode::Binary, str_repeat('x', 200)))->Encode(hex2bin('01020304'));
        $this->expectException(ProtocolException::class);
        $this->expectExceptionCode(CloseCode::MessageTooBig);
        Frame::Parse($Buffer, 100);
    }

    // RFC 6455, 1.3
    public function testAcceptKey(): void
    {
        $this->assertSame('s3pPLMBiTxaQ9kYGzzhZRbK+xOo=', Handshake::AcceptKey('dGhlIHNhbXBsZSBub25jZQ=='));
    }

    public function testHandshakeRfcExample(): void
    {
        $Request = Handshake::Parse($this->Request('/chat', ['Sec-WebSocket-Protocol: chat, superchat', 'Origin: http://example.com']));
        $this->assertSame(HttpStatus::SwitchingProtocols, $Request->Status, $Request->Error);
        $this->assertSame('/chat', $Request->Path);
        $this->assertSame('http://example.com', $Request->Headers['origin']);
        $this->assertSame('chat', Handshake::SelectProtocol($Request->Headers['sec-websocket-protocol'], ['superchat', 'chat']));
        $Response = Handshake::BuildAcceptResponse($Request, 0);
        $this->assertStringStartsWith("HTTP/1.1 101 Switching Protocols\r\n", $Response);
        $this->assertStringContainsString("Sec-WebSocket-Accept: s3pPLMBiTxaQ9kYGzzhZRbK+xOo=\r\n", $Response);
        $this->assertStringEndsWith("\r\n\r\n", $Response);
    }

    public function testHandshakeHeadersAreCaseInsensitive(): void
    {
        // Firefox sendet "Connection: keep-alive, Upgrade"
        $Header = "GET /ws?token=1 HTTP/1.1\r\nhost: server\r\nupgrade: WebSocket\r\nconnection: keep-alive, Upgrade\r\nsec-websocket-key: dGhlIHNhbXBsZSBub25jZQ==\r\nsec-websocket-version: 13\r\n\r\n";
        $Request = Handshake::Parse($Header);
        $this->assertSame(HttpStatus::SwitchingProtocols, $Request->Status, $Request->Error);
        $this->assertSame('/ws', $Request->Path);
        $this->assertSame('token=1', $Request->Query);
    }

    public function testHandshakeErrors(): void
    {
        $this->assertSame(HttpStatus::MethodNotAllowed, Handshake::Parse("POST / HTTP/1.1\r\n\r\n")->Status);
        $this->assertSame(HttpStatus::BadRequest, Handshake::Parse("Hello\r\n\r\n")->Status);
        $this->assertSame(HttpStatus::UpgradeRequired, Handshake::Parse("GET / HTTP/1.1\r\nHost: x\r\n\r\n")->Status);
        $Header = str_replace('Sec-WebSocket-Version: 13', 'Sec-WebSocket-Version: 8', $this->Request('/'));
        $this->assertSame(HttpStatus::UpgradeRequired, Handshake::Parse($Header)->Status);
        $Header = str_replace('dGhlIHNhbXBsZSBub25jZQ==', 'c2hvcnQ=', $this->Request('/'));
        $this->assertSame(HttpStatus::BadRequest, Handshake::Parse($Header)->Status);
        $this->assertStringContainsString('Sec-WebSocket-Version: 13', Handshake::BuildErrorResponse(HttpStatus::UpgradeRequired, 0));
        $this->assertStringContainsString('WWW-Authenticate: Basic', Handshake::BuildErrorResponse(HttpStatus::Unauthorized, 0));
    }

    public function testHeaderLength(): void
    {
        $this->assertSame(0, Handshake::HeaderLength("GET / HTTP/1.1\r\nHost: x\r\n"));
        $this->assertSame(27, Handshake::HeaderLength("GET / HTTP/1.1\r\nHost: x\r\n\r\nrest"));
        $this->assertSame(-1, Handshake::HeaderLength(str_repeat('x', Handshake::MaxHeaderSize + 1)));
    }

    public function testBasicAuthAndMasking(): void
    {
        $this->assertTrue(Handshake::CheckBasicAuth('Basic ' . base64_encode('user:secret'), 'user', 'secret'));
        $this->assertFalse(Handshake::CheckBasicAuth('Basic ' . base64_encode('user:wrong'), 'user', 'secret'));
        $this->assertFalse(Handshake::CheckBasicAuth('', 'user', 'secret'));
        $Masked = Handshake::MaskCredentials("GET / HTTP/1.1\r\nAuthorization: Basic dXNlcjpzZWNyZXQ=\r\n\r\n");
        $this->assertStringNotContainsString('dXNlcjpzZWNyZXQ=', $Masked);
        $this->assertStringContainsString("Authorization: Basic ***\r\n", $Masked);
    }

    public function testSelectProtocol(): void
    {
        $this->assertSame('', Handshake::SelectProtocol('', ['chat']));
        $this->assertNull(Handshake::SelectProtocol('mqtt', ['chat']));
    }

    public function testClientList(): void
    {
        $List = new ClientList();
        $A = new Client('192.168.1.10', 5000);
        $B = new Client('192.168.1.11', 5000);
        $B->State = State::Connected;
        $List->Update($A);
        $List->Update($B);
        $this->assertSame(2, $List->Count());
        $this->assertCount(1, $List->GetConnected());
        $this->assertCount(0, $List->GetConnected('192.168.1.10'));
        $this->assertSame($B, $List->Get('192.168.1.11', 5000));
        $List->Remove('192.168.1.11', 5000);
        $this->assertNull($List->Get('192.168.1.11', 5000));
        $Restored = unserialize(serialize($List));
        $this->assertSame(1, $Restored->Count());
    }

    private function Request(string $Path, array $Extra = []): string
    {
        return implode("\r\n", array_merge([
            'GET ' . $Path . ' HTTP/1.1',
            'Host: server.example.com',
            'Upgrade: websocket',
            'Connection: Upgrade',
            'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==',
            'Sec-WebSocket-Version: 13'
        ], $Extra)) . "\r\n\r\n";
    }

    private function expectProtocolError(string $Buffer, int $Code): void
    {
        $this->expectException(ProtocolException::class);
        $this->expectExceptionCode($Code);
        Frame::Parse($Buffer, self::Max);
    }
}
