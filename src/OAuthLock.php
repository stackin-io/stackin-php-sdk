<?php

declare(strict_types=1);

namespace Stackin;

/**
 * Serializes the token refresh. An implementation backed by a file lock, a
 * database row or a cache key makes several processes share one renewal.
 */
interface OAuthLock
{
    public function acquire(): void;

    public function release(): void;
}
