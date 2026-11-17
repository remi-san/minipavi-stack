<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller\AbstractController;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Page;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\VdtHelper;
use Octoblue\OctoblueMessage;

/**
 * Menu screen: a static page listing numbered choices, and an input where the user types
 * one of them, then Envoi. Sommaire goes back to the parent menu, if any.
 *
 * @extends AbstractController<NoParameters>
 */
final class MenuController extends AbstractController {

    public function parametersType(): string {
        return NoParameters::class;
    }

    /**
     * @param array<string, string> $choices route to open for each choice the user can type
     * @param ?string $parent route of the Sommaire key, null for the home menu
     */
    public function __construct(
        private Page $page,
        private array $choices,
        private ?string $parent = null,
    ) {
    }

    // Its choices, and its parent
    public function routeTargets(): array {
        return array_values(array_unique([...array_values($this->choices), ...($this->parent === null ? [] : [$this->parent])]));
    }

    protected function onDisplay(Request $request): Response {
        $vdt = $this->page->display($request->terminal());

        return $this->askInput($vdt);
    }

    protected function onInitInput(Request $request): Response {
        return $this->askInput();
    }

    protected function onReadInput(Request $request): Response {

        if ($request->functionKey() === FunctionKey::Refresh) {
            return $this->onDisplay($request);
        }

        if ($request->functionKey() === FunctionKey::Summary) {
            if ($this->parent === null) {
                return $this->onDisplay($request);
            }
            return Response::goTo($this->parent);
        }

        if ($request->functionKey() === FunctionKey::Send) {
            $choice = trim($request->contentAsString());

            if ($choice === '') {
                return $this->askInput(VdtHelper::writeLine0($this->page->message(OctoblueMessage::ChoiceMissing)));
            }

            if (!isset($this->choices[$choice])) {
                return $this->askInput(VdtHelper::writeLine0($this->page->message(OctoblueMessage::ChoiceUnknown)));
            }

            return Response::goTo($this->choices[$choice]);
        }

        return $this->askInput();
    }

    // Sends vdt, then reads the number of a choice
    private function askInput(Vdt $vdt = new Vdt()): Response {
        return Response::readInput($vdt, $this->page->inputCommand());
    }
}
