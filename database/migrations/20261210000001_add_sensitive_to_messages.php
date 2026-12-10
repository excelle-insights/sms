<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddSensitiveToMessages extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('messages');

        if (!$table->hasColumn('sensitive')) {
            $table->addColumn('sensitive', 'boolean', ['null' => false, 'default' => false]);
            $table->update();
        }
    }

    public function down(): void
    {
        $table = $this->table('messages');

        if ($table->hasColumn('sensitive')) {
            $table->removeColumn('sensitive');
            $table->update();
        }
    }
}
