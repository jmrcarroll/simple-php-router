<?php

class ExceptionHandlerThird implements \Pecee\SimpleRouter\Handlers\IExceptionHandler
{
	public function handleError(\Psr\Http\Message\ServerRequestInterface $request, \Exception $error): ?\Psr\Http\Message\ResponseInterface
	{
        global $stack;
        $stack[] = static::class;
        $factory = new \GuzzleHttp\Psr7\HttpFactory();
        return $factory->createResponse(500)->withBody($factory->createStream('ExceptionHandler loaded'));
	}

}