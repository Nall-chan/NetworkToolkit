<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/SNMPConstants.php';

eval('declare(strict_types=1);namespace SNMPTrapConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\SNMPTrap\DeviceProperty;
use NetworkToolkit\SNMPTrap\Field;
use NetworkToolkit\SNMPTrap\GUID;
use NetworkToolkit\SNMPTrap\ServerFunction;

/**
 * SNMP Trap Configurator: zeigt die Absender, deren Traps beim SNMP Trap Server ankamen,
 * und legt dafür SNMP Trap Devices an.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class SNMPTrapConfigurator extends IPSModuleStrict
{
    use \SNMPTrapConfigurator\DebugHelper;

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        parent::ApplyChanges();
        // Der Konfigurator braucht keine Traps, die Liste fragt er beim Server ab.
        $this->SetReceiveDataFilter('.*"DataID":"\{00000000-0000-0000-0000-000000000000\}".*');
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        $this->SetStatus(IS_ACTIVE);
        // Andere Instanzen (Socket) erst ab KR_READY lesen, beim Start fehlt ihnen noch die Schnittstelle.
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->SetSummary($this->GetServerSummary());
    }

    /**
     * Zusammenfassung nach dem Start und bei Wechsel des Servers aktualisieren.
     *
     * @param  int $TimeStamp
     * @param  int $SenderID
     * @param  int $Message
     * @param  array $Data
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        if (($Message === IPS_KERNELSTARTED) || ($Message === FM_CONNECT) || ($Message === FM_DISCONNECT)) {
            $this->SetSummary($this->GetServerSummary());
        }
    }

    /**
     * Traps werden nicht ausgewertet.
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        return '';
    }

    /**
     * Formular mit den bekannten Absendern.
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
     * Zeilen: Absender und vorhandene SNMP Trap Devices am selben Server.
     *
     * @return array
     */
    private function GetConfiguratorValues(): array
    {
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return [];
        }
        $Instances = $this->GetExistingInstances();
        $Values = [];
        foreach ($this->GetSenders() as $Host => $Sender) {
            $Host = (string) $Host;
            // Erste Instanz mit genau diesem Absender; weitere (z.B. mit anderem OID-Filter) folgen unten.
            $InstanceID = array_search($Host, $Instances, true);
            if ($InstanceID !== false) {
                unset($Instances[$InstanceID]);
            }
            $Values[] = [
                'address'    => $Host,
                'name'       => $Host,
                'Version'    => 'v' . ($Sender['Version'] ?? ''),
                'User'       => $Sender['User'] ?? '',
                'TrapOID'    => $Sender[Field::TrapOID] ?? '',
                'Count'      => $Sender['Count'] ?? 0,
                'LastSeen'   => date('Y-m-d H:i:s', (int) ($Sender['LastSeen'] ?? 0)),
                'instanceID' => ($InstanceID === false) ? 0 : $InstanceID,
                'create'     => [
                    'moduleID'      => GUID::Device,
                    'configuration' => [DeviceProperty::Host => $Host],
                    'name'          => 'SNMP ' . $Host
                ]
            ];
        }
        // Übrige Instanzen: Absender seit dem Start still, ohne Absender (alle) oder weitere Instanz zum selben Absender.
        foreach ($Instances as $InstanceID => $Host) {
            $Values[] = [
                'address'    => ($Host !== '') ? $Host : $this->Translate('(all senders)'),
                'name'       => IPS_GetName($InstanceID),
                'Version'    => '',
                'User'       => '',
                'TrapOID'    => '',
                'Count'      => 0,
                'LastSeen'   => '',
                'instanceID' => $InstanceID
            ];
        }
        return $Values;
    }

    /**
     * Absenderliste vom Server.
     */
    private function GetSenders(): array
    {
        if (!$this->HasActiveParent()) {
            return [];
        }
        $Senders = json_decode((string) $this->SendDataToParent(json_encode(['DataID' => GUID::ToServer, 'Function' => ServerFunction::GetSenders])), true);
        return is_array($Senders) ? $Senders : [];
    }

    /**
     * Alle SNMP Trap Devices am selben Server, auch ohne Absender oder mit doppeltem Absender.
     *
     * @return array<int, string> Instanz-ID => Absender ('' = alle Absender)
     */
    private function GetExistingInstances(): array
    {
        $Parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $Instances = [];
        foreach (IPS_GetInstanceListByModuleID(GUID::Device) as $InstanceID) {
            if (IPS_GetInstance($InstanceID)['ConnectionID'] === $Parent) {
                $Instances[$InstanceID] = trim((string) IPS_GetProperty($InstanceID, DeviceProperty::Host));
            }
        }
        return $Instances;
    }

    /**
     * Port des UDP Socket am Server für die Zusammenfassung.
     */
    private function GetServerSummary(): string
    {
        $Server = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (($Server <= 0) || !IPS_InstanceExists($Server)) {
            return '';
        }
        $Socket = IPS_GetInstance($Server)['ConnectionID'];
        if (($Socket <= 0) || !IPS_InstanceExists($Socket) || (IPS_GetInstance($Socket)['ModuleInfo']['ModuleID'] !== GUID::UDPSocket)) {
            return '';
        }
        return 'UDP ' . IPS_GetProperty($Socket, 'BindPort');
    }
}
