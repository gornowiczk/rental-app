<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pusta migracja: duplikat, admin_log tworzy Version20251224193824.
 * Plik pozostaje, ponieważ istniejące bazy mają tę wersję w rejestrze migracji.
 */
final class Version20251225043800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pusta migracja (usunięty duplikat).';
    }

    public function up(Schema $schema): void
    {
    }

    public function down(Schema $schema): void
    {
    }
}
