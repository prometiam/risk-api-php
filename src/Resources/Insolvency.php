<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

/** Corporate insolvency notices only (no natural persons), in the markets the API documents. Contains CVR data (Erhvervsstyrelsen), CC BY 4.0. */
final class Insolvency extends ResourceGroup
{
    /** GET /insolvency/search: notices by name (relevance-ranked with match_score) or company number (2 credits). @param array<string,scalar|null> $query */
    public function search(array $query): array
    {
        return $this->client->request('GET', '/insolvency/search', $query);
    }

    /**
     * POST /insolvency/check: up to 100 counterparties in one call, 2 credits an item.
     *
     * @param list<array<string,mixed>> $items e.g. [['country' => 'FR', 'company_number' => '917499519']]
     */
    public function check(array $items, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/insolvency/check', [], ['items' => array_values($items)], $idempotencyKey);
    }
}
