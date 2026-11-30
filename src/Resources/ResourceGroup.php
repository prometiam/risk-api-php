<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Resources;

use Prometiam\RiskApi\PrometiamClient;

/** Base of the resource groups: a thin wrapper over PrometiamClient::request(). Every method returns the decoded API envelope. */
abstract class ResourceGroup
{
    public function __construct(protected readonly PrometiamClient $client)
    {
    }

    protected static function seg(string|int $s): string
    {
        return rawurlencode((string) $s);
    }
}
