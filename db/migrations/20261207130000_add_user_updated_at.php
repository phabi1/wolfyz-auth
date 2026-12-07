<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Last change of a user account, published as the OIDC "updated_at" claim
 * so that clients know when to refresh the profile they keep. MySQL keeps it
 * up to date on every write of the row; existing accounts start at their
 * creation date.
 */
final class AddUserUpdatedAt extends AbstractMigration
{
    public function up(): void
    {
        if ($this->table('auth_user')->hasColumn('updated_at')) {
            return;
        }

        $this->execute(<<<'SQL'
            ALTER TABLE auth_user
                ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at
            SQL);
        $this->execute('UPDATE auth_user SET updated_at = created_at');
    }

    public function down(): void
    {
        if ($this->table('auth_user')->hasColumn('updated_at')) {
            $this->table('auth_user')->removeColumn('updated_at')->update();
        }
    }
}
