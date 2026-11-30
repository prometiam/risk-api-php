<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Transport;

use Prometiam\RiskApi\ConnectionException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends the requests through any PSR-18 client (Guzzle, Symfony HttpClient, ...). Needs psr/http-client and psr/http-factory,
 * which this package does not require: install them with the client you pass in. The timeout is the client's own to set.
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        $req = $this->requests->createRequest($method, $url);
        foreach ($headers as $k => $v) {
            $req = $req->withHeader($k, $v);
        }
        if ($body !== null) {
            $req = $req->withBody($this->streams->createStream($body));
        }
        try {
            $res = $this->client->sendRequest($req);
        } catch (ClientExceptionInterface $e) {
            throw new ConnectionException($e->getMessage(), 0, $e);
        }
        $out = [];
        foreach ($res->getHeaders() as $k => $vals) {
            $out[strtolower((string) $k)] = implode(', ', $vals);
        }
        return ['status' => $res->getStatusCode(), 'headers' => $out, 'body' => (string) $res->getBody()];
    }
}
