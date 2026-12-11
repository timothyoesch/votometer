<?php

namespace App\Enums;

/**
 * A user's role inside one workspace.
 *
 * - owner:  everything, incl. roles, settings and (later) export/deletion. Needs 2FA.
 * - editor: edits content and may invite editors and viewers.
 * - viewer: read-only.
 */
enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Editor = 'editor';
    case Viewer = 'viewer';

    public function label(): string
    {
        return __("workspaces.roles.{$this->value}");
    }

    public function canEditContent(): bool
    {
        return $this !== self::Viewer;
    }

    public function canInviteMembers(): bool
    {
        return $this !== self::Viewer;
    }

    public function canManageWorkspace(): bool
    {
        return $this === self::Owner;
    }

    /**
     * Roles this role may hand out when inviting someone.
     *
     * @return list<self>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Owner => [self::Owner, self::Editor, self::Viewer],
            self::Editor => [self::Editor, self::Viewer],
            self::Viewer => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
