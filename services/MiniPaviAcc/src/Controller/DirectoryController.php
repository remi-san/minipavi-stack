<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller\PaginatedController;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviAcc\Directory;
use MiniPaviService\Core\FunctionKey;
use MiniPaviService\Page;
use MiniPaviService\Vdt\VdtHelper;

/**
 * Directory of the services, SERVICES_PER_PAGE per page (config/pages/directory.xml): Suite and
 * Retour change page, Envoi opens the service whose code was typed, Sommaire goes back home.
 */
final class DirectoryController extends PaginatedController {

    public const NAME = 'directory';

    // Number of services per page of the directory
    public const SERVICES_PER_PAGE = 4;

    public function __construct(
        Page $page,
        private Directory $directory
    ) {
        parent::__construct($page);
    }

    protected function pageCount(): int {
        return (int) ceil($this->directory->count()/self::SERVICES_PER_PAGE);
    }

    /**
     * Data of the template config/pages/directory.xml showing the page pageIndex (from 0):
     * {{services}} (those of this page) and {{serviceCount}}, besides {{page}} and {{pageCount}}
     */
    protected function pageData(int $page): array {
        return [
            'services' => $this->directory->getServices($page*self::SERVICES_PER_PAGE, self::SERVICES_PER_PAGE),
            'serviceCount' => $this->directory->count(),
        ];
    }

    protected function onOtherKey(Request $request, int $page): Response {
        if ($request->functionKey() === FunctionKey::Summary) {
            return Response::goTo(IndexController::NAME);
        }

        if ($request->functionKey() === FunctionKey::Send) {
            $service = $this->directory->getService(trim($request->content()[0] ?? ''));

            if ($service === null) {
                return $this->stay($page, VdtHelper::writeLine0("Service inexistant"));
            }

            return Response::connectTo($service->url, VdtHelper::writeLine0("Cnx en cours. Cnx/Fin pour revenir."));
        }

        return $this->stay($page);
    }
}
