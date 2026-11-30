<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/Validator.php';

class LibraryTest extends TestCaseSymconValidation
{
    public function testValidateLibrary(): void
    {
        $this->validateLibrary(__DIR__ . '/..');
    }
    public function testValidateClientSplitter(): void
    {
        $this->validateModule(__DIR__ . '/../ClientSplitter');
    }
    public function testValidateDHCPSniffer(): void
    {
        $this->validateModule(__DIR__ . '/../DHCPSniffer');
    }
    public function testValidateHookReverseProxy(): void
    {
        $this->validateModule(__DIR__ . '/../HookReverseProxy');
    }
    public function testValidateWebSocketServer(): void
    {
        $this->validateModule(__DIR__ . '/../WebSocketServer');
    }
    public function testValidateWebSocketServerIfTest(): void
    {
        $this->validateModule(__DIR__ . '/../WebSocketServerIfTest');
    }
    public function testValidateWakeOnLan(): void
    {
        $this->validateModule(__DIR__ . '/../WakeOnLan');
    }
    public function testValidateDHCPConfigurator(): void
    {
        $this->validateModule(__DIR__ . '/../DHCPConfigurator');
    }
    public function testValidateSyslogServer(): void
    {
        $this->validateModule(__DIR__ . '/../SyslogServer');
    }
    public function testValidateSyslogDevice(): void
    {
        $this->validateModule(__DIR__ . '/../SyslogDevice');
    }
    public function testValidateSyslogConfigurator(): void
    {
        $this->validateModule(__DIR__ . '/../SyslogConfigurator');
    }
    public function testValidateWebHookReceiver(): void
    {
        $this->validateModule(__DIR__ . '/../WebHookReceiver');
    }
    public function testValidateSNMPTrapServer(): void
    {
        $this->validateModule(__DIR__ . '/../SNMPTrapServer');
    }
    public function testValidateSNMPTrapDevice(): void
    {
        $this->validateModule(__DIR__ . '/../SNMPTrapDevice');
    }
    public function testValidateSNMPTrapConfigurator(): void
    {
        $this->validateModule(__DIR__ . '/../SNMPTrapConfigurator');
    }
    public function testValidateHTTPServer(): void
    {
        $this->validateModule(__DIR__ . '/../HTTPServer');
    }
    public function testValidateHTTPRequestSplitter(): void
    {
        $this->validateModule(__DIR__ . '/../HTTPRequestSplitter');
    }
    public function testValidateNetworkPresence(): void
    {
        $this->validateModule(__DIR__ . '/../NetworkPresence');
    }
}
