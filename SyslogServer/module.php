<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/SyslogConstants.php';
require_once dirname(__DIR__) . '/libs/Syslog.php';

eval('declare(strict_types=1);namespace SyslogServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace SyslogServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace SyslogServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace SyslogServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\Syslog\Field;
use NetworkToolkit\Syslog\GUID;
use NetworkToolkit\Syslog\Limits;
use NetworkToolkit\Syslog\Message;
use NetworkToolkit\Syslog\Parser;
use NetworkToolkit\Syslog\ServerFunction;
use NetworkToolkit\Syslog\StreamFrame;

/**
 * Syslog Server: empfängt Syslog-Meldungen per UDP Socket oder Server Socket (TCP),
 * wertet sie aus (RFC 3164, RFC 5424) und verteilt sie an Syslog Devices und den Syslog Configurator.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @property int $ParentID ID des Parent
 * @property array $Streams TCP-Puffer je Verbindung (ClientIP:ClientPort => Daten)
 * @property array $Senders Bekannte Absender (IP => Angaben)
 * @method int RegisterParent()
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class SyslogServer extends IPSModuleStrict
{
    use \SyslogServer\BufferHelper;
    use \SyslogServer\DebugHelper;
    use \SyslogServer\Semaphore;
    use \SyslogServer\InstanceStatus {
        \SyslogServer\InstanceStatus::MessageSink as IOMessageSink;
        \SyslogServer\InstanceStatus::RequestAction as IORequestAction;
    }

    /** Typ der Verbindung im Server Socket */
    private const SocketData = 0;
    private const SocketConnected = 1;
    private const SocketDisconnected = 2;
    /** Semaphoren */
    private const LockStreams = 'Streams';
    private const LockSenders = 'Senders';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->ParentID = 0;
        $this->Streams = [];
        $this->Senders = [];
    }

    /**
     * UDP Socket oder Server Socket, jeweils Port 514 vorgeschlagen.
     *
     * @return string
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'    => 'require',
            'modules' => [
                [
                    'moduleID' => GUID::UDPSocket,
                    'initial'  => ['Open' => true, 'BindIP' => '0.0.0.0', 'BindPort' => 514]
                ],
                [
                    'moduleID' => GUID::ServerSocket,
                    'initial'  => ['Open' => true, 'Port' => 514]
                ]
            ]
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
        $this->Streams = [];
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
     * Daten vom UDP Socket (eine Meldung je Paket) oder Server Socket (Datenstrom je Verbindung).
     *
     * @param string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Host = (string) ($Data['ClientIP'] ?? '');
        $Buffer = (string) @hex2bin((string) ($Data['Buffer'] ?? ''));
        if (($Data['DataID'] ?? '') === GUID::UDPReceive) {
            if (trim($Buffer) !== '') {
                $this->Dispatch(Parser::Parse($Buffer, $Host));
            }
            return '';
        }
        $Key = $Host . ':' . (int) ($Data['ClientPort'] ?? 0);
        switch ((int) ($Data['Type'] ?? self::SocketData)) {
            case self::SocketConnected:
                $this->SendDebug('Connected', $Key, 0);
                $this->TakeStream($Key);
                return '';
            case self::SocketDisconnected:
                $this->SendDebug('Disconnected', $Key, 0);
                // Unvollständige letzte Zeile ohne Zeilenende trotzdem auswerten.
                $Rest = $this->TakeStream($Key);
                if (trim($Rest) !== '') {
                    $this->Dispatch(Parser::Parse($Rest, $Host));
                }
                return '';
        }
        foreach ($this->AppendStream($Key, $Buffer) as $Frame) {
            $this->Dispatch(Parser::Parse($Frame, $Host));
        }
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
        if ($State != IS_ACTIVE) {
            $this->Streams = [];
        }
        $this->SetSummary($this->GetParentSummary());
        $this->SetStatus(($State == IS_ACTIVE) ? IS_ACTIVE : IS_INACTIVE);
    }

    //################# PRIVATE

    /**
     * Verteilt eine Meldung an die Kinder und merkt sich den Absender.
     */
    private function Dispatch(Message $Message): void
    {
        $this->SendDebug('Message', $Message->Raw, 0);
        $this->UpdateSender($Message);
        $this->SendDataToChildren(json_encode(['DataID' => GUID::ToChildren] + $Message->ToArray()));
    }

    /**
     * Hängt Daten an den Puffer einer Verbindung und liefert die vollständigen Meldungen.
     *
     * @return string[]
     */
    private function AppendStream(string $Key, string $Data): array
    {
        $Locked = $this->lock(self::LockStreams);
        $Streams = $this->Streams;
        $Buffer = ($Streams[$Key] ?? '') . $Data;
        $Frames = StreamFrame::Extract($Buffer);
        if ($Buffer === '') {
            unset($Streams[$Key]);
        } else {
            $Streams[$Key] = $Buffer;
        }
        $this->Streams = $Streams;
        if ($Locked) {
            $this->unlock(self::LockStreams);
        }
        return $Frames;
    }

    /**
     * Entnimmt den Puffer einer Verbindung (Verbindungsauf- und -abbau).
     *
     * @return string Bisheriger Inhalt
     */
    private function TakeStream(string $Key): string
    {
        $Locked = $this->lock(self::LockStreams);
        $Streams = $this->Streams;
        $Old = $Streams[$Key] ?? '';
        unset($Streams[$Key]);
        $this->Streams = $Streams;
        if ($Locked) {
            $this->unlock(self::LockStreams);
        }
        return $Old;
    }

    /**
     * Merkt sich den Absender für den Syslog Configurator (nur im Speicher, Syslog ist gesprächig).
     */
    private function UpdateSender(Message $Message): void
    {
        $Locked = $this->lock(self::LockSenders);
        $Senders = $this->Senders;
        $Old = $Senders[$Message->Host] ?? [];
        $Senders[$Message->Host] = [
            Field::HostName => ($Message->HostName !== '') ? $Message->HostName : ($Old[Field::HostName] ?? ''),
            Field::AppName  => ($Message->AppName !== '') ? $Message->AppName : ($Old[Field::AppName] ?? ''),
            Field::Severity => $Message->Severity,
            Field::Message  => mb_substr($Message->Message, 0, Limits::SenderMessageLength),
            'Count'         => ($Old['Count'] ?? 0) + 1,
            'LastSeen'      => time()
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
     * Protokoll und Port des Parent für die Zusammenfassung.
     */
    private function GetParentSummary(): string
    {
        if (($this->ParentID <= 0) || !IPS_InstanceExists($this->ParentID)) {
            return '';
        }
        switch (IPS_GetInstance($this->ParentID)['ModuleInfo']['ModuleID']) {
            case GUID::UDPSocket:
                return 'UDP ' . IPS_GetProperty($this->ParentID, 'BindPort');
            case GUID::ServerSocket:
                return 'TCP ' . IPS_GetProperty($this->ParentID, 'Port');
        }
        return '';
    }
}
