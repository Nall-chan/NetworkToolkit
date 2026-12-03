<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/SNMPConstants.php';

use NetworkToolkit\SNMPTrap\GUID;
use NetworkToolkit\SNMPTrap\ReceiveFilter;
use PHPUnit\Framework\TestCase;

/**
 * Datenfluss-Tests von SNMP Trap Server, Device und Configurator mit den net-snmp-Paketen aus tests/fixtures.
 */
class SNMPTrapTest extends TestCase
{
    private const Host = '192.0.2.10';
    private const OtherHost = '192.0.2.20';
    private const StoreActionID = '{6B2D4F81-3C5E-4A79-9D10-2E8F7A6C5B43}';

    private int $Socket;
    private int $Server;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/IOStubs/library.json');
        IPS\ActionPool::loadActions(__DIR__ . '/TestActions');
        parent::setUp();
        $this->Socket = IPS_CreateInstance(GUID::UDPSocket);
        IPS_SetConfiguration($this->Socket, json_encode(['Open' => true, 'BindPort' => 162]));
        IPS_ApplyChanges($this->Socket);
        $this->Server = IPS_CreateInstance(GUID::Server);
        IPS_ConnectInstance($this->Server, $this->Socket);
        IPS_ApplyChanges($this->Server);
    }

    public function testReceiveFilter(): void
    {
        $this->assertSame('', ReceiveFilter::Build('', ''));
        $Filter = '/' . ReceiveFilter::Build(self::Host, '1.3.6.1.6.3.1.1.5') . '/';
        $Json = fn (string $Host, string $OID) => json_encode(['DataID' => GUID::ToChildren, 'Host' => $Host, 'Version' => '2c', 'User' => '', 'TrapOID' => $OID]);
        $this->assertSame(1, preg_match($Filter, $Json(self::Host, '1.3.6.1.6.3.1.1.5')));
        $this->assertSame(1, preg_match($Filter, $Json(self::Host, '1.3.6.1.6.3.1.1.5.3')));
        $this->assertSame(0, preg_match($Filter, $Json(self::Host, '1.3.6.1.6.3.1.1.51')));
        $this->assertSame(0, preg_match($Filter, $Json(self::OtherHost, '1.3.6.1.6.3.1.1.5.3')));
    }

    public function testServerStatusAndSummary(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Server)['InstanceStatus']);
        $this->assertSame('UDP 162', IPS_GetObject($this->Server)['ObjectSummary']);
        $this->ConfigureServer(['Users' => json_encode([['Name' => 'u', 'AuthProtocol' => '', 'AuthPassword' => '', 'PrivProtocol' => 'AES', 'PrivPassword' => 'privpass123']])]);
        $this->assertSame(201, IPS_GetInstance($this->Server)['InstanceStatus']);
        $this->ConfigureServer(['Users' => json_encode([['Name' => 'u', 'AuthProtocol' => 'SHA', 'AuthPassword' => 'short', 'PrivProtocol' => '', 'PrivPassword' => '']])]);
        $this->assertSame(201, IPS_GetInstance($this->Server)['InstanceStatus']);
    }

    public function testV2cTrapReachesDevice(): void
    {
        $Device = $this->CreateDevice(['Host' => self::Host]);
        $this->Udp(self::Host, $this->Packet('v2c'));
        $this->assertSame('1.3.6.1.6.3.1.1.5.3', $this->Value($Device, 'TRAP_OID'));
        $this->assertSame("1.3.6.1.2.1.2.2.1.1.2 = 2\n1.3.6.1.2.1.2.2.1.2.2 = eth1\n1.3.6.1.2.1.2.2.1.8.2 = 2", $this->Value($Device, 'VARIABLES'));
        $this->assertGreaterThan(0, $this->Value($Device, 'TIMESTAMP'));
    }

    public function testCommunityFilter(): void
    {
        $this->ConfigureServer(['Communities' => 'private, secret']);
        $Device = $this->CreateDevice(['Host' => '']);
        $this->Udp(self::Host, $this->Packet('v2c'));
        $this->assertSame('', $this->Value($Device, 'TRAP_OID'));
        $this->ConfigureServer(['Communities' => 'secret,public']);
        $this->Udp(self::Host, $this->Packet('v1'));
        $this->assertSame('1.3.6.1.4.1.8072.2.3.0.17', $this->Value($Device, 'TRAP_OID'));
    }

    public function testV3UserAndFilters(): void
    {
        $this->ConfigureServer(['Users' => json_encode([['Name' => 'usershaaes', 'AuthProtocol' => 'SHA', 'AuthPassword' => 'authpass123', 'PrivProtocol' => 'AES', 'PrivPassword' => 'privpass123']])]);
        $Matching = $this->CreateDevice(['Host' => self::Host, 'TrapOID' => '1.3.6.1.6.3.1.1.5']);
        $Other = $this->CreateDevice(['Host' => self::Host, 'TrapOID' => '1.3.6.1.4.1']);
        // Unbekannter Benutzer wird verworfen.
        $this->Udp(self::Host, $this->Packet('v3sha'));
        $this->assertSame('', $this->Value($Matching, 'TRAP_OID'));
        $this->Udp(self::Host, $this->Packet('v3shaaes'));
        $this->assertSame('1.3.6.1.6.3.1.1.5.3', $this->Value($Matching, 'TRAP_OID'));
        $this->assertSame('', $this->Value($Other, 'TRAP_OID'));
    }

    public function testLogAndAction(): void
    {
        $Target = IPS_CreateVariable(VARIABLETYPE_STRING);
        $Action = ['actionID' => self::StoreActionID, 'parameters' => ['TARGET' => $Target, 'ENVIRONMENT' => 'Default']];
        $Device = $this->CreateDevice(['Host' => self::Host, 'LogType' => KL_WARNING, 'Actions' => json_encode([
            ['Active' => true, 'Description' => 'store', 'Action' => json_encode($Action)]
        ])]);
        $this->Udp(self::Host, $this->Packet('v1cold'));
        $this->assertSame([['Message' => self::Host . ' 1.3.6.1.6.3.1.1.5.1', 'Type' => KL_WARNING]], IPS\LogServer::getLogMessages((string) $Device));
        $this->assertSame(self::Host . '|1|1.3.6.1.6.3.1.1.5.1|55|[]', GetValue($Target));
    }

    public function testConfiguratorSummaryAfterKernelStarted(): void
    {
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->Server);
        IPS_ApplyChanges($Configurator);
        IPS\ObjectManager::setSummary($Configurator, '');
        IPS\InstanceManager::getInstanceInterface($Configurator)->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
        $this->assertSame('UDP 162', IPS_GetObject($Configurator)['ObjectSummary']);
    }

    /**
     * Die Stubs liefern immer KR_READY: Den Schutz vor Zugriffen auf andere Instanzen beim Start am Quelltext prüfen.
     */
    public function testConfiguratorWaitsForKernelReady(): void
    {
        $Source = (string) file_get_contents(dirname(__DIR__) . '/SNMPTrapConfigurator/module.php');
        $this->assertStringContainsString('$this->RegisterMessage(0, IPS_KERNELSTARTED);', $Source);
        foreach (['ApplyChanges(): void', 'MessageSink(int $TimeStamp', 'GetConfiguratorValues(): array'] as $Function) {
            $Body = substr($Source, (int) strpos($Source, $Function));
            $Guard = strpos($Body, 'IPS_GetKernelRunlevel() != KR_READY');
            $this->assertNotFalse($Guard, $Function);
            foreach (['GetServerSummary()', 'GetExistingInstances()'] as $Access) {
                $Use = strpos($Body, $Access);
                if ($Use !== false) {
                    $this->assertLessThan($Use, $Guard, $Function . ' / ' . $Access);
                }
            }
        }
    }

    public function testConfigurator(): void
    {
        $Existing = $this->CreateDevice(['Host' => self::OtherHost]);
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->Server);
        IPS_ApplyChanges($Configurator);
        $this->assertSame('UDP 162', IPS_GetObject($Configurator)['ObjectSummary']);
        $this->Udp(self::Host, $this->Packet('v2c'));
        $this->Udp(self::Host, $this->Packet('v1'));
        $Values = json_decode(IPS\InstanceManager::getInstanceInterface($Configurator)->GetConfigurationForm(), true)['actions'][0]['values'];
        $this->assertCount(2, $Values);
        $this->assertSame(self::Host, $Values[0]['address']);
        $this->assertSame('v1', $Values[0]['Version']);
        $this->assertSame(2, $Values[0]['Count']);
        $this->assertSame(['Host' => self::Host], $Values[0]['create']['configuration']);
        $this->assertSame($Existing, $Values[1]['instanceID']);
    }

    public function testConfiguratorListsAllInstances(): void
    {
        $All = $this->CreateDevice(['Host' => '']);
        $First = $this->CreateDevice(['Host' => self::Host]);
        $Second = $this->CreateDevice(['Host' => self::Host, 'TrapOID' => '1.3.6.1.6.3.1.1.5']);
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->Server);
        IPS_ApplyChanges($Configurator);
        $this->Udp(self::Host, $this->Packet('v2c'));
        $Values = json_decode(IPS\InstanceManager::getInstanceInterface($Configurator)->GetConfigurationForm(), true)['actions'][0]['values'];
        $this->assertSame([$First, $All, $Second], array_column($Values, 'instanceID'));
        $this->assertSame([self::Host, '(all senders)', self::Host], array_column($Values, 'address'));
    }

    // --- Hilfsfunktionen ---

    private function ConfigureServer(array $Config): void
    {
        $Current = json_decode(IPS_GetConfiguration($this->Server), true);
        IPS_SetConfiguration($this->Server, json_encode(array_merge($Current, $Config)));
        IPS_ApplyChanges($this->Server);
    }

    private function CreateDevice(array $Config): int
    {
        $Device = IPS_CreateInstance(GUID::Device);
        IPS_ConnectInstance($Device, $this->Server);
        $Current = json_decode(IPS_GetConfiguration($Device), true);
        IPS_SetConfiguration($Device, json_encode(array_merge($Current, $Config)));
        IPS_ApplyChanges($Device);
        return $Device;
    }

    private function Udp(string $Host, string $Packet): void
    {
        IPS\InstanceManager::getInstanceInterface($this->Server)->ReceiveData(json_encode([
            'DataID'     => GUID::UDPReceive,
            'Buffer'     => bin2hex($Packet),
            'ClientIP'   => $Host,
            'ClientPort' => 50162,
            'Broadcast'  => false
        ]));
    }

    private function Packet(string $Name): string
    {
        foreach (file(__DIR__ . '/fixtures/snmp_traps.txt', FILE_IGNORE_NEW_LINES) as $Line) {
            [$Key, $Hex] = explode(' ', trim($Line));
            if ($Key === $Name) {
                return hex2bin($Hex);
            }
        }
        $this->fail('Testpaket ' . $Name . ' fehlt');
    }

    private function Value(int $Device, string $Ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($Ident, $Device));
    }
}
