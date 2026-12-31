<?php

namespace Pecee\Http\Middleware;

use Pecee\SimpleRouter\Exceptions\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

abstract class IpRestrictAccess implements IMiddleware
{
    protected array $ipBlacklist = [];
    protected array $ipWhitelist = [];

    protected function validate(string $ip): bool
    {
        // Accept ip that is in white-list
        if(in_array($ip, $this->ipWhitelist, true) === true) {
            return true;
        }

        foreach ($this->ipBlacklist as $blackIp) {

            // Blocks range (8.8.*)
            if ($blackIp[strlen($blackIp) - 1] === '*' && strpos($ip, trim($blackIp, '*')) === 0) {
                return false;
            }

            // Blocks exact match
            if ($blackIp === $ip) {
                return false;
            }

        }

        return true;
    }

    /**
     * @param ServerRequestInterface $request
     * @throws HttpException
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $serverParams = $request->getServerParams();
        $ip = $serverParams['REMOTE_ADDR'] ?? $serverParams['remote-addr'] ?? '';
        if($this->validate((string)$ip) === false) {
            throw new HttpException(sprintf('Restricted ip. Access to %s has been blocked', $ip), 403);
        }
        return $handler->handle($request);
    }
}