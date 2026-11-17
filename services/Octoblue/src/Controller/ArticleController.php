<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller\PaginatedController;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Core\FunctionKey;
use MiniPaviService\Page;
use Octoblue\Article\{Article, Layout};

/**
 * Text screen: an article, shown one page at a time in the template config/pages/article.xml.
 * Suite (or Envoi) and Retour change page, Sommaire goes back to the article's parent.
 */
final class ArticleController extends PaginatedController {

    // Text area of config/pages/article.xml: from column 2, rows 6 to 21
    public const COL = 2;
    public const WIDTH = 38;
    public const LINES_PER_PAGE = 16;

    /** @var array<int, array{lines: array, images: array}> pages laid out by Layout */
    private array $pages;

    public function __construct(
        Page $page,
        private Article $article,
    ) {
        parent::__construct($page);
        $this->pages = (new Layout(self::COL, self::WIDTH, self::LINES_PER_PAGE))->pages($article);
    }

    protected function pageCount(): int {
        return count($this->pages);
    }

    /**
     * Data of the template config/pages/article.xml showing the page pageIndex (from 0):
     * {{title}}, {{subtitle}}, {{lines}} (each with text, heading and col) and {{images}} (each
     * with file and row), besides {{page}} and {{pageCount}}
     */
    protected function pageData(int $page): array {
        return [
            'title' => $this->article->title,
            'subtitle' => $this->article->subtitle,
            'lines' => $this->pages[$page]['lines'] ?? [],
            'images' => $this->pages[$page]['images'] ?? [],
        ];
    }

    protected function onOtherKey(Request $request, int $page): Response {
        return match ($request->functionKey()) {
            FunctionKey::Summary => Response::goTo($this->article->parent),
            FunctionKey::Send => $this->turn($request, 1),
            default => $this->stay($page),
        };
    }
}
