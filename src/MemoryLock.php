<?php

declare(strict_types=1);

namespace Stackin;

/**
 * The default OAuthLock: it guards one process only.
 */
final class MemoryLock implements OAuthLock
{
    private int $holds = 0;

    public function acquire(): void
    {
        $this->holds++;
    }

    public function release(): void
    {
        if ($this->holds > 0) {
            $this->holds--;
        }
    }

    public function held(): bool
    {
        return $this->holds > 0;
    }
}
