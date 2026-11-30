<?php

declare(strict_types=1);

/**
 * Test-Child mit der eigenen Schnittstelle des WebHook Receiver: merkt sich die Anfragen
 * und antwortet mit einem JSON-Objekt, wenn die Query "reply" enthält.
 */
class RequestChild extends IPSModuleStrict
{
    /** @var array[] Empfangene Pakete */
    public array $Received = [];

    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $this->Received[] = $Data;
        if (isset($Data['Query']['reply'])) {
            return json_encode(['Code' => 201, 'ContentType' => 'application/json', 'Body' => '{"answer":"' . $Data['Query']['reply'] . '"}']);
        }
        return '';
    }
}
