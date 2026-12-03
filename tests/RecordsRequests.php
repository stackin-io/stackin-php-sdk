<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use ReflectionProperty;
use Stackin\Client;

trait RecordsRequests
{
    /** @var list<array{request: Request}> */
    private array $sent = [];

    private static function base(): string
    {
        return 'https://sdk.test/api/v1';
    }

    /**
     * @template T of Client
     * @param T $client
     * @return T
     */
    private function answering(Client $client, Response $response): Client
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::history($this->sent));

        $property = new ReflectionProperty(Client::class, 'http');
        $property->setAccessible(true);
        $property->setValue($client, new HttpClient([
            'handler' => $stack,
            'http_errors' => false,
        ]));

        return $client;
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function json(array $body, int $status = 200): Response
    {
        return new Response($status, [], (string) json_encode($body));
    }

    private function request(): Request
    {
        $this->assertCount(1, $this->sent);

        return $this->sent[0]['request'];
    }

    private function url(): string
    {
        $uri = $this->request()->getUri();

        return $uri->getScheme() . '://' . $uri->getHost() . $uri->getPath();
    }

    /**
     * @return array<string, mixed>
     */
    private function query(): array
    {
        parse_str($this->request()->getUri()->getQuery(), $query);

        /** @var array<string, mixed> $query */
        return $query;
    }

    /**
     * @return list<array{int}>
     */
    public static function refusedStatuses(): array
    {
        return [[401], [403], [404]];
    }
}
