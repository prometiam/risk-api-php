<?php

declare(strict_types=1);

namespace Prometiam\RiskApi;

use Generator;
use InvalidArgumentException;
use Prometiam\RiskApi\Resources\Companies;
use Prometiam\RiskApi\Resources\Directors;
use Prometiam\RiskApi\Resources\Events;
use Prometiam\RiskApi\Resources\Insolvency;
use Prometiam\RiskApi\Resources\Lei;
use Prometiam\RiskApi\Resources\Monitor;
use Prometiam\RiskApi\Resources\People;
use Prometiam\RiskApi\Resources\Procurement;
use Prometiam\RiskApi\Resources\Records;
use Prometiam\RiskApi\Resources\Sanctions;
use Prometiam\RiskApi\Transport\CurlTransport;
use Prometiam\RiskApi\Transport\Transport;

/**
 * Prometiam Risk Intelligence API client.
 *
 *     $api = new PrometiamClient(['apiKey' => getenv('PROMETIAM_API_KEY')]);
 *     $res = $api->companies->search(['name' => 'Inditex', 'country' => 'ES']);
 *     $res['data'][0]['company_name'];
 *
 * Every method returns the decoded API envelope (`data`, `pagination`, `meta`) untouched, so the fields documented at
 * https://www.prometiam.com/risk-api/docs are exactly what you get. A failure throws a typed exception (Exceptions.php); 429 and 5xx
 * answers are retried, honouring Retry-After. The credit headers of the last answer are in lastResponse().
 */
final class PrometiamClient
{
    public const DEFAULT_BASE_URL = 'https://api.prometiam.com/functions/v1/risk-api';
    public const SDK_VERSION = '0.1.0';

    public readonly string $baseUrl;
    public readonly Companies $companies;
    public readonly People $people;
    public readonly Events $events;
    public readonly Sanctions $sanctions;
    public readonly Procurement $procurement;
    public readonly Insolvency $insolvency;
    public readonly Records $records;
    public readonly Directors $directors;
    public readonly Lei $lei;
    public readonly Monitor $monitor;

    private readonly string $apiKey;
    private readonly Transport $transport;
    private readonly int $maxRetries;
    private readonly float $timeout;
    /** @var callable(int): void */
    private $sleep;
    private ?ApiResponse $last = null;

    /**
     * @param array{apiKey:string, baseUrl?:string, transport?:Transport, maxRetries?:int, timeout?:float|int, sleep?:callable(int):void} $options
     *   `timeout` is in seconds (default 30); `maxRetries` counts retries on 429 and 5xx (default 2); `sleep` takes milliseconds (tests).
     */
    public function __construct(array $options)
    {
        $key = $options['apiKey'] ?? '';
        if (!is_string($key) || $key === '') {
            throw new InvalidArgumentException('PrometiamClient: apiKey is required (rk_live_...)');
        }
        $this->apiKey = $key;
        $this->baseUrl = rtrim($options['baseUrl'] ?? self::DEFAULT_BASE_URL, '/');
        $this->transport = $options['transport'] ?? new CurlTransport();
        $this->maxRetries = max(0, (int) ($options['maxRetries'] ?? 2));
        $this->timeout = (float) ($options['timeout'] ?? 30);
        $this->sleep = $options['sleep'] ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
        $this->companies = new Companies($this);
        $this->people = new People($this);
        $this->events = new Events($this);
        $this->sanctions = new Sanctions($this);
        $this->procurement = new Procurement($this);
        $this->insolvency = new Insolvency($this);
        $this->records = new Records($this);
        $this->directors = new Directors($this);
        $this->lei = new Lei($this);
        $this->monitor = new Monitor($this);
    }

    /** Status, headers and credit headers of the last answer (success or error); null before the first call. */
    public function lastResponse(): ?ApiResponse
    {
        return $this->last;
    }

    /**
     * Low-level call: builds the URL, sends the key, retries 429 and 5xx, throws typed exceptions.
     *
     * @param array<string,scalar|null> $query null and '' are left out, booleans are sent as true/false
     * @param mixed $body JSON-encoded when not null
     * @return array<string,mixed> the decoded envelope
     */
    public function request(string $method, string $path, array $query = [], mixed $body = null, ?string $idempotencyKey = null): array
    {
        $params = [];
        foreach ($query as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $params[$k] = is_bool($v) ? ($v ? 'true' : 'false') : $v;
        }
        $url = $this->baseUrl . $path . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
        $headers = ['Authorization' => 'Bearer ' . $this->apiKey, 'Accept' => 'application/json', 'User-Agent' => 'prometiam-risk-api-php/' . self::SDK_VERSION];
        $payload = null;
        if ($body !== null) {
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $headers['Content-Type'] = 'application/json';
        }
        // Batch POST endpoints only: a replay of the same key and request within 24 h returns the stored answer, free.
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $attempt = 0;
        while (true) {
            $res = $this->transport->send($method, $url, $headers, $payload, $this->timeout);
            $this->last = new ApiResponse($res['status'], $res['headers']);
            $text = $res['body'];
            $json = $text !== '' ? json_decode($text, true) : null;
            if ($res['status'] >= 200 && $res['status'] < 300) {
                return is_array($json) ? $json : [];
            }
            $err = self::errorFromResponse($res['status'], $res['headers']['retry-after'] ?? null, $json, $text);
            if (($res['status'] === 429 || $res['status'] >= 500) && $attempt < $this->maxRetries) {
                $attempt++;
                $ra = $err instanceof RateLimitException ? $err->retryAfter : 0;
                ($this->sleep)((int) min($ra > 0 ? $ra * 1000 : 500 * 2 ** $attempt, 60000));
                continue;
            }
            throw $err;
        }
    }

    /**
     * Iterate the pages of a cursor-paginated GET endpoint: `foreach ($api->paginate('/people/search', ['name' => 'garcia']) as $rows) { ... }`.
     * Each step yields the `data` rows of one page.
     *
     * @param array<string,scalar|null> $query
     * @return Generator<int, list<array<string,mixed>>>
     */
    public function paginate(string $path, array $query = [], ?int $maxPages = null): Generator
    {
        $cursor = $query['cursor'] ?? null;
        $pages = 0;
        do {
            $page = $this->request('GET', $path, ['cursor' => $cursor] + $query);
            yield $page['data'] ?? [];
            $cursor = !empty($page['pagination']['has_more']) ? ($page['pagination']['next_cursor'] ?? null) : null;
            $pages++;
        } while ($cursor && ($maxPages === null || $pages < $maxPages));
    }

    /** GET /vat/{vatNumber}: VIES validation. */
    public function vat(string $vatNumber): array
    {
        return $this->request('GET', '/vat/' . rawurlencode($vatNumber));
    }

    /**
     * GET /einvoicing/check: an offline check of one e-invoicing reference (`type` and `reference`: well formed, check digits match, never
     * that it exists or is registered), or a company's e-invoicing identifiers looked up (`country` with `company_number` or `vat`). 1 credit.
     *
     * @param array{type?:string, reference?:string, country?:string, company_number?:string, vat?:string} $params
     */
    public function einvoicingCheck(array $params): array
    {
        return $this->request('GET', '/einvoicing/check', $params);
    }

    /** GET /coverage: what the API holds, per country and dataset. */
    public function coverage(): array
    {
        return $this->request('GET', '/coverage');
    }

    /** GET /account: the key's plan, limits and credits used. */
    public function account(): array
    {
        return $this->request('GET', '/account');
    }

    /** @param mixed $body decoded JSON of the answer */
    public static function errorFromResponse(int $status, ?string $retryAfterHeader, mixed $body, string $rawText): PrometiamException
    {
        $b = is_array($body) ? $body : [];
        $err = is_array($b['error'] ?? null) ? $b['error'] : [];
        $code = (string) ($err['code'] ?? $b['code'] ?? ($status === 429 ? 'rate_limit_exceeded' : ($status >= 500 ? 'server_error' : 'error')));
        $message = (string) ($err['message'] ?? $b['message'] ?? ($rawText !== '' ? substr($rawText, 0, 200) : "HTTP {$status}"));
        if ($status === 401) {
            return new AuthException($message, $status, $code, $body);
        }
        if ($status === 403 && $code === 'upgrade_required') {
            return new UpgradeRequiredException($message, $status, $code, $body);
        }
        if ($status === 403) {
            return new AuthException($message, $status, $code, $body);
        }
        if ($status === 404) {
            return new NotFoundException($message, $status, $code, $body);
        }
        if ($status === 409) {
            return new ConflictException($message, $status, $code, $body);
        }
        if ($status === 400 || $status === 422) {
            return new ValidationException($message, $status, $code, $body);
        }
        if ($status === 429) {
            $parse = static fn (mixed $v): ?float => ($v !== null && $v !== '' && is_numeric($v) && (float) $v >= 0) ? (float) $v : null;
            $retryAfter = $parse($retryAfterHeader) ?? $parse($b['retry_after_seconds'] ?? null) ?? 60.0;
            return $code === 'batch_exceeds_quota'
                ? new BatchExceedsQuotaException($message, $status, $code, $body, $retryAfter)
                : new RateLimitException($message, $status, $code, $body, $retryAfter);
        }
        return new ServerException($message, $status, $code, $body);
    }
}
