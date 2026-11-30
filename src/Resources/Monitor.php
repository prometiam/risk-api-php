<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

/** Monitoring of companies with webhooks. Managing monitored companies costs no credits. */
final class Monitor extends ResourceGroup
{
    /** GET /monitor. */
    public function list(): array
    {
        return $this->client->request('GET', '/monitor');
    }

    /** GET /monitor/{id}. */
    public function get(string|int $id): array
    {
        return $this->client->request('GET', '/monitor/' . self::seg($id));
    }

    /** POST /monitor. @param array<string,mixed> $body */
    public function create(array $body): array
    {
        return $this->client->request('POST', '/monitor', [], $body);
    }

    /** DELETE /monitor/{id}. */
    public function remove(string|int $id): array
    {
        return $this->client->request('DELETE', '/monitor/' . self::seg($id));
    }
}
