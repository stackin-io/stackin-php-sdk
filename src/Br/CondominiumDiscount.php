<?php

declare(strict_types=1);

namespace Stackin\Br;

/**
 * A discount on the condominium charges (gDesconto). `type` "1" is
 * unconditional and adds up to the line's discount; "2" is conditional and
 * adds up to its `conditionalDiscount`.
 */
final class CondominiumDiscount
{
    public readonly string $type;

    public readonly string $amount;

    public readonly string $description;

    public function __construct(string $type, float|string $amount, string $description)
    {
        $this->type = Check::requiredChoice(
            $type,
            'ibs_cbs.condominium.discounts.type',
            ['1', '2'],
        );
        $this->amount = Check::requiredDecimal(
            $amount,
            'ibs_cbs.condominium.discounts.amount',
            0,
            false,
            999999999999999.99,
            2,
        );
        $this->description = Check::required(
            $description,
            'ibs_cbs.condominium.discounts.description',
            1,
            150,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'amount' => $this->amount,
            'description' => $this->description,
        ];
    }
}
