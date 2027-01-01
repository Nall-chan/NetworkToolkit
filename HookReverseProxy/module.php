<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/HookProxyConstants.php';
require_once dirname(__DIR__) . '/libs/HookProxy.php';

eval('declare(strict_types=1);namespace WebHookReverseProxy {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace WebHookReverseProxy {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace WebHookReverseProxy {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ReplicationHelper.php') . '}');

use NetworkToolkit\HookProxy\Action;
use NetworkToolkit\HookProxy\Attribute;
use NetworkToolkit\HookProxy\AuthMode;
use NetworkToolkit\HookProxy\Column;
use NetworkToolkit\HookProxy\HookType;
use NetworkToolkit\HookProxy\MimeType;
use NetworkToolkit\HookProxy\PathResolver;
use NetworkToolkit\HookProxy\Property;
use NetworkToolkit\HookProxy\RequestCheck;
use NetworkToolkit\HookProxy\Root;
use NetworkToolkit\HookProxy\Status;

/**
 * WebHook Reverse Proxy: stellt Dateien aus dem Datenverzeichnis von Symcon (Ordner user und HookProxy)
 * sowie entfernte URLs über WebHooks bereit. Ersatz für den alten user-Ordner des WebServers.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.12
 *
 * @property string[] $RegisteredHooks Von dieser Instanz registrierte Hooks (flüchtig wie die Hooks selbst)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class WebHookReverseProxy extends IPSModuleStrict
{
    use \WebHookReverseProxy\BufferHelper;
    use \WebHookReverseProxy\DebugHelper;
    use \WebHookReverseProxy\ReplicationStandby;

    /** Präfix der Hook-Adressen */
    private const HookPrefix = '/hook/';
    /** Gültige Hook-Namen */
    private const HookPattern = '/^[A-Za-z0-9][A-Za-z0-9_.-]*$/';
    /** Zeitüberschreitung beim Abruf entfernter URLs in Sekunden */
    private const RemoteTimeout = 5.0;
    /** Blockgröße beim Ausliefern von Dateien */
    private const ChunkSize = 65536;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Hooks, '[]');
        $this->RegisterPropertyString(Property::Username, '');
        $this->RegisterPropertyString(Property::Password, '');
        $this->RegisterAttributeString(Attribute::TokenSecret, '');
        $this->RegisteredHooks = [];
    }

    /**
     * Übernimmt die Konfiguration älterer Versionen (Spalten Hook mit /hook/, Url, forceDL, allowGet, weakSSL).
     *
     * @param string $JSONData
     * @return string
     */
    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);
        $Data = json_decode($JSONData, true);
        $Hooks = json_decode((string) ($Data['configuration'][Property::Hooks] ?? '[]'), true);
        if (!is_array($Hooks) || (count($Hooks) === 0) || !array_key_exists('Url', $Hooks[0])) {
            return '';
        }
        $New = [];
        foreach ($Hooks as $Hook) {
            $Name = (string) $Hook['Hook'];
            if (str_starts_with($Name, self::HookPrefix)) {
                $Name = substr($Name, strlen(self::HookPrefix));
            }
            $Url = (string) $Hook['Url'];
            $IsRemote = in_array(strtolower((string) parse_url($Url, PHP_URL_SCHEME)), ['http', 'https', 'ftp'], true);
            if (!$IsRemote) {
                // Einzelne lokale Dateien beliebiger Pfade werden nicht mehr unterstützt: Eintrag deaktiviert übernehmen.
                $this->LogMessage(sprintf($this->Translate('Hook %s: Single local files are no longer supported (%s). The entry was deactivated, please change it to a folder.'), $Name, $Url), KL_WARNING);
            }
            $New[] = [
                Column::Active        => $IsRemote,
                Column::Hook          => $Name,
                Column::Type          => $IsRemote ? HookType::Url : HookType::Folder,
                Column::Root          => Root::User,
                Column::Source        => $IsRemote ? $Url : '',
                Column::Auth          => AuthMode::None,
                Column::AllowVisu     => false,
                Column::ForceDownload => (bool) ($Hook['forceDL'] ?? false),
                Column::AllowQuery    => (bool) ($Hook['allowGet'] ?? false),
                Column::NoSSLCheck    => (bool) ($Hook['weakSSL'] ?? false)
            ];
        }
        $Data['configuration'][Property::Hooks] = json_encode($New);
        // Ältere Instanzen haben keine Attribute: Symcon erwartet ein Objekt mit allen registrierten Attributen.
        $Attributes = is_array($Data['attributes'] ?? null) ? $Data['attributes'] : [];
        $Attributes[Attribute::TokenSecret] = (string) ($Attributes[Attribute::TokenSecret] ?? '');
        $Data['attributes'] = (object) $Attributes;
        $Data['configuration'] = (object) $Data['configuration'];
        return json_encode($Data);
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        // Im StandBy kommt das Geheimnis vom Master.
        if (($this->ReadAttributeString(Attribute::TokenSecret) === '') && !$this->IsReplicationStandby()) {
            $this->WriteAttributeString(Attribute::TokenSecret, bin2hex(random_bytes(32)));
        }
        $Hooks = $this->GetHooks();
        $Invalid = false;
        $Registered = [];
        foreach ($Hooks as $Hook) {
            if ($this->CheckHook($Hook, $Hooks) !== '') {
                $Invalid = true;
                continue;
            }
            if (!$Hook[Column::Active]) {
                continue;
            }
            if (($Hook[Column::Type] === HookType::Folder) && ($Hook[Column::Root] === Root::HookProxy)) {
                $this->CreateHookProxyFolder();
            }
            $this->RegisterHook($Hook[Column::Hook]);
            $Registered[] = $Hook[Column::Hook];
        }
        // Nicht mehr verwendete Hooks abmelden.
        foreach (array_diff($this->RegisteredHooks, $Registered) as $Old) {
            $this->UnregisterHook($Old);
        }
        $this->RegisteredHooks = $Registered;
        $this->SetStatus($Invalid ? Status::InvalidEntries : IS_ACTIVE);
        $this->SetSummary(sprintf($this->Translate('%d hooks'), count(array_filter($Hooks, static fn (array $Hook): bool => $Hook[Column::Active]))));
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
            if (($Element['name'] ?? '') === 'Addresses') {
                $Element['values'] = $this->GetAddressRows();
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
        switch ($Ident) {
            case Action::RenewTokens:
                if ($this->IsReplicationStandby()) {
                    echo $this->Translate('This system is in standby, the token cannot be renewed.') . PHP_EOL;
                    return;
                }
                $this->WriteAttributeString(Attribute::TokenSecret, bin2hex(random_bytes(32)));
                $this->UpdateFormField('Addresses', 'values', json_encode($this->GetAddressRows()));
                return;
            case Action::ShowAddress:
                $this->ShowAddress((string) $Value);
                return;
            case Action::UpdateEditForm:
                // Bearbeitungsmaske der Hook-Liste: nur die Felder zeigen, die zur gewählten Art und Authentifizierung gehören.
                $Data = json_decode((string) $Value, true);
                $Type = (int) ($Data['Type'] ?? HookType::Folder);
                $IsFolder = $Type === HookType::Folder;
                $this->UpdateFormField(Column::Root, 'visible', $IsFolder);
                $this->UpdateFormField(Column::Source, 'caption', $this->Translate($IsFolder ? 'Subfolder (empty = whole folder)' : 'URL (http, https or ftp)'));
                $this->UpdateFormField(Column::AllowQuery, 'visible', !$IsFolder);
                $this->UpdateFormField(Column::NoSSLCheck, 'visible', !$IsFolder);
                $this->UpdateFormField(Column::AllowVisu, 'visible', (int) ($Data['Auth'] ?? AuthMode::None) !== AuthMode::None);
                return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
    }

    //################# PROTECTED

    /**
     * Wird beim Aufruf eines registrierten Hooks ausgeführt.
     *
     * @return void
     */
    protected function ProcessHookData(): void
    {
        $Name = substr((string) $_SERVER['HOOK'], strlen(self::HookPrefix));
        $Method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $Path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $Rest = (string) substr($Path, strlen((string) $_SERVER['HOOK']));
        $Client = RequestCheck::ClientAddress($_SERVER);
        $this->SendDebug('Request', $Method . ' ' . $Path . ' from ' . $Client . ' Referer: ' . ($_SERVER['HTTP_REFERER'] ?? ''), 0);

        $Hooks = $this->GetHooks();
        $Hook = null;
        foreach ($Hooks as $Entry) {
            if ($Entry[Column::Active] && ($Entry[Column::Hook] === $Name) && ($this->CheckHook($Entry, $Hooks) === '')) {
                $Hook = $Entry;
                break;
            }
        }
        // Symcon leitet jede Adresse weiter, die mit dem Hook beginnt (auch /hook/userx für den Hook user):
        // Nach dem Namen muss der Pfad enden oder mit / weitergehen.
        if (($Hook === null) || (($Rest !== '') && ($Rest[0] !== '/'))) {
            $this->SendError(404);
            return;
        }
        if (!in_array($Method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            $this->SendError(405);
            return;
        }
        if (!$this->Authorize($Hook, $Rest, $Client)) {
            return;
        }
        if ($Hook[Column::Type] === HookType::Url) {
            $this->DeliverRemote($Hook, $Method);
            return;
        }
        $this->DeliverFile($Hook, $Rest, $Method);
    }

    //################# PRIVATE

    /**
     * Liefert die Einträge der Hook-Liste mit allen Spalten und passenden Typen.
     *
     * @return array[]
     */
    private function GetHooks(): array
    {
        $Hooks = json_decode($this->ReadPropertyString(Property::Hooks), true);
        if (!is_array($Hooks)) {
            return [];
        }
        $Result = [];
        foreach ($Hooks as $Hook) {
            $Result[] = [
                Column::Active        => (bool) ($Hook[Column::Active] ?? true),
                Column::Hook          => trim((string) ($Hook[Column::Hook] ?? '')),
                Column::Type          => (int) ($Hook[Column::Type] ?? HookType::Folder),
                Column::Root          => (int) ($Hook[Column::Root] ?? Root::User),
                Column::Source        => trim((string) ($Hook[Column::Source] ?? '')),
                Column::Auth          => (int) ($Hook[Column::Auth] ?? AuthMode::None),
                Column::AllowVisu     => (bool) ($Hook[Column::AllowVisu] ?? false),
                Column::ForceDownload => (bool) ($Hook[Column::ForceDownload] ?? false),
                Column::AllowQuery    => (bool) ($Hook[Column::AllowQuery] ?? false),
                Column::NoSSLCheck    => (bool) ($Hook[Column::NoSSLCheck] ?? false)
            ];
        }
        return $Result;
    }

    /**
     * Prüft einen Eintrag der Hook-Liste.
     *
     * @param array   $Hook  Der Eintrag.
     * @param array[] $Hooks Alle Einträge (für doppelte Namen).
     *
     * @return string Fehlertext (übersetzt) oder leer, wenn der Eintrag gültig ist.
     */
    private function CheckHook(array $Hook, array $Hooks): string
    {
        if (preg_match(self::HookPattern, $Hook[Column::Hook]) !== 1) {
            return $this->Translate('Invalid hook name');
        }
        if (count(array_filter($Hooks, static fn (array $Other): bool => strcasecmp($Other[Column::Hook], $Hook[Column::Hook]) === 0)) > 1) {
            return $this->Translate('Hook name used more than once');
        }
        if ($Hook[Column::Type] === HookType::Url) {
            $Scheme = strtolower((string) parse_url($Hook[Column::Source], PHP_URL_SCHEME));
            if (!in_array($Scheme, ['http', 'https', 'ftp'], true) || (parse_url($Hook[Column::Source], PHP_URL_HOST) === null)) {
                return $this->Translate('Invalid URL');
            }
        } else {
            if (!array_key_exists($Hook[Column::Root], Root::Folders)) {
                return $this->Translate('Invalid folder');
            }
            if (PathResolver::NormalizeSubFolder($Hook[Column::Source]) === null) {
                return $this->Translate('Invalid subfolder');
            }
        }
        if (($Hook[Column::Auth] === AuthMode::Basic) && ($this->ReadPropertyString(Property::Username) === '')) {
            return $this->Translate('Username missing for basic authentication');
        }
        return '';
    }

    /**
     * Prüft die Berechtigung und entfernt bei Token-Authentifizierung das Token aus dem Pfad.
     *
     * @param array  $Hook   Der Hook.
     * @param string $Rest   Pfad ab dem Hook, wird ggf. gekürzt.
     * @param string $Client IP-Adresse des Aufrufers.
     *
     * @return bool True, wenn die Anfrage bedient werden darf. Bei false ist die Antwort bereits gesendet.
     */
    private function Authorize(array $Hook, string &$Rest, string $Client): bool
    {
        $FromVisu = $Hook[Column::AllowVisu] && RequestCheck::IsVisuRequest($_SERVER);
        switch ($Hook[Column::Auth]) {
            case AuthMode::Token:
                $Secret = $this->ReadAttributeString(Attribute::TokenSecret);
                $Token = RequestCheck::Token($Secret, $Hook[Column::Hook]);
                $Segments = explode('/', ltrim($Rest, '/'), 2);
                // Ohne Geheimnis (StandBy vor dem ersten Abgleich) wäre das Token erratbar.
                if (($Secret !== '') && hash_equals($Token, $Segments[0])) {
                    $Rest = '/' . ($Segments[1] ?? '');
                    if (!isset($Segments[1])) {
                        // /hook/name/<token> ohne Schrägstrich: relative Links brauchen den Ordner.
                        $this->Redirect((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) . '/');
                        return false;
                    }
                    return true;
                }
                if ($FromVisu) {
                    return true;
                }
                if ($Segments[0] !== '') {
                    $this->LogAccessError($Hook, $Client, $this->Translate('wrong token'));
                }
                // Kein Hinweis, dass der Hook existiert.
                $this->SendError(404);
                return false;
            case AuthMode::Basic:
                if ($FromVisu) {
                    return true;
                }
                $User = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
                $Password = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');
                if (hash_equals($this->ReadPropertyString(Property::Username), $User) && hash_equals($this->ReadPropertyString(Property::Password), $Password)) {
                    return true;
                }
                if ($User !== '') {
                    $this->LogAccessError($Hook, $Client, $this->Translate('wrong credentials'));
                }
                header('WWW-Authenticate: Basic realm="Symcon ' . $Hook[Column::Hook] . '", charset="UTF-8"');
                $this->SendError(401);
                return false;
        }
        return true;
    }

    /**
     * Liefert eine Datei aus dem Ordner des Hooks.
     */
    private function DeliverFile(array $Hook, string $Rest, string $Method): void
    {
        if ($Rest === '') {
            // /hook/name ohne Schrägstrich: relative Links brauchen den Ordner.
            $this->Redirect((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) . '/');
            return;
        }
        $Base = $this->GetFolder($Hook);
        $Resolved = PathResolver::Resolve($Base, $Rest);
        $this->SendDebug('Resolved', $Resolved->Status . ' ' . $Resolved->File, 0);
        if ($Resolved->Status === 301) {
            $this->Redirect((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) . '/');
            return;
        }
        if ($Resolved->Status !== 200) {
            $this->SendError($Resolved->Status);
            return;
        }
        $Size = (int) filesize($Resolved->File);
        $MTime = (int) filemtime($Resolved->File);
        $ETag = '"' . dechex($MTime) . '-' . dechex($Size) . '"';
        $this->SendCommonHeaders();
        header('ETag: ' . $ETag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $MTime) . ' GMT');
        header('Cache-Control: no-cache');
        header('Accept-Ranges: bytes');
        if ($this->IsNotModified($ETag, $MTime)) {
            http_response_code(304);
            return;
        }
        $Limit = $this->GetOutputLimit();
        $Range = isset($_SERVER['HTTP_RANGE']) ? RequestCheck::ParseRange((string) $_SERVER['HTTP_RANGE'], $Size) : null;
        // HEAD bleibt erlaubt: Clients erkennen daran, dass Teilabrufe möglich sind.
        if (($Range === null) && ($Size > $Limit) && ($Method !== 'HEAD')) {
            header_remove('ETag');
            header_remove('Last-Modified');
            $this->SendTooLarge($Hook, basename($Resolved->File), $Limit);
            return;
        }
        if ($Hook[Column::ForceDownload]) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . addcslashes(basename($Resolved->File), '"\\') . '"');
        } else {
            header('Content-Type: ' . MimeType::Get($Resolved->File));
        }
        $Start = 0;
        $End = $Size - 1;
        if ($Range === false) {
            header('Content-Range: bytes */' . $Size);
            $this->SendError(416);
            return;
        }
        if (is_array($Range)) {
            [$Start, $End] = RequestCheck::LimitRange($Range, $Limit);
            http_response_code(206);
            header('Content-Range: bytes ' . $Start . '-' . $End . '/' . $Size);
        } else {
            http_response_code(200);
        }
        $Length = max(0, $End - $Start + 1);
        header('Content-Length: ' . $Length);
        if (($Method === 'HEAD') || ($Length === 0)) {
            return;
        }
        // @symcon Lesender Zugriff auf lokale Dateien: Das Modul ersetzt den früheren user-Ordner des WebServers und
        // liefert die Dateien aus, die der Nutzer dafür in <Datenverzeichnis>/user bzw. <Datenverzeichnis>/HookProxy
        // ablegt. Andere Ordner sind nicht wählbar, PathResolver::Resolve verhindert das Verlassen des Ordners
        // (.., Symlinks) und liefert keine versteckten Dateien. Es werden keine Dateien geschrieben oder gelöscht.
        $Handle = fopen($Resolved->File, 'rb');
        if ($Handle === false) {
            return;
        }
        fseek($Handle, $Start);
        $Remaining = $Length;
        while (($Remaining > 0) && !feof($Handle)) {
            $Chunk = fread($Handle, min(self::ChunkSize, $Remaining));
            if (($Chunk === false) || ($Chunk === '')) {
                break;
            }
            echo $Chunk;
            $Remaining -= strlen($Chunk);
        }
        fclose($Handle);
    }

    /**
     * Ruft die entfernte URL des Hooks ab und reicht die Antwort durch.
     */
    private function DeliverRemote(array $Hook, string $Method): void
    {
        $Url = $Hook[Column::Source];
        if ($Hook[Column::AllowQuery] && (count($_GET) > 0)) {
            $Url = $this->MergeQuery($Url, $_GET);
        }
        $this->SendDebug('Remote', preg_replace('#//[^/@]*@#', '//***@', $Url), 0);
        $Options = [
            'http' => [
                'method'           => $Method,
                'ignore_errors'    => true,
                'protocol_version' => 1.1,
                'timeout'          => self::RemoteTimeout,
                'header'           => ['Connection: close']
            ],
            'ftp' => [
                'ignore_errors' => true
            ]
        ];
        if ($Hook[Column::NoSSLCheck]) {
            $Options['ssl'] = ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true];
        }
        // @symcon Kein Zugriff auf lokale Dateien: CheckHook lässt nur URLs mit http, https oder ftp zu.
        $Handle = @fopen($Url, 'rb', false, stream_context_create($Options));
        if ($Handle === false) {
            $this->SendDebug('Remote', 'Source not reachable', 0);
            $this->SendError(502);
            return;
        }
        // Antwort-Header: $http_response_header ist ab PHP 8.5 veraltet, darum die Metadaten des Streams.
        $Headers = stream_get_meta_data($Handle)['wrapper_data'] ?? [];
        $Headers = is_array($Headers) ? $Headers : [];
        // Vor dem Senden lesen: Ob die Antwort zu groß ist, steht erst danach fest (Content-Length fehlt oft).
        $Limit = $this->GetOutputLimit();
        $Body = ($Method === 'HEAD') ? '' : (string) stream_get_contents($Handle, $Limit + 1);
        fclose($Handle);
        if (strlen($Body) > $Limit) {
            $this->SendTooLarge($Hook, basename((string) parse_url($Url, PHP_URL_PATH)), $Limit);
            return;
        }
        $this->SendCommonHeaders();
        header('Cache-Control: no-cache');
        $Status = 200;
        foreach ($Headers as $Line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $Line, $Match) === 1) {
                $Status = (int) $Match[1];
            }
        }
        http_response_code($Status);
        if ($Hook[Column::ForceDownload]) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . addcslashes(basename((string) parse_url($Url, PHP_URL_PATH)), '"\\') . '"');
        } else {
            foreach ($Headers as $Line) {
                if (stripos((string) $Line, 'Content-Type:') === 0) {
                    header((string) $Line);
                }
            }
        }
        echo $Body;
    }

    /**
     * Größte Ausgabe eines WebHooks in Byte. Längere Ausgaben ersetzt Symcon durch eine Fehlermeldung und antwortet
     * trotzdem mit HTTP 200 (live geprüft), deshalb darf das Modul sie nicht erst senden.
     */
    private function GetOutputLimit(): int
    {
        try {
            $Limit = (int) @IPS_GetOption('ScriptOutputBufferLimit');
        } catch (\Throwable) {
            // Die Funktion ist nur für den internen Gebrauch und kann fehlen.
            $Limit = 0;
        }
        return ($Limit > 0) ? $Limit : RequestCheck::DefaultOutputLimit;
    }

    /**
     * Meldet im Log und dem Aufrufer, dass die Antwort zu groß ist.
     *
     * @param string $Name Dateiname ohne Pfad
     */
    private function SendTooLarge(array $Hook, string $Name, int $Limit): void
    {
        $this->LogMessage(sprintf($this->Translate('Hook %s: %s was not delivered, it is larger than %d bytes (special switch ScriptOutputBufferLimit)'), $Hook[Column::Hook], $Name, $Limit), KL_WARNING);
        $this->SendError(500, sprintf($this->Translate('The file is larger than %d bytes and cannot be delivered in one piece.'), $Limit));
    }

    /**
     * Ergänzt bzw. überschreibt die Query der URL mit den Parametern der Anfrage.
     */
    private function MergeQuery(string $Url, array $Get): string
    {
        $Parts = parse_url($Url);
        $Query = [];
        parse_str($Parts['query'] ?? '', $Query);
        $Query = array_merge($Query, $Get);
        $Base = strtok($Url, '?#');
        $Fragment = isset($Parts['fragment']) ? '#' . $Parts['fragment'] : '';
        return $Base . '?' . http_build_query($Query) . $Fragment;
    }

    /**
     * Liefert den absoluten Ordner eines Folder-Hooks.
     */
    private function GetFolder(array $Hook): string
    {
        $Folder = rtrim(IPS_GetKernelDir(), '/\\') . DIRECTORY_SEPARATOR . Root::Folders[$Hook[Column::Root]];
        $Sub = (string) PathResolver::NormalizeSubFolder($Hook[Column::Source]);
        return ($Sub === '') ? $Folder : $Folder . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $Sub);
    }

    /**
     * Legt den Ordner HookProxy im Datenverzeichnis an, wenn er fehlt.
     */
    private function CreateHookProxyFolder(): void
    {
        // @symcon Legt einmalig den leeren Ordner <Datenverzeichnis>/HookProxy an, in dem der Nutzer seine Dateien
        // ablegt, und nur, wenn er diesen Ordner in einem Hook gewählt hat. Das Modul schreibt selbst nichts hinein.
        $Folder = rtrim(IPS_GetKernelDir(), '/\\') . DIRECTORY_SEPARATOR . Root::Folders[Root::HookProxy];
        if (!is_dir($Folder) && !@mkdir($Folder, 0775) && !is_dir($Folder)) {
            echo sprintf($this->Translate('Folder %s could not be created'), $Folder) . PHP_EOL;
        }
    }

    /**
     * Zeilen der Adressliste im Formular.
     */
    private function GetAddressRows(): array
    {
        $Hooks = $this->GetHooks();
        $Secret = $this->ReadAttributeString(Attribute::TokenSecret);
        $Rows = [];
        foreach ($Hooks as $Hook) {
            $Error = $this->CheckHook($Hook, $Hooks);
            $Address = self::HookPrefix . $Hook[Column::Hook] . (($Hook[Column::Type] === HookType::Folder) ? '/' : '');
            if (($Hook[Column::Auth] === AuthMode::Token) && ($Secret !== '')) {
                $Address = self::HookPrefix . $Hook[Column::Hook] . '/' . RequestCheck::Token($Secret, $Hook[Column::Hook]) . '/';
            }
            $Note = $Error;
            if (($Note === '') && !$Hook[Column::Active]) {
                $Note = $this->Translate('inactive');
            }
            if (($Note === '') && ($Hook[Column::Type] === HookType::Folder) && !is_dir($this->GetFolder($Hook))) {
                $Note = $this->Translate('Folder does not exist');
            }
            $Rows[] = [
                'Hook'      => $Hook[Column::Hook],
                'Address'   => ($Error === '') ? $Address : '',
                'Note'      => $Note,
                'rowColor'  => ($Error !== '') ? '#FFC0C0' : ''
            ];
        }
        return $Rows;
    }

    /**
     * Öffnet das Popup mit Token, relativer Adresse und Links eines Hooks.
     *
     * @param string $Name Name des Hooks.
     */
    private function ShowAddress(string $Name): void
    {
        $Hooks = $this->GetHooks();
        $Hook = null;
        foreach ($Hooks as $Entry) {
            if (($Entry[Column::Hook] === $Name) && ($this->CheckHook($Entry, $Hooks) === '')) {
                $Hook = $Entry;
                break;
            }
        }
        if ($Hook === null) {
            return;
        }
        $Token = ($Hook[Column::Auth] === AuthMode::Token) ? RequestCheck::Token($this->ReadAttributeString(Attribute::TokenSecret), $Name) : '';
        $Path = self::HookPrefix . $Name . (($Token === '') ? '' : '/' . $Token) . (($Hook[Column::Type] === HookType::Folder) ? '/' : '');
        $Links = [];
        foreach ($this->GetServerAddresses() as $Base) {
            $Links[] = $Base . $Path;
        }
        $this->UpdateFormField('PopupToken', 'value', $Token);
        $this->UpdateFormField('PopupToken', 'visible', $Token !== '');
        $this->UpdateFormField('PopupPath', 'value', $Path);
        $this->UpdateFormField('PopupLinks', 'caption', $this->Translate('Open in browser:') . "\n" . implode("\n", $Links));
        $this->UpdateFormField('AddressPopup', 'visible', true);
    }

    /**
     * Mögliche Adressen des Servers für die Links im Popup: lokale IPv4-Adressen (Port 3777) und Symcon Connect.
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

    /**
     * Prüft If-None-Match und If-Modified-Since.
     */
    private function IsNotModified(string $ETag, int $MTime): bool
    {
        if (isset($_SERVER['HTTP_IF_NONE_MATCH'])) {
            return in_array($ETag, array_map('trim', explode(',', (string) $_SERVER['HTTP_IF_NONE_MATCH'])), true);
        }
        if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])) {
            $Since = strtotime((string) $_SERVER['HTTP_IF_MODIFIED_SINCE']);
            return ($Since !== false) && ($MTime <= $Since);
        }
        return false;
    }

    /**
     * Schreibt einen abgewiesenen Zugriff ins Log.
     */
    private function LogAccessError(array $Hook, string $Client, string $Reason): void
    {
        $this->SendDebug('Access denied', $Client . ': ' . $Reason, 0);
        $this->LogMessage(sprintf($this->Translate('Hook %s: Access from %s denied (%s)'), $Hook[Column::Hook], $Client, $Reason), KL_WARNING);
    }

    /**
     * Sendet eine Weiterleitung (301) auf die angegebene Adresse samt Query.
     */
    private function Redirect(string $Path): void
    {
        $Query = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $this->SendCommonHeaders();
        http_response_code(301);
        header('Location: ' . $Path . (($Query === '') ? '' : '?' . $Query));
    }

    /**
     * Sendet eine Fehlerseite.
     *
     * @param string $Reason Grund, wenn der Aufrufer ihn erfahren soll (übersetzt)
     */
    private function SendError(int $Code, string $Reason = ''): void
    {
        $Texts = [400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 416 => 'Range Not Satisfiable', 500 => 'Internal Server Error', 502 => 'Bad Gateway'];
        $this->SendCommonHeaders();
        http_response_code($Code);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $Code . ' ' . ($Texts[$Code] ?? 'Error') . (($Reason === '') ? '' : "\n" . $Reason);
    }

    /**
     * Header, die jede Antwort erhält.
     */
    private function SendCommonHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
    }
}
