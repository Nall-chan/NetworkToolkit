<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/Presence.php';

eval('declare(strict_types=1);namespace NetworkPresence {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace NetworkPresence {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace NetworkPresence {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ReplicationHelper.php') . '}');

use NetworkToolkit\Presence\Attribute;
use NetworkToolkit\Presence\Evaluate;
use NetworkToolkit\Presence\Property;
use NetworkToolkit\Presence\Rule;
use NetworkToolkit\Presence\Signal;
use NetworkToolkit\Presence\SourceColumn;
use NetworkToolkit\Presence\Status;
use NetworkToolkit\Presence\Timer;
use NetworkToolkit\Presence\Variable;

/**
 * Network Presence: Anwesenheit eines Geräts aus mehreren Quellen (beobachtete Variablen anderer Instanzen,
 * z.B. DHCP Sniffer, Wake On LAN, Syslog Device, SNMP Trap Device, und eingebauter Ping).
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       5.12
 *
 * @property int[] $Watched Beobachtete Variablen
 * @property bool $Leaving Karenzzeit nach einem "geht"-Signal läuft
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class NetworkPresence extends IPSModuleStrict
{
    use \NetworkPresence\BufferHelper;
    use \NetworkPresence\DebugHelper;
    use \NetworkPresence\ReplicationStandby;

    /** Wartezeit auf die Antwort eines Pings in Millisekunden */
    private const PingTimeout = 1000;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Sources, '[]');
        $this->RegisterPropertyString(Property::PingHost, '');
        $this->RegisterPropertyInteger(Property::PingInterval, 60);
        $this->RegisterPropertyInteger(Property::AbsentTimeout, 15);
        $this->RegisterPropertyInteger(Property::GoDelay, 60);
        $this->RegisterAttributeInteger(Attribute::LastSeen, 0);
        $this->RegisterTimer(Timer::Ping, 0, 'IPS_RequestAction($_IPS["TARGET"], "' . Timer::Ping . '", true);');
        $this->RegisterTimer(Timer::Absent, 0, 'IPS_RequestAction($_IPS["TARGET"], "' . Timer::Absent . '", true);');
        $this->Watched = [];
        $this->Leaving = false;
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        parent::ApplyChanges();

        // Im StandBy kommen Variablen und Zeitpunkte vom Master.
        if ($this->IsReplicationStandby()) {
            $this->SetStatus(Status::Standby);
            return;
        }

        $this->MaintainVariable(Variable::Present, $this->Translate('Present'), VARIABLETYPE_BOOLEAN, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => 'house-user',
            'OPTIONS'      => json_encode([
                ['Value' => false, 'Caption' => $this->Translate('Absent'), 'IconValue' => '', 'IconActive' => false, 'ColorActive' => true, 'ColorValue' => 0x9E9E9E],
                ['Value' => true, 'Caption' => $this->Translate('Present'), 'IconValue' => '', 'IconActive' => false, 'ColorActive' => true, 'ColorValue' => 0x4CAF50]
            ])
        ], 1, true);
        $this->MaintainVariable(Variable::LastSeen, $this->Translate('Last seen'), VARIABLETYPE_INTEGER, [
            'PRESENTATION'    => VARIABLE_PRESENTATION_DATE_TIME,
            'DATE'            => 1,
            'MONTH_TEXT'      => false,
            'DAY_OF_THE_WEEK' => false,
            'TIME'            => 2
        ], 2, true);
        $this->MaintainVariable(Variable::LastSource, $this->Translate('Last source'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
        ], 3, true);

        // Beobachtete Variablen neu eintragen.
        foreach ($this->Watched as $VariableID) {
            $this->UnregisterMessage($VariableID, VM_UPDATE);
            $this->UnregisterReference($VariableID);
        }
        $Watched = [];
        $Valid = true;
        foreach ($this->GetSources() as $Source) {
            if (($Source[SourceColumn::Rule] === Rule::Text) && ((Evaluate::Pattern($Source[SourceColumn::ComePattern]) === false) || (Evaluate::Pattern($Source[SourceColumn::GoPattern]) === false))) {
                $Valid = false;
            }
            $VariableID = $Source[SourceColumn::VariableID];
            if (IPS_VariableExists($VariableID) && !in_array($VariableID, $Watched, true)) {
                $this->RegisterMessage($VariableID, VM_UPDATE);
                $this->RegisterReference($VariableID);
                $Watched[] = $VariableID;
            }
        }
        $this->Watched = $Watched;

        $Host = trim($this->ReadPropertyString(Property::PingHost));
        $Interval = $this->ReadPropertyInteger(Property::PingInterval);
        $this->SetTimerInterval(Timer::Ping, (($Host !== '') && ($Interval > 0)) ? $Interval * 1000 : 0);
        $this->SetSummary(sprintf($this->Translate('%d sources'), count($Watched) + (($Host !== '') ? 1 : 0)));

        $this->Leaving = false;
        // Laufende Abwesenheitsfrist nach Neustart oder Änderung fortsetzen.
        if ($this->GetValue(Variable::Present)) {
            $this->StartAbsentTimer($this->ReadPropertyInteger(Property::AbsentTimeout) * 60 - (time() - $this->ReadAttributeInteger(Attribute::LastSeen)));
        } else {
            $this->SetTimerInterval(Timer::Absent, 0);
        }
        $this->SetStatus($Valid ? IS_ACTIVE : Status::InvalidPattern);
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
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
            return;
        }
        if (($Message !== VM_UPDATE) || $this->IsReplicationStandby()) {
            return;
        }
        foreach ($this->GetSources() as $Source) {
            if ($Source[SourceColumn::VariableID] !== $SenderID) {
                continue;
            }
            $Signal = Evaluate::Signal($Source[SourceColumn::Rule], $Data[0], IPS_GetVariablePresentation($SenderID), $Source[SourceColumn::ComePattern], $Source[SourceColumn::GoPattern]);
            $Name = $this->GetSourceName($SenderID);
            $this->SendDebug('Source', $Name . ': ' . json_encode($Data[0]) . ' → ' . ['none', 'come', 'go'][$Signal], 0);
            if ($Signal === Signal::Come) {
                $this->Seen($Name);
            } elseif ($Signal === Signal::Go) {
                $this->Gone($Name);
            }
            // Eine Variable mehrfach in der Liste: das erste "kommt" bzw. "geht" zählt.
            if ($Signal !== Signal::None) {
                return;
            }
        }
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
            case Timer::Ping:
                $Host = trim($this->ReadPropertyString(Property::PingHost));
                if (($Host !== '') && Sys_Ping($Host, self::PingTimeout)) {
                    $this->Seen('Ping ' . $Host);
                }
                return;
            case Timer::Absent:
                $this->SetTimerInterval(Timer::Absent, 0);
                $this->Leaving = false;
                if ($this->GetValue(Variable::Present)) {
                    $this->SendDebug('Absent', 'timeout', 0);
                    $this->SetValue(Variable::Present, false);
                }
                return;
        }
        echo sprintf($this->Translate('Invalid Ident: %s'), $Ident) . PHP_EOL;
    }

    //################# PRIVATE

    /**
     * Lebenszeichen: anwesend, Frist bis "abwesend" neu starten.
     */
    private function Seen(string $Source): void
    {
        $Now = time();
        $this->Leaving = false;
        $this->WriteAttributeInteger(Attribute::LastSeen, $Now);
        $this->SetValue(Variable::LastSeen, $Now);
        $this->SetValue(Variable::LastSource, $Source);
        if (!$this->GetValue(Variable::Present)) {
            $this->SendDebug('Present', $Source, 0);
            $this->SetValue(Variable::Present, true);
        }
        $this->StartAbsentTimer($this->ReadPropertyInteger(Property::AbsentTimeout) * 60);
    }

    /**
     * Ausdrückliche Abmeldung: abwesend nach der Karenzzeit, außer es kommt vorher ein Lebenszeichen.
     */
    private function Gone(string $Source): void
    {
        if (!$this->GetValue(Variable::Present)) {
            return;
        }
        // Zyklisch wiederholtes "geht" (z.B. bei jeder Abfrage) darf die laufende Karenzzeit nicht neu starten.
        if ($this->Leaving) {
            return;
        }
        $this->Leaving = true;
        $this->SendDebug('Leaving', $Source, 0);
        $this->SetValue(Variable::LastSource, $Source);
        $this->SetTimerInterval(Timer::Absent, max(1, $this->ReadPropertyInteger(Property::GoDelay)) * 1000);
    }

    /**
     * Startet die Frist bis "abwesend" (Sekunden, 0 bei abgeschalteter Frist = kein Timer).
     */
    private function StartAbsentTimer(int $Seconds): void
    {
        if ($this->ReadPropertyInteger(Property::AbsentTimeout) <= 0) {
            $this->SetTimerInterval(Timer::Absent, 0);
            return;
        }
        $this->SetTimerInterval(Timer::Absent, max(1, $Seconds) * 1000);
    }

    /**
     * Anzeigename einer Quelle: Instanz und Variable.
     */
    private function GetSourceName(int $VariableID): string
    {
        $Parent = IPS_GetParent($VariableID);
        return (($Parent > 0) ? IPS_GetName($Parent) . ' / ' : '') . IPS_GetName($VariableID);
    }

    /**
     * Zeilen der Quellenliste mit festen Typen.
     */
    private function GetSources(): array
    {
        $Rows = json_decode($this->ReadPropertyString(Property::Sources), true);
        if (!is_array($Rows)) {
            return [];
        }
        return array_map(fn ($Row) => [
            SourceColumn::VariableID  => (int) ($Row[SourceColumn::VariableID] ?? 1),
            SourceColumn::Rule        => (int) ($Row[SourceColumn::Rule] ?? Rule::Update),
            SourceColumn::ComePattern => (string) ($Row[SourceColumn::ComePattern] ?? ''),
            SourceColumn::GoPattern   => (string) ($Row[SourceColumn::GoPattern] ?? '')
        ], $Rows);
    }
}
