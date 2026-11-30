<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class Directors extends ResourceGroup
{
    /** GET /directors/network: the companies a director sits on and their co-directors (2 credits). @param array<string,scalar|null> $query */
    public function network(array $query): array
    {
        return $this->client->request('GET', '/directors/network', $query);
    }
}
