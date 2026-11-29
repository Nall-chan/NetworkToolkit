<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/WebSocket.php';
require_once dirname(__DIR__) . '/libs/WebSocketServerConstants.php';
require_once dirname(__DIR__) . '/libs/ClientSplitterConstants.php';

eval('declare(strict_types=1);namespace ClientSplitter {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace ClientSplitter {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace ClientSplitter {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace ClientSplitter {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

use NetworkToolkit\ClientSplitter\Locks;
use NetworkToolkit\ClientSplitter\Property;
use NetworkToolkit\ClientSplitter\Status;
use NetworkToolkit\WebSocket\SocketType;
use NetworkToolkit\WebSocketServer\DataID;

/**
 * Client Splitter: leitet die Daten eines einzelnen Clients (IP-Adresse) eines Server Socket
 * oder WebSocket Server an die untergeordneten Instanzen weiter und sendet deren Antworten
 * nur an diesen Client.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       5.0
 *
 * @property int[] $Ports Verbundene Ports des Clients
 * @property int $ParentID ID des Parent
 * @method int RegisterParent()
 * @method bool HasActiveParent()
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class ClientSplitter extends IPSModuleStrict
{
    use \ClientSplitter\BufferHelper;
    use \ClientSplitter\DebugHelper;
    use \ClientSplitter\Semaphore;
    use \ClientSplitter\InstanceStatus {
        \ClientSplitter\InstanceStatus::MessageSink as IOMessageSink;
        \ClientSplitter\InstanceStatus::RequestAction as IORequestAction;
    }

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::ClientIP, '');
        $this->Ports = [];
        $this->ParentID = 0;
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
        $this->Ports = [];

        parent::ApplyChanges();

        $IP = $this->GetClientIP();
        // Nur Pakete genau dieser IP-Adresse. Ohne gültige Adresse passt der Filter auf kein Paket.
        $this->SetReceiveDataFilter('.*"ClientIP":"' . preg_quote($IP) . '".*');
        $this->SetSummary($IP);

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
     * Daten der untergeordneten Instanzen (einfache Schnittstelle) an den Client senden.
     *
     * @param string $JSONString
     * @return string
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $IP = $this->GetClientIP();
        $Ports = $this->Ports;
        if (($IP === '') || (count($Ports) === 0)) {
            echo $this->Translate('Client not connected') . PHP_EOL;
            return '';
        }
        $this->SendDebug('Forward', hex2bin($Data['Buffer']), 0);
        foreach ($Ports as $Port) {
            $this->SendDataToParent(json_encode([
                'DataID'     => DataID::SocketTX,
                'Type'       => SocketType::Data,
                'ClientIP'   => $IP,
                'ClientPort' => $Port,
                'Buffer'     => $Data['Buffer']
            ]));
        }
        return '';
    }

    /**
     * Daten vom Parent (nur Pakete der eingestellten IP-Adresse, siehe ReceiveDataFilter).
     *
     * @param string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Port = (int) $Data['ClientPort'];
        switch ((int) $Data['Type']) {
            case SocketType::Connected:
                $this->SendDebug('Connected', $Data['ClientIP'] . ':' . $Port, 0);
                $this->UpdatePorts($Port, true);
                return '';
            case SocketType::Disconnected:
                $this->SendDebug('Disconnected', $Data['ClientIP'] . ':' . $Port, 0);
                $this->UpdatePorts($Port, false);
                return '';
        }
        // Der Server Socket meldet beim Öffnen bestehende Verbindungen nicht erneut, darum Port auch aus Daten übernehmen.
        $this->UpdatePorts($Port, true);
        $this->SendDebug('Receive ' . $Data['ClientIP'] . ':' . $Port, hex2bin($Data['Buffer']), 0);
        $this->SendDataToChildren(json_encode([
            'DataID' => DataID::SimpleRX,
            'Buffer' => $Data['Buffer']
        ]));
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
            $this->Ports = [];
        }
        if ($this->GetClientIP() === '') {
            $this->SetStatus(Status::InvalidIP);
            return;
        }
        $this->SetStatus(($State == IS_ACTIVE) ? IS_ACTIVE : IS_INACTIVE);
    }

    //################# PRIVATE

    /**
     * Liefert die eingestellte IP-Adresse in der Schreibweise, in der der Parent sie meldet.
     * Bewusst nachsichtig: Klammern ([::1]) und Großbuchstaben sind erlaubt, IPv6 wird in die
     * Kurzform gebracht (0:0::1 → ::1), Zonen-IDs (fe80::1%eth0) bleiben erhalten.
     *
     * @return string IP-Adresse oder leer, wenn keine bzw. eine offensichtlich ungültige eingetragen ist.
     */
    private function GetClientIP(): string
    {
        $IP = trim($this->ReadPropertyString(Property::ClientIP), " \t[]");
        if (($IP === '') || (preg_match('/^[0-9A-Za-z.:%_-]+$/', $IP) !== 1)) {
            return '';
        }
        $Zone = '';
        if (str_contains($IP, '%')) {
            [$IP, $Zone] = explode('%', $IP, 2);
            $Zone = '%' . $Zone;
        }
        $Binary = @inet_pton($IP);
        if ($Binary === false) {
            // IPv4 muss gültig sein. Eine nicht erkannte IPv6-Schreibweise wird übernommen, wie eingetragen.
            return str_contains($IP, ':') ? strtolower($IP) . $Zone : '';
        }
        return (string) inet_ntop($Binary) . $Zone;
    }

    /**
     * Ergänzt oder entfernt einen Port in der Liste der Verbindungen.
     *
     * @param int  $Port Port des Clients.
     * @param bool $Add  True = hinzufügen, false = entfernen.
     */
    private function UpdatePorts(int $Port, bool $Add): void
    {
        $Locked = $this->lock(Locks::Ports);
        $Ports = $this->Ports;
        $Known = in_array($Port, $Ports, true);
        if ($Add && !$Known) {
            $Ports[] = $Port;
            $this->Ports = $Ports;
        } elseif (!$Add && $Known) {
            $this->Ports = array_values(array_diff($Ports, [$Port]));
        }
        if ($Locked) {
            $this->unlock(Locks::Ports);
        }
    }
}
