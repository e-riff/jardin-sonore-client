<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Mcp;

use App\Application\Mcp\ArticleMcpInput;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleMcpInputTest extends TestCase
{
    public function testOrderedContentAndOfflineSourcesArePreservedAndHtmlIsSanitized(): void
    {
        $input = new ArticleMcpInput(new NewsletterRichTextFormatter());
        $result = $input->normalize(['blocks' => [
            ['kind' => 'heading', 'text' => '<strong>Heading</strong>'],
            ['kind' => 'text', 'text' => '<script>alert(1)</script><em>Safe</em><a href="javascript:alert(2)">link</a>'],
            ['kind' => 'image', 'image' => 'https://example.test/a.webp', 'alt' => 'Photo'],
            ['kind' => 'split', 'text' => 'Beside', 'image' => 'https://example.test/b.png'],
            ['kind' => 'quote', 'text' => '<strong>Quote</strong>', 'attribution' => 'An author'],
            ['kind' => 'list', 'items' => ['<em>First</em>', '<img src=x onerror=alert(1)>Second']],
        ], 'sources' => [['label' => 'Book'], ['label' => 'Website', 'url' => 'https://example.test/source']]]);
        self::assertSame(['heading', 'text', 'image', 'split', 'quote', 'list'], array_column($result['blocks'], 'kind'));
        self::assertSame('Heading', $result['blocks'][0]['text']);
        self::assertSame('<em>Safe</em>link', $result['blocks'][1]['text']);
        self::assertSame(['<em>First</em>', 'Second'], $result['blocks'][5]['items']);
        self::assertSame('', $result['sources'][0]['url']);
    }

    /** @param array<string, mixed> $payload */
    #[DataProvider('invalidPayloads')]
    public function testRejectsUnsafeOrMalformedPayload(array $payload): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ArticleMcpInput(new NewsletterRichTextFormatter()))->normalize($payload);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidPayloads(): iterable
    {
        yield 'publish forbidden' => [['published' => true]];
        yield 'publication date forbidden' => [['publishedAt' => '2026-01-01']];
        yield 'technical receipt forbidden' => [['mcpRequestId' => 'abc']];
        yield 'unknown type' => [['type' => 'news']];
        yield 'invalid slug' => [['slug' => '../x']];
        yield 'javascript cover' => [['coverImage' => 'javascript:alert(1)']];
        yield 'data image' => [['blocks' => [['kind' => 'image', 'image' => 'data:image/png;base64,YQ==']]]];
        yield 'credentials URL' => [['coverImage' => 'https://user:pass@example.test/image.jpg']];
        yield 'associative blocks' => [['blocks' => ['x' => ['kind' => 'text']]]];
        yield 'unknown block property' => [['blocks' => [['kind' => 'text', 'published' => true]]]];
        yield 'non string item' => [['blocks' => [['kind' => 'list', 'items' => [42]]]]];
        yield 'blank source' => [['sources' => [['label' => ' ']]]];
        yield 'invalid source URL' => [['sources' => [['label' => 'Source', 'url' => 'file:///etc/passwd']]]];
    }
}
