<?php

use Pecee\Http\Middleware\IMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class RewriteMiddleware implements IMiddleware {

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getUri()->getPath() === '/') {
            \Pecee\SimpleRouter\SimpleRouter::router()->setRewriteUrl('/no/match');
        }
        return $handler->handle($request);
    }

}