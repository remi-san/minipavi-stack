<?php

namespace Octoblue\Article;

/**
 * Part of an article: an optional title, and blocks: paragraphs (fields of a
 * <field name="..."> are paragraphs starting with "name : ") and images
 */
final readonly class Section {

    /**
     * @param array<string|ArticleImage> $blocks
     */
    public function __construct(
        public string $title,
        public array $blocks,
    ) {
    }
}
