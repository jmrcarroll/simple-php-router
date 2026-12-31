<?php

namespace Pecee\SimpleRouter;

use Pecee\SimpleRouter\Route\ILoadableRoute;
use Psr\Http\Message\ResponseInterface;

class SimpleDispatcher
{
    public static function dispatch(?ILoadableRoute $route): ResponseInterface
    {
        return SimpleRouter::router()->dispatch($route);
    }
}
