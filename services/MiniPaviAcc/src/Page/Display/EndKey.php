<?php

namespace MiniPaviService\Page\Display;

use MiniPavi\MiniPaviCli;

/**
 * "Connexion/fin" hint, telling how to come back to this screen (<endkey> in
 * config/pages/index.xml). ESP32/Minimit adapters need "[Maj] +" before the key:
 * shown on row 23 for them, on row 24 otherwise.
 */
final readonly class EndKey implements Element {

	public function __construct(
		public ?int $row = null,
		public Color $color = Color::Green,
	) {
		if ($row !== null)
			Position::check($row,1);
	}

	// The kind of client is known from the current request to the service
	public function getContent(): string {
		if (MiniPaviCli::$versionMinitel != '???' && MiniPaviCli::$typeSocket == 'websocket')
			return MiniPaviCli::setPos(9,$this->row ?? 23).VDT_TXTWHITE.'[Maj] +'.Key::badge('Connexion/fin',$this->color);
		return MiniPaviCli::setPos(12,$this->row ?? 24).Key::badge('Connexion/fin',$this->color);
	}
}
