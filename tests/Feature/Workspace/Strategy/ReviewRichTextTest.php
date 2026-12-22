<?php

use Illuminate\Validation\ValidationException;
use Modules\Performance\Support\ReviewRichText;

function reviewRichTextFixture(): array
{
    return ['type' => 'doc', 'content' => [
        ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Evidence']]],
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Observed results', 'marks' => [['type' => 'bold'], ['type' => 'italic'], ['type' => 'underline']]],
            ['type' => 'hardBreak'],
            ['type' => 'text', 'text' => 'More information', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.org/record', 'target' => '_blank', 'rel' => 'noopener noreferrer nofollow', 'class' => null, 'title' => null]]]],
        ]],
        ['type' => 'orderedList', 'attrs' => ['start' => 1, 'type' => null], 'content' => [['type' => 'listItem', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'First']]],
            ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Detail']]]]]]],
        ]]]],
    ]];
}

it('accepts structured paragraphs, headings, lists, marks and safe links exactly as supplied', function () {
    $document = reviewRichTextFixture();
    expect(app(ReviewRichText::class)->validate($document))->toBe($document);
    $empty = ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
    expect(app(ReviewRichText::class)->validate($empty, false))->toBe($empty)
        ->and(fn () => app(ReviewRichText::class)->validate($empty))->toThrow(ValidationException::class);
});

it('rejects executable or unsafe markup and malformed document structure', function () {
    $validator = app(ReviewRichText::class);
    $mutations = [
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['href'] = 'javascript:alert(1)',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['href'] = '//example.org/test',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['href'] = 'https://name:pass@example.org/',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['href'] = 'https://example.org/%0a',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['rel'] = 'opener',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['class'] = 'evil',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['title'] = '<script>bad</script>',
        fn (&$d) => $d['content'][1]['content'][2]['marks'][0]['attrs']['onclick'] = 'alert(1)',
        fn (&$d) => $d['content'][1]['content'][0]['marks'][] = ['type' => 'bold'],
        fn (&$d) => $d['content'][1]['content'][0]['marks'][] = ['type' => 'code'],
        fn (&$d) => $d['content'][0]['attrs']['level'] = 6,
        fn (&$d) => $d['content'][0]['content'][] = ['type' => 'image', 'attrs' => ['src' => 'https://example.org/x']],
        fn (&$d) => $d['content'][2]['content'][0]['content'][0]['type'] = 'heading',
        fn (&$d) => $d['content'][2]['attrs']['start'] = '1',
        fn (&$d) => $d['content'][1]['attrs'] = ['style' => 'display:none'],
        fn (&$d) => $d['content'][] = ['type' => 'html', 'text' => '<script>bad</script>'],
    ];
    foreach ($mutations as $mutate) {
        $document = reviewRichTextFixture();
        $mutate($document);
        expect(fn () => $validator->validate($document))->toThrow(ValidationException::class);
    }
});

it('limits byte size, nesting and nodes without truncating submitted answers', function () {
    $validator = app(ReviewRichText::class);
    $large = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('é', 2000)]]]]];
    expect(fn () => $validator->validate($large, true, 1000))->toThrow(ValidationException::class)
        ->and($validator->validate($large, true, 10000))->toBe($large);
    $node = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Deep']]];
    for ($i = 0; $i < 15; $i++) {
        $node = ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph'], $node]]]];
    }
    expect(fn () => $validator->validate(['type' => 'doc', 'content' => [$node]]))->toThrow(ValidationException::class);
    $many = ['type' => 'doc', 'content' => array_fill(0, 4000, ['type' => 'paragraph'])];
    expect(fn () => $validator->validate($many, false, 1000000))->toThrow(ValidationException::class);
});
