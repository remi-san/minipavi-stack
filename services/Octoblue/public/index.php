<?php

use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Router;
use MiniPaviService\Service;
use MiniPaviService\ServiceRunner;
use Octoblue\Article\Parser\ArticleXmlParser;
use Octoblue\Controller\ArticleController;
use Octoblue\Controller\MenuController;

// Only this public/ folder is served by Apache, the rest is in the parent folder
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

const HOME = 'home';
const GAMES = 'games';

$config = dirname(__DIR__).'/config';

$client = new MiniPaviClient();
$pageParser = new PageXmlParser($client);
$articleParser = new ArticleXmlParser("$config/pages", ArticleController::WIDTH, ArticleController::LINES_PER_PAGE);

$router = new Router();
$router->addRoute(
	HOME,
	new MenuController(
		$client,
		$pageParser->parseFile("$config/pages/home.xml"),
		['1' => 'about', '2' => GAMES, '3' => 'team', '4' => 'news', '5' => 'follow'],
	)
);
$router->addRoute(
	GAMES,
	new MenuController(
		$client,
		$pageParser->parseFile("$config/pages/games.xml"),
		['1' => 'twin-pine-falls', '2' => 'la-caverne-aux-mille-et-un-genies', '3' => 'alien-wipeout'],
		HOME,
	)
);

// Each article is a screen, whose route is its file name
$articlePage = $pageParser->parseFile("$config/pages/article.xml");
foreach (glob("$config/articles/*.xml") as $file) {
	$router->addRoute(
		basename($file, '.xml'),
		new ArticleController(
			$client,
			$articlePage,
			$articleParser->parseFile($file)
		)
	);
}
$router->setDefaultRoute(HOME);

(new ServiceRunner(new Service($client, $router)))->run();
