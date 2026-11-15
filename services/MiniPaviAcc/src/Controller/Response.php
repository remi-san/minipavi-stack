<?php

namespace MiniPaviService\Controller;

interface Response {
    public function getVdt(): ?string;
    public function execute(array $context, string $vdt): array;

    public function interrupts(): bool;
}