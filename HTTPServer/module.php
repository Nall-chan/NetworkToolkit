<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/ReceiverBase.php';
require_once dirname(__DIR__) . '/libs/HTTPServer.php';

eval('declare(strict_types=1);namespace HTTPServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace HTTPServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace HTTPServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace HTTPServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\HTTPServer\ParseResult;
use NetworkToolkit\HTTPServer\RequestParser;
use NetworkToolkit\HTTPServer\ResponseBuilder;
use NetworkToolkit\WebHookReceiver\AuthMode;
use NetworkToolkit\WebHookReceiver\GUID;
use NetworkToolkit\WebHookReceiver\ReceiverBase;

/**
 * HTTP Server: eigener HTTP-Server über einen Server Socket (beliebiger Port, mit SSL/TLS des Server Socket als HTTPS).
 * Prüft die Anfragen und gibt sie wie der WebHook Receiver an die untergeordneten Instanzen weiter.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @property int $ParentID ID des Parent
 * @property array $Streams Empfangspuffer je Verbindung (ClientIP:ClientPort => Daten)
 * @property array $ContinueSent Verbindungen, denen "100 Continue" schon gesendet wurde
 * @method int RegisterParent()
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class HTTPServer extends ReceiverBase
{
    use \HTTPServer\BufferHelper;
    use \HTTPServer\DebugHelper;
    use \HTTPServer\Semaphore;
    use \HTTPServer\InstanceStatus {
        \HTTPServer\InstanceStatus::MessageSink as IOMessageSink;
        \HTTPServer\InstanceStatus::RequestAction as IORequestAction;
    }

    /** Typ der Verbindung im Server Socket */
    private const SocketData = 0;
    private const SocketConnected = 1;
    private const SocketDisconnected = 2;
    /** Semaphore der Puffer */
    private const LockStreams = 'Streams';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterReceiverProperties();
        $this->ParentID = 0;
        $this->Streams = [];
        $this->ContinueSent = [];
    }

    /**
     * Server Socket, Port 8080 vorgeschlagen.
     *
     * @return string
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'    => 'require',
            'modules' => [[
                'moduleID' => GUID::ServerSocket,
                'initial'  => ['Open' => true, 'Port' => 8080]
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
        $this->Streams = [];
        $this->ContinueSent = [];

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
        parent::RequestAction($Ident, $Value);
    }

    /**
     * GetConfigurationForm
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        return json_encode($this->BuildForm(json_decode((string) file_get_contents(__DIR__ . '/form.json'), true)));
    }

    /**
     * Daten vom Server Socket.
     *
     * @param string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $IP = (string) ($Data['ClientIP'] ?? '');
        $Port = (int) ($Data['ClientPort'] ?? 0);
        $Key = $IP . ':' . $Port;
        switch ((int) ($Data['Type'] ?? self::SocketData)) {
            case self::SocketConnected:
            case self::SocketDisconnected:
                $this->UpdateStream($Key, null, false);
                return '';
        }
        $Locked = $this->lock(self::LockStreams);
        $Buffer = ($this->Streams[$Key] ?? '') . (string) @hex2bin((string) ($Data['Buffer'] ?? ''));
        $Result = RequestParser::Next($Buffer, $IP, $this->ContinueSent[$Key] ?? false);
        switch ($Result->State) {
            case ParseResult::Incomplete:
                $this->UpdateStream($Key, $Buffer, null);
                break;
            case ParseResult::Continue:
                $this->UpdateStream($Key, $Buffer, true);
                $this->Send($IP, $Port, ResponseBuilder::Continue());
                break;
            case ParseResult::Error:
                $this->UpdateStream($Key, null, false);
                $Error = $this->Error($Result->Code);
                $this->Send($IP, $Port, ResponseBuilder::Build($Error['Code'], $Error['ContentType'], $Error['Body']), true);
                break;
            case ParseResult::Complete:
                // Jede Antwort schließt die Verbindung, weitere Daten dieser Verbindung entfallen.
                $this->UpdateStream($Key, null, false);
                break;
        }
        if ($Locked) {
            $this->unlock(self::LockStreams);
        }
        if ($Result->State === ParseResult::Complete) {
            $Response = $this->ProcessRequest($Result->Server, $Result->Get, $Result->Body, $Result->Path);
            $this->Send($IP, $Port, ResponseBuilder::Build($Response['Code'], $Response['ContentType'], $Response['Body'], $Response['Headers'], $Result->Server['REQUEST_METHOD'] === 'HEAD'), true);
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
            $this->ContinueSent = [];
        }
        $this->SetSummary($this->GetParentSummary());
        $Settings = $this->CheckReceiverSettings();
        if ($Settings !== IS_ACTIVE) {
            $this->SetStatus($Settings);
            return;
        }
        $this->SetStatus(($State == IS_ACTIVE) ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * Name für Log und Realm.
     */
    protected function GetEndpointName(): string
    {
        return $this->GetParentSummary();
    }

    /**
     * Das Token hängt an der Instanz.
     */
    protected function GetTokenSalt(): string
    {
        return 'HTTPServer' . $this->InstanceID;
    }

    /**
     * Zeilen der Adressliste: lokale Adressen mit Port und Protokoll des Server Socket.
     */
    protected function GetAddressRows(int $Auth): array
    {
        [$Scheme, $Port] = $this->GetParentEndpoint();
        if ($Port === 0) {
            return [];
        }
        $Path = '/' . (($Auth === AuthMode::PathToken) ? $this->GetToken() . '/' : '');
        $Rows = [];
        foreach ($this->GetLocalAddresses() as $IP) {
            $Rows[] = ['Address' => $Scheme . '://' . $IP . ':' . $Port . $Path];
        }
        return $Rows;
    }

    //################# PRIVATE

    /**
     * Sendet Daten an einen Client und trennt die Verbindung auf Wunsch.
     */
    private function Send(string $IP, int $Port, string $Data, bool $Close = false): void
    {
        $this->SendDataToParent(json_encode(['DataID' => GUID::SocketSend, 'Type' => self::SocketData, 'Buffer' => bin2hex($Data), 'ClientIP' => $IP, 'ClientPort' => $Port]));
        if ($Close) {
            $this->SendDataToParent(json_encode(['DataID' => GUID::SocketSend, 'Type' => self::SocketDisconnected, 'Buffer' => '', 'ClientIP' => $IP, 'ClientPort' => $Port]));
        }
    }

    /**
     * Setzt Puffer und Continue-Merker einer Verbindung (null = entfernen bzw. unverändert lassen).
     */
    private function UpdateStream(string $Key, ?string $Buffer, ?bool $ContinueSent): void
    {
        $Streams = $this->Streams;
        if ($Buffer === null) {
            unset($Streams[$Key]);
        } else {
            $Streams[$Key] = $Buffer;
        }
        $this->Streams = $Streams;
        if ($ContinueSent !== null) {
            $Continue = $this->ContinueSent;
            if ($ContinueSent) {
                $Continue[$Key] = true;
            } else {
                unset($Continue[$Key]);
            }
            $this->ContinueSent = $Continue;
        }
    }

    /**
     * Protokoll und Port des Server Socket.
     *
     * @return array{0: string, 1: int}
     */
    private function GetParentEndpoint(): array
    {
        if (($this->ParentID <= 0) || !IPS_InstanceExists($this->ParentID) || (IPS_GetInstance($this->ParentID)['ModuleInfo']['ModuleID'] !== GUID::ServerSocket)) {
            return ['http', 0];
        }
        $Config = json_decode(IPS_GetConfiguration($this->ParentID), true);
        return [($Config['UseSSL'] ?? false) ? 'https' : 'http', (int) ($Config['Port'] ?? 0)];
    }

    /**
     * Zusammenfassung, z.B. HTTP 8080 oder HTTPS 8443.
     */
    private function GetParentSummary(): string
    {
        [$Scheme, $Port] = $this->GetParentEndpoint();
        return ($Port === 0) ? '' : strtoupper($Scheme) . ' ' . $Port;
    }
}
