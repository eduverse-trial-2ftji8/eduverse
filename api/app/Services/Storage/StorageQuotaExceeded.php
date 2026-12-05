<?php

namespace App\Services\Storage;

use RuntimeException;

class StorageQuotaExceeded extends RuntimeException
{
    public function __construct(public readonly int $limitBytes, public readonly int $usedBytes, public readonly int $incomingBytes)
    {
        parent::__construct('Storage quota exceeded for this workspace.');
    }
}
