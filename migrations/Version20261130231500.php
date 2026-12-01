<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130231500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adiciona line_polyline e line_encoding em waze_jams';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE waze_jams ADD line_polyline MEDIUMTEXT DEFAULT NULL, ADD line_encoding VARCHAR(20) DEFAULT 'json' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE waze_jams DROP line_polyline, DROP line_encoding');
    }
}
