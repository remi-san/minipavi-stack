<?php

namespace MiniPaviService\Controller\Response;

use MiniPaviService\Controller\Response;

class ChangePage implements Response {
    public function __construct(public string $page) {
    }

    public function getVdt(): ?string {
        return null;
    }

    public function execute(array $context, string $vdt): array {
        $context['route'] = $this->page;
        return $context;
    }

    public function interrupts(): bool {
        return false;
    }
}