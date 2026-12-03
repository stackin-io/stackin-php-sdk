<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;
use Stackin\Integrations;

final class IntegrationsTest extends TestCase
{
    use RecordsRequests;

    private function integrations(Response $response): Integrations
    {
        return $this->answering(
            new Integrations(apiKey: 'k', baseUrl: 'https://sdk.test'),
            $response,
        );
    }

    public function testListReturnsThePlainList(): void
    {
        $rows = [['id' => 'i1', 'provider' => 'nuvemshop']];

        $this->assertSame($rows, $this->integrations(self::json($rows))->list(company: 'acme'));
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/integrations', $this->url());
        $this->assertSame('acme', $this->request()->getHeaderLine('X-Stackin-Company'));
    }

    public function testGetReadsOneIntegration(): void
    {
        $row = ['id' => 'i1', 'provider' => 'nuvemshop'];

        $this->assertSame($row, $this->integrations(self::json($row))->get('i1'));
        $this->assertSame(self::base() . '/integrations/i1', $this->url());
    }

    public function testOrdersSendsTheFiltersAndPage(): void
    {
        $page = ['data' => [], 'total' => 0];

        $result = $this->integrations(self::json($page))
            ->orders('i1', status: 'authorized', page: 2, perPage: 50);

        $this->assertSame($page, $result);
        $this->assertSame(self::base() . '/integrations/i1/orders', $this->url());
        $this->assertSame(
            ['status' => 'authorized', 'page' => '2', 'per_page' => '50'],
            $this->query(),
        );
    }

    public function testOrdersLeavesTheFiltersOut(): void
    {
        $this->integrations(self::json([]))->orders('i1');

        $this->assertSame([], $this->query());
    }

    public function testOrdersRefusesAnUnknownStatusLocally(): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessage('unknown status: shipped');
        $this->integrations(self::json([]))->orders('i1', status: 'shipped');
    }

    public function testDataRequestsReturnsTheList(): void
    {
        $rows = [['id' => 'd1', 'type' => 'erasure']];

        $this->assertSame($rows, $this->integrations(self::json($rows))->dataRequests('i1'));
        $this->assertSame(self::base() . '/integrations/i1/data-requests', $this->url());
    }

    public function testIdsAreEscapedAndDotSegmentsRefused(): void
    {
        $this->integrations(self::json([]))->get('a/b');
        $this->assertStringEndsWith('/integrations/a%2Fb', $this->request()->getUri()->getPath());

        $this->expectException(InvoiceError::class);
        $this->integrations(self::json([]))->dataRequests('..');
    }

    public function testAListRouteRefusesAnObject(): void
    {
        $this->expectException(InvoiceError::class);
        $this->integrations(self::json(['detail' => 'x']))->list();
    }

    public function testANotFoundCarriesItsCode(): void
    {
        $client = $this->integrations(
            self::json(['detail' => ['code' => 'integration_not_found']], 404),
        );

        try {
            $client->get('missing');
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertSame(404, $error->statusCode);
            $this->assertSame('integration_not_found', $error->errorCode);
        }
    }

    #[DataProvider('refusedStatuses')]
    public function testEveryRouteMapsRefusalsToApiError(int $status): void
    {
        $calls = [
            static fn (Integrations $i): mixed => $i->list(),
            static fn (Integrations $i): mixed => $i->get('i1'),
            static fn (Integrations $i): mixed => $i->orders('i1'),
            static fn (Integrations $i): mixed => $i->dataRequests('i1'),
        ];

        foreach ($calls as $call) {
            $client = $this->integrations(self::json(['detail' => 'refused'], $status));
            try {
                $call($client);
                $this->fail('expected ApiError');
            } catch (ApiError $error) {
                $this->assertSame($status, $error->statusCode);
            }
        }
    }
}
