<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/WebSocketServerConstants.php';

eval('declare(strict_types=1);namespace WebSocketInterfaceTest {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\WebSocketServer\DataID;

/**
 * Beispielmodul für die WebSocket-Schnittstelle des WebSocket Servers.
 * Gibt empfangene Nachrichten im Debug aus und sendet Nachrichten per Instanzfunktion.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       5.0
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class WebSocketInterfaceTest extends IPSModuleStrict
{
    use \WebSocketInterfaceTest\DebugHelper;

    /**
     * Sendet einen Frame über den WebSocket Server.
     *
     * @param string $ClientIP   IP-Adresse des Clients, leer = alle Clients.
     * @param int    $ClientPort Port des Clients, 0 = alle Verbindungen der IP-Adresse.
     * @param int    $FrameTyp   0 = Fortsetzung, 1 = Text, 2 = binär, 8 = trennen, 9 = Ping.
     * @param string $Data       Inhalt.
     * @param bool   $Fin        True = letztes Fragment.
     *
     * @return bool True bei Erfolg.
     */
    public function SendFrame(string $ClientIP, int $ClientPort, int $FrameTyp, string $Data, bool $Fin): bool
    {
        $this->SendDebug('Send ' . $ClientIP . ':' . $ClientPort . ' FrameTyp ' . $FrameTyp . ($Fin ? '' : ' (no FIN)'), $Data, 0);
        $this->SendDataToParent(json_encode([
            'DataID'     => DataID::WebSocketTX,
            'ClientIP'   => $ClientIP,
            'ClientPort' => $ClientPort,
            'FrameTyp'   => $FrameTyp,
            'Fin'        => $Fin,
            'Buffer'     => bin2hex($Data)
        ]));
        return true;
    }

    /**
     * Sendet einen Frame an alle Clients unter einer URI (relativ zur URI des WebSocket Servers).
     *
     * @param string $URI      Pfad ab der eingestellten URI, z.B. /kueche (ohne Query-String).
     * @param int    $FrameTyp 0 = Fortsetzung, 1 = Text, 2 = binär, 8 = trennen, 9 = Ping.
     * @param string $Data     Inhalt.
     * @param bool   $Fin      True = letztes Fragment.
     *
     * @return bool True bei Erfolg.
     */
    public function SendFrameToURI(string $URI, int $FrameTyp, string $Data, bool $Fin): bool
    {
        $this->SendDebug('Send ' . $URI . ' FrameTyp ' . $FrameTyp . ($Fin ? '' : ' (no FIN)'), $Data, 0);
        $this->SendDataToParent(json_encode([
            'DataID'     => DataID::WebSocketTX,
            'ClientIP'   => '',
            'ClientPort' => 0,
            'URI'        => $URI,
            'FrameTyp'   => $FrameTyp,
            'Fin'        => $Fin,
            'Buffer'     => bin2hex($Data)
        ]));
        return true;
    }

    /**
     * Daten vom WebSocket Server.
     *
     * @param string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $this->SendDebug(
            'Receive ' . $Data['ClientIP'] . ':' . $Data['ClientPort'] . ' ' . ($Data['URI'] ?? '') . ' Type ' . $Data['Type'] . ' FrameTyp ' . $Data['FrameTyp'],
            (string) hex2bin($Data['Buffer']),
            ($Data['FrameTyp'] == 2) ? 1 : 0
        );
        return '';
    }
}
