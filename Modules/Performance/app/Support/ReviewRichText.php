<?php

namespace Modules\Performance\Support;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/** Strict Tiptap JSON answer schema; callers must render nodes as text and safe attributes, never raw HTML. */
final class ReviewRichText
{
    private const MAX_DEPTH = 12;

    private const MAX_NODES = 3000;

    private const BLOCKS = ['paragraph', 'heading', 'bulletList', 'orderedList'];

    private const INLINE = ['text', 'hardBreak'];

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public function validate(array $document, bool $required = true, int $maxBytes = 200000): array
    {
        if ($maxBytes < 1 || $maxBytes > 1000000) {
            throw new InvalidArgumentException('Review answer size must be between 1 and 1000000 bytes.');
        }
        try {
            if (strlen(json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > $maxBytes) {
                $this->fail('The rich-text answer is too large.');
            }
        } catch (JsonException) {
            $this->fail('The rich-text answer is invalid.');
        }
        $nodes = 0;
        $hasText = false;
        $this->node($document, ['doc'], 0, $nodes, $hasText);
        if ($required && ! $hasText) {
            $this->fail('Enter an answer before continuing.');
        }

        return $document;
    }

    /** @param list<string> $allowed */
    private function node(mixed $node, array $allowed, int $depth, int &$nodes, bool &$hasText): void
    {
        if ($depth > self::MAX_DEPTH || ++$nodes > self::MAX_NODES) {
            $this->fail('The rich-text answer is too deeply nested or complex.');
        }
        if (! is_array($node) || ! is_string($node['type'] ?? null) || ! in_array($node['type'], $allowed, true)) {
            $this->fail('The rich-text answer contains unsupported content.');
        }
        $type = $node['type'];
        if ($type === 'text') {
            $this->keys($node, ['type', 'text', 'marks']);
            if (! is_string($node['text'] ?? null) || $node['text'] === '' || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $node['text'])) {
                $this->fail('The rich-text answer contains unsupported content.');
            }
            if (preg_match('/[^\s\p{Z}\x{200B}\x{FEFF}]/u', $node['text'])) {
                $hasText = true;
            }
            $this->marks($node);

            return;
        }
        if ($type === 'hardBreak') {
            $this->keys($node, ['type', 'marks']);
            $this->marks($node);

            return;
        }
        $this->keys($node, in_array($type, ['heading', 'orderedList'], true) ? ['type', 'attrs', 'content'] : ['type', 'content']);
        if ($type === 'heading') {
            $attrs = $node['attrs'] ?? null;
            if (! is_array($attrs) || ! in_array($attrs['level'] ?? null, [1, 2, 3], true)) {
                $this->fail('The rich-text answer contains unsupported content.');
            }
            $this->keys($attrs, ['level']);
        }
        if ($type === 'orderedList' && array_key_exists('attrs', $node)) {
            $attrs = $node['attrs'];
            if (! is_array($attrs)) {
                $this->fail('The rich-text answer contains unsupported content.');
            }
            $this->keys($attrs, ['start', 'type']);
            if (array_key_exists('start', $attrs) && (! is_int($attrs['start']) || $attrs['start'] < 1 || $attrs['start'] > 1000000)) {
                $this->fail('The rich-text answer contains unsupported content.');
            }
            if (array_key_exists('type', $attrs) && ! in_array($attrs['type'], [null, '1', 'a', 'A', 'i', 'I'], true)) {
                $this->fail('The rich-text answer contains unsupported content.');
            }
        }
        $children = array_key_exists('content', $node) ? $node['content'] : [];
        if (! is_array($children) || ! array_is_list($children)) {
            $this->fail('The rich-text answer contains unsupported content.');
        }
        if (in_array($type, ['doc', 'bulletList', 'orderedList', 'listItem'], true) && $children === []) {
            $this->fail('The rich-text answer contains unsupported content.');
        }
        foreach ($children as $position => $child) {
            $allowedChildren = match ($type) {
                'doc' => self::BLOCKS,
                'paragraph', 'heading' => self::INLINE,
                'bulletList', 'orderedList' => ['listItem'],
                'listItem' => $position === 0 ? ['paragraph'] : self::BLOCKS,
                default => [],
            };
            $this->node($child, $allowedChildren, $depth + 1, $nodes, $hasText);
        }
    }

    /** @param array<string, mixed> $node */
    private function marks(array $node): void
    {
        $marks = array_key_exists('marks', $node) ? $node['marks'] : [];
        if (! is_array($marks) || ! array_is_list($marks) || count($marks) > 4) {
            $this->fail('The rich-text answer contains unsupported formatting.');
        }
        $seen = [];
        foreach ($marks as $mark) {
            if (! is_array($mark) || ! is_string($mark['type'] ?? null) || ! in_array($mark['type'], ['bold', 'italic', 'underline', 'link'], true) || isset($seen[$mark['type']])) {
                $this->fail('The rich-text answer contains unsupported formatting.');
            }
            $seen[$mark['type']] = true;
            if ($mark['type'] === 'link') {
                $this->keys($mark, ['type', 'attrs']);
                $this->link($mark['attrs'] ?? null);
            } else {
                $this->keys($mark, ['type']);
            }
        }
    }

    private function link(mixed $attrs): void
    {
        if (! is_array($attrs) || ! is_string($attrs['href'] ?? null) || strlen($attrs['href']) > 2000) {
            $this->fail('Enter a valid HTTP or HTTPS link.');
        }
        $this->keys($attrs, ['href', 'target', 'rel', 'class', 'title']);
        $url = $attrs['href'];
        $parts = parse_url($url);
        if (filter_var($url, FILTER_VALIDATE_URL) === false || $parts === false
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('/[\x00-\x1F\x7F\\\\]/', rawurldecode($url))) {
            $this->fail('Enter a valid HTTP or HTTPS link.');
        }
        $target = $attrs['target'] ?? null;
        $rel = $attrs['rel'] ?? null;
        if (! in_array($target, [null, '_blank'], true) || ($attrs['class'] ?? null) !== null || ($attrs['title'] ?? null) !== null || ($rel !== null && ! is_string($rel))) {
            $this->fail('The rich-text answer contains unsupported formatting.');
        }
        $tokens = $rel === null ? [] : preg_split('/\s+/', trim($rel), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || array_diff($tokens, ['noopener', 'noreferrer', 'nofollow']) !== []
            || ($target === '_blank' && (! in_array('noopener', $tokens, true) || ! in_array('noreferrer', $tokens, true)))) {
            $this->fail('The rich-text answer contains unsupported formatting.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $object
     * @param  list<string>  $allowed
     */
    private function keys(array $object, array $allowed): void
    {
        if (array_diff(array_keys($object), $allowed) !== []) {
            $this->fail('The rich-text answer contains unsupported content.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['answer' => __($message)]);
    }
}
