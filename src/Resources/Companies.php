<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

final class Companies extends ResourceGroup
{
    /**
     * GET /companies/search: by name (fuzzy, with match_score) or by company_number, nif, siren, vat; `country` picks the register.
     * Also status, status_group, founded_after, ... as documented. 1 credit.
     *
     * @param array<string,scalar|null> $query
     */
    public function search(array $query): array
    {
        return $this->client->request('GET', '/companies/search', $query);
    }

    /**
     * GET /companies/{id}: full detail by Prometiam id; `include` adds risk_flags, insolvency, procurement, lei or all. 1 credit.
     *
     * @param array<string,scalar|null> $query
     */
    public function get(string|int $id, array $query = []): array
    {
        return $this->client->request('GET', '/companies/' . self::seg($id), $query);
    }

    /**
     * GET /companies/{country}/{company_number}: one company by the register's own number (1 credit). 404 when none;
     * ConflictException (409 `ambiguous_company_number`, candidates in `body`) when several carry it (US registers, a German register entry).
     *
     * @param array<string,scalar|null> $query
     */
    public function getByNumber(string $country, string $companyNumber, array $query = []): array
    {
        return $this->client->request('GET', '/companies/' . self::seg($country) . '/' . self::seg($companyNumber), $query);
    }

    /**
     * GET /companies/by-identifier: one company from a VAT number, an LEI or a company number (needs `country`). 1 credit.
     *
     * @param array<string,scalar|null> $query
     */
    public function byIdentifier(array $query): array
    {
        return $this->client->request('GET', '/companies/by-identifier', $query);
    }

    /**
     * GET /companies/{id}/financials: annual accounts as filed (Scale plan and above; 10 calls a month on lower plans). 5 credits a company.
     * `years` 1-10, `statement_type`, `currency`, `convert_to`, `include` => 'lines', `include_superseded`.
     *
     * @param array<string,scalar|null> $params
     */
    public function financials(string|int $id, array $params = []): array
    {
        return $this->client->request('GET', '/companies/' . self::seg($id) . '/financials', $params);
    }

    /**
     * GET /companies/check: one company checked in one call: its record with officers, owners and group exposure, its corporate insolvency
     * notices and its name against the sanctions lists. Credits by the parts that ran (record 1, insolvency 2, sanctions 3, name search 1).
     *
     * @param array<string,scalar|null> $query
     */
    public function check(array $query): array
    {
        return $this->client->request('GET', '/companies/check', $query);
    }

    /**
     * GET /companies/{id}/group: the corporate group of a company (GLEIF Level 2 relationship records): the group head, the countries with
     * their company counts and a page of the group's companies. 2 credits; an empty answer is free.
     *
     * @param array<string,scalar|null> $params
     */
    public function group(string|int $id, array $params = []): array
    {
        return $this->client->request('GET', '/companies/' . self::seg($id) . '/group', $params);
    }

    /**
     * POST /companies/lookup: up to 100 identifiers or names in one call; every item counts as one request.
     * An over-quota batch is refused up front with BatchExceedsQuotaException (`maxItemsNow`). `$idempotencyKey` makes a retry of the
     * same batch free and safe to repeat.
     *
     * @param list<array<string,mixed>> $items e.g. [['country' => 'ES', 'company_number' => 'A28015865'], ['country' => 'FR', 'siren' => '552032534']]
     */
    public function lookup(array $items, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/companies/lookup', [], ['items' => array_values($items)], $idempotencyKey);
    }
}
