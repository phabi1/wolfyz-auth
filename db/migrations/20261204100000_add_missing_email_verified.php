<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Databases created before the migrations kept their own auth_user table
 * (the initial schema uses CREATE TABLE IF NOT EXISTS) and may lack the
 * email_verified column, which the user administration and profile pages
 * write. Adds it when missing.
 */
final class AddMissingEmailVerified extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('auth_user');
        if (!$table->hasColumn('email_verified')) {
            $table->addColumn('email_verified', 'boolean', ['default' => false, 'null' => false, 'after' => 'email'])
                ->update();
        }
    }

    public function down(): void
    {
        // The column belongs to the initial schema: never removed.
    }
}
