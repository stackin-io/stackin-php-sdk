<?php

declare(strict_types=1);

namespace Stackin;

use DateTimeInterface;

/**
 * The person behind an OAuth token: their profile, the account they bill
 * on and their notifications.
 *
 * An API key belongs to a company, not a person, so every method here
 * answers an API key with UserRequiredError (403 user_required); only a
 * token a user approved reaches it. No company is named, and what is
 * listed is limited to the companies the token was granted. The scopes
 * are account:read (profile, account), billing:read (usage, plans,
 * credit transactions, credit packs) and notifications.
 *
 * The company's own usage stays Client::usage(); accountUsage() is the
 * account-wide one.
 */
final class Me extends Client
{
    /**
     * The user who approved the token: id, e-mail, name and language.
     *
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        return $this->request('GET', '/me');
    }

    /**
     * The account the user bills on, its balance and the companies it
     * pays for.
     *
     * @return array<string, mixed>
     */
    public function account(): array
    {
        return $this->request('GET', '/me/account');
    }

    /**
     * The plan and how much of it the account has used, account-wide.
     *
     * @return array<string, mixed>
     */
    public function accountUsage(): array
    {
        return $this->request('GET', '/me/account/usage');
    }

    /**
     * Usage by company and day, the money charged and the next renewal.
     *
     * @return array<string, mixed>
     */
    public function usageDetails(): array
    {
        return $this->request('GET', '/me/account/usage/details');
    }

    /**
     * The plans the account can switch to without checkout.
     *
     * @return list<array<string, mixed>>
     */
    public function plans(): array
    {
        return $this->requestList('/me/account/plans');
    }

    /**
     * The account's ledger: purchases, grants and consumption, a page.
     *
     * Empty unless the user owns the account. $type narrows by kind,
     * $companyId to one of the granted companies and $since (a date, or
     * RFC 3339 text) to what happened after it.
     *
     * @return array<string, mixed>
     */
    public function creditTransactions(
        ?int $limit = null,
        ?int $offset = null,
        ?string $sortBy = null,
        ?string $orderBy = null,
        ?string $type = null,
        ?string $companyId = null,
        DateTimeInterface|string|null $since = null,
    ): array {
        $query = self::pageQuery($limit, $offset, $sortBy, $orderBy);
        if ($type !== null) {
            $query['type'] = $type;
        }
        if ($companyId !== null) {
            $query['company_id'] = $companyId;
        }
        if ($since !== null) {
            $query['since'] = $since instanceof DateTimeInterface
                ? $since->format(DateTimeInterface::RFC3339)
                : $since;
        }

        return $this->request('GET', '/me/account/credit-transactions', query: $query);
    }

    /**
     * The credit packs available for purchase.
     *
     * @return list<array<string, mixed>>
     */
    public function creditPacks(): array
    {
        return $this->requestList('/me/account/credit-packs');
    }

    /**
     * A page of the user's notifications about the granted companies,
     * unread first, with the unread count and the total.
     *
     * $limit is 1 to 100.
     *
     * @return array<string, mixed>
     */
    public function notifications(?int $limit = null, ?int $offset = null): array
    {
        $query = [];
        if ($limit !== null) {
            $query['limit'] = (string) $limit;
        }
        if ($offset !== null) {
            $query['offset'] = (string) $offset;
        }

        return $this->request('GET', '/me/notifications', query: $query);
    }

    /**
     * Marks one notification read. ApiError 404 when the inbox does not
     * show it.
     */
    public function markNotificationRead(string $notificationId): void
    {
        $this->send(
            'POST',
            '/me/notifications/' . FiscalReference::segment($notificationId) . '/read',
        );
    }

    /**
     * Marks every notification the inbox shows as read.
     */
    public function markAllNotificationsRead(): void
    {
        $this->send('POST', '/me/notifications/read-all');
    }
}
