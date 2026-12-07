<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Attendance register of the lessons: the membership.attendance.* permissions
 * and the "encadrant" role (coaches) that only takes the attendance.
 *
 * Roles keep their access: the managers of the campaigns
 * (membership.campaign.edit) may take the attendance, the readers of the
 * campaigns (membership.campaign.view) may read it.
 *
 * Self-contained because the production deployment runs the migrations but
 * not the seeders.
 */
final class AddMembershipAttendancePermissions extends AbstractMigration
{
    private const PERMISSIONS = [
        'membership.attendance.view' => 'View the attendance register of the lessons',
        'membership.attendance.edit' => 'Take the attendance of the lessons',
    ];

    /** new permission => roles having one of these permissions get it */
    private const GRANTS = [
        'membership.attendance.view' => ['membership.campaign.view', 'membership.campaign.edit'],
        'membership.attendance.edit' => ['membership.campaign.edit'],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission => $description) {
            $this->execute(sprintf(
                'INSERT INTO auth_permission (id, description) VALUES (%s, %s)'
                . ' ON DUPLICATE KEY UPDATE description = VALUES(description)',
                $this->quote($permission),
                $this->quote($description),
            ));
        }

        foreach (self::GRANTS as $permission => $from) {
            $this->execute(sprintf(
                'INSERT IGNORE INTO auth_role_permission (role_id, permission)'
                . ' SELECT DISTINCT role_id, %s FROM auth_role_permission WHERE permission IN (%s)',
                $this->quote($permission),
                implode(', ', array_map(fn (string $value) => $this->quote($value), $from)),
            ));
        }

        $this->execute(
            "INSERT IGNORE INTO auth_role (id, label, description, is_system)"
            . " VALUES ('encadrant', 'Encadrant', 'Pointage des présences aux cours.', 0)"
        );
        foreach (array_keys(self::PERMISSIONS) as $permission) {
            $this->execute(sprintf(
                "INSERT IGNORE INTO auth_role_permission (role_id, permission) VALUES ('encadrant', %s)",
                $this->quote($permission),
            ));
        }
    }

    public function down(): void
    {
        $list = implode(', ', array_map(fn (string $value) => $this->quote($value), array_keys(self::PERMISSIONS)));
        $this->execute("DELETE FROM auth_role_permission WHERE permission IN ({$list})");
        $this->execute("DELETE FROM auth_permission WHERE id IN ({$list})");
        // The role is kept if users were given it meanwhile
        $this->execute(
            "DELETE FROM auth_role WHERE id = 'encadrant'"
            . " AND NOT EXISTS (SELECT 1 FROM auth_user_role WHERE role_id = 'encadrant')"
        );
    }

    private function quote(string $value): string
    {
        return $this->getAdapter()->getConnection()->quote($value);
    }
}
