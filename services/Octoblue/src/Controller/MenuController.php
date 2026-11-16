<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page;
use MiniPaviService\Vdt\VdtHelper;

/**
 * Menu screen: a static page listing numbered choices, and an input where the user types
 * one of them, then Envoi. Sommaire goes back to the parent menu, if any.
 */
final class MenuController implements Controller {

    /**
     * @param array<string, string> $choices route to open for each choice the user can type
     * @param ?string $parent route of the Sommaire key, null for the home menu
     */
    public function __construct(
        private MiniPaviClient $client,
        private Page $page,
        private array $choices,
        private ?string $parent = null,
    ) {
    }

    public function run(Request $request): Response {
        switch ($request->state()) {
            case self::STATE_INIT:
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

    private function display(): Response {
        $vdt = PRO_MIN.PRO_LOCALECHO_OFF.PRO_ROULEAU_OFF.$this->page->display();

        return $this->initInput($vdt);
    }

    private function initInput(?string $vdt = null): Response {
        return new RunCommand(
            self::STATE_READ_INPUT,
            [],
            $vdt ?? '',
            $this->page->readInput()
        );
    }

    private function readInput(): Response {

        if ($this->client->fctn() == MiniPaviClient::KEY_REFRESH) {
            return $this->display();
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_SUMMARY) {
            if ($this->parent === null) {
                return $this->display();
            }
            return new ChangePage(self::STATE_INIT, [], $this->parent);
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_SEND) {
            $choice = trim($this->client->contentAsString());

            if ($choice === '') {
                return $this->initInput(VdtHelper::writeLine0('Tapez un numéro puis Envoi'));
            }

            if (!isset($this->choices[$choice])) {
                return $this->initInput(VdtHelper::writeLine0('Choix inconnu'));
            }

            return new ChangePage(self::STATE_INIT, [], $this->choices[$choice]);
        }

        return $this->initInput();
    }
}
