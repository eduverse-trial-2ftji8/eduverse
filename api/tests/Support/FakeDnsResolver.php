<?php

namespace Tests\Support;

use App\Services\Networking\DnsResolver;

class FakeDnsResolver implements DnsResolver
{
    /** @var array<string, string[]> */
    public array $records = [];

    public function with(string $name, array $values): static
    {
        $this->records[$name] = $values;

        return $this;
    }

    public function txt(string $name): array
    {
        return $this->records[$name] ?? [];
    }
}
