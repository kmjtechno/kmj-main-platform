<?php

declare(strict_types=1);

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMNode;

final class JmapSafeHtmlSanitizer
{
    private const MAX_BYTES = 131072;

    private const MAX_DATA_IMAGE_BYTES = 65536;

    /** @var list<string> */
    private const DROP_ELEMENTS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'select', 'textarea', 'link',
        'meta', 'base', 'svg', 'math', 'noscript', 'template', 'head',
        'title', 'audio', 'video', 'source', 'track', 'canvas',
        'picture', 'map', 'area',
    ];

    /** @var list<string> */
    private const ALLOWED_ELEMENTS = [
        'a', 'abbr', 'address', 'article', 'b', 'blockquote', 'br', 'caption',
        'center', 'cite', 'code', 'col', 'colgroup', 'dd', 'del', 'details',
        'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'font', 'footer',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'ins', 'kbd',
        'li', 'main', 'mark', 'nav', 'ol', 'p', 'pre', 'q', 's', 'section',
        'small', 'span', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody',
        'td', 'tfoot', 'th', 'thead', 'time', 'tr', 'u', 'ul',
    ];

    /** @var list<string> */
    private const ALLOWED_STYLE_PROPERTIES = [
        'color', 'background', 'background-color', 'font-family', 'font-size',
        'font-weight', 'font-style', 'line-height', 'letter-spacing',
        'text-align', 'text-decoration', 'text-transform',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'border-radius', 'border-collapse', 'border-spacing',
        'width', 'max-width', 'min-width', 'height', 'max-height',
        'display', 'vertical-align', 'white-space', 'word-break',
        'overflow-wrap', 'table-layout',
    ];

    /** @var list<string> */
    private const ALLOWED_DISPLAY_VALUES = [
        'block', 'inline', 'inline-block', 'table', 'table-row', 'table-cell',
        'flex', 'none',
    ];

    public function sanitize(string $rawHtml, bool $allowRemoteImages = false): ?string
    {
        $trimmed = trim($rawHtml);
        if ($trimmed === '' || strlen($trimmed) > self::MAX_BYTES) {
            return null;
        }
        if (preg_match('//u', $trimmed) !== 1) {
            return null;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML(
            '<?xml encoding="UTF-8"><div>'.$trimmed.'</div>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $loaded) {
            return null;
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body instanceof DOMNode) {
            return null;
        }

        $this->cleanNode($body, $allowRemoteImages);
        $html = '';
        foreach ($body->childNodes as $child) {
            $chunk = $doc->saveHTML($child);
            if (is_string($chunk)) {
                $html .= $chunk;
            }
        }
        $html = trim($html);
        if ($html === '' || strlen($html) > self::MAX_BYTES) {
            return null;
        }

        return $html;
    }

    private function cleanNode(DOMNode $node, bool $allowRemoteImages = false): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if ($tag === 'img') {
                if (! $allowRemoteImages) {
                    $node->removeChild($child);

                    continue;
                }
                if (! $this->cleanImageElement($child)) {
                    $node->removeChild($child);
                }

                continue;
            }
            if (in_array($tag, self::DROP_ELEMENTS, true)) {
                $node->removeChild($child);

                continue;
            }

            $this->cleanNode($child, $allowRemoteImages);

            if (! in_array($tag, self::ALLOWED_ELEMENTS, true)) {
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            $this->cleanAttributes($child, $tag);
        }
    }

    private function cleanAttributes(DOMElement $el, string $tag): void
    {
        $keep = [];
        if ($tag === 'a') {
            $href = trim($el->getAttribute('href'));
            if ($href !== ''
                && preg_match('/\A(?:https?:\/\/|mailto:)/i', $href) === 1
                && preg_match('/[\x00-\x1F\x7F]/', $href) !== 1) {
                $keep['href'] = $href;
                $keep['target'] = '_blank';
                $keep['rel'] = 'noopener noreferrer';
            }
        }
        if (in_array($tag, ['table', 'td', 'th', 'tr', 'col', 'colgroup'], true)) {
            foreach (['colspan', 'rowspan', 'cellpadding', 'cellspacing', 'border'] as $numAttr) {
                $val = trim($el->getAttribute($numAttr));
                if ($val !== '' && preg_match('/\A[0-9]{1,3}\z/', $val) === 1) {
                    $keep[$numAttr] = $val;
                }
            }
            foreach (['width', 'height'] as $dimAttr) {
                $val = trim($el->getAttribute($dimAttr));
                if ($val !== '' && preg_match('/\A[0-9]{1,4}(?:%|px)?\z/i', $val) === 1) {
                    $keep[$dimAttr] = $val;
                }
            }
            $align = strtolower(trim($el->getAttribute('align')));
            if (in_array($align, ['left', 'center', 'right', 'justify'], true)) {
                $keep['align'] = $align;
            }
            $valign = strtolower(trim($el->getAttribute('valign')));
            if (in_array($valign, ['top', 'middle', 'bottom'], true)) {
                $keep['valign'] = $valign;
            }
            $bgcolor = trim($el->getAttribute('bgcolor'));
            if ($bgcolor !== '' && preg_match('/\A#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})\z/', $bgcolor) === 1) {
                $keep['bgcolor'] = $bgcolor;
            }
        }
        if (in_array($tag, ['div', 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $dir = strtolower(trim($el->getAttribute('dir')));
            if (in_array($dir, ['ltr', 'rtl', 'auto'], true)) {
                $keep['dir'] = $dir;
            }
        }
        $safeStyle = $this->sanitizeStyle($el->getAttribute('style'));
        if ($safeStyle !== null) {
            $keep['style'] = $safeStyle;
        }

        while ($el->attributes->length > 0) {
            $attr = $el->attributes->item(0);
            if ($attr !== null) {
                $el->removeAttributeNode($attr);
            }
        }
        foreach ($keep as $k => $v) {
            $el->setAttribute($k, $v);
        }
    }

    private function cleanImageElement(DOMElement $el): bool
    {
        $src = trim($el->getAttribute('src'));
        if ($src === '' || preg_match('/[\x00-\x1F\x7F\s]/', $src) === 1) {
            return false;
        }

        $isHttps = strlen($src) <= 2048 && preg_match('/\Ahttps:\/\//i', $src) === 1;
        $isSafeDataImage = strlen($src) <= self::MAX_DATA_IMAGE_BYTES
            && preg_match('/\Adata:image\/(?:png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+\/=]+\z/i', $src) === 1;

        if (! $isHttps && ! $isSafeDataImage) {
            return false;
        }

        $keep = [
            'src' => $src,
            'loading' => 'lazy',
            'referrerpolicy' => 'no-referrer',
        ];
        foreach (['alt', 'title'] as $textAttr) {
            $val = trim($el->getAttribute($textAttr));
            if ($val !== '' && preg_match('/[\x00-\x1F\x7F]/', $val) !== 1) {
                $keep[$textAttr] = mb_substr($val, 0, 200, 'UTF-8');
            }
        }
        foreach (['width', 'height'] as $dimAttr) {
            $val = trim($el->getAttribute($dimAttr));
            if ($val !== '' && preg_match('/\A[0-9]{1,4}(?:%|px)?\z/i', $val) === 1) {
                $keep[$dimAttr] = $val;
            }
        }
        $safeStyle = $this->sanitizeStyle($el->getAttribute('style'));
        if ($safeStyle !== null) {
            $keep['style'] = $safeStyle;
        }

        while ($el->attributes->length > 0) {
            $attr = $el->attributes->item(0);
            if ($attr !== null) {
                $el->removeAttributeNode($attr);
            }
        }
        foreach ($keep as $k => $v) {
            $el->setAttribute($k, $v);
        }

        return true;
    }

    private function sanitizeStyle(string $rawStyle): ?string
    {
        $trimmed = trim($rawStyle);
        if ($trimmed === '' || strlen($trimmed) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return null;
        }

        $safe = [];
        foreach (explode(';', $trimmed) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $prop = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            if ($prop === '' || $val === '' || ! in_array($prop, self::ALLOWED_STYLE_PROPERTIES, true)) {
                continue;
            }
            if (preg_match('/url\s*\(|expression\s*\(|javascript:|@import|behavior\s*:|-moz-binding|\\\\/i', $val) === 1) {
                continue;
            }
            if ($prop === 'display' && ! in_array(strtolower($val), self::ALLOWED_DISPLAY_VALUES, true)) {
                continue;
            }
            if (preg_match('/\A[A-Za-z0-9#%.,()\/"\'\s+_-]{1,200}\z/', $val) !== 1) {
                continue;
            }
            $safe[] = $prop.': '.$val;
        }

        return $safe === [] ? null : implode('; ', $safe);
    }
}
