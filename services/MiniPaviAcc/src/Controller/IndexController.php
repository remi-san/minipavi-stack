<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Controller\Response\RunExternalService;
use MiniPaviAcc\Directory;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page;
use MiniPaviService\Vdt\VdtHelper;

final class IndexController implements Controller {

    public const NAME = 'home';

    // state: where the previous request left the controller (PHP forgets everything between
    // two requests of the gateway, so the caller keeps it in the user context)
    public function __construct(
        private MiniPaviClient $client,
        private Page $page,
        private Directory $directory
    ) {
    }

    public function run(Request $request): Response {
        switch ($request->state()) {
            case self::STATE_INIT:
                return $this->init($request);
            case self::STATE_DISPLAY:
                return $this->display($request);
            case self::STATE_INIT_INPUT:
                return $this->initInput($request);
            case self::STATE_READ_INPUT:
                return $this->readInput($request);
            default:
                throw new \RuntimeException('Invalid State');
        }  
    }

    private function init(Request $request): Response {
        return $this->display($request);
    }

    private function display(Request $request): Response {
        $vdt =PRO_MIN.PRO_LOCALECHO_OFF.PRO_ROULEAU_OFF.VDT_RESET_DRCS.$this->page->display();

        if ($this->client->typeSocket() == 'other') {
            $vdt.=VdtHelper::writeLine0("Connexion de ".$this->client->remoteAddr());
        }

        return $this->initInput($request, $vdt);
    }

    private function initInput(Request $request, ?string $vdt = null): Response {
        return new RunCommand(
            self::STATE_READ_INPUT,
            [],
            $vdt ?? '',
            $this->page->readInput($this->client->content())
        );
    }

    private function readInput(Request $request): Response {

        if ($this->client->fctn() == MiniPaviClient::KEY_REFRESH) {
            return $this->init($request);
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_GUIDE) {
            return new ChangePage(self::STATE_INIT, [], DirectoryController::NAME);
        }

        $contentUrl = $this->client->contentAsString();

        if (\strlen($contentUrl)<2) {
            return $this->initInput($request, VdtHelper::writeLine0("Saisissez un code d'accès"));
        }

        $url=filter_var($contentUrl, FILTER_VALIDATE_URL);
        if (!$url) {
            // Ce n'est pas une url... code service ?
            $service = $this->directory->getService($contentUrl);

            if ($service === null) {
                return $this->initInput($request, VdtHelper::writeLine0("Service inexistant"));
            }

            $url = $service->url;
        }

        return new RunExternalService(
            self::STATE_INIT,
            [],
            VdtHelper::writeLine0("Cnx en cours. Cnx/Fin pour revenir."),
            $url,
            RunExternalService::CALL_MODE_CONNECT
        );
    }
}