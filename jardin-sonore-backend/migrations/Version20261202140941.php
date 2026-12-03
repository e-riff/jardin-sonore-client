<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202140941 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track idempotent MCP article creation requests and their original payload hash';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE editorial_article ADD mcp_request_id VARCHAR(64) DEFAULT NULL, ADD mcp_request_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_391270DC375D48E0 ON editorial_article (mcp_request_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_391270DC375D48E0 ON editorial_article');
        $this->addSql('ALTER TABLE editorial_article DROP mcp_request_id, DROP mcp_request_hash');
    }
}
