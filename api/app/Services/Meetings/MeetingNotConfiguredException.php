<?php

namespace App\Services\Meetings;

use RuntimeException;

class MeetingNotConfiguredException extends RuntimeException
{
    public function __construct(public readonly string $provider)
    {
        parent::__construct("Meeting provider [{$provider}] is not configured.");
    }
}
