<?php

use MiniPaviService\Core\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Gateway\MiniPaviClient;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Log\ErrorLogLogger;
use MiniPaviService\Message\Messages;

// Only this public/ folder is served by Apache, the rest is in the parent folder
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

// The service's routes and controllers (config/container.php, shared with the tests)
$container = require dirname(__DIR__).'/config/container.php';

// Errors and connections go to PHP's error log (docker compose logs services)
$logger = new ErrorLogLogger();

(new ServiceRunner(new Service($container->get(Router::class), $container->get(Messages::class), $logger), new MiniPaviClient(), logger: $logger))->run();
