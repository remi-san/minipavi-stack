<?php

namespace MiniPaviService\Controller\Response;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Controller\Response;

class RunExternalService implements Response {

    // Call mode: the gateway connects to the service right away, and the user comes back with Cnx/Fin
    public const CALL_MODE_CONNECT = 'yes-cnx';
    public function __construct(
        public string $vdt,
        public string $url,
        public string $callMode
    ) {}

    public function getVdt(): ?string {
        return $this->vdt;
    }

    public function execute(array $context, string $vdt): array {

        $context['url']=$this->url;
        MiniPaviCli::send($vdt,$this->url,serialize($context),true,null,$this->callMode);

        return $context;
    }

    public function interrupts(): bool {
        return true;
    }
}
