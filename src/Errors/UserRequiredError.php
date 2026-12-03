<?php

declare(strict_types=1);

namespace Stackin\Errors;

/**
 * A 403 with detail.error user_required: the route reads a person's own
 * data (/me), and an API key belongs to a company, not a person.
 * $description is the API's explanation.
 *
 * Never retried: only an OAuth token a user approved reaches it.
 */
final class UserRequiredError extends ApiError
{
    public function __construct(
        int $statusCode,
        string $detail,
        public readonly string $description,
    ) {
        parent::__construct($statusCode, $detail);
    }
}
