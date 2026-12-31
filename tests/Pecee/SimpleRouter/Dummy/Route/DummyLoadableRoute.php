<?php

use Psr\Http\Message\ServerRequestInterface;

class DummyLoadableRoute extends Pecee\SimpleRouter\Route\LoadableRoute {

    public function matchRoute(string $url, ServerRequestInterface $request): bool
    {
        return false;
    }
}