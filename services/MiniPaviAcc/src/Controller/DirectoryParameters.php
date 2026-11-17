<?php

namespace MiniPaviAcc\Controller;

use MiniPaviService\Controller\Parameters;
use MiniPaviService\Controller\Values;

/**
 * What the directory screen keeps in the context: the page shown (from 0)
 */
final readonly class DirectoryParameters implements Parameters {

    public function __construct(
        public int $page = 0,
    ) {
    }

    // A page index missing or invalid (e.g. negative) starts at the first page
    public static function fromValues(Values $values): static {
        return new self(max(0, $values->int('page')));
    }

    public function toArray(): array {
        return ['page' => $this->page];
    }
}
