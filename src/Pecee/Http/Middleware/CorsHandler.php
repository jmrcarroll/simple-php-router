<?php

namespace Pecee\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class CorsHandler implements MiddlewareInterface
{
    protected array $allowedOrigins = [];
    protected array $allowedMethods = [];
    protected array $allowedHeaders = [];
    protected array $exposedHeaders = [];
    protected bool $allowCredentials = false;
    protected ?int $maxAge = null;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '' || !$this->isOriginAllowed($origin)) {
            return $response;
        }

        $wildcard = in_array('*', $this->allowedOrigins, true);
        $allowOrigin = $wildcard && !$this->allowCredentials ? '*' : $origin;
        $response = $response->withHeader('Access-Control-Allow-Origin', $allowOrigin);

        if (!$wildcard || $this->allowCredentials) {
            $response = $this->appendVaryOrigin($response);
        }

        if ($this->allowCredentials) {
            $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        $preflightMethod = $request->getHeaderLine('Access-Control-Request-Method');
        if (strtoupper($request->getMethod()) === 'OPTIONS' && $preflightMethod !== '') {
            $methods = $this->allowedMethods;
            if ($methods === []) {
                $methods = array_map('trim', explode(',', $response->getHeaderLine('Allow')));
            }

            if ($methods !== [] && $this->containsCaseInsensitive($methods, $preflightMethod)) {
                $response = $response->withHeader('Access-Control-Allow-Methods', implode(', ', $methods));
            }

            $requestedHeaders = array_filter(array_map(
                'trim',
                explode(',', $request->getHeaderLine('Access-Control-Request-Headers'))
            ));
            if ($requestedHeaders !== [] && $this->containsAllCaseInsensitive($this->allowedHeaders, $requestedHeaders)) {
                $response = $response->withHeader('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders));
            }

            if ($this->maxAge !== null) {
                $response = $response->withHeader('Access-Control-Max-Age', (string)$this->maxAge);
            }
        } elseif ($this->exposedHeaders !== []) {
            $response = $response->withHeader('Access-Control-Expose-Headers', implode(', ', $this->exposedHeaders));
        }

        return $response;
    }

    protected function isOriginAllowed(string $origin): bool
    {
        return in_array('*', $this->allowedOrigins, true)
            || in_array($origin, $this->allowedOrigins, true);
    }

    protected function containsCaseInsensitive(array $values, string $needle): bool
    {
        foreach ($values as $value) {
            if (strcasecmp((string)$value, $needle) === 0) {
                return true;
            }
        }

        return false;
    }

    protected function containsAllCaseInsensitive(array $values, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (!$this->containsCaseInsensitive($values, $needle)) {
                return false;
            }
        }

        return $values !== [];
    }

    protected function appendVaryOrigin(ResponseInterface $response): ResponseInterface
    {
        $vary = array_filter(array_map('trim', explode(',', $response->getHeaderLine('Vary'))));
        if (!$this->containsCaseInsensitive($vary, 'Origin')) {
            $vary[] = 'Origin';
        }

        return $response->withHeader('Vary', implode(', ', $vary));
    }

    public function setAllowedOrigins(array $origins): self
    {
        $this->allowedOrigins = array_values($origins);
        return $this;
    }

    public function getAllowedOrigins(): array
    {
        return $this->allowedOrigins;
    }

    public function setAllowedMethods(array $methods): self
    {
        $this->allowedMethods = array_values(array_map('strtoupper', $methods));
        return $this;
    }

    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }

    public function setAllowedHeaders(array $headers): self
    {
        $this->allowedHeaders = array_values($headers);
        return $this;
    }

    public function getAllowedHeaders(): array
    {
        return $this->allowedHeaders;
    }

    public function setExposedHeaders(array $headers): self
    {
        $this->exposedHeaders = array_values($headers);
        return $this;
    }

    public function getExposedHeaders(): array
    {
        return $this->exposedHeaders;
    }

    public function setAllowCredentials(bool $allow): self
    {
        $this->allowCredentials = $allow;
        return $this;
    }

    public function getAllowCredentials(): bool
    {
        return $this->allowCredentials;
    }

    public function setMaxAge(?int $seconds): self
    {
        if ($seconds !== null && $seconds < 0) {
            throw new \InvalidArgumentException('CORS max age cannot be negative.');
        }

        $this->maxAge = $seconds;
        return $this;
    }

    public function getMaxAge(): ?int
    {
        return $this->maxAge;
    }
}
