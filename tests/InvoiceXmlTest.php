<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\DocumentType;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;
use Stackin\Invoice;

final class InvoiceXmlTest extends TestCase
{
    use RecordsRequests;

    private const KEY = '35240112345678000190550010000000011000000011';

    private function invoice(Response $response): Invoice
    {
        return $this->answering(new Invoice(apiKey: 'k', baseUrl: 'https://sdk.test'), $response);
    }

    public function testXmlReturnsTheTextUntouched(): void
    {
        $xml = '<?xml version="1.0"?><nfeProc><NFe/></nfeProc>';
        $client = $this->invoice(new Response(200, ['Content-Type' => 'application/xml'], $xml));

        $this->assertSame($xml, $client->xml(self::KEY, DocumentType::NFE));
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/invoices/' . self::KEY . '/xml', $this->url());
        $this->assertSame(['document_type' => 'nfe'], $this->query());
    }

    public function testXmlSendsTheDocumentTypeAndCompany(): void
    {
        $this->invoice(new Response(200, [], '<x/>'))->xml(self::KEY, DocumentType::NFSE, 'acme');

        $this->assertSame(['document_type' => 'nfse'], $this->query());
        $this->assertSame('acme', $this->request()->getHeaderLine('X-Stackin-Company'));
    }

    public function testXmlEscapesTheKeyAndRefusesADotSegment(): void
    {
        $this->invoice(new Response(200, [], '<x/>'))->xml('a/b', DocumentType::NFE);
        $this->assertStringEndsWith('/invoices/a%2Fb/xml', $this->request()->getUri()->getPath());

        $this->expectException(InvoiceError::class);
        $this->invoice(new Response(200, [], '<x/>'))->xml('..', DocumentType::NFE);
    }

    #[DataProvider('refusedStatuses')]
    public function testXmlMapsRefusalsToApiError(int $status): void
    {
        $client = $this->invoice(self::json(['detail' => 'refused'], $status));

        try {
            $client->xml(self::KEY, DocumentType::NFE);
            $this->fail('expected ApiError');
        } catch (ApiError $error) {
            $this->assertSame($status, $error->statusCode);
            $this->assertStringContainsString('refused', $error->getMessage());
        }
    }
}
