<?php

use MiniPaviService\Core\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Gateway\MiniPaviClient;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Log\ErrorLogLogger;
use MiniPaviService\Message\Messages;

// minipavi-stack: seul ce dossier public/ est servi par Apache, le reste est dans le dossier parent
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

// The service's routes and controllers (config/container.php, shared with the tests)
$container = require dirname(__DIR__).'/config/container.php';

// Errors and connections go to PHP's error log (docker compose logs services)
$logger = new ErrorLogLogger();

(new ServiceRunner(new Service($container->get(Router::class), $logger, $container->get(Messages::class)), new MiniPaviClient(), logger: $logger))->run();
