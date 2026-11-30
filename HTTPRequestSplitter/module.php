<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/WebHookReceiver.php';

eval('declare(strict_types=1);namespace HTTPRequestSplitter {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\WebHookReceiver\GUID;
use NetworkToolkit\WebHookReceiver\Payload;
use NetworkToolkit\WebHookReceiver\Request;
use NetworkToolkit\WebHookReceiver\RequestMatch;

/**
 * HTTP Request Splitter: gibt nur Anfragen mit passendem Pfad und/oder Query-Parameter an seine Kinder weiter.
 * Funktioniert unter dem HTTP Server, dem WebHook Receiver und einem anderen HTTP Request Splitter.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class HTTPRequestSplitter extends IPSModuleStrict
{
    use \HTTPRequestSplitter\DebugHelper;

    /** Eigenschaften */
    private const PropertyPath = 'Path';
    private const PropertySubPaths = 'SubPaths';
    private const PropertyStripPath = 'StripPath';
    private const PropertyQueryName = 'QueryName';
    private const PropertyQueryValue = 'QueryValue';
    private const PropertyPayload = 'Payload';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(self::PropertyPath, '');
        $this->RegisterPropertyBoolean(self::PropertySubPaths, true);
        $this->RegisterPropertyBoolean(self::PropertyStripPath, false);
        $this->RegisterPropertyString(self::PropertyQueryName, '');
        $this->RegisterPropertyString(self::PropertyQueryValue, '');
        $this->RegisterPropertyInteger(self::PropertyPayload, Payload::Auto);
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $Path = trim($this->ReadPropertyString(self::PropertyPath));
        $Summary = ($Path === '') ? '' : RequestMatch::NormalizePath($Path) . ($this->ReadPropertyBoolean(self::PropertySubPaths) ? '/…' : '');
        $Name = trim($this->ReadPropertyString(self::PropertyQueryName));
        if ($Name !== '') {
            $Value = $this->ReadPropertyString(self::PropertyQueryValue);
            $Summary .= '?' . $Name . (($Value !== '') ? '=' . $Value : '');
        }
        $this->SetSummary($Summary);
        $this->SetStatus(IS_ACTIVE);
    }

    /**
     * Anfrage vom übergeordneten Empfänger: bei passendem Pfad und Parameter an die Kinder weitergeben.
     *
     * @param string $JSONString
     * @return string Antwort eines Kindes (wird an den Aufrufer gesendet) oder leer
     */
    public function ReceiveData(string $JSONString): string
    {
        $Request = Request::FromDataFlow(json_decode($JSONString, true));
        $Rest = RequestMatch::Path($Request['Path'], $this->ReadPropertyString(self::PropertyPath), $this->ReadPropertyBoolean(self::PropertySubPaths));
        if (($Rest === null) || !RequestMatch::Query($Request['Query'], trim($this->ReadPropertyString(self::PropertyQueryName)), $this->ReadPropertyString(self::PropertyQueryValue))) {
            return '';
        }
        if ($this->ReadPropertyBoolean(self::PropertyStripPath)) {
            $Request['Path'] = $Rest;
        }
        $this->SendDebug('Match', $Request['Method'] . ' ' . $Request['Path'], 0);
        $Results = array_merge(
            $this->SendDataToChildren(json_encode([
                'DataID' => GUID::SimpleReceive,
                'Buffer' => bin2hex(Payload::Build($this->ReadPropertyInteger(self::PropertyPayload), $Request))
            ])),
            $this->SendDataToChildren(json_encode(Request::ToDataFlow($Request)))
        );
        foreach ($Results as $Result) {
            if (is_string($Result) && ($Result !== '')) {
                return $Result;
            }
        }
        return '';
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
}
