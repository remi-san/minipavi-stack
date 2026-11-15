<?php

namespace MiniPaviService\Controller\Response;

use MiniPaviService\Controller\Response;

class EmptyResponse implements Response {
    public function __construct() {
    }

    public function getVdt(): ?string {
        return null;
    }

    public function execute(array $context, string $vdt): array {
        return $context;
    }

    public function interrupts(): bool {
        return false;
    }
}
