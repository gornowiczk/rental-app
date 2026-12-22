<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pusta migracja: duplikat, reservation_change_request tworzy Version20260104014553.
 * Plik pozostaje, ponieważ istniejące bazy mają tę wersję w rejestrze migracji.
 */
final class Version20260104015743 extends AbstractMigration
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
