<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Staff = 'staff';

    public function label(): string
    {
        return $this === self::Manager ? 'Stock manager' : ucfirst($this->value);
    }

    public function tag(): string
    {
        return match ($this) {
            self::Admin, self::Manager => 'tag-accent',
            self::Staff => 'tag-neutral',
        };
    }

    /**
     * The permission matrix shown on the users page, and enforced by the gates.
     *
     * @return array<string, array{label: string, roles: list<self>}>
     */
    public static function permissions(): array
    {
        return [
            'view-stock' => ['label' => 'View items and stock', 'roles' => [self::Admin, self::Manager, self::Staff]],
            'move-stock' => ['label' => 'Check stock in and out, count cables and optics', 'roles' => [self::Admin, self::Manager, self::Staff]],
            'count-stock' => ['label' => 'Run stock checks', 'roles' => [self::Admin, self::Manager, self::Staff]],
            'edit-items' => ['label' => 'Create and edit items, cables and optics', 'roles' => [self::Admin, self::Manager, self::Staff]],
            'configure' => ['label' => 'Manage item types, custom fields, manufacturers and cable and optic lists', 'roles' => [self::Admin, self::Manager]],
            'undo' => ['label' => 'Undo movements and changes', 'roles' => [self::Admin]],
            'manage' => ['label' => 'Manage locations, users, alerts and settings', 'roles' => [self::Admin]],
            'export' => ['label' => 'Export data', 'roles' => [self::Admin, self::Manager, self::Staff]],
        ];
    }

    public function can(string $permission): bool
    {
        return in_array($this, self::permissions()[$permission]['roles'] ?? [], true);
    }
}
