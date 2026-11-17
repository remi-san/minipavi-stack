<?php

use MiniPaviService\Client\HtmlClient;
use MiniPaviService\Client\MiniPaviClient;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Signing\HmacContextSigner;
use MiniPaviService\Core\Signing\UnsignedContext;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\Dispatcher;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Emulator\EmulatorRedirect;
use MiniPaviService\Http\Kernel;
use MiniPaviService\Http\ResponseEmitter;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Http\Url\WithUrls;
use MiniPaviService\Log\ErrorLogLogger;
use MiniPaviService\Message\Messages;
use MiniPaviService\Vdt\Screen\HtmlRenderer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;

// minipavi-stack: seul ce dossier public/ est servi par Apache, le reste est dans le dossier parent
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

// The service's routes and controllers (config/container.php, shared with the tests)
$container = require dirname(__DIR__).'/config/container.php';

// Errors and connections go to PHP's error log (docker compose logs services)
$logger = new ErrorLogLogger();

$service = new Service($container->get(Router::class), $container->get(Messages::class), $logger);

// The context sent to the gateway is signed with CONTEXT_SECRET, so that it can't be forged.
// Without it, it isn't: anyone can send any route and parameters
$contextSecret = getenv('CONTEXT_SECRET') ?: '';
if ($contextSecret === '') {
	$logger->warning('CONTEXT_SECRET is not set: the context is not signed, and can be forged');
}
$signer = $contextSecret === '' ? new UnsignedContext() : new HmacContextSigner($contextSecret);

// The Kernel reads the HTTP request and sends the response. The service's URLs are computed
// once (WithUrls); then the first matching handler handles the request: the gateway's requests
// run the service with MiniPavi's client, browsers asking ?web=true with the HTML one
// The PSR-7 request is created from the globals with nyholm/psr7-server, and Nyholm's factories
$psr17 = new Psr17Factory();

(new Kernel(new WithUrls(
	new Dispatcher(
		[
			new ConditionalRequestHandler('gateway', new FromMiniPaviGateway(), new ServiceRunner($service, new MiniPaviClient(), $signer, $logger)),
			new ConditionalRequestHandler('web', new QueryParameterEquals('web', 'true'), new ServiceRunner($service, new HtmlClient(new HtmlRenderer(HtmlRenderer::MINITEL_FONT), $container->get(Messages::class)), $signer, $logger)),
		],
		// Browsers matching none are sent to the emulator
		new EmulatorRedirect($container->get(EmulatorConfig::class), $logger),
		$logger,
	),
	$container->get(RequestUrl::class),
), new ServerRequestCreator($psr17, $psr17, $psr17, $psr17), new ResponseEmitter()))->run();
