<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/SyslogConstants.php';
require_once dirname(__DIR__) . '/libs/Syslog.php';

eval('declare(strict_types=1);namespace SyslogDevice {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\Syslog\ActionColumn;
use NetworkToolkit\Syslog\DeviceProperty;
use NetworkToolkit\Syslog\DeviceVariable;
use NetworkToolkit\Syslog\Field;
use NetworkToolkit\Syslog\GUID;
use NetworkToolkit\Syslog\ReceiveFilter;
use NetworkToolkit\Syslog\Severity;
use NetworkToolkit\Syslog\Status;

/**
 * Syslog Device: wertet die Meldungen eines Absenders aus, setzt Statusvariablen,
 * schreibt ins Meldungsprotokoll und führt Aktionen aus.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.1
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class SyslogDevice extends IPSModuleStrict
{
    use \SyslogDevice\DebugHelper;

    /** Präfix der Meldungsdaten in den Parametern der Aktionen (im Skript als $_IPS['SYSLOG_…']) */
    public const ActionPrefix = 'SYSLOG_';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(DeviceProperty::Host, '');
        $this->RegisterPropertyInteger(DeviceProperty::MaxSeverity, Severity::Debug);
        $this->RegisterPropertyString(DeviceProperty::Filter, '');
        $this->RegisterPropertyInteger(DeviceProperty::LogSeverity, -1);
        $this->RegisterPropertyString(DeviceProperty::Actions, '[]');
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->MaintainVariable(DeviceVariable::Message, $this->Translate('Last message'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => 'message'
        ], 1, true);
        // Reine Anzeige: Wertanzeige mit einem Intervall je Schweregrad (Aufzählung setzt eine Aktion voraus).
        $Intervals = [];
        foreach (Severity::Names as $Value => $Name) {
            $Intervals[] = [
                'IntervalMinValue'   => $Value,
                'IntervalMaxValue'   => $Value,
                'ConstantActive'     => true,
                'ConstantValue'      => $this->Translate($Name),
                'ColorActive'        => true,
                'ColorValue'         => Severity::Colors[$Value],
                'ContentColorActive' => false,
                'ContentColorValue'  => -1,
                'ConversionFactor'   => 1,
                'DigitsActive'       => false,
                'DigitsValue'        => 0,
                'IconActive'         => false,
                'IconValue'          => '',
                'PrefixActive'       => false,
                'PrefixValue'        => '',
                'SuffixActive'       => false,
                'SuffixValue'        => ''
            ];
        }
        $this->MaintainVariable(DeviceVariable::Severity, $this->Translate('Severity'), VARIABLETYPE_INTEGER, [
            'PRESENTATION'     => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'             => 'circle-exclamation',
            'DIGITS'           => 0,
            'INTERVALS_ACTIVE' => true,
            'INTERVALS'        => json_encode($Intervals)
        ], 2, true);
        $this->MaintainVariable(DeviceVariable::AppName, $this->Translate('Program'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
        ], 3, true);
        $this->MaintainVariable(DeviceVariable::Timestamp, $this->Translate('Time of last message'), VARIABLETYPE_INTEGER, [
            'PRESENTATION'    => VARIABLE_PRESENTATION_DATE_TIME,
            'DATE'            => 1,
            'MONTH_TEXT'      => false,
            'DAY_OF_THE_WEEK' => false,
            'TIME'            => 2
        ], 4, true);

        $Host = trim($this->ReadPropertyString(DeviceProperty::Host));
        $this->SetSummary(($Host !== '') ? $Host : $this->Translate('all senders'));
        $this->SetReceiveDataFilter(ReceiveFilter::Build($Host, $this->ReadPropertyInteger(DeviceProperty::MaxSeverity)));

        if ($this->GetFilterPattern() === false) {
            $this->SetStatus(Status::InvalidFilter);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
    }

    /**
     * Wertet eine Meldung vom Syslog Server aus.
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Severity = (int) $Data[Field::Severity];
        if ($Severity > $this->ReadPropertyInteger(DeviceProperty::MaxSeverity)) {
            return '';
        }
        $Pattern = $this->GetFilterPattern();
        if (($Pattern === false) || (($Pattern !== '') && !preg_match($Pattern, (string) $Data[Field::Message]))) {
            return '';
        }
        $this->SendDebug('Message', $Data[Field::Raw], 0);
        $this->SetValue(DeviceVariable::Message, (string) $Data[Field::Message]);
        $this->SetValue(DeviceVariable::Severity, $Severity);
        $this->SetValue(DeviceVariable::AppName, (string) $Data[Field::AppName]);
        $this->SetValue(DeviceVariable::Timestamp, (int) $Data[Field::Timestamp]);
        $this->WriteLog($Data, $Severity);
        $this->RunActions($Data, $Severity);
        return '';
    }

    //################# PRIVATE

    /**
     * Schreibt die Meldung ins Meldungsprotokoll, wenn der Schweregrad die eingestellte Grenze erreicht.
     */
    private function WriteLog(array $Data, int $Severity): void
    {
        if ($Severity > $this->ReadPropertyInteger(DeviceProperty::LogSeverity)) {
            return;
        }
        $Sender = ($Data[Field::HostName] !== '') ? $Data[Field::HostName] : $Data[Field::Host];
        $Text = $Sender . ' ' . (($Data[Field::AppName] !== '') ? $Data[Field::AppName] . ': ' : '') . $Data[Field::Message];
        $this->LogMessage($Text, match (true) {
            $Severity <= Severity::Error    => KL_ERROR,
            $Severity === Severity::Warning => KL_WARNING,
            $Severity === Severity::Notice  => KL_NOTIFY,
            default                         => KL_MESSAGE
        });
    }

    /**
     * Führt die aktiven Aktionen aus, deren Schweregrad-Grenze die Meldung erreicht.
     * Die Meldung steht in den Parametern als SYSLOG_HOST, SYSLOG_MESSAGE usw.
     */
    private function RunActions(array $Data, int $Severity): void
    {
        $Actions = json_decode($this->ReadPropertyString(DeviceProperty::Actions), true);
        if (!is_array($Actions)) {
            return;
        }
        $Parameters = [];
        foreach ([Field::Host, Field::HostName, Field::Facility, Field::Severity, Field::Timestamp, Field::AppName, Field::ProcID, Field::MsgID, Field::Message] as $Name) {
            $Parameters[self::ActionPrefix . strtoupper($Name)] = $Data[$Name];
        }
        foreach ($Actions as $Row) {
            if (!($Row[ActionColumn::Active] ?? false) || ($Severity > (int) ($Row[ActionColumn::MaxSeverity] ?? Severity::Debug))) {
                continue;
            }
            $Action = $Row[ActionColumn::Action] ?? [];
            if (is_string($Action)) {
                $Action = json_decode($Action, true);
            }
            if (!is_array($Action) || !isset($Action['actionID'])) {
                continue;
            }
            $this->SendDebug('Action', (string) ($Row[ActionColumn::Description] ?? $Action['actionID']), 0);
            IPS_RunAction($Action['actionID'], array_merge($Action['parameters'] ?? [], $Parameters));
        }
    }

    /**
     * Regulärer Ausdruck des Filters.
     *
     * @return string|false Leer ohne Filter, false bei ungültigem Ausdruck
     */
    private function GetFilterPattern(): string|false
    {
        $Filter = $this->ReadPropertyString(DeviceProperty::Filter);
        if ($Filter === '') {
            return '';
        }
        $Pattern = '/' . str_replace('/', '\/', $Filter) . '/iu';
        return (@preg_match($Pattern, '') === false) ? false : $Pattern;
    }
}
