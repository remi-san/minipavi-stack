<?php

namespace MiniPaviService\Directory;

/**
 * Service reachable from the home page by typing its code (<service> in config/services.xml)
 */
final readonly class ExternalService {

	public string $code;

	/*****************
	*** code: what the user types, stored in upper case (codes are case-insensitive)
	*** infos: description shown in the directory
	******************/

	public function __construct(
		string $code,
		public string $url,
		public string $infos = '',
	) {
		$this->code = strtoupper(trim($code));
		if (strlen($this->code) < 2)
			throw new \InvalidArgumentException("Service code \"$code\" must be at least 2 characters");
		if (filter_var($url,FILTER_VALIDATE_URL) === false)
			throw new \InvalidArgumentException("Service $this->code: \"$url\" is not a URL");
	}
}
