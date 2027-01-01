<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/HookProxyConstants.php';
require_once __DIR__ . '/../libs/HookProxy.php';

use NetworkToolkit\HookProxy\MimeType;
use NetworkToolkit\HookProxy\PathResolver;
use NetworkToolkit\HookProxy\RequestCheck;
use PHPUnit\Framework\TestCase;

/**
 * Tests der Hilfsklassen und der Migration des WebHook Reverse Proxy.
 */
class HookProxyTest extends TestCase
{
    private const ModuleID = '{26E5D8BC-8117-4DFB-9E85-66BB30F1CF95}';

    private string $Base;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
        $this->Base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hookproxy_' . bin2hex(random_bytes(4));
        mkdir($this->Base . '/root/sub', 0777, true);
        mkdir($this->Base . '/root/withindex', 0777, true);
        file_put_contents($this->Base . '/root/a b.png', 'png');
        file_put_contents($this->Base . '/root/.secret', 'x');
        file_put_contents($this->Base . '/root/withindex/index.html', '<html></html>');
        file_put_contents($this->Base . '/outside.txt', 'outside');
    }

    public function tearDown(): void
    {
        $Items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->Base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($Items as $Item) {
            $Item->isDir() ? rmdir($Item->getPathname()) : unlink($Item->getPathname());
        }
        rmdir($this->Base);
    }

    public function testResolve(): void
    {
        $Root = $this->Base . '/root';
        $Found = PathResolver::Resolve($Root, '/a%20b.png');
        $this->assertSame(200, $Found->Status);
        $this->assertSame(realpath($Root . '/a b.png'), $Found->File);
        $this->assertSame(404, PathResolver::Resolve($Root, '/missing.png')->Status);
        $this->assertSame(403, PathResolver::Resolve($Root, '/../outside.txt')->Status);
        $this->assertSame(403, PathResolver::Resolve($Root, '/sub/%2e%2e/%2e%2e/outside.txt')->Status);
        $this->assertSame(403, PathResolver::Resolve($Root, '/..%5Coutside.txt')->Status);
        $this->assertSame(404, PathResolver::Resolve($Root, '/.secret')->Status);
        $this->assertSame(400, PathResolver::Resolve($Root, '/a%00.png')->Status);
        // Ordner: ohne Schrägstrich Weiterleitung, mit Schrägstrich index.html oder 403.
        $this->assertSame(301, PathResolver::Resolve($Root, '/withindex')->Status);
        $this->assertStringEndsWith('index.html', PathResolver::Resolve($Root, '/withindex/')->File);
        $this->assertSame(403, PathResolver::Resolve($Root, '/sub/')->Status);
        $this->assertSame(403, PathResolver::Resolve($Root, '/')->Status);
        $this->assertSame(404, PathResolver::Resolve($this->Base . '/fehlt', '/a.png')->Status);
    }

    public function testNormalizeSubFolder(): void
    {
        $this->assertSame('', PathResolver::NormalizeSubFolder(''));
        $this->assertSame('a/b', PathResolver::NormalizeSubFolder('/a\\b/'));
        $this->assertNull(PathResolver::NormalizeSubFolder('../x'));
        $this->assertNull(PathResolver::NormalizeSubFolder('a/../b'));
        $this->assertNull(PathResolver::NormalizeSubFolder('C:/Windows'));
    }

    public function testRange(): void
    {
        $this->assertSame([0, 99], RequestCheck::ParseRange('bytes=0-99', 1000));
        $this->assertSame([500, 999], RequestCheck::ParseRange('bytes=500-', 1000));
        $this->assertSame([900, 999], RequestCheck::ParseRange('bytes=-100', 1000));
        $this->assertSame([0, 999], RequestCheck::ParseRange('bytes=0-5000', 1000));
        $this->assertFalse(RequestCheck::ParseRange('bytes=1000-', 1000));
        $this->assertNull(RequestCheck::ParseRange('bytes=0-1,5-6', 1000));
        $this->assertNull(RequestCheck::ParseRange('items=0-1', 1000));
    }

    public function testToken(): void
    {
        $Token = RequestCheck::Token('secret', 'bilder');
        $this->assertSame(22, strlen($Token));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $Token);
        $this->assertSame($Token, RequestCheck::Token('secret', 'bilder'));
        $this->assertNotSame($Token, RequestCheck::Token('secret', 'andere'));
        $this->assertNotSame($Token, RequestCheck::Token('neu', 'bilder'));
    }

    public function testVisuRequest(): void
    {
        $Server = ['HTTP_HOST' => '192.168.201.10:3777', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];
        $this->assertTrue(RequestCheck::IsVisuRequest($Server + ['HTTP_REFERER' => 'http://192.168.201.10:3777/tile/']));
        $this->assertTrue(RequestCheck::IsVisuRequest($Server + ['HTTP_REFERER' => 'http://192.168.201.10:3777/']));
        $this->assertFalse(RequestCheck::IsVisuRequest($Server + ['HTTP_REFERER' => 'http://192.168.201.10:3777/console/']));
        $this->assertFalse(RequestCheck::IsVisuRequest($Server + ['HTTP_REFERER' => 'http://boese.example/tile/']));
        $this->assertFalse(RequestCheck::IsVisuRequest(['HTTP_HOST' => '192.168.201.10:3777', 'HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_REFERER' => 'http://192.168.201.10:3777/tile/']));
        $this->assertFalse(RequestCheck::IsVisuRequest(['HTTP_HOST' => '192.168.201.10:3777']));
    }

    public function testClientAddress(): void
    {
        $this->assertSame('192.168.1.20', RequestCheck::ClientAddress(['REMOTE_ADDR' => '192.168.1.20']));
        $this->assertSame('203.0.113.7 (via 127.0.0.1)', RequestCheck::ClientAddress(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7']));
        $this->assertSame('203.0.113.7 (via 127.0.0.1)', RequestCheck::ClientAddress(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7, 10.0.0.1']));
        // Von außen gesendeter Header wird ignoriert.
        $this->assertSame('192.168.1.20', RequestCheck::ClientAddress(['REMOTE_ADDR' => '192.168.1.20', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7']));
        $this->assertSame('127.0.0.1', RequestCheck::ClientAddress(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'kein-ip']));
    }

    public function testMimeType(): void
    {
        $this->assertSame('image/png', MimeType::Get('A.PNG'));
        $this->assertSame('text/html; charset=utf-8', MimeType::Get('index.html'));
        $this->assertSame('application/octet-stream', MimeType::Get('datei.xyz'));
    }

    public function testMigrateOldConfiguration(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Old = json_encode(['configuration' => ['Hooks' => json_encode([
            ['Hook' => '/hook/cam', 'Url' => 'http://192.168.1.5/snap.jpg', 'forceDL' => false, 'allowGet' => true, 'weakSSL' => true],
            ['Hook' => '/hook/datei', 'Url' => 'C:\\temp\\a.txt', 'forceDL' => true, 'allowGet' => false, 'weakSSL' => false]
        ])], 'attributes' => []]);
        $Result = $Intf->Migrate($Old);
        // Attribute als Objekt mit allen registrierten Attributen (live: „Migration fehlgeschlagen: Attribute fehlen“).
        $this->assertStringContainsString('"attributes":{"TokenSecret":""}', $Result);
        $New = json_decode($Result, true);
        $Hooks = json_decode($New['configuration']['Hooks'], true);
        $this->assertSame('cam', $Hooks[0]['Hook']);
        $this->assertTrue($Hooks[0]['Active']);
        $this->assertSame(1, $Hooks[0]['Type']);
        $this->assertSame('http://192.168.1.5/snap.jpg', $Hooks[0]['Source']);
        $this->assertTrue($Hooks[0]['AllowQuery']);
        $this->assertTrue($Hooks[0]['NoSSLCheck']);
        $this->assertSame('datei', $Hooks[1]['Hook']);
        $this->assertFalse($Hooks[1]['Active']);
        $this->assertSame(0, $Hooks[1]['Type']);
        // Neue Konfiguration wird nicht erneut migriert.
        $this->assertSame('', $Intf->Migrate(json_encode($New)));
    }

    // --- Größenbegrenzung ---

    public function testLimitRange(): void
    {
        $this->assertSame([0, 524287], RequestCheck::LimitRange([0, 2999999], 1048576));
        $this->assertSame([524288, 1048575], RequestCheck::LimitRange([524288, 2999999], 1048576));
        $this->assertSame([2999000, 2999999], RequestCheck::LimitRange([2999000, 2999999], 1048576));
        $this->assertSame([5, 104], RequestCheck::LimitRange([5, 2000], 100));
    }

    public function testFileUpToLimitIsDelivered(): void
    {
        $Content = random_bytes(RequestCheck::DefaultOutputLimit);
        $this->assertSame($Content, $this->Deliver($Content));
    }

    public function testLargeFileIsRejected(): void
    {
        $Content = str_repeat('x', RequestCheck::DefaultOutputLimit + 1);
        $this->assertStringStartsWith("500 Internal Server Error\n", $this->Deliver($Content));
        $this->assertSame('', $this->Deliver($Content, null, 'HEAD'));
    }

    /**
     * Ein Player ruft die Datei in Teilen ab, bis er alles hat.
     */
    public function testLargeFileInRanges(): void
    {
        $Content = random_bytes(1300000);
        $Result = '';
        $Calls = 0;
        while ((strlen($Result) < strlen($Content)) && ($Calls < 10)) {
            $Part = $this->Deliver($Content, 'bytes=' . strlen($Result) . '-');
            $this->assertLessThanOrEqual(RequestCheck::MaxRangeLength, strlen($Part));
            $Result .= $Part;
            $Calls++;
        }
        $this->assertSame(3, $Calls);
        $this->assertTrue($Content === $Result);
    }

    /**
     * Entfernte Inhalte: data:-URL statt eines Servers.
     */
    public function testRemoteLimit(): void
    {
        $Limit = RequestCheck::DefaultOutputLimit;
        $this->assertSame($Limit, strlen($this->DeliverRemote(str_repeat('x', $Limit))));
        $this->assertStringStartsWith("500 Internal Server Error\n", $this->DeliverRemote(str_repeat('x', $Limit + 1)));
        $this->assertSame('', $this->DeliverRemote('abc', 'HEAD'));
    }

    /**
     * Ruft DeliverFile für eine Datei mit dem Inhalt auf und liefert die Ausgabe.
     */
    private function Deliver(string $Content, ?string $Range = null, string $Method = 'GET'): string
    {
        // Ordner user im Datenverzeichnis der Stubs, darin ein eigener Unterordner.
        $Sub = basename($this->Base);
        $Folder = rtrim(IPS_GetKernelDir(), '/\\') . '/user/' . $Sub;
        mkdir($Folder, 0777, true);
        file_put_contents($Folder . '/datei.mp4', $Content);
        unset($_SERVER['HTTP_RANGE']);
        if ($Range !== null) {
            $_SERVER['HTTP_RANGE'] = $Range;
        }
        $Hook = ['Hook' => 'test', 'Root' => 0, 'Source' => $Sub, 'ForceDownload' => false];
        try {
            return $this->CallModule('DeliverFile', [$Hook, '/datei.mp4', $Method]);
        } finally {
            unset($_SERVER['HTTP_RANGE']);
            unlink($Folder . '/datei.mp4');
            rmdir($Folder);
            // Nur, wenn er leer ist.
            @rmdir(dirname($Folder));
        }
    }

    private function DeliverRemote(string $Content, string $Method = 'GET'): string
    {
        $Hook = ['Hook' => 'test', 'Source' => 'data:text/plain,' . $Content, 'ForceDownload' => false, 'AllowQuery' => false, 'NoSSLCheck' => false];
        return $this->CallModule('DeliverRemote', [$Hook, $Method]);
    }

    /**
     * Ruft eine private Methode des Moduls auf und liefert ihre Ausgabe (Header lassen sich im Test nicht senden).
     */
    private function CallModule(string $Method, array $Arguments): string
    {
        $Intf = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::ModuleID));
        ob_start();
        @(new ReflectionMethod($Intf, $Method))->invokeArgs($Intf, $Arguments);
        return (string) ob_get_clean();
    }
}
