<?php

namespace MiniPaviService\Controller;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Controller;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\EmptyResponse;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Controller\Response\RunExternalService;
use MiniPaviService\Directory;
use MiniPaviService\Page;

final class IndexController implements Controller {

    public const NAME = 'home';

    // state: where the previous request left the controller (PHP forgets everything between
    // two requests of the gateway, so the caller keeps it in the user context)
    public function __construct(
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

        if (MiniPaviCli::$typeSocket == 'other') {
            $vdt.=MiniPaviCli::writeLine0("Connexion de ".MiniPaviCli::$remoteAddr);
        }

        $this->state = self::STATE_INIT_INPUT;

        return new DisplayPage($vdt);
    }

    private function initInput(): Response {
        $this->state = self::STATE_READ_INPUT;

        return new RunCommand(
            $this->page->readInput((array)MiniPaviCli::$content),
            false
        );
    }

    private function readInput(): Response {

        if (MiniPaviCli::$fctn == self::KEY_REFRESH) {
            $this->state = self::STATE_INIT;
            return new EmptyResponse();
        }

        if (MiniPaviCli::$fctn == self::KEY_GUIDE) {
            $this->state = self::STATE_INIT;
            return new ChangePage('directory');
        }

        $contentUrl = '';
        foreach(@MiniPaviCli::$content as $val) $contentUrl .= $val;

        if (\strlen($contentUrl)<2) {
            $this->state = self::STATE_INIT_INPUT;

            return new DisplayPage(MiniPaviCli::writeLine0("Saisissez un code d'accès"));
        }

        $url=filter_var($contentUrl, FILTER_VALIDATE_URL);
        if (!$url) {
            // Ce n'est pas une url... code service ?
            $service = $this->directory->getService($contentUrl);

            if ($service === null) {
                $this->state = self::STATE_INIT_INPUT;

                return new DisplayPage(MiniPaviCli::writeLine0("Service inexistant"));
            }

            $url = $service->url;
        }

        $this->state = self::STATE_INIT;
        return new RunExternalService(MiniPaviCli::writeLine0("Cnx en cours. Cnx/Fin pour revenir."), $url, RunExternalService::CALL_MODE_CONNECT);
    }
}