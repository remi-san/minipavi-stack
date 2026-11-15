<?php

namespace MiniPaviService\Page;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Page;
use MiniPaviService\Page\Display\Display;
use MiniPaviService\Page\Template\{Node, Scope, TemplateException};

/**
 * Page whose content depends on data: like a StaticPage, with {{placeholders}} and
 * instructions (<foreach>, <if>) filled in from the data given to display()
 */
final readonly class TemplatePage implements Page {

	/*****************
	*** nodes: Node[], drawn in order
	******************/

	public function __construct(
		private array $nodes,
		private ?Input $input = null,
	) {
	}

	/*****************
	*** Clears the screen, then draws the template filled in with data
	*** data: variables of the template, name => value
	*** Throws TemplateException if the data does not fit the template
	******************/

	public function display(array $data = array()): string {
		return MiniPaviCli::clearScreen().VDT_CUROFF.$this->toDisplay($data)->toVdt();
	}

	public function readInput(array $prefill = array()): ?array {
		return $this->input?->toCommand($prefill);
	}

	/*****************
	*** Display of the template filled in with data
	******************/

	public function toDisplay(array $data = array()): Display {
		$scope = new Scope($data);
		$elements = array();
		foreach ($this->nodes as $node)
			array_push($elements,...$node->elements($scope));
		return new Display(...$elements);
	}
}
