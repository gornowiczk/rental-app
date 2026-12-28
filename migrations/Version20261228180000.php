<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Profil użytkownika przechowuje tylko NIP: zmiana nazwy kolumny pesel_or_nip na nip. Dane pozostają bez zmian.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user RENAME COLUMN pesel_or_nip TO nip');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user RENAME COLUMN nip TO pesel_or_nip');
    }
}
