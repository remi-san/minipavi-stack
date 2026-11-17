<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller\Pagination\PaginatedController;
use MiniPaviService\Controller\Pagination\Paginator;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviAcc\AccMessage;
use MiniPaviAcc\Directory;
use MiniPaviService\Minitel\FunctionKey;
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

    public function routeTargets(): array {
        return [IndexController::NAME];
    }

    protected function itemCount(): int {
        return $this->directory->count();
    }

    protected function itemsPerPage(): int {
        return self::SERVICES_PER_PAGE;
    }

    /**
     * Data of the template config/pages/directory.xml: {{services}}, those of the page, besides
     * the paginator's ({{page}}, {{pageCount}}, {{itemCount}}...)
     */
    protected function pageData(Paginator $paginator): array {
        return ['services' => $this->directory->getServices($paginator->offset(), $paginator->limit())];
    }

    protected function onOtherKey(Request $request, Paginator $paginator): Response {
        if ($request->functionKey() === FunctionKey::Summary) {
            return Response::goTo(IndexController::NAME);
        }

        if ($request->functionKey() === FunctionKey::Send) {
            $service = $this->directory->getService(trim($request->content()[0] ?? ''));

            if ($service === null) {
                return $this->stay($paginator, VdtHelper::writeLine0($this->page->message(AccMessage::UnknownService)));
            }

            return Response::connectTo($service->url, VdtHelper::writeLine0($this->page->message(AccMessage::Connecting)));
        }

        return $this->stay($paginator);
    }
}
