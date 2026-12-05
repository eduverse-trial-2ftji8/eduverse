<?php

namespace App\Services\Networking;

interface DnsResolver
{
    /**
     * @return string[] TXT record values for the given name.
     */
    public function txt(string $name): array;
}
