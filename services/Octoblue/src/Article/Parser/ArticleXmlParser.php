<?php

namespace Octoblue\Article\Parser;

use Octoblue\Article\{Article, Section};

/**
 * Reads an article file (format documented in config/articles/about.xml) into an Article.
 * Anything unknown or invalid throws an ArticleXmlException giving the file and line.
 */
final class ArticleXmlParser {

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
        $paragraphs = [];
        foreach ($section->children() as $element) {
            $at = "$name line ".dom_import_simplexml($element)->getLineNo();
            $text = self::text((string)$element);
            switch ($element->getName()) {
                case 'p':
                    $paragraphs[] = $text;
                    break;
                case 'field':
                    $label = self::text((string)$element['name']);
                    if ($label === '')
                        throw new ArticleXmlException("$at: <field>: name is missing");
                    $paragraphs[] = "$label : $text";
                    break;
                default:
                    throw new ArticleXmlException("$at: unknown element <".$element->getName().'> (<p>, <field>)');
            }
        }
        return new Section(self::text((string)$section['title']), $paragraphs);
    }

    // Text with its spaces and line breaks collapsed, as in HTML
    private static function text(string $text): string {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
