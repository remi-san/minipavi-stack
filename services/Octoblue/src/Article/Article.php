<?php

namespace Octoblue\Article;

/**
 * Text screen of the service (config/articles/*.xml): a title, an optional subtitle, and
 * sections of paragraphs, fields and images, laid out in pages by Layout
 */
final readonly class Article {

    /**
     * @param Section[] $sections
     * @param string $parent route that the Sommaire key goes back to
     */
    public function __construct(
        public string $title,
        public string $subtitle,
        public string $parent,
        public array $sections,
    ) {
    }
}
