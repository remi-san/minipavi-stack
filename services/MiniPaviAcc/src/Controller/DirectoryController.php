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

final class DirectoryController implements Controller {

    public const NAME = 'directory';

    // Number of services per page of the directory
    public const SERVICES_PER_PAGE = 4;

    // state, pageIndex: where the previous request left the controller (PHP forgets everything
    // between two requests of the gateway, so the caller keeps them in the user context)
    public function __construct(
        private Page $page,
        private Directory $directory,
        private int $pageIndex = 0,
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
        $this->pageIndex = (int)($data['page'] ?? 0);
    }

    public function data(): array {
        return array('page' => $this->pageIndex);
    }

    /**
     * Data of the template config/pages/directory.xml showing the page pageIndex (from 0):
     * {{services}} (those of this page), {{serviceCount}}, {{page}} and {{pageCount}}
     */
    public static function pageData(Directory $directory, int $pageIndex): array {
        return array(
            'services' => $directory->getServices($pageIndex*self::SERVICES_PER_PAGE, self::SERVICES_PER_PAGE),
            'serviceCount' => $directory->count(),
            'page' => $pageIndex+1,
            'pageCount' => max(1, (int)ceil($directory->count()/self::SERVICES_PER_PAGE)),
        );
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
        $this->pageIndex = 0;

        return $this->display();
    }

    private function display(): Response {
        $vdt = PRO_MIN.PRO_LOCALECHO_OFF.$this->page->display(self::pageData($this->directory, $this->pageIndex));

        $this->state = self::STATE_INIT_INPUT;

        return new DisplayPage($vdt);
    }

    private function initInput(): Response {
        $this->state = self::STATE_READ_INPUT;

        return new RunCommand(
            $this->page->readInput(),
            false
        );
    }

    private function readInput(): Response {

        if (MiniPaviCli::$fctn == self::KEY_REFRESH) {
            $this->state = self::STATE_DISPLAY;
            return new EmptyResponse();
        }

        if (MiniPaviCli::$fctn == self::KEY_SUMMARY) {
            $this->state = self::STATE_INIT;
            return new ChangePage(IndexController::NAME);
        }

        if (MiniPaviCli::$fctn == self::KEY_NEXT) {
            if (self::SERVICES_PER_PAGE*($this->pageIndex+1) < $this->directory->count()) {
                $this->pageIndex++;
                $this->state = self::STATE_DISPLAY;
                return new EmptyResponse();
            }

            $this->state = self::STATE_INIT_INPUT;
            return new DisplayPage(MiniPaviCli::writeLine0('Dernière page'));
        }

        if (MiniPaviCli::$fctn == self::KEY_PREVIOUS) {
            if ($this->pageIndex > 0) {
                $this->pageIndex--;
                $this->state = self::STATE_DISPLAY;
                return new EmptyResponse();
            }

            $this->state = self::STATE_INIT_INPUT;
            return new DisplayPage(MiniPaviCli::writeLine0('Première page'));
        }

        if (MiniPaviCli::$fctn == self::KEY_SEND) {
            $service = $this->directory->getService(trim(MiniPaviCli::$content[0] ?? ''));

            if ($service === null) {
                $this->state = self::STATE_INIT_INPUT;
                return new DisplayPage(MiniPaviCli::writeLine0("Service inexistant"));
            }

            $this->state = self::STATE_INIT;
            return new RunExternalService(MiniPaviCli::writeLine0("Cnx en cours. Cnx/Fin pour revenir."), $service->url, RunExternalService::CALL_MODE_CONNECT);
        }

        // Any other key: ask for the code again
        $this->state = self::STATE_INIT_INPUT;
        return new EmptyResponse();
    }
}
