<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/DHCPSnifferConstants.php';
require_once __DIR__ . '/../libs/DHCP.php';

use NetworkToolkit\DHCPSniffer\Mac;
use NetworkToolkit\DHCPSniffer\MessageType;
use NetworkToolkit\DHCPSniffer\Packet;
use NetworkToolkit\DHCPSniffer\Protocol;
use PHPUnit\Framework\TestCase;

/**
 * Tests des DHCP Sniffer: Paketauswertung (lib) und Instanz (Stubs).
 *
 * Die Pakete sind einem echten DHCPREQUEST eines Android-Smartphones nachgebaut
 * (gleiche Optionen in gleicher Reihenfolge), MAC und IP anonymisiert.
 */
class DHCPSnifferTest extends TestCase
{
    private const ModuleID = '{E93BCE5E-BA95-424E-8C3A-BF6AEE6CB976}';
    private const Mac = '021122334455';
    private const MacInput = '02:11:22:33:44:55';

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
    }

    // --- Paketauswertung ---

    public function testParseRealRequest(): void
    {
        $Packet = Packet::Parse(self::Build());
        $this->assertNotNull($Packet);
        $this->assertSame(0x6B6979B6, $Packet->Xid);
        $this->assertSame(self::Mac, $Packet->Mac);
        $this->assertTrue($Packet->IsDHCP);
        $this->assertSame(MessageType::Request, $Packet->MessageType);
        $this->assertSame('POCO-X5-5G', $Packet->HostName);
        $this->assertSame('192.168.1.60', $Packet->IP);
    }

    public function testMessageTypeNotFirstOption(): void
    {
        // Option 61 und 12 vor Option 53: wurde bis Version 5.0 nicht erkannt.
        $Options = self::ClientId() . self::Option(12, 'host') . self::Option(53, chr(MessageType::Request));
        $Packet = Packet::Parse(self::Build(options: $Options));
        $this->assertSame(MessageType::Request, $Packet->MessageType);
        $this->assertTrue($Packet->Counts(Protocol::DHCP));
    }

    public function testPadOptionsAreSkipped(): void
    {
        $Packet = Packet::Parse(self::Build(options: "\x00\x00" . self::Option(53, chr(MessageType::Discover))));
        $this->assertSame(MessageType::Discover, $Packet->MessageType);
    }

    public function testTruncatedOptionsDoNotFail(): void
    {
        $Packet = Packet::Parse(self::Build(options: self::Option(53, chr(MessageType::Request)) . "\x0C\x20abc", end: false));
        $this->assertSame(MessageType::Request, $Packet->MessageType);
        $this->assertSame('', $Packet->HostName);
    }

    public function testPresenceTypes(): void
    {
        $Expected = [
            MessageType::Discover => true,
            MessageType::Request  => true,
            MessageType::Inform   => true,
            MessageType::Decline  => false,
            MessageType::Release  => false
        ];
        foreach ($Expected as $Type => $Counts) {
            $Packet = Packet::Parse(self::Build(options: self::Option(53, chr($Type))));
            $this->assertSame($Counts, $Packet->Counts(Protocol::DHCP), MessageType::Names[$Type]);
            $this->assertSame($Counts, $Packet->Counts(Protocol::Both), MessageType::Names[$Type]);
            $this->assertFalse($Packet->Counts(Protocol::BOOTP), MessageType::Names[$Type]);
        }
    }

    public function testBootp(): void
    {
        $Packet = Packet::Parse(self::Build(dhcp: false));
        $this->assertFalse($Packet->IsDHCP);
        $this->assertNull($Packet->MessageType);
        $this->assertTrue($Packet->Counts(Protocol::BOOTP));
        $this->assertTrue($Packet->Counts(Protocol::Both));
        $this->assertFalse($Packet->Counts(Protocol::DHCP));
    }

    public function testDhcpWithoutMessageTypeDoesNotCount(): void
    {
        $Packet = Packet::Parse(self::Build(options: self::Option(12, 'host')));
        $this->assertTrue($Packet->IsDHCP);
        $this->assertFalse($Packet->Counts(Protocol::Both));
    }

    public function testNoClientRequest(): void
    {
        $this->assertNull(Packet::Parse(''));
        $this->assertNull(Packet::Parse(str_repeat("\x00", 300)));
        $Reply = self::Build();
        $Reply[0] = "\x02"; // BOOTREPLY
        $this->assertNull(Packet::Parse($Reply));
    }

    public function testMacNormalize(): void
    {
        $this->assertSame(self::Mac, Mac::Normalize(self::MacInput));
        $this->assertSame(self::Mac, Mac::Normalize('02-11-22-33-44-55'));
        $this->assertSame(self::Mac, Mac::Normalize(' 02 11 22 33 44 55 '));
        $this->assertSame(self::Mac, Mac::Normalize('021122334455'));
        $this->assertSame('ABCDEF012345', Mac::Normalize('ab:cd:ef:01:23:45'));
        $this->assertSame('', Mac::Normalize(''));
        $this->assertNull(Mac::Normalize('02:11:22:33:44'));
        $this->assertNull(Mac::Normalize('02:11:22:33:44:GG'));
    }

    public function testFilterMatchesOnlyChaddr(): void
    {
        $Filter = '/' . str_replace('/', '\/', Mac::ReceiveFilter(self::Mac)) . '/';
        $this->assertSame(1, preg_match($Filter, self::Json(self::Build())));
        // MAC nur in Option 61, chaddr ist ein anderes Gerät: kein Treffer.
        $this->assertSame(0, preg_match($Filter, self::Json(self::Build(mac: 'AABBCCDDEEFF'))));
    }

    // --- Instanz ---

    public function testStatus(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->Configure($Iid, ['Address' => '02:11:22']);
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->Configure($Iid, ['Address' => self::MacInput]);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
    }

    public function testVariableFollowsAction(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->Configure($Iid, ['Address' => self::MacInput, 'Action' => 0]);
        $this->assertSame(['EVENT'], $this->Idents($Iid));
        $this->Configure($Iid, ['Action' => 2]);
        $this->assertSame(['TOGGLE'], $this->Idents($Iid));
        $this->Configure($Iid, ['Action' => 1]);
        $this->assertSame(['IMPULSE'], $this->Idents($Iid));
    }

    public function testExistingVariableKeepsName(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->Configure($Iid, ['Address' => self::MacInput]);
        $Vid = IPS_GetObjectIDByIdent('EVENT', $Iid);
        IPS_SetName($Vid, 'EVENT');
        IPS_ApplyChanges($Iid);
        $this->assertSame($Vid, IPS_GetObjectIDByIdent('EVENT', $Iid));
        $this->assertSame('EVENT', IPS_GetName($Vid));
    }

    public function testToggleOncePerTransaction(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->Configure($Iid, ['Address' => self::MacInput, 'Action' => 2]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Vid = IPS_GetObjectIDByIdent('TOGGLE', $Iid);
        $Discover = self::Build(options: self::Option(53, chr(MessageType::Discover)));
        $Intf->ReceiveData(self::Json($Discover));
        $Intf->ReceiveData(self::Json(self::Build())); // REQUEST derselben Transaktion
        $Intf->ReceiveData(self::Json(self::Build())); // Wiederholung
        $this->assertTrue(GetValue($Vid));
        $Intf->ReceiveData(self::Json(self::Build(xid: 0x01020304)));
        $this->assertFalse(GetValue($Vid));
    }

    public function testOtherDeviceAndIgnoredTypes(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->Configure($Iid, ['Address' => self::MacInput, 'Action' => 2, 'Protocol' => 0]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Vid = IPS_GetObjectIDByIdent('TOGGLE', $Iid);
        $Intf->ReceiveData(self::Json(self::Build(mac: 'AABBCCDDEEFF')));
        $Intf->ReceiveData(self::Json(self::Build(xid: 2, options: self::Option(53, chr(MessageType::Release)))));
        $Intf->ReceiveData(self::Json(self::Build(xid: 3, dhcp: false)));
        $Intf->ReceiveData(json_encode(['Buffer' => 'zz']));
        $this->assertFalse(GetValue($Vid));
    }

    public function testEventSetsTrue(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->Configure($Iid, ['Address' => self::MacInput]);
        IPS\InstanceManager::getInstanceInterface($Iid)->ReceiveData(self::Json(self::Build()));
        $this->assertTrue(GetValue(IPS_GetObjectIDByIdent('EVENT', $Iid)));
    }

    // --- Hilfsfunktionen ---

    /**
     * Baut eine Client-Anfrage nach.
     */
    private static function Build(string $mac = self::Mac, int $xid = 0x6B6979B6, bool $dhcp = true, ?string $options = null, bool $end = true): string
    {
        $Data = "\x01\x01\x06\x00" . pack('N', $xid) . str_repeat("\x00", 20) . hex2bin($mac) . str_repeat("\x00", 10 + 64 + 128);
        if (!$dhcp) {
            return $Data . str_repeat("\x00", 64);
        }
        if ($options === null) {
            // Reihenfolge wie im echten Mitschnitt: 53, 61, 50, 57, 60, 12, 55
            $options = self::Option(53, chr(MessageType::Request))
                . self::ClientId()
                . self::Option(50, inet_pton('192.168.1.60'))
                . self::Option(57, "\x05\xDC")
                . self::Option(60, 'android-dhcp-14')
                . self::Option(12, 'POCO-X5-5G')
                . self::Option(55, "\x01\x03\x06\x0F\x1A\x1C\x33\x3A\x3B\x2B\x72\x6C");
        }
        return $Data . "\x63\x82\x53\x63" . $options . ($end ? "\xFF" : '');
    }

    private static function ClientId(): string
    {
        return self::Option(61, "\x01" . hex2bin(self::Mac));
    }

    private static function Option(int $Code, string $Value): string
    {
        return chr($Code) . chr(strlen($Value)) . $Value;
    }

    /**
     * Datenfluss-Paket wie vom UDP Socket (Hex in Großbuchstaben).
     */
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
}
