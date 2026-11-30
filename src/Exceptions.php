<?php

declare(strict_types=1);

namespace Prometiam\RiskApi;

/** Base of every error the client raises for an API answer. Carries the HTTP status, the API's error code and the decoded body. */
class PrometiamException extends \RuntimeException
{
    /** @param mixed $body the decoded JSON body (null when the answer was not JSON) */
    public function __construct(string $message, public readonly int $status, public readonly string $errorCode, public readonly mixed $body = null)
    {
        parent::__construct($message, $status);
    }
}

/** 401, and a 403 that is not upgrade_required. */
class AuthException extends PrometiamException
{
}

/** 400 and 422 (`validation_error` and friends). */
class ValidationException extends PrometiamException
{
}

/** 404: no such company, record or key. */
class NotFoundException extends PrometiamException
{
}

/** 409, for example `ambiguous_company_number`: the candidates are in `$body`. */
class ConflictException extends PrometiamException
{
}

/** 429: per-minute, daily or monthly limit. `$retryAfter` is in seconds. */
class RateLimitException extends PrometiamException
{
    public readonly ?int $maxItemsNow;

    public function __construct(string $message, int $status, string $errorCode, mixed $body, public readonly float $retryAfter)
    {
        parent::__construct($message, $status, $errorCode, $body);
        $n = is_array($body) ? ($body['max_items_now'] ?? null) : null;
        $this->maxItemsNow = is_int($n) ? $n : null;
    }
}

/** 429 `batch_exceeds_quota`: the batch does not fit in the remaining quota; `$maxItemsNow` says how many items would. */
class BatchExceedsQuotaException extends RateLimitException
{
}

/** 403 `upgrade_required`: the scope is not in the plan, or the free-trial allowance for it is used up. */
class UpgradeRequiredException extends PrometiamException
{
    public readonly ?string $requiredScope;
    public readonly ?string $includedIn;
    public readonly ?string $price;
    public readonly ?string $upgradeUrl;
    /** @var array<string,mixed>|null */
    public readonly ?array $trialAllowance;

    public function __construct(string $message, int $status, string $errorCode, mixed $body = null)
    {
        parent::__construct($message, $status, $errorCode, $body);
        $b = is_array($body) ? $body : [];
        $this->requiredScope = $b['required_scope'] ?? null;
        $this->includedIn = $b['included_in'] ?? null;
        $this->price = isset($b['price']) ? (string) $b['price'] : null;
        $this->upgradeUrl = $b['upgrade_url'] ?? null;
        $this->trialAllowance = is_array($b['trial_allowance'] ?? null) ? $b['trial_allowance'] : null;
    }
}

/** 5xx, or any other status the API answers with. */
class ServerException extends PrometiamException
{
}

/** The request never got an answer: DNS, TLS, connection or timeout. */
class ConnectionException extends \RuntimeException
{
}
