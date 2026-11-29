<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';

use PHPUnit\Framework\TestCase;

/**
 * Datenfluss-Tests des Client Splitter mit dem Server-Socket-Stub.
 */
class ClientSplitterTest extends TestCase
{
    private const SplitterID = '{7A107D38-75ED-47CB-83F9-F41228CAEEFA}';
    private const ServerSocketID = '{8062CF2B-600E-41D6-AD4B-1BA66C32D6ED}';
    private const SimpleChildID = '{5E2D9A41-7B3C-4C8E-A1F6-0D9B2E7C4A35}';
    private const IP = '192.168.1.5';

    private int $ServerSocket;
    private int $Splitter;
    private int $Child;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/IOStubs/library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestModules/library.json');
        parent::setUp();
        $this->ServerSocket = IPS_CreateInstance(self::ServerSocketID);
        IPS_SetConfiguration($this->ServerSocket, json_encode(['Open' => true, 'Port' => '8080']));
        IPS_ApplyChanges($this->ServerSocket);
        $this->Splitter = IPS_CreateInstance(self::SplitterID);
        IPS_ConnectInstance($this->Splitter, $this->ServerSocket);
        IPS_SetConfiguration($this->Splitter, json_encode(['ClientIP' => self::IP]));
        IPS_ApplyChanges($this->Splitter);
        $this->Child = IPS_CreateInstance(self::SimpleChildID);
        IPS_ConnectInstance($this->Child, $this->Splitter);
    }

    public function testStatusAndSummary(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Splitter)['InstanceStatus']);
        $this->assertSame(self::IP, IPS_GetObject($this->Splitter)['ObjectSummary']);
    }

    public function testInvalidIP(): void
    {
        IPS_SetConfiguration($this->Splitter, json_encode(['ClientIP' => '192.168.1']));
        IPS_ApplyChanges($this->Splitter);
        $this->assertSame(201, IPS_GetInstance($this->Splitter)['InstanceStatus']);
        $this->assertFalse($this->Passes(self::IP));
    }

    public function testIPv6IsNormalized(): void
    {
        foreach (['::1', '[::1]', '0:0:0:0:0:0:0:1', ' [0::1] '] as $Input) {
            IPS_SetConfiguration($this->Splitter, json_encode(['ClientIP' => $Input]));
            IPS_ApplyChanges($this->Splitter);
            $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Splitter)['InstanceStatus'], $Input);
            $this->assertTrue($this->Passes('::1'), $Input);
            $this->assertFalse($this->Passes('::10'), $Input);
        }
        IPS_SetConfiguration($this->Splitter, json_encode(['ClientIP' => 'FE80::1%Eth0']));
        IPS_ApplyChanges($this->Splitter);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Splitter)['InstanceStatus']);
        $this->assertTrue($this->Passes('fe80::1%Eth0'));
    }

    public function testFilterMatchesOnlyExactIP(): void
    {
        $this->assertTrue($this->Passes(self::IP));
        // Ohne Escaping passte der Punkt auf jedes Zeichen bzw. ein längerer Wert mit gleichem Anfang.
        $this->assertFalse($this->Passes('192.168.105'));
        $this->assertFalse($this->Passes('192x168x1x5'));
        $this->assertFalse($this->Passes('192.168.1.50'));
    }

    public function testDataIsForwardedButConnectMessagesAreNot(): void
    {
        $this->Receive(1, 50001, '');
        $this->Receive(0, 50001, 'Hallo');
        $this->Receive(2, 50001, '');
        $Received = $this->ChildIntf()->Received;
        $this->assertCount(1, $Received);
        $this->assertSame('{018EF6B5-AB94-40C6-AA53-46943E824ACF}', $Received[0]['DataID']);
        $this->assertSame(bin2hex('Hallo'), $Received[0]['Buffer']);
    }

    public function testAnswerGoesToAllConnectionsOfTheClient(): void
    {
        $this->Receive(1, 50001, '');
        $this->Receive(1, 50002, '');
        $this->Receive(2, 50001, '');
        $this->Receive(0, 50003, 'x');
        $this->ClearParent();
        $this->Intf()->ForwardData(json_encode([
            'DataID' => '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}',
            'Buffer' => bin2hex('Antwort')
        ]));
        $Ports = [];
        while ($this->ServerSocketIntf()->HasPacket()) {
            $Packet = $this->ServerSocketIntf()->PopPacket();
            $this->assertSame(self::IP, $Packet['ClientIP']);
            $this->assertSame(0, $Packet['Type']);
            $this->assertSame('Antwort', $Packet['Buffer']);
            $Ports[] = $Packet['ClientPort'];
        }
        $this->assertSame([50002, 50003], $Ports);
    }

    public function testForwardWithoutConnectionFails(): void
    {
        $this->expectOutputString($this->Intf()->Translate('Client not connected') . PHP_EOL);
        $this->Intf()->ForwardData(json_encode([
            'DataID' => '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}',
            'Buffer' => bin2hex('Antwort')
        ]));
        $this->assertFalse($this->ServerSocketIntf()->HasPacket());
    }

    public function testInactiveParentClearsPorts(): void
    {
        $this->Receive(1, 50001, '');
        $this->Intf()->RequestAction('IOChangeState', IS_INACTIVE);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($this->Splitter)['InstanceStatus']);
        $this->assertSame([], $this->Intf()->Ports);
    }

    /**
     * Prüft, ob ein Paket mit der IP-Adresse den ReceiveDataFilter passiert.
     */
    private function Passes(string $IP): bool
    {
        $Packet = json_encode([
            'DataID'     => '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}',
            'Type'       => 0,
            'Buffer'     => '',
            'ClientIP'   => $IP,
            'ClientPort' => 1
        ]);
        return preg_match('/' . $this->Intf()->GetReceiveDataFilter() . '/', $Packet) === 1;
    }

    private function Receive(int $Type, int $Port, string $Data): void
    {
        $this->Intf()->ReceiveData(json_encode([
            'DataID'     => '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}',
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => self::IP,
            'ClientPort' => $Port
        ]));
    }

    private function ClearParent(): void
    {
        while ($this->ServerSocketIntf()->HasPacket()) {
            $this->ServerSocketIntf()->PopPacket();
        }
    }

    private function Intf(): ClientSplitter
    {
        return IPS\InstanceManager::getInstanceInterface($this->Splitter);
    }

    private function ChildIntf(): SimpleChild
    {
        return IPS\InstanceManager::getInstanceInterface($this->Child);
    }

    private function ServerSocketIntf(): ServerSocket
    {
        return IPS\InstanceManager::getInstanceInterface($this->ServerSocket);
    }
}
