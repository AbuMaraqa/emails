<?php

namespace Modules\Core\Enums;

// أسماء الأدوار نصوص في spatie، لذلك هذا الـ enum نصي
enum UserRole: string
{
    case SUPER_ADMIN = 'Super Admin';
    case COMPANY_ADMIN = 'Company Admin';
    case IT_ADMIN = 'IT Admin';
    case EMPLOYEE = 'Employee';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::SUPER_ADMIN => __('Super Admin'),
            self::COMPANY_ADMIN => __('Company Admin'),
            self::IT_ADMIN => __('IT Admin'),
            self::EMPLOYEE => __('Employee'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::SUPER_ADMIN => 'danger',
            self::COMPANY_ADMIN => 'primary',
            self::IT_ADMIN => 'info',
            self::EMPLOYEE => 'gray',
        };
    }

    /**
     * The roles that may open the admin panel.
     *
     * @return list<string>
     */
    public static function staff(): array
    {
        return [self::SUPER_ADMIN->value, self::COMPANY_ADMIN->value, self::IT_ADMIN->value];
    }

    /**
     * The roles every platform has: they cannot be renamed or deleted.
     *
     * @return list<string>
     */
    public static function system(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
