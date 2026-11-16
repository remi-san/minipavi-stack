<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Controller\Response\RunExternalService;
use MiniPaviAcc\Directory;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page;

final class IndexController implements Controller {

    public const NAME = 'home';

    // state: where the previous request left the controller (PHP forgets everything between
    // two requests of the gateway, so the caller keeps it in the user context)
    public function __construct(
        private MiniPaviClient $client,
        private Page $page,
        private Directory $directory,
        private string $state = self::STATE_INIT,
    ) {
    }

    public function setState(string $state): void {
        $this->state = $state;
    }

    public function state(): string {
        return $this->state;
    }

    public function setData(array $data): void {
    }

    public function data(): array {
        return array();
    }

    public function run(): Response {
        switch ($this->state) {
            case self::STATE_INIT:
                return $this->init();
            case self::STATE_DISPLAY:
                return $this->display();
            case self::STATE_INIT_INPUT:
                return $this->initInput();
            case self::STATE_READ_INPUT:
                return $this->readInput();
            default:
                throw new \RuntimeException('Invalid State');
        }  
    }

    private function init(): Response {
        return $this->display();
    }

    private function display(): Response {
        $vdt =PRO_MIN.PRO_LOCALECHO_OFF.PRO_ROULEAU_OFF.VDT_RESET_DRCS.$this->page->display();

        if ($this->client->typeSocket() == 'other') {
            $vdt.=$this->client->writeLine0("Connexion de ".$this->client->remoteAddr());
        }

        return $this->initInput($vdt);
    }

    private function initInput(?string $vdt = null): Response {
        $this->state = self::STATE_READ_INPUT;

        return new RunCommand(
            $vdt ?? '',
            $this->page->readInput($this->client->content())
        );
    }

    private function readInput(): Response {

        if ($this->client->fctn() == self::KEY_REFRESH) {
            return $this->init();
        }

        if ($this->client->fctn() == self::KEY_GUIDE) {
            $this->state = self::STATE_INIT;
            return new ChangePage(DirectoryController::NAME);
        }

        $contentUrl = $this->client->contentAsString();

        if (\strlen($contentUrl)<2) {
            return $this->initInput($this->client->writeLine0("Saisissez un code d'accès"));
        }

        $url=filter_var($contentUrl, FILTER_VALIDATE_URL);
        if (!$url) {
            // Ce n'est pas une url... code service ?
            $service = $this->directory->getService($contentUrl);

            if ($service === null) {
                return $this->initInput($this->client->writeLine0("Service inexistant"));
            }

            $url = $service->url;
        }

        $this->state = self::STATE_INIT;
        return new RunExternalService($this->client->writeLine0("Cnx en cours. Cnx/Fin pour revenir."), $url, RunExternalService::CALL_MODE_CONNECT);
    }
}