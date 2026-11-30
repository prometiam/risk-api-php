<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

/** Sanctions screening: one name or a batch, the watchlist and the list changes. */
final class Sanctions extends ResourceGroup
{
    /** GET /sanctions/screen: fuzzy screen of one name (3 credits); `group` => 'entity' folds hits per listed person or company. @param array<string,scalar|null> $query */
    public function screen(array $query): array
    {
        return $this->client->request('GET', '/sanctions/screen', $query);
    }

    /**
     * POST /sanctions/screen: up to 50 names in one call, 3 credits a name. Items are names or arrays (`name`, `dob`, `entity_type`, `country`).
     * `$options`: threshold, list, active_only, group, limit.
     *
     * @param list<string|array<string,mixed>> $items
     * @param array<string,mixed> $options
     */
    public function screenBatch(array $items, array $options = [], ?string $idempotencyKey = null): array
    {
        $norm = array_map(static fn ($i) => is_string($i) ? ['name' => $i] : $i, array_values($items));
        return $this->client->request('POST', '/sanctions/screen', [], $options + ['items' => $norm], $idempotencyKey);
    }

    /** GET /sanctions/entity/{id}. */
    public function entity(string|int $id): array
    {
        return $this->client->request('GET', '/sanctions/entity/' . self::seg($id));
    }

    /** GET /sanctions/changes. @param array<string,scalar|null> $query */
    public function changes(array $query = []): array
    {
        return $this->client->request('GET', '/sanctions/changes', $query);
    }

    /** GET /sanctions/watchlist. */
    public function watchlistList(): array
    {
        return $this->client->request('GET', '/sanctions/watchlist');
    }

    /** POST /sanctions/watchlist. @param array<string,mixed> $body */
    public function watchlistAdd(array $body): array
    {
        return $this->client->request('POST', '/sanctions/watchlist', [], $body);
    }

    /** DELETE /sanctions/watchlist/{id}. */
    public function watchlistRemove(string|int $id): array
    {
        return $this->client->request('DELETE', '/sanctions/watchlist/' . self::seg($id));
    }
}
