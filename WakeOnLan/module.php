<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/DHCP.php';
require_once dirname(__DIR__) . '/libs/WakeOnLan.php';

eval('declare(strict_types=1);namespace WakeOnLan {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace WakeOnLan {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace WakeOnLan {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ReplicationHelper.php') . '}');
eval('declare(strict_types=1);namespace WakeOnLan {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/VariableHelper.php') . '}');

use NetworkToolkit\DHCP\Mac;
use NetworkToolkit\DHCP\Packet;
use NetworkToolkit\DHCP\Protocol;
use NetworkToolkit\WakeOnLan\Attribute;
use NetworkToolkit\WakeOnLan\Defaults;
use NetworkToolkit\WakeOnLan\MagicPacket;
use NetworkToolkit\WakeOnLan\Property;
use NetworkToolkit\WakeOnLan\Status;
use NetworkToolkit\WakeOnLan\Timer;
use NetworkToolkit\WakeOnLan\Timing;
use NetworkToolkit\WakeOnLan\Variable;

/**
 * Wake-on-LAN: weckt ein Gerät per Magic Packet, zeigt per Ping, ob es erreichbar ist,
 * und hört am UDP Socket (Port 67) mit, wann es eine IP-Adresse anfragt.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.12
 *
 * @property int $FastPingUntil Ende der schnellen Pings nach dem Aufwecken (Unix-Zeit)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class WakeOnLAN extends IPSModuleStrict
{
    use \WakeOnLan\BufferHelper;
    use \WakeOnLan\DebugHelper;
    use \WakeOnLan\ReplicationStandby;
    use \WakeOnLan\VariableHelper;

    /** Interne Aktion des Timers */
    private const ActionPing = 'Ping';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Address, '');
        $this->RegisterPropertyString(Property::Target, Defaults::Target);
        $this->RegisterPropertyInteger(Property::Port, Defaults::Port);
        $this->RegisterPropertyString(Property::PingHost, '');
        $this->RegisterPropertyInteger(Property::PingInterval, Defaults::PingInterval);
        $this->RegisterAttributeString(Attribute::LastIP, '');
        $this->RegisterTimer(Timer::Ping, 0, 'IPS_RequestAction($_IPS["TARGET"], "' . self::ActionPing . '", true);');
        $this->FastPingUntil = 0;
    }

    /**
     * Gleicher UDP Socket wie der DHCP Sniffer, damit alle Instanzen ihn gemeinsam nutzen.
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
        $this->FastPingUntil = 0;

        // Im StandBy kommen die Variablen vom Master.
        if ($this->IsReplicationStandby()) {
            $this->SetStatus(Status::Standby);
            return;
        }

        $this->MaintainVariable(Variable::Wake, $this->Translate('Wake up'), VARIABLETYPE_INTEGER, [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'ICON'         => 'power-off',
            'OPTIONS'      => json_encode([
                ['Value' => 0, 'Caption' => $this->Translate('Wake up'), 'IconValue' => '', 'IconActive' => false, 'Color' => -1]
            ])
        ], 1, true);
        $this->EnableAction(Variable::Wake);
        $this->MaintainVariable(Variable::Reachable, $this->Translate('Reachable'), VARIABLETYPE_BOOLEAN, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'OPTIONS'      => json_encode([
                ['Value' => false, 'Caption' => $this->Translate('Offline'), 'IconValue' => '', 'IconActive' => false, 'ColorActive' => true, 'ColorValue' => 16077123],
                ['Value' => true, 'Caption' => $this->Translate('Online'), 'IconValue' => '', 'IconActive' => false, 'ColorActive' => true, 'ColorValue' => 1692672]
            ])
        ], 2, $this->ReadPropertyInteger(Property::PingInterval) > 0);
        $this->MaintainVariable(Variable::LastRequest, $this->Translate('Last address request'), VARIABLETYPE_INTEGER, [
            'PRESENTATION'    => VARIABLE_PRESENTATION_DATE_TIME,
            'DATE'            => 1,
            'MONTH_TEXT'      => false,
            'DAY_OF_THE_WEEK' => false,
            'TIME'            => 2
        ], 3, true);
        $this->MaintainVariable(Variable::IP, $this->Translate('IP address'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
        ], 4, true);

        $Mac = Mac::Normalize($this->ReadPropertyString(Property::Address));
        if ($Mac === null) {
            $this->SetStatus(Status::InvalidMac);
        } elseif (!MagicPacket::IsValidTarget($this->ReadPropertyString(Property::Target))) {
            $this->SetStatus(Status::InvalidTarget);
        } elseif ($Mac === '') {
            $this->SetStatus(IS_INACTIVE);
        } else {
            $this->SetStatus(IS_ACTIVE);
        }
        $this->SetSummary(($Mac === null) || ($Mac === '') ? '' : implode(':', str_split($Mac, 2)));
        $this->SetReceiveDataFilter(Mac::ReceiveFilter(($Mac === null) || ($Mac === '') ? 'FFFFFFFFFFFF' : $Mac));
        $this->UpdatePingTimer();
    }

    /**
     * Wertet DHCP-Anfragen des Geräts aus.
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = (string) @hex2bin((string) (json_decode($JSONString, true)['Buffer'] ?? ''));
        $Packet = Packet::Parse($Data);
        if (($Packet === null) || ($Packet->Mac !== Mac::Normalize($this->ReadPropertyString(Property::Address)))) {
            return '';
        }
        $this->SendDebug('Received', $Packet->Describe(), 0);
        if (!$Packet->Counts(Protocol::Both)) {
            return '';
        }
        $this->SetValue(Variable::LastRequest, time());
        if ($Packet->IP !== '') {
            $this->SetValue(Variable::IP, $Packet->IP);
            $this->WriteAttributeString(Attribute::LastIP, $Packet->IP);
        }
        // Wer eine Adresse anfragt, ist im Netz.
        if ($this->FindIDForIdent(Variable::Reachable) > 0) {
            $this->SetValue(Variable::Reachable, true);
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
        switch ($Ident) {
            case Variable::Wake:
                $this->Wake();
                return;
            case self::ActionPing:
                $this->Ping();
                return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
    }

    /**
     * Sendet das Magic Packet.
     *
     * @return bool true, wenn das Paket gesendet wurde (nicht, ob das Gerät aufgewacht ist)
     */
    public function Wake(): bool
    {
        $Mac = Mac::Normalize($this->ReadPropertyString(Property::Address));
        if (($Mac === null) || ($Mac === '')) {
            echo $this->Translate('No valid MAC address configured') . PHP_EOL;
            return false;
        }
        $Target = $this->ReadPropertyString(Property::Target);
        if (!MagicPacket::IsValidTarget($Target)) {
            echo $this->Translate('Invalid target address') . PHP_EOL;
            return false;
        }
        // Gesendet wird über den UDP Socket (Parent), nicht über einen eigenen Socket.
        if (!$this->HasActiveParent()) {
            echo $this->Translate('Magic packet could not be sent: UDP Socket is not active') . PHP_EOL;
            return false;
        }
        $Port = $this->ReadPropertyInteger(Property::Port);
        $this->SendDebug('Wake', $Target . ':' . $Port . ' ' . $Mac, 0);
        // Sendefehler des UDP Socket meldet Symcon selbst an den Aufrufer.
        $this->SendDataToParent(json_encode(MagicPacket::DataFlowPacket(MagicPacket::Build($Mac), $Target, $Port)));
        // Danach öfter pingen, damit das Hochfahren schnell sichtbar wird.
        $this->FastPingUntil = time() + Timing::FastPingDuration;
        $this->UpdatePingTimer();
        return true;
    }

    /**
     * Pingt das Gerät und setzt die Variable Erreichbar.
     */
    private function Ping(): void
    {
        if ($this->ReadPropertyInteger(Property::PingInterval) <= 0) {
            return;
        }
        $Host = trim($this->ReadPropertyString(Property::PingHost));
        if ($Host === '') {
            $Host = $this->ReadAttributeString(Attribute::LastIP);
        }
        if ($Host === '') {
            $this->SendDebug('Ping', 'no address known yet', 0);
            return;
        }
        $Reachable = Sys_Ping($Host, Timing::PingTimeout);
        $this->SendDebug('Ping', $Host . ' ' . ($Reachable ? 'online' : 'offline'), 0);
        $this->SetValue(Variable::Reachable, $Reachable);
        if ($Reachable && ($this->FastPingUntil > 0)) {
            $this->FastPingUntil = 0;
        }
        $this->UpdatePingTimer();
    }

    /**
     * Setzt das Intervall des Ping-Timers.
     */
    private function UpdatePingTimer(): void
    {
        $Interval = $this->ReadPropertyInteger(Property::PingInterval);
        if ($Interval <= 0) {
            $this->SetTimerInterval(Timer::Ping, 0);
            return;
        }
        if ($this->FastPingUntil > time()) {
            $Interval = min($Interval, Timing::FastPingInterval);
        } else {
            $this->FastPingUntil = 0;
        }
        $this->SetTimerInterval(Timer::Ping, $Interval * 1000);
    }
}
