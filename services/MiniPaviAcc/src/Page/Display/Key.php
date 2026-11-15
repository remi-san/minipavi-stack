<?php

namespace MiniPaviService\Page\Display;

use MiniPavi\MiniPaviCli;

/**
 * Function key badge, e.g. " Envoi " in reverse video (<key> in config/pages/index.xml)
 */
final readonly class Key implements Element {

	public function __construct(
		public string $label,
		public int $row,
		public int $col = 1,
		public Color $color = Color::Green,
		public ?Color $bg = null,
	) {
		Position::check($row,$col);
	}

	/*****************
	*** bg: background around the badge, e.g. to draw it on a colored bar; it applies
	*** from the badge's first character, a space
	******************/

	public function getContent(): string {
		return MiniPaviCli::setPos($this->col,$this->row).($this->bg?->background() ?? '').self::badge($this->label,$this->color);
	}

	/*****************
	*** Badge of a key, at the cursor position (also used by EndKey)
	******************/

	public static function badge(string $label, Color $color): string {
		return VDT_TXTWHITE.VDT_STARTUNDERLINE.' '.$color->text().VDT_FDINV.MiniPaviCli::toG2(' '.$label.' ').VDT_TXTWHITE.VDT_FDNORM.VDT_STOPUNDERLINE.' ';
	}
}
