<?php

namespace MiniPaviService\Controller\Response;

use MiniPaviService\Controller\Response;

class DisplayPage implements Response {
    public function __construct(public string $vdt) {
    }

    public function getVdt(): ?string {
        return $this->vdt;
    }

    public function execute(array $context, string $vdt): array {
        return $context;
    }

    public function interrupts(): bool {
        return false;
    }
}
