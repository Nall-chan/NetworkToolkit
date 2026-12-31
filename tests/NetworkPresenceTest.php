<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/Presence.php';

use NetworkToolkit\Presence\Evaluate;
use NetworkToolkit\Presence\Rule;
use NetworkToolkit\Presence\Signal;
use PHPUnit\Framework\TestCase;

/**
 * Tests von Network Presence: Bewertung der Quellen und Ablauf Kommen/Gehen (Stubs, VM_UPDATE direkt zugestellt).
 */
class NetworkPresenceTest extends TestCase
{
    private const ModuleID = '{04BC5422-374A-4569-9443-4298E922E802}';

    private int $Presence;
    private int $Event;
    private int $State;
    private int $Text;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
        $this->Event = IPS_CreateVariable(VARIABLETYPE_BOOLEAN);
        $this->State = IPS_CreateVariable(VARIABLETYPE_BOOLEAN);
        $this->Text = IPS_CreateVariable(VARIABLETYPE_STRING);
        $this->Presence = IPS_CreateInstance(self::ModuleID);
        $this->Configure(['Sources' => json_encode([
            ['VariableID' => $this->Event, 'Rule' => Rule::Update, 'ComePattern' => '', 'GoPattern' => ''],
            ['VariableID' => $this->State, 'Rule' => Rule::Value, 'ComePattern' => '', 'GoPattern' => ''],
            ['VariableID' => $this->Text, 'Rule' => Rule::Text, 'ComePattern' => 'AA:BB connected', 'GoPattern' => 'AA:BB disconnected']
        ])]);
    }

    // --- Bewertung ---

    public function testEvaluate(): void
    {
        $this->assertSame(Signal::Come, Evaluate::Signal(Rule::Update, false, [], '', ''));
        $this->assertSame(Signal::Come, Evaluate::Signal(Rule::Value, true, [], '', ''));
        $this->assertSame(Signal::Go, Evaluate::Signal(Rule::Value, false, [], '', ''));
        $this->assertSame(Signal::Come, Evaluate::Signal(Rule::Value, 2, [], '', ''));
        $this->assertSame(Signal::Go, Evaluate::Signal(Rule::Value, 0, [], '', ''));
        // Profil .Reversed kehrt Boolean um.
        $Reversed = ['PRESENTATION' => Evaluate::LegacyPresentation, 'PROFILE' => '~Switch.Reversed'];
        $this->assertSame(Signal::Go, Evaluate::Signal(Rule::Value, true, $Reversed, '', ''));
        $this->assertSame(Signal::Come, Evaluate::Signal(Rule::Value, false, $Reversed, '', ''));
        // Muster: "geht" darf "kommt" nicht treffen, wenn "kommt" zuerst geprüft wird.
        $this->assertSame(Signal::Come, Evaluate::Signal(Rule::Text, 'Client AA:BB connected to AP1', [], 'AA:BB connected', 'AA:BB disconnected'));
        $this->assertSame(Signal::Go, Evaluate::Signal(Rule::Text, 'Client AA:BB disconnected from AP1', [], 'AA:BB connected', 'AA:BB disconnected'));
        $this->assertSame(Signal::None, Evaluate::Signal(Rule::Text, 'Client CC:DD connected', [], 'AA:BB connected', 'AA:BB disconnected'));
        $this->assertFalse(Evaluate::Pattern('(unclosed'));
        $this->assertSame('', Evaluate::Pattern(' '));
    }

    // --- Instanz ---

    public function testStatusAndSummary(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Presence)['InstanceStatus']);
        $this->assertSame(sprintf($this->Translate('%d sources'), 3), IPS_GetObject($this->Presence)['ObjectSummary']);
        $this->assertFalse($this->Value('PRESENT'));
        $this->Configure(['Sources' => json_encode([['VariableID' => $this->Text, 'Rule' => Rule::Text, 'ComePattern' => '(bad', 'GoPattern' => '']])]);
        $this->assertSame(201, IPS_GetInstance($this->Presence)['InstanceStatus']);
    }

    public function testComeByUpdateAndAbsentTimer(): void
    {
        $this->Update($this->Event, true);
        $this->assertTrue($this->Value('PRESENT'));
        $this->assertStringContainsString(IPS_GetName($this->Event), $this->Value('LAST_SOURCE'));
        $this->assertGreaterThan(time() - 5, $this->Value('LAST_SEEN'));
        $this->assertSame(15 * 60 * 1000, $this->TimerInterval('Absent'));
        // Ablauf der Frist
        IPS\InstanceManager::getInstanceInterface($this->Presence)->RequestAction('Absent', true);
        $this->assertFalse($this->Value('PRESENT'));
        $this->assertSame(0, $this->TimerInterval('Absent'));
    }

    public function testValueRule(): void
    {
        $this->Update($this->State, true);
        $this->assertTrue($this->Value('PRESENT'));
        $this->Update($this->State, false);
        // "geht": Karenzzeit, noch anwesend
        $this->assertTrue($this->Value('PRESENT'));
        $this->assertSame(60 * 1000, $this->TimerInterval('Absent'));
    }

    public function testTextRuleWithRoaming(): void
    {
        $this->Update($this->Text, 'Client AA:BB connected to AP1');
        $this->assertTrue($this->Value('PRESENT'));
        $this->Update($this->Text, 'Client AA:BB disconnected from AP1');
        $this->assertSame(60 * 1000, $this->TimerInterval('Absent'));
        // Roaming: kurz danach wieder verbunden → Frist wieder lang
        $this->Update($this->Text, 'Client AA:BB connected to AP2');
        $this->assertSame(15 * 60 * 1000, $this->TimerInterval('Absent'));
        $this->assertTrue($this->Value('PRESENT'));
        // Fremder Client ändert nichts
        $this->Update($this->Text, 'Client CC:DD disconnected');
        $this->assertSame(15 * 60 * 1000, $this->TimerInterval('Absent'));
    }

    public function testRepeatedGoKeepsGraceTime(): void
    {
        $this->Update($this->State, true);
        $this->Update($this->State, false);
        $this->assertSame(60 * 1000, $this->TimerInterval('Absent'));
        // Wiederholtes "geht" startet die laufende Karenzzeit nicht neu (Timer bleibt unberührt).
        $Intf = IPS\InstanceManager::getInstanceInterface($this->Presence);
        (new ReflectionMethod($Intf, 'SetTimerInterval'))->invoke($Intf, 'Absent', 12345);
        $this->Update($this->State, false);
        $this->assertSame(12345, $this->TimerInterval('Absent'));
        // Lebenszeichen hebt die Karenzzeit auf, das nächste "geht" startet sie neu.
        $this->Update($this->State, true);
        $this->assertSame(15 * 60 * 1000, $this->TimerInterval('Absent'));
        $this->Update($this->State, false);
        $this->assertSame(60 * 1000, $this->TimerInterval('Absent'));
        // Nach Ablauf abwesend, danach funktioniert der Ablauf erneut.
        $Intf->RequestAction('Absent', true);
        $this->assertFalse($this->Value('PRESENT'));
        $this->Update($this->State, true);
        $this->Update($this->State, false);
        $this->assertSame(60 * 1000, $this->TimerInterval('Absent'));
    }

    public function testGoWhileAbsentChangesNothing(): void
    {
        $this->Update($this->Text, 'Client AA:BB disconnected');
        $this->assertFalse($this->Value('PRESENT'));
        $this->assertSame(0, $this->TimerInterval('Absent'));
    }

    public function testPing(): void
    {
        $this->Configure(['PingHost' => '192.168.1.20', 'PingInterval' => 30]);
        $this->assertSame(30 * 1000, $this->TimerInterval('Ping'));
        $this->assertSame(sprintf($this->Translate('%d sources'), 4), IPS_GetObject($this->Presence)['ObjectSummary']);
        // Der Stub beantwortet jeden Ping.
        IPS\InstanceManager::getInstanceInterface($this->Presence)->RequestAction('Ping', true);
        $this->assertTrue($this->Value('PRESENT'));
        $this->assertSame('Ping 192.168.1.20', $this->Value('LAST_SOURCE'));
    }

    public function testNoTimeout(): void
    {
        $this->Configure(['AbsentTimeout' => 0]);
        $this->Update($this->Event, true);
        $this->assertSame(0, $this->TimerInterval('Absent'));
    }

    public function testReferences(): void
    {
        $References = IPS_GetReferenceList($this->Presence);
        sort($References);
        $Expected = [$this->Event, $this->State, $this->Text];
        sort($Expected);
        $this->assertSame($Expected, $References);
    }

    // --- Hilfsfunktionen ---

    private function Configure(array $Config): void
    {
        $Current = json_decode(IPS_GetConfiguration($this->Presence), true);
        IPS_SetConfiguration($this->Presence, json_encode(array_merge($Current, $Config)));
        IPS_ApplyChanges($this->Presence);
    }

    private function Update(int $VariableID, mixed $Value): void
    {
        SetValue($VariableID, $Value);
        IPS\InstanceManager::getInstanceInterface($this->Presence)->MessageSink(time(), $VariableID, VM_UPDATE, [$Value, true, $Value, time()]);
    }

    private function Translate(string $Text): string
    {
        return IPS\InstanceManager::getInstanceInterface($this->Presence)->Translate($Text);
    }

    private function Value(string $Ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($Ident, $this->Presence));
    }

    private function TimerInterval(string $Name): int
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->Presence);
        return (new ReflectionMethod($Intf, 'GetTimerInterval'))->invoke($Intf, $Name);
    }
}
