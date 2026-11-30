# prometiam/risk-api

Official PHP client for the [Prometiam Risk Intelligence API](https://www.prometiam.com/risk-api/docs?utm_source=packagist-sdk&utm_medium=readme): company registry data, company search and batch lookup, corporate events, corporate insolvency notices, sanctions screening, VAT and LEI lookups, monitoring and filed financial statements. `GET /coverage` lists the countries and datasets that are live. A Laravel validation rule for company identifiers is included.

PHP 8.1 or later, `ext-curl` and `ext-json`, nothing else.

```bash
composer require prometiam/risk-api
```

## Authentication

Create a key (`rk_live_...`) at [prometiam.com/signup](https://www.prometiam.com/signup) and pass it to the client; it is sent as `Authorization: Bearer <key>`. Keep it in the environment, never in the code.

```php
use Prometiam\RiskApi\PrometiamClient;

$api = new PrometiamClient(['apiKey' => getenv('PROMETIAM_API_KEY')]);
```

Options: `baseUrl`, `timeout` (seconds, default 30), `maxRetries` (default 2), `transport` (see below).

Every method returns the API envelope as an array, exactly as documented (`data`, `pagination`, `meta`): nothing is renamed or hidden.

## Five examples

**1. A company you know: one call by its register number** (1 credit; a number not found is a free 404)

```php
$res = $api->companies->getByNumber('ES', 'A28015865', ['include' => 'risk_flags,insolvency']);
echo $res['data']['company_name'];
```

**2. Search by name, best match first**

```php
$res = $api->companies->search(['name' => 'Inditex', 'country' => 'ES']);
foreach ($res['data'] as $company) {
    echo $company['company_name'], ' ', $company['company_number'], ' ', $company['match_score'], "\n";
}
```

**3. A batch in one HTTP call** (every item counts as one request; an over-quota batch is refused up front)

```php
$lookup = $api->companies->lookup([
    ['country' => 'ES', 'company_number' => 'A46103834'],
    ['country' => 'FR', 'siren' => '552032534'],
    ['country' => 'ES', 'name' => 'Inditex'],   // best fuzzy match, with match_score
], idempotencyKey: 'onboarding-2026-11-14');     // a retry of the same batch is free

foreach ($lookup['data'] as $r) {
    echo $r['status'], ' ', $r['company']['company_name'] ?? '-', "\n";
}
```

**4. Screen counterparties against sanctions lists and check insolvency notices**

```php
$screen = $api->sanctions->screenBatch(['Acme Trading Ltd', 'Jane Doe'], ['group' => 'entity']);
$flagged = array_filter($screen['data'], fn ($r) => $r['status'] === 'match');

$distress = $api->insolvency->check([['country' => 'FR', 'company_number' => '917499519']]);
```

**5. Page through a long result**

```php
foreach ($api->paginate('/people/search', ['name' => 'garcia', 'country' => 'ES', 'limit' => 50]) as $rows) {
    foreach ($rows as $person) {
        echo $person['full_name'], "\n";
    }
}
```

The other methods mirror the TypeScript and Python SDKs: `companies->get`, `byIdentifier`, `check`, `group`, `financials`; `people->search`, `get`; `events->search`, `timeline`, `get`; `sanctions->screen`, `entity`, `changes`, `watchlistList`, `watchlistAdd`, `watchlistRemove`; `procurement->awards`, `buyer`, `buyers`, `relationship`; `insolvency->search`; `records->search`, `get`; `directors->network`; `lei->get`, `relationships`, `search`; `monitor->list`, `get`, `create`, `remove`; `vat()`, `einvoicingCheck()`, `coverage()`, `account()`. Parameters and the limits of each dataset are in the [API docs](https://www.prometiam.com/risk-api/docs?utm_source=packagist-sdk&utm_medium=readme); a call outside a country's scope returns the API's own error.

## Errors

A failed call throws a typed exception; all extend `Prometiam\RiskApi\PrometiamException` and carry `status`, `errorCode` (the API's error code) and `body` (the decoded answer).

| Exception | When |
|---|---|
| `AuthException` | 401, or a 403 that is not `upgrade_required` |
| `ValidationException` | 400 and 422 (for example `validation_error`) |
| `NotFoundException` | 404 |
| `ConflictException` | 409 (`ambiguous_company_number`: candidates in `body`) |
| `UpgradeRequiredException` | 403 `upgrade_required`: `requiredScope`, `includedIn`, `price`, `upgradeUrl`, `trialAllowance` |
| `RateLimitException` | 429: `retryAfter` (seconds), `maxItemsNow` |
| `BatchExceedsQuotaException` | 429 `batch_exceeds_quota` (a `RateLimitException`): `maxItemsNow` says how many items would fit |
| `ServerException` | 5xx and any other status |
| `ConnectionException` | no answer: DNS, TLS, connection or timeout (not an API error) |

```php
use Prometiam\RiskApi\{BatchExceedsQuotaException, NotFoundException, RateLimitException};

try {
    $api->companies->getByNumber('ES', 'A00000000');
} catch (NotFoundException $e) {
    // no such company; free
} catch (BatchExceedsQuotaException $e) {
    // send at most $e->maxItemsNow items now
} catch (RateLimitException $e) {
    // already retried; wait $e->retryAfter seconds
}
```

429 and 5xx answers are retried automatically (twice by default), honouring `Retry-After` (at most 60 s a wait; without one, 1 s then 2 s). Other errors are never retried.

## Credits

A successful call costs credits and an error costs nothing; plans include monthly credits. The cost of the last call and what is left are in the response headers, exposed by `lastResponse()` (success or error):

```php
$api->companies->search(['name' => 'Inditex', 'country' => 'ES']);
$last = $api->lastResponse();
$last->creditsCost();          // X-Credits-Cost
$last->rateLimitRemaining();   // X-RateLimit-Remaining: credits left this month
$last->rateLimitLimit();       // X-RateLimit-Limit
$last->idempotentReplayed();   // true when an Idempotency-Key replay answered (free)
$api->account();               // the key's plan, limits and credits used
```

`$last->header('x-some-header')` reads any header (names are case-insensitive).

## Laravel validation rule

`Prometiam\RiskApi\Laravel\CompanyIdRule` checks that a field is a well-formed company identifier, offline (shape and check digit, no API call, no credit). Install the validators next to the SDK (the SDK only suggests them, so it installs without Laravel):

```bash
composer require prometiam/company-id-validators
```

```php
use Prometiam\RiskApi\Laravel\CompanyIdRule;

$request->validate([
    'company_id' => ['required', new CompanyIdRule('ES')],            // a country: any identifier type it has
    'siren'      => ['required', new CompanyIdRule('fr-siren')],      // one validator id
    'any_id'     => ['required', CompanyIdRule::for('auto')],         // guess among the European types
    'cvr'        => ['required', CompanyIdRule::for('DK')->strict()], // refuse an advisory check-digit mismatch too
]);
```

Requires Laravel 10 or later. A well-formed number proves nothing about a company; a lookup in the register does. By default a number whose register check digit is only advisory (HR MBS, DK, SK, RO, CA, IL, TW, CZ, UA, EC) passes with a mismatch; `strict()` refuses it. The same validators are usable without Laravel: `Prometiam\CompanyIdValidators\CompanyIdValidators::validate('es-nif', 'A28015865')`.

## Your own HTTP client

The default transport is `ext-curl`. To use Guzzle, Symfony HttpClient or any PSR-18 client, install `psr/http-client` and `psr/http-factory` with it and pass a transport:

```php
use Prometiam\RiskApi\Transport\Psr18Transport;

$api = new PrometiamClient([
    'apiKey' => getenv('PROMETIAM_API_KEY'),
    'transport' => new Psr18Transport($psr18Client, $requestFactory, $streamFactory),
]);
```

Set timeouts on your own client; `Psr18Transport` cannot. Implement `Prometiam\RiskApi\Transport\Transport` to plug in anything else.

## Tests

`php tests/run.php`: a fake transport, no network and no API key.

## Licence

MIT.
