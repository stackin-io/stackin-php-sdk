<?php

declare(strict_types=1);

namespace Stackin\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Br\CondominiumCharge;
use Stackin\Br\CondominiumChargeDetail;
use Stackin\Br\CondominiumDiscount;
use Stackin\Br\Deductions;
use Stackin\Br\ForeignTrade;
use Stackin\Br\IbsCbs;
use Stackin\Br\IbsCbsCondominium;
use Stackin\Br\NfseDetails;
use Stackin\Br\Product;
use Stackin\Errors\InvoiceError;

final class Nt009FieldsTest extends TestCase
{
    /**
     * @param array<string, mixed> $extra
     */
    private function trade(array $extra = []): ForeignTrade
    {
        return new ForeignTrade(...[
            'serviceMode' => 1,
            'relationship' => 0,
            'currencyCode' => '220',
            'foreignAmount' => '100.00',
            'providerSupport' => 1,
            'recipientSupport' => 1,
            'temporaryGoods' => 1,
            ...$extra,
        ]);
    }

    public function testForeignTradeLeavesTheNewFieldsOutWhenNotGiven(): void
    {
        $data = $this->trade()->toArray();

        $keys = ['invoice_number', 'invoice_amount', 'import_duimp', 'export_due'];
        $keys[] = 'exchange_contract';

        foreach ($keys as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }
    }

    public function testForeignTradeSendsTheHomologationFields(): void
    {
        $data = $this->trade([
            'invoiceNumber' => '123',
            'invoiceAmount' => 250.5,
            'exchangeContract' => '98765',
        ])->toArray();

        $this->assertSame('123', $data['invoice_number']);
        $this->assertSame('250.5', $data['invoice_amount']);
        $this->assertSame('98765', $data['exchange_contract']);
    }

    public function testDuimpAnswersTemporaryGoodsTwo(): void
    {
        $data = $this->trade([
            'temporaryGoods' => 2,
            'importDuimp' => '25BR0000012345A',
        ])->toArray();

        $this->assertSame('25BR0000012345A', $data['import_duimp']);
        $this->assertArrayNotHasKey('import_declaration', $data);
    }

    public function testDueAnswersTemporaryGoodsThree(): void
    {
        $data = $this->trade(['temporaryGoods' => 3, 'exportDue' => '25BR0000012345'])->toArray();

        $this->assertSame('25BR0000012345', $data['export_due']);
        $this->assertArrayNotHasKey('export_registration', $data);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedTrades(): array
    {
        return [
            'invoice number with letters' => [['invoiceNumber' => '12A'], 'invoice_number'],
            'invoice number too long' => [
                ['invoiceNumber' => str_repeat('1', 21)],
                'invoice_number',
            ],
            'negative invoice amount' => [['invoiceAmount' => '-1'], 'invoice_amount'],
            'invoice amount places' => [['invoiceAmount' => '1.234'], 'invoice_amount'],
            'duimp too short' => [['importDuimp' => 'ABC'], 'import_duimp'],
            'duimp lowercase' => [['importDuimp' => str_repeat('a', 15)], 'import_duimp'],
            'due too long' => [['exportDue' => str_repeat('1', 15)], 'export_due'],
            'contract with letters' => [['exchangeContract' => 'X1'], 'exchange_contract'],
            'duimp with goods 1' => [['importDuimp' => str_repeat('1', 15)], 'takes no'],
            'due with goods 1' => [['exportDue' => str_repeat('1', 14)], 'takes no'],
            'goods 2 without a declaration' => [['temporaryGoods' => 2], 'import_duimp'],
            'goods 3 without a declaration' => [['temporaryGoods' => 3], 'export_due'],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('refusedTrades')]
    public function testForeignTradeRefusesAShapeTheApiRefuses(array $extra, string $message): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/' . $message . '/');

        $this->trade($extra);
    }

    public function testDeductionsLeaveTheAdjustmentOutWhenNotGiven(): void
    {
        $data = (new Deductions(amount: 10))->toArray();

        $this->assertArrayNotHasKey('foreign_trade_adjustment', $data);
    }

    public function testDeductionsTakeTheAdjustmentAlone(): void
    {
        $this->assertSame(
            ['foreign_trade_adjustment' => '-12.5'],
            (new Deductions(foreignTradeAdjustment: -12.5))->toArray(),
        );
        $this->assertSame(
            ['foreign_trade_adjustment' => '40.00'],
            (new Deductions(foreignTradeAdjustment: '40.00'))->toArray(),
        );
    }

    public function testDeductionsTakeTheAdjustmentWithTheOthers(): void
    {
        $data = (new Deductions(amount: 5, foreignTradeAdjustment: '-1.00'))->toArray();

        $this->assertSame('-1.00', $data['foreign_trade_adjustment']);
        $this->assertSame('5', $data['amount']);
    }

    /**
     * @return array<string, array{float|string}>
     */
    public static function refusedAdjustments(): array
    {
        return [
            'zero' => [0.0],
            'zero text' => ['0.00'],
            'three places' => ['1.234'],
            'not a number' => ['abc'],
            'too large' => ['1000000000000001'],
        ];
    }

    #[DataProvider('refusedAdjustments')]
    public function testDeductionsRefuseAnAdjustmentTheApiRefuses(float|string $value): void
    {
        $this->expectException(InvoiceError::class);

        new Deductions(foreignTradeAdjustment: $value);
    }

    public function testTheNewFieldsReachTheNfseGroup(): void
    {
        $nfse = (new NfseDetails(
            deductions: new Deductions(foreignTradeAdjustment: '-3.00'),
            foreignTrade: $this->trade(['invoiceNumber' => '7']),
        ))->toArray();

        $this->assertSame('-3.00', $nfse['deductions']['foreign_trade_adjustment']);
        $this->assertSame('7', $nfse['foreign_trade']['invoice_number']);
    }

    public function testCondominiumGoesUnderIbsCbs(): void
    {
        $group = (new IbsCbs(
            cst: '000',
            classification: '000001',
            condominium: new IbsCbsCondominium(
                originalDueDate: new DateTimeImmutable('2026-12-10'),
                charges: [
                    new CondominiumCharge('01', '100.00', details: [
                        new CondominiumChargeDetail('001', '60.00'),
                        new CondominiumChargeDetail('999', '40.00', 'Reserve'),
                    ]),
                    new CondominiumCharge('99', 20, 'Other'),
                ],
                discounts: [new CondominiumDiscount('1', 5.5, 'Early payment')],
            ),
        ))->toArray();

        $this->assertSame(
            [
                'original_due_date' => '2026-12-10',
                'charges' => [
                    [
                        'type' => '01',
                        'amount' => '100.00',
                        'details' => [
                            ['type' => '001', 'amount' => '60.00'],
                            ['type' => '999', 'description' => 'Reserve', 'amount' => '40.00'],
                        ],
                    ],
                    ['type' => '99', 'description' => 'Other', 'amount' => '20'],
                ],
                'discounts' => [
                    ['type' => '1', 'amount' => '5.5', 'description' => 'Early payment'],
                ],
            ],
            $group['condominium'],
        );
    }

    public function testCondominiumIsLeftOutWhenNotGiven(): void
    {
        $group = (new IbsCbs(cst: '000', classification: '000001'))->toArray();

        $this->assertArrayNotHasKey('condominium', $group);
    }

    public function testCondominiumReachesTheLineOfTheItem(): void
    {
        $item = new Product(
            description: 'Taxa de condominio',
            unitPrice: 100.0,
            serviceCode: '99.05',
            ibsCbs: new IbsCbs(
                cst: '000',
                classification: '000001',
                condominium: new IbsCbsCondominium(
                    '2026-12-10',
                    [new CondominiumCharge('01', '100.00')],
                ),
            ),
        );

        $this->assertSame(
            '2026-12-10',
            $item->toArray()['product']['br']['ibs_cbs']['condominium']['original_due_date'],
        );
    }

    /**
     * @return array<string, array{callable(): mixed, string}>
     */
    public static function refusedCondominiums(): array
    {
        $charge = static fn (string $type = '01') => new CondominiumCharge($type, '10.00');
        $other = static fn () => new CondominiumCharge('99', '1.00', 'Other');

        return [
            'no charges' => [
                fn () => new IbsCbsCondominium('2026-12-10', []),
                'charges takes 1 to 20',
            ],
            'too many charges' => [
                fn () => new IbsCbsCondominium('2026-12-10', array_fill(0, 21, $other())),
                'charges takes 1 to 20',
            ],
            'bad due date' => [
                fn () => new IbsCbsCondominium('10/12/2026', [$charge()]),
                'original_due_date',
            ],
            'repeated type' => [
                fn () => new IbsCbsCondominium('2026-12-10', [$charge('01'), $charge('01')]),
                'only 99 may repeat',
            ],
            'too many discounts' => [
                fn () => new IbsCbsCondominium(
                    '2026-12-10',
                    [$charge()],
                    array_fill(0, 11, new CondominiumDiscount('1', '1.00', 'D')),
                ),
                'discounts takes 1 to 10',
            ],
            'charge type' => [fn () => new CondominiumCharge('06', '1.00'), 'charges.type'],
            'type 99 without description' => [
                fn () => new CondominiumCharge('99', '1.00'),
                'type 99 needs it',
            ],
            'description with another type' => [
                fn () => new CondominiumCharge('01', '1.00', 'Text'),
                'goes with type 99 only',
            ],
            'charge amount places' => [
                fn () => new CondominiumCharge('01', '1.001'),
                'charges.amount',
            ],
            'negative charge amount' => [
                fn () => new CondominiumCharge('01', '-1'),
                'charges.amount',
            ],
            'detail type out of range' => [
                fn () => new CondominiumChargeDetail('037', '1.00'),
                'details.type',
            ],
            'detail type zero' => [
                fn () => new CondominiumChargeDetail('000', '1.00'),
                'details.type',
            ],
            'detail 999 without description' => [
                fn () => new CondominiumChargeDetail('999', '1.00'),
                'type 999 needs it',
            ],
            'detail description with another type' => [
                fn () => new CondominiumChargeDetail('001', '1.00', 'Text'),
                'goes with type 999 only',
            ],
            'detail of another charge type' => [
                fn () => new CondominiumCharge('03', '1.00', details: [
                    new CondominiumChargeDetail('001', '1.00'),
                ]),
                'does not go with charge type 03',
            ],
            'details above the charge' => [
                fn () => new CondominiumCharge('01', '1.00', details: [
                    new CondominiumChargeDetail('001', '1.50'),
                ]),
                'exceeds the charge amount',
            ],
            'details not summing to the charge' => [
                fn () => new CondominiumCharge('01', '10.00', details: [
                    new CondominiumChargeDetail('001', '4.00'),
                    new CondominiumChargeDetail('002', '5.99'),
                ]),
                'equal the sum of its details',
            ],
            'too many details' => [
                fn () => new CondominiumCharge('01', '21.00', details: array_fill(
                    0,
                    21,
                    new CondominiumChargeDetail('001', '1.00'),
                )),
                'details takes 1 to 20',
            ],
            'discount type' => [
                fn () => new CondominiumDiscount('3', '1.00', 'D'),
                'discounts.type',
            ],
            'discount without description' => [
                fn () => new CondominiumDiscount('1', '1.00', ''),
                'discounts.description',
            ],
        ];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('refusedCondominiums')]
    public function testCondominiumRefusesAShapeTheApiRefuses(
        callable $build,
        string $message,
    ): void {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/' . preg_quote($message, '/') . '/');

        $build();
    }

    public function testTheChargeTypesAreDocumentedWithTheOfficialLabels(): void
    {
        $doc = (string) (new \ReflectionClass(CondominiumCharge::class))->getDocComment();

        $labels = ['Ordinário', 'Privativo', 'FPP', 'Impostos e Taxas', 'Fundo de Reserva'];

        foreach ($labels as $label) {
            $this->assertStringContainsString($label, $doc);
        }

        $this->assertStringNotContainsString('extraordinary', $doc);
    }

    public function testAnyDetailTypeFitsChargeNinetyNine(): void
    {
        $charge = new CondominiumCharge('99', '3.00', 'Other', [
            new CondominiumChargeDetail('007', '1.00'),
            new CondominiumChargeDetail('030', '2.00'),
        ]);

        $this->assertCount(2, $charge->toArray()['details']);
    }

    public function testDetailNineNineNineFitsEveryCharge(): void
    {
        $charge = new CondominiumCharge('03', '2.00', details: [
            new CondominiumChargeDetail('018', '1.00'),
            new CondominiumChargeDetail('999', '1.00', 'Extra'),
        ]);

        $this->assertSame('2.00', $charge->toArray()['amount']);
    }
}
