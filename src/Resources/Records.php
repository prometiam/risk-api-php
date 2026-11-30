<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class Records extends ResourceGroup
{
    /** GET /search: Spanish risk and concursal notices (1 credit). @param array<string,scalar|null> $query */
    public function search(array $query): array
    {
        return $this->client->request('GET', '/search', $query);
    }

    /** GET /records/{id}. */
    public function get(string|int $id): array
    {
        return $this->client->request('GET', '/records/' . self::seg($id));
    }
}
