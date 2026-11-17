<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller\AbstractController;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Core\FunctionKey;
use MiniPaviService\Page;
use Octoblue\Article\{Article, Layout};
use MiniPaviService\Vdt\Protocol;
use MiniPaviService\Vdt\VdtHelper;

/**
 * Text screen: an article, shown one page at a time in the template config/pages/article.xml.
 * Suite (or Envoi) and Retour change page, Sommaire goes back to the article's parent.
 *
 * @extends AbstractController<ArticleParameters>
 */
final class ArticleController extends AbstractController {

    public function parametersType(): string {
        return ArticleParameters::class;
    }

    // Text area of config/pages/article.xml: from column 2, rows 6 to 21
    public const COL = 2;
    public const WIDTH = 38;
    public const LINES_PER_PAGE = 16;

    /** @var array<int, array{lines: array, images: array}> pages laid out by Layout */
    private array $pages;

    public function __construct(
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
        $pageIndex = self::getPageIndex($request);

        if ($request->functionKey() === FunctionKey::Refresh) {
            return $this->display($request, $pageIndex);
        }

        if ($request->functionKey() === FunctionKey::Summary) {
            return Response::goTo($this->article->parent);
        }

        if ($request->functionKey() === FunctionKey::Next || $request->functionKey() === FunctionKey::Send) {
            if ($pageIndex+1 < count($this->pages)) {
                return $this->display($request, $pageIndex+1);
            }

            return $this->askInput($pageIndex, VdtHelper::writeLine0('Dernière page'));
        }

        if ($request->functionKey() === FunctionKey::Previous) {
            if ($pageIndex > 0) {
                return $this->display($request, $pageIndex-1);
            }

            return $this->askInput($pageIndex, VdtHelper::writeLine0('Première page'));
        }

        return $this->askInput($pageIndex);
    }

    private function display(Request $request, int $pageIndex): Response {
        $vdt = Protocol::KEYBOARD_LOWERCASE.Protocol::LOCAL_ECHO_OFF.Protocol::SCROLL_OFF.$this->page->display($request->terminal(), $this->pageData($pageIndex));

        return $this->askInput($pageIndex, $vdt);
    }

    // Sends vdt, then reads the next key, staying on the page
    private function askInput(int $pageIndex, string $vdt = ''): Response {
        return Response::readInput($vdt, $this->page->inputCommand(), parameters: new ArticleParameters($pageIndex));
    }

    private static function getPageIndex(Request $request): int {
        return $request->parameters()->page;
    }
}
