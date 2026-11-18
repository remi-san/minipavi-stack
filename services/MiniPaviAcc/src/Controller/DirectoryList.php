<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller\Pagination\PaginatedList;
use MiniPaviService\Controller\Pagination\Paginator;
use MiniPaviService\Controller\Pagination\ShownPage;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviAcc\AccMessage;
use MiniPaviAcc\Directory;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Vdt\Vdt;

/**
 * Directory of the services, SERVICES_PER_PAGE per page, shown by a PaginatedController
 * (config/pages/directory.xml): Suite and Retour change page, Envoi opens the service whose
 * code was typed, Sommaire goes back home.
 */
final readonly class DirectoryList implements PaginatedList {

    // Route of the directory
    public const NAME = 'directory';

    // Number of services per page of the directory
    public const SERVICES_PER_PAGE = 4;

    public function __construct(
        private Directory $directory
    ) {}

    public function itemCount(): int {
        return $this->directory->count();
    }

    public function itemsPerPage(): int {
        return self::SERVICES_PER_PAGE;
    }

    /**
     * Data of the template config/pages/directory.xml: {{services}}, those of the page, besides
     * the paginator's ({{page}}, {{pageCount}}, {{itemCount}}...)
     */
    public function pageData(Paginator $paginator): array {
        return ['services' => $this->directory->getServices($paginator->offset(), $paginator->limit())];
    }

    public function onOtherKey(Request $request, ShownPage $page): Response {
        if ($request->functionKey() === FunctionKey::Summary) {
            return Response::goTo(IndexController::NAME);
        }

        if ($request->functionKey() === FunctionKey::Send) {
            $service = $this->directory->getService(trim($request->content()[0] ?? ''));

            if ($service === null) {
                return $page->stay(Vdt::line0($page->message(AccMessage::UnknownService)));
            }

            return Response::connectTo($service->url, Vdt::line0($page->message(AccMessage::Connecting)));
        }

        return $page->stay();
    }
}
