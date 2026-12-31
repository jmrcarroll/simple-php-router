<?php

class ExceptionHandler implements \Pecee\SimpleRouter\Handlers\IExceptionHandler
{
	public function handleError(\Psr\Http\Message\ServerRequestInterface $request, \Exception $error): ?\Psr\Http\Message\ResponseInterface
	{
	    return null;
	    echo $error->getMessage();
	}

}