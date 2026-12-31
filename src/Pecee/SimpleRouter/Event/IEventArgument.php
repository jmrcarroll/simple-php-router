<?php

namespace Pecee\SimpleRouter\Event;

use Pecee\SimpleRouter\Router;
use Psr\Http\Message\ServerRequestInterface;

interface IEventArgument
{

    /**
     * Get event name
     *
     * @return string
     */
    public function getEventName(): string;

    /**
     * Set event name
     *
     * @param string $name
     */
    public function setEventName(string $name): void;

    /**
     * Get router instance
     *
     * @return Router
     */
    public function getRouter(): Router;

    /**
     * Get request instance
     *
     * @return ServerRequestInterface
     */
    public function getRequest(): ServerRequestInterface;

    /**
     * Get all event arguments
     *
     * @return array
     */
    public function getArguments(): array;

}