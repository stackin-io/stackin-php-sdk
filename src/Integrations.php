<?php

declare(strict_types=1);

namespace Stackin;

use Stackin\Errors\InvoiceError;

/**
 * What the platforms connected to the company report: its integrations,
 * their orders and their personal-data requests, read only.
 *
 * Company data, so every method takes $company for one call over the
 * client's own. Everything is read in the credential's environment and
 * needs integration:read on an OAuth credential; an API key has it. The
 * $integrationId is the id list() returns. An id the company does not
 * have is an ApiError 404 with errorCode integration_not_found.
 */
final class Integrations extends Client
{
    /**
     * The statuses an order can be filtered by.
     *
     * @var list<string>
     */
    public const ORDER_STATUSES = [
        'received',
        'pending_payment',
        'awaiting_manual',
        'pending_fiscal_map',
        'pending_tax_id',
        'pending_address',
        'issuing',
        'authorized',
        'rejected',
        'failed',
        'cancelled',
    ];

    /**
     * Every integration of the company, uninstalled ones included, with
     * its order counts. A plain list, not a page.
     *
     * @return list<array<string, mixed>>
     */
    public function list(?string $company = null): array
    {
        return $this->requestList('/integrations', company: $company);
    }

    /**
     * One integration.
     *
     * @return array<string, mixed>
     */
    public function get(string $integrationId, ?string $company = null): array
    {
        return $this->request(
            'GET',
            '/integrations/' . FiscalReference::segment($integrationId),
            company: $company,
        );
    }

    /**
     * A page of the integration's orders, most recently updated first.
     *
     * $status is one of ORDER_STATUSES. This route pages by $page (from 1)
     * and $perPage (1 to 100, 20 when left out), not by limit and offset.
     *
     * @return array<string, mixed>
     */
    public function orders(
        string $integrationId,
        ?string $status = null,
        ?int $page = null,
        ?int $perPage = null,
        ?string $company = null,
    ): array {
        if ($status !== null && !in_array($status, self::ORDER_STATUSES, true)) {
            throw new InvoiceError(
                "unknown status: {$status}. Known: " . implode(', ', self::ORDER_STATUSES),
            );
        }

        $query = [];
        if ($status !== null) {
            $query['status'] = $status;
        }
        if ($page !== null) {
            $query['page'] = (string) $page;
        }
        if ($perPage !== null) {
            $query['per_page'] = (string) $perPage;
        }

        return $this->request(
            'GET',
            '/integrations/' . FiscalReference::segment($integrationId) . '/orders',
            query: $query,
            company: $company,
        );
    }

    /**
     * The personal-data requests the platform forwarded, newest first. A
     * plain list, not a page.
     *
     * @return list<array<string, mixed>>
     */
    public function dataRequests(string $integrationId, ?string $company = null): array
    {
        return $this->requestList(
            '/integrations/' . FiscalReference::segment($integrationId) . '/data-requests',
            company: $company,
        );
    }
}
