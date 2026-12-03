<?php

declare(strict_types=1);

namespace Stackin\Tests;

use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Company;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;

final class CompanyReadsTest extends TestCase
{
    use RecordsRequests;

    private function company(Response $response): Company
    {
        return $this->answering(new Company(apiKey: 'k', baseUrl: 'https://sdk.test'), $response);
    }

    public function testNfseProfileSendsTheOptionalQuery(): void
    {
        $profile = $this->company(self::json(['fields' => ['obra']]))->nfseProfile(
            serviceCode: '1.07',
            competenceDate: new DateTimeImmutable('2026-03-05 22:00:00'),
            company: 'acme',
        );

        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/company/nfse-profile', $this->url());
        $this->assertSame(
            ['service_code' => '1.07', 'competence_date' => '2026-03-05'],
            $this->query(),
        );
        $this->assertSame('acme', $this->request()->getHeaderLine('X-Stackin-Company'));
        $this->assertSame(['fields' => ['obra']], $profile);
    }

    public function testNfseProfileTakesATextDateAndLeavesNullsOut(): void
    {
        $this->company(self::json([]))->nfseProfile(competenceDate: '2026-03-05');
        $this->assertSame(['competence_date' => '2026-03-05'], $this->query());

        $this->company(self::json([]))->nfseProfile();
        $this->assertSame([], $this->query());
    }

    public function testDocumentCountersReturnsTheList(): void
    {
        $rows = [['document_type' => 'nfe', 'series' => '1', 'next_number' => 12]];
        $counters = $this->company(self::json($rows))->documentCounters();

        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/company/document-counters', $this->url());
        $this->assertSame($rows, $counters);
    }

    public function testConnectedAppsReturnsTheList(): void
    {
        $rows = [['client_id' => 'app', 'scopes' => ['invoice:read'], 'expires_at' => null]];
        $apps = $this->company(self::json($rows))->connectedApps();

        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/company/connected-apps', $this->url());
        $this->assertSame($rows, $apps);
    }

    public function testAListRouteRefusesAnObject(): void
    {
        $this->expectException(InvoiceError::class);
        $this->company(self::json(['detail' => 'x']))->connectedApps();
    }

    #[DataProvider('refusedStatuses')]
    public function testEveryReadMapsRefusalsToApiError(int $status): void
    {
        $calls = [
            static fn (Company $c): mixed => $c->nfseProfile(),
            static fn (Company $c): mixed => $c->documentCounters(),
            static fn (Company $c): mixed => $c->connectedApps(),
        ];

        foreach ($calls as $call) {
            $client = $this->company(self::json(['detail' => 'refused'], $status));
            try {
                $call($client);
                $this->fail('expected ApiError');
            } catch (ApiError $error) {
                $this->assertSame($status, $error->statusCode);
            }
        }
    }
}
