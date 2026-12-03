<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\DocumentType;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;
use Stackin\FiscalReference;

final class ReferenceMetaTest extends TestCase
{
    use RecordsRequests;

    private function reference(Response $response): FiscalReference
    {
        return $this->answering(
            new FiscalReference(apiKey: 'k', baseUrl: 'https://sdk.test'),
            $response,
        );
    }

    public function testCountriesReturnsTheList(): void
    {
        $rows = [['code' => 'BR', 'name' => 'Brasil']];

        $this->assertSame($rows, $this->reference(self::json($rows))->countries());
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/countries', $this->url());
        $this->assertSame([], $this->query());
    }

    public function testSubdivisionsAndFiscalFieldsUseTheCountryPath(): void
    {
        $rows = [['code' => 'SP']];

        $this->assertSame($rows, $this->reference(self::json($rows))->subdivisions('br'));
        $this->assertSame(self::base() . '/countries/BR/subdivisions', $this->url());

        $this->assertSame($rows, $this->reference(self::json($rows))->fiscalFields('BR'));
        $this->assertSame(self::base() . '/countries/BR/fiscal-fields', $this->url());
    }

    public function testACountryCodeMustHaveTwoLetters(): void
    {
        $this->expectException(InvoiceError::class);
        $this->reference(self::json([]))->subdivisions('BRA');
    }

    public function testItemFieldsAcceptsAnEnumOrText(): void
    {
        $rows = [['key' => 'ncm']];

        $fields = $this->reference(self::json($rows))->itemFields(DocumentType::NFE);
        $this->assertSame($rows, $fields);
        $this->assertSame(self::base() . '/document-types/nfe/item-fields', $this->url());

        $this->reference(self::json($rows))->itemFields('nfse');
        $this->assertSame(self::base() . '/document-types/nfse/item-fields', $this->url());
    }

    public function testItemFieldsRefusesADotSegment(): void
    {
        $this->expectException(InvoiceError::class);
        $this->reference(self::json([]))->itemFields('..');
    }

    public function testPostalCodeReadsTheAddressWithoutTheMask(): void
    {
        $address = ['street' => 'Av. Paulista', 'city_code' => '3550308', 'state' => 'SP'];

        $found = $this->reference(self::json($address))->postalCode('01310-100');
        $this->assertSame($address, $found);
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/postal-codes/01310100', $this->url());
    }

    public function testPostalCodeStripsEveryNonDigit(): void
    {
        foreach (['01310/100', 'CEP 01310100'] as $cep) {
            $this->reference(self::json([]))->postalCode($cep);
            $this->assertSame(self::base() . '/postal-codes/01310100', $this->url());
        }
    }

    public function testPostalCodeRefusesABadCepLocally(): void
    {
        $this->expectException(InvoiceError::class);
        $this->reference(self::json([]))->postalCode('1234');
    }

    public function testAListRouteRefusesAnObject(): void
    {
        $this->expectException(InvoiceError::class);
        $this->reference(self::json(['detail' => 'x']))->countries();
    }

    #[DataProvider('refusedStatuses')]
    public function testEveryRouteMapsRefusalsToApiError(int $status): void
    {
        $calls = [
            static fn (FiscalReference $r): mixed => $r->countries(),
            static fn (FiscalReference $r): mixed => $r->subdivisions('BR'),
            static fn (FiscalReference $r): mixed => $r->fiscalFields('BR'),
            static fn (FiscalReference $r): mixed => $r->itemFields('nfe'),
            static fn (FiscalReference $r): mixed => $r->postalCode('01310100'),
        ];

        foreach ($calls as $call) {
            $client = $this->reference(self::json(['detail' => 'refused'], $status));
            try {
                $call($client);
                $this->fail('expected ApiError');
            } catch (ApiError $error) {
                $this->assertSame($status, $error->statusCode);
            }
        }
    }
}
