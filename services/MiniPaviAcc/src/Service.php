<?php
namespace MiniPaviService;

use MiniPavi\MiniPaviCli;

final class Service {

	public function __construct(private Router $router) {
	}

	public function run(): void {

		MiniPaviCli::start();

		if (MiniPaviCli::$fctn == Controller::FCTN_CONNECT || MiniPaviCli::$fctn == Controller::FCTN_DIRECT_CONNECT) {
			$context = [];
			MiniPaviCli::$content = [];
			trigger_error("[MiniPaviAcc] CNX");
		} else {
			$context = unserialize(MiniPaviCli::$context);		// Récupération du contexte utilisateur
		}

		$context['route'] ??= $this->router->defaultRoute();

		if (MiniPaviCli::$fctn == Controller::FCTN_DISCONNECT) {
				trigger_error("[MiniPaviAcc] DECO");
				return;
		}

		$vdt='';		// Contenu à envoyer au Minitel de l'utilisateur

		while(true) {
			$route = $context['route'];

			$controller = $this->router->route($route);
			$controller->setState($context['controller_state'][$route] ?? Controller::STATE_INIT);
			$controller->setData($context['controller_data'][$route] ?? []);

			$response = $controller->run();

			$vdt = $response->getVdt() ?? $vdt;
			$context['controller_state'][$route] = $controller->state();
			$context['controller_data'][$route] = $controller->data();
			$context = $response->execute($context, $vdt);

			if ($response->interrupts()) {
				return;
			}
		}
	}
}
