<?php

declare(strict_types=1);

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMNode;

final class JmapSafeHtmlSanitizer
{
    private const MAX_BYTES = 131072;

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
            $align = strtolower(trim($el->getAttribute('align')));
            if (in_array($align, ['left', 'center', 'right', 'justify'], true)) {
                $keep['align'] = $align;
            }
            $valign = strtolower(trim($el->getAttribute('valign')));
            if (in_array($valign, ['top', 'middle', 'bottom'], true)) {
                $keep['valign'] = $valign;
            }
        }
        if (in_array($tag, ['div', 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $dir = strtolower(trim($el->getAttribute('dir')));
            if (in_array($dir, ['ltr', 'rtl', 'auto'], true)) {
                $keep['dir'] = $dir;
            }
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
        if ($src === ''
            || strlen($src) > 2048
            || preg_match('/\Ahttps:\/\//i', $src) !== 1
            || preg_match('/[\x00-\x1F\x7F\s]/', $src) === 1) {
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
            if ($val !== '' && preg_match('/\A[0-9]{1,4}\z/', $val) === 1) {
                $keep[$dimAttr] = $val;
            }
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
}
