<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class Procurement extends ResourceGroup
{
    /** GET /procurement/awards: public-contract awards by supplier, buyer, nif, cpv or date (2 credits). @param array<string,scalar|null> $query */
    public function awards(array $query): array
    {
        return $this->client->request('GET', '/procurement/awards', $query);
    }

    /** GET /procurement/buyer/{id}: public-buyer risk profile (beta, ES, FR and RO). @param array<string,scalar|null> $query */
    public function buyer(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/procurement/buyer/' . self::seg($id), $query);
    }

    /** GET /procurement/buyers: scored public buyers (beta, ES, FR and RO). @param array<string,scalar|null> $query */
    public function buyers(array $query): array
    {
        return $this->client->request('GET', '/procurement/buyers', $query);
    }

    /** GET /procurement/relationship: a buyer and one of its largest suppliers (beta, ES, FR and RO). @param array<string,scalar|null> $query */
    public function relationship(array $query): array
    {
        return $this->client->request('GET', '/procurement/relationship', $query);
    }
}
