<?php

namespace MiniPaviService\Page\Display;

/**
 * Content of a screen, as a list of elements drawn in order, convertible to Videotex.
 * Its elements are those of the page XML format (config/pages/index.xml, read by PageXmlParser).
 */
final readonly class Display {

	/** @var Element[] */
	public array $elements;

	public function __construct(Element ...$elements) {
		$this->elements = $elements;
	}

	/*****************
	*** Videotex content drawing the elements, without clearing the screen first
	******************/

	public function toVdt(): string {
		return implode('',array_map(fn(Element $element) => $element->getContent(),$this->elements));
	}
}
