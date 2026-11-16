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

final class DirectoryController implements Controller {

    public const NAME = 'directory';

    // Number of services per page of the directory
    public const SERVICES_PER_PAGE = 4;

    // state, pageIndex: where the previous request left the controller (PHP forgets everything
    // between two requests of the gateway, so the caller keeps them in the user context)
    public function __construct(
        private MiniPaviClient $client,
        private Page $page,
        private Directory $directory
    ) {
    }

    /**
     * Data of the template config/pages/directory.xml showing the page pageIndex (from 0):
     * {{services}} (those of this page), {{serviceCount}}, {{page}} and {{pageCount}}
     */
    public static function pageData(Directory $directory, int $pageIndex): array {
        return [
            'services' => $directory->getServices($pageIndex*self::SERVICES_PER_PAGE, self::SERVICES_PER_PAGE),
            'serviceCount' => $directory->count(),
            'page' => $pageIndex+1,
            'pageCount' => max(1, (int)ceil($directory->count()/self::SERVICES_PER_PAGE)),
        ];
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
        return $this->display($request, 0);
    }

    private function display(Request $request, ?int $page = null): Response {
        $currentPage = $page ?? self::getPageIndex($request);
        $vdt = PRO_MIN.PRO_LOCALECHO_OFF.
            $this->page->display(
                self::pageData(
                    $this->directory,
                    $currentPage
                )
            );

        return $this->initInput($request, $vdt, $currentPage);
    }

    private function initInput(Request $request, ?string $vdt = null, ?int $page = null): Response {
        return new RunCommand(
            self::STATE_READ_INPUT,
            self::getParameters($page ?? self::getPageIndex($request)),
            $vdt ?? '',
            $this->page->readInput()
        );
    }

    private function readInput(Request $request): Response {
        $page = self::getPageIndex($request);

        if ($this->client->fctn() == MiniPaviClient::KEY_REFRESH) {
            return $this->init($request);
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_SUMMARY) {
            return new ChangePage(
                self::STATE_INIT,
                [],
                IndexController::NAME
            );
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_NEXT) {
            if (self::SERVICES_PER_PAGE*($page+1) < $this->directory->count()) {
                return $this->display($request, $page+1);
            }

            return $this->initInput($request, VdtHelper::writeLine0('Dernière page'));
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_PREVIOUS) {
            if ($page > 0) {
                return $this->display($request, $page-1);
            }
            return $this->initInput($request, VdtHelper::writeLine0('Première page'));
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_SEND) {
            $service = $this->directory->getService(trim($this->client->content()[0] ?? ''));

            if ($service === null) {
                return $this->initInput($request, VdtHelper::writeLine0("Service inexistant"));
            }

            return new RunExternalService(
                self::STATE_INIT,
                [],
                VdtHelper::writeLine0("Cnx en cours. Cnx/Fin pour revenir."),
                $service->url,
                RunExternalService::CALL_MODE_CONNECT
            );
        }

        return $this->initInput($request);
    }

    private static function getPageIndex(Request $request): int {
        return (int) ($request->parameter('page') ?? 0);
    }

    private static function getParameters(int $page): array {
        return [
            'page' => $page
        ];
    }
}
