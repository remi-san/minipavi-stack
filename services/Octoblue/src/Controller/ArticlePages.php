<?php

namespace Octoblue\Controller;

use MiniPaviService\Controller\Pagination\PaginatedList;
use MiniPaviService\Controller\Pagination\Paginator;
use MiniPaviService\Controller\Pagination\ShownPage;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Minitel\FunctionKey;
use Octoblue\Article\{Article, Layout};

/**
 * Text screen: an article, laid out in pages shown one at a time by a PaginatedController, in
 * the template config/pages/article.xml. Suite (or Envoi) and Retour change page, Sommaire
 * goes back to the article's parent.
 */
final readonly class ArticlePages implements PaginatedList {

    // Text area of config/pages/article.xml: from column 2, rows 6 to 21
    public const COL = 2;
    public const WIDTH = 38;
    public const LINES_PER_PAGE = 16;

    /** @var array<int, array{lines: array, images: array}> pages laid out by Layout */
    private array $pages;

    public function __construct(
        private Article $article,
    ) {
        $this->pages = (new Layout(self::COL, self::WIDTH, self::LINES_PER_PAGE))->pages($article);
    }

    // The items are the pages laid out, one per page
    public function itemCount(): int {
        return count($this->pages);
    }

    public function itemsPerPage(): int {
        return 1;
    }

    /**
     * Data of the template config/pages/article.xml: {{title}}, {{subtitle}}, {{lines}} (each
     * with text, heading and col) and {{images}} (each with file and row), besides the
     * paginator's ({{page}}, {{pageCount}}...)
     */
    public function pageData(Paginator $paginator): array {
        return [
            'title' => $this->article->title,
            'subtitle' => $this->article->subtitle,
            'lines' => $this->pages[$paginator->index()]['lines'] ?? [],
            'images' => $this->pages[$paginator->index()]['images'] ?? [],
        ];
    }

    public function onOtherKey(Request $request, ShownPage $page): Response {
        return match ($request->functionKey()) {
            FunctionKey::Summary => Response::goTo($this->article->parent),
            FunctionKey::Send => $page->turn(1),
            default => $page->stay(),
        };
    }
}
