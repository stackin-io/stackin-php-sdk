<?php

declare(strict_types=1);

namespace Stackin\Tests;

use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;
use Stackin\Errors\UserRequiredError;
use Stackin\Me;

final class MeTest extends TestCase
{
    use RecordsRequests;

    private function me(Response $response): Me
    {
        return $this->answering(new Me(apiKey: 'k', baseUrl: 'https://sdk.test'), $response);
    }

    /**
     * @return array<string, array{string, string, array<array-key, mixed>}>
     */
    public static function reads(): array
    {
        return [
            'profile' => ['profile', '/me', ['id' => 'u1', 'email' => 'a@b.c']],
            'account' => ['account', '/me/account', ['balance_cents' => 500]],
            'accountUsage' => ['accountUsage', '/me/account/usage', ['used' => 3]],
            'usageDetails' => ['usageDetails', '/me/account/usage/details', ['days' => []]],
            'plans' => ['plans', '/me/account/plans', [['id' => 'free']]],
            'creditPacks' => ['creditPacks', '/me/account/credit-packs', [['id' => 'p10']]],
            'creditTransactions' => [
                'creditTransactions',
                '/me/account/credit-transactions',
                ['data' => [], 'total' => 0],
            ],
            'notifications' => [
                'notifications',
                '/me/notifications',
                ['items' => [], 'unread' => 0],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $body
     */
    #[DataProvider('reads')]
    public function testEveryReadIsAGetOfItsPathWithTheParsedBody(
        string $method,
        string $path,
        array $body,
    ): void {
        $this->assertSame($body, $this->me(self::json($body))->$method());
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . $path, $this->url());
        $this->assertSame([], $this->query());
    }

    public function testCreditTransactionsSendsItsFilters(): void
    {
        $this->me(self::json([]))->creditTransactions(
            limit: 10,
            offset: 20,
            sortBy: 'created_at',
            orderBy: 'asc',
            type: 'purchase',
            companyId: 'c1',
            since: new DateTimeImmutable('2026-03-05T10:00:00+00:00'),
        );

        $this->assertSame([
            'limit' => '10',
            'offset' => '20',
            'sort_by' => 'created_at',
            'order_by' => 'asc',
            'type' => 'purchase',
            'company_id' => 'c1',
            'since' => '2026-03-05T10:00:00+00:00',
        ], $this->query());
    }

    public function testCreditTransactionsTakesATextSince(): void
    {
        $this->me(self::json([]))->creditTransactions(since: '2026-03-05');

        $this->assertSame(['since' => '2026-03-05'], $this->query());
    }

    public function testNotificationsSendsThePage(): void
    {
        $this->me(self::json([]))->notifications(limit: 5, offset: 10);

        $this->assertSame(['limit' => '5', 'offset' => '10'], $this->query());
    }

    public function testMarkNotificationReadPostsAndReturnsNothing(): void
    {
        $client = $this->me(new Response(204));

        $client->markNotificationRead('n 1');

        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame(self::base() . '/me/notifications/n%201/read', $this->url());
    }

    public function testMarkNotificationReadRefusesADotSegment(): void
    {
        $this->expectException(InvoiceError::class);
        $this->me(new Response(204))->markNotificationRead('..');
    }

    public function testMarkAllNotificationsReadPosts(): void
    {
        $this->me(new Response(204))->markAllNotificationsRead();

        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame(self::base() . '/me/notifications/read-all', $this->url());
    }

    public function testAnApiKeyGetsUserRequired(): void
    {
        $client = $this->me(self::json(['detail' => [
            'error' => 'user_required',
            'error_description' => 'An API key belongs to a company, not a person.',
        ]], 403));

        try {
            $client->profile();
            $this->fail('expected UserRequiredError');
        } catch (UserRequiredError $error) {
            $this->assertSame(403, $error->statusCode);
            $this->assertSame(
                'An API key belongs to a company, not a person.',
                $error->description,
            );
            $this->assertInstanceOf(ApiError::class, $error);
        }
    }

    public function testAnotherForbiddenIsAPlainApiError(): void
    {
        $client = $this->me(self::json(['detail' => ['error' => 'insufficient_scope']], 403));

        try {
            $client->account();
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertNotInstanceOf(UserRequiredError::class, $error);
            $this->assertSame(403, $error->statusCode);
        }
    }

    public function testNotificationNotFoundIsAnApiError404(): void
    {
        $client = $this->me(self::json(['detail' => 'Notification not found.'], 404));

        try {
            $client->markNotificationRead('missing');
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertSame(404, $error->statusCode);
        }
    }

    #[DataProvider('refusedStatuses')]
    public function testEveryRouteMapsRefusalsToApiError(int $status): void
    {
        $calls = [
            static fn (Me $m): mixed => $m->profile(),
            static fn (Me $m): mixed => $m->account(),
            static fn (Me $m): mixed => $m->accountUsage(),
            static fn (Me $m): mixed => $m->usageDetails(),
            static fn (Me $m): mixed => $m->plans(),
            static fn (Me $m): mixed => $m->creditTransactions(),
            static fn (Me $m): mixed => $m->creditPacks(),
            static fn (Me $m): mixed => $m->notifications(),
            static function (Me $m): void {
                $m->markNotificationRead('n1');
            },
            static function (Me $m): void {
                $m->markAllNotificationsRead();
            },
        ];

        foreach ($calls as $call) {
            $client = $this->me(self::json(['detail' => 'refused'], $status));
            try {
                $call($client);
                $this->fail('expected ApiError');
            } catch (ApiError $error) {
                $this->assertSame($status, $error->statusCode);
            }
        }
    }
}
