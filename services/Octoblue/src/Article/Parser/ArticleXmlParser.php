<?php

namespace Octoblue\Article\Parser;

use MiniPaviService\Page\Display\Color;
use MiniPaviService\Vdt\Screen\{Cell, Screen};
use MiniPaviService\Vdt\Vdt;
use Octoblue\Article\{Article, ArticleImage, Section};

/**
 * Reads an article file (format documented in config/articles/about.xml) into an Article.
 * Anything unknown or invalid throws an ArticleXmlException giving the file and line.
 */
final class ArticleXmlParser {

    /**
     * imageDir: folder the <image> files are relative to, that of the template drawing
     * them (config/pages/); maxWidth, maxHeight: size of the text area
     */
    public function __construct(
        private string $imageDir,
        private int $maxWidth,
        private int $maxHeight,
    ) {
    }

    public function parseFile(string $file): Article {
        $xml = @file_get_contents($file);
        if ($xml === false)
            throw new ArticleXmlException("$file: file not found");
        return $this->parse($xml, basename($file));
    }

    public function parse(string $xml, string $name = 'article'): Article {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $root = simplexml_load_string($xml, null, LIBXML_NOCDATA);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($root === false) {
            $error = $errors[0] ?? null;
            throw new ArticleXmlException($error ? "$name line $error->line: ".trim($error->message) : "$name: invalid XML");
        }
        if ($root->getName() != 'article')
            throw new ArticleXmlException("$name: root element must be <article>, not <".$root->getName().'>');
        foreach (['title', 'parent'] as $attribute)
            if (trim((string)$root[$attribute]) === '')
                throw new ArticleXmlException("$name: <article>: $attribute is missing");

        $sections = [];
        foreach ($root->children() as $element) {
            $at = "$name line ".dom_import_simplexml($element)->getLineNo();
            if ($element->getName() != 'section')
                throw new ArticleXmlException("$at: unknown element <".$element->getName().'> (<section>)');
            $sections[] = $this->section($element, $name);
        }

        return new Article(
            self::text((string)$root['title']),
            self::text((string)$root['subtitle']),
            trim((string)$root['parent']),
            $sections,
        );
    }

    private function section(\SimpleXMLElement $section, string $name): Section {
        $blocks = [];
        foreach ($section->children() as $element) {
            $at = "$name line ".dom_import_simplexml($element)->getLineNo();
            $text = self::text((string)$element);
            switch ($element->getName()) {
                case 'p':
                    $blocks[] = $text;
                    break;
                case 'image':
                    $blocks[] = $this->image($text, $at);
                    break;
                case 'field':
                    $label = self::text((string)$element['name']);
                    if ($label === '')
                        throw new ArticleXmlException("$at: <field>: name is missing");
                    $blocks[] = "$label : $text";
                    break;
                default:
                    throw new ArticleXmlException("$at: unknown element <".$element->getName().'> (<p>, <field>, <image>)');
            }
        }
        return new Section(self::text((string)$section['title']), $blocks);
    }

    /**
     * Image of the file, relative to imageDir (like the <image> of pages, only in that folder
     * and its subfolders), measured from its top-left cell to its last row and column showing
     * something: blank cells (a space on a black background, as editors write to clear the
     * screen) don't count, the text next to the image can go over them
     */
    private function image(string $file, string $at): ArticleImage {
        if ($file === '' || str_starts_with($file, '/') || in_array('..', explode('/', str_replace('\\', '/', $file)), true))
            throw new ArticleXmlException("$at: <image>: \"$file\": a file of {$this->imageDir} or its subfolders");
        $path = $this->imageDir.'/'.$file;
        $vdt = is_file($path) ? file_get_contents($path) : false;
        if ($vdt === false)
            throw new ArticleXmlException("$at: <image>: Videotex file not found: $path");
        $screen = Vdt::fromString($vdt)->screen();
        $width = $height = 0;
        for ($row = 1; $row <= Screen::ROWS; $row++)
            for ($col = 1; $col <= Screen::COLS; $col++)
                if (!$this->blank($screen->cell($row, $col))) {
                    $width = max($width, $col);
                    $height = max($height, $row);
                }
        if ($width == 0)
            throw new ArticleXmlException("$at: <image>: $file draws nothing");
        if ($width > $this->maxWidth || $height > $this->maxHeight)
            throw new ArticleXmlException("$at: <image>: $file is {$width}x{$height}, larger than the text area ({$this->maxWidth}x{$this->maxHeight})");
        return new ArticleImage($file, $width, $height);
    }

    private function blank(?Cell $cell): bool {
        return $cell === null || ($cell->bytes === ' '
            && $cell->attributes->background() === Color::Black
            && !$cell->attributes->isInverse());
    }

    // Text with its spaces and line breaks collapsed, as in HTML
    private static function text(string $text): string {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
