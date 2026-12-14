<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * A temporary password, set by an administrator, must be replaced by the
 * user at their next sign-in before they get in.
 */
final class AddUserPasswordTemporary extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('auth_user');
        if (!$table->hasColumn('password_temporary')) {
            $table->addColumn('password_temporary', 'boolean', ['default' => false, 'null' => false, 'after' => 'password_hash'])
                ->update();
        }
    }

    public function down(): void
    {
        $table = $this->table('auth_user');
        if ($table->hasColumn('password_temporary')) {
            $table->removeColumn('password_temporary')->update();
        }
    }
}
