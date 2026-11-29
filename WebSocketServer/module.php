<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/WebSocket.php';
require_once dirname(__DIR__) . '/libs/WebSocketServerConstants.php';

eval('declare(strict_types=1);namespace WebsocketServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace WebsocketServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace WebsocketServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace WebsocketServer {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\WebSocket\Client;
use NetworkToolkit\WebSocket\ClientList;
use NetworkToolkit\WebSocket\CloseCode;
use NetworkToolkit\WebSocket\Frame;
use NetworkToolkit\WebSocket\Handshake;
use NetworkToolkit\WebSocket\HandshakeRequest;
use NetworkToolkit\WebSocket\HttpStatus;
use NetworkToolkit\WebSocket\OpCode;
use NetworkToolkit\WebSocket\ProtocolException;
use NetworkToolkit\WebSocket\SocketType;
use NetworkToolkit\WebSocket\State;
use NetworkToolkit\WebSocketServer\Action;
use NetworkToolkit\WebSocketServer\DataID;
use NetworkToolkit\WebSocketServer\Limits;
use NetworkToolkit\WebSocketServer\Locks;
use NetworkToolkit\WebSocketServer\Property;
use NetworkToolkit\WebSocketServer\Status;
use NetworkToolkit\WebSocketServer\Timer;

/**
 * WebsocketServer implementiert das WebSocket-Protokoll (RFC 6455) als Splitter über einem Server Socket.
 * TLS (wss://) stellt der Server Socket bereit.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       5.0
 *
 * @property ClientList $Multi_Clients Zustand aller Verbindungen
 * @property int $ParentID ID des Server Socket
 * @property string[] $ChildInterfaces DataIDs, über die an die Childs gesendet wird
 * @method int RegisterParent()
 * @method bool HasActiveParent()
 */
class WebsocketServer extends IPSModuleStrict
{
    use \WebsocketServer\BufferHelper;
    use \WebsocketServer\DebugHelper;
    use \WebsocketServer\Semaphore;
    use \WebsocketServer\InstanceStatus {
        \WebsocketServer\InstanceStatus::MessageSink as IOMessageSink;
        \WebsocketServer\InstanceStatus::RequestAction as IORequestAction;
    }

    /** True, solange dieser Aufruf die Semaphore der Client-Liste hält */
    private bool $ClientsLocked = false;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::URI, '/');
        $this->RegisterPropertyInteger(Property::Interval, 0);
        $this->RegisterPropertyBoolean(Property::BasicAuth, false);
        $this->RegisterPropertyString(Property::Username, '');
        $this->RegisterPropertyString(Property::Password, '');
        $this->RegisterPropertyString(Property::Origins, '');
        $this->RegisterPropertyString(Property::Protocols, '');
        $this->RegisterTimer(Timer::KeepAlive, 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'' . Action::KeepAlive . '\', true);');
        $this->Multi_Clients = new ClientList();
        $this->ParentID = 0;
        $this->ChildInterfaces = [];
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage(0, IPS_KERNELSHUTDOWN);
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        $this->RegisterMessage($this->InstanceID, FM_CHILDADDED);
        $this->RegisterMessage($this->InstanceID, FM_CHILDREMOVED);
        $this->ChildInterfaces = [];

        parent::ApplyChanges();

        $this->SetTimerInterval(Timer::KeepAlive, 0);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->Multi_Clients = new ClientList();
            return;
        }
        // Geänderte Einstellungen gelten nur für neue Verbindungen, darum alle bestehenden trennen.
        $this->CloseAllClients(CloseCode::GoingAway);
        $this->UpdateChildInterfaces();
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
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->ApplyChanges();
                return;
            case IPS_KERNELSHUTDOWN:
                $this->CloseAllClients(CloseCode::GoingAway);
                return;
            case FM_CHILDADDED:
            case FM_CHILDREMOVED:
                $this->UpdateChildInterfaces();
                return;
        }
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
    }

    /**
     * GetCompatibleParents
     *
     * @return string
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'      => 'require',
            'moduleIDs' => [DataID::ServerSocketModule]
        ]);
    }

    /**
     * GetConfigurationForm
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        foreach ($Form['actions'] as &$Element) {
            if (($Element['name'] ?? '') === 'Clients') {
                $Element['values'] = $this->GetClientRows();
            }
        }
        return json_encode($Form);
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
        switch ($Ident) {
            case Action::KeepAlive:
                $this->KeepAlive();
                return;
            case Action::RefreshClients:
                $this->UpdateFormField('Clients', 'values', json_encode($this->GetClientRows()));
                return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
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
        $IP = (string) $Data['ClientIP'];
        $Port = (int) $Data['ClientPort'];
        $Type = (int) $Data['Type'];
        $Payload = (string) hex2bin((string) $Data['Buffer']);
        $Name = (new Client($IP, $Port))->Name();
        $ChildPackets = [];

        $this->LockClients();
        $Clients = $this->Multi_Clients;
        $Client = $Clients->Get($IP, $Port);
        switch ($Type) {
            case SocketType::Connected:
                $this->SendDebug('Connected [' . $Name . ']', '', 0);
                $Client = new Client($IP, $Port);
                $Client->LastActivity = time();
                $Clients->Update($Client);
                break;
            case SocketType::Disconnected:
                $this->SendDebug('Disconnected [' . $Name . ']', '', 0);
                if ($Client !== null) {
                    $this->FinishClient($Client, $ChildPackets);
                    $Clients->Remove($IP, $Port);
                }
                break;
            default:
                if ($Client === null) {
                    // Symcon stellt Pakete in parallelen Threads zu: Daten können nach der Meldung „getrennt“
                    // ankommen. Nur Daten, die wie der Beginn einer HTTP-Anfrage aussehen, eröffnen einen Client
                    // (z.B. Verbindung bestand schon vor dem Start der Instanz), alles andere wird verworfen.
                    if (preg_match('/^[A-Z]{1,10}( |$)/', substr($Payload, 0, 11)) !== 1) {
                        $this->SendDebug('Discarded [' . $Name . ']', 'Data from unknown connection', 0);
                        break;
                    }
                    $Client = new Client($IP, $Port);
                }
                $this->ProcessData($Client, $Payload, $ChildPackets);
                if ($Client->State === State::Closed) {
                    $this->CloseSocket($Client);
                    $Clients->Remove($IP, $Port);
                } else {
                    $Clients->Update($Client);
                }
                break;
        }
        $this->Multi_Clients = $Clients;
        $this->UnlockClients();

        $this->SendToChildren($ChildPackets);
        $this->SetNextTimer();
        return '';
    }

    /**
     * Daten von den Childs.
     *
     * @param string $JSONString
     * @return string
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Buffer = (string) hex2bin((string) ($Data['Buffer'] ?? ''));
        $IP = (string) ($Data['ClientIP'] ?? '');
        $Port = (int) ($Data['ClientPort'] ?? 0);
        switch ($Data['DataID']) {
            case DataID::SimpleTX:
                $this->SendDebug('Forward broadcast', $Buffer, 0);
                $this->SendMessageTo('', 0, null, $Buffer);
                return '';
            case DataID::SocketTX:
                $Type = (int) ($Data['Type'] ?? SocketType::Data);
                if ($Type === SocketType::Disconnected) {
                    $this->DisconnectClient($IP, $Port);
                    return '';
                }
                if ($Type === SocketType::Connected) {
                    return '';
                }
                $this->SendDebug('Forward [' . Client::Key($IP, $Port) . ']', $Buffer, 0);
                $this->SendMessageTo($IP, $Port, null, $Buffer);
                return '';
            case DataID::WebSocketTX:
                $OpCode = (int) ($Data['FrameTyp'] ?? OpCode::Text);
                $Fin = (bool) ($Data['Fin'] ?? true);
                // Optional: nur Clients unter dieser URI (relativ zur eingestellten URI, ohne Query).
                $URIPath = (string) ($Data['URI'] ?? '');
                $URIPath = ($URIPath === '') ? '' : $this->NormalizePath(explode('?', $URIPath, 2)[0]);
                $this->SendDebug('Forward [' . Client::Key($IP, $Port) . (($URIPath === '') ? '' : ' ' . $URIPath) . '] ' . OpCode::ToString($OpCode), $Buffer, 0);
                switch ($OpCode) {
                    case OpCode::Close:
                        $this->DisconnectClients($IP, $Port, $URIPath);
                        return '';
                    case OpCode::Ping:
                        if (strlen($Buffer) > Frame::MaxControlPayload) {
                            echo $this->Translate('Ping payload too long (max. 125 bytes)') . PHP_EOL;
                            return '';
                        }
                        $this->SendMessageTo($IP, $Port, OpCode::Ping, $Buffer, true, $URIPath);
                        return '';
                    case OpCode::Text:
                    case OpCode::Binary:
                    case OpCode::Continuation:
                        $this->SendMessageTo($IP, $Port, $OpCode, $Buffer, $Fin, $URIPath);
                        return '';
                }
                echo sprintf($this->Translate('Invalid FrameTyp: %d'), $OpCode) . PHP_EOL;
                return '';
        }
        return '';
    }

    //################# PUBLIC

    /**
     * Sendet einen Text an einen Client oder alle Clients.
     *
     * @param string $ClientIP   IP-Adresse des Clients, leer = alle Clients.
     * @param int    $ClientPort Port des Clients, 0 = alle Verbindungen der IP-Adresse.
     * @param string $Text       Der Text (UTF-8).
     *
     * @return bool True bei Erfolg.
     */
    public function SendText(string $ClientIP, int $ClientPort, string $Text): bool
    {
        if (!mb_check_encoding($Text, 'UTF-8')) {
            echo $this->Translate('Text is not valid UTF-8') . PHP_EOL;
            return false;
        }
        return $this->SendMessageTo($ClientIP, $ClientPort, OpCode::Text, $Text);
    }

    /**
     * Sendet Binärdaten an einen Client oder alle Clients.
     *
     * @param string $ClientIP   IP-Adresse des Clients, leer = alle Clients.
     * @param int    $ClientPort Port des Clients, 0 = alle Verbindungen der IP-Adresse.
     * @param string $Data       Die Daten.
     *
     * @return bool True bei Erfolg.
     */
    public function SendBinary(string $ClientIP, int $ClientPort, string $Data): bool
    {
        return $this->SendMessageTo($ClientIP, $ClientPort, OpCode::Binary, $Data);
    }

    /**
     * Sendet einen Ping an einen Client und wartet auf das Pong.
     *
     * @param string $ClientIP   IP-Adresse des Clients.
     * @param int    $ClientPort Port des Clients.
     * @param string $Text       Payload des Ping (max. 125 Byte).
     *
     * @return bool True, wenn der Client mit dem gleichen Payload antwortet.
     */
    public function SendPing(string $ClientIP, int $ClientPort, string $Text): bool
    {
        if (strlen($Text) > Frame::MaxControlPayload) {
            echo $this->Translate('Ping payload too long (max. 125 bytes)') . PHP_EOL;
            return false;
        }
        $this->LockClients();
        $Clients = $this->Multi_Clients;
        $Client = $Clients->Get($ClientIP, $ClientPort);
        if (($Client === null) || ($Client->State !== State::Connected)) {
            $this->UnlockClients();
            echo sprintf($this->Translate('Client %s is not connected'), Client::Key($ClientIP, $ClientPort)) . PHP_EOL;
            return false;
        }
        $Client->PongReceived = false;
        $Client->PongPayload = '';
        $Client->PingSent = time();
        $Clients->Update($Client);
        $this->Multi_Clients = $Clients;
        $Sent = $this->SendFrame($Client, new Frame(OpCode::Ping, $Text));
        $this->UnlockClients();
        if (!$Sent) {
            echo $this->Translate('Sending failed') . PHP_EOL;
            return false;
        }
        $this->SetNextTimer();

        for ($Waited = 0; $Waited < Limits::PingWait; $Waited += 10) {
            usleep(10000);
            $Client = $this->Multi_Clients->Get($ClientIP, $ClientPort);
            if ($Client === null) {
                echo sprintf($this->Translate('Client %s is not connected'), Client::Key($ClientIP, $ClientPort)) . PHP_EOL;
                return false;
            }
            if ($Client->PongReceived) {
                if ($Client->PongPayload !== $Text) {
                    echo $this->Translate('Wrong pong received') . PHP_EOL;
                    return false;
                }
                return true;
            }
        }
        echo $this->Translate('Timeout while waiting for pong') . PHP_EOL;
        return false;
    }

    /**
     * Trennt die Verbindung zu einem Client (Close 1000).
     *
     * @param string $ClientIP   IP-Adresse des Clients.
     * @param int    $ClientPort Port des Clients, 0 = alle Verbindungen der IP-Adresse.
     *
     * @return bool True bei Erfolg.
     */
    public function DisconnectClient(string $ClientIP, int $ClientPort): bool
    {
        return $this->DisconnectClients($ClientIP, $ClientPort);
    }

    /**
     * Liefert alle Verbindungen.
     *
     * @return array Liste mit IP, Port, State, ConnectedSince, LastActivity, Protocol und URI (relativ zur eingestellten URI) je Verbindung.
     */
    public function GetClients(): array
    {
        $Result = [];
        foreach ($this->Multi_Clients->GetAll() as $Client) {
            $Result[] = [
                'IP'             => $Client->IP,
                'Port'           => $Client->Port,
                'State'          => State::ToString($Client->State),
                'ConnectedSince' => $Client->ConnectedSince,
                'LastActivity'   => $Client->LastActivity,
                'Protocol'       => $Client->Protocol,
                'URI'            => $Client->URI
            ];
        }
        return $Result;
    }

    //################# PROTECTED

    /**
     * Wird vom InstanceStatus-Trait bei Statusänderungen des Parent aufgerufen.
     *
     * @param int $State Neuer Status des Parent.
     */
    protected function IOChangeState(int $State): void
    {
        if ($State == IS_ACTIVE) {
            $Interval = $this->ReadPropertyInteger(Property::Interval);
            if (($Interval > 0) && ($Interval < Limits::MinInterval)) {
                $this->SetStatus(Status::IntervalTooSmall);
            } else {
                $this->SetStatus(IS_ACTIVE);
            }
        } else {
            $this->DropAllClients();
            $this->SetStatus(IS_INACTIVE);
        }
        $this->SetSummary($this->BuildSummary());
    }

    //################# PRIVATE

    /**
     * Verarbeitet empfangene Rohdaten eines Clients.
     *
     * @param Client $Client       Der Client, wird verändert.
     * @param string $Payload      Die Rohdaten.
     * @param array  $ChildPackets Nachrichten an die Childs, wird ergänzt.
     */
    private function ProcessData(Client $Client, string $Payload, array &$ChildPackets): void
    {
        $Client->ReceiveBuffer .= $Payload;
        $Client->LastActivity = time();
        if ($Client->State === State::Init) {
            $HeaderLength = Handshake::HeaderLength($Client->ReceiveBuffer);
            if ($HeaderLength === 0) {
                return;
            }
            if ($HeaderLength < 0) {
                $this->SendDebug('Handshake [' . $Client->Name() . ']', 'Header too large', 0);
                $this->LogClientError($Client, sprintf($this->Translate('Connection rejected (%s): %s'), HttpStatus::ToString(HttpStatus::HeaderTooLarge), $this->Translate('Header too large')));
                $this->SendRaw($Client, Handshake::BuildErrorResponse(HttpStatus::HeaderTooLarge, time()));
                $Client->State = State::Closed;
                return;
            }
            $Header = substr($Client->ReceiveBuffer, 0, $HeaderLength);
            $Client->ReceiveBuffer = (string) substr($Client->ReceiveBuffer, $HeaderLength);
            $this->SendDebug('Handshake [' . $Client->Name() . ']', Handshake::MaskCredentials($Header), 0);
            $Request = $this->CheckHandshake($Header);
            if ($Request->Status !== HttpStatus::SwitchingProtocols) {
                $Reason = $this->Translate($Request->Error) . (($Request->Detail === '') ? '' : ' (' . $Request->Detail . ')');
                $this->SendDebug('Handshake rejected [' . $Client->Name() . ']', HttpStatus::ToString($Request->Status) . ': ' . $Reason, 0);
                $this->LogClientError($Client, sprintf($this->Translate('Connection rejected (%s): %s'), HttpStatus::ToString($Request->Status), $Reason));
                $this->SendRaw($Client, Handshake::BuildErrorResponse($Request->Status, time()));
                $Client->State = State::Closed;
                return;
            }
            $this->SendRaw($Client, Handshake::BuildAcceptResponse($Request, time()));
            $Client->State = State::Connected;
            $Client->ConnectedSince = time();
            $Client->Protocol = $Request->Protocol;
            $Client->URI = (string) $this->RelativeURI($Request);
            $this->SendDebug('Handshake accepted [' . $Client->Name() . ']', $Request->Protocol, 0);
            $ChildPackets = array_merge($ChildPackets, $this->BuildConnectedPackets($Client));
        }
        if (($Client->State !== State::Connected) && ($Client->State !== State::CloseSent)) {
            return;
        }
        try {
            while (($Frame = Frame::Parse($Client->ReceiveBuffer, Limits::MaxMessageSize)) !== null) {
                $this->HandleFrame($Client, $Frame, $ChildPackets);
                if ($Client->State === State::Closed) {
                    return;
                }
            }
        } catch (ProtocolException $Exception) {
            $Reason = $this->Translate($Exception->getMessage()) . (($Exception->Detail === '') ? '' : ' (' . $Exception->Detail . ')');
            $this->SendDebug('Protocol error [' . $Client->Name() . ']', $Reason, 0);
            $this->LogClientError($Client, sprintf($this->Translate('Protocol error, connection closed with code %d: %s'), $Exception->getCode(), $Reason));
            if ($Client->State === State::Connected) {
                $this->SendFrame($Client, new Frame(OpCode::Close, Frame::ClosePayload($Exception->getCode())));
            }
            $this->FinishClient($Client, $ChildPackets);
        }
    }

    /**
     * Verarbeitet einen empfangenen Frame.
     *
     * @throws ProtocolException
     */
    private function HandleFrame(Client $Client, Frame $Frame, array &$ChildPackets): void
    {
        $this->SendDebug('Frame [' . $Client->Name() . '] ' . OpCode::ToString($Frame->OpCode) . ($Frame->Fin ? '' : ' (no FIN)'), $Frame->Payload, ($Frame->OpCode === OpCode::Text) ? 0 : 1);
        $Client->PingSent = 0;
        switch ($Frame->OpCode) {
            case OpCode::Ping:
                if ($Client->State === State::Connected) {
                    $this->SendFrame($Client, new Frame(OpCode::Pong, $Frame->Payload));
                }
                return;
            case OpCode::Pong:
                $Client->PongReceived = true;
                $Client->PongPayload = $Frame->Payload;
                $ChildPackets[] = $this->BuildWebSocketPacket($Client, SocketType::Data, OpCode::Pong, $Frame->Payload);
                return;
            case OpCode::Close:
                $this->HandleClose($Client, $Frame->Payload);
                $this->FinishClient($Client, $ChildPackets);
                return;
            case OpCode::Text:
            case OpCode::Binary:
                if ($Client->FragmentOpCode !== 0) {
                    throw new ProtocolException('Continuation frame expected', CloseCode::ProtocolError);
                }
                if (!$Frame->Fin) {
                    $Client->FragmentOpCode = $Frame->OpCode;
                    $Client->FragmentBuffer = $Frame->Payload;
                    return;
                }
                $this->HandleMessage($Client, $Frame->OpCode, $Frame->Payload, $ChildPackets);
                return;
            case OpCode::Continuation:
                if ($Client->FragmentOpCode === 0) {
                    throw new ProtocolException('Unexpected continuation frame', CloseCode::ProtocolError);
                }
                if (strlen($Client->FragmentBuffer) + strlen($Frame->Payload) > Limits::MaxMessageSize) {
                    throw new ProtocolException('Message too big', CloseCode::MessageTooBig);
                }
                $Client->FragmentBuffer .= $Frame->Payload;
                if (!$Frame->Fin) {
                    return;
                }
                $OpCode = $Client->FragmentOpCode;
                $Message = $Client->FragmentBuffer;
                $Client->FragmentOpCode = 0;
                $Client->FragmentBuffer = '';
                $this->HandleMessage($Client, $OpCode, $Message, $ChildPackets);
                return;
        }
    }

    /**
     * Wertet einen empfangenen Close-Frame aus und beantwortet ihn.
     *
     * @throws ProtocolException
     */
    private function HandleClose(Client $Client, string $Payload): void
    {
        $Code = CloseCode::NoStatus;
        if (strlen($Payload) === 1) {
            throw new ProtocolException('Invalid close payload', CloseCode::ProtocolError);
        }
        if (strlen($Payload) >= 2) {
            $Code = unpack('n', substr($Payload, 0, 2))[1];
            if (!CloseCode::IsValidReceived($Code)) {
                throw new ProtocolException('Invalid close code', CloseCode::ProtocolError, (string) $Code);
            }
            if (!mb_check_encoding((string) substr($Payload, 2), 'UTF-8')) {
                throw new ProtocolException('Close reason is not valid UTF-8', CloseCode::InvalidPayload);
            }
        }
        $this->SendDebug('Close [' . $Client->Name() . ']', 'Code ' . $Code, 0);
        if ($Client->State === State::Connected) {
            // Antwort auf ein Close vom Client: Statuscode zurücksenden (RFC 6455, 5.5.1).
            $this->SendFrame($Client, new Frame(OpCode::Close, ($Code === CloseCode::NoStatus) ? '' : Frame::ClosePayload($Code)));
        }
    }

    /**
     * Gibt eine vollständige Nachricht an die Childs weiter.
     *
     * @throws ProtocolException
     */
    private function HandleMessage(Client $Client, int $OpCode, string $Message, array &$ChildPackets): void
    {
        if ($Client->State !== State::Connected) {
            // Nach einem Close vom Server werden Daten verworfen.
            return;
        }
        if (($OpCode === OpCode::Text) && !mb_check_encoding($Message, 'UTF-8')) {
            throw new ProtocolException('Text is not valid UTF-8', CloseCode::InvalidPayload);
        }
        $Client->LastOpCode = $OpCode;
        $ChildPackets[] = $this->BuildSocketPacket($Client, SocketType::Data, $Message);
        $ChildPackets[] = ['DataID' => DataID::SimpleRX, 'Buffer' => bin2hex($Message)];
        $ChildPackets[] = $this->BuildWebSocketPacket($Client, SocketType::Data, $OpCode, $Message);
    }

    /**
     * Prüft den HTTP-Request gegen die Einstellungen der Instanz.
     */
    private function CheckHandshake(string $Header): HandshakeRequest
    {
        $Request = Handshake::Parse($Header);
        if ($Request->Status !== HttpStatus::SwitchingProtocols) {
            return $Request;
        }
        if ($this->RelativeURI($Request) === null) {
            $Request->Status = HttpStatus::NotFound;
            $Request->Error = 'Wrong URI';
            $Request->Detail = $Request->Path;
            return $Request;
        }
        if ($this->ReadPropertyBoolean(Property::BasicAuth)) {
            if (!Handshake::CheckBasicAuth($Request->Headers['authorization'] ?? '', $this->ReadPropertyString(Property::Username), $this->ReadPropertyString(Property::Password))) {
                $Request->Status = HttpStatus::Unauthorized;
                $Request->Error = isset($Request->Headers['authorization']) ? 'Wrong credentials' : 'Authorization missing';
                return $Request;
            }
        }
        $Origins = array_map('strtolower', Handshake::SplitList($this->ReadPropertyString(Property::Origins)));
        if (count($Origins) > 0) {
            $Origin = strtolower($Request->Headers['origin'] ?? '');
            if (!in_array($Origin, $Origins, true)) {
                $Request->Status = HttpStatus::Forbidden;
                $Request->Error = 'Origin not allowed';
                $Request->Detail = $Origin;
                return $Request;
            }
        }
        $Offered = Handshake::SplitList($this->ReadPropertyString(Property::Protocols));
        if (count($Offered) > 0) {
            $Protocol = Handshake::SelectProtocol($Request->Headers['sec-websocket-protocol'] ?? '', $Offered);
            if ($Protocol === null) {
                $Request->Status = HttpStatus::BadRequest;
                $Request->Error = 'No matching subprotocol';
                return $Request;
            }
            $Request->Protocol = $Protocol;
        }
        return $Request;
    }

    /**
     * Vereinheitlicht einen Pfad für den Vergleich ('/ws/' = '/ws').
     */
    private function NormalizePath(string $Path): string
    {
        return Client::NormalizePath($Path);
    }

    /**
     * Liefert den Teil der angeforderten URI ab der eingestellten URI (Pfad samt Query).
     * Eingestellt /ws: /ws → /, /ws/kueche?x=1 → /kueche?x=1, /wsx → null.
     *
     * @return string|null Relative URI, null wenn der Pfad nicht unter der eingestellten URI liegt.
     */
    private function RelativeURI(HandshakeRequest $Request): ?string
    {
        $Base = $this->NormalizePath($this->ReadPropertyString(Property::URI));
        $Path = $this->NormalizePath($Request->Path);
        if ($Base === '/') {
            $Relative = $Path;
        } elseif ($Path === $Base) {
            $Relative = '/';
        } elseif (str_starts_with($Path, $Base . '/')) {
            $Relative = substr($Path, strlen($Base));
        } else {
            return null;
        }
        return $Relative . (($Request->Query === '') ? '' : '?' . $Request->Query);
    }

    /**
     * Trennt einen, mehrere oder alle Clients (Close mit Code 1000).
     *
     * @param string $ClientIP   IP-Adresse, leer = alle Clients.
     * @param int    $ClientPort Port, 0 = alle Verbindungen der IP-Adresse.
     * @param string $URIPath    Nur Clients unter diesem Pfad (relativ zur eingestellten URI), leer = alle.
     *
     * @return bool True bei Erfolg.
     */
    private function DisconnectClients(string $ClientIP, int $ClientPort, string $URIPath = ''): bool
    {
        $Found = false;
        $this->LockClients();
        $Clients = $this->Multi_Clients;
        foreach ($Clients->GetAll() as $Client) {
            if ((($ClientIP !== '') && ($Client->IP !== $ClientIP)) || (($ClientPort !== 0) && ($Client->Port !== $ClientPort))) {
                continue;
            }
            if (($URIPath !== '') && ($Client->URIPath() !== $URIPath)) {
                continue;
            }
            $Found = true;
            if ($Client->State === State::Connected) {
                $this->SendDebug('Close [' . $Client->Name() . ']', 'Server closes connection', 0);
                $this->SendFrame($Client, new Frame(OpCode::Close, Frame::ClosePayload(CloseCode::Normal)));
                $Client->State = State::CloseSent;
                $Client->CloseSent = time();
                $Clients->Update($Client);
            } elseif ($Client->State === State::Init) {
                $this->CloseSocket($Client);
                $Clients->Remove($Client->IP, $Client->Port);
            }
        }
        $this->Multi_Clients = $Clients;
        $this->UnlockClients();
        $this->SetNextTimer();
        if (!$Found && ($ClientIP !== '')) {
            echo sprintf($this->Translate('Client %s is not connected'), Client::Key($ClientIP, $ClientPort)) . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Sendet eine Nachricht an einen, mehrere oder alle verbundenen Clients.
     *
     * @param string   $IP     IP-Adresse, leer = alle Clients.
     * @param int      $Port   Port, 0 = alle Verbindungen der IP-Adresse.
     * @param int|null $OpCode OpCode, null = Typ der letzten empfangenen Nachricht des Clients.
     * @param string   $Data   Payload.
     * @param bool     $Fin    False, wenn weitere Fragmente folgen.
     * @param string   $URIPath Nur Clients unter diesem Pfad (relativ zur eingestellten URI), leer = alle.
     *
     * @return bool True bei Erfolg.
     */
    private function SendMessageTo(string $IP, int $Port, ?int $OpCode, string $Data, bool $Fin = true, string $URIPath = ''): bool
    {
        $Targets = $this->Multi_Clients->GetConnected($IP, $Port, $URIPath);
        if (count($Targets) === 0) {
            if ($IP === '') {
                return true;
            }
            echo sprintf($this->Translate('Client %s is not connected'), Client::Key($IP, $Port)) . PHP_EOL;
            return false;
        }
        $Result = true;
        foreach ($Targets as $Client) {
            $Result = $this->SendFrame($Client, new Frame($OpCode ?? $Client->LastOpCode, $Data, $Fin)) && $Result;
        }
        if (!$Result) {
            echo $this->Translate('Sending failed') . PHP_EOL;
        }
        return $Result;
    }

    /**
     * Wird vom Timer aufgerufen: sendet Pings, trennt Clients ohne Antwort und beendet hängende Verbindungen.
     */
    private function KeepAlive(): void
    {
        $Now = time();
        $Interval = $this->ReadPropertyInteger(Property::Interval);
        $ChildPackets = [];
        $this->LockClients();
        $Clients = $this->Multi_Clients;
        foreach ($Clients->GetAll() as $Client) {
            $Remove = false;
            switch ($Client->State) {
                case State::Init:
                    if ($Now - $Client->LastActivity >= Limits::HandshakeTimeout) {
                        $this->SendDebug('Timeout [' . $Client->Name() . ']', 'No handshake received', 0);
                        $this->LogClientError($Client, sprintf($this->Translate('No handshake within %d seconds, connection closed'), Limits::HandshakeTimeout));
                        $Remove = true;
                    }
                    break;
                case State::CloseSent:
                    if ($Now - $Client->CloseSent >= Limits::CloseTimeout) {
                        $this->SendDebug('Timeout [' . $Client->Name() . ']', 'No close answer received', 0);
                        $Remove = true;
                    }
                    break;
                case State::Connected:
                    if ($Interval < Limits::MinInterval) {
                        break;
                    }
                    if ($Client->PingSent > 0) {
                        if ($Now - $Client->PingSent >= Limits::PongTimeout) {
                            $this->SendDebug('Timeout [' . $Client->Name() . ']', 'No pong received', 0);
                            $this->LogClientError($Client, sprintf($this->Translate('No answer to ping within %d seconds, connection closed'), Limits::PongTimeout));
                            $Remove = true;
                        }
                    } elseif ($Now - $Client->LastActivity >= $Interval) {
                        $Client->PingSent = $Now;
                        $this->SendFrame($Client, new Frame(OpCode::Ping, ''));
                        $Clients->Update($Client);
                    }
                    break;
            }
            if ($Remove) {
                $this->CloseSocket($Client);
                $this->FinishClient($Client, $ChildPackets);
                $Clients->Remove($Client->IP, $Client->Port);
            }
        }
        $this->Multi_Clients = $Clients;
        $this->UnlockClients();
        $this->SendToChildren($ChildPackets);
        $this->SetNextTimer();
    }

    /**
     * Stellt den Timer auf die nächste fällige Aktion (Ping, Pong-Timeout, Close-Timeout, Handshake-Timeout).
     */
    private function SetNextTimer(): void
    {
        $Interval = $this->ReadPropertyInteger(Property::Interval);
        $Next = null;
        foreach ($this->Multi_Clients->GetAll() as $Client) {
            $Due = match ($Client->State) {
                State::Init      => $Client->LastActivity + Limits::HandshakeTimeout,
                State::CloseSent => $Client->CloseSent + Limits::CloseTimeout,
                State::Connected => ($Interval < Limits::MinInterval) ? null : (($Client->PingSent > 0) ? $Client->PingSent + Limits::PongTimeout : $Client->LastActivity + $Interval),
                default          => null
            };
            if (($Due !== null) && (($Next === null) || ($Due < $Next))) {
                $Next = $Due;
            }
        }
        if ($Next === null) {
            $this->SetTimerInterval(Timer::KeepAlive, 0);
            return;
        }
        $this->SetTimerInterval(Timer::KeepAlive, max(1, $Next - time()) * 1000);
    }

    /**
     * Setzt den Client auf Closed und meldet den Childs die Trennung, falls er verbunden war.
     */
    private function FinishClient(Client $Client, array &$ChildPackets): void
    {
        if (($Client->State === State::Connected) || ($Client->State === State::CloseSent)) {
            $ChildPackets = array_merge($ChildPackets, $this->BuildDisconnectedPackets($Client));
        }
        $Client->State = State::Closed;
    }

    /**
     * Sendet Close an alle Clients und trennt sie.
     */
    private function CloseAllClients(int $Code): void
    {
        $ChildPackets = [];
        $this->LockClients();
        $Clients = $this->Multi_Clients;
        if ($Clients instanceof ClientList) {
            foreach ($Clients->GetAll() as $Client) {
                if ($Client->State === State::Connected) {
                    $this->SendFrame($Client, new Frame(OpCode::Close, Frame::ClosePayload($Code)));
                }
                $this->CloseSocket($Client);
                $this->FinishClient($Client, $ChildPackets);
            }
        }
        $this->Multi_Clients = new ClientList();
        $this->UnlockClients();
        $this->SetTimerInterval(Timer::KeepAlive, 0);
        $this->SendToChildren($ChildPackets);
    }

    /**
     * Verwirft alle Clients ohne zu senden (Parent nicht mehr aktiv).
     */
    private function DropAllClients(): void
    {
        $ChildPackets = [];
        $this->LockClients();
        $Clients = $this->Multi_Clients;
        if ($Clients instanceof ClientList) {
            foreach ($Clients->GetAll() as $Client) {
                $this->FinishClient($Client, $ChildPackets);
            }
        }
        $this->Multi_Clients = new ClientList();
        $this->UnlockClients();
        $this->SetTimerInterval(Timer::KeepAlive, 0);
        $this->SendToChildren($ChildPackets);
    }

    /**
     * Setzt die Semaphore für die Client-Liste.
     */
    private function LockClients(): void
    {
        $this->ClientsLocked = $this->lock(Locks::Clients);
        if (!$this->ClientsLocked) {
            $this->SendDebug('Lock', 'Client list locked too long, continuing without lock', 0);
        }
    }

    /**
     * Schreibt einen Verbindungs- oder Protokollfehler eines Clients als Fehler ins Log.
     * Aufbau und Abbau von Verbindungen meldet der Server Socket selbst (Einstellung im Server Socket).
     *
     * @param Client $Client  Betroffener Client.
     * @param string $Message Übersetzte Meldung.
     */
    private function LogClientError(Client $Client, string $Message): void
    {
        // Variable Teile stammen vom Client: Steuerzeichen entfernen und Länge begrenzen.
        $Message = mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $Message), 0, 300);
        $this->LogMessage('[' . $Client->Name() . '] ' . $Message, KL_ERROR);
    }

    /**
     * Gibt die Semaphore für die Client-Liste frei, wenn sie gesetzt wurde.
     */
    private function UnlockClients(): void
    {
        if ($this->ClientsLocked) {
            $this->unlock(Locks::Clients);
            $this->ClientsLocked = false;
        }
    }

    /**
     * Sendet einen Frame an einen Client.
     */
    private function SendFrame(Client $Client, Frame $Frame): bool
    {
        $this->SendDebug('Send [' . $Client->Name() . '] ' . OpCode::ToString($Frame->OpCode) . ($Frame->Fin ? '' : ' (no FIN)'), $Frame->Payload, ($Frame->OpCode === OpCode::Text) ? 0 : 1);
        return $this->SendRaw($Client, $Frame->Encode());
    }

    /**
     * Sendet Rohdaten über den Server Socket.
     */
    private function SendRaw(Client $Client, string $Data): bool
    {
        return $this->SendToParent($Client, SocketType::Data, $Data);
    }

    /**
     * Trennt die TCP-Verbindung eines Clients.
     */
    private function CloseSocket(Client $Client): bool
    {
        $this->SendDebug('Close socket [' . $Client->Name() . ']', '', 0);
        return $this->SendToParent($Client, SocketType::Disconnected, '');
    }

    /**
     * Sendet ein Paket an den Server Socket.
     */
    private function SendToParent(Client $Client, int $Type, string $Data): bool
    {
        if (!$this->HasActiveParent()) {
            $this->SendDebug('Send [' . $Client->Name() . ']', 'Server Socket not active', 0);
            return false;
        }
        $this->SendDataToParent(json_encode([
            'DataID'     => DataID::SocketTX,
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => $Client->IP,
            'ClientPort' => $Client->Port
        ]));
        return true;
    }

    /**
     * Ermittelt, über welche Schnittstellen an die Childs gesendet wird.
     *
     * Ein Child, das mehrere Schnittstellen kennt (z.B. Register Variable: Socket und Einfach),
     * erhielte jedes Paket sonst mehrfach. Darum zuerst die Schnittstellen der Childs aufnehmen,
     * die nur eine kennen, danach für jedes noch nicht versorgte Child dessen beste Schnittstelle
     * (WebSocket vor Socket vor Einfach).
     */
    private function UpdateChildInterfaces(): void
    {
        $Priority = [DataID::WebSocketRX, DataID::SocketRX, DataID::SimpleRX];
        $Children = [];
        foreach (IPS_GetInstanceList() as $InstanceID) {
            $Instance = IPS_GetInstance($InstanceID);
            if ($Instance['ConnectionID'] !== $this->InstanceID) {
                continue;
            }
            $Implemented = IPS_GetModule($Instance['ModuleInfo']['ModuleID'])['Implemented'];
            $Children[$InstanceID] = array_values(array_intersect($Priority, $Implemented));
        }
        $Selected = [];
        foreach ($Children as $Supported) {
            if (count($Supported) === 1) {
                $Selected[$Supported[0]] = true;
            }
        }
        foreach ($Children as $Supported) {
            if ((count($Supported) > 0) && (count(array_intersect($Supported, array_keys($Selected))) === 0)) {
                $Selected[$Supported[0]] = true;
            }
        }
        $this->ChildInterfaces = array_keys($Selected);
        $this->SendDebug('Child interfaces', implode(', ', array_keys($Selected)), 0);
    }

    /**
     * Sendet Pakete an die Childs.
     *
     * @param array $Packets Liste von Paketen als Array.
     */
    private function SendToChildren(array $Packets): void
    {
        $Interfaces = $this->ChildInterfaces;
        foreach ($Packets as $Packet) {
            if (!in_array($Packet['DataID'], $Interfaces, true)) {
                continue;
            }
            $this->SendDataToChildren(json_encode($Packet, JSON_UNESCAPED_SLASHES));
        }
    }

    /**
     * Pakete für einen neu verbundenen Client.
     */
    private function BuildConnectedPackets(Client $Client): array
    {
        return [
            $this->BuildSocketPacket($Client, SocketType::Connected, ''),
            $this->BuildWebSocketPacket($Client, SocketType::Connected, OpCode::Continuation, '')
        ];
    }

    /**
     * Pakete für einen getrennten Client.
     */
    private function BuildDisconnectedPackets(Client $Client): array
    {
        return [
            $this->BuildSocketPacket($Client, SocketType::Disconnected, ''),
            $this->BuildWebSocketPacket($Client, SocketType::Disconnected, OpCode::Close, '')
        ];
    }

    /**
     * Paket Erweitert (Socket) RX, kompatibel zum Server Socket.
     */
    private function BuildSocketPacket(Client $Client, int $Type, string $Data): array
    {
        return [
            'DataID'     => DataID::SocketRX,
            'Type'       => $Type,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => $Client->IP,
            'ClientPort' => $Client->Port
        ];
    }

    /**
     * Paket WebSocket RX mit FrameTyp.
     */
    private function BuildWebSocketPacket(Client $Client, int $Type, int $OpCode, string $Data): array
    {
        return [
            'DataID'     => DataID::WebSocketRX,
            'Type'       => $Type,
            'FrameTyp'   => $OpCode,
            'Buffer'     => bin2hex($Data),
            'ClientIP'   => $Client->IP,
            'ClientPort' => $Client->Port,
            'URI'        => $Client->URI
        ];
    }

    /**
     * Zeilen für die Liste der Verbindungen im Formular.
     */
    private function GetClientRows(): array
    {
        $Rows = [];
        foreach ($this->GetClients() as $Client) {
            $Rows[] = [
                'IP'           => $Client['IP'],
                'Port'         => $Client['Port'],
                'State'        => $this->Translate($Client['State']),
                'Since'        => ($Client['ConnectedSince'] > 0) ? date('d.m.Y H:i:s', $Client['ConnectedSince']) : '',
                'LastActivity' => ($Client['LastActivity'] > 0) ? date('d.m.Y H:i:s', $Client['LastActivity']) : '',
                'URI'          => $Client['URI'],
                'Protocol'     => $Client['Protocol']
            ];
        }
        return $Rows;
    }

    /**
     * Zusammenfassung: Port des Server Socket und URI.
     */
    private function BuildSummary(): string
    {
        $Port = '';
        if ($this->ParentID > 0) {
            $Config = json_decode(IPS_GetConfiguration($this->ParentID), true);
            $Port = (string) ($Config['Port'] ?? '');
        }
        return ':' . $Port . $this->NormalizePath($this->ReadPropertyString(Property::URI));
    }
}
