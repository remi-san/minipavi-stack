<?php

namespace Octoblue\Article;

/**
 * Lays an article out in pages of the text area of config/pages/article.xml. An image starts
 * on the row after the text before it, and the text after it goes on its right, in a narrower
 * column, then under it. Each page is:
 *
 *   lines   one per row from the top of the text area: text, heading (true for section
 *           titles) and col (column of the screen where the line starts)
 *   images  file and row (from 0, the top of the text area), drawn at the first column
 */
final class Layout {

    // Columns between an image and the text on its right
    private const GAP = 1;
    // Narrowest column of text on the right of an image: narrower, the text goes under it
    private const MIN_WIDTH = 12;

    private array $pages = [];
    private array $lines = [];
    private array $images = [];
    // Rows of the page that have an image on their left (until floatBottom), and the
    // columns it takes, gap included
    private int $floatBottom = 0;
    private int $floatWidth = 0;

    /**
     * col: first column of the text area, width: its columns, rows: its rows
     */
    public function __construct(
        private int $col,
        private int $width,
        private int $rows,
    ) {
    }

    /**
     * @return array<int, array{lines: array, images: array}>
     */
    public function pages(Article $article): array {
        foreach ($article->sections as $i => $section) {
            if ($i > 0)
                $this->blank();
            if ($section->title !== '')
                $this->heading($section->title);
            foreach ($section->blocks as $block) {
                if ($block instanceof ArticleImage)
                    $this->image($block);
                else
                    $this->paragraph($block);
            }
        }
        $this->newPage();
        return $this->pages;
    }

    // Blank line between sections, left out at the top of a page
    private function blank(): void {
        if ($this->lines && count($this->lines) < $this->rows)
            $this->line('', false);
    }

    // A heading never ends a page: on the last row, it goes to the next page, with its text
    private function heading(string $title): void {
        if (count($this->lines) >= $this->rows-1)
            $this->newPage();
        $this->paragraph($title, true);
    }

    private function image(ArticleImage $image): void {
        // On the row after the text before it, and under the image before it, if any
        while (count($this->lines) < $this->floatBottom)
            $this->line('', false);
        if (count($this->lines)+$image->height > $this->rows)
            $this->newPage();

        $row = count($this->lines);
        $this->images[] = ['file' => $image->file, 'row' => $row];
        $this->floatBottom = $row+$image->height;
        $this->floatWidth = $image->width+self::GAP;
        // Too little room on its right: the text goes under it
        if ($this->width-$this->floatWidth < self::MIN_WIDTH)
            while (count($this->lines) < $this->floatBottom)
                $this->line('', false);
    }

    /**
     * Paragraph (or heading) cut between words into lines as wide as the room on their row
     * (words longer than that are cut). As in French typography, a line never starts with
     * : ; ! ? or »
     */
    private function paragraph(string $text, bool $heading = false): void {
        // The space before these signs is made non-breaking, then put back in the lines
        $text = preg_replace('/\s+([:;!?»])/u', "\u{00A0}$1", trim($text));
        $line = '';
        foreach (preg_split('/[ \t\r\n]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            while (mb_strlen($word) > $this->roomOnNextLine()) {
                if ($line !== '') {
                    $this->textLine($line, $heading);
                    $line = '';
                }
                $width = $this->roomOnNextLine();
                $this->textLine(mb_substr($word, 0, $width), $heading);
                $word = mb_substr($word, $width);
            }
            if ($line === '')
                $line = $word;
            elseif (mb_strlen($line)+1+mb_strlen($word) <= $this->roomOnNextLine())
                $line .= ' '.$word;
            else {
                $this->textLine($line, $heading);
                $line = $word;
            }
        }
        if ($line !== '')
            $this->textLine($line, $heading);
    }

    private function textLine(string $text, bool $heading): void {
        $this->line(str_replace("\u{00A0}", ' ', $text), $heading);
    }

    // Columns of text on the row the next line goes to (on a new page when this one is full)
    private function roomOnNextLine(): int {
        $full = count($this->lines) == $this->rows;
        return !$full && count($this->lines) < $this->floatBottom ? $this->width-$this->floatWidth : $this->width;
    }

    private function line(string $text, bool $heading): void {
        if (count($this->lines) == $this->rows)
            $this->newPage();
        $row = count($this->lines);
        $beside = $row < $this->floatBottom;
        $this->lines[] = [
            'text' => $text,
            'heading' => $heading,
            'col' => $this->col+($beside ? $this->floatWidth : 0),
        ];
    }

    private function newPage(): void {
        if ($this->lines || $this->images)
            $this->pages[] = ['lines' => $this->lines, 'images' => $this->images];
        $this->lines = [];
        $this->images = [];
        $this->floatBottom = 0;
        $this->floatWidth = 0;
    }
}
