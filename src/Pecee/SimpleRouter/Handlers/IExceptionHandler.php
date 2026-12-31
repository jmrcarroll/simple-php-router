<?php

namespace Pecee\SimpleRouter\Handlers;

use Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

interface IExceptionHandler
{
    /**
     * @param ServerRequestInterface $request
     * @param Exception $error
     */
    public function handleError(ServerRequestInterface $request, Exception $error): ?ResponseInterface;

}