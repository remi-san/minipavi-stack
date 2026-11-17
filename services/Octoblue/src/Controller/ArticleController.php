<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller\Pagination\PaginatedController;
use MiniPaviService\Controller\Pagination\Paginator;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Minitel\FunctionKey;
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

    // Sommaire goes back to its parent
    public function routeTargets(): array {
        return [$this->article->parent];
    }

    // The items are the pages laid out, one per page
    protected function itemCount(): int {
        return count($this->pages);
    }

    protected function itemsPerPage(): int {
        return 1;
    }

    /**
     * Data of the template config/pages/article.xml: {{title}}, {{subtitle}}, {{lines}} (each
     * with text, heading and col) and {{images}} (each with file and row), besides the
     * paginator's ({{page}}, {{pageCount}}...)
     */
    protected function pageData(Paginator $paginator): array {
        return [
            'title' => $this->article->title,
            'subtitle' => $this->article->subtitle,
            'lines' => $this->pages[$paginator->index()]['lines'] ?? [],
            'images' => $this->pages[$paginator->index()]['images'] ?? [],
        ];
    }

    protected function onOtherKey(Request $request, Paginator $paginator): Response {
        return match ($request->functionKey()) {
            FunctionKey::Summary => Response::goTo($this->article->parent),
            FunctionKey::Send => $this->turn($request, 1),
            default => $this->stay($paginator),
        };
    }
}
