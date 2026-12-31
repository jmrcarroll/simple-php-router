<?php

namespace Pecee\Http;

use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

class RequestFactory
{
    public static function createServerRequest(): ServerRequestInterface
    {
        $factory = new HttpFactory();

        return self::createServerRequestFromSuperGlobals($factory, $factory, $factory, $factory);
    }

    public static function createRequestFromSuperGlobals(): Request
    {
        $serverParams = $_SERVER;
        $postParams = $_POST;
        $method = RequestMethods::from(strtolower((string)($postParams[Request::FORCE_METHOD_KEY] ?? $serverParams['REQUEST_METHOD'] ?? 'get')));
        $uri = $serverParams['UNENCODED_URL'] ?? urldecode((string)($serverParams['REQUEST_URI'] ?? '/'));

        return new Request(
            $serverParams,
            [],
            $uri,
            $method,
            $_GET,
            $postParams,
            $_FILES
        );
    }

    public static function createServerRequestFromSuperGlobals(
        ServerRequestFactoryInterface $requestFactory,
        UriFactoryInterface $uriFactory,
        StreamFactoryInterface $streamFactory,
        UploadedFileFactoryInterface $uploadedFileFactory
    ): ServerRequestInterface
    {
        $serverParams = $_SERVER;
        $method = (string)($serverParams['REQUEST_METHOD'] ?? 'GET');
        $method = (string)($_POST[Request::FORCE_METHOD_KEY] ?? $method);

        $requestUri = (string)($serverParams['REQUEST_URI'] ?? '/');
        $https = isset($serverParams['HTTPS'])
            && $serverParams['HTTPS'] !== ''
            && strtolower((string)$serverParams['HTTPS']) !== 'off';
        $scheme = ($https || (int)($serverParams['SERVER_PORT'] ?? 0) === 443) ? 'https' : 'http';
        $host = (string)($serverParams['HTTP_HOST'] ?? $serverParams['SERVER_NAME'] ?? '');
        $uri = $host !== '' && !preg_match('/^[a-z][a-z0-9+.-]*:\\/\\//i', $requestUri)
            ? $scheme . '://' . $host . $requestUri
            : $requestUri;

        $request = $requestFactory->createServerRequest($method, $uriFactory->createUri($uri), $serverParams);

        foreach ($serverParams as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $request = $request->withHeader($name, (string)$value);
            }
        }

        foreach (['CONTENT_TYPE', 'CONTENT_LENGTH'] as $key) {
            if (isset($serverParams[$key])) {
                $name = str_replace('_', '-', ucwords(strtolower($key), '_'));
                $request = $request->withHeader($name, (string)$serverParams[$key]);
            }
        }

        $request = $request
            ->withCookieParams($_COOKIE)
            ->withQueryParams($_GET)
            ->withParsedBody($_POST)
            ->withUploadedFiles(self::createUploadedFiles($_FILES, $streamFactory, $uploadedFileFactory));

        $body = $streamFactory->createStreamFromFile('php://input', 'r');
        return $request->withBody($body);
    }

    private static function createUploadedFiles(
        array $files,
        StreamFactoryInterface $streamFactory,
        UploadedFileFactoryInterface $uploadedFileFactory
    ): array
    {
        $uploadedFiles = [];
        foreach ($files as $key => $file) {
            if (!is_array($file) || !array_key_exists('tmp_name', $file)) {
                continue;
            }

            if (is_array($file['tmp_name'])) {
                $uploadedFiles[$key] = self::normalizeNestedFiles($file, $streamFactory, $uploadedFileFactory);
                continue;
            }

            $tmpName = (string)$file['tmp_name'];
            $error = (int)($file['error'] ?? UPLOAD_ERR_OK);
            $stream = $tmpName !== '' && is_file($tmpName)
                ? $streamFactory->createStreamFromFile($tmpName, 'r')
                : $streamFactory->createStream('');

            $uploadedFiles[$key] = $uploadedFileFactory->createUploadedFile(
                $stream,
                isset($file['size']) ? (int)$file['size'] : null,
                $error,
                isset($file['name']) ? (string)$file['name'] : null,
                isset($file['type']) ? (string)$file['type'] : null
            );
        }

        return $uploadedFiles;
    }

    private static function normalizeNestedFiles(
        array $file,
        StreamFactoryInterface $streamFactory,
        UploadedFileFactoryInterface $uploadedFileFactory
    ): array
    {
        $output = [];
        foreach ($file['tmp_name'] as $key => $tmpName) {
            if (is_array($tmpName)) {
                $nested = [];
                foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $field) {
                    $nested[$field] = $file[$field][$key] ?? [];
                }
                $output[$key] = self::normalizeNestedFiles($nested, $streamFactory, $uploadedFileFactory);
                continue;
            }

            $single = [];
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $field) {
                $single[$field] = $file[$field][$key] ?? null;
            }
            $output[$key] = self::createUploadedFiles(['file' => $single], $streamFactory, $uploadedFileFactory)['file'];
        }

        return $output;
    }

}