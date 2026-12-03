<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;
use Stackin\Errors\PaymentRequiredError;
use Stackin\ReceivedInvoices;

final class ReceivedInvoicesTest extends TestCase
{
    use RecordsRequests;

    private function received(Response $response): ReceivedInvoices
    {
        return $this->answering(
            new ReceivedInvoices(apiKey: 'k', baseUrl: 'https://sdk.test'),
            $response,
        );
    }

    public function testStatsReadsThePeriod(): void
    {
        $stats = $this->received(self::json(['total' => 3, 'pending' => 1]))->stats(days: 7);

        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/received-invoices/stats', $this->url());
        $this->assertSame(['days' => '7'], $this->query());
        $this->assertSame(['total' => 3, 'pending' => 1], $stats);
    }

    public function testStatsLeavesDaysOutAndSendsTheCompany(): void
    {
        $this->received(self::json([]))->stats(company: 'acme');

        $this->assertSame([], $this->query());
        $this->assertSame('acme', $this->request()->getHeaderLine('X-Stackin-Company'));
    }

    public function testDetailReadsOneDocument(): void
    {
        $detail = $this->received(self::json(['id' => 'r1', 'events' => []]))->detail('r1');

        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/received-invoices/r1/detail', $this->url());
        $this->assertSame(['id' => 'r1', 'events' => []], $detail);
    }

    public function testPdfReturnsTheBytesUntouched(): void
    {
        $bytes = "%PDF-1.4\n\xff\xfe binary";
        $client = $this->received(new Response(200, ['Content-Type' => 'application/pdf'], $bytes));

        $this->assertSame($bytes, $client->pdf('r1'));
        $this->assertSame(self::base() . '/received-invoices/r1/pdf', $this->url());
    }

    public function testPaymentRequiredIsItsOwnError(): void
    {
        $client = $this->received(self::json(
            ['detail' => ['code' => 'RECEIVED_PAYMENT_REQUIRED', 'message' => 'Add credit.']],
            402,
        ));

        $this->expectException(PaymentRequiredError::class);
        $client->pdf('r1');
    }

    public function testIdsAreEscapedAndDotSegmentsRefused(): void
    {
        $this->received(self::json([]))->detail('a/b');
        $this->assertStringEndsWith(
            '/received-invoices/a%2Fb/detail',
            $this->request()->getUri()->getPath(),
        );

        $this->expectException(InvoiceError::class);
        $this->received(new Response(200, [], ''))->pdf('..');
    }

    #[DataProvider('refusedStatuses')]
    public function testEveryRouteMapsRefusalsToApiError(int $status): void
    {
        $calls = [
            static fn (ReceivedInvoices $c): mixed => $c->stats(),
            static fn (ReceivedInvoices $c): mixed => $c->detail('r1'),
            static fn (ReceivedInvoices $c): mixed => $c->pdf('r1'),
        ];

        foreach ($calls as $call) {
            $client = $this->received(self::json(['detail' => 'refused'], $status));
            try {
                $call($client);
                $this->fail('expected ApiError');
            } catch (ApiError $error) {
                $this->assertSame($status, $error->statusCode);
            }
        }
    }
}
