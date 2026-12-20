<?php
namespace Tests;
use App\Services\Spa\{BookingService,CardService,AvailabilityService,CheckoutService,InventoryService,InvoiceVoidService,CatalogService,ReportService};
final class TestServices
{
    public static array $overrides=[];
    public static function get(string $class): object
    {
        if(isset(self::$overrides[$class]))return self::$overrides[$class];
        return match($class){BookingService::class=>new BookingService(self::get(AvailabilityService::class),self::get(CardService::class)),CheckoutService::class=>new CheckoutService(self::get(InventoryService::class)),InvoiceVoidService::class=>new InvoiceVoidService(self::get(CardService::class),self::get(InventoryService::class)),default=>new $class()};
    }
}
