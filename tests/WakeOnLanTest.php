<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/DHCP.php';
require_once __DIR__ . '/../libs/WakeOnLan.php';

use NetworkToolkit\WakeOnLan\MagicPacket;
use PHPUnit\Framework\TestCase;

/**
 * Tests von Wake-on-LAN und DHCP Konfigurator (Stubs, ohne Netzwerkzugriff).
 */
class WakeOnLanTest extends TestCase
{
    private const WakeOnLanID = '{69028A70-E4E3-44C3-8285-E66D4DCBCD46}';
    private const ConfiguratorID = '{AD2213EC-C851-4588-A89B-55016B23E167}';
    private const SnifferID = '{E93BCE5E-BA95-424E-8C3A-BF6AEE6CB976}';
    private const PresenceID = '{04BC5422-374A-4569-9443-4298E922E802}';
    private const Mac = '021122334455';
    private const MacInput = '02:11:22:33:44:55';

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
    }

    // --- Magic Packet ---

    public function testMagicPacket(): void
    {
        $Packet = MagicPacket::Build(self::Mac);
        $this->assertSame(102, strlen($Packet));
        $this->assertSame(str_repeat('FF', 6) . str_repeat(self::Mac, 16), strtoupper(bin2hex($Packet)));
    }

    public function testTargetValidation(): void
    {
        $this->assertTrue(MagicPacket::IsValidTarget('255.255.255.255'));
        $this->assertTrue(MagicPacket::IsValidTarget('192.168.1.255'));
        $this->assertFalse(MagicPacket::IsValidTarget('192.168.1'));
        $this->assertFalse(MagicPacket::IsValidTarget('ff02::1'));
        $this->assertFalse(MagicPacket::IsValidTarget('pc.local'));
    }

    // --- Wake-on-LAN ---

    public function testInstanceFunctionDoesNotCollideWithPhp(): void
    {
        // Die Stubs legen WOL_Wake selbst an, eine echte Kollision wäre eine interne PHP-Funktion.
        $this->assertFalse(function_exists('wol_wake') && (new ReflectionFunction('wol_wake'))->isInternal());
    }

    public function testStatusAndVariables(): void
    {
        $Iid = IPS_CreateInstance(self::WakeOnLanID);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->Configure($Iid, ['Address' => 'xx']);
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->Configure($Iid, ['Address' => self::MacInput, 'Target' => '192.168.1']);
        $this->assertSame(202, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->Configure($Iid, ['Target' => '192.168.1.255']);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame(self::MacInput, IPS_GetObject($Iid)['ObjectSummary']);
        $this->assertSame(['IP', 'LAST_REQUEST', 'REACHABLE', 'WAKE'], $this->Idents($Iid));
        $this->Configure($Iid, ['PingInterval' => 0]);
        $this->assertSame(['IP', 'LAST_REQUEST', 'WAKE'], $this->Idents($Iid));
    }

    public function testDhcpRequestUpdatesVariables(): void
    {
        $Iid = IPS_CreateInstance(self::WakeOnLanID);
        $this->Configure($Iid, ['Address' => self::MacInput]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Intf->ReceiveData(self::Json(self::Request(self::Mac, '192.168.1.60')));
        $this->assertSame('192.168.1.60', GetValue(IPS_GetObjectIDByIdent('IP', $Iid)));
        $this->assertTrue(GetValue(IPS_GetObjectIDByIdent('REACHABLE', $Iid)));
        $this->assertGreaterThan(time() - 5, GetValue(IPS_GetObjectIDByIdent('LAST_REQUEST', $Iid)));
        // Fremdes Gerät ändert nichts.
        $Intf->ReceiveData(self::Json(self::Request('AABBCCDDEEFF', '192.168.1.99')));
        $this->assertSame('192.168.1.60', GetValue(IPS_GetObjectIDByIdent('IP', $Iid)));
    }

    public function testWakeWithoutMacFails(): void
    {
        $Iid = IPS_CreateInstance(self::WakeOnLanID);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($Intf->Translate('No valid MAC address configured') . PHP_EOL);
        $this->assertFalse($Intf->Wake());
    }

    public function testDataFlowPacket(): void
    {
        $Packet = MagicPacket::Build(self::Mac);
        // Allgemeiner Broadcast: Rundruf des UDP Socket, ClientIP leer.
        $this->assertSame([
            'DataID'     => '{8E4D9B23-E0F2-1E05-41D8-C21EA53B8706}',
            'Buffer'     => bin2hex($Packet),
            'ClientIP'   => '',
            'ClientPort' => 9,
            'Broadcast'  => true
        ], MagicPacket::DataFlowPacket($Packet, '255.255.255.255', 9));
        // Gerichteter Broadcast und Unicast gehen als ClientIP an den Socket.
        $Data = MagicPacket::DataFlowPacket($Packet, '192.168.1.255', 7);
        $this->assertSame('192.168.1.255', $Data['ClientIP']);
        $this->assertSame(7, $Data['ClientPort']);
        $this->assertFalse($Data['Broadcast']);
    }

    public function testWakeSendsViaParent(): void
    {
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/IOStubs/library.json');
        $Socket = IPS_CreateInstance('{82347F20-F541-41E1-AC5B-A636FD3AE2D8}');
        IPS_SetConfiguration($Socket, json_encode(['Open' => true, 'BindPort' => 67, 'EnableBroadcast' => true]));
        IPS_ApplyChanges($Socket);
        $Iid = IPS_CreateInstance(self::WakeOnLanID);
        IPS_ConnectInstance($Iid, $Socket);
        $this->Configure($Iid, ['Address' => self::MacInput, 'Target' => '192.168.1.255']);
        $this->assertTrue(IPS\InstanceManager::getInstanceInterface($Iid)->Wake());
        $Sent = IPS\InstanceManager::getInstanceInterface($Socket)->PopPacket();
        // Der Kernel dekodiert den Hex-Buffer für das (klassische) IO.
        $this->assertSame(MagicPacket::Build(self::Mac), $Sent['Buffer']);
        $this->assertSame('192.168.1.255', $Sent['ClientIP']);
        $this->assertSame(9, $Sent['ClientPort']);
        $this->assertSame(0, $Sent['Broadcast']);
    }

    public function testWakeWithoutActiveParentFails(): void
    {
        $Iid = IPS_CreateInstance(self::WakeOnLanID);
        $this->Configure($Iid, ['Address' => self::MacInput]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($Intf->Translate('Magic packet could not be sent: UDP Socket is not active') . PHP_EOL);
        $this->assertFalse($Intf->Wake());
    }

    // --- DHCP Konfigurator ---

    public function testConfiguratorCollectsDevices(): void
    {
        $Iid = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Iid);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Intf->ReceiveData(self::Json(self::Request(self::Mac, '192.168.1.60', 'pc-buero')));
        $Intf->ReceiveData(self::Json(self::Request('AABBCCDDEEFF', '192.168.1.70')));
        $Values = $this->ConfiguratorValues($Iid);
        // Je Gerät eine Zeile und drei Unterzeilen.
        $this->assertCount(8, $Values);
        $Device = $this->DeviceRow($Values, self::MacInput);
        $this->assertSame('pc-buero', $Device['name']);
        $this->assertSame('192.168.1.60', $Device['IP']);
        $this->assertArrayNotHasKey('create', $Device);
        [$Wol, $Sniffer] = $this->ChildRows($Values, $Device['id']);
        $this->assertSame(self::WakeOnLanID, $Wol['create']['moduleID']);
        $this->assertSame(['Address' => self::MacInput], $Wol['create']['configuration']);
        $this->assertSame('pc-buero', $Wol['create']['name']);
        $this->assertSame(0, $Wol['instanceID']);
        $this->assertSame(self::SnifferID, $Sniffer['create']['moduleID']);
        $this->assertSame(0, $Sniffer['instanceID']);
        // Ohne Hostname steht die MAC als Name.
        $this->assertSame('AA:BB:CC:DD:EE:FF', $this->DeviceRow($Values, 'AA:BB:CC:DD:EE:FF')['name']);
    }

    public function testConfiguratorKeepsKnownData(): void
    {
        $Iid = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Iid);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Intf->ReceiveData(self::Json(self::Request(self::Mac, '192.168.1.60', 'pc-buero')));
        // DISCOVER ohne IP und Hostname
        $Intf->ReceiveData(self::Json(self::Request(self::Mac, '', '', 1)));
        $Device = $this->DeviceRow($this->ConfiguratorValues($Iid), self::MacInput);
        $this->assertSame('pc-buero', $Device['name']);
        $this->assertSame('192.168.1.60', $Device['IP']);
    }

    public function testConfiguratorBothModulesIndependent(): void
    {
        $Conf = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Conf);
        $Sniffer = IPS_CreateInstance(self::SnifferID);
        $this->Configure($Sniffer, ['Address' => self::MacInput]);
        IPS\InstanceManager::getInstanceInterface($Conf)->ReceiveData(self::Json(self::Request(self::Mac, '192.168.1.60')));
        $Values = $this->ConfiguratorValues($Conf);
        [$WolRow, $SnifferRow] = $this->ChildRows($Values, $this->DeviceRow($Values, self::MacInput)['id']);
        // Ein vorhandener DHCP Sniffer verhindert das Anlegen von Wake On LAN nicht.
        $this->assertSame(0, $WolRow['instanceID']);
        $this->assertSame($Sniffer, $SnifferRow['instanceID']);
        $Wol = IPS_CreateInstance(self::WakeOnLanID);
        $this->Configure($Wol, ['Address' => '02-11-22-33-44-55']);
        $Values = $this->ConfiguratorValues($Conf);
        [$WolRow, $SnifferRow] = $this->ChildRows($Values, $this->DeviceRow($Values, self::MacInput)['id']);
        $this->assertSame($Wol, $WolRow['instanceID']);
        $this->assertSame($Sniffer, $SnifferRow['instanceID']);
    }

    public function testConfiguratorPresenceNeedsSource(): void
    {
        $Conf = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Conf);
        IPS\InstanceManager::getInstanceInterface($Conf)->ReceiveData(self::Json(self::Request(self::Mac, '192.168.1.60', 'handy')));
        $Values = $this->ConfiguratorValues($Conf);
        $Presence = $this->ChildRows($Values, $this->DeviceRow($Values, self::MacInput)['id'])[2];
        // Ohne DHCP Sniffer oder Wake On LAN gibt es keine Quelle: nicht anlegbar.
        $this->assertArrayNotHasKey('create', $Presence);
        $this->assertSame(0, $Presence['instanceID']);

        $Sniffer = IPS_CreateInstance(self::SnifferID);
        $this->Configure($Sniffer, ['Address' => self::MacInput]);
        $Wol = IPS_CreateInstance(self::WakeOnLanID);
        $this->Configure($Wol, ['Address' => self::MacInput]);
        $Values = $this->ConfiguratorValues($Conf);
        $Presence = $this->ChildRows($Values, $this->DeviceRow($Values, self::MacInput)['id'])[2];
        $this->assertSame(self::PresenceID, $Presence['create']['moduleID']);
        $this->assertSame('handy', $Presence['create']['name']);
        $this->assertSame('192.168.1.60', $Presence['create']['configuration']['PingHost']);
        $Sources = json_decode($Presence['create']['configuration']['Sources'], true);
        $this->assertSame([IPS_GetObjectIDByIdent('EVENT', $Sniffer), IPS_GetObjectIDByIdent('LAST_REQUEST', $Wol)], array_column($Sources, 'VariableID'));
        $this->assertSame([0, 0], array_column($Sources, 'Rule'));

        // Eine Instanz, die eine dieser Variablen beobachtet, gilt als vorhanden.
        $Instance = IPS_CreateInstance(self::PresenceID);
        IPS_SetConfiguration($Instance, json_encode(['Sources' => json_encode([['VariableID' => IPS_GetObjectIDByIdent('EVENT', $Sniffer), 'Rule' => 0, 'ComePattern' => '', 'GoPattern' => '']]), 'PingHost' => '', 'PingInterval' => 60, 'AbsentTimeout' => 15, 'GoDelay' => 60]));
        IPS_ApplyChanges($Instance);
        $Values = $this->ConfiguratorValues($Conf);
        $this->assertSame($Instance, $this->ChildRows($Values, $this->DeviceRow($Values, self::MacInput)['id'])[2]['instanceID']);
    }

    public function testConfiguratorShowsInstancesOfUnknownDevices(): void
    {
        $Conf = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Conf);
        $Sniffer = IPS_CreateInstance(self::SnifferID);
        $this->Configure($Sniffer, ['Address' => '0A:00:00:00:00:01']);
        $Values = $this->ConfiguratorValues($Conf);
        $Device = $this->DeviceRow($Values, '0A:00:00:00:00:01');
        $this->assertSame('', $Device['LastSeen']);
        [$WolRow, $SnifferRow] = $this->ChildRows($Values, $Device['id']);
        $this->assertSame(0, $WolRow['instanceID']);
        $this->assertSame($Sniffer, $SnifferRow['instanceID']);
    }
    public function testConfiguratorClear(): void
    {
        $Iid = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Iid);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Intf->ReceiveData(self::Json(self::Request(self::Mac, '192.168.1.60')));
        $Intf->RequestAction('Clear', true);
        $this->assertSame([], $this->ConfiguratorValues($Iid));
    }

    public function testConfiguratorListsInstancesWithoutOrDuplicateMac(): void
    {
        $Conf = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ApplyChanges($Conf);
        $Empty = IPS_CreateInstance(self::SnifferID);
        $First = IPS_CreateInstance(self::SnifferID);
        $this->Configure($First, ['Address' => '0A:00:00:00:00:02']);
        $Second = IPS_CreateInstance(self::SnifferID);
        $this->Configure($Second, ['Address' => '0a-00-00-00-00-02']);
        $Values = $this->ConfiguratorValues($Conf);
        $SnifferRow = $this->ChildRows($Values, $this->DeviceRow($Values, '0A:00:00:00:00:02')['id'])[1];
        $this->assertSame($First, $SnifferRow['instanceID']);
        $Others = array_values(array_filter($Values, fn ($Row) => in_array($Row['instanceID'] ?? 0, [$Empty, $Second], true) && !isset($Row['parent'])));
        $this->assertSame(['(no MAC address)', '0a-00-00-00-00-02'], array_column($Others, 'address'));
        $this->assertArrayNotHasKey('create', $Others[0]);
    }

    // --- Hilfsfunktionen ---

    /**
     * DHCP-Anfrage (Standard DHCPREQUEST) mit optionaler IP (Option 50) und Hostname (Option 12).
     */
    private static function Request(string $Mac, string $IP, string $HostName = '', int $Type = 3): string
    {
        $Options = chr(53) . chr(1) . chr($Type);
        if ($IP !== '') {
            $Options .= chr(50) . chr(4) . inet_pton($IP);
        }
        if ($HostName !== '') {
            $Options .= chr(12) . chr(strlen($HostName)) . $HostName;
        }
        return "\x01\x01\x06\x00" . random_bytes(4) . str_repeat("\x00", 20) . hex2bin($Mac) . str_repeat("\x00", 202) . "\x63\x82\x53\x63" . $Options . "\xFF";
    }

    private static function Json(string $Data): string
    {
        return json_encode(['Buffer' => strtoupper(bin2hex($Data)), 'DataID' => '{018EF6B5-AB94-40C6-AA53-46943E824ACF}']);
    }

    private function Configure(int $Iid, array $Config): void
    {
        $Current = json_decode(IPS_GetConfiguration($Iid), true);
        IPS_SetConfiguration($Iid, json_encode(array_merge($Current, $Config)));
        IPS_ApplyChanges($Iid);
    }

    private function Idents(int $Iid): array
    {
        $Idents = [];
        foreach (IPS_GetChildrenIDs($Iid) as $Child) {
            $Idents[] = IPS_GetObject($Child)['ObjectIdent'];
        }
        sort($Idents);
        return $Idents;
    }

    private function ConfiguratorValues(int $Iid): array
    {
        $Form = json_decode(IPS\InstanceManager::getInstanceInterface($Iid)->GetConfigurationForm(), true);
        return $Form['actions'][0]['values'];
    }

    private function DeviceRow(array $Values, string $Address): array
    {
        foreach ($Values as $Row) {
            if (($Row['address'] === $Address) && !isset($Row['parent'])) {
                return $Row;
            }
        }
        $this->fail('Zeile ' . $Address . ' fehlt');
    }

    /**
     * Unterzeilen eines Geräts: [Wake On LAN, DHCP Sniffer, Network Presence].
     */
    private function ChildRows(array $Values, int $ParentID): array
    {
        $Rows = array_values(array_filter($Values, fn ($Row) => ($Row['parent'] ?? 0) === $ParentID));
        $this->assertCount(3, $Rows);
        return $Rows;
    }
}
