<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/HookProxyConstants.php';
require_once __DIR__ . '/../libs/HookProxy.php';
require_once __DIR__ . '/../libs/Presence.php';
require_once __DIR__ . '/../libs/WebHookReceiver.php';

use NetworkToolkit\HookProxy\RequestCheck;
use NetworkToolkit\Presence\Rule;
use NetworkToolkit\WebHookReceiver\Action;
use NetworkToolkit\WebHookReceiver\GUID;
use PHPUnit\Framework\TestCase;

/**
 * Zustand der Replikation; die Test-Stubs kennen diese Funktionen nicht.
 */
class ReplicationState
{
    public static bool $Active = false;
    public static int $Mode = 1;
    public static bool $Failover = false;
}

if (!function_exists('IPS_IsReplicationActive')) {
    function IPS_IsReplicationActive(): bool
    {
        return ReplicationState::$Active;
    }
    function IPS_GetReplicationMode(): int
    {
        return ReplicationState::$Mode;
    }
    function IPS_IsReplicationFailoverActive(): bool
    {
        return ReplicationState::$Failover;
    }
}

/**
 * Prüft, dass Instanzen auf dem Slave einer Replikation im StandBy nichts speichern und nichts weitergeben.
 */
class ReplicationTest extends TestCase
{
    private const PresenceID = '{04BC5422-374A-4569-9443-4298E922E802}';
    private const SimpleChildID = '{5E2D9A41-7B3C-4C8E-A1F6-0D9B2E7C4A35}';
    private const Standby = 106;

    protected function setUp(): void
    {
        $this->setReplication(false);
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/IOStubs/library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestModules/library.json');
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $this->setReplication(false);
        parent::tearDown();
    }

    // --- Network Presence ---

    public function testPresenceIgnoresSourcesInStandby(): void
    {
        $Source = IPS_CreateVariable(VARIABLETYPE_BOOLEAN);
        $Iid = IPS_CreateInstance(self::PresenceID);
        $this->configure($Iid, ['Sources' => json_encode([['VariableID' => $Source, 'Rule' => Rule::Value, 'ComePattern' => '', 'GoPattern' => '']])]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Update = fn () => $Intf->MessageSink(0, $Source, VM_UPDATE, [true, true, false, time(), 0, 0]);
        $Present = IPS_GetObjectIDByIdent('PRESENT', $Iid);

        // Auch ohne vorheriges ApplyChanges (Zurückstufen im Betrieb).
        $this->setReplication(true);
        $Update();
        $this->assertFalse(GetValue($Present));
        $this->assertSame(0, $Intf->GetPersistence()['attributes']['LastSeen']);
        IPS_ApplyChanges($Iid);
        $this->assertSame(self::Standby, IPS_GetInstance($Iid)['InstanceStatus']);
        $Update();
        $this->assertFalse(GetValue($Present));

        // Befördert: Quellen zählen wieder.
        $this->setReplication(true, true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
        $Update();
        $this->assertTrue(GetValue($Present));
    }

    // --- Variablen und Status ---

    /**
     * Ungültige Einstellungen ergeben im StandBy trotzdem 106: Symcon ruft ApplyChanges beim Befördern nur
     * für Instanzen im Status 106 oder 102 auf.
     */
    public static function ModuleProvider(): array
    {
        $Pattern = json_encode([['VariableID' => 1, 'Rule' => 2, 'ComePattern' => '(unclosed', 'GoPattern' => '']]);
        return [
            'Network Presence' => ['NetworkPresence', ['Sources' => $Pattern], 3],
            'Wake On LAN'      => ['WakeOnLan', ['Address' => 'ungültig'], 4],
            'WebHook Receiver' => ['WebHookReceiver', ['Hook' => 'un gültig'], 0]
        ];
    }

    /**
     * @dataProvider ModuleProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ModuleProvider')]
    public function testStandbyCreatesNothing(string $Module, array $Invalid, int $Variables): void
    {
        $this->setReplication(true);
        $Iid = IPS_CreateInstance($this->guid($Module));
        $this->configure($Iid, $Invalid);
        $this->assertSame(self::Standby, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame([], IPS_GetChildrenIDs($Iid));

        $this->setReplication(true, true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertCount($Variables, IPS_GetChildrenIDs($Iid));
    }

    public function testParallelReplicationIsNoStandby(): void
    {
        $this->setReplication(true);
        ReplicationState::$Mode = 0;
        $Iid = IPS_CreateInstance(self::PresenceID);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
    }

    // --- WebHook Receiver ---

    public function testReceiverRejectsRequestsInStandby(): void
    {
        $Iid = IPS_CreateInstance(GUID::Module);
        $this->configure($Iid, ['Hook' => 'sensor']);
        $Child = IPS_CreateInstance(self::SimpleChildID);
        IPS_ConnectInstance($Child, $Iid);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Call = fn (): array => (new ReflectionMethod($Intf, 'HandleRequest'))->invoke($Intf, ['HOOK' => '/hook/sensor', 'REQUEST_URI' => '/hook/sensor', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '192.168.1.5'], [], '');
        $Received = fn (): int => count(IPS\InstanceManager::getInstanceInterface($Child)->Received);

        $this->setReplication(true);
        $this->assertSame(503, $Call()['Code']);
        IPS_ApplyChanges($Iid);
        $this->assertSame(self::Standby, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame('503 Service Unavailable', $Call()['Body']);
        $this->assertSame(0, $Received());

        $this->setReplication(true, true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(200, $Call()['Code']);
        $this->assertSame(1, $Received());
    }

    // --- Geheimnis der Token ---

    public static function TokenProvider(): array
    {
        return [
            'HTTP Server'           => ['HTTPServer', Action::RenewToken],
            'WebHook Receiver'      => ['WebHookReceiver', Action::RenewToken],
            'WebHook Reverse Proxy' => ['HookReverseProxy', NetworkToolkit\HookProxy\Action::RenewTokens]
        ];
    }

    /**
     * @dataProvider TokenProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('TokenProvider')]
    public function testTokenSecretIsNotCreatedInStandby(string $Module, string $Renew): void
    {
        $this->setReplication(true);
        $Iid = IPS_CreateInstance($this->guid($Module));
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Secret = fn (): string => $Intf->GetPersistence()['attributes']['TokenSecret'];
        IPS_ApplyChanges($Iid);
        $this->assertSame('', $Secret());
        $this->expectOutputString($Intf->Translate('This system is in standby, the token cannot be renewed.') . PHP_EOL);
        $Intf->RequestAction($Renew, true);
        $this->assertSame('', $Secret());

        $this->setReplication(true, true);
        IPS_ApplyChanges($Iid);
        $Created = $Secret();
        $this->assertSame(64, strlen($Created));
        $Intf->RequestAction($Renew, true);
        $this->assertNotSame($Created, $Secret());
    }

    /**
     * Ohne Geheimnis wäre das Token für jeden berechenbar: Der Zugriff muss scheitern.
     */
    public function testProxyRejectsTokenWithoutSecret(): void
    {
        $this->setReplication(true);
        $Iid = IPS_CreateInstance($this->guid('HookReverseProxy'));
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Hook = ['Hook' => 'bilder', 'Auth' => NetworkToolkit\HookProxy\AuthMode::Token, 'AllowVisu' => false];
        $Rest = '/' . RequestCheck::Token('', 'bilder') . '/a.png';
        ob_start();
        $Allowed = @(new ReflectionMethod($Intf, 'Authorize'))->invokeArgs($Intf, [$Hook, &$Rest, '192.168.1.5']);
        $Body = ob_get_clean();
        $this->assertFalse($Allowed);
        $this->assertSame('404 Not Found', $Body);
    }

    // --- Hilfsfunktionen ---

    private function guid(string $Module): string
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../' . $Module . '/module.json'), true)['id'];
    }

    private function configure(int $Iid, array $Config): void
    {
        IPS_SetConfiguration($Iid, json_encode(array_merge(json_decode(IPS_GetConfiguration($Iid), true), $Config)));
        IPS_ApplyChanges($Iid);
    }

    private function setReplication(bool $Active, bool $Failover = false): void
    {
        ReplicationState::$Active = $Active;
        ReplicationState::$Mode = 1;
        ReplicationState::$Failover = $Failover;
    }
}
