<?php

// Composition root of the service: the PHP-DI container, whose Router has every route.
// Used by public/index.php, and by the tests (tests/), so they run the service as served.

use DI\ContainerBuilder;
use MiniPaviAcc\Controller\DirectoryList;
use MiniPaviAcc\Controller\IndexController;
use MiniPaviAcc\Directory;
use MiniPaviAcc\Directory\Parser\ServicesXmlParser;
use MiniPaviService\Controller\Pagination\PaginatedController;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\RouterBuilder;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviAcc\AccMessage;
use MiniPaviService\Page\Parser\PageXmlParser;
use function DI\create;
use function DI\factory;
use function DI\get;

$config = __DIR__;

// Controllers are lazy: the router gets proxies, and a controller is only built, and its page
// parsed, when its route runs (PHP 8.4's native lazy objects); the directory is read once
return (new ContainerBuilder())->addDefinitions([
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

		return $parser->parseFile("$config/messages.xml", $parser->defaults())->check(FrameworkMessage::class, AccMessage::class);
	}),
	// Pages redefine those messages for their screen
	PageXmlParser::class => create()->constructor(get(Messages::class)),

	'services' => factory([ServicesXmlParser::class, 'parseFile'])->parameter('file', "$config/services.xml"),
	Directory::class => create()->constructor(get('services')),

	'page.index' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/index.xml"),
	'page.directory' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/directory.xml"),

	'controller.'.IndexController::NAME => create(IndexController::class)
		->constructor(get('page.index'), get(Directory::class))
		->lazy(),
	'controller.'.DirectoryList::NAME => create(PaginatedController::class)
		->constructor(get('page.directory'), create(DirectoryList::class)->constructor(get(Directory::class)))
		->lazy(),

	RouterBuilder::class => create()
		->constructor(IndexController::NAME)
		->method('addRoute', IndexController::NAME, get('controller.'.IndexController::NAME))
		->method('addRoute', DirectoryList::NAME, get('controller.'.DirectoryList::NAME)),
	// Fails if the default route isn't a route
	Router::class => factory([RouterBuilder::class, 'build']),
])->build();
