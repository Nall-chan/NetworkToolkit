<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/HookProxy.php';
require_once dirname(__DIR__) . '/libs/WebHookReceiver.php';

eval('declare(strict_types=1);namespace WebHookReceiver {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace WebHookReceiver {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\HookProxy\RequestCheck;
use NetworkToolkit\WebHookReceiver\Action;
use NetworkToolkit\WebHookReceiver\Attribute;
use NetworkToolkit\WebHookReceiver\AuthMode;
use NetworkToolkit\WebHookReceiver\GUID;
use NetworkToolkit\WebHookReceiver\IPFilter;
use NetworkToolkit\WebHookReceiver\Method;
use NetworkToolkit\WebHookReceiver\Payload;
use NetworkToolkit\WebHookReceiver\Property;
use NetworkToolkit\WebHookReceiver\Request;
use NetworkToolkit\WebHookReceiver\Response;
use NetworkToolkit\WebHookReceiver\Signature;
use NetworkToolkit\WebHookReceiver\Status;

/**
 * WebHook Receiver: nimmt Anfragen an einem WebHook (/hook/<Name>) an und gibt sie in den Datenfluss weiter,
 * z.B. an einen JSON Decoder oder eine Register Variable.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @property string $RegisteredHook Von dieser Instanz registrierter Hook (flüchtig wie der Hook selbst)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class WebHookReceiver extends IPSModuleStrict
{
    use \WebHookReceiver\BufferHelper;
    use \WebHookReceiver\DebugHelper;

    /** Präfix der WebHooks */
    private const HookPrefix = '/hook/';
    /** Gültige Hook-Namen (wie WebHook Reverse Proxy) */
    private const HookPattern = '/^[A-Za-z0-9][A-Za-z0-9_.-]*$/';
    /** Texte der Fehlerantworten */
    private const ErrorTexts = [401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed'];

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Hook, '');
        $this->RegisterPropertyInteger(Property::Payload, Payload::Auto);
        $this->RegisterPropertyString(Property::Methods, json_encode(Method::Rows(Method::Default)));
        $this->RegisterPropertyBoolean(Property::AllowAllMethods, false);
        $this->RegisterPropertyString(Property::AllowedNetworks, '');
        $this->RegisterPropertyInteger(Property::Auth, AuthMode::None);
        $this->RegisterPropertyString(Property::Username, '');
        $this->RegisterPropertyString(Property::Password, '');
        $this->RegisterPropertyString(Property::SignatureSecret, '');
        $this->RegisterPropertyString(Property::SignatureHeader, 'X-Hub-Signature-256');
        $this->RegisterPropertyInteger(Property::ResponseCode, 200);
        $this->RegisterPropertyString(Property::ResponseType, 'text/plain; charset=utf-8');
        $this->RegisterPropertyString(Property::ResponseBody, 'OK');
        $this->RegisterAttributeString(Attribute::TokenSecret, '');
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
        if ($this->ReadAttributeString(Attribute::TokenSecret) === '') {
            $this->WriteAttributeString(Attribute::TokenSecret, bin2hex(random_bytes(32)));
        }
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

        if ($Hook === '') {
            $this->SetStatus(IS_INACTIVE);
        } elseif (!$Valid) {
            $this->SetStatus(Status::InvalidHook);
        } elseif (IPFilter::Parse($this->ReadPropertyString(Property::AllowedNetworks)) === null) {
            $this->SetStatus(Status::InvalidNetworks);
        } elseif (($this->ReadPropertyInteger(Property::Auth) === AuthMode::Basic) && ($this->ReadPropertyString(Property::Username) === '')) {
            $this->SetStatus(Status::MissingUsername);
        } else {
            $this->SetStatus(IS_ACTIVE);
        }
    }

    /**
     * GetConfigurationForm
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $Auth = $this->ReadPropertyInteger(Property::Auth);
        $Visible = $this->GetVisibility($Auth, $this->ReadPropertyBoolean(Property::AllowAllMethods));
        $Values = [
            'Addresses' => ['values' => $this->GetAddressRows($Auth)],
            'Token'     => ['value' => $this->GetTokenText($Auth)]
        ];
        $Form['elements'] = $this->ApplyFormState($Form['elements'], $Visible, $Values);
        $Form['actions'] = $this->ApplyFormState($Form['actions'], $Visible, $Values);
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
        switch ($Ident) {
            case Action::RenewToken:
                $this->WriteAttributeString(Attribute::TokenSecret, bin2hex(random_bytes(32)));
                $Auth = $this->ReadPropertyInteger(Property::Auth);
                $this->UpdateFormField('Addresses', 'values', json_encode($this->GetAddressRows($Auth)));
                $this->UpdateFormField('Token', 'value', $this->GetTokenText($Auth));
                return;
            case Action::ShowAddress:
                $this->UpdateFormField('PopupAddress', 'value', (string) $Value);
                $this->UpdateFormField('AddressPopup', 'visible', true);
                return;
            case Action::UpdateForm:
                // Formular an die (noch nicht übernommene) Auswahl anpassen.
                $Data = json_decode((string) $Value, true);
                $Auth = (int) ($Data['Auth'] ?? $this->ReadPropertyInteger(Property::Auth));
                foreach ($this->GetVisibility($Auth, (bool) ($Data['AllowAll'] ?? false)) as $Name => $Visible) {
                    $this->UpdateFormField($Name, 'visible', $Visible);
                }
                $this->UpdateFormField('Addresses', 'values', json_encode($this->GetAddressRows($Auth)));
                $this->UpdateFormField('Token', 'value', $this->GetTokenText($Auth));
                return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
    }

    /**
     * Daten der Kinder: Ein WebHook hat keine stehende Verbindung, Antworten gibt ein Kind über ReceiveData zurück.
     *
     * @param string $JSONString
     * @return string
     */
    public function ForwardData(string $JSONString): string
    {
        return '';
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

    //################# PRIVATE

    /**
     * Bearbeitet eine Anfrage und liefert die Antwort (ohne sie zu senden, damit sie sich testen lässt).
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
        $Method = strtoupper((string) ($Server['REQUEST_METHOD'] ?? 'GET'));
        $Client = Request::ClientIP($Server);
        $this->SendDebug('Request', $Method . ' ' . $Path . ' from ' . $Client, 0);

        // Symcon leitet jede Adresse weiter, die mit dem Hook beginnt: Nach dem Namen muss der Pfad enden oder mit / weitergehen.
        if (($this->GetStatus() !== IS_ACTIVE) || (($Rest !== '') && ($Rest[0] !== '/'))) {
            return $this->Error(404);
        }
        $Networks = IPFilter::Parse($this->ReadPropertyString(Property::AllowedNetworks)) ?? [];
        if (!IPFilter::Allows($Networks, $Client)) {
            return $this->Reject(403, $Client, 'address not allowed');
        }
        $Methods = $this->GetMethods();
        if (!$this->ReadPropertyBoolean(Property::AllowAllMethods) && !in_array($Method, $Methods, true)) {
            return $this->Error(405, ['Allow: ' . implode(', ', $Methods)]);
        }
        $Denied = $this->Authorize($Server, $Rest, $Client);
        if ($Denied !== null) {
            return $Denied;
        }
        $Secret = $this->ReadPropertyString(Property::SignatureSecret);
        if (($Secret !== '') && !Signature::Verify($Secret, $Body, Request::Header($Server, $this->ReadPropertyString(Property::SignatureHeader)))) {
            return $this->Reject(401, $Client, 'invalid signature');
        }

        $Request = Request::FromServer($Server, $Get, $Body, $Rest);
        $this->SendDebug('Body', $Body, 0);
        $Results = array_merge(
            $this->SendDataToChildren(json_encode([
                'DataID' => GUID::SimpleReceive,
                'Buffer' => bin2hex(Payload::Build($this->ReadPropertyInteger(Property::Payload), $Request))
            ])),
            $this->SendDataToChildren(json_encode([
                'DataID'   => GUID::RequestReceive,
                'Method'   => $Request['Method'],
                'Path'     => $Request['Path'],
                'Query'    => (object) $Request['Query'],
                'Headers'  => (object) $Request['Headers'],
                'ClientIP' => $Request['ClientIP'],
                'Buffer'   => bin2hex($Body)
            ]))
        );
        $Response = Response::FromChildren($Results, [
            'Code'        => $this->ReadPropertyInteger(Property::ResponseCode),
            'ContentType' => $this->ReadPropertyString(Property::ResponseType),
            'Body'        => $this->ReadPropertyString(Property::ResponseBody)
        ]);
        $this->SendDebug('Response', $Response['Code'] . ' ' . $Response['Body'], 0);
        return $Response + ['Headers' => []];
    }

    /**
     * Prüft die Authentifizierung und entfernt bei Token im Pfad das Token aus $Rest.
     *
     * @return array|null Null, wenn die Anfrage bedient werden darf, sonst die Fehlerantwort.
     */
    private function Authorize(array $Server, string &$Rest, string $Client): ?array
    {
        switch ($this->ReadPropertyInteger(Property::Auth)) {
            case AuthMode::Basic:
                $User = (string) ($Server['PHP_AUTH_USER'] ?? '');
                $Password = (string) ($Server['PHP_AUTH_PW'] ?? '');
                if (hash_equals($this->ReadPropertyString(Property::Username), $User) && hash_equals($this->ReadPropertyString(Property::Password), $Password)) {
                    return null;
                }
                $Header = ['WWW-Authenticate: Basic realm="Symcon ' . $this->GetHookName() . '", charset="UTF-8"'];
                return ($User !== '') ? $this->Reject(401, $Client, 'wrong credentials', $Header) : $this->Error(401, $Header);
            case AuthMode::PathToken:
                $Segments = explode('/', ltrim($Rest, '/'), 2);
                if (hash_equals($this->GetToken(), $Segments[0])) {
                    $Rest = isset($Segments[1]) ? '/' . $Segments[1] : '';
                    return null;
                }
                // Kein Hinweis, dass der Hook existiert.
                return ($Segments[0] !== '') ? $this->Reject(404, $Client, 'wrong token') : $this->Error(404);
            case AuthMode::BearerToken:
                $Token = Request::BearerToken($Server);
                if (($Token !== '') && hash_equals($this->GetToken(), $Token)) {
                    return null;
                }
                $Header = ['WWW-Authenticate: Bearer realm="Symcon ' . $this->GetHookName() . '"'];
                return ($Token !== '') ? $this->Reject(401, $Client, 'wrong token', $Header) : $this->Error(401, $Header);
        }
        return null;
    }

    /**
     * Weist eine Anfrage ab und schreibt den Grund ins Meldungsprotokoll.
     *
     * @param string $Reason Grund (englisch, wird übersetzt)
     */
    private function Reject(int $Code, string $Client, string $Reason, array $Headers = []): array
    {
        $this->LogMessage(sprintf($this->Translate('Access to %s from %s rejected: %s'), self::HookPrefix . $this->GetHookName(), $Client, $this->Translate($Reason)), KL_WARNING);
        return $this->Error($Code, $Headers);
    }

    /**
     * Fehlerantwort.
     *
     * @return array{Code: int, ContentType: string, Body: string, Headers: string[]}
     */
    private function Error(int $Code, array $Headers = []): array
    {
        $this->SendDebug('Rejected', (string) $Code, 0);
        return ['Code' => $Code, 'ContentType' => 'text/plain; charset=utf-8', 'Body' => $Code . ' ' . (self::ErrorTexts[$Code] ?? 'Error'), 'Headers' => $Headers];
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

    /**
     * Erlaubte Methoden.
     *
     * @return string[]
     */
    private function GetMethods(): array
    {
        return Method::Allowed($this->ReadPropertyString(Property::Methods));
    }

    /**
     * Token für Pfad und Bearer.
     */
    private function GetToken(): string
    {
        return RequestCheck::Token($this->ReadAttributeString(Attribute::TokenSecret), $this->GetHookName());
    }

    /**
     * Sichtbarkeit der Formularfelder je nach Authentifizierung und Methoden-Einstellung.
     *
     * @return array<string, bool>
     */
    private function GetVisibility(int $Auth, bool $AllowAll): array
    {
        return [
            Property::Methods  => !$AllowAll,
            Property::Username => $Auth === AuthMode::Basic,
            Property::Password => $Auth === AuthMode::Basic,
            'Token'            => in_array($Auth, [AuthMode::PathToken, AuthMode::BearerToken], true),
            'RenewToken'       => in_array($Auth, [AuthMode::PathToken, AuthMode::BearerToken], true)
        ];
    }

    /**
     * Setzt Sichtbarkeit und Werte benannter Elemente, auch in Layouts und Panels.
     *
     * @param array $Elements Elemente des Formulars
     * @param array<string, bool> $Visible
     * @param array<string, array> $Values Zusätzliche Parameter je Name
     */
    private function ApplyFormState(array $Elements, array $Visible, array $Values): array
    {
        foreach ($Elements as &$Element) {
            $Name = $Element['name'] ?? '';
            if (isset($Visible[$Name])) {
                $Element['visible'] = $Visible[$Name];
            }
            if (isset($Values[$Name])) {
                $Element = $Values[$Name] + $Element;
            }
            if (isset($Element['items'])) {
                $Element['items'] = $this->ApplyFormState($Element['items'], $Visible, $Values);
            }
        }
        return $Elements;
    }

    /**
     * Text für das Feld Token: beim Bearer-Token die ganze Header-Zeile.
     */
    private function GetTokenText(int $Auth): string
    {
        return match ($Auth) {
            AuthMode::PathToken   => $this->GetToken(),
            AuthMode::BearerToken => 'Authorization: Bearer ' . $this->GetToken(),
            default               => ''
        };
    }

    /**
     * Zeilen der Adressliste im Formular (beim Klick im Browser zu öffnen).
     *
     * @return array
     */
    private function GetAddressRows(int $Auth): array
    {
        $Hook = $this->GetHookName();
        if (preg_match(self::HookPattern, $Hook) !== 1) {
            return [];
        }
        $Path = self::HookPrefix . $Hook . (($Auth === AuthMode::PathToken) ? '/' . $this->GetToken() : '');
        $Rows = [];
        foreach ($this->GetServerAddresses() as $Server) {
            $Rows[] = ['Address' => $Server . $Path];
        }
        return $Rows;
    }

    /**
     * Adressen, unter denen Symcon erreichbar ist (lokale IPv4-Adressen und Symcon Connect).
     *
     * @return string[]
     */
    private function GetServerAddresses(): array
    {
        $Result = [];
        foreach (Sys_GetNetworkInfo() as $Interface) {
            $IP = (string) ($Interface['IP'] ?? '');
            if ((filter_var($IP, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) && !str_starts_with($IP, '127.') && !str_starts_with($IP, '169.254.')) {
                $Result[] = 'http://' . $IP . ':3777';
            }
        }
        foreach (IPS_GetInstanceListByModuleID('{9486D575-BE8C-4ED8-B5B5-20930E26DE6F}') as $Connect) {
            if (IPS_GetInstance($Connect)['InstanceStatus'] === IS_ACTIVE) {
                $Url = rtrim((string) @CC_GetConnectURL($Connect), '/');
                if ($Url !== '') {
                    $Result[] = $Url;
                }
            }
        }
        return $Result;
    }
}
