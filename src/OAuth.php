<?php

declare(strict_types=1);

namespace Stackin;

use Closure;
use DateTimeImmutable;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\GuzzleException;
use LogicException;
use SensitiveParameter;
use Stackin\Errors\ApiError;
use Stackin\Errors\ConnectionFailedError;

/**
 * An OAuth2 credential for a public client: it holds the refresh token and
 * renews the access token through POST /oauth/token.
 *
 * Every renewal rotates the refresh token, so $onRefresh receives the new
 * pair and the caller must persist it before the old one is lost. $lock
 * serializes the renewal; the default guards one process only.
 *
 * Neither token appears in var_dump, print_r or an error message.
 */
final class OAuth
{
    public const REFRESH_MARGIN = 60;

    private string $refreshToken;
    private ?string $accessToken;
    private ?DateTimeImmutable $expiresAt;
    private ?string $baseUrl;
    private readonly OAuthLock $lock;
    private readonly ?Closure $onRefresh;

    /**
     * $baseUrl is the auth server; left out, it is the client's own host.
     * $onRefresh is called as ($accessToken, $refreshToken, $expiresAt).
     *
     * @param (callable(string, string, DateTimeImmutable): void)|null $onRefresh
     */
    public function __construct(
        private readonly string $clientId,
        #[SensitiveParameter]
        string $refreshToken,
        #[SensitiveParameter]
        ?string $accessToken = null,
        ?DateTimeImmutable $expiresAt = null,
        ?string $baseUrl = null,
        ?callable $onRefresh = null,
        ?OAuthLock $lock = null,
    ) {
        $this->refreshToken = $refreshToken;
        $this->accessToken = $accessToken;
        $this->expiresAt = $expiresAt;
        $this->baseUrl = $baseUrl !== null ? rtrim($baseUrl, '/') : null;
        $this->onRefresh = $onRefresh !== null ? Closure::fromCallable($onRefresh) : null;
        $this->lock = $lock ?? new MemoryLock();
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * Where the token endpoint lives when no $baseUrl was given.
     */
    public function useDefaultBaseUrl(string $baseUrl): void
    {
        $this->baseUrl ??= rtrim($baseUrl, '/');
    }

    /**
     * The access token in force: the held one, or a renewed one when none is
     * held or fewer than REFRESH_MARGIN seconds remain.
     */
    public function accessToken(?HttpClient $http = null): string
    {
        if ($this->fresh()) {
            return (string) $this->accessToken;
        }

        return $this->refresh($http, $this->accessToken);
    }

    /**
     * Renews the pair, unless another caller already did while this one waited
     * for the lock: $stale is the token the caller saw refused or expired.
     */
    public function refresh(?HttpClient $http = null, ?string $stale = null): string
    {
        $this->lock->acquire();

        try {
            if ($this->fresh() && $this->accessToken !== $stale) {
                return (string) $this->accessToken;
            }

            return $this->exchange($http ?? new HttpClient(['http_errors' => false]));
        } finally {
            $this->lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'clientId' => $this->clientId,
            'expiresAt' => $this->expiresAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('OAuth cannot be serialized: it holds tokens.');
    }

    private function fresh(): bool
    {
        if ($this->accessToken === null || $this->accessToken === '') {
            return false;
        }
        if ($this->expiresAt === null) {
            return true;
        }

        return $this->expiresAt->getTimestamp() - time() >= self::REFRESH_MARGIN;
    }

    private function exchange(HttpClient $http): string
    {
        $url = ($this->baseUrl ?? Client::DEFAULT_BASE_URL) . '/oauth/token';

        try {
            $response = $http->request('POST', $url, [
                'form_params' => [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $this->refreshToken,
                    'client_id' => $this->clientId,
                ],
                'headers' => ['Accept' => 'application/json'],
            ]);
        } catch (GuzzleException $error) {
            throw new ConnectionFailedError('token refresh failed: ' . $error->getMessage());
        }

        $status = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);
        $decoded = is_array($decoded) ? $decoded : [];

        $access = $decoded['access_token'] ?? null;
        $next = $decoded['refresh_token'] ?? null;
        if ($status < 200 || $status >= 300 || !is_string($access) || !is_string($next)) {
            throw new ApiError($status, self::failure($decoded));
        }

        $expiresIn = $decoded['expires_in'] ?? 3600;
        $seconds = is_numeric($expiresIn) ? (int) $expiresIn : 3600;
        $expiresAt = new DateTimeImmutable('@' . (time() + $seconds));

        $this->accessToken = $access;
        $this->refreshToken = $next;
        $this->expiresAt = $expiresAt;

        if ($this->onRefresh !== null) {
            ($this->onRefresh)($access, $next, $expiresAt);
        }

        return $access;
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function failure(array $body): string
    {
        foreach (['error_description', 'detail', 'error'] as $key) {
            $value = $body[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return 'token refresh failed';
    }
}
