<?php

use yii\db\Migration;

/**
 * Vier-Augen-Freigabe für Beiträge im Space „Rathaus Uffenheim“ (components/Freigabe.php):
 * je Inhalt der letzte Stand der Prüfung, wer eingereicht und wer entschieden hat.
 */
class m261203_000001_freigabe extends Migration
{
    public function safeUp()
    {
        $this->createTable('stadtrat_freigabe', [
            'content_id' => $this->integer()->notNull(),
            'art' => $this->string(10)->notNull()->defaultValue('neu'),          // neu | aenderung
            'status' => $this->string(12)->notNull()->defaultValue('offen'),     // offen | freigegeben | zurueck
            'sichtbarkeit' => $this->tinyInteger()->notNull()->defaultValue(1),  // gewünschte Sichtbarkeit (Content::VISIBILITY_*)
            'geplant_at' => $this->dateTime()->null(),                           // gewünschte geplante Veröffentlichung (UTC)
            'eingereicht_by' => $this->integer()->notNull(),
            'eingereicht_at' => $this->dateTime()->notNull(),
            'geprueft_by' => $this->integer()->null(),
            'geprueft_at' => $this->dateTime()->null(),
            'hinweis' => $this->text()->null(),
        ], 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addPrimaryKey('pk_stadtrat_freigabe', 'stadtrat_freigabe', 'content_id');
        $this->addForeignKey('fk_stadtrat_freigabe_content', 'stadtrat_freigabe', 'content_id', 'content', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('idx_stadtrat_freigabe_status', 'stadtrat_freigabe', 'status');
    }

    public function safeDown()
    {
        $this->dropTable('stadtrat_freigabe');
    }
}
