<?php

namespace MiniPaviService\Page\Display;

/**
 * Character sizes, named as in config/pages/index.xml (size="double-height")
 */
enum Size: string {
	case Normal = 'normal';
	case DoubleHeight = 'double-height';
	case DoubleWidth = 'double-width';
	case Double = 'double';

	/*****************
	*** Videotex attribute for this size
	******************/

	public function vdt(): string {
		return match ($this) {
			self::Normal => VDT_SZNORM,
			self::DoubleHeight => VDT_SZDBLH,
			self::DoubleWidth => VDT_SZDBLW,
			self::Double => VDT_SZDBLHW,
		};
	}
}
