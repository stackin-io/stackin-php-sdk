<?php

declare(strict_types=1);

namespace Stackin\Br;

/**
 * The IBS and CBS a Simples Nacional issuer pays inside the regime (gTribSN),
 * sent under `br.ibs_cbs.simples_national`: `cbsRate` (pCBSSN) and `ibsRate`
 * (pIBSSN), percentages from 0 to 100. Which issuers take it, and whether
 * `ibsRate` is required or refused, is the API's to answer (NT 2026.005).
 */
final class IbsCbsSimplesNational
{
    public readonly float $cbsRate;

    public readonly ?float $ibsRate;

    public function __construct(float $cbsRate, ?float $ibsRate = null)
    {
        $this->cbsRate = Check::requiredNumber(
            $cbsRate,
            'ibs_cbs.simples_national.cbs_rate',
            0,
            100,
        );
        $this->ibsRate = Check::number(
            $ibsRate,
            'ibs_cbs.simples_national.ibs_rate',
            0,
            100,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Check::compact([
            'ibs_rate' => $this->ibsRate,
            'cbs_rate' => $this->cbsRate,
        ]);
    }
}
