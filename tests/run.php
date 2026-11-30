<?php

declare(strict_types=1);

// Self-contained test runner, no dependencies and no network:  php tests/run.php   (exit code 1 on any failure)
// A fake transport stands in for the API; the Laravel rule runs against a stub of Laravel's ValidationRule interface.

$src = __DIR__ . '/../src';
require "{$src}/Exceptions.php";
require "{$src}/ApiResponse.php";
require "{$src}/Transport/Transport.php";
require "{$src}/Transport/CurlTransport.php";
require "{$src}/Resources/ResourceGroup.php";
foreach (glob("{$src}/Resources/*.php") as $f) {
    require_once $f;
}
require "{$src}/PrometiamClient.php";

use Prometiam\RiskApi\AuthException;
use Prometiam\RiskApi\BatchExceedsQuotaException;
use Prometiam\RiskApi\ConflictException;
use Prometiam\RiskApi\ConnectionException;
use Prometiam\RiskApi\NotFoundException;
use Prometiam\RiskApi\PrometiamClient;
use Prometiam\RiskApi\PrometiamException;
use Prometiam\RiskApi\RateLimitException;
use Prometiam\RiskApi\ServerException;
use Prometiam\RiskApi\Transport\Transport;
use Prometiam\RiskApi\UpgradeRequiredException;
use Prometiam\RiskApi\ValidationException;

$failures = [];
$count = 0;
function check(bool $cond, string $msg): void
{
    global $failures, $count;
    $count++;
    if (!$cond) {
        $failures[] = $msg;
    }
}

final class FakeTransport implements Transport
{
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:?string}> */
    public array $requests = [];
    /** @var list<int> */
    public array $sleeps = [];
    /** @param list<array{status:int,headers?:array<string,string>,body?:mixed}|Throwable> $queue */
    public function __construct(public array $queue)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        $this->requests[] = compact('method', 'url', 'headers', 'body');
        $next = array_shift($this->queue) ?? ['status' => 200, 'body' => ['data' => []]];
        if ($next instanceof Throwable) {
            throw $next;
        }
        $b = $next['body'] ?? null;
        return ['status' => $next['status'], 'headers' => $next['headers'] ?? [], 'body' => $b === null ? '' : (is_string($b) ? $b : json_encode($b))];
    }
}

function client(array $queue, array $extra = []): array
{
    $t = new FakeTransport($queue);
    $c = new PrometiamClient(['apiKey' => 'rk_live_test', 'transport' => $t, 'sleep' => function (int $ms) use ($t): void {
        $t->sleeps[] = $ms;
    }] + $extra);
    return [$c, $t];
}

function raises(callable $fn, string $class): ?PrometiamException
{
    try {
        $fn();
    } catch (Throwable $e) {
        check($e instanceof $class, "expected {$class}, got " . get_class($e) . ': ' . $e->getMessage());
        return $e instanceof PrometiamException ? $e : null;
    }
    check(false, "expected {$class}, nothing thrown");
    return null;
}

// constructor
try {
    new PrometiamClient(['apiKey' => '']);
    check(false, 'an empty apiKey must throw');
} catch (InvalidArgumentException $e) {
    check(str_contains($e->getMessage(), 'apiKey is required'), 'apiKey message');
}

// URL, query, auth header, credit headers
[$c, $t] = client([['status' => 200, 'headers' => ['x-credits-cost' => '1', 'x-ratelimit-limit' => '1000', 'x-ratelimit-remaining' => '999', 'x-ratelimit-reset' => '2026-12-01T00:00:00Z', 'idempotent-replayed' => 'true'], 'body' => ['data' => [['company_name' => 'X']], 'meta' => []]]]);
$res = $c->companies->search(['name' => 'Inditex SA', 'country' => 'ES', 'limit' => 5, 'has_risk_flag' => true, 'nif' => null, 'cnae' => '']);
check($res['data'][0]['company_name'] === 'X', 'envelope returned untouched');
$r = $t->requests[0];
check($r['method'] === 'GET', 'GET');
check($r['url'] === 'https://api.prometiam.com/functions/v1/risk-api/companies/search?name=Inditex%20SA&country=ES&limit=5&has_risk_flag=true', 'url: ' . $r['url']);
check($r['headers']['Authorization'] === 'Bearer rk_live_test', 'bearer');
check(str_starts_with($r['headers']['User-Agent'], 'prometiam-risk-api-php/'), 'user agent');
check(!isset($r['headers']['Content-Type']) && $r['body'] === null, 'no body on GET');
$last = $c->lastResponse();
check($last->status === 200 && $last->creditsCost() === 1 && $last->rateLimitLimit() === 1000 && $last->rateLimitRemaining() === 999, 'credit headers');
check($last->rateLimitReset() === '2026-12-01T00:00:00Z' && $last->idempotentReplayed() === true, 'reset and replay headers');

// path segments are encoded
[$c, $t] = client([['status' => 200, 'body' => ['data' => []]]]);
$c->companies->getByNumber('ES', 'A 28/015865', ['include' => 'risk_flags']);
check($t->requests[0]['url'] === 'https://api.prometiam.com/functions/v1/risk-api/companies/ES/A%2028%2F015865?include=risk_flags', 'getByNumber url: ' . $t->requests[0]['url']);

// batch: body, idempotency key
[$c, $t] = client([['status' => 200, 'body' => ['data' => []]], ['status' => 200, 'body' => ['data' => []]], ['status' => 200, 'body' => ['data' => []]]]);
$c->companies->lookup([['country' => 'ES', 'company_number' => 'A28015865'], ['country' => 'FR', 'siren' => '552032534']], 'key-1');
check($t->requests[0]['method'] === 'POST' && str_ends_with($t->requests[0]['url'], '/companies/lookup'), 'lookup POST');
check(json_decode((string) $t->requests[0]['body'], true) === ['items' => [['country' => 'ES', 'company_number' => 'A28015865'], ['country' => 'FR', 'siren' => '552032534']]], 'lookup body');
check($t->requests[0]['headers']['Idempotency-Key'] === 'key-1' && $t->requests[0]['headers']['Content-Type'] === 'application/json', 'idempotency and content type');
$c->sanctions->screenBatch(['Acme Trading Ltd', ['name' => 'Jane Doe', 'dob' => '1970-01-01']], ['group' => 'entity', 'limit' => 5]);
check(json_decode((string) $t->requests[1]['body'], true) === ['group' => 'entity', 'limit' => 5, 'items' => [['name' => 'Acme Trading Ltd'], ['name' => 'Jane Doe', 'dob' => '1970-01-01']]], 'screenBatch body');
check(!isset($t->requests[1]['headers']['Idempotency-Key']), 'no idempotency key unless given');
$c->insolvency->check([['country' => 'FR', 'company_number' => '917499519']]);
check(str_ends_with($t->requests[2]['url'], '/insolvency/check'), 'insolvency check');

// retries: 429 honours Retry-After, then succeeds
[$c, $t] = client([['status' => 429, 'headers' => ['retry-after' => '2'], 'body' => ['error' => ['code' => 'rate_limit_exceeded', 'message' => 'slow down']]], ['status' => 200, 'body' => ['data' => [1]]]]);
$res = $c->account();
check($res['data'] === [1] && count($t->requests) === 2 && $t->sleeps === [2000], 'retry after 429: ' . json_encode($t->sleeps));

// retries: 5xx backs off 1 s then 2 s, then raises
[$c, $t] = client([['status' => 503, 'body' => 'down'], ['status' => 502, 'body' => ''], ['status' => 500, 'body' => ['error' => ['code' => 'server_error', 'message' => 'boom']]]]);
$e = raises(fn () => $c->coverage(), ServerException::class);
check(count($t->requests) === 3 && $t->sleeps === [1000, 2000], 'backoff: ' . json_encode($t->sleeps));
check($e !== null && $e->status === 500 && $e->errorCode === 'server_error' && $e->getMessage() === 'boom', 'server error fields');

// maxRetries 0: no retry
[$c, $t] = client([['status' => 500, 'body' => '']], ['maxRetries' => 0]);
raises(fn () => $c->account(), ServerException::class);
check(count($t->requests) === 1, 'no retry with maxRetries 0');

// batch_exceeds_quota carries max_items_now, is not retried beyond the limit, and Retry-After 0 is not 60 s
[$c, $t] = client(array_fill(0, 3, ['status' => 429, 'headers' => ['retry-after' => '0'], 'body' => ['error' => ['code' => 'batch_exceeds_quota', 'message' => 'too many'], 'max_items_now' => 12]]));
$e = raises(fn () => $c->companies->lookup([['name' => 'x']]), BatchExceedsQuotaException::class);
check($e instanceof RateLimitException && $e->maxItemsNow === 12 && $e->retryAfter === 0.0 && $e->errorCode === 'batch_exceeds_quota', 'batch exceeds quota fields');
check($t->sleeps === [1000, 2000], 'Retry-After 0 falls back to the backoff: ' . json_encode($t->sleeps));

// a plain 429 without a Retry-After header waits 60 s at most
$e = PrometiamClient::errorFromResponse(429, null, ['error' => ['code' => 'quota_exceeded', 'message' => 'm']], '');
check($e instanceof RateLimitException && !($e instanceof BatchExceedsQuotaException) && $e->retryAfter === 60.0 && $e->maxItemsNow === null, '429 defaults');
check(PrometiamClient::errorFromResponse(429, null, ['retry_after_seconds' => 7], '')->retryAfter === 7.0, 'retry_after_seconds in the body');

// typed errors by status and code, no retry
$map = [[401, AuthException::class], [403, AuthException::class], [404, NotFoundException::class], [400, ValidationException::class], [422, ValidationException::class], [409, ConflictException::class]];
foreach ($map as [$status, $class]) {
    [$c, $t] = client([['status' => $status, 'body' => ['error' => ['code' => 'some_code', 'message' => 'msg']]]]);
    $e = raises(fn () => $c->account(), $class);
    check(count($t->requests) === 1 && $e !== null && $e->status === $status && $e->errorCode === 'some_code' && $e->getMessage() === 'msg', "{$status} fields");
}
[$c] = client([['status' => 403, 'body' => ['error' => ['code' => 'upgrade_required', 'message' => 'Scale plan needed'], 'required_scope' => 'financials', 'included_in' => 'scale', 'price' => 'EUR 99.99/month', 'upgrade_url' => 'https://www.prometiam.com/pricing', 'trial_allowance' => ['scope' => 'financials', 'used' => 10, 'limit' => 10, 'resets_on' => '2026-12-01']]]]);
$e = raises(fn () => $c->companies->financials(5), UpgradeRequiredException::class);
check($e instanceof UpgradeRequiredException && $e->requiredScope === 'financials' && $e->includedIn === 'scale' && $e->trialAllowance['used'] === 10, 'upgrade required fields');
[$c] = client([['status' => 400, 'body' => 'not json at all']]);
$e = raises(fn () => $c->account(), ValidationException::class);
check($e !== null && $e->getMessage() === 'not json at all' && $e->errorCode === 'error', 'non-JSON error body');

// the last response of a failed call still has its headers
[$c] = client([['status' => 404, 'headers' => ['x-credits-cost' => '0'], 'body' => ['error' => ['code' => 'not_found', 'message' => 'no']]]]);
raises(fn () => $c->companies->getByNumber('ES', 'X'), NotFoundException::class);
check($c->lastResponse()->status === 404 && $c->lastResponse()->creditsCost() === 0, 'lastResponse after an error');

// transport failures surface as ConnectionException
[$c] = client([new ConnectionException('timeout')]);
try {
    $c->account();
    check(false, 'ConnectionException expected');
} catch (ConnectionException $e) {
    check($e->getMessage() === 'timeout', 'connection exception');
}

// pagination
[$c, $t] = client([
    ['status' => 200, 'body' => ['data' => [['id' => 1], ['id' => 2]], 'pagination' => ['count' => 2, 'has_more' => true, 'next_cursor' => 'o:2']]],
    ['status' => 200, 'body' => ['data' => [['id' => 3]], 'pagination' => ['count' => 1, 'has_more' => false, 'next_cursor' => null]]],
]);
$ids = [];
foreach ($c->paginate('/people/search', ['name' => 'garcia', 'limit' => 2]) as $rows) {
    foreach ($rows as $row) {
        $ids[] = $row['id'];
    }
}
check($ids === [1, 2, 3] && count($t->requests) === 2, 'paginate yields every page');
check(str_contains($t->requests[0]['url'], 'name=garcia') && !str_contains($t->requests[0]['url'], 'cursor') && str_contains($t->requests[1]['url'], 'cursor=o%3A2'), 'paginate cursors: ' . $t->requests[1]['url']);

// the rest of the surface hits the documented paths
$table = [
    [fn ($c) => $c->companies->get(7), '/companies/7'],
    [fn ($c) => $c->companies->byIdentifier(['vat' => 'ESA28015865']), '/companies/by-identifier?vat=ESA28015865'],
    [fn ($c) => $c->companies->financials(7, ['years' => 2]), '/companies/7/financials?years=2'],
    [fn ($c) => $c->companies->check(['country' => 'ES', 'company_number' => 'A28015865']), '/companies/check?country=ES&company_number=A28015865'],
    [fn ($c) => $c->companies->group(7, ['limit' => 10]), '/companies/7/group?limit=10'],
    [fn ($c) => $c->einvoicingCheck(['type' => 'x', 'reference' => 'y']), '/einvoicing/check?type=x&reference=y'],
    [fn ($c) => $c->people->search(['name' => 'x']), '/people/search?name=x'],
    [fn ($c) => $c->people->get(3), '/people/3'],
    [fn ($c) => $c->events->search(['country' => 'ES']), '/company-events/search?country=ES'],
    [fn ($c) => $c->events->timeline(['company_number' => '1']), '/company-events/timeline?company_number=1'],
    [fn ($c) => $c->events->get(9), '/company-events/records/9'],
    [fn ($c) => $c->sanctions->screen(['name' => 'x']), '/sanctions/screen?name=x'],
    [fn ($c) => $c->sanctions->entity(4), '/sanctions/entity/4'],
    [fn ($c) => $c->sanctions->changes(), '/sanctions/changes'],
    [fn ($c) => $c->sanctions->watchlistList(), '/sanctions/watchlist'],
    [fn ($c) => $c->procurement->awards(['nif' => 'A1']), '/procurement/awards?nif=A1'],
    [fn ($c) => $c->procurement->buyer('b/1'), '/procurement/buyer/b%2F1'],
    [fn ($c) => $c->procurement->buyers(['country' => 'ES']), '/procurement/buyers?country=ES'],
    [fn ($c) => $c->procurement->relationship(['buyer' => '1']), '/procurement/relationship?buyer=1'],
    [fn ($c) => $c->insolvency->search(['name' => 'x']), '/insolvency/search?name=x'],
    [fn ($c) => $c->records->search(['q' => 'x']), '/search?q=x'],
    [fn ($c) => $c->records->get(2), '/records/2'],
    [fn ($c) => $c->directors->network(['person_id' => '1']), '/directors/network?person_id=1'],
    [fn ($c) => $c->lei->get('529900T8BM49AURSDO55'), '/lei/529900T8BM49AURSDO55'],
    [fn ($c) => $c->lei->relationships('529900T8BM49AURSDO55'), '/lei/529900T8BM49AURSDO55/relationships'],
    [fn ($c) => $c->lei->search(['name' => 'x']), '/lei/search?name=x'],
    [fn ($c) => $c->monitor->list(), '/monitor'],
    [fn ($c) => $c->monitor->get(5), '/monitor/5'],
    [fn ($c) => $c->vat('ESA28015865'), '/vat/ESA28015865'],
    [fn ($c) => $c->coverage(), '/coverage'],
    [fn ($c) => $c->account(), '/account'],
];
foreach ($table as [$call, $path]) {
    [$c, $t] = client([['status' => 200, 'body' => ['data' => []]]]);
    $call($c);
    check($t->requests[0]['method'] === 'GET' && $t->requests[0]['url'] === PrometiamClient::DEFAULT_BASE_URL . $path, "GET {$path}: " . $t->requests[0]['url']);
}
foreach ([
    [fn ($c) => $c->monitor->create(['company_id' => 1]), 'POST', '/monitor'],
    [fn ($c) => $c->monitor->remove(5), 'DELETE', '/monitor/5'],
    [fn ($c) => $c->sanctions->watchlistAdd(['name' => 'x']), 'POST', '/sanctions/watchlist'],
    [fn ($c) => $c->sanctions->watchlistRemove(5), 'DELETE', '/sanctions/watchlist/5'],
] as [$call, $method, $path]) {
    [$c, $t] = client([['status' => 200, 'body' => ['data' => []]]]);
    $call($c);
    check($t->requests[0]['method'] === $method && $t->requests[0]['url'] === PrometiamClient::DEFAULT_BASE_URL . $path, "{$method} {$path}");
}

// the Laravel rule, against a stub of Laravel's interface and the sibling validators package when it is there
$validators = getenv('PROMETIAM_VALIDATORS') ?: __DIR__ . '/../../php-validators/src/CompanyIdValidators.php';
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}
if (!class_exists(\Prometiam\CompanyIdValidators\CompanyIdValidators::class) && is_file($validators)) {
    require $validators;
}
if (!interface_exists('Illuminate\Contracts\Validation\ValidationRule')) {
    require __DIR__ . '/stubs/ValidationRule.php';
}
require "{$src}/Laravel/CompanyIdRule.php";
if (class_exists(\Prometiam\CompanyIdValidators\CompanyIdValidators::class)) {
    $run = static function (\Prometiam\RiskApi\Laravel\CompanyIdRule $rule, mixed $value): ?string {
        $msg = null;
        $rule->validate('company_id', $value, function (string $m) use (&$msg): void {
            $msg = $m;
        });
        return $msg;
    };
    $rule = new \Prometiam\RiskApi\Laravel\CompanyIdRule('ES');
    check($run($rule, 'A28015865') === null, 'rule: valid Spanish CIF passes');
    check($run($rule, 'A28015866') === 'Control character should be 5 or E, not 6.', 'rule: bad control character fails with the reason');
    check($run($rule, ['x']) !== null, 'rule: an array fails');
    check($run(new \Prometiam\RiskApi\Laravel\CompanyIdRule('es-nif'), 'A28015865') === null, 'rule: by validator id');
    check($run(\Prometiam\RiskApi\Laravel\CompanyIdRule::for('fr'), '552 032 534') === null && $run(\Prometiam\RiskApi\Laravel\CompanyIdRule::for('FR'), '55203253400646') === null, 'rule: France takes a SIREN or a SIRET');
    check($run(\Prometiam\RiskApi\Laravel\CompanyIdRule::for('FR'), '552032535') !== null, 'rule: France refuses a near miss');
    check($run(new \Prometiam\RiskApi\Laravel\CompanyIdRule('auto'), '552032534') === null, 'rule: auto');
    check($run(new \Prometiam\RiskApi\Laravel\CompanyIdRule('dk-cvr'), '24256791') === null, 'rule: an advisory mismatch passes by default');
    check($run((new \Prometiam\RiskApi\Laravel\CompanyIdRule('dk-cvr'))->strict(), '24256791') !== null, 'rule: strict refuses an advisory mismatch');
    try {
        new \Prometiam\RiskApi\Laravel\CompanyIdRule('ZZ');
        check(false, 'rule: an unknown country must throw');
    } catch (InvalidArgumentException) {
        check(true, '');
    }
} else {
    echo "skipped the Laravel rule tests: prometiam/company-id-validators is not installed\n";
}

if ($failures) {
    fwrite(STDERR, count($failures) . " of {$count} checks failed:\n" . implode("\n", $failures) . "\n");
    exit(1);
}
echo "ok, {$count} checks\n";
