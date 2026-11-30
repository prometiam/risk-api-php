<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class Events extends ResourceGroup
{
    /**
     * GET /company-events/search: corporate events by company, or without company_name and company_number a country feed
     * (`country` then required, `date_from` at most 31 days back). 2 credits a call.
     *
     * @param array<string,scalar|null> $query
     */
    public function search(array $query): array
    {
        return $this->client->request('GET', '/company-events/search', $query);
    }

    /** GET /company-events/timeline: the event history of one company (2 credits). @param array<string,scalar|null> $query */
    public function timeline(array $query): array
    {
        return $this->client->request('GET', '/company-events/timeline', $query);
    }

    /** GET /company-events/records/{id}: one event. */
    public function get(string|int $id): array
    {
        return $this->client->request('GET', '/company-events/records/' . self::seg($id));
    }
}
