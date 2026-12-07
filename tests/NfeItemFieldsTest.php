<?php

declare(strict_types=1);

namespace Stackin\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stackin\Br\IbsCbs;
use Stackin\Br\IbsCbsSimplesNational;
use Stackin\Br\Product;
use Stackin\Br\ReferencedDocument;
use Stackin\Errors\InvoiceError;

final class NfeItemFieldsTest extends TestCase
{
    private const KEY = '35240112345678000190550010000001231234567890';

    /**
     * @param array<string, mixed> $extra
     */
    private function item(array $extra = []): Product
    {
        return new Product(...[
            'description' => 'Widget',
            'amount' => 10.0,
            'ncm' => '84713012',
            'cfop' => '5102',
            ...$extra,
        ]);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function br(array $extra = []): array
    {
        $br = $this->item($extra)->toArray()['product']['br'];
        $this->assertIsArray($br);

        return $br;
    }

    public function testNothingNewIsSentWhenNoneIsGiven(): void
    {
        $br = $this->br();

        foreach (
            ['simples_activity', 'net_unit_price', 'net_amount', 'referenced_document'] as $key
        ) {
            $this->assertArrayNotHasKey($key, $br);
        }
    }

    public function testSendsTheItemFieldsUnderBr(): void
    {
        $br = $this->br([
            'simplesActivity' => '03',
            'netUnitPrice' => 9.5,
            'netAmount' => '9.50',
            'referencedDocument' => new ReferencedDocument(self::KEY, 12),
        ]);

        $this->assertSame('03', $br['simples_activity']);
        $this->assertSame('9.5', $br['net_unit_price']);
        $this->assertSame('9.50', $br['net_amount']);
        $this->assertSame(
            ['access_key' => self::KEY, 'item_number' => 12],
            $br['referenced_document'],
        );
    }

    public function testReferencedDocumentLeavesTheItemNumberOutWhenNull(): void
    {
        $this->assertSame(
            ['access_key' => self::KEY],
            (new ReferencedDocument(self::KEY))->toArray(),
        );
    }

    /**
     * @return array<string, array{int}>
     */
    public static function refusedItemNumbers(): array
    {
        return ['zero' => [0], 'above 990' => [991]];
    }

    #[DataProvider('refusedItemNumbers')]
    public function testReferencedDocumentRefusesAnItemNumberOutOfRange(int $number): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/item_number/');

        new ReferencedDocument(self::KEY, $number);
    }

    public function testReferencedDocumentTakesAnAlphanumericKey(): void
    {
        $key = '352401' . '12AB34CD56EF' . '55001000000123123456789012';

        $this->assertSame(44, strlen($key));
        $this->assertSame($key, (new ReferencedDocument($key))->toArray()['access_key']);
    }

    public function testReferencedDocumentRefusesLettersOutsideTheCnpjPart(): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/access_key/');

        new ReferencedDocument('35240112345678000190A50010000001231234567890');
    }

    public function testReferencedDocumentRefusesAShortKey(): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/access_key/');

        new ReferencedDocument('1234');
    }

    public function testRefusesAnActivityOutsideTheTable(): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/simplesActivity/');

        $this->item(['simplesActivity' => '05']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unpairedNetValues(): array
    {
        return [
            'price alone' => [['netUnitPrice' => 9.5]],
            'amount alone' => [['netAmount' => 9.5]],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('unpairedNetValues')]
    public function testRefusesOneNetValueWithoutTheOther(array $extra): void
    {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/netUnitPrice and netAmount/');

        $this->item($extra);
    }

    public function testRefusesANegativeNetValue(): void
    {
        $this->expectException(InvoiceError::class);

        $this->item(['netUnitPrice' => '-1', 'netAmount' => '-1']);
    }

    public function testExtraGroupsCarryingTheNewKeysStayOnBr(): void
    {
        $br = $this->br(['extraGroups' => ['simples_activity' => '01']]);

        $this->assertSame('01', $br['simples_activity']);
        $this->assertArrayNotHasKey('extra_groups', $br);
    }

    public function testSimplesNationalGoesUnderIbsCbs(): void
    {
        $group = (new IbsCbs(
            cst: '000',
            classification: '000001',
            simplesNational: new IbsCbsSimplesNational(cbsRate: 0.9, ibsRate: 0.1),
        ))->toArray();

        $this->assertSame(['ibs_rate' => 0.1, 'cbs_rate' => 0.9], $group['simples_national']);
    }

    public function testSimplesNationalLeavesTheIbsRateOutWhenNull(): void
    {
        $this->assertSame(
            ['cbs_rate' => 0.9],
            (new IbsCbsSimplesNational(cbsRate: 0.9))->toArray(),
        );
    }

    public function testSimplesNationalIsLeftOutWhenNotGiven(): void
    {
        $group = (new IbsCbs(cst: '000', classification: '000001'))->toArray();

        $this->assertArrayNotHasKey('simples_national', $group);
    }

    /**
     * @return array<string, array{float, ?float, string}>
     */
    public static function refusedRates(): array
    {
        return [
            'cbs above 100' => [100.1, null, 'cbs_rate'],
            'cbs below 0' => [-0.1, null, 'cbs_rate'],
            'ibs above 100' => [1.0, 101.0, 'ibs_rate'],
            'ibs below 0' => [1.0, -1.0, 'ibs_rate'],
        ];
    }

    #[DataProvider('refusedRates')]
    public function testSimplesNationalRefusesARateOutOfRange(
        float $cbs,
        ?float $ibs,
        string $field,
    ): void {
        $this->expectException(InvoiceError::class);
        $this->expectExceptionMessageMatches('/' . $field . '/');

        new IbsCbsSimplesNational($cbs, $ibs);
    }
}
