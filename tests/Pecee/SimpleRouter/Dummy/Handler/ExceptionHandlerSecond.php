<?php

class ExceptionHandlerSecond implements \Pecee\SimpleRouter\Handlers\IExceptionHandler
{
	public function handleError(\Psr\Http\Message\ServerRequestInterface $request, \Exception $error): ?\Psr\Http\Message\ResponseInterface
	{
        global $stack;
        $stack[] = static::class;

        \Pecee\SimpleRouter\SimpleRouter::router()->setRewriteUrl('/');
        return null;
	}

}