<?php

class MultiNestedRoutes extends \PHPUnit\Framework\TestCase
{
    function testMultiNestedRoutes()
    {

        TestRouter::group(['domain' => 'example.com', 'as' => 'g1'], function() {
            TestRouter::group(['prefix' => 'nested', 'as'=>'nested'], function() {
                TestRouter::group(['prefix' => 'nested', 'as'=>'nested'], function() {
                    TestRouter::get('route', function() {
                        return 'nested route';
                    })->name('route');
                });
            });
        });

        TestRouter::router(TestRouter::createRequest('/', 'get', 'example.com'));

        $response = TestRouter::debugOutput('/nested/nested/route/', 'get', false);
        $this->assertEquals('nested route', $response);

        TestRouter::router(TestRouter::createRequest('/', 'get', 'testhost.com'));

        $url = TestRouter::getUrl('g1.nested.nested.route');

        $this->assertEquals('//example.com/nested/nested/route/', $url->getAbsoluteUrl());

        $router = TestRouter::router();
        $route = $router->findRoute('g1.nested.nested.route');


        $route->getUrl();


        $this->assertEquals('g1.nested.nested.route', $route->getName());
        $this->assertEquals($url, $route->findUrl());
    }
}