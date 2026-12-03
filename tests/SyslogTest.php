<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/SyslogConstants.php';

use NetworkToolkit\Syslog\GUID;
use PHPUnit\Framework\TestCase;

/**
 * Datenfluss-Tests von Syslog Server, Syslog Device und Syslog Configurator mit dem UDP-Socket-Stub.
 */
class SyslogTest extends TestCase
{
    private const Host = '192.0.2.10';
    private const OtherHost = '192.0.2.20';
    private const StoreActionID = '{5A4C2E1F-9B7D-4E3A-8C6F-1D2B3A4C5E6F}';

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
        IPS_SetConfiguration($this->Socket, json_encode(['Open' => true, 'BindPort' => 514]));
        IPS_ApplyChanges($this->Socket);
        $this->Server = IPS_CreateInstance(GUID::Server);
        IPS_ConnectInstance($this->Server, $this->Socket);
        IPS_ApplyChanges($this->Server);
    }

    // --- Server ---

    public function testServerStatusAndSummary(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Server)['InstanceStatus']);
        $this->assertSame('UDP 514', IPS_GetObject($this->Server)['ObjectSummary']);
    }

    public function testUdpMessageReachesDevice(): void
    {
        $Device = $this->CreateDevice(['Host' => self::Host]);
        $this->Udp(self::Host, '<11>Nov 30 10:00:00 nas smartd[42]: disk failing');
        $this->assertSame('disk failing', $this->Value($Device, 'MESSAGE'));
        $this->assertSame(3, $this->Value($Device, 'SEVERITY'));
        $this->assertSame('smartd', $this->Value($Device, 'APP_NAME'));
        $this->assertGreaterThan(0, $this->Value($Device, 'TIMESTAMP'));
    }

    public function testDeviceOnlyGetsItsHost(): void
    {
        $Device = $this->CreateDevice(['Host' => self::Host]);
        $All = $this->CreateDevice(['Host' => '']);
        $this->Udp(self::OtherHost, '<14>app: from other');
        $this->assertSame('', $this->Value($Device, 'MESSAGE'));
        $this->assertSame('from other', $this->Value($All, 'MESSAGE'));
        $this->assertSame(self::Host, IPS_GetObject($Device)['ObjectSummary']);
    }

    public function testTcpStream(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->Server);
        $Device = $this->CreateDevice(['Host' => self::Host]);
        $Intf->ReceiveData($this->Socket(1, ''));
        $Intf->ReceiveData($this->Socket(0, "<14>app: first\n<14>app: sec"));
        $this->assertSame('first', $this->Value($Device, 'MESSAGE'));
        $Intf->ReceiveData($this->Socket(0, "ond\n11 <14>app: oc"));
        $this->assertSame('oc', $this->Value($Device, 'MESSAGE'));
        // Letzte Zeile ohne Zeilenende wird beim Trennen ausgewertet.
        $Intf->ReceiveData($this->Socket(0, '<14>app: last'));
        $this->assertSame('oc', $this->Value($Device, 'MESSAGE'));
        $Intf->ReceiveData($this->Socket(2, ''));
        $this->assertSame('last', $this->Value($Device, 'MESSAGE'));
    }

    // --- Device ---

    public function testSeverityAndTextFilter(): void
    {
        $Device = $this->CreateDevice(['Host' => self::Host, 'MaxSeverity' => 4, 'Filter' => 'disk|raid']);
        $this->Udp(self::Host, '<14>app: disk info');          // Informational: zu niedrig
        $this->Udp(self::Host, '<12>app: fan warning');        // Warning, aber Text passt nicht
        $this->assertSame('', $this->Value($Device, 'MESSAGE'));
        $this->Udp(self::Host, '<12>app: RAID degraded');      // Warning, Text passt (ohne Groß/Klein)
        $this->assertSame('RAID degraded', $this->Value($Device, 'MESSAGE'));
    }

    public function testInvalidFilter(): void
    {
        $Device = $this->CreateDevice(['Host' => self::Host, 'Filter' => '(unclosed']);
        $this->assertSame(201, IPS_GetInstance($Device)['InstanceStatus']);
        $this->Udp(self::Host, '<14>app: text');
        $this->assertSame('', $this->Value($Device, 'MESSAGE'));
    }

    public function testLogMessage(): void
    {
        $Device = $this->CreateDevice(['Host' => self::Host, 'LogSeverity' => 4]);
        $this->Udp(self::Host, '<14>app: only info');
        $this->Udp(self::Host, '<11>app: broken');
        $this->Udp(self::Host, '<12>app: careful');
        $Log = IPS\LogServer::getLogMessages((string) $Device);
        $this->assertSame([
            ['Message' => self::Host . ' app: broken', 'Type' => KL_ERROR],
            ['Message' => self::Host . ' app: careful', 'Type' => KL_WARNING]
        ], $Log);
    }

    public function testActionGetsMessageData(): void
    {
        $Target = IPS_CreateVariable(VARIABLETYPE_STRING);
        $Action = ['actionID' => self::StoreActionID, 'parameters' => ['TARGET' => $Target, 'ENVIRONMENT' => 'Default']];
        $Device = $this->CreateDevice(['Host' => self::Host, 'Actions' => json_encode([
            ['Active' => true, 'Description' => 'store', 'MaxSeverity' => 3, 'Action' => json_encode($Action)],
            ['Active' => false, 'Description' => 'off', 'MaxSeverity' => 7, 'Action' => $Action]
        ])]);
        $this->Udp(self::Host, '<14>app: info only');
        $this->assertSame('', GetValue($Target));
        $this->Udp(self::Host, '<10>smartd: disk failing');
        $this->assertSame(self::Host . '|2|smartd|disk failing', GetValue($Target));
    }

    // --- Configurator ---

    public function testConfiguratorSummaryAfterKernelStarted(): void
    {
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->Server);
        IPS_ApplyChanges($Configurator);
        IPS\ObjectManager::setSummary($Configurator, '');
        IPS\InstanceManager::getInstanceInterface($Configurator)->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
        $this->assertSame('UDP 514', IPS_GetObject($Configurator)['ObjectSummary']);
    }

    /**
     * Die Stubs liefern immer KR_READY: Den Schutz vor Zugriffen auf andere Instanzen beim Start am Quelltext prüfen.
     */
    public function testConfiguratorWaitsForKernelReady(): void
    {
        $Source = (string) file_get_contents(dirname(__DIR__) . '/SyslogConfigurator/module.php');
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

    public function testConfiguratorListsSenders(): void
    {
        $Existing = $this->CreateDevice(['Host' => self::OtherHost]);
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->Server);
        IPS_ApplyChanges($Configurator);
        $this->assertSame('UDP 514', IPS_GetObject($Configurator)['ObjectSummary']);
        $this->Udp(self::Host, '<14>Nov 30 10:00:00 nas app: one');
        $this->Udp(self::Host, '<14>app: two');
        $Form = json_decode(IPS\InstanceManager::getInstanceInterface($Configurator)->GetConfigurationForm(), true);
        $Values = $Form['actions'][0]['values'];
        $this->assertCount(2, $Values);
        $Row = $Values[0];
        $this->assertSame(self::Host, $Row['address']);
        $this->assertSame('nas', $Row['name']);
        $this->assertSame(2, $Row['Count']);
        $this->assertSame('two', $Row['Message']);
        $this->assertSame(GUID::Device, $Row['create']['moduleID']);
        $this->assertSame(['Host' => self::Host], $Row['create']['configuration']);
        $this->assertSame($Existing, $Values[1]['instanceID']);
        $this->assertArrayNotHasKey('create', $Values[1]);
    }

    public function testConfiguratorListsAllInstances(): void
    {
        $All = $this->CreateDevice(['Host' => '']);
        $First = $this->CreateDevice(['Host' => self::Host]);
        $Second = $this->CreateDevice(['Host' => self::Host]);
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->Server);
        IPS_ApplyChanges($Configurator);
        $this->Udp(self::Host, '<14>app: one');
        $Values = json_decode(IPS\InstanceManager::getInstanceInterface($Configurator)->GetConfigurationForm(), true)['actions'][0]['values'];
        $this->assertSame([$First, $All, $Second], array_column($Values, 'instanceID'));
        $this->assertSame([self::Host, '(all senders)', self::Host], array_column($Values, 'address'));
    }

    // --- Hilfsfunktionen ---

    private function CreateDevice(array $Config): int
    {
        $Device = IPS_CreateInstance(GUID::Device);
        IPS_ConnectInstance($Device, $this->Server);
        $Current = json_decode(IPS_GetConfiguration($Device), true);
        IPS_SetConfiguration($Device, json_encode(array_merge($Current, $Config)));
        IPS_ApplyChanges($Device);
        return $Device;
    }

    private function Udp(string $Host, string $Line): void
    {
        IPS\InstanceManager::getInstanceInterface($this->Server)->ReceiveData(json_encode([
            'DataID'     => GUID::UDPReceive,
            'Buffer'     => bin2hex($Line),
            'ClientIP'   => $Host,
            'ClientPort' => 51000,
            'Broadcast'  => false
        ]));
    }

    private function Socket(int $Type, string $Data): string
    {
        return json_encode([
            'DataID'     => GUID::SocketReceive,
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => self::Host,
            'ClientPort' => 52000
        ]);
    }

    private function Value(int $Device, string $Ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($Ident, $Device));
    }
}
