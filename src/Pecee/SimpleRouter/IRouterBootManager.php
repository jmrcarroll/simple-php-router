<?php

namespace Pecee\SimpleRouter;

use Psr\Http\Message\ServerRequestInterface;

interface IRouterBootManager
{
    /**
     * Called when router loads it's routes
     *
     * @param Router $router
     * @param ServerRequestInterface $request
     */
    public function boot(Router $router, ServerRequestInterface $request): void;
}