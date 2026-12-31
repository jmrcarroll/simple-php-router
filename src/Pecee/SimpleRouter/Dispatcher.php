<?php

namespace Pecee\SimpleRouter;

use Pecee\SimpleRouter\Exceptions\HttpException;
use Pecee\SimpleRouter\Route\ILoadableRoute;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

class Dispatcher implements RequestHandlerInterface
{
    public function __construct(
        private ?ILoadableRoute $route,
        private Router $router,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private bool $methodNotAllowed = false,
        private array $middlewares = []
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $handler = new class($this->route, $this->router, $this->responseFactory, $this->streamFactory, $this->methodNotAllowed) implements RequestHandlerInterface {
            public function __construct(
                private ?ILoadableRoute $route,
                private Router $router,
                private ResponseFactoryInterface $responseFactory,
                private StreamFactoryInterface $streamFactory,
                private bool $methodNotAllowed
            ) {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                if ($this->route === null) {
                    $status = $this->methodNotAllowed ? 405 : 404;
                    $message = $this->methodNotAllowed ? 'Method not allowed.' : 'Route not found.';
                    return $this->responseFactory
                        ->createResponse($status)
                        ->withBody($this->streamFactory->createStream($message));
                }

                ob_start();
                try {
                    $output = $this->route->renderRoute($request, $this->router);
                    $echoedOutput = ob_get_clean();
                } catch (Throwable $e) {
                    ob_end_clean();
                    throw $e;
                }

                if ($output instanceof ResponseInterface) {
                    return $output;
                }

                $body = $echoedOutput . ($output ?? '');

                return $this->responseFactory
                    ->createResponse()
                    ->withBody($this->streamFactory->createStream($body));
            }
        };

        $middlewares = array_merge($this->middlewares, $this->route?->getMiddlewares() ?? []);
        foreach (array_reverse($middlewares) as $middleware) {
            if (is_string($middleware)) {
                $middleware = $this->router->getClassLoader()->loadClass($middleware);
            }

            if (!$middleware instanceof MiddlewareInterface) {
                throw new HttpException(sprintf(
                    'Middleware "%s" must implement %s.',
                    is_object($middleware) ? get_class($middleware) : (string)$middleware,
                    MiddlewareInterface::class
                ));
            }

            $next = $handler;
            $handler = new class($middleware, $next) implements RequestHandlerInterface {
                public function __construct(
                    private MiddlewareInterface $middleware,
                    private RequestHandlerInterface $next
                ) {
                }

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->middleware->process($request, $this->next);
                }
            };
        }

        $response = $handler->handle($request);
        if (strtoupper($request->getMethod()) === 'HEAD') {
            return $response->withBody($this->streamFactory->createStream(''));
        }

        return $response;
    }
}
