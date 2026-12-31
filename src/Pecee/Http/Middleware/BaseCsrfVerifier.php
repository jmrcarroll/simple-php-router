<?php

namespace Pecee\Http\Middleware;

use Pecee\Http\Middleware\Exceptions\TokenMismatchException;
use Pecee\Http\Security\CookieTokenProvider;
use Pecee\Http\Security\ITokenProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class BaseCsrfVerifier implements IMiddleware
{
    public const POST_KEY = 'csrf_token';
    public const HEADER_KEY = 'X-CSRF-TOKEN';

    /**
     * Urls to ignore. You can use * to exclude all sub-urls on a given path.
     * For example: /admin/*
     * @var array
     */
    protected array $except = [];

    /**
     * Urls to include. Can be used to include urls from a certain path.
     * @var array
     */
    protected array $include = [];

    /**
     * @var ITokenProvider
     */
    protected ITokenProvider $tokenProvider;

    /**
     * BaseCsrfVerifier constructor.
     */
    public function __construct()
    {
        $this->tokenProvider = new CookieTokenProvider();
    }

    protected function isIncluded(ServerRequestInterface $request): bool
    {
        if (count($this->include) > 0) {
            foreach ($this->include as $includeUrl) {
                $includeUrl = rtrim($includeUrl, '/');
                if ($includeUrl[strlen($includeUrl) - 1] === '*') {
                    $includeUrl = rtrim($includeUrl, '*');
                    return stripos((string)$request->getUri(), $includeUrl) !== false;
                }

                return ($includeUrl === rtrim($request->getUri()->getPath(), '/'));
            }
        }

        return false;
    }

    /**
     * Check if the url matches the urls in the except property
     * @param ServerRequestInterface $request
     * @return bool
     */
    protected function skip(ServerRequestInterface $request): bool
    {
        if (count($this->except) === 0) {
            return false;
        }

        foreach ($this->except as $url) {
            $url = rtrim($url, '/');
            if ($url[strlen($url) - 1] === '*') {
                $url = rtrim($url, '*');
                $skip = stripos((string)$request->getUri(), $url) !== false;
            } else {
                $skip = ($url === rtrim($request->getUri()->getPath(), '/'));
            }

            if ($skip === true) {

                $skip = !$this->isIncluded($request);

                if ($skip === false) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Handle request
     *
     * @param ServerRequestInterface $request
     * @throws TokenMismatchException
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->tokenProvider instanceof CookieTokenProvider) {
            $cookieToken = $request->getCookieParams()[CookieTokenProvider::CSRF_KEY] ?? null;
            $this->tokenProvider->setRequestToken(is_string($cookieToken) ? $cookieToken : null);
        }

        $method = strtolower($request->getMethod());
        if ($this->skip($request) === false && in_array($method, ['post', 'put', 'patch', 'delete'], true)) {
            $body = $request->getParsedBody();
            $body = is_array($body) ? $body : [];

            $token = $body[static::POST_KEY] ?? $request->getHeaderLine(static::HEADER_KEY);

            if ($this->tokenProvider->validate((string)$token) === false) {
                throw new TokenMismatchException('Invalid CSRF-token.');
            }

        }

        $response = $handler->handle($request);
        if ($this->tokenProvider instanceof CookieTokenProvider) {
            $response = $response->withAddedHeader('Set-Cookie', $this->tokenProvider->getCookieHeader());
        }

        return $response;
    }

    public function getTokenProvider(): ITokenProvider
    {
        return $this->tokenProvider;
    }

    /**
     * Set token provider
     * @param ITokenProvider $provider
     */
    public function setTokenProvider(ITokenProvider $provider): void
    {
        $this->tokenProvider = $provider;
    }

}