<?php

use DI\ContainerBuilder;
use MiniPaviAcc\Controller\DirectoryController;
use MiniPaviAcc\Controller\IndexController;
use MiniPaviAcc\Directory;
use MiniPaviAcc\Directory\Parser\ServicesXmlParser;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Gateway\MiniPaviClient;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Log\ErrorLogLogger;
use MiniPaviService\Page\Parser\PageXmlParser;

use function DI\create;
use function DI\factory;
use function DI\get;

// minipavi-stack: seul ce dossier public/ est servi par Apache, le reste est dans le dossier parent
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

$config = dirname(__DIR__).'/config';

// Controllers are lazy: the router gets proxies, and a controller is only built, and its page
// parsed, when its route runs (PHP 8.4's native lazy objects); the directory is read once
$container = (new ContainerBuilder())->addDefinitions([
	'services' => factory([ServicesXmlParser::class, 'parseFile'])->parameter('file', "$config/services.xml"),
	Directory::class => create()->constructor(get('services')),

	'page.index' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/index.xml"),
	'page.directory' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/directory.xml"),

	'controller.'.IndexController::NAME => create(IndexController::class)
		->constructor(get('page.index'), get(Directory::class))
		->lazy(),
	'controller.'.DirectoryController::NAME => create(DirectoryController::class)
		->constructor(get('page.directory'), get(Directory::class))
		->lazy(),

	Router::class => create()
		->method('addRoute', IndexController::NAME, get('controller.'.IndexController::NAME))
		->method('addRoute', DirectoryController::NAME, get('controller.'.DirectoryController::NAME))
		->method('setDefaultRoute', IndexController::NAME),
])->build();

// Errors and connections go to PHP's error log (docker compose logs services)
$logger = new ErrorLogLogger();

(new ServiceRunner(new Service(new MiniPaviClient(), $container->get(Router::class), $logger), logger: $logger))->run();
