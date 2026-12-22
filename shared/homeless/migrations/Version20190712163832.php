<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

class Version20190712163832 extends AbstractMigration
{
    /**
     * @param Schema $schema
     */
    public function up(Schema $schema): void
    {
        $this->abortIf(!($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform), 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('INSERT INTO menu_item (created_by_id, updated_by_id, name, code, enabled, sync_id, sort, created_at, updated_at) VALUES (null, null, \'Напоминания\', \'notifications\', 1, null, 100, \'2019-07-24 16:12:41\', null);');
        $this->addSql('INSERT INTO menu_item (created_by_id, updated_by_id, name, code, enabled, sync_id, sort, created_at, updated_at) VALUES (null, null, \'Статус "бездомный/не бездомный"\', \'status_homeless\', 0, null, 100, \'2019-07-24 16:12:41\', null);');
        $this->addSql('INSERT INTO menu_item (created_by_id, updated_by_id, name, code, enabled, sync_id, sort, created_at, updated_at) VALUES (null, null, \'Анкета проживавшего\', \'questionnaire_living\', 0, null, 100, \'2019-07-24 16:12:41\', null);');
    }

    /**
     * @param Schema $schema
     */
    public function down(Schema $schema): void
    {
    }
}
