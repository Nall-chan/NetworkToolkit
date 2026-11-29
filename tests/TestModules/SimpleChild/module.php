<?php

declare(strict_types=1);

/**
 * Test-Child mit der einfachen Schnittstelle (wie Register Variable oder JSON Decoder).
 */
class SimpleChild extends IPSModuleStrict
{
    /** @var array[] Empfangene Pakete */
    public array $Received = [];

    public function ReceiveData(string $JSONString): string
    {
        $this->Received[] = json_decode($JSONString, true);
        return '';
    }
}
