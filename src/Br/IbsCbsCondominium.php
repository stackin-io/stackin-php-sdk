<?php

declare(strict_types=1);

namespace Stackin\Br;

use DateTimeInterface;

/**
 * The NFS-e condominium group of the IBS/CBS (IBSCBS/condominios), for the
 * national code 99.05 only, sent under `br.ibs_cbs.condominium`.
 * `originalDueDate` is the charges' dVencOrig. `charges` are 1 to 20, and no
 * type repeats but "99"; `discounts` are 1 to 10. The API checks the sums
 * against the line amount and discounts, and refuses the group in production
 * (IBS_CBS_FIELD_LAYOUT_UNSUPPORTED): the homologation layout takes it.
 */
final class IbsCbsCondominium
{
    public readonly string $originalDueDate;

    /** @var list<CondominiumCharge> */
    public readonly array $charges;

    /** @var list<CondominiumDiscount>|null */
    public readonly ?array $discounts;

    /**
     * @param list<CondominiumCharge> $charges
     * @param list<CondominiumDiscount>|null $discounts
     */
    public function __construct(
        DateTimeInterface|string $originalDueDate,
        array $charges,
        ?array $discounts = null,
    ) {
        $this->originalDueDate = Check::requiredDay(
            $originalDueDate,
            'ibs_cbs.condominium.original_due_date',
        );
        $checked = Check::objects(
            $charges,
            'ibs_cbs.condominium.charges',
            20,
            CondominiumCharge::class,
        );

        if ($checked === null) {
            Check::fail('ibs_cbs.condominium.charges', 'takes 1 to 20 entries');
        }

        /** @var list<CondominiumCharge> $checked */
        $this->charges = $checked;
        $discountList = Check::objects(
            $discounts,
            'ibs_cbs.condominium.discounts',
            10,
            CondominiumDiscount::class,
        );
        /** @var list<CondominiumDiscount>|null $discountList */
        $this->discounts = $discountList;

        $types = [];
        foreach ($this->charges as $charge) {
            if ($charge->type !== '99') {
                $types[] = $charge->type;
            }
        }

        if (count(array_unique($types)) !== count($types)) {
            Check::fail('ibs_cbs.condominium.charges', 'repeats a type; only 99 may repeat');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Check::compact([
            'original_due_date' => $this->originalDueDate,
            'charges' => Check::arrays($this->charges),
            'discounts' => Check::arrays($this->discounts),
        ]);
    }
}
