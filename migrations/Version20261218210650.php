<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261218210650 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Change User-School relationship to ManyToMany and migrate existing school assignments';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE user_school (user_id INT NOT NULL, school_id VARCHAR(8) NOT NULL, INDEX IDX_9CCCC186A76ED395 (user_id), INDEX IDX_9CCCC186C32A47EE (school_id), PRIMARY KEY (user_id, school_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user_school ADD CONSTRAINT FK_9CCCC186A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_school ADD CONSTRAINT FK_9CCCC186C32A47EE FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE');
        $this->addSql('INSERT INTO user_school (user_id, school_id) SELECT id, school_id FROM users WHERE school_id IS NOT NULL');
        $this->addSql('ALTER TABLE users DROP FOREIGN KEY `FK_1483A5E9C32A47EE`');
        $this->addSql('DROP INDEX IDX_1483A5E9C32A47EE ON users');
        $this->addSql('ALTER TABLE users DROP school_id');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE users ADD school_id VARCHAR(8) DEFAULT NULL');
        $this->addSql('UPDATE users u SET school_id = (SELECT us.school_id FROM user_school us WHERE us.user_id = u.id ORDER BY us.school_id LIMIT 1)');
        $this->addSql('ALTER TABLE user_school DROP FOREIGN KEY FK_9CCCC186A76ED395');
        $this->addSql('ALTER TABLE user_school DROP FOREIGN KEY FK_9CCCC186C32A47EE');
        $this->addSql('DROP TABLE user_school');
        $this->addSql('ALTER TABLE users ADD CONSTRAINT `FK_1483A5E9C32A47EE` FOREIGN KEY (school_id) REFERENCES schools (id)');
        $this->addSql('CREATE INDEX IDX_1483A5E9C32A47EE ON users (school_id)');
    }
}
