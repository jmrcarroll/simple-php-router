<?php

class DummyController
{
    public function index()
    {

    }


	public function method1()
	{

	}

    public function method2()
    {

    }

    public function method3()
    {
        return 'method3';
    }

	public function param(\Psr\Http\Message\ServerRequestInterface $request, $params = null)
	{
		echo join(', ', array_slice(func_get_args(), 1));
	}

	public function getTest()
    {
        echo 'getTest';
    }

    public function postTest()
    {
        echo 'postTest';
    }

    public function putTest()
    {
        echo 'putTest';
    }

}