<?php

namespace Pecee\Http\Security;

use Exception;
use Pecee\Http\Security\Exceptions\SecurityException;

class CookieTokenProvider implements ITokenProvider
{
    public const CSRF_KEY = 'CSRF-TOKEN';

    /**
     * @var string
     */
    protected ?string $token = null;

    /**
     * @var int
     */
    protected int $cookieTimeoutMinutes = 120;

    /**
     * CookieTokenProvider constructor.
     * @throws SecurityException
     */
    public function __construct()
    {
        $this->token = $this->generateToken();
    }

    /**
     * Generate random identifier for CSRF token
     *
     * @return string
     * @throws SecurityException
     */
    public function generateToken(): string
    {
        try {
            return bin2hex(random_bytes(32));
        } catch (Exception $e) {
            throw new SecurityException($e->getMessage(), (int)$e->getCode(), $e->getPrevious());
        }
    }

    /**
     * Validate valid CSRF token
     *
     * @param string $token
     * @return bool
     */
    public function validate(string $token): bool
    {
        if ($this->getToken() !== null) {
            return hash_equals($token, $this->getToken());
        }

        return false;
    }

    /**
     * Set csrf token cookie
     * Overwrite this method to save the token to another storage like session etc.
     *
     * @param string $token
     */
    public function setToken(string $token): void
    {
        $this->token = $token;
    }

    public function setRequestToken(?string $token): void
    {
        $this->token = $token ?? $this->generateToken();
    }

    public function getCookieHeader(): string
    {
        $cookie = rawurlencode(static::CSRF_KEY) . '=' . rawurlencode((string)$this->token)
            . '; Path=/; Max-Age=' . (60 * $this->cookieTimeoutMinutes);
        $domain = (string)ini_get('session.cookie_domain');
        if ($domain !== '') {
            $cookie .= '; Domain=' . $domain;
        }
        if (filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN)) {
            $cookie .= '; Secure';
        }
        if (filter_var(ini_get('session.cookie_httponly'), FILTER_VALIDATE_BOOLEAN)) {
            $cookie .= '; HttpOnly';
        }

        return $cookie;
    }

    /**
     * Get csrf token
     * @param string|null $defaultValue
     * @return string|null
     */
    public function getToken(?string $defaultValue = null): ?string
    {
        return $this->token ?? $defaultValue;
    }

    /**
     * Refresh existing token
     */
    public function refresh(): void
    {
    }

    /**
     * Get timeout for cookie in minutes
     * @return int
     */
    public function getCookieTimeoutMinutes(): int
    {
        return $this->cookieTimeoutMinutes;
    }

    /**
     * Set cookie timeout in minutes
     * @param int $minutes
     */
    public function setCookieTimeoutMinutes(int $minutes): void
    {
        $this->cookieTimeoutMinutes = $minutes;
    }

}