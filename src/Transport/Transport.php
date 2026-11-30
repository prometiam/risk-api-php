<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Transport;

/** One HTTP round trip. Implement it to use another HTTP stack; Psr18Transport adapts any PSR-18 client. */
interface Transport
{
    /**
     * @param array<string,string> $headers request headers, name => value
     * @return array{status:int, headers:array<string,string>, body:string} response headers keyed by lower-case name
     * @throws \Prometiam\RiskApi\ConnectionException when no answer came back
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): array;
}
