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
}