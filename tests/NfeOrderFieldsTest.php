<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Address;
use Stackin\Br\PaymentLink;
use Stackin\Br\Product;
use Stackin\DocumentType;
use Stackin\Errors\InvoiceError;
use Stackin\Invoice;

final class NfeOrderFieldsTest extends TestCase
{
    use RecordsRequests;

    private const KEY = '35240112345678000190550010000001231234567890';

    private const OTHER_KEY = '35240112345678000190550010000001241234567891';

    private function invoice(): Invoice
    {
        return $this->answering(
            new Invoice(apiKey: 'key', baseUrl: 'https://sdk.test'),
            self::json(['result' => ['access_key' => 'abc'], 'valid' => true]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        $body = json_decode((string) $this->request()->getBody(), true);
        $this->assertIsArray($body);

        return $body;
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function issued(array $extra = []): array
    {
        $this->invoice()->issue(
            DocumentType::NFE,
            'Acme',
            '12345678909',
            [new Product(description: 'Widget', amount: 10.0, ncm: '84713012', cfop: '5102')],
            new Address(
                state: 'SC',
                street: 'Rua das Flores',
                number: '1200',
                neighborhood: 'Centro',
                city: 'Joinville',
                zipCode: '89201100',
            ),
            ...$extra,
        );

        return $this->body();
    }

    private function link(string $id = 'TX-001'): PaymentLink
    {
        return new PaymentLink($id, '17', '11222333000181', '12345678');
    }

    public function testNoNewFieldIsSentWhenNoneIsGiven(): void
    {
        $body = $this->issued();

        foreach (
            [
                'supply_place_indicator',
                'advance_payment_keys',
                'issuer_ibs_cbs_regime',
                'issuer_suframa_registration',
                'payment_links',
            ] as $key
        ) {
            $this->assertArrayNotHasKey($key, $body);
        }
    }

    public function testSendsEachFieldUnderTheApiName(): void
    {
        $body = $this->issued([
            'supplyPlaceIndicator' => '010101',
            'advancePaymentKeys' => [self::KEY, self::OTHER_KEY],
            'issuerIbsCbsRegime' => '2',
            'issuerSuframaRegistration' => '123456789',
            'paymentLinks' => [$this->link('TX-001'), $this->link('TX-002')],
        ]);

        $this->assertSame('010101', $body['supply_place_indicator']);
        $this->assertSame([self::KEY, self::OTHER_KEY], $body['advance_payment_keys']);
        $this->assertSame('2', $body['issuer_ibs_cbs_regime']);
        $this->assertSame('123456789', $body['issuer_suframa_registration']);
        $this->assertSame(
            [
                [
                    'transaction_id' => 'TX-001',
                    'method' => '17',
                    'receiver_tax_id' => '11222333000181',
                    'psp_tax_id_root' => '12345678',
                ],
                [
                    'transaction_id' => 'TX-002',
                    'method' => '17',
                    'receiver_tax_id' => '11222333000181',
                    'psp_tax_id_root' => '12345678',
                ],
            ],
            $body['payment_links'],
        );
    }

    public function testAdvancePaymentKeysTakeAnAlphanumericKey(): void
    {
        $key = '352401' . '12AB34CD56EF' . '55001000000123123456789012';

        $body = $this->issued(['advancePaymentKeys' => [$key]]);

        $this->assertSame([$key], $body['advance_payment_keys']);
    }

    public function testAdvancePaymentKeysRefuseLettersOutsideTheCnpjPart(): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/advance_payment_keys\[0\]/');

        $this->issued(['advancePaymentKeys' => ['35240112345678000190A50010000001231234567890']]);
    }

    public function testValidateSendsTheSameFields(): void
    {
        $this->invoice()->validate(
            DocumentType::NFE,
            'Acme',
            '12345678909',
            [new Product(description: 'Widget', amount: 10.0, ncm: '84713012', cfop: '5102')],
            new Address(
                state: 'SC',
                street: 'Rua das Flores',
                number: '1200',
                neighborhood: 'Centro',
                city: 'Joinville',
                zipCode: '89201100',
            ),
            supplyPlaceIndicator: '010101',
            issuerSuframaRegistration: '12345678',
            paymentLinks: [$this->link()],
        );

        $body = $this->body();

        $this->assertSame('010101', $body['supply_place_indicator']);
        $this->assertSame('12345678', $body['issuer_suframa_registration']);
        $this->assertCount(1, $body['payment_links']);
        $this->assertArrayNotHasKey('advance_payment_keys', $body);
        $this->assertArrayNotHasKey('issuer_ibs_cbs_regime', $body);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedOrderFields(): array
    {
        return [
            'indicator too short' => [
                ['supplyPlaceIndicator' => '01010'],
                'supply_place_indicator',
            ],
            'indicator with letters' => [
                ['supplyPlaceIndicator' => '01010A'],
                'supply_place_indicator',
            ],
            'no advance keys' => [['advancePaymentKeys' => []], 'advance_payment_keys'],
            'too many advance keys' => [
                ['advancePaymentKeys' => array_fill(0, 100, self::KEY)],
                'advance_payment_keys',
            ],
            'short advance key' => [
                ['advancePaymentKeys' => ['123']],
                'advance_payment_keys[0]',
            ],
            'regime out of range' => [['issuerIbsCbsRegime' => '5'], 'issuer_ibs_cbs_regime'],
            'suframa too short' => [
                ['issuerSuframaRegistration' => '1234567'],
                'issuer_suframa',
            ],
            'suframa too long' => [
                ['issuerSuframaRegistration' => '1234567890'],
                'issuer_suframa',
            ],
            'no payment links' => [['paymentLinks' => []], 'payment_links'],
            'too many payment links' => [
                ['paymentLinks' => array_fill(
                    0,
                    100,
                    new PaymentLink('TX', '01', '11222333000181', 'ABCD1234'),
                )],
                'payment_links',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('refusedOrderFields')]
    public function testRefusesAShapeTheApiRefuses(array $extra, string $field): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/' . preg_quote($field, '/') . '/');

        $this->issued($extra);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function refusedLinks(): array
    {
        return [
            'short transaction id' => [['transactionId' => 'A'], 'transaction_id'],
            'long transaction id' => [['transactionId' => str_repeat('A', 36)], 'transaction_id'],
            'method with one digit' => [['method' => '1'], 'method'],
            'no receiver' => [['receiverTaxId' => ''], 'receiver_tax_id'],
            'psp root too short' => [['pspTaxIdRoot' => '1234567'], 'psp_tax_id_root'],
            'psp root lowercase' => [['pspTaxIdRoot' => 'abcd1234'], 'psp_tax_id_root'],
        ];
    }

    /**
     * @param array<string, string> $override
     */
    #[DataProvider('refusedLinks')]
    public function testPaymentLinkRefusesAShapeTheApiRefuses(array $override, string $field): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/' . $field . '/');

        new PaymentLink(...[
            'transactionId' => 'TX-001',
            'method' => '17',
            'receiverTaxId' => '11222333000181',
            'pspTaxIdRoot' => '12345678',
            ...$override,
        ]);
    }

    public function testPaymentLinkTakesAnAlphanumericReceiverAndRoot(): void
    {
        $link = new PaymentLink('TX-001', '03', '12ABC34501DE35', '12ABC345');

        $this->assertSame('12ABC34501DE35', $link->toArray()['receiver_tax_id']);
        $this->assertSame('12ABC345', $link->toArray()['psp_tax_id_root']);
    }
}
