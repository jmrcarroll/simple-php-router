<?php
require_once 'Dummy/DummyController.php';
require_once 'Dummy/Handler/ExceptionHandlerFirst.php';
require_once 'Dummy/Handler/ExceptionHandlerSecond.php';
require_once 'Dummy/Handler/ExceptionHandlerThird.php';
require_once 'Dummy/Middleware/RewriteMiddleware.php';

class RouterRewriteTest extends \PHPUnit\Framework\TestCase
{

    /** Exception handlers can terminate routing by returning a PSR response. */
    public function testExceptionHandlerRewrite()
    {
        global $stack;
        $stack = [];

        TestRouter::group(['exceptionHandler' => [ExceptionHandlerFirst::class, ExceptionHandlerSecond::class]], function () {

            TestRouter::group(['prefix' => '/test', 'exceptionHandler' => ExceptionHandlerThird::class], function () {

                TestRouter::get('/my-path', 'DummyController@method1');

            });
        });

        $response = TestRouter::router(TestRouter::createRequest('/test/non-existing'))->start();

        $this->assertSame([ExceptionHandlerThird::class], $stack);
        $this->assertSame('ExceptionHandler loaded', (string)$response->getBody());

    }

    public function testStopMergeExceptionHandlers()
    {
        global $stack;
        $stack = [];

        TestRouter::group(['prefix' => '/', 'exceptionHandler' => ExceptionHandlerFirst::class], function () {

            TestRouter::group(['prefix' => '/admin', 'exceptionHandler' => ExceptionHandlerSecond::class, 'mergeExceptionHandlers' => false], function () {

                TestRouter::get('/my-path', 'DummyController@method1');

            });
        });

        try {
            TestRouter::debug('/admin/my-path-test', 'get');
        } catch (\Pecee\SimpleRouter\Exceptions\NotFoundHttpException $e) {

        }

        $expectedStack = [
            ExceptionHandlerSecond::class,
        ];

        $this->assertEquals($expectedStack, $stack);
    }

    public function testRewriteExceptionMessage()
    {
        TestRouter::error(function (\Psr\Http\Message\ServerRequestInterface $request, \Exception $error) {

            if (strtolower($request->getUri()->getPath()) === '/my/test') {
                TestRouter::router()->setRewriteUrl('/another-non-existing');
            }

        });

        $response = TestRouter::router(TestRouter::createRequest('/my/test'))->start();
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testRewriteUrlFromRoute()
    {

        TestRouter::get('/old', function () {
            TestRouter::router()->setRewriteUrl('/new');
        });

        TestRouter::get('/new', function () {
            echo 'ok';
        });

        TestRouter::get('/new1', function () {
            echo 'ok';
        });

        TestRouter::get('/new2', function () {
            echo 'ok';
        });

        $output = TestRouter::debugOutput('/old');

        $this->assertEquals('ok', $output);

    }

    public function testRewriteCallbackFromRoute()
    {

        TestRouter::get('/old', function () {
            TestRouter::router()->setRewriteUrl('/new');
        });

        TestRouter::get('/new', function () {
            return 'ok';
        });

        TestRouter::get('/new1', function () {
            return 'fail';
        });

        TestRouter::get('/new/2', function () {
            return 'fail';
        });

        $output = TestRouter::debugOutput('/old');

        TestRouter::reset();

        $this->assertEquals('ok', $output);

    }

    public function testRewriteRouteFromRoute()
    {

        TestRouter::get('/match', function () {
            TestRouter::router()->setRewriteRoute(new \Pecee\SimpleRouter\Route\RouteUrl('/match', function () {
                return 'ok';
            }));
        });

        TestRouter::get('/old1', function () {
            return 'fail';
        });

        TestRouter::get('/old/2', function () {
            return 'fail';
        });

        TestRouter::get('/new2', function () {
            return 'fail';
        });

        $output = TestRouter::debugOutput('/match');

        TestRouter::reset();

        $this->assertEquals('ok', $output);

    }

    public function testMiddlewareRewrite()
    {

        TestRouter::group(['middleware' => 'RewriteMiddleware'], function () {
            TestRouter::get('/', function () {
                return 'fail';
            });

            TestRouter::get('no/match', function () {
                return 'ok';
            });
        });

        $output = TestRouter::debugOutput('/');

        $this->assertEquals('ok', $output);

    }

}