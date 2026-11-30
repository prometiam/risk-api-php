<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class People extends ResourceGroup
{
    /** GET /people/search: officers and other people the registers list (2 credits). @param array<string,scalar|null> $query */
    public function search(array $query): array
    {
        return $this->client->request('GET', '/people/search', $query);
    }

    /** GET /people/{id}: one person record (2 credits). @param array<string,scalar|null> $query */
    public function get(string|int $id, array $query = []): array
    {
        return $this->client->request('GET', '/people/' . self::seg($id), $query);
    }
}
