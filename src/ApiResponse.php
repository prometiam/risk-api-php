<?php

declare(strict_types=1);

namespace Prometiam\RiskApi;

/** The transport-level facts of the last answer: status, headers and the credit headers. See PrometiamClient::lastResponse(). */
final class ApiResponse
{
    /** @param array<string,string> $headers keyed by lower-case name */
    public function __construct(public readonly int $status, public readonly array $headers)
    {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    private function int(string $name): ?int
    {
        $v = $this->header($name);
        return $v !== null && is_numeric($v) ? (int) $v : null;
    }

    /** X-Credits-Cost: the credits this call cost (0 for an error or a free call). */
    public function creditsCost(): ?int
    {
        return $this->int('x-credits-cost');
    }

    /** X-RateLimit-Limit: the key's monthly allowance of credits. */
    public function rateLimitLimit(): ?int
    {
        return $this->int('x-ratelimit-limit');
    }

    /** X-RateLimit-Remaining: credits left of that allowance. */
    public function rateLimitRemaining(): ?int
    {
        return $this->int('x-ratelimit-remaining');
    }

    /** X-RateLimit-Reset, as the API sends it. */
    public function rateLimitReset(): ?string
    {
        return $this->header('x-ratelimit-reset');
    }

    /** True when an Idempotency-Key replay returned the stored answer (no credits spent). */
    public function idempotentReplayed(): bool
    {
        return strtolower((string) $this->header('idempotent-replayed')) === 'true';
    }
}
