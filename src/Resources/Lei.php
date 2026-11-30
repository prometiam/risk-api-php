<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class Lei extends ResourceGroup
{
    /** GET /lei/{lei}: one LEI record (1 credit). */
    public function get(string $lei): array
    {
        return $this->client->request('GET', '/lei/' . self::seg($lei));
    }

    /** GET /lei/{lei}/relationships: parents and children. */
    public function relationships(string $lei): array
    {
        return $this->client->request('GET', '/lei/' . self::seg($lei) . '/relationships');
    }

    /** GET /lei/search. @param array<string,scalar|null> $query */
    public function search(array $query): array
    {
        return $this->client->request('GET', '/lei/search', $query);
    }
}
