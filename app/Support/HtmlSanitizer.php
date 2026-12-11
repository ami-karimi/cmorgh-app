<?php

namespace App\Support;

/**
 * Allow-list sanitizer for administrator-authored rich text (tutorials and
 * announcements). It removes scripts, embedded frames, event handlers and
 * unsafe URLs. Announcement content may additionally keep a small, strictly
 * validated set of inline CSS declarations so the editor's RTL formatting
 * survives without opening a CSS injection path.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'sub', 'sup', 'ul', 'ol', 'li',
        'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'img', 'blockquote',
        'code', 'pre', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'span', 'div', 'hr', 'figure', 'figcaption',
    ];

    private const ALLOWED_ATTRS = [
        'href', 'src', 'alt', 'title', 'class', 'target', 'rel', 'colspan', 'rowspan',
    ];

    private const STYLE_ATTRS = [
        'style', 'width', 'height', 'loading', 'dir',
    ];

    private const ALLOWED_STYLES = [
        'color', 'background-color', 'font-size', 'font-weight', 'font-style',
        'text-decoration', 'text-align', 'direction', 'border', 'border-color',
        'border-width', 'border-style', 'border-radius', 'padding', 'margin',
        'width', 'height', 'max-width', 'min-width', 'float', 'display',
        'vertical-align', 'line-height', 'letter-spacing',
    ];

    private const DROP_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button',
        'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math',
        'video', 'audio', 'source', 'track', 'canvas', 'noscript',
    ];

    public static function clean(?string $html, bool $allowStyles = false): string
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }

        if (! class_exists(\DOMDocument::class)) {
            return strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li><a><h1><h2><h3><h4><h5><h6><img><blockquote><code><pre><table><thead><tbody><tr><th><td><span><div><hr><figure><figcaption>');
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

        self::walk($root, $allowStyles);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(\DOMNode $node, bool $allowStyles): void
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

            $allowedAttrs = $allowStyles
                ? array_merge(self::ALLOWED_ATTRS, self::STYLE_ATTRS)
                : self::ALLOWED_ATTRS;

            for ($j = $child->attributes->length - 1; $j >= 0; $j--) {
                $attribute = $child->attributes->item($j);
                $name = strtolower($attribute->nodeName);

                if (! in_array($name, $allowedAttrs, true)) {
                    $child->removeAttribute($attribute->nodeName);
                    continue;
                }

                $value = (string) $attribute->nodeValue;

                if ($name === 'style') {
                    $style = self::sanitizeStyle($value);
                    if ($style === '') {
                        $child->removeAttribute($attribute->nodeName);
                    } else {
                        $child->setAttribute('style', $style);
                    }
                    continue;
                }

                if (in_array($name, ['width', 'height'], true) && ! preg_match('/^[0-9]{1,4}(px|%)?$/i', trim($value))) {
                    $child->removeAttribute($attribute->nodeName);
                    continue;
                }

                if ($name === 'dir' && ! in_array($value, ['rtl', 'ltr', 'auto'], true)) {
                    $child->removeAttribute($attribute->nodeName);
                    continue;
                }

                if ($name === 'loading' && ! in_array($value, ['lazy', 'eager'], true)) {
                    $child->removeAttribute($attribute->nodeName);
                    continue;
                }

                if (in_array($name, ['href', 'src'], true)) {
                    $safe = $name === 'src' ? self::sanitizeSource($value) : SafeLink::normalize($value);
                    if ($safe === null) {
                        $child->removeAttribute($attribute->nodeName);
                    } else {
                        $child->setAttribute($attribute->nodeName, $safe);
                    }
                }
            }

            if ($tag === 'a') {
                $child->setAttribute('rel', 'noopener noreferrer');
                if ($child->getAttribute('target') !== '_blank') {
                    $child->removeAttribute('target');
                }
                if (! $child->hasAttribute('href')) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
            }

            if ($tag === 'img' && ! $child->hasAttribute('src')) {
                $node->removeChild($child);
                continue;
            }

            self::walk($child, $allowStyles);
        }
    }

    private static function sanitizeSource(string $value): ?string
    {
        $value = trim($value);

        if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }

        if (preg_match('#^https?://#i', $value)) {
            return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
        }

        if (preg_match('#^/storage/[A-Za-z0-9_\-./]+$#', $value)) {
            return str_contains($value, '..') ? null : $value;
        }

        return null;
    }

    private static function sanitizeStyle(string $css): string
    {
        if ($css === '' || strlen($css) > 500) {
            return '';
        }

        $safe = [];

        foreach (explode(';', $css) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);

            if (! in_array($property, self::ALLOWED_STYLES, true) || $value === '') {
                continue;
            }

            if (preg_match('/(url\s*\(|expression\s*\(|javascript:|vbscript:|@import|behavior\s*:|<|>|\\|&#)/i', $value)) {
                continue;
            }

            if (strlen($value) > 120) {
                continue;
            }

            $safe[] = $property . ': ' . $value;
        }

        return implode('; ', $safe);
    }
}
