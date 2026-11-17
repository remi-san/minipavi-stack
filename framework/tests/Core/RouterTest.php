<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\PageParameters;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Parameters\Values;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Core\Router;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Tests\Support\CallbackController;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testGivesTheRouteOfItsController(): void
    {
        $router = new Router();
        $router->addRoute('home', new CallbackController(PageParameters::class, fn(Request $request) => Response::display(Vdt::text('home ' . $request->parameters()->page))));
        $router->setDefaultRoute('home');

        $route = $router->route('home');
        self::assertSame(ControllerState::Init, $route->start()->state());
        self::assertEquals(new PageParameters(3), $route->restore('read-input', new Values(['page' => 3]))->parameters());
        self::assertEquals(Response::display(new Vdt('home 0')), $route->start()->run('', [], new Terminal()));
        self::assertTrue($router->has('home'));
        self::assertFalse($router->has('menu'));
        self::assertSame('home', $router->defaultRoute());
    }

    public function testDefaultRouteMustBeSet(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No default route: call Router::setDefaultRoute()');

        (new Router())->defaultRoute();
    }

    public function testDefaultRouteMustBeARoute(): void
    {
        $router = new Router();
        $router->setDefaultRoute('hme');
        $router->addRoute('home', self::controller());
        $router->addRoute('menu', self::controller());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Default route "hme" is not a route (routes: home, menu)');

        $router->defaultRoute();
    }

    public function testValidRoutes(): void
    {
        $router = new Router('home');
        $router->addRoute('home', self::controller('menu'));
        $router->addRoute('menu', self::controller('home', 'menu'));

        $this->expectNotToPerformAssertions();

        $router->validate();
    }

    public function testValidationListsEveryProblem(): void
    {
        $router = new Router('hme');
        $router->addRoute('home', self::controller('menu', 'help'));
        $router->addRoute('menu', self::controller('hme'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(<<<'TXT'
            Invalid routes (routes: home, menu):
            - the default route "hme" is not a route
            - route "home" may go to "help", which is not a route
            - route "menu" may go to "hme", which is not a route
            TXT);

        $router->validate();
    }

    public function testValidationNeedsADefaultRoute(): void
    {
        $router = new Router();
        $router->addRoute('home', self::controller());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('- no default route: call Router::setDefaultRoute()');

        $router->validate();
    }

    public function testUnknownRouteIsNamed(): void
    {
        $router = new Router();
        $router->addRoute('home', self::controller());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Unknown route "directory" (routes: home)');

        $router->route('directory');
    }

    /**
     * @param string ...$routeTargets routes it may go to
     *
     * @return CallbackController<NoParameters>
     */
    private static function controller(string ...$routeTargets): CallbackController
    {
        return new CallbackController(NoParameters::class, fn(Request $request) => throw new \LogicException('not run'), ...$routeTargets);
    }
}
