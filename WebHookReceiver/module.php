<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/ReceiverBase.php';

eval('declare(strict_types=1);namespace WebHookReceiver {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace WebHookReceiver {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\WebHookReceiver\AuthMode;
use NetworkToolkit\WebHookReceiver\Property;
use NetworkToolkit\WebHookReceiver\ReceiverBase;
use NetworkToolkit\WebHookReceiver\Status;

/**
 * WebHook Receiver: nimmt Anfragen an einem WebHook (/hook/<Name>) an und gibt sie in den Datenfluss weiter,
 * z.B. an einen JSON Decoder oder eine Register Variable.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.12
 *
 * @property string $RegisteredHook Von dieser Instanz registrierter Hook (flüchtig wie der Hook selbst)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class WebHookReceiver extends ReceiverBase
{
    use \WebHookReceiver\BufferHelper;
    use \WebHookReceiver\DebugHelper;

    /** Präfix der WebHooks */
    private const HookPrefix = '/hook/';
    /** Gültige Hook-Namen (wie WebHook Reverse Proxy) */
    private const HookPattern = '/^[A-Za-z0-9][A-Za-z0-9_.-]*$/';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Hook, '');
        $this->RegisterReceiverProperties();
        $this->RegisteredHook = '';
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $Settings = $this->CheckReceiverSettings();
        $Hook = $this->GetHookName();
        $Valid = preg_match(self::HookPattern, $Hook) === 1;
        $Old = $this->RegisteredHook;
        if (($Old !== '') && (!$Valid || ($Old !== $Hook))) {
            $this->UnregisterHook($Old);
            $this->RegisteredHook = '';
        }
        if ($Valid && ($this->RegisteredHook !== $Hook)) {
            $this->RegisterHook($Hook);
            $this->RegisteredHook = $Hook;
        }
        $this->SetSummary($Valid ? self::HookPrefix . $Hook : '');

        // Der Hook bleibt auch im StandBy registriert, damit Anfragen mit 503 beantwortet werden.
        if ($this->IsReplicationStandby()) {
            $this->SetStatus(Status::Standby);
        } elseif ($Hook === '') {
            $this->SetStatus(IS_INACTIVE);
        } elseif (!$Valid) {
            $this->SetStatus(Status::InvalidHook);
        } else {
            $this->SetStatus($Settings);
        }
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

    //################# PROTECTED

    /**
     * Wird beim Aufruf des Hooks ausgeführt.
     *
     * @return void
     */
    protected function ProcessHookData(): void
    {
        $Response = $this->HandleRequest($_SERVER, $_GET, (string) file_get_contents('php://input'));
        http_response_code($Response['Code']);
        header('Content-Type: ' . $Response['ContentType']);
        header('Cache-Control: no-store');
        foreach ($Response['Headers'] as $Header) {
            header($Header);
        }
        echo $Response['Body'];
    }

    /**
     * Name für Log und Realm.
     */
    protected function GetEndpointName(): string
    {
        return self::HookPrefix . $this->GetHookName();
    }

    /**
     * Das Token hängt am Namen des Hooks.
     */
    protected function GetTokenSalt(): string
    {
        return $this->GetHookName();
    }

    /**
     * Zeilen der Adressliste: lokale Adressen auf Port 3777 und Symcon Connect.
     */
    protected function GetAddressRows(int $Auth): array
    {
        $Hook = $this->GetHookName();
        if (preg_match(self::HookPattern, $Hook) !== 1) {
            return [];
        }
        $Path = self::HookPrefix . $Hook . (($Auth === AuthMode::PathToken) ? '/' . $this->GetToken() : '');
        $Rows = [];
        foreach ($this->GetLocalAddresses() as $IP) {
            $Rows[] = ['Address' => 'http://' . $IP . ':3777' . $Path];
        }
        foreach (IPS_GetInstanceListByModuleID('{9486D575-BE8C-4ED8-B5B5-20930E26DE6F}') as $Connect) {
            if (IPS_GetInstance($Connect)['InstanceStatus'] === IS_ACTIVE) {
                $Url = rtrim((string) @CC_GetConnectURL($Connect), '/');
                if ($Url !== '') {
                    $Rows[] = ['Address' => $Url . $Path];
                }
            }
        }
        return $Rows;
    }

    //################# PRIVATE

    /**
     * Bearbeitet einen Aufruf des Hooks und liefert die Antwort (ohne sie zu senden, damit sie sich testen lässt).
     *
     * @param array $Server $_SERVER (mit HOOK, REQUEST_URI, REQUEST_METHOD …)
     * @param array $Get $_GET
     * @param string $Body Roher Body
     * @return array{Code: int, ContentType: string, Body: string, Headers: string[]}
     */
    private function HandleRequest(array $Server, array $Get, string $Body): array
    {
        $Path = (string) parse_url((string) ($Server['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $Rest = (string) substr($Path, strlen((string) ($Server['HOOK'] ?? '')));
        // Symcon leitet jede Adresse weiter, die mit dem Hook beginnt: Nach dem Namen muss der Pfad enden oder mit / weitergehen.
        if (($Rest !== '') && ($Rest[0] !== '/')) {
            return $this->Error(404);
        }
        return $this->ProcessRequest($Server, $Get, $Body, $Rest);
    }

    /**
     * Name des Hooks ohne /hook/ und Schrägstriche.
     */
    private function GetHookName(): string
    {
        $Hook = trim($this->ReadPropertyString(Property::Hook));
        if (str_starts_with($Hook, self::HookPrefix)) {
            $Hook = substr($Hook, strlen(self::HookPrefix));
        }
        return trim($Hook, '/');
    }
}
