<?php

declare(strict_types=1);

namespace MiniPaviService\Core;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\State;

final class Router
{
    /** @var array<string, Route<*, *>> */
    private array $routes = [];

    public function __construct(
        private ?string $defaultRoute = null,
    ) {}

    /**
     * Adds a route, binding its controller with the types of what it keeps (Route)
     *
     * @template TState of State
     * @template TParameters of Parameters
     *
     * @param Controller<TState, TParameters> $controller
     */
    public function addRoute(string $name, Controller $controller): void
    {
        $this->routes[$name] = new Route($controller);
    }

    public function setDefaultRoute(string $name): void
    {
        $this->defaultRoute = $name;
    }

    public function has(string $name): bool
    {
        return isset($this->routes[$name]);
    }

    /**
     * @return Route<*, *>
     *
     * @throws \LogicException if there is no such route
     */
    public function route(string $name): Route
    {
        return $this->routes[$name] ?? throw new \LogicException("Unknown route \"$name\" (routes: {$this->names()})");
    }

    /**
     * Route of new connections
     *
     * @throws \LogicException if it was not set, or is not a route
     */
    public function defaultRoute(): string
    {
        if ($this->defaultRoute === null) {
            throw new \LogicException('No default route: call Router::setDefaultRoute()');
        }
        if (!$this->has($this->defaultRoute)) {
            throw new \LogicException("Default route \"$this->defaultRoute\" is not a route (routes: {$this->names()})");
        }

        return $this->defaultRoute;
    }

    /**
     * Checks the routes before they are used, e.g. in the service's tests (ServiceTester): the
     * default route is set and is a route, and so is every route a controller may go to
     * (Controller::routeTargets()). Builds every controller.
     *
     * @throws \LogicException listing every problem found
     */
    public function validate(): void
    {
        $problems = [];
        if ($this->defaultRoute === null) {
            $problems[] = 'no default route: call Router::setDefaultRoute()';
        } elseif (!$this->has($this->defaultRoute)) {
            $problems[] = "the default route \"$this->defaultRoute\" is not a route";
        }
        foreach ($this->routes as $name => $route) {
            foreach ($route->targets() as $target) {
                if (!$this->has($target)) {
                    $problems[] = "route \"$name\" may go to \"$target\", which is not a route";
                }
            }
        }

        if ($problems !== []) {
            throw new \LogicException("Invalid routes (routes: {$this->names()}):\n- " . implode("\n- ", $problems));
        }
    }

    private function names(): string
    {
        return implode(', ', array_keys($this->routes));
    }
}
