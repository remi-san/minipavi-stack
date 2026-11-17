<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller\AbstractController;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviAcc\AccMessage;
use MiniPaviAcc\Directory;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Page;
use MiniPaviService\Vdt\Videotex;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\VdtHelper;

/**
 * @extends AbstractController<NoParameters>
 */
final class IndexController extends AbstractController {

    public function parametersType(): string {
        return NoParameters::class;
    }

    public const NAME = 'home';

    public function routeTargets(): array {
        return [DirectoryController::NAME];
    }

    public function __construct(
        private Page $page,
        private Directory $directory
    ) {
    }

    protected function onDisplay(Request $request): Response {
        $vdt = (new Vdt(Videotex::RESET_CHARSETS))->append($this->page->display($request->terminal()));

        if ($request->terminal()->typeSocket() == 'other') {
            $vdt = $vdt->append(VdtHelper::writeLine0($this->page->message(AccMessage::ConnectedFrom, ['remoteAddr' => $request->terminal()->remoteAddr()])));
        }

        return $this->askInput($request, $vdt);
    }

    protected function onInitInput(Request $request): Response {
        return $this->askInput($request);
    }

    protected function onReadInput(Request $request): Response {

        if ($request->functionKey() === FunctionKey::Refresh) {
            return $this->onDisplay($request);
        }

        if ($request->functionKey() === FunctionKey::Guide) {
            return Response::goTo(DirectoryController::NAME);
        }

        $contentUrl = $request->contentAsString();

        if (\strlen($contentUrl)<2) {
            return $this->askInput($request, VdtHelper::writeLine0($this->page->message(AccMessage::CodeMissing)));
        }

        $url=filter_var($contentUrl, FILTER_VALIDATE_URL);
        if (!$url) {
            // Ce n'est pas une url... code service ?
            $service = $this->directory->getService($contentUrl);

            if ($service === null) {
                return $this->askInput($request, VdtHelper::writeLine0($this->page->message(AccMessage::UnknownService)));
            }

            $url = $service->url;
        }

        return Response::connectTo($url, VdtHelper::writeLine0($this->page->message(AccMessage::Connecting)));
    }

    // Sends vdt, then reads a service code or URL, the field showing what was typed
    private function askInput(Request $request, Vdt $vdt = new Vdt()): Response {
        return Response::readInput($vdt, $this->page->inputCommand($request->content()));
    }
}
