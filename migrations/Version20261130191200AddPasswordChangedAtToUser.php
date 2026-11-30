<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130191200AddPasswordChangedAtToUser extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds password_changed_at column to user table for session invalidation after password change.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD password_changed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP password_changed_at');
    }
}