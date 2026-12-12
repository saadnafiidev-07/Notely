<?php
declare(strict_types=1);

function sanitize_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    $allowed = array_flip(['p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'a']);

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML(
        '<?xml encoding="utf-8" ?><div>' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();

    $root = $doc->getElementsByTagName('div')->item(0);
    if ($root === null) {
        return '';
    }
    sanitize_children($root, $allowed);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return $out;
}

function sanitize_children(DOMNode $parent, array $allowed): void
{
    foreach (iterator_to_array($parent->childNodes) as $node) {
        if ($node instanceof DOMComment) {
            $parent->removeChild($node);
            continue;
        }
        if (!($node instanceof DOMElement)) {
            continue; // plain text is safe (escaped on output)
        }

        $tag = strtolower($node->tagName);

        // drop dangerous elements with their content
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta',
                            'svg', 'math', 'form', 'textarea', 'select', 'noscript'], true)) {
            $parent->removeChild($node);
            continue;
        }

        sanitize_children($node, $allowed);

        // unknown tags are unwrapped, their text stays
        if (!isset($allowed[$tag])) {
            unwrap_node($parent, $node);
            continue;
        }

        foreach (iterator_to_array($node->attributes) as $attr) {
            $name = strtolower($attr->name);
            $keep = false;
            if ($tag === 'a' && $name === 'href') {
                $keep = is_safe_url($attr->value);
            } elseif ($name === 'style') {
                $keep = (bool) preg_match('/^\s*text-align:\s*(left|center|right|justify)\s*;?\s*$/i', $attr->value);
            }
            if (!$keep) {
                $node->removeAttribute($attr->name);
            }
        }

        if ($tag === 'a') {
            if (!$node->hasAttribute('href')) {
                unwrap_node($parent, $node);
                continue;
            }
            $node->setAttribute('target', '_blank');
            $node->setAttribute('rel', 'noopener noreferrer nofollow');
        }
    }
}

function unwrap_node(DOMNode $parent, DOMNode $node): void
{
    while ($node->firstChild) {
        $parent->insertBefore($node->firstChild, $node);
    }
    $parent->removeChild($node);
}

function is_safe_url(string $value): bool
{
    $value = trim($value);
    return (bool) preg_match('/^(https?:\/\/|mailto:)[^\s<>"\x00-\x1f]+$/i', $value);
}