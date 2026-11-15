<?php

namespace MiniPaviService\Directory\Parser;

use MiniPaviService\Directory\{ExternalService, ServiceList};

/**
 * Reads a services XML file (root element <services>, format of config/services.xml)
 * into a ServiceList. Unlike upstream's getConfig(), which skips what it cannot use,
 * anything unknown or invalid throws a ServicesXmlException giving the file and line.
 */
final class ServicesXmlParser {

	/*****************
	*** Services from a file
	******************/

	public function parseFile(string $file): ServiceList {
		$xml = @file_get_contents($file);
		if ($xml === false)
			throw new ServicesXmlException("$file: file not found");
		return $this->parse($xml,basename($file));
	}

	/*****************
	*** Services from XML content
	*** name: shown in error messages
	******************/

	public function parse(string $xml, string $name = 'services'): ServiceList {
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$root = simplexml_load_string($xml,null,LIBXML_NOCDATA);
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($root === false) {
			$error = $errors[0] ?? null;
			throw new ServicesXmlException($error ? "$name line $error->line: ".trim($error->message) : "$name: invalid XML");
		}
		if ($root->getName() != 'services')
			throw new ServicesXmlException("$name: root element must be <services>, not <".$root->getName().'>');

		$services = array();
		foreach ($root->children() as $tag=>$elem) {
			$at = $name.' line '.dom_import_simplexml($elem)->getLineNo();
			if ($tag != 'service')
				throw new ServicesXmlException("$at: <$tag>: unknown element");
			try {
				foreach ($elem->children() as $childTag=>$child)
					if ($childTag != 'url' && $childTag != 'infos')
						throw new \InvalidArgumentException("<$childTag>: unknown element");
				if (!isset($elem->url))
					throw new \InvalidArgumentException('<url> is missing');
				$services[] = new ExternalService((string)$elem['code'],trim((string)$elem->url),trim((string)$elem->infos));
			} catch (\InvalidArgumentException $e) {
				throw new ServicesXmlException("$at: <service>: ".$e->getMessage(),0,$e);
			}
		}

		try {
			return new ServiceList(...$services);
		} catch (\InvalidArgumentException $e) {
			throw new ServicesXmlException("$name: ".$e->getMessage(),0,$e);
		}
	}
}
