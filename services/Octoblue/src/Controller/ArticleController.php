<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\MiniPaviClient;
use MiniPaviService\Page;
use Octoblue\Article\{Article, Layout};
use MiniPaviService\Vdt\VdtHelper;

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
    ) {
        $this->pages = (new Layout(self::COL, self::WIDTH, self::LINES_PER_PAGE))->pages($article);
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

    public function run(Request $request): Response {
        switch ($request->state()) {
            case self::STATE_INIT:
                return $this->init();
            case self::STATE_DISPLAY:
                return $this->display(self::getPageIndex($request));
            case self::STATE_INIT_INPUT:
                return $this->initInput(self::getPageIndex($request));
            case self::STATE_READ_INPUT:
                return $this->readInput(self::getPageIndex($request));
            default:
                throw new \RuntimeException('Invalid State');
        }
    }

    private function init(): Response {
        return $this->display(0);
    }

    private function display(int $pageIndex): Response {
        $vdt = PRO_MIN.PRO_LOCALECHO_OFF.PRO_ROULEAU_OFF.$this->page->display($this->pageData($pageIndex));

        return $this->initInput($pageIndex, $vdt);
    }

    private function initInput(int $pageIndex, ?string $vdt = null): Response {
        return new RunCommand(
            self::STATE_READ_INPUT,
            self::getParameters($pageIndex),
            $vdt ?? '',
            $this->page->readInput()
        );
    }

    private function readInput(int $pageIndex): Response {

        if ($this->client->fctn() == MiniPaviClient::KEY_REFRESH) {
            return $this->display($pageIndex);
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_SUMMARY) {
            return new ChangePage(self::STATE_INIT, [], $this->article->parent);
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_NEXT || $this->client->fctn() == MiniPaviClient::KEY_SEND) {
            if ($pageIndex+1 < count($this->pages)) {
                return $this->display($pageIndex+1);
            }

            return $this->initInput($pageIndex, VdtHelper::writeLine0('Dernière page'));
        }

        if ($this->client->fctn() == MiniPaviClient::KEY_PREVIOUS) {
            if ($pageIndex > 0) {
                return $this->display($pageIndex-1);
            }

            return $this->initInput($pageIndex, VdtHelper::writeLine0('Première page'));
        }

        return $this->initInput($pageIndex);
    }

    private static function getPageIndex(Request $request): int {
        return (int)($request->parameter('page') ?? 0);
    }

    private static function getParameters(int $pageIndex): array {
        return ['page' => $pageIndex];
    }
}
