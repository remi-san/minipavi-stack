<?php

namespace Octoblue\Article;

/**
 * Text screen of the service (config/articles/*.xml): a title, an optional subtitle, and
 * sections of paragraphs and fields, laid out in lines of the screen's width
 */
final readonly class Article {

    /**
     * @param Section[] $sections
     * @param string $parent route that the Sommaire key goes back to
     */
    public function __construct(
        public string $title,
        public string $subtitle,
        public string $parent,
        public array $sections,
    ) {
    }

    /**
     * Lines of the article, at most width characters long, split in pages of perPage lines.
     * Each line is ['text' => ..., 'heading' => bool]. Sections are separated by a blank line,
     * which is left out at the top of a page, and a heading never ends a page.
     *
     * @return array<int, array<int, array{text: string, heading: bool}>>
     */
    public function pages(int $width, int $perPage): array {
        $lines = [];
        foreach ($this->sections as $section) {
            if ($lines)
                $lines[] = ['text' => '', 'heading' => false];
            if ($section->title !== '')
                $lines[] = ['text' => $section->title, 'heading' => true];
            foreach ($section->paragraphs as $paragraph)
                foreach (self::wrap($paragraph, $width) as $text)
                    $lines[] = ['text' => $text, 'heading' => false];
        }

        $pages = [[]];
        foreach ($lines as $i => $line) {
            $page = &$pages[count($pages)-1];
            $full = count($page) == $perPage;
            // A heading on the last line of a page goes to the next page, with its text
            $orphan = $line['heading'] && count($page) == $perPage-1;
            if ($full || $orphan) {
                unset($page);
                $pages[] = [];
                $page = &$pages[count($pages)-1];
            }
            if (!$page && $line['text'] === '')
                continue;
            $page[] = $line;
            unset($page);
        }
        return $pages;
    }

    /**
     * Text cut between words into lines of at most width characters (words longer than
     * that are cut). As in French typography, a line never starts with : ; ! ? or »
     *
     * @return string[]
     */
    public static function wrap(string $text, int $width): array {
        // The space before these signs is made non-breaking, then put back in the lines
        $text = preg_replace('/\s+([:;!?»])/u', "\u{00A0}$1", trim($text));
        return array_map(fn(string $line) => str_replace("\u{00A0}", ' ', $line), self::wrapWords($text, $width));
    }

    /**
     * @return string[]
     */
    private static function wrapWords(string $text, int $width): array {
        $lines = [];
        $line = '';
        foreach (preg_split('/[ \t\r\n]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            while (mb_strlen($word) > $width) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = mb_substr($word, 0, $width);
                $word = mb_substr($word, $width);
            }
            if ($line === '')
                $line = $word;
            elseif (mb_strlen($line)+1+mb_strlen($word) <= $width)
                $line .= ' '.$word;
            else {
                $lines[] = $line;
                $line = $word;
            }
        }
        if ($line !== '')
            $lines[] = $line;
        return $lines;
    }
}
