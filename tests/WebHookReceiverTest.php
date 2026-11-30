<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/HookProxy.php';
require_once __DIR__ . '/../libs/WebHookReceiver.php';

use NetworkToolkit\HookProxy\RequestCheck;
use NetworkToolkit\WebHookReceiver\GUID;
use NetworkToolkit\WebHookReceiver\IPFilter;
use NetworkToolkit\WebHookReceiver\Method;
use NetworkToolkit\WebHookReceiver\Payload;
use NetworkToolkit\WebHookReceiver\Request;
use NetworkToolkit\WebHookReceiver\Response;
use NetworkToolkit\WebHookReceiver\Signature;
use PHPUnit\Framework\TestCase;

/**
 * Tests des WebHook Receiver: Hilfsklassen und Anfrageverarbeitung mit Kindern im Datenfluss.
 */
class WebHookReceiverTest extends TestCase
{
    private const SimpleChildID = '{5E2D9A41-7B3C-4C8E-A1F6-0D9B2E7C4A35}';
    private const RequestChildID = '{7C3E1B52-9A4D-4F6E-8B21-5D0C3A9E7F14}';

    private int $Receiver;
    private int $Simple;
    private int $RequestChild;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestModules/library.json');
        parent::setUp();
        $this->Receiver = IPS_CreateInstance(GUID::Module);
        $this->Configure(['Hook' => 'sensor']);
        $this->Simple = IPS_CreateInstance(self::SimpleChildID);
        IPS_ConnectInstance($this->Simple, $this->Receiver);
        $this->RequestChild = IPS_CreateInstance(self::RequestChildID);
        IPS_ConnectInstance($this->RequestChild, $this->Receiver);
    }

    // --- Hilfsklassen ---

    public function testIPFilter(): void
    {
        $List = IPFilter::Parse('192.168.1.0/24, 10.0.0.5; fd00::/8');
        $this->assertSame(['192.168.1.0/24', '10.0.0.5', 'fd00::/8'], $List);
        $this->assertTrue(IPFilter::Allows($List, '192.168.1.77'));
        $this->assertFalse(IPFilter::Allows($List, '192.168.2.1'));
        $this->assertTrue(IPFilter::Allows($List, '10.0.0.5'));
        $this->assertFalse(IPFilter::Allows($List, '10.0.0.6'));
        $this->assertTrue(IPFilter::Allows($List, 'fd12::1'));
        $this->assertFalse(IPFilter::Allows($List, '2001:db8::1'));
        $this->assertTrue(IPFilter::Allows(IPFilter::Parse('192.168.0.0/23'), '192.168.1.200'));
        $this->assertFalse(IPFilter::Allows(IPFilter::Parse('192.168.0.0/23'), '192.168.2.1'));
        $this->assertTrue(IPFilter::Allows([], '1.2.3.4'));
        $this->assertSame([], IPFilter::Parse(''));
        $this->assertNull(IPFilter::Parse('192.168.1.0/33'));
        $this->assertNull(IPFilter::Parse('nas.local'));
    }

    public function testSignature(): void
    {
        // Beispiel aus der GitHub-Dokumentation „Validating webhook deliveries“.
        $this->assertTrue(Signature::Verify("It's a Secret to Everybody", 'Hello, World!', 'sha256=757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17'));
        $this->assertTrue(Signature::Verify("It's a Secret to Everybody", 'Hello, World!', '757107EA0EB2509FC211221CCE984B8A37570B6D7586C22C46F4379C8B043E17'));
        $this->assertTrue(Signature::Verify('key', 'body', base64_encode(hash_hmac('sha256', 'body', 'key', true))));
        $this->assertFalse(Signature::Verify("It's a Secret to Everybody", 'Hello, World?', 'sha256=757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17'));
        $this->assertFalse(Signature::Verify('key', 'body', ''));
    }

    public function testPayload(): void
    {
        $Request = ['Method' => 'GET', 'Path' => '', 'Query' => ['temp' => '21.5'], 'Headers' => [], 'Body' => '', 'ClientIP' => '1.2.3.4'];
        $this->assertSame('{"temp":"21.5"}', Payload::Build(Payload::Auto, $Request));
        $this->assertSame('', Payload::Build(Payload::Body, $Request));
        $Request['Body'] = '{"a":1}';
        $this->assertSame('{"a":1}', Payload::Build(Payload::Auto, $Request));
        $this->assertSame('{"temp":"21.5"}', Payload::Build(Payload::Query, $Request));
        $this->assertSame('{}', Payload::Build(Payload::Query, ['Query' => []] + $Request));
        $Whole = json_decode(Payload::Build(Payload::Request, $Request), true);
        $this->assertSame('GET', $Whole['Method']);
        $this->assertSame('{"a":1}', $Whole['Body']);
        $this->assertSame('1.2.3.4', $Whole['ClientIP']);
    }

    public function testRequestFromServer(): void
    {
        $Request = Request::FromServer(['REQUEST_METHOD' => 'post', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_CUSTOM_VALUE' => 'abc', 'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer x'], ['a' => '1'], 'body', '/sub');
        $this->assertSame('POST', $Request['Method']);
        $this->assertSame('/sub', $Request['Path']);
        $this->assertSame('203.0.113.9', $Request['ClientIP']);
        $this->assertSame('abc', $Request['Headers']['X-Custom-Value']);
        $this->assertSame('application/json', $Request['Headers']['Content-Type']);
        $this->assertArrayNotHasKey('Authorization', $Request['Headers']);
        // X-Forwarded-For zählt nur von der eigenen Maschine.
        $this->assertSame('192.168.1.5', Request::ClientIP(['REMOTE_ADDR' => '192.168.1.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']));
    }

    public function testResponseFromChildren(): void
    {
        $Default = ['Code' => 200, 'ContentType' => 'text/plain', 'Body' => 'OK'];
        $this->assertSame($Default, Response::FromChildren(['', ''], $Default));
        $this->assertSame(['Code' => 200, 'ContentType' => 'text/plain', 'Body' => 'hello'], Response::FromChildren(['', 'hello'], $Default));
        $this->assertSame(['Code' => 202, 'ContentType' => 'text/plain', 'Body' => 'x'], Response::FromChildren(['{"Code":202,"Body":"x"}'], $Default));
    }

    public function testMethodRows(): void
    {
        $Rows = Method::Rows(['GET', 'POST']);
        $this->assertCount(5, $Rows);
        $this->assertSame(['GET', 'POST'], Method::Allowed(json_encode($Rows)));
        // Eigene Methoden sind erlaubt, ungültige Namen und Doppelte fallen heraus.
        $this->assertSame(['PUT', 'UPDATE'], Method::Allowed('[{"Method":"put","Allowed":true},{"Method":" update ","Allowed":true},{"Method":"PUT","Allowed":true},{"Method":"bad name","Allowed":true},{"Method":"GET","Allowed":false}]'));
    }

    // --- Instanz ---

    public function testStatus(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Receiver)['InstanceStatus']);
        $this->assertSame('/hook/sensor', IPS_GetObject($this->Receiver)['ObjectSummary']);
        $this->Configure(['Hook' => '']);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($this->Receiver)['InstanceStatus']);
        $this->Configure(['Hook' => 'bad name']);
        $this->assertSame(201, IPS_GetInstance($this->Receiver)['InstanceStatus']);
        $this->Configure(['Hook' => 'sensor', 'AllowedNetworks' => '192.168.1.0/99']);
        $this->assertSame(202, IPS_GetInstance($this->Receiver)['InstanceStatus']);
        $this->Configure(['AllowedNetworks' => '', 'Auth' => 1]);
        $this->assertSame(203, IPS_GetInstance($this->Receiver)['InstanceStatus']);
    }

    public function testGetReachesChildren(): void
    {
        $Response = $this->Call('GET', '/hook/sensor?temp=21.5', ['temp' => '21.5']);
        $this->assertSame(200, $Response['Code']);
        $this->assertSame('OK', $Response['Body']);
        $this->assertSame('{"temp":"21.5"}', hex2bin($this->Received($this->Simple)[0]['Buffer']));
        $Request = $this->Received($this->RequestChild)[0];
        $this->assertSame('GET', $Request['Method']);
        $this->assertSame(['temp' => '21.5'], $Request['Query']);
        $this->assertSame('192.168.1.5', $Request['ClientIP']);
    }

    public function testPostBodyAndSubPath(): void
    {
        $this->Call('POST', '/hook/sensor/kitchen', [], '{"temp":19}');
        $this->assertSame('{"temp":19}', hex2bin($this->Received($this->Simple)[0]['Buffer']));
        $Request = $this->Received($this->RequestChild)[0];
        $this->assertSame('/kitchen', $Request['Path']);
        $this->assertSame('{"temp":19}', hex2bin($Request['Buffer']));
    }

    public function testOtherHookWithSamePrefixIsNotFound(): void
    {
        $this->assertSame(404, $this->Call('GET', '/hook/sensorx', [], '', ['HOOK' => '/hook/sensor'])['Code']);
        $this->assertCount(0, $this->Received($this->Simple));
    }

    public function testChildResponse(): void
    {
        $Response = $this->Call('GET', '/hook/sensor?reply=yes', ['reply' => 'yes']);
        $this->assertSame(201, $Response['Code']);
        $this->assertSame('application/json', $Response['ContentType']);
        $this->assertSame('{"answer":"yes"}', $Response['Body']);
    }

    public function testMethodFilter(): void
    {
        $Response = $this->Call('DELETE', '/hook/sensor');
        $this->assertSame(405, $Response['Code']);
        $this->assertSame(['Allow: GET, POST'], $Response['Headers']);
        $this->assertCount(0, $this->Received($this->Simple));
    }

    public function testCustomAndAllMethods(): void
    {
        $this->Configure(['Methods' => json_encode([['Method' => 'UPDATE', 'Allowed' => true]])]);
        $this->assertSame(200, $this->Call('UPDATE', '/hook/sensor')['Code']);
        $this->assertSame(405, $this->Call('GET', '/hook/sensor')['Code']);
        $this->Configure(['AllowAllMethods' => true]);
        $this->assertSame(200, $this->Call('GET', '/hook/sensor')['Code']);
        $this->assertSame(200, $this->Call('PROPFIND', '/hook/sensor')['Code']);
    }

    public function testFormVisibility(): void
    {
        $Form = $this->Form();
        $this->assertFalse($this->Element($Form, 'Username')['visible']);
        $this->assertFalse($this->Element($Form, 'Token')['visible']);
        $this->assertTrue($this->Element($Form, 'Methods')['visible']);
        $this->assertStringEndsWith('/hook/sensor', $this->Element($Form, 'Addresses')['values'][0]['Address'] ?? '/hook/sensor');
        $this->Configure(['Auth' => 1, 'Username' => 'u', 'AllowAllMethods' => true]);
        $Form = $this->Form();
        $this->assertTrue($this->Element($Form, 'Username')['visible']);
        $this->assertTrue($this->Element($Form, 'Password')['visible']);
        $this->assertFalse($this->Element($Form, 'Methods')['visible']);
        $this->Configure(['Auth' => 3]);
        $Form = $this->Form();
        $this->assertFalse($this->Element($Form, 'Username')['visible']);
        $this->assertTrue($this->Element($Form, 'Token')['visible']);
        $this->assertSame('Authorization: Bearer ' . $this->Token(), $this->Element($Form, 'Token')['value']);
    }

    public function testIPFilterRejects(): void
    {
        $this->Configure(['AllowedNetworks' => '10.0.0.0/8']);
        $this->assertSame(403, $this->Call('GET', '/hook/sensor')['Code']);
        $this->assertCount(1, IPS\LogServer::getLogMessages((string) $this->Receiver));
        $this->assertSame(200, $this->Call('GET', '/hook/sensor', [], '', ['REMOTE_ADDR' => '10.1.2.3'])['Code']);
    }

    public function testBasicAuth(): void
    {
        $this->Configure(['Auth' => 1, 'Username' => 'user', 'Password' => 'secret']);
        $Response = $this->Call('GET', '/hook/sensor');
        $this->assertSame(401, $Response['Code']);
        $this->assertStringStartsWith('WWW-Authenticate: Basic', $Response['Headers'][0]);
        $this->assertSame(401, $this->Call('GET', '/hook/sensor', [], '', ['PHP_AUTH_USER' => 'user', 'PHP_AUTH_PW' => 'wrong'])['Code']);
        $this->assertSame(200, $this->Call('GET', '/hook/sensor', [], '', ['PHP_AUTH_USER' => 'user', 'PHP_AUTH_PW' => 'secret'])['Code']);
    }

    public function testPathToken(): void
    {
        $this->Configure(['Auth' => 2]);
        $Token = $this->Token();
        $this->assertSame(404, $this->Call('GET', '/hook/sensor')['Code']);
        $this->assertSame(404, $this->Call('GET', '/hook/sensor/wrong')['Code']);
        $this->assertSame(200, $this->Call('GET', '/hook/sensor/' . $Token . '/kitchen')['Code']);
        $this->assertSame('/kitchen', $this->Received($this->RequestChild)[0]['Path']);
    }

    public function testBearerToken(): void
    {
        $this->Configure(['Auth' => 3]);
        $Token = $this->Token();
        $this->assertSame(401, $this->Call('GET', '/hook/sensor')['Code']);
        $this->assertSame(401, $this->Call('GET', '/hook/sensor', [], '', ['HTTP_AUTHORIZATION' => 'Bearer wrong'])['Code']);
        $this->assertSame(200, $this->Call('GET', '/hook/sensor', [], '', ['HTTP_AUTHORIZATION' => 'Bearer ' . $Token])['Code']);
    }

    public function testSignatureCheck(): void
    {
        $this->Configure(['SignatureSecret' => 'geheim']);
        $Body = '{"event":"push"}';
        $this->assertSame(401, $this->Call('POST', '/hook/sensor', [], $Body)['Code']);
        $Header = ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $Body, 'geheim')];
        $this->assertSame(200, $this->Call('POST', '/hook/sensor', [], $Body, $Header)['Code']);
        $this->assertSame(401, $this->Call('POST', '/hook/sensor', [], $Body . ' ', $Header)['Code']);
    }

    public function testInstanceFunctionsDoNotCollideWithPhp(): void
    {
        foreach (['whr_requestaction', 'whr_handlerequest'] as $Function) {
            $this->assertFalse(function_exists($Function) && (new ReflectionFunction($Function))->isInternal(), $Function);
        }
    }

    // --- Hilfsfunktionen ---

    private function Configure(array $Config): void
    {
        $Current = json_decode(IPS_GetConfiguration($this->Receiver), true);
        IPS_SetConfiguration($this->Receiver, json_encode(array_merge($Current, $Config)));
        IPS_ApplyChanges($this->Receiver);
    }

    private function Call(string $Method, string $Uri, array $Get = [], string $Body = '', array $Server = []): array
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->Receiver);
        $Handle = new ReflectionMethod($Intf, 'HandleRequest');
        return $Handle->invoke($Intf, $Server + ['HOOK' => '/hook/sensor', 'REQUEST_URI' => $Uri, 'REQUEST_METHOD' => $Method, 'REMOTE_ADDR' => '192.168.1.5'], $Get, $Body);
    }

    private function Form(): array
    {
        return json_decode(IPS\InstanceManager::getInstanceInterface($this->Receiver)->GetConfigurationForm(), true);
    }

    /**
     * Sucht ein benanntes Element im Formular, auch in Layouts und Panels.
     */
    private function Element(array $Form, string $Name): array
    {
        $Search = function (array $Elements) use (&$Search, $Name): ?array
        {
            foreach ($Elements as $Element) {
                if (($Element['name'] ?? '') === $Name) {
                    return $Element;
                }
                if (isset($Element['items']) && ($Found = $Search($Element['items'])) !== null) {
                    return $Found;
                }
            }
            return null;
        };
        $Element = $Search(array_merge($Form['elements'], $Form['actions']));
        $this->assertNotNull($Element, $Name);
        return $Element;
    }

    private function Received(int $Child): array
    {
        return IPS\InstanceManager::getInstanceInterface($Child)->Received;
    }

    private function Token(): string
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->Receiver);
        $Secret = $Intf->GetPersistence()['attributes']['TokenSecret'] ?? '';
        return RequestCheck::Token($Secret, 'sensor');
    }
}
