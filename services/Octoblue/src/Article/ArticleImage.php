<?php

namespace Octoblue\Article;

/**
 * Videotex picture in an article: its file, relative to config/pages/ (where the template
 * that draws it is), and the cells it takes from its top-left one
 */
final readonly class ArticleImage {

    public function __construct(
        public string $file,
        public int $width,
        public int $height,
    ) {
    }
}
