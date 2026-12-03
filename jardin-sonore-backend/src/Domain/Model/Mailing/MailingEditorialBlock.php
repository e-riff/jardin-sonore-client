<?php

declare(strict_types=1);

namespace App\Domain\Model\Mailing;

use InvalidArgumentException;

final class MailingEditorialBlock
{
    /** @param array<string, mixed> $block */
    public static function validate(array $block): void
    {
        if ('quote' === $block['kind'] && !is_string($block['attribution'] ?? '')) {
            throw new InvalidArgumentException('Invalid quote attribution.');
        }
        if ('list' === $block['kind'] && !is_bool($block['ordered'] ?? false)) {
            throw new InvalidArgumentException('Invalid list ordering.');
        }
        if ('article' !== $block['kind']) {
            return;
        }
        if (!is_int($block['articleId'] ?? null) || 1 > $block['articleId']
            || !is_string($block['articleTitle'] ?? null) || '' === trim($block['articleTitle'])
            || !self::isSafeUrl($block['articleUrl'] ?? null)
            || !is_bool($block['showCover'] ?? null)
            || (null !== ($block['coverImage'] ?? null) && !self::isSafeUrl($block['coverImage']))
            || (null !== ($block['coverAlt'] ?? null) && !is_string($block['coverAlt']))) {
            throw new InvalidArgumentException('Invalid mailing article reference.');
        }
    }

    private static function isSafeUrl(mixed $value): bool
    {
        if (!is_string($value) || false === filter_var($value, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($value);

        return is_array($parts) && in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            && !isset($parts['user']) && !isset($parts['pass']);
    }
}
