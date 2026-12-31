<?php

namespace Pecee\SimpleRouter;

use Exception;
use LogicException;
use Pecee\Exceptions\InvalidArgumentException;
use Pecee\Http\Middleware\BaseCsrfVerifier;
use Pecee\Http\Middleware\CorsHandler;
use Pecee\Http\Url;
use Pecee\SimpleRouter\ClassLoader\ClassLoader;
use Pecee\SimpleRouter\ClassLoader\IClassLoader;
use Pecee\SimpleRouter\Exceptions\HttpException;
use Pecee\SimpleRouter\Exceptions\NotFoundHttpException;
use Pecee\SimpleRouter\Handlers\EventHandler;
use Pecee\SimpleRouter\Handlers\IEventHandler;
use Pecee\SimpleRouter\Handlers\IExceptionHandler;
use Pecee\SimpleRouter\Route\IControllerRoute;
use Pecee\SimpleRouter\Route\IGroupRoute;
use Pecee\SimpleRouter\Route\ILoadableRoute;
use Pecee\SimpleRouter\Route\IPartialGroupRoute;
use Pecee\SimpleRouter\Route\IRoute;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

class Router
{

    /**
     * Current request
     * @var ServerRequestInterface
     */
    protected ?ServerRequestInterface $request;
    protected ResponseFactoryInterface $responseFactory;
    protected StreamFactoryInterface $streamFactory;

    /**
     * Defines if a route is currently being processed.
     * @var bool
     */
    protected bool $isProcessingRoute;

    /**
     * Defines all data from current processing route.
     * @var ILoadableRoute
     */
    protected ILoadableRoute $currentProcessingRoute;

    /**
     * All added routes
     * @var array
     */
    protected array $routes = [];

    /**
     * List of processed routes
     * @var array|ILoadableRoute[]
     */
    protected array $processedRoutes = [];

    /**
     * Stack of routes used to keep track of sub-routes added
     * when a route is being processed.
     * @var array
     */
    protected array $routeStack = [];

    /**
     * List of added bootmanagers
     * @var array
     */
    protected array $bootManagers = [];

    /**
     * Csrf verifier class
     * @var BaseCsrfVerifier|null
     */
    protected ?BaseCsrfVerifier $csrfVerifier;

    /**
     * Get exception handlers
     * @var array
     */
    protected array $exceptionHandlers = [];
    protected array $registeredExceptionHandlers = [];

    /**
     * List of loaded exception that has been loaded.
     * Used to ensure that exception-handlers aren't loaded twice when rewriting route.
     *
     * @var array
     */
    protected array $loadedExceptionHandlers = [];

    /**
     * Enable or disabled debugging
     * @var bool
     */
    protected bool $debugEnabled = false;

    /**
     * The start time used when debugging is enabled
     * @var float
     */
    protected float $debugStartTime;

    /**
     * List containing all debug messages
     * @var array
     */
    protected array $debugList = [];

    /**
     * Contains any registered event-handler.
     * @var array
     */
    protected array $eventHandlers = [];

    /**
     * Class loader instance
     * @var IClassLoader
     */
    protected IClassLoader $classLoader;

    /**
     * When enabled the router will render all routes that matches.
     * When disabled the router will stop execution when first route is found.
     * @var bool
     */
    protected bool $renderMultipleRoutes = false;

    protected bool $methodNotAllowed = false;
    protected array $allowedMethods = [];

    protected int $matchedRouteIndex = -1;

    protected ?string $rewriteUrl = null;
    protected ?ILoadableRoute $rewriteRoute = null;
    protected bool $hasPendingRewrite = false;
    protected array $loadedRoutes = [];
    protected array $pendingRouteEvents = [];
    protected CorsHandler $corsHandler;

    /**
     * Router constructor.
     */
    public function __construct(
        ?ServerRequestInterface $request,
        ResponseFactoryInterface $responseFactory,
        StreamFactoryInterface $streamFactory
    )
    {
        $this->request = $request;
        $this->responseFactory = $responseFactory;
        $this->streamFactory = $streamFactory;
        $this->corsHandler = new CorsHandler();
        $this->reset();
    }

    /**
     * Clears all routes and data while retaining the current request.
     */
    public function reset(): void
    {
        $this->debugStartTime = microtime(true);
        $this->isProcessingRoute = false;
        $this->rewriteUrl = null;
        $this->rewriteRoute = null;
        $this->hasPendingRewrite = false;
        $this->loadedRoutes = [];

        $this->routes = [];
        $this->bootManagers = [];
        $this->routeStack = [];
        $this->processedRoutes = [];
        $this->exceptionHandlers = [];
        $this->registeredExceptionHandlers = [];
        $this->loadedExceptionHandlers = [];
        $this->eventHandlers = [];
        $this->debugList = [];
        $this->csrfVerifier = null;
        $this->corsHandler = new CorsHandler();
        $this->classLoader = new ClassLoader();
    }

    /**
     * Add route
     * @param IRoute $route
     * @return IRoute
     */
    public function addRoute(IRoute $route): IRoute
    {
        $eventArguments = [
            'route' => $route,
            'isSubRoute' => $this->isProcessingRoute,
        ];
        if ($this->request === null) {
            $this->pendingRouteEvents[] = $eventArguments;
        } else {
            $this->fireEvents(EventHandler::EVENT_ADD_ROUTE, $eventArguments);
        }

        /*
         * If a route is currently being processed, that means that the route being added are rendered from the parent
         * routes callback, so we add them to the stack instead.
         */
        if ($this->isProcessingRoute === true) {
            $this->routeStack[] = $route;
        } else {
            $this->routes[] = $route;
        }

        return $route;
    }

    /**
     * Render and process any new routes added.
     *
     * @param IRoute $route
     * @throws NotFoundHttpException
     */
    protected function renderAndProcess(IRoute $route): void
    {
        $this->isProcessingRoute = true;
        $route->renderRoute($this->getRequest(), $this, false);
        $this->isProcessingRoute = false;

        if (count($this->routeStack) !== 0) {

            /* Pop and grab the routes added when executing group callback earlier */
            $stack = $this->routeStack;
            $this->routeStack = [];

            /* Route any routes added to the stack */
            $this->processRoutes($stack, ($route instanceof IGroupRoute) ? $route : null);
        }
    }

    /**
     * Process added routes.
     *
     * @param array|IRoute[] $routes
     * @param IGroupRoute|null $group
     * @throws NotFoundHttpException
     */
    protected function processRoutes(array $routes, ?IGroupRoute $group = null): void
    {
        $this->debug('Processing routes');

        // Stop processing routes if no valid route is found.
        if ($this->rewriteRoute === null && (string)$this->getRequest()->getUri() === '') {
            $this->debug('Halted route-processing as no valid route was found');

            return;
        }

        $url = $this->rewriteUrl ?? $this->getRequestPath();

        // Loop through each route-request
        foreach ($routes as $route) {

            $this->debug('Processing route "%s"', get_class($route));

            if ($group !== null) {
                /* Add the parent group */
                $route->setGroup($group);
            }

            /* @var $route IGroupRoute */
            if ($route instanceof IGroupRoute) {

                if ($route->matchRoute($url, $this->getRequest()) === true) {

                    /* Add exception handlers */
                    if (count($route->getExceptionHandlers()) !== 0) {

                        if ($route->getMergeExceptionHandlers() === true) {

                            foreach ($route->getExceptionHandlers() as $handler) {
                                $this->exceptionHandlers[] = $handler;
                            }

                        } else {
                            $this->exceptionHandlers = $route->getExceptionHandlers();
                        }
                    }

                    /* Only render partial group if it matches */
                    if ($route instanceof IPartialGroupRoute === true) {
                        $this->renderAndProcess($route);
                        continue;
                    }

                }

                if ($route instanceof IPartialGroupRoute === false) {
                    $this->renderAndProcess($route);
                }

                continue;
            }

            if ($route instanceof ILoadableRoute === true) {

                /* Add the route to the map, so we can find the active one when all routes has been loaded */
                $this->processedRoutes[] = $route;
            }
        }
    }

    /**
     * Load routes
     * @return void
     * @throws NotFoundHttpException
     */
    public function loadRoutes(): void
    {
        $this->getRequest();
        $this->debug('Loading routes');
        $this->exceptionHandlers = $this->registeredExceptionHandlers;

        $this->fireEvents(EventHandler::EVENT_LOAD_ROUTES, [
            'routes' => $this->routes,
        ]);

        /* Loop through each route-request */
        $this->processRoutes($this->routes);

        $this->fireEvents(EventHandler::EVENT_BOOT, [
            'bootmanagers' => $this->bootManagers,
        ]);

        /* Initialize boot-managers */

        /* @var $manager IRouterBootManager */
        foreach ($this->bootManagers as $manager) {

            $className = get_class($manager);
            $this->debug('Rendering bootmanager "%s"', $className);
            $this->fireEvents(EventHandler::EVENT_RENDER_BOOTMANAGER, [
                'bootmanagers' => $this->bootManagers,
                'bootmanager' => $manager,
            ]);

            /* Render bootmanager */
            $manager->boot($this, $this->getRequest());

            $this->debug('Finished rendering bootmanager "%s"', $className);
        }

        $this->debug('Finished loading routes');
    }

    /**
     * Start the routing
     *
     * @return ResponseInterface|null
     * @throws NotFoundHttpException
     * @throws \Pecee\Http\Middleware\Exceptions\TokenMismatchException
     * @throws HttpException
     * @throws Exception
     */
    public function start(): ResponseInterface
    {
        $this->getRequest();
        $this->debug('Router starting');

        $this->fireEvents(EventHandler::EVENT_INIT);

        $this->loadRoutes();

        $output = $this->routeRequest();

        $this->fireEvents(EventHandler::EVENT_LOAD, [
            'loadedRoutes' => $this->getLoadedRoutes(),
        ]);

        $this->debug('Routing complete');

        return $output;
    }

    /**
     * Routes the request
     *
     * @return ResponseInterface
     * @throws HttpException
     * @throws Exception
     */
    public function routeRequest(?string $url = null): ResponseInterface
    {
        $this->getRequest();
        $this->debug('Routing request');

        try {
            $url ??= $this->getRequestPath();
            $this->methodNotAllowed = false;
            $this->allowedMethods = [];
            $startIndex = 0;
            $output = null;

            while (($route = $this->matchRequest($startIndex, $url)) !== null) {
                $key = $this->matchedRouteIndex;
                if ($key < 0) {
                    break;
                }
                $startIndex = $key + 1;

                $this->fireEvents(EventHandler::EVENT_RENDER_MIDDLEWARES, [
                    'route' => $route,
                    'middlewares' => $route->getMiddlewares(),
                ]);

                $rewriteOutput = $this->handleRouteRewrite((string)$key, $url);
                if ($rewriteOutput !== null) {
                    return $rewriteOutput;
                }

                $this->loadedRoutes[] = $route;
                $this->fireEvents(EventHandler::EVENT_RENDER_ROUTE, [
                    'route' => $route,
                ]);

                $middlewares = [];
                $middlewares[] = $this->corsHandler;
                if ($this->csrfVerifier !== null) {
                    $this->fireEvents(EventHandler::EVENT_RENDER_CSRF, [
                        'csrfVerifier' => $this->csrfVerifier,
                    ]);
                    $middlewares[] = $this->csrfVerifier;
                }
                $routeOutput = (new Dispatcher(
                    $route,
                    $this,
                    $this->responseFactory,
                    $this->streamFactory,
                    false,
                    $middlewares
                ))->handle($this->getRequest());

                $rewriteOutput = $this->handleRouteRewrite((string)$key, $url);
                if ($rewriteOutput !== null) {
                    return $rewriteOutput;
                }

                if ($this->renderMultipleRoutes === false) {
                    return $routeOutput;
                }

                if ((string)$routeOutput->getBody() !== '') {
                    $output = $routeOutput;
                }
            }
        } catch (Exception $e) {
            return $this->withCors($this->handleException($e));
        }

        if (count($this->loadedRoutes) === 0) {
            return $this->withCors($this->handleUnmatchedRoute());
        }

        return $this->withCors($output ?? $this->responseFactory->createResponse());
    }

    /**
     * Load routes for the supplied request and return the matched route without executing it.
     */
    public function resolve(ServerRequestInterface $request): ?ILoadableRoute
    {
        $this->setRequest($request);
        $this->debug('Resolving request');
        foreach ($this->routes as $route) {
            SimpleRouter::addDefaultNamespace($route);
        }
        $this->fireEvents(EventHandler::EVENT_INIT);
        $this->loadRoutes();

        return $this->matchRequest();
    }

    /**
     * Execute a route returned by resolve().
     */
    public function dispatch(?ILoadableRoute $route): ResponseInterface
    {
        $this->getRequest();
        try {
            if ($route === null) {
                $response = $this->withCors($this->handleUnmatchedRoute());
            } else {
                $key = (string)$this->matchedRouteIndex;
                $url = $this->rewriteUrl ?? $this->getRequestPath();
                $this->fireEvents(EventHandler::EVENT_RENDER_MIDDLEWARES, [
                    'route' => $route,
                    'middlewares' => $route->getMiddlewares(),
                ]);

                $rewriteOutput = $this->handleRouteRewrite($key, $url);
                if ($rewriteOutput !== null) {
                    $response = $rewriteOutput;
                } else {
                    $this->loadedRoutes[] = $route;
                    $this->fireEvents(EventHandler::EVENT_RENDER_ROUTE, ['route' => $route]);

                    $middlewares = [];
                    $middlewares[] = $this->corsHandler;
                    if ($this->csrfVerifier !== null) {
                        $this->fireEvents(EventHandler::EVENT_RENDER_CSRF, [
                            'csrfVerifier' => $this->csrfVerifier,
                        ]);
                        $middlewares[] = $this->csrfVerifier;
                    }

                    $response = (new Dispatcher(
                        $route,
                        $this,
                        $this->responseFactory,
                        $this->streamFactory,
                        false,
                        $middlewares
                    ))->handle($this->getRequest());

                    $response = $this->handleRouteRewrite($key, $url) ?? $response;
                }
            }
        } catch (Exception $e) {
            $response = $this->withCors($this->handleException($e));
        }

        if (strtoupper($this->getRequest()->getMethod()) === 'HEAD') {
            $response = $response->withBody($this->streamFactory->createStream(''));
        }
        $this->fireEvents(EventHandler::EVENT_LOAD, ['loadedRoutes' => $this->getLoadedRoutes()]);
        return $response;
    }

    /**
     * Find and return the first route matching the request path and method.
     */
    public function matchRequest(int $startIndex = 0, ?string $url = null): ?ILoadableRoute
    {
        $this->methodNotAllowed = false;
        $this->allowedMethods = [];
        $this->matchedRouteIndex = -1;
        $url ??= $this->rewriteUrl ?? $this->getRequestPath();
        $headFallback = null;
        $headFallbackIndex = -1;

        foreach ($this->processedRoutes as $index => $route) {
            if ($index < $startIndex) {
                continue;
            }
            $this->debug('Matching route "%s"', get_class($route));
            $this->currentProcessingRoute = $route;

            if ($route->matchRoute($url, $this->getRequest()) === false) {
                continue;
            }

            $this->fireEvents(EventHandler::EVENT_MATCH_ROUTE, [
                'route' => $route,
            ]);

            $routeMethods = $route->getRequestMethods();
            $normalizedRouteMethods = array_map('strtolower', $routeMethods);
            $requestMethod = strtolower($this->getRequest()->getMethod());
            if ($normalizedRouteMethods !== [] && in_array($requestMethod, $normalizedRouteMethods, true) === false) {
                if ($requestMethod === 'head' && in_array('get', $normalizedRouteMethods, true)) {
                    if ($headFallback === null) {
                        $headFallback = $route;
                        $headFallbackIndex = $index;
                    }
                    $this->addAllowedMethods($routeMethods);
                    continue;
                }

                $this->debug('Method "%s" not allowed', $this->getRequest()->getMethod());
                $this->methodNotAllowed = true;
                $this->addAllowedMethods($routeMethods);
                continue;
            }

            $this->methodNotAllowed = false;
            $this->matchedRouteIndex = $index;
            return $route;
        }

        if ($headFallback !== null) {
            $this->methodNotAllowed = false;
            $this->matchedRouteIndex = $headFallbackIndex;
            return $headFallback;
        }

        return null;
    }

    protected function handleUnmatchedRoute(): ResponseInterface
    {
        if ($this->methodNotAllowed === true) {
            if (strtoupper($this->getRequest()->getMethod()) === 'OPTIONS') {
                $response = $this->responseFactory->createResponse(204);
                if ($this->allowedMethods !== []) {
                    $response = $response->withHeader('Allow', implode(', ', $this->allowedMethods));
                }
                return $response;
            }

            $message = sprintf('Route "%s" or method "%s" not allowed.', $this->getRequestPath(), $this->getRequest()->getMethod());
            $response = $this->handleException(new NotFoundHttpException($message, 405));
            if ($response->getStatusCode() === 405 && $this->allowedMethods !== []) {
                return $response->withHeader('Allow', implode(', ', $this->allowedMethods));
            }
            return $response;
        }

        if (count($this->loadedRoutes) === 0) {

            $rewriteUrl = $this->rewriteUrl;

            if ($rewriteUrl !== null) {
                $message = sprintf('Route not found: "%s" (rewrite from: "%s")', $rewriteUrl, $this->getRequestPath());
            } else {
                $message = sprintf('Route not found: "%s"', $this->getRequestPath());
            }

            $this->debug($message);

            return $this->handleException(new NotFoundHttpException($message, 404));
        }

        return $this->responseFactory->createResponse();
    }

    protected function addAllowedMethods(array $methods): void
    {
        $methods = array_map('strtoupper', $methods);
        if (in_array('GET', $methods, true)) {
            $methods[] = 'HEAD';
        }
        $methods[] = 'OPTIONS';

        $this->allowedMethods = array_values(array_unique(array_merge($this->allowedMethods, $methods)));
    }

    protected function withCors(ResponseInterface $response): ResponseInterface
    {
        $terminalHandler = new class($response) implements \Psr\Http\Server\RequestHandlerInterface {
            public function __construct(private ResponseInterface $response)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        $response = $this->corsHandler->process($this->getRequest(), $terminalHandler);
        if (strtoupper($this->getRequest()->getMethod()) === 'HEAD') {
            return $response->withBody($this->streamFactory->createStream(''));
        }

        return $response;
    }

    /**
     * Handle route-rewrite
     *
     * @param string $key
     * @param string $url
     * @return ResponseInterface|null
     * @throws HttpException
     * @throws Exception
     */
    protected function handleRouteRewrite(string $key, string $url): ?ResponseInterface
    {
        /* If the request has changed */
        if ($this->hasPendingRewrite === false) {
            return null;
        }

        $route = $this->rewriteRoute;

        if ($route !== null) {
            /* Add rewrite route */
            $this->processedRoutes[] = $route;
        }

        if ($this->rewriteUrl !== $url) {

            unset($this->processedRoutes[$key]);

            $this->hasPendingRewrite = false;

            $this->fireEvents(EventHandler::EVENT_REWRITE, [
                'rewriteUrl' => $this->rewriteUrl,
                'rewriteRoute' => $this->rewriteRoute,
            ]);

            return $this->routeRequest($this->rewriteUrl);
        }

        $this->hasPendingRewrite = false;
        return null;
    }

    /**
     * @param Exception $e
     * @return ResponseInterface
     * @throws Exception
     * @throws HttpException
     */
    protected function handleException(Exception $e): ResponseInterface
    {
        $this->debug('Starting exception handling for "%s"', get_class($e));

        $this->fireEvents(EventHandler::EVENT_LOAD_EXCEPTIONS, [
            'exception' => $e,
            'exceptionHandlers' => $this->exceptionHandlers,
        ]);

        /* @var $handler IExceptionHandler */
        foreach (array_reverse($this->exceptionHandlers) as $key => $handler) {
            if (isset($this->loadedExceptionHandlers[$key])) {
                continue;
            }

            if (is_object($handler) === false) {
                $handler = new $handler();
            }

            $this->fireEvents(EventHandler::EVENT_RENDER_EXCEPTION, [
                'exception' => $e,
                'exceptionHandler' => $handler,
                'exceptionHandlers' => $this->exceptionHandlers,
            ]);

            $this->debug('Processing exception-handler "%s"', get_class($handler));

            if (($handler instanceof IExceptionHandler) === false) {
                throw new HttpException('Exception handler must implement the IExceptionHandler interface.', 500);
            }

            ob_start();
            try {
                $this->debug('Start rendering exception handler');
                $response = $handler->handleError($this->getRequest(), $e);
                $this->debug('Finished rendering exception-handler');
                $output = ob_get_clean();

                if ($response instanceof ResponseInterface) {
                    return $response;
                }

                if (isset($this->loadedExceptionHandlers[$key]) === false && $this->hasPendingRewrite === true) {

                    $this->loadedExceptionHandlers[$key] = $handler;

                    $this->debug('Exception handler contains rewrite, reloading routes');

                    $this->fireEvents(EventHandler::EVENT_REWRITE, [
                        'rewriteUrl' => $this->rewriteUrl,
                        'rewriteRoute' => $this->rewriteRoute,
                    ]);

                    if ($this->rewriteRoute !== null) {
                        $this->processedRoutes[] = $this->rewriteRoute;
                    }

                    $this->hasPendingRewrite = false;
                    return $this->routeRequest($this->rewriteUrl);
                }

                if ($output !== false && $output !== '') {
                    $status = $e->getCode() >= 400 && $e->getCode() <= 599 ? $e->getCode() : 500;
                    return $this->responseFactory->createResponse($status)
                        ->withBody($this->streamFactory->createStream($output));
                }
            } catch (Exception $handlerException) {
                ob_end_clean();
                throw $handlerException;
            }

            $this->debug('Finished processing');
        }

        if ($this->hasPendingRewrite === true && $this->rewriteUrl !== null) {
            if ($this->rewriteRoute !== null) {
                $this->processedRoutes[] = $this->rewriteRoute;
            }
            $this->hasPendingRewrite = false;
            $this->fireEvents(EventHandler::EVENT_REWRITE, [
                'rewriteUrl' => $this->rewriteUrl,
                'rewriteRoute' => $this->rewriteRoute,
            ]);

            return $this->routeRequest($this->rewriteUrl);
        }

        $this->debug('Finished exception handling - no handler produced a response');
        if (get_class($e) === NotFoundHttpException::class) {
            $status = $e->getCode() >= 400 && $e->getCode() <= 599 ? $e->getCode() : 404;
            return $this->responseFactory->createResponse($status)
                ->withBody($this->streamFactory->createStream($e->getMessage()));
        }

        throw $e;
    }

    /**
     * Find route by alias, class, callback or method.
     *
     * @param string $name
     * @return ILoadableRoute|null
     */
    public function findRoute(string $name): ?ILoadableRoute
    {
        $this->debug('Finding route by name "%s"', $name);

        $this->fireEvents(EventHandler::EVENT_FIND_ROUTE, [
            'name' => $name,
        ]);

        foreach ($this->processedRoutes as $route) {

            /* Check if the name matches with a name on the route. Should match either router alias or controller alias. */
            if ($route->hasName($name) === true) {
                $this->debug('Found route "%s" by name "%s"', $route->getUrl(), $name);

                return $route;
            }

            /* Direct match to controller */
            if ($route instanceof IControllerRoute && strtoupper($route->getController()) === strtoupper($name)) {
                $this->debug('Found route "%s" by controller "%s"', $route->getUrl(), $name);

                return $route;
            }

            /* Using @ is most definitely a controller@method or alias@method */
            if (strpos($name, '@') !== false) {
                [$controller, $method] = array_map('strtolower', explode('@', $name));

                if ($controller === strtolower((string)$route->getClass()) && $method === strtolower((string)$route->getMethod())) {
                    $this->debug('Found route "%s" by controller "%s" and method "%s"', $route->getUrl(), $controller, $method);

                    return $route;
                }
            }

            /* Check if callback matches (if it's not a function) */
            $callback = $route->getCallback();
            if (is_string($callback) === true && is_callable($callback) === false && strpos($name, '@') !== false && strpos($callback, '@') !== false) {

                /* Check if the entire callback is matching */
                if (strpos($callback, $name) === 0 || strtolower($callback) === strtolower($name)) {
                    $this->debug('Found route "%s" by callback "%s"', $route->getUrl(), $name);

                    return $route;
                }

                /* Check if the class part of the callback matches (class@method) */
                if (strtolower($name) === strtolower($route->getClass())) {
                    $this->debug('Found route "%s" by class "%s"', $route->getUrl(), $name);

                    return $route;
                }
            }
        }

        $this->debug('Route not found');

        return null;
    }

    /**
     * Get url for a route by using either name/alias, class or method name.
     *
     * The name parameter supports the following values:
     * - Route name
     * - Controller/resource name (with or without method)
     * - Controller class name
     *
     * When searching for controller/resource by name, you can use this syntax "route.name@method".
     * You can also use the same syntax when searching for a specific controller-class "MyController@home".
     * If no arguments is specified, it will return the url for the current loaded route.
     *
     * @param string|null $name
     * @param string|array|null $parameters
     * @param array|null $getParams
     * @return Url
     * @throws InvalidArgumentException
     */
    public function getUrl(?string $name = null, $parameters = null, ?array $getParams = null): Url
    {
        $this->debug('Finding url', func_get_args());

        $this->fireEvents(EventHandler::EVENT_GET_URL, [
            'name' => $name,
            'parameters' => $parameters,
            'getParams' => $getParams,
        ]);

        if ($name === '' && $parameters === '') {
            return new Url('/');
        }

        /* Only merge request query parameters when all parameters are null */
        $getParams = ($name === null && $parameters === null && $getParams === null)
            ? $this->getRequest()->getQueryParams()
            : (array)$getParams;

        /* Return current route if no options has been specified */
        if ($name === null && $parameters === null) {
            return $this->getUrlCopy()
                ->setParams($getParams);
        }

        $loadedRoute = $this->getLoadedRoute();

        /* If nothing is defined and a route is loaded we use that */
        if ($name === null && $loadedRoute !== null) {
            return $loadedRoute->findUrl($loadedRoute->getMethod(), $parameters, $name)
                ->completeFrom($this->getUrlCopy())
                ->setParams($getParams);
        }

        if ($name !== null) {
            /* We try to find a match on the given name */
            $route = $this->findRoute($name);

            if ($route !== null) {
                return $route->findUrl($route->getMethod(), $parameters, $name)
                    ->completeFrom($this->getUrlCopy())
                    ->setParams($getParams);
            }
        }

        /* Using @ is most definitely a controller@method or alias@method */
        if (is_string($name) === true && strpos($name, '@') !== false) {
            [$controller, $method] = explode('@', $name);

            /* Loop through all the routes to see if we can find a match */

            /* @var $route ILoadableRoute */
            foreach ($this->processedRoutes as $processedRoute) {

                /* Check if the route contains the name/alias */
                if ($processedRoute->hasName($controller) === true) {
                    $url = $processedRoute->findUrl($method, $parameters, $name);

                    return $url->completeFrom($this->getUrlCopy())->setParams($getParams);
                }

                /* Check if the route controller is equal to the name */
                if ($processedRoute instanceof IControllerRoute && strtolower($processedRoute->getController()) === strtolower($controller)) {
                    return $processedRoute->findUrl($method, $parameters, $name)
                        ->completeFrom($this->getUrlCopy())
                        ->setParams($getParams);
                }

            }
        }

        /* No result so we assume that someone is using a hardcoded url and join everything together. */
        $url = trim(implode('/', array_merge((array)$name, (array)$parameters)), '/');
        $url = (($url === '') ? '/' : '/' . $url . '/');
        $url = new Url($url);
        $url->completeFrom($this->getUrlCopy())->setParams($getParams);
        return $url;
        // return $this->request->getUrlCopy()->parse($url)->setParams($getParams);
    }

    /**
     * Get BootManagers
     * @return array
     */
    public function getBootManagers(): array
    {
        return $this->bootManagers;
    }

    /**
     * Set BootManagers
     *
     * @param array $bootManagers
     * @return static
     */
    public function setBootManagers(array $bootManagers): self
    {
        $this->bootManagers = $bootManagers;

        return $this;
    }

    /**
     * Add BootManager
     *
     * @param IRouterBootManager $bootManager
     * @return static
     */
    public function addBootManager(IRouterBootManager $bootManager): self
    {
        $this->bootManagers[] = $bootManager;

        return $this;
    }

    /**
     * Get routes that has been processed.
     *
     * @return array
     */
    public function getProcessedRoutes(): array
    {
        return $this->processedRoutes;
    }

    /**
     * @return array
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    /**
     * Set routes
     *
     * @param array $routes
     * @return static
     */
    public function setRoutes(array $routes): self
    {
        $this->routes = $routes;

        return $this;
    }

    /**
     * Get current request
     *
     * @return ServerRequestInterface
     */
    public function getRequest(): ServerRequestInterface
    {
        if ($this->request === null) {
            throw new LogicException('A PSR-7 server request must be supplied before resolving or dispatching routes.');
        }

        return $this->request;
    }

    public function setRequest(ServerRequestInterface $request): self
    {
        $this->request = $request;
        $this->processedRoutes = [];
        $this->loadedRoutes = [];
        $this->exceptionHandlers = $this->registeredExceptionHandlers;
        $this->loadedExceptionHandlers = [];
        $this->rewriteUrl = null;
        $this->rewriteRoute = null;
        $this->hasPendingRewrite = false;
        foreach ($this->pendingRouteEvents as $arguments) {
            $this->fireEvents(EventHandler::EVENT_ADD_ROUTE, $arguments);
        }
        $this->pendingRouteEvents = [];

        return $this;
    }

    public function getLoadedRoutes(): array
    {
        return $this->loadedRoutes;
    }

    public function getLoadedRoute(): ?ILoadableRoute
    {
        return $this->loadedRoutes === [] ? null : $this->loadedRoutes[array_key_last($this->loadedRoutes)];
    }

    public function setRewriteUrl(string $url): self
    {
        $this->rewriteUrl = rtrim($url, '/') . '/';
        $this->hasPendingRewrite = true;
        return $this;
    }

    public function setRewriteRoute(ILoadableRoute $route): self
    {
        $this->rewriteRoute = $route;
        $this->hasPendingRewrite = true;
        return $this;
    }

    public function setRewriteCallback(callable $callback): self
    {
        $this->setRewriteRoute(new \Pecee\SimpleRouter\Route\RouteUrl($this->getRequestPath(), $callback));
        return $this;
    }

    protected function getRequestPath(): string
    {
        $path = rawurldecode($this->getRequest()->getUri()->getPath());
        return $path === '' || $path === '/' ? '/' : '/' . trim($path, '/') . '/';
    }

    protected function getUrlCopy(): Url
    {
        $uri = $this->getRequest()->getUri();
        $url = $uri->getPath() ?: '/';
        if ($uri->getQuery() !== '') {
            $url .= '?' . $uri->getQuery();
        }

        return new Url($url);
    }

    /**
     * Get csrf verifier class
     * @return BaseCsrfVerifier
     */
    public function getCsrfVerifier(): ?BaseCsrfVerifier
    {
        return $this->csrfVerifier;
    }

    /**
     * Set csrf verifier class
     *
     * @param BaseCsrfVerifier $csrfVerifier
     */
    public function setCsrfVerifier(BaseCsrfVerifier $csrfVerifier): void
    {
        $this->csrfVerifier = $csrfVerifier;
    }

    public function getCorsHandler(): CorsHandler
    {
        return $this->corsHandler;
    }

    public function setCorsHandler(CorsHandler $corsHandler): self
    {
        $this->corsHandler = $corsHandler;
        return $this;
    }

    /**
     * Set class loader
     *
     * @param IClassLoader $loader
     */
    public function setClassLoader(IClassLoader $loader): void
    {
        $this->classLoader = $loader;
    }

    /**
     * Get class loader
     *
     * @return IClassLoader
     */
    public function getClassLoader(): IClassLoader
    {
        return $this->classLoader;
    }

    /**
     * Register event handler
     *
     * @param IEventHandler $handler
     */
    public function addEventHandler(IEventHandler $handler): void
    {
        $this->eventHandlers[] = $handler;
    }

    /**
     * Get registered event-handler.
     *
     * @return array
     */
    public function getEventHandlers(): array
    {
        return $this->eventHandlers;
    }

    /**
     * Fire event in event-handler.
     *
     * @param string $name
     * @param array $arguments
     */
    protected function fireEvents(string $name, array $arguments = []): void
    {
        if (count($this->eventHandlers) === 0) {
            return;
        }

        /* @var IEventHandler $eventHandler */
        foreach ($this->eventHandlers as $eventHandler) {
            $eventHandler->fireEvents($this, $name, $arguments);
        }
    }

    /**
     * Add new debug message
     * @param string $message
     * @param array $args
     */
    public function debug(string $message, ...$args): void
    {
        if ($this->debugEnabled === false) {
            return;
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $this->debugList[] = [
            'message' => vsprintf($message, $args),
            'time' => number_format(microtime(true) - $this->debugStartTime, 10),
            'trace' => end($trace),
        ];
    }

    /**
     * Enable or disables debugging
     *
     * @param bool $enabled
     * @return static
     */
    public function setDebugEnabled(bool $enabled): self
    {
        $this->debugEnabled = $enabled;

        return $this;
    }

    /**
     * Get the list containing all debug messages.
     *
     * @return array
     */
    public function getDebugLog(): array
    {
        return $this->debugList;
    }

    /**
     * Get the current processing route details.
     *
     * @return ILoadableRoute
     */
    public function getCurrentProcessingRoute(): ILoadableRoute
    {
        return $this->currentProcessingRoute;
    }

    /**
     * Changes the rendering behavior of the router.
     * When enabled the router will render all routes that matches.
     * When disabled the router will stop rendering at the first route that matches.
     *
     * @param bool $bool
     * @return $this
     */
    public function setRenderMultipleRoutes(bool $bool): self
    {
        $this->renderMultipleRoutes = $bool;

        return $this;
    }

    public function addExceptionHandler(IExceptionHandler $handler): self
    {
        $this->exceptionHandlers[] = $handler;
        $this->registeredExceptionHandlers[] = $handler;

        return $this;
    }

}