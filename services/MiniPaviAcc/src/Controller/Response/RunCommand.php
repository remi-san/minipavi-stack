<?php

namespace MiniPaviService\Controller\Response;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Controller\Response;

class RunCommand implements Response {
    public function __construct(
        public array $cmd,
        public bool $directCall
    ) {}

    public function getVdt(): ?string {
        return null;
    }

    public function execute(array $context, string $vdt): array {
		$nextPage=$this->protocol()."://".$_SERVER['HTTP_HOST']."".$_SERVER['PHP_SELF'];
		$context['url']='';
        
        MiniPaviCli::send($vdt,$nextPage,serialize($context),true,$this->cmd,$this->directCall);

        return $context;
    }

    public function interrupts(): bool {
        return true;
    }

    private function protocol(): string {
		if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
			return 'https';
		if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
			return 'https';
		if (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off')
			return 'https';
		if (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
			return 'https';
		return 'http';
	}
}
