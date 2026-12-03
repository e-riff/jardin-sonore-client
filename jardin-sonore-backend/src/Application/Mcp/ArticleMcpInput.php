<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use InvalidArgumentException;

final readonly class ArticleMcpInput
{
    public const array FIELDS = ['title', 'summary', 'type', 'author', 'slug', 'blocks', 'sources', 'coverImage', 'coverAlt', 'seoTitle', 'seoDescription'];

    public function __construct(private NewsletterRichTextFormatter $formatter)
    {
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function normalize(array $input): array
    {
        self::assertKeys($input, self::FIELDS);
        $result = [];
        foreach ($input as $key => $value) {
            $result[$key] = match ($key) {
                'blocks' => $this->blocks($value),
                'sources' => $this->sources($value),
                'coverImage' => null === $value || '' === $value ? null : self::url($value),
                'slug' => $this->slug($value),
                'type' => 'article' === $value ? $value : throw new InvalidArgumentException('Only the article type is supported.'),
                'coverAlt', 'seoDescription' => null === $value ? null : self::text($value, $key, 20000),
                'seoTitle' => null === $value ? null : self::text($value, $key, 255),
                'summary' => self::text($value, $key, 20000),
                default => self::text($value, $key, 255),
            };
        }

        return $result;
    }

    /** @param array<string, mixed> $input
     * @param list<string> $keys
     */
    public static function assertKeys(array $input, array $keys): void
    {
        if ([] !== array_diff(array_keys($input), $keys)) {
            throw new InvalidArgumentException('Unexpected article argument. Publication and deletion are unavailable.');
        }
    }

    public static function text(mixed $value, string $key, int $maximum, bool $required = false): string
    {
        if (!is_string($value) || mb_strlen($value) > $maximum || ($required && '' === trim($value)) || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException("Invalid {$key}.");
        }

        return trim($value);
    }

    public static function url(mixed $value): string
    {
        $url = self::text($value, 'URL', 2048, true);
        $parts = parse_url($url);
        if (false === $parts || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || false === filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Invalid HTTP(S) URL.');
        }

        return $url;
    }

    private function slug(mixed $value): ?string
    {
        if (null === $value) {
            return null;
        }
        $slug = self::text($value, 'slug', 255, true);
        if (1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new InvalidArgumentException('Invalid article slug.');
        }

        return $slug;
    }

    /** @return list<array<string, mixed>> */
    private function blocks(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || 100 < count($value)) {
            throw new InvalidArgumentException('Article blocks must be an ordered list of at most 100 blocks.');
        }
        $blocks = [];
        foreach ($value as $block) {
            if (!is_array($block)) {
                throw new InvalidArgumentException('Invalid article block.');
            }
            $kind = $block['kind'] ?? null;
            $keys = match ($kind) {
                'text', 'heading' => ['kind', 'text'],
                'image' => ['kind', 'image', 'alt'],
                'split' => ['kind', 'text', 'image', 'alt'],
                'quote' => ['kind', 'text', 'attribution'],
                'list' => ['kind', 'items'],
                default => throw new InvalidArgumentException('Invalid article block kind.'),
            };
            self::assertKeys($block, $keys);
            $next = ['kind' => $kind];
            foreach (array_slice($keys, 1) as $key) {
                $next[$key] = match ($key) {
                    'text' => 'heading' === $kind ? $this->formatter->format(self::text($block[$key] ?? '', 'text', 50000))->text : $this->richText($block[$key] ?? ''),
                    'image' => self::url($block[$key] ?? null),
                    'items' => $this->items($block[$key] ?? null),
                    default => self::text($block[$key] ?? '', $key, 2000),
                };
            }
            $blocks[] = $next;
        }

        return $blocks;
    }

    /** @return list<string> */
    private function items(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || 100 < count($value)) {
            throw new InvalidArgumentException('List items must be an ordered list of at most 100 strings.');
        }

        return array_map(fn (mixed $item): string => $this->richText($item), $value);
    }

    private function richText(mixed $value): string
    {
        return $this->formatter->format(self::text($value, 'text', 50000))->html;
    }

    /** @return list<array<string, string>> */
    private function sources(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || 100 < count($value)) {
            throw new InvalidArgumentException('Sources must be an ordered list of at most 100 entries.');
        }
        $sources = [];
        foreach ($value as $source) {
            if (!is_array($source)) {
                throw new InvalidArgumentException('Invalid source.');
            }
            self::assertKeys($source, ['label', 'url']);
            $url = $source['url'] ?? '';
            $sources[] = ['label' => self::text($source['label'] ?? null, 'source label', 2000, true), 'url' => '' === $url ? '' : self::url($url)];
        }

        return $sources;
    }
}
