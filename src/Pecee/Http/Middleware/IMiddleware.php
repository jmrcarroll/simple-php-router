<?php

namespace Pecee\Http\Middleware;

use Pecee\Http\Request;
use Psr\Http\Message\ResponseInterface;

interface IMiddleware
{
    /**
     * @param Request $request
     */
    public function handle(Request $request): ?ResponseInterface;

}