<?php

use MiniPaviService\Controller\DirectoryController;
use MiniPaviService\Controller\IndexController;
use MiniPaviService\Directory;
use MiniPaviService\Directory\Parser\ServicesXmlParser;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Router;
use MiniPaviService\Service;
use MiniPaviService\ServiceRunner;

// minipavi-stack: seul ce dossier public/ est servi par Apache, le reste est dans le dossier parent
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

$client = new MiniPaviClient();
$pageParser = new PageXmlParser($client);

$directory = new Directory(
	(new ServicesXmlParser())
		->parseFile(
			dirname(__DIR__).'/config/services.xml'
		)
	);
$router = new Router();
$router->addRoute(
	IndexController::NAME,
	new IndexController(
		$client,
		$pageParser->parseFile(dirname(__DIR__).'/config/pages/index.xml'),
		$directory
	)
);
$router->addRoute(
	DirectoryController::NAME,
	new DirectoryController(
		$client,
		$pageParser->parseFile(dirname(__DIR__).'/config/pages/directory.xml'),
		$directory
	)
);
$router->setDefaultRoute(IndexController::NAME);

(new ServiceRunner(new Service($client, $router)))->run();
