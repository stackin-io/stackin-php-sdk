<?php

declare(strict_types=1);

namespace Stackin\Tests;

use DateTimeImmutable;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Stackin\Client;
use Stackin\Errors\ApiError;
use Stackin\Invoice;
use Stackin\OAuth;
use Stackin\OAuthLock;

final class OAuthTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $sent = [];

    /**
     * @param list<Response> $responses
     */
    private function queue(Client $client, array $responses): void
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));

        $property = new ReflectionProperty(Client::class, 'http');
        $property->setAccessible(true);
        $property->setValue($client, new HttpClient([
            'handler' => $stack,
            'http_errors' => false,
        ]));
    }

    private static function token(string $access, string $refresh, int $expiresIn = 3600): Response
    {
        return new Response(200, [], (string) json_encode([
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => $expiresIn,
            'refresh_token' => $refresh,
        ]));
    }

    private static function ok(): Response
    {
        return new Response(200, [], (string) json_encode(['companies' => []]));
    }

    private static function oauth(
        ?string $access = 'old-access',
        int $remaining = 3600,
        ?callable $onRefresh = null,
        ?OAuthLock $lock = null,
    ): OAuth {
        return new OAuth(
            clientId: 'cid',
            refreshToken: 'old-refresh',
            accessToken: $access,
            expiresAt: new DateTimeImmutable('@' . (time() + $remaining)),
            onRefresh: $onRefresh,
            lock: $lock,
        );
    }

    private function invoice(OAuth|string $credential): Invoice
    {
        return new Invoice(apiKey: $credential, baseUrl: 'https://sdk.test');
    }

    public function testValidTokenIsSentWithoutRefreshing(): void
    {
        $invoice = $this->invoice(self::oauth());
        $this->queue($invoice, [self::ok()]);

        $invoice->companies();

        $this->assertCount(1, $this->sent);
        $this->assertSame('Bearer old-access', $this->bearer(0));
    }

    public function testRefreshesBeforeExpiry(): void
    {
        $invoice = $this->invoice(self::oauth(remaining: 59));
        $this->queue($invoice, [self::token('new-access', 'new-refresh'), self::ok()]);

        $invoice->companies();

        $this->assertCount(2, $this->sent);
        $refresh = $this->sent[0]['request'];
        $this->assertSame('POST', $refresh->getMethod());
        $this->assertSame('https://sdk.test/oauth/token', (string) $refresh->getUri());
        parse_str((string) $refresh->getBody(), $form);
        $this->assertSame(
            [
                'grant_type' => 'refresh_token',
                'refresh_token' => 'old-refresh',
                'client_id' => 'cid',
            ],
            $form,
        );
        $this->assertSame('Bearer new-access', $this->bearer(1));
    }

    public function testRefreshesWhenNoAccessTokenIsHeld(): void
    {
        $invoice = $this->invoice(new OAuth(clientId: 'cid', refreshToken: 'old-refresh'));
        $this->queue($invoice, [self::token('first', 'next'), self::ok()]);

        $invoice->companies();

        $this->assertSame('Bearer first', $this->bearer(1));
    }

    public function testAuthServerDefaultsToTheClientHostAndCanBeSet(): void
    {
        $oauth = new OAuth(clientId: 'cid', refreshToken: 'r', baseUrl: 'https://auth.test/');
        $invoice = $this->invoice($oauth);
        $this->queue($invoice, [self::token('a', 'b'), self::ok()]);

        $invoice->companies();

        $this->assertSame(
            'https://auth.test/oauth/token',
            (string) $this->sent[0]['request']->getUri(),
        );
    }

    public function testRetriesOnceAfter401(): void
    {
        $invoice = $this->invoice(self::oauth());
        $this->queue($invoice, [
            new Response(401, [], '{"detail":"expired"}'),
            self::token('new-access', 'new-refresh'),
            self::ok(),
        ]);

        $invoice->companies();

        $this->assertCount(3, $this->sent);
        $this->assertSame('Bearer old-access', $this->bearer(0));
        $this->assertSame('/oauth/token', $this->sent[1]['request']->getUri()->getPath());
        $this->assertSame('Bearer new-access', $this->bearer(2));
    }

    public function testRepeated401BecomesTheApiError(): void
    {
        $invoice = $this->invoice(self::oauth());
        $this->queue($invoice, [
            new Response(401, [], '{"detail":"expired"}'),
            self::token('new-access', 'new-refresh'),
            new Response(401, [], '{"detail":"still no"}'),
        ]);

        try {
            $invoice->companies();
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertSame(401, $error->statusCode);
            $this->assertSame('still no', $error->detail);
        }

        $this->assertCount(3, $this->sent);
    }

    public function testFixedKeyIsNeverRetried(): void
    {
        $invoice = $this->invoice('fixed-key');
        $this->queue($invoice, [new Response(401, [], '{"detail":"bad key"}')]);

        try {
            $invoice->companies();
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertSame(401, $error->statusCode);
        }

        $this->assertCount(1, $this->sent);
        $this->assertSame('Bearer fixed-key', $this->bearer(0));
    }

    public function testRotationHandsTheNewPairToOnRefresh(): void
    {
        $received = [];
        $invoice = $this->invoice(self::oauth(remaining: 10, onRefresh: function (
            string $access,
            string $refresh,
            DateTimeImmutable $expiresAt,
        ) use (&$received): void {
            $received[] = [$access, $refresh, $expiresAt];
        }));
        $this->queue($invoice, [
            self::token('a2', 'r2'),
            self::ok(),
            self::token('a3', 'r3'),
            self::ok(),
        ]);

        $invoice->companies();
        $this->assertCount(1, $received);
        $this->assertSame(['a2', 'r2'], [$received[0][0], $received[0][1]]);
        $this->assertEqualsWithDelta(time() + 3600, $received[0][2]->getTimestamp(), 5);
    }

    public function testNextRefreshPresentsTheRotatedToken(): void
    {
        $oauth = self::oauth(remaining: 10);
        $invoice = $this->invoice($oauth);
        $this->queue($invoice, [
            self::token('a2', 'r2', 5),
            self::ok(),
            self::token('a3', 'r3'),
            self::ok(),
        ]);

        $invoice->companies();
        $invoice->companies();

        parse_str((string) $this->sent[2]['request']->getBody(), $form);
        $this->assertSame('r2', $form['refresh_token']);
        $this->assertSame('Bearer a3', $this->bearer(3));
    }

    public function testConcurrentRefreshIsSerializedByTheLock(): void
    {
        $lock = new class implements OAuthLock {
            public int $acquired = 0;
            public int $released = 0;
            public bool $inside = false;
            public ?\Closure $rival = null;

            public function acquire(): void
            {
                $this->acquired++;
                if ($this->rival !== null && !$this->inside) {
                    $this->inside = true;
                    ($this->rival)();
                }
            }

            public function release(): void
            {
                $this->released++;
            }
        };
        $locked = new OAuth(
            clientId: 'cid',
            refreshToken: 'old-refresh',
            accessToken: 'old-access',
            expiresAt: new DateTimeImmutable('@' . (time() - 5)),
            lock: $lock,
        );
        $invoice = $this->invoice($locked);
        $this->queue($invoice, [self::token('a2', 'r2'), self::ok()]);
        $http = $this->httpOf($invoice);
        $lock->rival = static fn () => $locked->refresh($http);

        $invoice->companies();

        $tokenCalls = array_filter(
            $this->sent,
            static fn (array $entry): bool => $entry['request']->getUri()->getPath()
                === '/oauth/token',
        );
        $this->assertCount(1, $tokenCalls);
        $this->assertSame($lock->acquired, $lock->released);
        $this->assertGreaterThanOrEqual(2, $lock->acquired);
        $this->assertSame('Bearer a2', $this->bearer(1));
    }

    public function testRefreshFailureIsTheApiErrorWithTheApiMessage(): void
    {
        $invoice = $this->invoice(self::oauth(remaining: 0));
        $this->queue($invoice, [
            new Response(400, [], (string) json_encode([
                'error' => 'invalid_grant',
                'error_description' => 'refresh token revoked',
            ])),
        ]);

        try {
            $invoice->companies();
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertSame(400, $error->statusCode);
            $this->assertSame('refresh token revoked', $error->detail);
        }

        $this->assertCount(1, $this->sent);
    }

    public function testTokensNeverShowInDumpsOrErrors(): void
    {
        $oauth = self::oauth(remaining: 0);
        $invoice = $this->invoice($oauth);
        $this->queue($invoice, [
            new Response(400, [], '{"error":"invalid_grant","error_description":"gone"}'),
        ]);

        $message = '';
        try {
            $invoice->companies();
        } catch (ApiError $error) {
            $message = (string) $error->getMessage();
        }

        ob_start();
        var_dump($oauth);
        print_r($oauth);
        $dump = (string) ob_get_clean();

        foreach ([$dump, $message] as $text) {
            $this->assertStringNotContainsString('old-access', $text);
            $this->assertStringNotContainsString('old-refresh', $text);
        }
        $this->assertStringContainsString('cid', $dump);
    }

    private function bearer(int $index): string
    {
        return $this->sent[$index]['request']->getHeaderLine('Authorization');
    }

    private function httpOf(Client $client): HttpClient
    {
        $property = new ReflectionProperty(Client::class, 'http');
        $property->setAccessible(true);
        $http = $property->getValue($client);
        $this->assertInstanceOf(HttpClient::class, $http);

        return $http;
    }
}
