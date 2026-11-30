<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/SNMPConstants.php';
require_once dirname(__DIR__) . '/libs/SNMP.php';

eval('declare(strict_types=1);namespace SNMPTrapServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace SNMPTrapServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace SNMPTrapServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace SNMPTrapServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\SNMP\ParseException;
use NetworkToolkit\SNMP\Parser;
use NetworkToolkit\SNMP\PDUType;
use NetworkToolkit\SNMP\Trap;
use NetworkToolkit\SNMP\User;
use NetworkToolkit\SNMPTrap\Field;
use NetworkToolkit\SNMPTrap\GUID;
use NetworkToolkit\SNMPTrap\Limits;
use NetworkToolkit\SNMPTrap\ServerFunction;
use NetworkToolkit\SNMPTrap\ServerProperty;
use NetworkToolkit\SNMPTrap\Status;
use NetworkToolkit\SNMPTrap\UserColumn;

/**
 * SNMP Trap Server: empfängt SNMP-Traps und -Informs (v1, v2c, v3) über einen UDP Socket,
 * prüft Community bzw. Benutzer, beantwortet Informs (v1/v2c) und verteilt die Traps an SNMP Trap Devices.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @property int $ParentID ID des Parent
 * @property array $Senders Bekannte Absender (IP => Angaben)
 * @method int RegisterParent()
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class SNMPTrapServer extends IPSModuleStrict
{
    use \SNMPTrapServer\BufferHelper;
    use \SNMPTrapServer\DebugHelper;
    use \SNMPTrapServer\Semaphore;
    use \SNMPTrapServer\InstanceStatus {
        \SNMPTrapServer\InstanceStatus::MessageSink as IOMessageSink;
        \SNMPTrapServer\InstanceStatus::RequestAction as IORequestAction;
    }

    /** Semaphore der Absenderliste */
    private const LockSenders = 'Senders';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(ServerProperty::Communities, '');
        $this->RegisterPropertyString(ServerProperty::Users, '[]');
        $this->ParentID = 0;
        $this->Senders = [];
    }

    /**
     * UDP Socket auf Port 162 (alle Schnittstellen).
     *
     * @return string
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'    => 'require',
            'modules' => [[
                'moduleID' => GUID::UDPSocket,
                'initial'  => ['Open' => true, 'BindIP' => '0.0.0.0', 'BindPort' => 162]
            ]]
        ]);
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        $this->Senders = [];

        parent::ApplyChanges();

        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->RegisterParent();
        $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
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
        if ($Message == IPS_KERNELSTARTED) {
            $this->ApplyChanges();
            return;
        }
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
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
        if ($this->IORequestAction($Ident, $Value)) {
            return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
    }

    /**
     * Pakete vom UDP Socket.
     *
     * @param string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Host = (string) ($Data['ClientIP'] ?? '');
        $Port = (int) ($Data['ClientPort'] ?? 0);
        $Packet = (string) @hex2bin((string) ($Data['Buffer'] ?? ''));
        try {
            $Trap = Parser::Parse($Packet, $this->GetUsers());
        } catch (ParseException $Exception) {
            $this->SendDebug('Ignored ' . $Host, $Exception->getMessage(), 0);
            return '';
        }
        if (($Trap->Version !== '3') && !$this->IsCommunityAllowed($Trap->Community)) {
            $this->SendDebug('Ignored ' . $Host, 'community not allowed', 0);
            return '';
        }
        $this->SendDebug('Received ' . $Host, 'v' . $Trap->Version . ' ' . (PDUType::Names[$Trap->PDUType] ?? '') . ' ' . $Trap->TrapOID . (($Trap->User !== '') ? ' user ' . $Trap->User : ''), 0);
        if ($Trap->PDUType === PDUType::InformRequest) {
            $this->AnswerInform($Trap, $Host, $Port);
        }
        $this->UpdateSender($Host, $Trap);
        $this->SendDataToChildren(json_encode(['DataID' => GUID::ToChildren, Field::Host => $Host] + $Trap->ToArray()));
        return '';
    }

    /**
     * Anfragen der Kinder.
     *
     * @param string $JSONString
     * @return string
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        if (($Data['Function'] ?? '') === ServerFunction::GetSenders) {
            return json_encode($this->Senders);
        }
        return '';
    }

    //################# PROTECTED

    /**
     * Wird vom InstanceStatus-Trait bei Statusänderungen des Parent aufgerufen.
     *
     * @param int $State Neuer Status des Parent.
     */
    protected function IOChangeState(int $State): void
    {
        $this->SetSummary($this->GetParentSummary());
        if ($this->CheckUsers() !== '') {
            $this->SetStatus(Status::InvalidUser);
            return;
        }
        $this->SetStatus(($State == IS_ACTIVE) ? IS_ACTIVE : IS_INACTIVE);
    }

    //################# PRIVATE

    /**
     * Beantwortet einen Inform. Bei v3 wäre der Empfänger die maßgebliche Engine (Engine-ID, Discovery),
     * das wird nicht unterstützt; der Absender wiederholt den Inform dann.
     */
    private function AnswerInform(Trap $Trap, string $Host, int $Port): void
    {
        if ($Trap->Version === '3') {
            $this->SendDebug('Inform', 'SNMPv3 informs cannot be answered', 0);
            return;
        }
        $this->SendDataToParent(json_encode([
            'DataID'     => GUID::UDPSend,
            'Buffer'     => bin2hex(Parser::BuildInformResponse($Trap)),
            'ClientIP'   => $Host,
            'ClientPort' => $Port,
            'Broadcast'  => false
        ]));
        $this->SendDebug('Inform', 'response sent to ' . $Host . ':' . $Port, 0);
    }

    /**
     * Prüft die Community gegen die Liste (leer = alle erlaubt).
     */
    private function IsCommunityAllowed(string $Community): bool
    {
        $List = array_filter(array_map('trim', explode(',', $this->ReadPropertyString(ServerProperty::Communities))), fn ($Entry) => $Entry !== '');
        return (count($List) === 0) || in_array($Community, $List, true);
    }

    /**
     * Gültige SNMPv3-Benutzer.
     *
     * @return array<string, User>
     */
    private function GetUsers(): array
    {
        $Result = [];
        foreach ($this->GetUserRows() as $Row) {
            if (($this->CheckUser($Row) === '') && !isset($Result[$Row[UserColumn::Name]])) {
                $Result[$Row[UserColumn::Name]] = new User($Row[UserColumn::Name], $Row[UserColumn::AuthProtocol], $Row[UserColumn::AuthPassword], $Row[UserColumn::PrivProtocol], $Row[UserColumn::PrivPassword]);
            }
        }
        return $Result;
    }

    /**
     * Zeilen der Benutzerliste mit festen Typen.
     */
    private function GetUserRows(): array
    {
        $Rows = json_decode($this->ReadPropertyString(ServerProperty::Users), true);
        if (!is_array($Rows)) {
            return [];
        }
        return array_map(fn ($Row) => [
            UserColumn::Name         => trim((string) ($Row[UserColumn::Name] ?? '')),
            UserColumn::AuthProtocol => (string) ($Row[UserColumn::AuthProtocol] ?? ''),
            UserColumn::AuthPassword => (string) ($Row[UserColumn::AuthPassword] ?? ''),
            UserColumn::PrivProtocol => (string) ($Row[UserColumn::PrivProtocol] ?? ''),
            UserColumn::PrivPassword => (string) ($Row[UserColumn::PrivPassword] ?? '')
        ], $Rows);
    }

    /**
     * Prüft einen Benutzer.
     *
     * @return string Fehler (englisch) oder leer
     */
    private function CheckUser(array $Row): string
    {
        if ($Row[UserColumn::Name] === '') {
            return 'empty user name';
        }
        if (($Row[UserColumn::AuthProtocol] !== '') && !isset(User::AuthProtocols[$Row[UserColumn::AuthProtocol]])) {
            return 'unknown authentication protocol';
        }
        if (($Row[UserColumn::PrivProtocol] !== '') && !isset(User::PrivProtocols[$Row[UserColumn::PrivProtocol]])) {
            return 'unknown privacy protocol';
        }
        if (($Row[UserColumn::PrivProtocol] !== '') && ($Row[UserColumn::AuthProtocol] === '')) {
            return 'privacy requires authentication';
        }
        // net-snmp verlangt mindestens 8 Zeichen.
        if (($Row[UserColumn::AuthProtocol] !== '') && (strlen($Row[UserColumn::AuthPassword]) < 8)) {
            return 'authentication password too short';
        }
        if (($Row[UserColumn::PrivProtocol] !== '') && (strlen($Row[UserColumn::PrivPassword]) < 8)) {
            return 'privacy password too short';
        }
        return '';
    }

    /**
     * Prüft alle Benutzer, meldet den ersten Fehler per Debug (ohne Passwörter).
     *
     * @return string Fehler oder leer
     */
    private function CheckUsers(): string
    {
        $Names = [];
        foreach ($this->GetUserRows() as $Row) {
            $Error = $this->CheckUser($Row);
            if (($Error === '') && in_array($Row[UserColumn::Name], $Names, true)) {
                $Error = 'user name used more than once';
            }
            if ($Error !== '') {
                $this->SendDebug('Invalid user', $Row[UserColumn::Name] . ': ' . $Error, 0);
                return $Error;
            }
            $Names[] = $Row[UserColumn::Name];
        }
        return '';
    }

    /**
     * Merkt sich den Absender für den SNMP Trap Configurator.
     */
    private function UpdateSender(string $Host, Trap $Trap): void
    {
        $Locked = $this->lock(self::LockSenders);
        $Senders = $this->Senders;
        $Old = $Senders[$Host] ?? [];
        $Senders[$Host] = [
            'Version'      => $Trap->Version,
            'User'         => $Trap->User,
            Field::TrapOID => $Trap->TrapOID,
            'Count'        => ($Old['Count'] ?? 0) + 1,
            'LastSeen'     => time()
        ];
        if (count($Senders) > Limits::MaxSenders) {
            uasort($Senders, fn ($a, $b) => $b['LastSeen'] <=> $a['LastSeen']);
            $Senders = array_slice($Senders, 0, Limits::MaxSenders, true);
        }
        $this->Senders = $Senders;
        if ($Locked) {
            $this->unlock(self::LockSenders);
        }
    }

    /**
     * Port des UDP Socket für die Zusammenfassung.
     */
    private function GetParentSummary(): string
    {
        if (($this->ParentID <= 0) || !IPS_InstanceExists($this->ParentID)) {
            return '';
        }
        if (IPS_GetInstance($this->ParentID)['ModuleInfo']['ModuleID'] !== GUID::UDPSocket) {
            return '';
        }
        return 'UDP ' . IPS_GetProperty($this->ParentID, 'BindPort');
    }
}
