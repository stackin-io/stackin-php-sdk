<?php

declare(strict_types=1);

namespace Stackin\Br;

/**
 * One payment transaction an NF-e is tied to (gPgtoVinc/gPgto). `transactionId`
 * is the provider's idTransacao, 2 to 35 characters; `method` the two-digit
 * tpMeioPgto; `receiverTaxId` the CNPJ of who received the payment;
 * `pspTaxIdRoot` the first 8 characters of the payment provider's CNPJ.
 */
final class PaymentLink
{
    public readonly string $transactionId;

    public readonly string $method;

    public readonly string $receiverTaxId;

    public readonly string $pspTaxIdRoot;

    public function __construct(
        string $transactionId,
        string $method,
        string $receiverTaxId,
        string $pspTaxIdRoot,
    ) {
        $this->transactionId = Check::required(
            $transactionId,
            'payment_links.transaction_id',
            2,
            35,
        );
        $this->method = Check::requiredPattern(
            $method,
            'payment_links.method',
            '/^\d{2}$/',
            '2 digits',
        );
        $this->receiverTaxId = Check::required(
            $receiverTaxId,
            'payment_links.receiver_tax_id',
            1,
            30,
        );
        $this->pspTaxIdRoot = Check::requiredPattern(
            $pspTaxIdRoot,
            'payment_links.psp_tax_id_root',
            '/^[0-9A-Z]{8}$/',
            '8 digits or capital letters',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'transaction_id' => $this->transactionId,
            'method' => $this->method,
            'receiver_tax_id' => $this->receiverTaxId,
            'psp_tax_id_root' => $this->pspTaxIdRoot,
        ];
    }
}
