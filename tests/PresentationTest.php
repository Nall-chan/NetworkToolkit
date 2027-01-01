<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/PresentationSchema.php';

use PHPUnit\Framework\TestCase;

/**
 * Prüft die Darstellungen aller Statusvariablen gegen die SDK-Doku (tests/presentations.json).
 */
class PresentationTest extends TestCase
{
    protected function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
    }
    /**
     * Module mit Statusvariablen: GUID, Anzahl der Variablen und Konfiguration.
     */
    public static function ModuleProvider(): array
    {
        $Guid = static fn (string $Module): string => json_decode((string) file_get_contents(__DIR__ . '/../' . $Module . '/module.json'), true)['id'];
        return [
            'DHCP Sniffer Event'   => [$Guid('DHCPSniffer'), 1, ['Action' => 0]],
            'DHCP Sniffer Impulse' => [$Guid('DHCPSniffer'), 1, ['Action' => 1]],
            'DHCP Sniffer Toggle'  => [$Guid('DHCPSniffer'), 1, ['Action' => 2]],
            'Network Presence'     => [$Guid('NetworkPresence'), 3, []],
            'SNMP Trap Device'     => [$Guid('SNMPTrapDevice'), 3, []],
            'Syslog Device'        => [$Guid('SyslogDevice'), 4, []],
            'Wake On LAN'          => [$Guid('WakeOnLan'), 4, []]
        ];
    }

    /**
     * @dataProvider ModuleProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ModuleProvider')]
    public function testPresentations(string $ModuleID, int $Count, array $Config): void
    {
        $Iid = IPS_CreateInstance($ModuleID);
        IPS_SetConfiguration($Iid, json_encode((object) $Config));
        IPS_ApplyChanges($Iid);
        $Children = IPS_GetChildrenIDs($Iid);
        $this->assertCount($Count, $Children);
        foreach ($Children as $VariableID) {
            $Variable = IPS_GetVariable($VariableID);
            $Ident = IPS_GetObject($VariableID)['ObjectIdent'];
            $this->assertArrayHasKey('PRESENTATION', $Variable['VariablePresentation'], $Ident . ': no presentation');
            PresentationSchema::Check($this, $Ident, $Variable['VariableType'], $Variable['VariablePresentation']);
        }
    }

    /**
     * Alle Module mit Statusvariablen müssen oben stehen.
     */
    public function testAllModulesAreChecked(): void
    {
        $Checked = array_unique(array_column(self::ModuleProvider(), 0));
        foreach (glob(__DIR__ . '/../*/module.php') as $File) {
            if (preg_match('/MaintainVariable|RegisterVariable/', (string) file_get_contents($File)) === 1) {
                $this->assertContains(json_decode((string) file_get_contents(dirname($File) . '/module.json'), true)['id'], $Checked, $File);
            }
        }
    }
}
