<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/SyslogConstants.php';
require_once __DIR__ . '/../libs/Syslog.php';

use NetworkToolkit\Syslog\Parser;
use NetworkToolkit\Syslog\ReceiveFilter;
use NetworkToolkit\Syslog\Severity;
use NetworkToolkit\Syslog\StreamFrame;
use PHPUnit\Framework\TestCase;

/**
 * Tests der Syslog-Auswertung mit den Beispielen aus RFC 5424 (Abschnitt 6.5) und RFC 3164 (Abschnitt 5.4).
 */
class SyslogParserTest extends TestCase
{
    private const Host = '192.0.2.10';

    // --- RFC 5424 ---

    public function testRfc5424Example1(): void
    {
        $Message = Parser::Parse("<34>1 2003-10-11T22:14:15.003Z mymachine.example.com su - ID47 - \xEF\xBB\xBF'su root' failed for lonvick on /dev/pts/8", self::Host);
        $this->assertSame(4, $Message->Facility);
        $this->assertSame(Severity::Critical, $Message->Severity);
        $this->assertSame(gmmktime(22, 14, 15, 10, 11, 2003), $Message->Timestamp);
        $this->assertSame('mymachine.example.com', $Message->HostName);
        $this->assertSame('su', $Message->AppName);
        $this->assertSame('', $Message->ProcID);
        $this->assertSame('ID47', $Message->MsgID);
        $this->assertSame('', $Message->StructuredData);
        $this->assertSame("'su root' failed for lonvick on /dev/pts/8", $Message->Message);
        $this->assertSame(self::Host, $Message->Host);
    }

    public function testRfc5424Example2WithOffset(): void
    {
        $Message = Parser::Parse("<165>1 2003-08-24T05:14:15.000003-07:00 192.0.2.1 myproc 8710 - - %% It's time to make the do-nuts.", self::Host);
        $this->assertSame(20, $Message->Facility);
        $this->assertSame(Severity::Notice, $Message->Severity);
        $this->assertSame(gmmktime(12, 14, 15, 8, 24, 2003), $Message->Timestamp);
        $this->assertSame('192.0.2.1', $Message->HostName);
        $this->assertSame('myproc', $Message->AppName);
        $this->assertSame('8710', $Message->ProcID);
        $this->assertSame('', $Message->MsgID);
        $this->assertSame("%% It's time to make the do-nuts.", $Message->Message);
    }

    public function testRfc5424StructuredData(): void
    {
        $Message = Parser::Parse("<165>1 2003-10-11T22:14:15.003Z mymachine.example.com evntslog - ID47 [exampleSDID@32473 iut=\"3\" eventSource=\"Application\" eventID=\"1011\"] \xEF\xBB\xBFAn application event log entry...", self::Host);
        $this->assertSame('[exampleSDID@32473 iut="3" eventSource="Application" eventID="1011"]', $Message->StructuredData);
        $this->assertSame('An application event log entry...', $Message->Message);
        $this->assertSame(['exampleSDID@32473' => ['iut' => '3', 'eventSource' => 'Application', 'eventID' => '1011']], Parser::ParseStructuredData($Message->StructuredData));
    }

    public function testRfc5424MultipleStructuredDataWithoutMessage(): void
    {
        $Message = Parser::Parse('<165>1 2003-10-11T22:14:15.003Z mymachine.example.com evntslog - ID47 [exampleSDID@32473 iut="3" eventSource="Application" eventID="1011"][examplePriority@32473 class="high"]', self::Host);
        $this->assertSame('[exampleSDID@32473 iut="3" eventSource="Application" eventID="1011"][examplePriority@32473 class="high"]', $Message->StructuredData);
        $this->assertSame('', $Message->Message);
        $this->assertCount(2, Parser::ParseStructuredData($Message->StructuredData));
    }

    public function testRfc5424EscapedBracketInValue(): void
    {
        $Message = Parser::Parse('<14>1 - host app - - [a@1 v="x\]y \"z\""] text', self::Host);
        $this->assertSame('[a@1 v="x\]y \"z\""]', $Message->StructuredData);
        $this->assertSame('text', $Message->Message);
        $this->assertSame(['a@1' => ['v' => 'x]y "z"']], Parser::ParseStructuredData($Message->StructuredData));
    }

    public function testRfc5424NilTimestampUsesReceiveTime(): void
    {
        $Message = Parser::Parse('<14>1 - - - - - - only text', self::Host, 1000000000);
        $this->assertSame(1000000000, $Message->Timestamp);
        $this->assertSame('', $Message->HostName);
        $this->assertSame('', $Message->AppName);
        $this->assertSame('only text', $Message->Message);
    }

    // --- RFC 3164 ---

    public function testRfc3164Example(): void
    {
        $Now = mktime(12, 0, 0, 11, 30, 2026);
        $Message = Parser::Parse("<34>Oct 11 22:14:15 mymachine su: 'su root' failed for lonvick on /dev/pts/8", self::Host, $Now);
        $this->assertSame(4, $Message->Facility);
        $this->assertSame(Severity::Critical, $Message->Severity);
        $this->assertSame(mktime(22, 14, 15, 10, 11, 2026), $Message->Timestamp);
        $this->assertSame('mymachine', $Message->HostName);
        $this->assertSame('su', $Message->AppName);
        $this->assertSame("'su root' failed for lonvick on /dev/pts/8", $Message->Message);
    }

    public function testRfc3164WithoutTag(): void
    {
        $Now = mktime(12, 0, 0, 11, 30, 2026);
        $Message = Parser::Parse('<13>Feb  5 17:32:18 10.0.0.99 Use the BFG!', self::Host, $Now);
        $this->assertSame(Severity::Notice, $Message->Severity);
        $this->assertSame(mktime(17, 32, 18, 2, 5, 2026), $Message->Timestamp);
        $this->assertSame('10.0.0.99', $Message->HostName);
        $this->assertSame('', $Message->AppName);
        $this->assertSame('Use the BFG!', $Message->Message);
    }

    public function testRfc3164WithoutHostName(): void
    {
        $Now = mktime(12, 0, 0, 11, 30, 2026);
        $Message = Parser::Parse('<30>Nov 30 10:00:00 dnsmasq[123]: query[A] example.com', self::Host, $Now);
        $this->assertSame(3, $Message->Facility);
        $this->assertSame(Severity::Informational, $Message->Severity);
        $this->assertSame('', $Message->HostName);
        $this->assertSame('dnsmasq', $Message->AppName);
        $this->assertSame('123', $Message->ProcID);
        $this->assertSame('query[A] example.com', $Message->Message);
    }

    public function testRfc3164YearChange(): void
    {
        // Meldung vom 31.12. kommt am 1.1. an: gehört zum Vorjahr.
        $Now = mktime(0, 0, 5, 1, 1, 2027);
        $Message = Parser::Parse('<14>Dec 31 23:59:59 host app: text', self::Host, $Now);
        $this->assertSame(mktime(23, 59, 59, 12, 31, 2026), $Message->Timestamp);
    }

    public function testIsoTimestampWithHostName(): void
    {
        $Message = Parser::Parse('<14>2026-11-30T10:00:00+01:00 nas kernel: disk ok', self::Host);
        $this->assertSame(gmmktime(9, 0, 0, 11, 30, 2026), $Message->Timestamp);
        $this->assertSame('nas', $Message->HostName);
        $this->assertSame('kernel', $Message->AppName);
        $this->assertSame('disk ok', $Message->Message);
    }

    public function testOnlyTagNoTimestamp(): void
    {
        $Message = Parser::Parse('<11>myapp: something failed', self::Host, 1000000000);
        $this->assertSame(Severity::Error, $Message->Severity);
        $this->assertSame(1000000000, $Message->Timestamp);
        $this->assertSame('', $Message->HostName);
        $this->assertSame('myapp', $Message->AppName);
        $this->assertSame('something failed', $Message->Message);
    }

    public function testWithoutPriority(): void
    {
        $Message = Parser::Parse("plain text line\r\n", self::Host);
        $this->assertSame(1, $Message->Facility);
        $this->assertSame(Severity::Notice, $Message->Severity);
        $this->assertSame('plain text line', $Message->Message);
        $this->assertSame('plain text line', $Message->Raw);
    }

    public function testInvalidPriorityIsText(): void
    {
        $Message = Parser::Parse('<999>text', self::Host);
        $this->assertSame(Severity::Notice, $Message->Severity);
        $this->assertSame('<999>text', $Message->Message);
    }

    public function testLatin1IsConverted(): void
    {
        $Message = Parser::Parse("<14>app: Gr\xFC\xDFe", self::Host);
        $this->assertSame('Grüße', $Message->Message);
        $this->assertNotFalse(json_encode($Message->ToArray()));
    }

    // --- Filter des Syslog Device ---

    public function testReceiveFilter(): void
    {
        $this->assertSame('', ReceiveFilter::Build('', 7));
        $this->assertSame('.*"Host":"192\.0\.2\.10".*', ReceiveFilter::Build(self::Host, 7));
        $this->assertSame('.*"Severity":[0-4],.*', ReceiveFilter::Build('', 4));
        $this->assertSame('.*"Host":"192\.0\.2\.10".*"Severity":[0-4],.*', ReceiveFilter::Build(self::Host, 4));
    }

    public function testReceiveFilterMatchesServerJson(): void
    {
        $Filter = '/' . ReceiveFilter::Build(self::Host, 4) . '/';
        $Json = fn (string $Line, string $Host = self::Host) => json_encode(['DataID' => '{01C8CFE3-F90A-4A40-9066-3E44E4D46B0A}'] + Parser::Parse($Line, $Host)->ToArray());
        $this->assertSame(1, preg_match($Filter, $Json('<12>app: warning')));
        $this->assertSame(1, preg_match($Filter, $Json('<8>app: emergency')));
        $this->assertSame(0, preg_match($Filter, $Json('<134>ReGaHss: Info: Event')));
        $this->assertSame(0, preg_match($Filter, $Json('<12>app: warning', '192.0.2.20')));
        // Der Text kann den Filter nicht vortäuschen (Anführungszeichen sind maskiert).
        $this->assertSame(0, preg_match($Filter, $Json('<14>app: "Severity":1, fake')));
        $this->assertSame(0, preg_match($Filter, $Json('<14>app: "Host":"192.0.2.10" fake', '192.0.2.20')));
    }

    // --- TCP-Rahmung ---

    public function testOctetCounting(): void
    {
        $Buffer = '11 <14>app: ab8 <14>x: y';
        $this->assertSame(['<14>app: ab', '<14>x: y'], StreamFrame::Extract($Buffer));
        $this->assertSame('', $Buffer);
    }

    public function testOctetCountingIncomplete(): void
    {
        $Buffer = '18 <14>app: abc';
        $this->assertSame([], StreamFrame::Extract($Buffer));
        $Buffer .= 'defghi';
        $this->assertSame(['<14>app: abcdefghi'], StreamFrame::Extract($Buffer));
    }

    public function testLineFraming(): void
    {
        $Buffer = "<14>a: 1\r\n<14>b: 2\n\n<14>c: 3\0<14>d: incomplete";
        $this->assertSame(['<14>a: 1', '<14>b: 2', '<14>c: 3'], StreamFrame::Extract($Buffer));
        $this->assertSame('<14>d: incomplete', $Buffer);
    }

    public function testBufferLimit(): void
    {
        $Buffer = str_repeat('x', 50);
        $this->assertSame([str_repeat('x', 50)], StreamFrame::Extract($Buffer, 40));
        $this->assertSame('', $Buffer);
    }
}
