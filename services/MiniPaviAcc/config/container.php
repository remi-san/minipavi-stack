<?php

// Composition root of the service: the PHP-DI container, whose Router has every route.
// Used by public/index.php, and by the tests (tests/), so they run the service as served.

use DI\ContainerBuilder;
use MiniPaviAcc\Controller\DirectoryController;
use MiniPaviAcc\Controller\IndexController;
use MiniPaviAcc\Directory;
use MiniPaviAcc\Directory\Parser\ServicesXmlParser;
use MiniPaviService\Core\Router;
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
	// The texts shown on screen: config/messages.xml over the framework's, checked to have every
	// message of the framework and of the service
	Messages::class => factory(fn() => (new MessagesXmlParser())
		->parseFile("$config/messages.xml", Messages::defaults())
		->check(FrameworkMessage::class, AccMessage::class)),
	// Pages redefine those messages for their screen
	PageXmlParser::class => create()->constructor(get(Messages::class)),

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
