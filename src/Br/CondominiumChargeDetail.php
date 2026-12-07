<?php

declare(strict_types=1);

namespace Stackin\Br;

/**
 * One part of a condominium charge (gDetCobranca). `type` is the three-digit
 * tpDetCobranca, 001 to 036 or 999 for another, which needs `description`.
 */
final class CondominiumChargeDetail
{
    public readonly string $type;

    public readonly string $amount;

    public readonly ?string $description;

    public function __construct(
        string $type,
        float|string $amount,
        ?string $description = null,
    ) {
        $this->type = Check::requiredPattern(
            $type,
            'ibs_cbs.condominium.charges.details.type',
            '/^(0[0-2][0-9]|03[0-6]|999)$/',
            '001 to 036 or 999',
        );
        $this->amount = Check::requiredDecimal(
            $amount,
            'ibs_cbs.condominium.charges.details.amount',
            0,
            false,
            999999999999999.99,
            2,
        );
        $this->description = Check::text(
            $description,
            'ibs_cbs.condominium.charges.details.description',
            1,
            150,
        );

        if ($this->type === '000') {
            Check::fail(
                'ibs_cbs.condominium.charges.details.type',
                'must be 001 to 036 or 999',
            );
        }

        if (($this->type === '999') !== ($this->description !== null)) {
            Check::fail(
                'ibs_cbs.condominium.charges.details.description',
                'goes with type 999 only, and type 999 needs it',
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
        ]);
    }
}
