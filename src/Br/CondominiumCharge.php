<?php

declare(strict_types=1);

namespace Stackin\Br;

/**
 * One condominium charge (gCobranca). `type` is the tpCobranca: "01" Ordinário,
 * "02" Privativo, "03" FPP (Fundo de Promoção e Propaganda), "04"
 * Impostos e Taxas, "05" Fundo de Reserva, "99" Outra Cobrança, which needs
 * `description`. With `details` (1 to 20) the amount equals their sum, and
 * each detail's type is one the charge's type takes.
 */
final class CondominiumCharge
{
    private const DETAILS = [
        '01' => ['001', '002', '003', '004', '005', '006', '018', '035', '036'],
        '02' => [
            '007', '008', '009', '010', '011', '012', '013', '014', '017', '018',
            '019', '023', '025', '026', '027', '029', '031', '032', '033', '034',
        ],
        '03' => ['018', '028'],
        '04' => ['015', '016', '020', '021', '022', '024'],
        '05' => ['018', '030'],
    ];

    public readonly string $type;

    public readonly string $amount;

    public readonly ?string $description;

    /** @var list<CondominiumChargeDetail>|null */
    public readonly ?array $details;

    /**
     * @param list<CondominiumChargeDetail>|null $details
     */
    public function __construct(
        string $type,
        float|string $amount,
        ?string $description = null,
        ?array $details = null,
    ) {
        $this->type = Check::requiredChoice(
            $type,
            'ibs_cbs.condominium.charges.type',
            ['01', '02', '03', '04', '05', '99'],
        );
        $this->amount = Check::requiredDecimal(
            $amount,
            'ibs_cbs.condominium.charges.amount',
            0,
            false,
            999999999999999.99,
            2,
        );
        $this->description = Check::text(
            $description,
            'ibs_cbs.condominium.charges.description',
            1,
            150,
        );
        $checked = Check::objects(
            $details,
            'ibs_cbs.condominium.charges.details',
            20,
            CondominiumChargeDetail::class,
        );
        /** @var list<CondominiumChargeDetail>|null $checked */
        $this->details = $checked;

        if (($this->type === '99') !== ($this->description !== null)) {
            Check::fail(
                'ibs_cbs.condominium.charges.description',
                'goes with type 99 only, and type 99 needs it',
            );
        }

        $this->checkDetails();
    }

    public function cents(): int
    {
        return self::toCents($this->amount);
    }

    public static function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function checkDetails(): void
    {
        if ($this->details === null) {
            return;
        }

        $allowed = self::DETAILS[$this->type] ?? null;
        $sum = 0;

        foreach ($this->details as $detail) {
            $fits = $allowed === null
                || $detail->type === '999'
                || in_array($detail->type, $allowed, true);

            if (!$fits) {
                Check::fail(
                    'ibs_cbs.condominium.charges.details.type',
                    "{$detail->type} does not go with charge type {$this->type}",
                );
            }

            $cents = self::toCents($detail->amount);

            if ($cents > $this->cents()) {
                Check::fail(
                    'ibs_cbs.condominium.charges.details.amount',
                    'exceeds the charge amount',
                );
            }

            $sum += $cents;
        }

        if ($sum !== $this->cents()) {
            Check::fail(
                'ibs_cbs.condominium.charges.amount',
                'must equal the sum of its details',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Check::compact([
            'type' => $this->type,
            'description' => $this->description,
            'amount' => $this->amount,
            'details' => Check::arrays($this->details),
        ]);
    }
}
