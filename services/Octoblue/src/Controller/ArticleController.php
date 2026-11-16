<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page;
use Octoblue\Article\{Article, Layout};

/**
 * Text screen: an article, shown one page at a time in the template config/pages/article.xml.
 * Suite (or Envoi) and Retour change page, Sommaire goes back to the article's parent.
 */
final class ArticleController implements Controller {

    // Text area of config/pages/article.xml: from column 2, rows 6 to 21
    public const COL = 2;
    public const WIDTH = 38;
    public const LINES_PER_PAGE = 16;

    /** @var array<int, array{lines: array, images: array}> pages laid out by Layout */
    private array $pages;

    public function __construct(
        private MiniPaviClient $client,
        private Page $page,
        private Article $article,
        private int $pageIndex = 0,
        private string $state = self::STATE_INIT,
    ) {
        $this->pages = (new Layout(self::COL, self::WIDTH, self::LINES_PER_PAGE))->pages($article);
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
        return ['page' => $this->pageIndex];
    }

    /**
     * Data of the template config/pages/article.xml showing the page pageIndex (from 0):
     * {{title}}, {{subtitle}}, {{lines}} (each with text, heading and col), {{images}} (each
     * with file and row), {{page}}, {{pageCount}}
     */
    public function pageData(int $pageIndex): array {
        return [
            'title' => $this->article->title,
            'subtitle' => $this->article->subtitle,
            'lines' => $this->pages[$pageIndex]['lines'] ?? [],
            'images' => $this->pages[$pageIndex]['images'] ?? [],
            'page' => $pageIndex+1,
            'pageCount' => count($this->pages),
        ];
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
        $vdt = PRO_MIN.PRO_LOCALECHO_OFF.PRO_ROULEAU_OFF.$this->page->display($this->pageData($this->pageIndex));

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
            $this->state = self::STATE_INIT;
            return new ChangePage($this->article->parent);
        }

        if ($this->client->fctn() == self::KEY_NEXT || $this->client->fctn() == self::KEY_SEND) {
            if ($this->pageIndex+1 < count($this->pages)) {
                $this->pageIndex++;
                return $this->display();
            }

            return $this->initInput($this->client->writeLine0('Dernière page'));
        }

        if ($this->client->fctn() == self::KEY_PREVIOUS) {
            if ($this->pageIndex > 0) {
                $this->pageIndex--;
                return $this->display();
            }

            return $this->initInput($this->client->writeLine0('Première page'));
        }

        return $this->initInput();
    }
}
