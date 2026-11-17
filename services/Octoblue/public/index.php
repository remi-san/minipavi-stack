<?php

use DI\ContainerBuilder;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Gateway\MiniPaviClient;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Log\ErrorLogLogger;
use MiniPaviService\Page\Parser\PageXmlParser;
use Octoblue\Article\Parser\ArticleXmlParser;
use Octoblue\Controller\ArticleController;
use Octoblue\Controller\MenuController;

use function DI\create;
use function DI\factory;
use function DI\get;

// Only this public/ folder is served by Apache, the rest is in the parent folder
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

const HOME = 'home';
const GAMES = 'games';

$config = dirname(__DIR__).'/config';

// Controllers are lazy: the router gets proxies, and a controller is only built, and its pages
// parsed, when its route runs (PHP 8.4's native lazy objects)
$definitions = [
	ArticleXmlParser::class => create()->constructor("$config/pages", ArticleController::WIDTH, ArticleController::LINES_PER_PAGE),

	'page.home' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/home.xml"),
	'page.games' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/games.xml"),
	'page.article' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/article.xml"),

	'controller.'.HOME => create(MenuController::class)->constructor(
		get('page.home'),
		['1' => 'about', '2' => GAMES, '3' => 'team', '4' => 'news', '5' => 'follow'],
	)->lazy(),
	'controller.'.GAMES => create(MenuController::class)->constructor(
		get('page.games'),
		['1' => 'twin-pine-falls', '2' => 'la-caverne-aux-mille-et-un-genies', '3' => 'alien-wipeout'],
		HOME,
	)->lazy(),
];
$router = create()
	->method('addRoute', HOME, get('controller.'.HOME))
	->method('addRoute', GAMES, get('controller.'.GAMES))
	->method('setDefaultRoute', HOME);

// Each article is a screen, whose route is its file name
foreach (glob("$config/articles/*.xml") as $file) {
	$route = basename($file, '.xml');
	$definitions["article.$route"] = factory([ArticleXmlParser::class, 'parseFile'])->parameter('file', $file);
	$definitions["controller.$route"] = create(ArticleController::class)
		->constructor(get('page.article'), get("article.$route"))
		->lazy();
	$router->method('addRoute', $route, get("controller.$route"));
}
$definitions[Router::class] = $router;

$container = (new ContainerBuilder())->addDefinitions($definitions)->build();

// Errors and connections go to PHP's error log (docker compose logs services)
$logger = new ErrorLogLogger();

(new ServiceRunner(new Service($container->get(Router::class), $logger), new MiniPaviClient(), logger: $logger))->run();
