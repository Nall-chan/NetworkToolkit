<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/DHCP.php';

eval('declare(strict_types=1);namespace DHCPConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace DHCPConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\DHCP\Mac;
use NetworkToolkit\DHCP\Packet;
use NetworkToolkit\DHCP\Protocol;

/**
 * DHCP Konfigurator: sammelt die Geräte, deren DHCP- bzw. BOOTP-Anfragen am UDP Socket (Port 67) ankommen,
 * und legt dafür Wake-On-LAN-, DHCP-Sniffer- und Network-Presence-Instanzen an.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class DHCPConfigurator extends IPSModuleStrict
{
    use \DHCPConfigurator\DebugHelper;
    use \DHCPConfigurator\Semaphore;

    /** Modul-ID Wake-on-LAN */
    public const WakeOnLanID = '{69028A70-E4E3-44C3-8285-E66D4DCBCD46}';
    /** Modul-ID DHCP Sniffer */
    public const DHCPSnifferID = '{E93BCE5E-BA95-424E-8C3A-BF6AEE6CB976}';
    /** Modul-ID Network Presence */
    public const PresenceID = '{04BC5422-374A-4569-9443-4298E922E802}';
    /** Statusvariablen von DHCP Sniffer (je nach Art) und Wake On LAN, die als Quelle der Anwesenheit dienen */
    private const SourceIdents = [self::DHCPSnifferID => ['EVENT', 'IMPULSE', 'TOGGLE'], self::WakeOnLanID => ['LAST_REQUEST']];
    /** Attribut mit den erkannten Geräten */
    private const AttributeDevices = 'Devices';
    /** Semaphore für das Attribut */
    private const LockDevices = 'Devices';
    /** Interne Aktion: Liste leeren */
    private const ActionClear = 'Clear';
    /** Höchstzahl gemerkter Geräte, die ältesten fallen heraus */
    private const MaxDevices = 500;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterAttributeString(self::AttributeDevices, '{}');
    }

    /**
     * Gleicher UDP Socket wie DHCP Sniffer und Wake-on-LAN.
     *
     * @return string
     */
    public function GetCompatibleParents(): string
    {
        return
        '{
            "type" : "connect",
            "modules": [
                {
                    "moduleID" : "{82347F20-F541-41E1-AC5B-A636FD3AE2D8}",
                    "configuration" : {
                        "BindPort" : 67,
                        "EnableBroadcast" : true,
                        "EnableReuseAddress" : true
                    }
                }
            ]
        }';
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        // Nur Anfragen von Clients (op 1, Ethernet).
        $this->SetReceiveDataFilter('.*"Buffer":"010106.*');
        $this->SetStatus(IS_ACTIVE);
    }

    /**
     * Merkt sich das Gerät einer Anfrage.
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = (string) @hex2bin((string) (json_decode($JSONString, true)['Buffer'] ?? ''));
        $Packet = Packet::Parse($Data);
        if (($Packet === null) || !$Packet->Counts(Protocol::Both)) {
            return '';
        }
        $this->SendDebug('Received', $Packet->Describe(), 0);
        $Locked = $this->lock(self::LockDevices);
        $Devices = $this->ReadDevices();
        $Old = $Devices[$Packet->Mac] ?? [];
        $Devices[$Packet->Mac] = [
            'IP'          => ($Packet->IP !== '') ? $Packet->IP : ($Old['IP'] ?? ''),
            'HostName'    => ($Packet->HostName !== '') ? $Packet->HostName : ($Old['HostName'] ?? ''),
            'VendorClass' => ($Packet->VendorClass !== '') ? $Packet->VendorClass : ($Old['VendorClass'] ?? ''),
            'LastSeen'    => time()
        ];
        if (count($Devices) > self::MaxDevices) {
            uasort($Devices, fn ($a, $b) => $b['LastSeen'] <=> $a['LastSeen']);
            $Devices = array_slice($Devices, 0, self::MaxDevices, true);
        }
        $this->WriteAttributeString(self::AttributeDevices, json_encode($Devices));
        if ($Locked) {
            $this->unlock(self::LockDevices);
        }
        return '';
    }

    /**
     * RequestAction
     *
     * @param  string $Ident
     * @param  mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident === self::ActionClear) {
            $Locked = $this->lock(self::LockDevices);
            $this->WriteAttributeString(self::AttributeDevices, '{}');
            if ($Locked) {
                $this->unlock(self::LockDevices);
            }
            $this->ReloadForm();
            return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
    }

    /**
     * Formular mit den erkannten Geräten.
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $Form['actions'][0]['values'] = $this->GetConfiguratorValues();
        return json_encode($Form);
    }

    /**
     * Zeilen des Konfigurators als Baum: je Gerät eine Zeile, darunter je eine Zeile für
     * Wake On LAN und DHCP Sniffer, damit sich beide unabhängig anlegen lassen.
     * Vorhandene Instanzen am selben Socket erscheinen auch, wenn ihr Gerät noch nicht gehört wurde.
     *
     * @return array
     */
    private function GetConfiguratorValues(): array
    {
        $Others = [];
        $Instances = $this->GetExistingInstances($Others);
        $Devices = $this->ReadDevices();
        // Geräte, die nur als Instanz bekannt sind, ohne Angaben ergänzen.
        foreach ([self::WakeOnLanID, self::DHCPSnifferID] as $ModuleID) {
            foreach (array_keys($Instances[$ModuleID]) as $Mac) {
                $Devices[(string) $Mac] ??= [];
            }
        }
        $Values = [];
        $ID = 0;
        foreach ($Devices as $Mac => $Device) {
            $Mac = (string) $Mac;
            $Address = implode(':', str_split($Mac, 2));
            $HostName = (string) ($Device['HostName'] ?? '');
            $Name = ($HostName !== '') ? $HostName : $Address;
            $ParentID = ++$ID;
            $Values[] = [
                'id'          => $ParentID,
                'address'     => $Address,
                'name'        => $Name,
                'IP'          => (string) ($Device['IP'] ?? ''),
                'VendorClass' => (string) ($Device['VendorClass'] ?? ''),
                'LastSeen'    => isset($Device['LastSeen']) ? date('Y-m-d H:i:s', (int) $Device['LastSeen']) : ''
            ];
            foreach ([self::WakeOnLanID => 'Wake On LAN', self::DHCPSnifferID => 'DHCP Sniffer'] as $ModuleID => $Caption) {
                $InstanceID = $Instances[$ModuleID][$Mac] ?? 0;
                $Values[] = [
                    'id'          => ++$ID,
                    'parent'      => $ParentID,
                    'address'     => $Address,
                    'name'        => $this->Translate($Caption),
                    'IP'          => '',
                    'VendorClass' => '',
                    'LastSeen'    => '',
                    'instanceID'  => $InstanceID,
                    'create'      => [
                        'moduleID'      => $ModuleID,
                        'configuration' => ['Address' => $Address],
                        'name'          => $Name
                    ]
                ];
            }
            $Values[] = ['id' => ++$ID, 'parent' => $ParentID] + $this->GetPresenceRow($Instances, $Mac, $Address, $Name, (string) ($Device['IP'] ?? ''));
        }
        // Übrige Instanzen ohne gültige MAC-Adresse oder als weitere Instanz zur selben MAC, damit keine aus der Liste fällt.
        foreach ($Others as $InstanceID => $Address) {
            $Values[] = [
                'id'          => ++$ID,
                'address'     => ($Address !== '') ? $Address : $this->Translate('(no MAC address)'),
                'name'        => IPS_GetName($InstanceID),
                'IP'          => '',
                'VendorClass' => '',
                'LastSeen'    => '',
                'instanceID'  => $InstanceID
            ];
        }
        return $Values;
    }

    /**
     * Unterzeile Network Presence: Quellen sind die Variablen des DHCP Sniffers bzw. Wake On LAN dieses Geräts.
     * Ohne eine dieser Instanzen gibt es noch keine Variable, die die Anwesenheit beobachten könnte.
     */
    private function GetPresenceRow(array $Instances, string $Mac, string $Address, string $Name, string $IP): array
    {
        $Sources = [];
        foreach (self::SourceIdents as $ModuleID => $Idents) {
            $InstanceID = $Instances[$ModuleID][$Mac] ?? 0;
            foreach ($Idents as $Ident) {
                $VariableID = ($InstanceID > 0) ? @IPS_GetObjectIDByIdent($Ident, $InstanceID) : false;
                if (is_int($VariableID) && ($VariableID > 0)) {
                    $Sources[] = ['VariableID' => $VariableID, 'Rule' => 0, 'ComePattern' => '', 'GoPattern' => ''];
                }
            }
        }
        $Row = [
            'address'     => $Address,
            'name'        => $this->Translate('Network Presence'),
            'IP'          => '',
            'VendorClass' => '',
            'LastSeen'    => '',
            'instanceID'  => $this->FindPresence(array_column($Sources, 'VariableID'))
        ];
        if (count($Sources) === 0) {
            $Row['name'] = $this->Translate('Network Presence (create DHCP Sniffer or Wake On LAN first)');
            return $Row;
        }
        $Row['create'] = [
            'moduleID'      => self::PresenceID,
            'configuration' => ['Sources' => json_encode($Sources), 'PingHost' => $IP],
            'name'          => $Name
        ];
        return $Row;
    }

    /**
     * Sucht eine Network-Presence-Instanz, die eine der Variablen beobachtet.
     *
     * @param int[] $VariableIDs
     */
    private function FindPresence(array $VariableIDs): int
    {
        if (count($VariableIDs) === 0) {
            return 0;
        }
        foreach (IPS_GetInstanceListByModuleID(self::PresenceID) as $InstanceID) {
            $Sources = json_decode((string) IPS_GetProperty($InstanceID, 'Sources'), true);
            foreach (is_array($Sources) ? $Sources : [] as $Source) {
                if (in_array((int) ($Source['VariableID'] ?? 0), $VariableIDs, true)) {
                    return $InstanceID;
                }
            }
        }
        return 0;
    }

    /**
     * Wake-On-LAN- und DHCP-Sniffer-Instanzen am selben UDP Socket, je Modul mit der MAC als Schlüssel.
     *
     * @param  array<int, string> $Others erhält die übrigen Instanzen (ohne gültige MAC oder doppelt), Instanz-ID => eingetragene Adresse
     * @return array<string, array<string, int>>
     */
    private function GetExistingInstances(array &$Others): array
    {
        $Parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $Instances = [self::WakeOnLanID => [], self::DHCPSnifferID => []];
        foreach (array_keys($Instances) as $ModuleID) {
            foreach (IPS_GetInstanceListByModuleID($ModuleID) as $InstanceID) {
                if (IPS_GetInstance($InstanceID)['ConnectionID'] !== $Parent) {
                    continue;
                }
                $Address = trim((string) IPS_GetProperty($InstanceID, 'Address'));
                $Mac = Mac::Normalize($Address);
                if (($Mac !== null) && ($Mac !== '') && !isset($Instances[$ModuleID][$Mac])) {
                    $Instances[$ModuleID][$Mac] = $InstanceID;
                } else {
                    $Others[$InstanceID] = $Address;
                }
            }
        }
        return $Instances;
    }
    /**
     * Gemerkte Geräte, Schlüssel ist die MAC.
     *
     * @return array<string, array>
     */
    private function ReadDevices(): array
    {
        $Devices = json_decode($this->ReadAttributeString(self::AttributeDevices), true);
        return is_array($Devices) ? $Devices : [];
    }
}
