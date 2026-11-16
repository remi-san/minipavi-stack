<?php

namespace Octoblue\Article;

/**
 * Part of an article: an optional title, and paragraphs (fields of a <field name="..."> are
 * paragraphs starting with "name : ")
 */
final readonly class Section {

    /**
     * @param string[] $paragraphs
     */
    public function __construct(
        public string $title,
        public array $paragraphs,
    ) {
    }
}
