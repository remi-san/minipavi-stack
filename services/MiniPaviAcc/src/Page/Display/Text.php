<?php

namespace MiniPaviService\Page\Display;

use MiniPaviService\MiniPaviClient;

/**
 * Text at a position, or centered on its row (<text> in config/pages/index.xml)
 */
final readonly class Text implements Element {

	/*****************
	*** fill: paints the rest of the row (and, when centered, the start of the row) with bg
	******************/

	public function __construct(
		public string $text,
		public int $row,
		public int $col = 1,
		public bool $centered = false,
		public Color $color = Color::White,
		public ?Color $bg = null,
		public ?Size $size = null,
		public bool $fill = false,
	) {
		Position::check($row,$col);
	}

	public function getContent(MiniPaviClient $client): string {
		$attr = ($this->size?->vdt() ?? '').($this->bg?->background() ?? '').$this->color->text();
		if ($this->centered && $this->fill) {
			// Starts at column 1 and pads with spaces up to where writeCentered would
			// write: the background color only applies from a space onwards
			$pad = max(0,(int)ceil((40-mb_strlen($this->text))/2)-1);
			$vdt = $client->setPos(1,$this->row).$attr.str_repeat(' ',$pad).$client->toG2($this->text);
		} elseif ($this->centered) {
			$vdt = $client->writeCentered($this->row,$this->text,$attr);
		} else {
			$vdt = $client->setPos($this->col,$this->row).$attr.$client->toG2($this->text);
		}
		// Fills the rest of the row with the background color
		if ($this->fill)
			$vdt.= VDT_CLRLN;
		return $vdt;
	}
}
