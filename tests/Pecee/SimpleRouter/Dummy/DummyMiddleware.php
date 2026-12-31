<?php
require_once 'Exception/MiddlewareLoadedException.php';

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class DummyMiddleware implements \Pecee\Http\Middleware\IMiddleware
{
	public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
	{
		throw new MiddlewareLoadedException('Middleware loaded!');
	}

}