<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/DHCPSnifferConstants.php';
require_once dirname(__DIR__) . '/libs/DHCP.php';

eval('declare(strict_types=1);namespace DHCPSniffer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace DHCPSniffer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace DHCPSniffer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\DHCP\Mac;
use NetworkToolkit\DHCP\Packet;
use NetworkToolkit\DHCP\Protocol;
use NetworkToolkit\DHCPSniffer\Action;
use NetworkToolkit\DHCPSniffer\Locks;
use NetworkToolkit\DHCPSniffer\Property;
use NetworkToolkit\DHCPSniffer\Status;
use NetworkToolkit\DHCPSniffer\Timing;
use NetworkToolkit\DHCPSniffer\Variables;

/**
 * DHCP Sniffer: erkennt ein Gerät an seinen DHCP- bzw. BOOTP-Anfragen (Rundruf an Port 67)
 * und setzt eine Statusvariable.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.12
 *
 * @property int $LastXid Transaktions-ID der zuletzt gezählten Anfrage
 * @property int $LastTime Zeitpunkt der zuletzt gezählten Anfrage (Unix-Zeit)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class DHCPSniffer extends IPSModuleStrict
{
    use \DHCPSniffer\BufferHelper;
    use \DHCPSniffer\DebugHelper;
    use \DHCPSniffer\Semaphore;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Address, '');
        $this->RegisterPropertyInteger(Property::Protocol, Protocol::Both);
        $this->RegisterPropertyInteger(Property::Action, Action::Event);
        $this->LastXid = 0;
        $this->LastTime = 0;
    }

    /**
     * GetCompatibleParents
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
        $this->LastXid = 0;
        $this->LastTime = 0;

        $Action = $this->ReadPropertyInteger(Property::Action);
        foreach (Variables::Idents as $Value => $Ident) {
            // Nur die Variable der gewählten Art bleibt, die anderen werden gelöscht (Hinweis im Formular).
            $this->MaintainVariable($Ident, $this->Translate(Variables::Names[$Value]), VARIABLETYPE_BOOLEAN, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                'OPTIONS'      => json_encode([
                    ['Value' => false, 'Caption' => $this->Translate(Variables::Captions[$Value][0]), 'IconActive' => false, 'IconValue' => '', 'ColorActive' => false, 'ColorValue' => -1],
                    ['Value' => true, 'Caption' => $this->Translate(Variables::Captions[$Value][1]), 'IconActive' => false, 'IconValue' => '', 'ColorActive' => false, 'ColorValue' => -1]
                ])
            ], 0, $Value === $Action);
        }

        $Mac = Mac::Normalize($this->ReadPropertyString(Property::Address));
        if ($Mac === null) {
            $this->SetStatus(Status::InvalidMac);
        } elseif ($Mac === '') {
            $this->SetStatus(IS_INACTIVE);
        } else {
            $this->SetStatus(IS_ACTIVE);
        }
        $this->SetSummary(($Mac === null) || ($Mac === '') ? '' : implode(':', str_split($Mac, 2)));
        // Ohne gültige MAC die Broadcast-Adresse filtern, die kein Client als eigene Adresse sendet.
        $Filter = Mac::ReceiveFilter(($Mac === null) || ($Mac === '') ? 'FFFFFFFFFFFF' : $Mac);
        $this->SendDebug('Filter', $Filter, 0);
        $this->SetReceiveDataFilter($Filter);
    }

    /**
     * ReceiveData
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Hex = (string) (json_decode($JSONString, true)['Buffer'] ?? '');
        $Data = (string) @hex2bin($Hex);
        $Packet = Packet::Parse($Data);
        if ($Packet === null) {
            $this->SendDebug('Ignored', 'no client request', 0);
            return '';
        }
        $this->SendDebug('Received', $Packet->Describe(), 0);
        if ($Packet->Mac !== Mac::Normalize($this->ReadPropertyString(Property::Address))) {
            $this->SendDebug('Ignored', 'other device', 0);
            return '';
        }
        if (!$Packet->Counts($this->ReadPropertyInteger(Property::Protocol))) {
            $this->SendDebug('Ignored', 'type not evaluated', 0);
            return '';
        }
        if ($this->IsDuplicate($Packet->Xid)) {
            $this->SendDebug('Ignored', 'same transaction', 0);
            return '';
        }
        $this->Fire();
        return '';
    }

    /**
     * Prüft, ob eine Anfrage derselben Transaktion schon gezählt wurde (Wiederholungen, DISCOVER und REQUEST).
     *
     * @param int $Xid Transaktions-ID
     */
    private function IsDuplicate(int $Xid): bool
    {
        // Pakete laufen in parallelen Threads, daher gesperrt prüfen und setzen.
        $Locked = $this->lock(Locks::Duplicate);
        $Now = time();
        $Duplicate = ($this->LastXid === $Xid) && (($Now - $this->LastTime) < Timing::DuplicateWindow);
        if (!$Duplicate) {
            $this->LastXid = $Xid;
            $this->LastTime = $Now;
        }
        if ($Locked) {
            $this->unlock(Locks::Duplicate);
        }
        return $Duplicate;
    }

    /**
     * Setzt die Statusvariable der gewählten Art.
     */
    private function Fire(): void
    {
        $Action = $this->ReadPropertyInteger(Property::Action);
        $Ident = Variables::Idents[$Action] ?? null;
        if ($Ident === null) {
            return;
        }
        $this->SendDebug('Fire', $Ident, 0);
        switch ($Action) {
            case Action::Event:
                $this->SetValue($Ident, true);
                break;
            case Action::Impulse:
                $this->SetValue($Ident, true);
                usleep(1000);
                $this->SetValue($Ident, false);
                break;
            case Action::Toggle:
                $this->SetValue($Ident, !$this->GetValue($Ident));
                break;
        }
    }
}
