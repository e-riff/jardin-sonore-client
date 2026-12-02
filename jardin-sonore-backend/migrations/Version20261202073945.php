<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202073945 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the editorial article table for drafts and public articles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE editorial_article (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, slug VARCHAR(255) DEFAULT NULL, summary LONGTEXT NOT NULL, type VARCHAR(255) NOT NULL, author VARCHAR(255) NOT NULL, blocks JSON NOT NULL, sources JSON NOT NULL, cover_image LONGTEXT DEFAULT NULL, cover_alt LONGTEXT DEFAULT NULL, seo_title VARCHAR(255) DEFAULT NULL, seo_description LONGTEXT DEFAULT NULL, published TINYINT NOT NULL, published_at DATETIME DEFAULT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_391270DC989D9B62 (slug), INDEX idx_article_publication (published, published_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE editorial_article');
    }
}
