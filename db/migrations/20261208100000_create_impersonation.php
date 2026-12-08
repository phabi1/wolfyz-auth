<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Impersonation (an administrator signs in as another user, like Keycloak):
 * - the "users.impersonate" permission (the "admin" role has every permission);
 * - auth_impersonation_ticket: one-time tickets, valid one minute, that start
 *   the impersonation in the administrator's browser (token stored hashed);
 * - impersonator_id on the authorization codes and access tokens, so that the
 *   "impersonator" claim survives the code exchange and the token refreshes.
 *
 * Self-contained because the production deployment runs the migrations but
 * not the seeders; the columns are added only when missing.
 */
final class CreateImpersonation extends AbstractMigration
{
    private const PERMISSION = 'users.impersonate';
    private const DESCRIPTION = 'Sign in as another user (impersonation)';

    public function up(): void
    {
        $this->execute(sprintf(
            'INSERT INTO auth_permission (id, description) VALUES (%s, %s)'
            . ' ON DUPLICATE KEY UPDATE description = VALUES(description)',
            $this->quote(self::PERMISSION),
            $this->quote(self::DESCRIPTION),
        ));

        $this->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS auth_impersonation_ticket (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                token CHAR(64) NOT NULL UNIQUE,
                actor_id VARCHAR(64) NOT NULL,
                target_id VARCHAR(64) NOT NULL,
                redirect_uri VARCHAR(255) NOT NULL,
                expires_at DATETIME NOT NULL,
                CONSTRAINT impersonation_ticket_actor FOREIGN KEY (actor_id) REFERENCES auth_user (id) ON DELETE CASCADE,
                CONSTRAINT impersonation_ticket_target FOREIGN KEY (target_id) REFERENCES auth_user (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);

        foreach (['auth_oauth_auth_code', 'auth_oauth_access_token'] as $name) {
            $table = $this->table($name);
            if (!$table->hasColumn('impersonator_id')) {
                $table->addColumn('impersonator_id', 'string', ['limit' => 64, 'null' => true, 'after' => 'user_id'])
                    ->update();
            }
        }
    }

    public function down(): void
    {
        foreach (['auth_oauth_auth_code', 'auth_oauth_access_token'] as $name) {
            $table = $this->table($name);
            if ($table->hasColumn('impersonator_id')) {
                $table->removeColumn('impersonator_id')->update();
            }
        }
        $this->execute('DROP TABLE IF EXISTS auth_impersonation_ticket');
        $permission = $this->quote(self::PERMISSION);
        $this->execute("DELETE FROM auth_role_permission WHERE permission = {$permission}");
        $this->execute("DELETE FROM auth_permission WHERE id = {$permission}");
    }

    private function quote(string $value): string
    {
        return $this->getAdapter()->getConnection()->quote($value);
    }
}
