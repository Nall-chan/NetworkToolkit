<?php

declare(strict_types=1);

/**
 * Gemeinsame Basis von WebHook Receiver und HTTP Server: Prüfung einer HTTP-Anfrage (IP, Methode,
 * Authentifizierung, Signatur), Weitergabe an die Kinder, Antwort und Formularlogik.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.12
 */

namespace NetworkToolkit\WebHookReceiver;

require_once __DIR__ . '/HookProxy.php';
require_once __DIR__ . '/WebHookReceiver.php';

eval('declare(strict_types=1);namespace NetworkToolkit\WebHookReceiver {?>' . file_get_contents(__DIR__ . '/helper/ReplicationHelper.php') . '}');

use NetworkToolkit\HookProxy\RequestCheck;

/**
 * Basis der HTTP-Empfänger.
 */
abstract class ReceiverBase extends \IPSModuleStrict
{
    use ReplicationStandby;

    /** Texte der Fehlerantworten */
    protected const ErrorTexts = [400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 408 => 'Request Timeout', 411 => 'Length Required', 413 => 'Content Too Large', 431 => 'Request Header Fields Too Large', 501 => 'Not Implemented', 503 => 'Service Unavailable', 505 => 'HTTP Version Not Supported'];

    /**
     * RequestAction: gemeinsame Formular-Aktionen.
     *
     * @param  string $Ident
     * @param  mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case Action::RenewToken:
                if ($this->IsReplicationStandby()) {
                    echo $this->Translate('This system is in standby, the token cannot be renewed.') . PHP_EOL;
                    return;
                }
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
     * Daten der Kinder: Antworten gibt ein Kind über die Rückgabe von ReceiveData.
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
     * Name für Log und Realm, z.B. /hook/wetter oder :8080.
     */
    abstract protected function GetEndpointName(): string;

    /**
     * Wert, aus dem zusammen mit dem Geheimnis das Token berechnet wird.
     */
    abstract protected function GetTokenSalt(): string;

    /**
     * Zeilen der Adressliste im Formular.
     *
     * @return array<int, array{Address: string}>
     */
    abstract protected function GetAddressRows(int $Auth): array;

    /**
     * Registriert die gemeinsamen Eigenschaften und das Attribut des Tokens.
     */
    protected function RegisterReceiverProperties(): void
    {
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
    }

    /**
     * Erzeugt bei Bedarf das Geheimnis und prüft die gemeinsamen Eigenschaften.
     *
     * @return int IS_ACTIVE oder ein Fehlerstatus
     */
    protected function CheckReceiverSettings(): int
    {
        // Im StandBy kommt das Geheimnis vom Master.
        if (($this->ReadAttributeString(Attribute::TokenSecret) === '') && !$this->IsReplicationStandby()) {
            $this->WriteAttributeString(Attribute::TokenSecret, bin2hex(random_bytes(32)));
        }
        if (IPFilter::Parse($this->ReadPropertyString(Property::AllowedNetworks)) === null) {
            return Status::InvalidNetworks;
        }
        if (($this->ReadPropertyInteger(Property::Auth) === AuthMode::Basic) && ($this->ReadPropertyString(Property::Username) === '')) {
            return Status::MissingUsername;
        }
        return IS_ACTIVE;
    }

    /**
     * Formular: Sichtbarkeit, Adressen und Token setzen.
     */
    protected function BuildForm(array $Form): array
    {
        $Auth = $this->ReadPropertyInteger(Property::Auth);
        $Visible = $this->GetVisibility($Auth, $this->ReadPropertyBoolean(Property::AllowAllMethods));
        $Values = [
            'Addresses' => ['values' => $this->GetAddressRows($Auth)],
            'Token'     => ['value' => $this->GetTokenText($Auth)]
        ];
        $Form['elements'] = $this->ApplyFormState($Form['elements'], $Visible, $Values);
        $Form['actions'] = $this->ApplyFormState($Form['actions'], $Visible, $Values);
        return $Form;
    }

    /**
     * Prüft eine Anfrage, gibt sie an die Kinder weiter und liefert die Antwort (ohne sie zu senden).
     *
     * @param array $Server Server-Variablen wie $_SERVER (REQUEST_METHOD, REMOTE_ADDR, HTTP_* …)
     * @param array $Get Query-Parameter
     * @param string $Body Roher Body
     * @param string $Rest Pfad der Anfrage nach dem Endpunkt (bei Token im Pfad wird das Token entfernt)
     * @return array{Code: int, ContentType: string, Body: string, Headers: string[]}
     */
    protected function ProcessRequest(array $Server, array $Get, string $Body, string $Rest): array
    {
        $Method = strtoupper((string) ($Server['REQUEST_METHOD'] ?? 'GET'));
        $Client = Request::ClientIP($Server);
        $this->SendDebug('Request', $Method . ' ' . (string) ($Server['REQUEST_URI'] ?? '') . ' from ' . $Client, 0);
        // Im StandBy nichts an die Kinder geben, sie würden Variablen schreiben oder Skripte starten.
        if ($this->IsReplicationStandby()) {
            return $this->Error(503);
        }
        if ($this->GetStatus() !== IS_ACTIVE) {
            return $this->Error(404);
        }
        $Networks = IPFilter::Parse($this->ReadPropertyString(Property::AllowedNetworks)) ?? [];
        if (!IPFilter::Allows($Networks, $Client)) {
            return $this->Reject(403, $Client, 'address not allowed');
        }
        $Methods = Method::Allowed($this->ReadPropertyString(Property::Methods));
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
            $this->SendDataToChildren(json_encode(Request::ToDataFlow($Request)))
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
     * Fehlerantwort.
     *
     * @return array{Code: int, ContentType: string, Body: string, Headers: string[]}
     */
    protected function Error(int $Code, array $Headers = []): array
    {
        $this->SendDebug('Rejected', (string) $Code, 0);
        return ['Code' => $Code, 'ContentType' => 'text/plain; charset=utf-8', 'Body' => $Code . ' ' . (self::ErrorTexts[$Code] ?? 'Error'), 'Headers' => $Headers];
    }

    /**
     * Token für Pfad und Bearer.
     */
    protected function GetToken(): string
    {
        return RequestCheck::Token($this->ReadAttributeString(Attribute::TokenSecret), $this->GetTokenSalt());
    }

    /**
     * Adressen, unter denen der Rechner erreichbar ist (lokale IPv4-Adressen).
     *
     * @return string[]
     */
    protected function GetLocalAddresses(): array
    {
        $Result = [];
        foreach (Sys_GetNetworkInfo() as $Interface) {
            $IP = (string) ($Interface['IP'] ?? '');
            if ((filter_var($IP, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) && !str_starts_with($IP, '127.') && !str_starts_with($IP, '169.254.')) {
                $Result[] = $IP;
            }
        }
        return $Result;
    }

    //################# PRIVATE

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
                $Header = ['WWW-Authenticate: Basic realm="Symcon ' . $this->GetEndpointName() . '", charset="UTF-8"'];
                return ($User !== '') ? $this->Reject(401, $Client, 'wrong credentials', $Header) : $this->Error(401, $Header);
            case AuthMode::PathToken:
                $Segments = explode('/', ltrim($Rest, '/'), 2);
                if (hash_equals($this->GetToken(), $Segments[0])) {
                    $Rest = isset($Segments[1]) ? '/' . $Segments[1] : '';
                    return null;
                }
                // Kein Hinweis, dass der Endpunkt existiert.
                return ($Segments[0] !== '') ? $this->Reject(404, $Client, 'wrong token') : $this->Error(404);
            case AuthMode::BearerToken:
                $Token = Request::BearerToken($Server);
                if (($Token !== '') && hash_equals($this->GetToken(), $Token)) {
                    return null;
                }
                $Header = ['WWW-Authenticate: Bearer realm="Symcon ' . $this->GetEndpointName() . '"'];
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
        $this->LogMessage(sprintf($this->Translate('Access to %s from %s rejected: %s'), $this->GetEndpointName(), $Client, $this->Translate($Reason)), KL_WARNING);
        return $this->Error($Code, $Headers);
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
}
