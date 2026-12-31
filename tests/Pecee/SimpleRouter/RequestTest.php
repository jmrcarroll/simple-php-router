<?php

use Pecee\Http\Input\InputFile;

require_once 'Dummy/DummyMiddleware.php';
require_once 'Dummy/DummyController.php';
require_once 'Dummy/Handler/ExceptionHandler.php';

class RequestTest extends \PHPUnit\Framework\TestCase
{

    protected function processHeader($name, $value, callable $callback)
    {
        global $_SERVER;

        $_SERVER[$name] = $value;

        $request = new \Pecee\Http\Request(
            $_SERVER,
            [],
            $_SERVER['REQUEST_URI'] ?? '/',
            \Pecee\Http\RequestMethods::GET,
            $_GET ?? [],
            $_POST ?? [],
            $_FILES ?? []
        );

        $callback($request);

        // Reset everything
        $_SERVER[$name] = null;
        TestRouter::reset();
    }

    public function testContentTypeParse()
    {
        global $_SERVER;

        // Test normal content-type

        $contentType = 'application/x-www-form-urlencoded';

        $this->processHeader('content_type', $contentType, function(\Pecee\Http\Request $request) use($contentType) {
            $this->assertEquals($contentType, $request->getContentType());
        });

        // Test special content-type with encoding

        $contentTypeWithEncoding = 'application/x-www-form-urlencoded; charset=UTF-8';

        $this->processHeader('content_type', $contentTypeWithEncoding, function(\Pecee\Http\Request $request) use($contentType) {
            $this->assertEquals($contentType, $request->getContentType());
        });
    }

    public function testGetIp()
    {
        $ip = '1.1.1.1';
        $this->processHeader('remote_addr', $ip, function(\Pecee\Http\Request  $request) use($ip) {
            $this->assertEquals($ip, $request->getIp());
        });

        $ip = '2.2.2.2';
        $this->processHeader('http-cf-connecting-ip', $ip, function(\Pecee\Http\Request  $request) use($ip) {
            $this->assertEquals($ip, $request->getIp());
        });

        $ip = '3.3.3.3';
        $this->processHeader('http-client-ip', $ip, function(\Pecee\Http\Request  $request) use($ip) {
            $this->assertEquals($ip, $request->getIp());
        });

        $ip = '4.4.4.4';
        $this->processHeader('http-x-forwarded-for', $ip, function(\Pecee\Http\Request  $request) use($ip) {
            $this->assertEquals($ip, $request->getIp());
        });

        // Test safe

        $ip = '5.5.5.5';
        $this->processHeader('http-x-forwarded-for', $ip, function(\Pecee\Http\Request  $request) {
            $this->assertEquals(null, $request->getIp(true));
        });

    }

    public function testRequestUsesProvidedParameters()
    {
        $factory = new \GuzzleHttp\Psr7\HttpFactory();
        $request = $factory->createServerRequest(
            'POST',
            'https://server.example/provided?from=uri'
        )->withHeader('Content-Type', 'application/json')
            ->withHeader('X-Test', 'provided')
            ->withQueryParams(['query' => 'provided'])
            ->withParsedBody(['body' => 'provided']);

        $this->assertSame('server.example', $request->getUri()->getHost());
        $this->assertSame('/provided', $request->getUri()->getPath());
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('application/json', $request->getHeaderLine('content-type'));
        $this->assertSame('provided', $request->getHeaderLine('x-test'));

        $router = new \Pecee\SimpleRouter\Router($request, $factory, $factory);
        $this->assertSame($request, $router->getRequest());
        $this->assertSame(['query' => 'provided'], $router->getUrl()->getParams());
        $router->reset();
        $this->assertSame($request, $router->getRequest());
    }

    // TODO: implement more test-cases

}