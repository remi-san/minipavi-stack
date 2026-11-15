<?php

namespace MiniPaviService\Page\Display;

/**
 * Something drawn on the screen by a Display. The screen is 40 columns x 24 rows,
 * row 0 being the status line.
 */
interface Element {

	/*****************
	*** Videotex content drawing the element
	******************/

	public function getContent(): string;
}
