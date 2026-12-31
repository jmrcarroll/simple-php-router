<?php
require_once 'Dummy/CsrfVerifier/DummyCsrfVerifier.php';
require_once 'Dummy/Security/SilentTokenProvider.php';

class CsrfVerifierTest extends \PHPUnit\Framework\TestCase
{

    private function createRequest(string $uri, string $method = 'GET', array $body = []): \Psr\Http\Message\ServerRequestInterface
    {
        return (new \GuzzleHttp\Psr7\HttpFactory())
            ->createServerRequest($method, $uri)
            ->withParsedBody($body);
    }

    private function handler(): \Psr\Http\Server\RequestHandlerInterface
    {
        return new class implements \Psr\Http\Server\RequestHandlerInterface {
            public function handle(\Psr\Http\Message\ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                return (new \GuzzleHttp\Psr7\HttpFactory())->createResponse();
            }
        };
    }

    public function testTokenPass()
    {
        $tokenProvider = new SilentTokenProvider();
        $csrf = new DummyCsrfVerifier();
        $csrf->setTokenProvider($tokenProvider);

        $response = $csrf->process(
            $this->createRequest('/page', 'POST', [DummyCsrfVerifier::POST_KEY => $tokenProvider->getToken()]),
            $this->handler()
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testTokenFail()
    {
        $this->expectException(\Pecee\Http\Middleware\Exceptions\TokenMismatchException::class);

        $tokenProvider = new SilentTokenProvider();
        $csrf = new DummyCsrfVerifier();
        $csrf->setTokenProvider($tokenProvider);

        $csrf->process($this->createRequest('/page', 'POST'), $this->handler());
    }

    public function testExcludeInclude()
    {
        $csrf = new DummyCsrfVerifier();
        $this->assertTrue($csrf->testSkip($this->createRequest('/exclude-page')));
        $this->assertTrue($csrf->testSkip($this->createRequest('/exclude-all/page')));
        $this->assertFalse($csrf->testSkip($this->createRequest('/exclude-all/include-page')));
        $this->assertFalse($csrf->testSkip($this->createRequest('/include-page')));
    }

}