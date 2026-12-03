<?php

declare(strict_types=1);

namespace Stackin;

/**
 * What suppliers issued against the company, read by the `id` the
 * Invoice::received() list returns: the figures, one document with its
 * events, and its DANFE.
 *
 * Company data, so every method takes $company for one call over the
 * client's own. Everything is read in the credential's environment and
 * needs invoice:read on an OAuth credential. Listing, collecting,
 * answering and the XML stay on Invoice.
 */
final class ReceivedInvoices extends Client
{
    /**
     * Counts, amount, suppliers and pending answers over the last $days
     * (1 to 365, 30 when left out).
     *
     * @return array<string, mixed>
     */
    public function stats(?int $days = null, ?string $company = null): array
    {
        return $this->request(
            'GET',
            '/received-invoices/stats',
            query: $days !== null ? ['days' => (string) $days] : [],
            company: $company,
        );
    }

    /**
     * One received document: its summary, the full NF-e once it arrived
     * and its events. ApiError 404 when the id is not this company's in
     * the credential's environment.
     *
     * @return array<string, mixed>
     */
    public function detail(string $receivedId, ?string $company = null): array
    {
        return $this->request(
            'GET',
            '/received-invoices/' . FiscalReference::segment($receivedId) . '/detail',
            company: $company,
        );
    }

    /**
     * The DANFE drawn from the stored procNFe, as raw bytes.
     *
     * ApiError 404 until the full document has arrived (manifest it with
     * Invoice::manifest()), PaymentRequiredError with
     * RECEIVED_PAYMENT_REQUIRED when the account cannot pay for the
     * document.
     */
    public function pdf(string $receivedId, ?string $company = null): string
    {
        return $this->send(
            'GET',
            '/received-invoices/' . FiscalReference::segment($receivedId) . '/pdf',
            company: $company,
        );
    }
}
