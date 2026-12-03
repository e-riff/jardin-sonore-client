<?php

declare(strict_types=1);

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;

return static function (ClassMetadata $metadata): void {
    $metadata->setPrimaryTable(['name' => 'editorial_article', 'indexes' => [
        'idx_article_publication' => ['columns' => ['published', 'published_at', 'id']],
    ]]);
    $metadata->mapField(['fieldName' => 'id', 'type' => Types::INTEGER, 'id' => true]);
    $metadata->mapField(['fieldName' => 'mcpRequestId', 'type' => Types::STRING, 'length' => 64, 'unique' => true, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'mcpRequestHash', 'type' => Types::STRING, 'length' => 64, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'title', 'type' => Types::STRING]);
    $metadata->mapField(['fieldName' => 'slug', 'type' => Types::STRING, 'unique' => true, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'summary', 'type' => Types::TEXT]);
    $metadata->mapField(['fieldName' => 'type', 'type' => Types::STRING]);
    $metadata->mapField(['fieldName' => 'author', 'type' => Types::STRING]);
    $metadata->mapField(['fieldName' => 'blocks', 'type' => Types::JSON]);
    $metadata->mapField(['fieldName' => 'sources', 'type' => Types::JSON]);
    $metadata->mapField(['fieldName' => 'coverImage', 'type' => Types::TEXT, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'coverAlt', 'type' => Types::TEXT, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'seoTitle', 'type' => Types::STRING, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'seoDescription', 'type' => Types::TEXT, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'published', 'type' => Types::BOOLEAN]);
    $metadata->mapField(['fieldName' => 'publishedAt', 'type' => Types::DATETIME_IMMUTABLE, 'nullable' => true]);
    $metadata->mapField(['fieldName' => 'updatedAt', 'type' => Types::DATETIME_IMMUTABLE]);
    $metadata->setIdGeneratorType(ClassMetadata::GENERATOR_TYPE_IDENTITY);
};
