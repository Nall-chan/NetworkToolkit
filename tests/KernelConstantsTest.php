<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Prüft den Quelltext auf Kernel-Konstanten, die es in der Mindestversion (library.json) noch nicht gibt.
 *
 * Die Stubs definieren alle Konstanten, ein Zugriff auf eine in der Mindestversion fehlende Konstante
 * fällt in den übrigen Tests daher nicht auf. Im Live-System wäre er ein Fatal Error.
 */
class KernelConstantsTest extends TestCase
{
    /**
     * Konstanten (bzw. Präfixe), die nach Symcon 9.0 hinzukamen oder dort unvollständig sind.
     * Bei Bedarf ergänzen, wenn die Mindestversion bleibt und neuere Konstanten bekannt werden.
     */
    private const NewerConstants = [
        'INSTANCE_VISUALIZATION_TYPE_'
    ];

    public function testMinimumVersion(): void
    {
        $Library = json_decode((string) file_get_contents(__DIR__ . '/../library.json'), true);
        $this->assertSame('9.0', $Library['compatibility']['version'], 'Mindestversion geändert: Liste NewerConstants prüfen');
    }

    public function testNoNewerKernelConstants(): void
    {
        $Files = array_merge(glob(__DIR__ . '/../*/module.php'), glob(__DIR__ . '/../libs/*.php'));
        $this->assertNotEmpty($Files);
        foreach ($Files as $File) {
            $Source = (string) file_get_contents($File);
            foreach (self::NewerConstants as $Constant) {
                // Erlaubt ist nur die Abfrage per defined('…') zur Versionserkennung.
                $Uses = preg_match_all('/(?<![\'"\w])' . preg_quote($Constant, '/') . '\w*/', $Source);
                $this->assertSame(0, $Uses, basename(dirname($File)) . '/' . basename($File) . ' nutzt ' . $Constant . '…');
            }
        }
    }
}
