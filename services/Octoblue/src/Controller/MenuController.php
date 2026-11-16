<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page;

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
        return [];
    }

    public function run(): Response {
        switch ($this->state) {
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
        $this->state = self::STATE_READ_INPUT;

        return new RunCommand(
            $vdt ?? '',
            $this->page->readInput()
        );
    }

    private function readInput(): Response {

        if ($this->client->fctn() == self::KEY_REFRESH) {
            return $this->display();
        }

        if ($this->client->fctn() == self::KEY_SUMMARY) {
            if ($this->parent === null) {
                return $this->display();
            }
            $this->state = self::STATE_INIT;
            return new ChangePage($this->parent);
        }

        if ($this->client->fctn() == self::KEY_SEND) {
            $choice = trim($this->client->contentAsString());

            if ($choice === '') {
                return $this->initInput($this->client->writeLine0('Tapez un numéro puis Envoi'));
            }

            if (!isset($this->choices[$choice])) {
                return $this->initInput($this->client->writeLine0('Choix inconnu'));
            }

            $this->state = self::STATE_INIT;
            return new ChangePage($this->choices[$choice]);
        }

        return $this->initInput();
    }
}
