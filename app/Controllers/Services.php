<?php
namespace App\Controllers;
use App\Services\Spa\{BookingService,AvailabilityService,CardService,CheckoutService,InventoryService,InvoiceVoidService,SepayVietQrService};
final class Services
{
    public static function booking(): BookingService { return new BookingService(new AvailabilityService(),new CardService()); }
    public static function checkout(): CheckoutService { return new CheckoutService(new InventoryService()); }
    public static function sepay(): SepayVietQrService { return new SepayVietQrService(self::checkout()); }
    public static function voidInvoice(): InvoiceVoidService { return new InvoiceVoidService(new CardService(),new InventoryService()); }
}
