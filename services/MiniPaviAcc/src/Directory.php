<?php

namespace MiniPaviService;

use MiniPaviService\Directory\ExternalService;
use MiniPaviService\Directory\ServiceList;

class Directory {
    public function __construct(
        private ServiceList $externalServices,
    ){}

    public function getService(string $name): ?ExternalService {
        return $this->externalServices->find($name);
    }

    public function count(): int {
        return \count($this->externalServices);
    }

    /**
     * @return ExternalService[] at most length services, from position offset (from 0)
     */
    public function getServices(int $offset, int $length): array {
        return \array_slice(iterator_to_array($this->externalServices), $offset, $length);
    }
}