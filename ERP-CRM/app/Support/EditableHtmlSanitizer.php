<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Làm sạch HTML người dùng sửa trực tiếp trên trang (contenteditable) trước khi lưu và hiển thị lại:
 * chỉ giữ thẻ định dạng văn bản / bảng, bỏ script, sự kiện on*, link javascript:.
 */
class EditableHtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'div', 'p', 'span', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'small', 'font',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ol', 'ul', 'li', 'img', 'hr', 'blockquote',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col',
    ];

    private const ALLOWED_ATTRIBUTES = [
        'class', 'style', 'id', 'contenteditable', 'colspan', 'rowspan', 'width', 'height', 'align', 'valign',
        'src', 'alt', 'color', 'size', 'face',
    ];

    public static function clean(string $html): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__root');
        if (!$root) {
            return '';
        }

        $xpath = new DOMXPath($doc);
        foreach (iterator_to_array($xpath->query('.//*', $root)) as $node) {
            /** @var DOMElement $node */
            if (!$node->parentNode) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math'], true)) {
                    $node->parentNode->removeChild($node);
                } else {
                    // Thẻ lạ: giữ chữ bên trong
                    while ($node->firstChild) {
                        $node->parentNode->insertBefore($node->firstChild, $node);
                    }
                    $node->parentNode->removeChild($node);
                }
                continue;
            }

            foreach (iterator_to_array($node->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                $value = trim($attr->nodeValue);
                $keep = in_array($name, self::ALLOWED_ATTRIBUTES, true);
                if ($keep && $name === 'src' && !preg_match('#^(https?:)?//|^/|^data:image/(png|jpe?g|gif|webp);#i', $value)) {
                    $keep = false;
                }
                if ($keep && $name === 'style' && preg_match('/expression\s*\(|url\s*\(|javascript:|behavior\s*:/i', $value)) {
                    $keep = false;
                }
                if (!$keep) {
                    $node->removeAttribute($attr->nodeName);
                }
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
