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
 * und legt dafür Wake-on-LAN- oder DHCP-Sniffer-Instanzen an.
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
        $Instances = $this->GetExistingInstances();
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
        }
        return $Values;
    }

    /**
     * Wake-On-LAN- und DHCP-Sniffer-Instanzen am selben UDP Socket, je Modul mit der MAC als Schlüssel.
     *
     * @return array<string, array<string, int>>
     */
    private function GetExistingInstances(): array
    {
        $Parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $Instances = [self::WakeOnLanID => [], self::DHCPSnifferID => []];
        foreach (array_keys($Instances) as $ModuleID) {
            foreach (IPS_GetInstanceListByModuleID($ModuleID) as $InstanceID) {
                if (IPS_GetInstance($InstanceID)['ConnectionID'] !== $Parent) {
                    continue;
                }
                $Mac = Mac::Normalize((string) IPS_GetProperty($InstanceID, 'Address'));
                if (($Mac !== null) && ($Mac !== '') && !isset($Instances[$ModuleID][$Mac])) {
                    $Instances[$ModuleID][$Mac] = $InstanceID;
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
