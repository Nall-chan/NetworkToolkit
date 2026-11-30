<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/SNMPConstants.php';

eval('declare(strict_types=1);namespace SNMPTrapDevice {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

use NetworkToolkit\SNMPTrap\ActionColumn;
use NetworkToolkit\SNMPTrap\DeviceProperty;
use NetworkToolkit\SNMPTrap\DeviceVariable;
use NetworkToolkit\SNMPTrap\Field;
use NetworkToolkit\SNMPTrap\ReceiveFilter;

/**
 * SNMP Trap Device: wertet die Traps eines Absenders aus, setzt Statusvariablen,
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
class SNMPTrapDevice extends IPSModuleStrict
{
    use \SNMPTrapDevice\DebugHelper;

    /** Präfix der Daten in den Parametern der Aktionen (im Skript als $_IPS['SNMP_…']) */
    public const ActionPrefix = 'SNMP_';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(DeviceProperty::Host, '');
        $this->RegisterPropertyString(DeviceProperty::TrapOID, '');
        $this->RegisterPropertyInteger(DeviceProperty::LogType, -1);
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

        $this->MaintainVariable(DeviceVariable::TrapOID, $this->Translate('Last trap'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => 'bell'
        ], 1, true);
        $this->MaintainVariable(DeviceVariable::Variables, $this->Translate('Variables of last trap'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'MULTILINE'    => true
        ], 2, true);
        $this->MaintainVariable(DeviceVariable::Timestamp, $this->Translate('Time of last trap'), VARIABLETYPE_INTEGER, [
            'PRESENTATION'    => VARIABLE_PRESENTATION_DATE_TIME,
            'DATE'            => 1,
            'MONTH_TEXT'      => false,
            'DAY_OF_THE_WEEK' => false,
            'TIME'            => 2
        ], 3, true);

        $Host = trim($this->ReadPropertyString(DeviceProperty::Host));
        $TrapOID = trim($this->ReadPropertyString(DeviceProperty::TrapOID), ". \t");
        $this->SetSummary((($Host !== '') ? $Host : $this->Translate('all senders')) . (($TrapOID !== '') ? ' ' . $TrapOID : ''));
        $this->SetReceiveDataFilter(ReceiveFilter::Build($Host, $TrapOID));
        $this->SetStatus(IS_ACTIVE);
    }

    /**
     * Wertet einen Trap vom SNMP Trap Server aus.
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Lines = [];
        foreach ($Data['Variables'] ?? [] as $Variable) {
            $Lines[] = $Variable['OID'] . ' = ' . $Variable['Value'];
        }
        $this->SendDebug('Trap', $Data[Field::Host] . ' ' . $Data[Field::TrapOID], 0);
        $this->SetValue(DeviceVariable::TrapOID, (string) $Data[Field::TrapOID]);
        $this->SetValue(DeviceVariable::Variables, implode("\n", $Lines));
        $this->SetValue(DeviceVariable::Timestamp, time());
        $LogType = $this->ReadPropertyInteger(DeviceProperty::LogType);
        if ($LogType >= 0) {
            $this->LogMessage($Data[Field::Host] . ' ' . $Data[Field::TrapOID] . ((count($Lines) > 0) ? ': ' . implode(', ', $Lines) : ''), $LogType);
        }
        $this->RunActions($Data);
        return '';
    }

    //################# PRIVATE

    /**
     * Führt die aktiven Aktionen aus. Der Trap steht in den Parametern als SNMP_HOST, SNMP_TRAPOID usw.
     */
    private function RunActions(array $Data): void
    {
        $Actions = json_decode($this->ReadPropertyString(DeviceProperty::Actions), true);
        if (!is_array($Actions) || (count($Actions) === 0)) {
            return;
        }
        $Parameters = [
            self::ActionPrefix . 'HOST'          => $Data[Field::Host],
            self::ActionPrefix . 'VERSION'       => $Data['Version'],
            self::ActionPrefix . 'USER'          => $Data['User'],
            self::ActionPrefix . 'TRAPOID'       => $Data[Field::TrapOID],
            self::ActionPrefix . 'UPTIME'        => $Data['Uptime'],
            self::ActionPrefix . 'ENTERPRISE'    => $Data['Enterprise'],
            self::ActionPrefix . 'VARIABLES'     => json_encode($Data['Variables'] ?? [])
        ];
        foreach ($Actions as $Row) {
            if (!($Row[ActionColumn::Active] ?? false)) {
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
}
