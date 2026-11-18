<?php

// Composition root of the service: the PHP-DI container, whose Router has every route.
// Used by public/index.php, and by the tests (tests/), so they run the service as served.

use DI\ContainerBuilder;
use MiniPaviService\Controller\Pagination\PaginatedController;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\RouterBuilder;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesXmlParser;
use Octoblue\OctoblueMessage;
use MiniPaviService\Page\Parser\PageXmlParser;
use Octoblue\Article\Parser\ArticleXmlParser;
use Octoblue\Controller\ArticlePages;
use Octoblue\Controller\MenuController;
use function DI\create;
use function DI\factory;
use function DI\get;

$home = 'home';
$games = 'games';

$config = __DIR__;

// Controllers are lazy: the router gets proxies, and a controller is only built, and its pages
// parsed, when its route runs (PHP 8.4's native lazy objects)
$definitions = [
	// The web server's environment, read here: the framework doesn't read it itself
	RequestUrl::class => create()->constructor(getenv('SERVICE_URL') ?: null, getenv('TRUSTED_PROXIES') ?: ''),
	EmulatorConfig::class => factory(fn() => EmulatorConfig::fromValues(
		getenv('EMULATOR_URL') ?: null,
		getenv('GATEWAY_URL') ?: null,
		getenv('SERVICES_INTERNAL_HOST') ?: null,
	)),

	// The texts shown on screen: config/messages.xml over the framework's, checked to have every
	// message of the framework and of the service
	Messages::class => factory(function () use ($config) {
		$parser = new MessagesXmlParser();

		return $parser->parseFile("$config/messages.xml", $parser->defaults())->check(FrameworkMessage::class, OctoblueMessage::class);
	}),
	// Pages redefine those messages for their screen
	PageXmlParser::class => create()->constructor(get(Messages::class)),

	ArticleXmlParser::class => create()->constructor("$config/pages", ArticlePages::WIDTH, ArticlePages::LINES_PER_PAGE),

	'page.home' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/home.xml"),
	'page.games' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/games.xml"),
	'page.article' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/article.xml"),

	'controller.'.$home => create(MenuController::class)->constructor(
		get('page.home'),
		['1' => 'about', '2' => $games, '3' => 'team', '4' => 'news', '5' => 'follow'],
	)->lazy(),
	'controller.'.$games => create(MenuController::class)->constructor(
		get('page.games'),
		['1' => 'twin-pine-falls', '2' => 'la-caverne-aux-mille-et-un-genies', '3' => 'alien-wipeout'],
		$home,
	)->lazy(),
];
$routes = create()
	->constructor($home)
	->method('addRoute', $home, get('controller.'.$home))
	->method('addRoute', $games, get('controller.'.$games));

// Each article is a screen, whose route is its file name
foreach (glob("$config/articles/*.xml") as $file) {
	$route = basename($file, '.xml');
	$definitions["article.$route"] = factory([ArticleXmlParser::class, 'parseFile'])->parameter('file', $file);
	$definitions["controller.$route"] = create(PaginatedController::class)
		->constructor(get('page.article'), create(ArticlePages::class)->constructor(get("article.$route")))
		->lazy();
	$routes->method('addRoute', $route, get("controller.$route"));
}
$definitions[RouterBuilder::class] = $routes;
// Fails if the default route isn't a route
$definitions[Router::class] = factory([RouterBuilder::class, 'build']);

return (new ContainerBuilder())->addDefinitions($definitions)->build();
