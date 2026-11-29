<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace DHCPSniffer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

/**
 * DHCPSniffer Klasse implementiert einen Sniffer für DHCP Requests.
 * Erweitert IPSModuleStrict.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       2.0
 *
 * @example <b>Ohne</b>
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class DHCPSniffer extends IPSModuleStrict
{
    use \DHCPSniffer\DebugHelper;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString('Address', '');
        $this->RegisterPropertyInteger('Protocol', 2);
        $this->RegisterPropertyInteger('Action', 0);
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
            "type" : "require",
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
        $this->RegisterMessage(0, IPS_KERNELSTARTED);

        parent::ApplyChanges();

        $Mac = $this->ReadPropertyString('Address');
        if ($Mac == '') {
            $Mac = 'FFFFFFFFFFFF';
        }
        $Mac = str_replace([' ', ':', '-'], ['', '', ''], $Mac);
        if (strlen($Mac) != 12) {
            $Mac = 'FFFFFFFFFFFF';
            $this->SetStatus(IS_EBASE + 1);
        } else {
            $this->SetStatus(IS_ACTIVE);
        }
        $Mac = strtoupper($Mac);
        $Filter = '.*"Buffer":"010106' . '.*' . $Mac . '.*';

        $this->SendDebug('FILTER', $Filter, 0);

        $this->SetReceiveDataFilter($Filter);

        switch ($this->ReadPropertyInteger('Action')) {
            case 0: //EVENT
                $vid = @$this->GetIDForIdent('EVENT');
                if (!$vid) {
                    $this->RegisterVariableBoolean('EVENT', 'EVENT');
                }
                $vid = @$this->GetIDForIdent('IMPULSE');
                if ($vid > 0) {
                    $this->UnregisterVariable('IMPULSE');
                }
                $vid = @$this->GetIDForIdent('TOGGLE');
                if ($vid > 0) {
                    $this->UnregisterVariable('TOGGLE');
                }
                break;
            case 1: // IMPULSE
                $vid = @$this->GetIDForIdent('EVENT');
                if ($vid > 0) {
                    $this->UnregisterVariable('EVENT');
                }
                $vid = @$this->GetIDForIdent('IMPULSE');
                if (!$vid) {
                    $this->RegisterVariableBoolean('IMPULSE', 'IMPULSE');
                }
                $vid = @$this->GetIDForIdent('TOGGLE');
                if ($vid > 0) {
                    $this->UnregisterVariable('TOGGLE');
                }
                break;
            case 2: // Toggle
                $vid = @$this->GetIDForIdent('EVENT');
                if ($vid > 0) {
                    $this->UnregisterVariable('EVENT');
                }
                $vid = @$this->GetIDForIdent('IMPULSE');
                if ($vid > 0) {
                    $this->UnregisterVariable('IMPULSE');
                }
                $vid = @$this->GetIDForIdent('TOGGLE');
                if (!$vid) {
                    $this->RegisterVariableBoolean('TOGGLE', 'TOGGLE');
                }
                break;
        }
    }

    /**
     * MessageSink
     *
     * @param  int $TimeStamp
     * @param  int $SenderID
     * @param  int $Message
     * @param  array $Data
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->KernelReady();
                break;
        }
    }

    /**
     * ReceiveData
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $this->SendDebug('Data', $JSONString, 0);
        $Data = hex2bin(json_decode($JSONString, true)['Buffer']);
        $this->SendDebug('Data', $Data, 1);
        $isDHCP = (substr($Data, 236, 4) === chr(0x63) . chr(0x82) . chr(0x53) . chr(0x63));
        $isDHCPRequest = (substr($Data, 236, 7) === chr(0x63) . chr(0x82) . chr(0x53) . chr(0x63) . chr(0x35) . chr(0x01) . chr(0x03));
        $this->SendDebug('isDHCP', $isDHCP, 0);
        $this->SendDebug('isDHCPRequest', $isDHCPRequest, 0);
        switch ($this->ReadPropertyInteger('Protocol')) {
            case 0: // DHCP
                if ($isDHCPRequest) {
                    $this->SendEvent();
                }
                break;
            case 1: // Bootp
                if (!$isDHCP) {
                    $this->SendEvent();
                }
                break;
            case 2: // both
                if ($isDHCPRequest) {
                    $this->SendEvent();
                } elseif (!$isDHCP) {
                    $this->SendEvent();
                }
                break;
        }
        return '';
    }

    /**
     * KernelReady
     *
     * @return void
     */
    protected function KernelReady(): void
    {
        $this->ApplyChanges();
    }

    /**
     * SendEvent
     *
     * @return void
     */
    protected function SendEvent(): void
    {
        $this->SendDebug('FIRE', 'EVENT', 0);
        switch ($this->ReadPropertyInteger('Action')) {
            case 0: //EVENT
                $this->SetValue('EVENT', true);
                break;
            case 1: // IMPULSE
                $this->SetValue('IMPULSE', true);
                usleep(1000);
                $this->SetValue('IMPULSE', false);
                break;
            case 2: // Toggle
                $this->SetValue('TOGGLE', !$this->GetValue('TOGGLE'));
                break;
        }
    }
}
