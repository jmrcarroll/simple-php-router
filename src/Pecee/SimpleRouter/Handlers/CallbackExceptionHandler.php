<?php

namespace Pecee\SimpleRouter\Handlers;

use Closure;
use Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CallbackExceptionHandler
 *
 * Class is used to create callbacks which are fired when an exception is reached.
 * This allows for easy handling 404-exception etc. without creating an custom ExceptionHandler.
 *
 * @package \Pecee\SimpleRouter\Handlers
 */
class CallbackExceptionHandler implements IExceptionHandler
{

    /**
     * @var Closure
     */
    protected Closure $callback;

    public function __construct(Closure $callback)
    {
        $this->callback = $callback;
    }

    /**
     * @param ServerRequestInterface $request
     * @param Exception $error
     */
    public function handleError(ServerRequestInterface $request, Exception $error): ?ResponseInterface
    {
        /* Fire exceptions */
        $response = call_user_func($this->callback,
            $request,
            $error
        );

        return $response instanceof ResponseInterface ? $response : null;
    }
}