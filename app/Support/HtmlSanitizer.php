<?php

namespace App\Support;

/**
 * Small allow-list sanitizer for admin-authored rich text (tutorials).
 * It removes scripts, embedded frames, event handlers and javascript/data URLs.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'ul', 'ol', 'li',
        'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'img', 'blockquote',
        'code', 'pre', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'span', 'div', 'hr',
    ];

    private const ALLOWED_ATTRS = [
        'href', 'src', 'alt', 'title', 'class', 'target', 'rel', 'colspan', 'rowspan',
    ];

    private const DROP_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button',
        'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math',
    ];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }

        if (! class_exists(\DOMDocument::class)) {
            return strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li><a><h1><h2><h3><h4><h5><h6><img><blockquote><code><pre><table><thead><tbody><tr><th><td><span><div><hr>');
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="sanitize-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('sanitize-root');
        if (! $root) {
            return '';
        }

        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function walk(\DOMNode $node): void
    {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $child = $node->childNodes->item($i);
            if (! $child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_TAGS, true)) {
                $node->removeChild($child);
                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            for ($j = $child->attributes->length - 1; $j >= 0; $j--) {
                $attribute = $child->attributes->item($j);
                $name = strtolower($attribute->nodeName);
                if (! in_array($name, self::ALLOWED_ATTRS, true)) {
                    $child->removeAttribute($attribute->nodeName);
                    continue;
                }
                if (in_array($name, ['href', 'src'], true)
                    && preg_match('/^\s*(javascript|vbscript|data:text)/i', (string) $attribute->nodeValue)) {
                    $child->removeAttribute($attribute->nodeName);
                }
            }

            if ($tag === 'a') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }

            self::walk($child);
        }
    }
}
