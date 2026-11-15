<?php

namespace MiniPaviService;

/**
 * A screen of the service: what it shows on the Minitel, and how it reads what
 * the user types on it.
 */
interface Page {

	/*****************
	*** Videotex content to send to the Minitel to show the page
	*** data: values for the page's variables, name => value (used by templates)
	******************/

	public function display(array $data = array()): string;

	/*****************
	*** MiniPavi command reading the user's input on the page, as created by
	*** MiniPaviCli::createInputMsgCmd(), createInputTxtCmd() or createInputFormCmd(),
	*** or null if the page reads no input
	*** prefill: text already in the input, one string per line (e.g. what the user
	*** typed, when asking again)
	******************/

	public function readInput(array $prefill = array()): ?array;
}
