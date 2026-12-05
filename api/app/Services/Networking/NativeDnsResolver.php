<?php

namespace App\Services\Networking;

class NativeDnsResolver implements DnsResolver
{
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);

        if (! is_array($records)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (array $record) => $record['txt'] ?? null,
            $records,
        )));
    }
}
