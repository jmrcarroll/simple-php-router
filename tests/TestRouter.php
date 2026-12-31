<?php

class TestRouter extends \Pecee\SimpleRouter\SimpleRouter
{

    public static function router(?\Psr\Http\Message\ServerRequestInterface $request = null): \Pecee\SimpleRouter\Router
    {
        if ($request === null) {
            $router = parent::router();
            try {
                $router->getRequest();
            } catch (\LogicException $exception) {
                return parent::router(static::createRequest('/'));
            }

            return $router;
        }

        return parent::router($request);
    }

    public function __construct()
    {
        static::router(static::createRequest('/'));
    }

    public static function reset(): void
    {
        parent::reset();
    }

    public static function debugNoReset(string $testUrl, string $testMethod = 'get'): void
    {
        $host = static::router()->getRequest()->getUri()->getHost() ?: 'testhost.com';
        static::router(static::createRequest($testUrl, $testMethod, $host));

        $response = static::start();
        echo $response->getBody();

    }

    public static function createRequest(string $url, string $method = 'get', string $host = 'testhost.com'): \Psr\Http\Message\ServerRequestInterface
    {
        $factory = new \GuzzleHttp\Psr7\HttpFactory();
        $uri = $factory->createUri($url);
        if ($uri->getHost() === '') {
            $uri = $uri->withHost($host)->withScheme('http');
        }

        return $factory->createServerRequest(strtoupper($method), $uri, $_SERVER);
    }

    public static function debug(string $testUrl, string $testMethod = 'get', bool $reset = true): void
    {
        try {
            static::debugNoReset($testUrl, $testMethod);
        } catch (\Exception $e) {
            static::$defaultNamespace = null;
            static::reset();
            throw $e;
        }

        if ($reset === true) {
            static::$defaultNamespace = null;
            static::reset();
        }

    }

    public static function debugOutput(string $testUrl, string $testMethod = 'get', bool $reset = true): string
    {
        $response = null;

        // Route request
        ob_start();
        static::debug($testUrl, $testMethod, $reset);
        $response = ob_get_clean();

        // Return response
        return $response;
    }

    public static function debugOutputNoReset(string $testUrl, string $testMethod = 'get', bool $reset = true): string
    {
        $response = null;

        // Route request
        ob_start();
        static::debugNoReset($testUrl, $testMethod, $reset);
        $response = ob_get_clean();

        // Return response
        return $response;
    }

}