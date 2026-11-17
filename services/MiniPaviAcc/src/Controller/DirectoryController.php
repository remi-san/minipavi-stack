<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller\AbstractController;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviAcc\Directory;
use MiniPaviService\Core\FunctionKey;
use MiniPaviService\Page;
use MiniPaviService\Vdt\Protocol;
use MiniPaviService\Vdt\VdtHelper;

/**
 * @extends AbstractController<DirectoryParameters>
 */
final class DirectoryController extends AbstractController {

    public function parametersType(): string {
        return DirectoryParameters::class;
    }

    public const NAME = 'directory';

    // Number of services per page of the directory
    public const SERVICES_PER_PAGE = 4;

    // The page of the directory shown is kept in the parameters (PHP forgets everything
    // between two requests of the gateway, so the context keeps them)
    public function __construct(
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

    protected function onInit(Request $request): Response {
        return $this->display($request, 0);
    }

    protected function onDisplay(Request $request): Response {
        return $this->display($request, self::getPageIndex($request));
    }

    protected function onInitInput(Request $request): Response {
        return $this->askInput(self::getPageIndex($request));
    }

    protected function onReadInput(Request $request): Response {
        $page = self::getPageIndex($request);

        if ($request->functionKey() === FunctionKey::Refresh) {
            return $this->display($request, 0);
        }

        if ($request->functionKey() === FunctionKey::Summary) {
            return Response::goTo(IndexController::NAME);
        }

        if ($request->functionKey() === FunctionKey::Next) {
            if (self::SERVICES_PER_PAGE*($page+1) < $this->directory->count()) {
                return $this->display($request, $page+1);
            }

            return $this->askInput($page, VdtHelper::writeLine0('Dernière page'));
        }

        if ($request->functionKey() === FunctionKey::Previous) {
            if ($page > 0) {
                return $this->display($request, $page-1);
            }
            return $this->askInput($page, VdtHelper::writeLine0('Première page'));
        }

        if ($request->functionKey() === FunctionKey::Send) {
            $service = $this->directory->getService(trim($request->content()[0] ?? ''));

            if ($service === null) {
                return $this->askInput($page, VdtHelper::writeLine0("Service inexistant"));
            }

            return Response::connectTo($service->url, VdtHelper::writeLine0("Cnx en cours. Cnx/Fin pour revenir."));
        }

        return $this->askInput($page);
    }

    private function display(Request $request, int $page): Response {
        $vdt = Protocol::KEYBOARD_LOWERCASE.Protocol::LOCAL_ECHO_OFF.$this->page->display($request->terminal(), self::pageData($this->directory, $page));

        return $this->askInput($page, $vdt);
    }

    // Sends vdt, then reads the code of a service, staying on the page
    private function askInput(int $page, string $vdt = ''): Response {
        return Response::readInput($vdt, $this->page->inputCommand(), parameters: new DirectoryParameters($page));
    }

    private static function getPageIndex(Request $request): int {
        return $request->parameters()->page;
    }
}
