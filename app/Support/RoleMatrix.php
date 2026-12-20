<?php

namespace App\Support;



final class RoleMatrix
{
    public const LABELS=['quan_ly'=>'Quản lý','le_tan'=>'Lễ tân','ky_thuat'=>'Kỹ thuật viên'];
    // Keep legacy 'ke_toan' equivalent at runtime so existing DB rows transition cleanly to 'le_tan'.
    public const DESK = ['quan_ly', 'le_tan', 'ke_toan'];
    public const ALL = ['quan_ly', 'ky_thuat', 'le_tan', 'ke_toan'];
    public const VIEW_STAFF = 'view-staff';

    public const MANAGE_STAFF = 'manage-staff';

    public const VIEW_SERVICE_CATALOG = 'view-service-catalog';

    public const VIEW_CATALOG = 'view-catalog';

    public const MANAGE_CATALOG = 'manage-catalog';

    public const VIEW_SCHEDULE = 'view-schedule';

    public const MANAGE_SCHEDULE = 'manage-schedule';

    public const VIEW_CUSTOMERS = 'view-customers';

    public const MANAGE_CUSTOMERS = 'manage-customers';

    public const VIEW_BOOKING = 'view-booking';

    public const CONFIRM_ONLINE_BOOKING = 'confirm-online-booking';

    public const COUNTER_BOOKING = 'counter-booking';

    public const ASSIGN_TECHNICIAN = 'assign-technician';

    public const START_SERVICE = 'start-service';

    public const COMPLETE_SERVICE = 'complete-service';

    public const MARK_NO_SHOW = 'mark-no-show';

    public const VIEW_CARDS = 'view-cards';

    public const REQUEST_CARD_ADJUSTMENT = 'request-card-adjustment';

    public const DECIDE_CARD_ADJUSTMENT = 'decide-card-adjustment';

    public const VIEW_INVOICE = 'view-invoice';

    public const CREATE_INVOICE = 'create-invoice';

    public const PAY_INVOICE = 'pay-invoice';

    public const VOID_INVOICE = 'void-invoice';

    public const VIEW_INVENTORY = 'view-inventory';

    public const ADJUST_INVENTORY = 'adjust-inventory';

    public const VIEW_REPORTS = 'view-reports';

    public const VIEW_AUDIT = 'view-audit';

    private const MATRIX = [
        self::VIEW_STAFF => ['quan_ly'],
        self::MANAGE_STAFF => ['quan_ly'],
        self::VIEW_SERVICE_CATALOG => self::ALL,
        self::VIEW_CATALOG => self::DESK,
        self::MANAGE_CATALOG => ['quan_ly'],
        self::VIEW_SCHEDULE => self::DESK,
        self::MANAGE_SCHEDULE => ['quan_ly'],
        self::VIEW_CUSTOMERS => self::ALL,
        self::MANAGE_CUSTOMERS => self::DESK,
        self::VIEW_BOOKING => self::DESK,
        self::CONFIRM_ONLINE_BOOKING => self::DESK,
        self::COUNTER_BOOKING => self::DESK,
        self::ASSIGN_TECHNICIAN => self::DESK,
        self::START_SERVICE => ['quan_ly', 'ky_thuat'],
        self::COMPLETE_SERVICE => ['quan_ly', 'ky_thuat'],
        self::MARK_NO_SHOW => self::DESK,
        self::VIEW_CARDS => self::ALL,
        self::REQUEST_CARD_ADJUSTMENT => self::DESK,
        self::DECIDE_CARD_ADJUSTMENT => ['quan_ly'],
        self::VIEW_INVOICE => self::DESK,
        self::CREATE_INVOICE => self::DESK,
        self::PAY_INVOICE => self::DESK,
        self::VOID_INVOICE => ['quan_ly'],
        self::VIEW_INVENTORY => self::DESK,
        self::ADJUST_INVENTORY => ['quan_ly'],
        self::VIEW_REPORTS => self::DESK,
        self::VIEW_AUDIT => ['quan_ly'],
    ];

    public static function abilities(): array
    {
        return array_keys(self::MATRIX);
    }

    public static function roles(string $ability): array
    {
        return self::MATRIX[$ability] ?? [];
    }

    public static function allows(object $user, string $ability): bool
    {
        return Auth::canAccessWeb($user) && in_array($user->vai_tro, self::roles($ability), true);
    }
}
