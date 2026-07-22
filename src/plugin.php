<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings;

use Devawbrentbk\RentalsBookings\Admin\AdminModule;
use Devawbrentbk\RentalsBookings\Admin\AdminRegistry;
use Devawbrentbk\RentalsBookings\Admin\CalendarBookingsModule;
use Devawbrentbk\RentalsBookings\Admin\ProductBookingModule;
use Devawbrentbk\RentalsBookings\Api\AvailabilityRestController;
use Devawbrentbk\RentalsBookings\Contracts\AdminSurfaceContract;
use Devawbrentbk\RentalsBookings\Contracts\ApiContract;
use Devawbrentbk\RentalsBookings\Contracts\AvailabilityDomainContract;
use Devawbrentbk\RentalsBookings\Contracts\AvailabilityServiceInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingMetaContract;
use Devawbrentbk\RentalsBookings\Contracts\BookingRepositoryInterface;
use Devawbrentbk\RentalsBookings\Contracts\ExtensionContract;
use Devawbrentbk\RentalsBookings\Contracts\FrontendExtensionContract;
use Devawbrentbk\RentalsBookings\Contracts\PersistenceBoundariesContract;
use Devawbrentbk\RentalsBookings\Contracts\PricingExtensionContract;
use Devawbrentbk\RentalsBookings\Contracts\PricingServiceInterface;
use Devawbrentbk\RentalsBookings\Domain\EffectiveAvailabilitySettingsResolver;
use Devawbrentbk\RentalsBookings\Extensions\Extensions;
use Devawbrentbk\RentalsBookings\Frontend\FrontendBookingModule;
use Devawbrentbk\RentalsBookings\Infrastructure\Cache\AvailabilityCacheInvalidator;
use Devawbrentbk\RentalsBookings\Infrastructure\Cache\AvailabilityCacheStore;
use Devawbrentbk\RentalsBookings\Infrastructure\Woocommerce\BookingPurchaseFlowModule;
use Devawbrentbk\RentalsBookings\Infrastructure\Woocommerce\OrderBookingRepository;
use Devawbrentbk\RentalsBookings\Kernel\ServiceContainer;
use Devawbrentbk\RentalsBookings\Services\BookingMetaFormatter;
use Devawbrentbk\RentalsBookings\Services\BookingRequestValidator;
use Devawbrentbk\RentalsBookings\Services\LiteAvailabilityService;
use Devawbrentbk\RentalsBookings\Services\LitePricingService;

if (! defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    private static ?self $instance = null;

    private bool $initialized = false;

    private ?ServiceContainer $container = null;

    private function __construct()
    {
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;

        if (did_action('init') > 0) {
            $this->loadTextDomain();
        } else {
            add_action('init', [$this, 'loadTextDomain']);
        }

        $container = new ServiceContainer();
        $this->registerBaseServices($container);

        /**
         * Allow Lite/Pro/add-ons to register or replace services before they are used.
         */
        do_action('devawbrentbk_kernel_register_services', $container, $this);

        $this->container = $container;

        /** @var AvailabilityCacheInvalidator $availability_cache_invalidator */
        $availability_cache_invalidator = $container->get('infrastructure.availability_cache_invalidator');
        $availability_cache_invalidator->init();

        /** @var AdminModule $admin_module */
        $admin_module = $container->get('admin.module');
        $admin_module->init();

        /** @var CalendarBookingsModule $calendar_bookings_module */
        $calendar_bookings_module = $container->get('admin.calendar_bookings_module');
        $calendar_bookings_module->init();

        /** @var ProductBookingModule $product_booking_module */
        $product_booking_module = $container->get('admin.product_booking_module');
        $product_booking_module->init();

        /** @var FrontendBookingModule $frontend_booking_module */
        $frontend_booking_module = $container->get('frontend.booking_module');
        $frontend_booking_module->init();

        /** @var AvailabilityRestController $availability_rest_controller */
        $availability_rest_controller = $container->get('api.availability_rest_controller');
        $availability_rest_controller->init();

        /** @var BookingPurchaseFlowModule $booking_purchase_flow_module */
        $booking_purchase_flow_module = $container->get('infrastructure.booking_purchase_flow_module');
        $booking_purchase_flow_module->init();

        /**
         * Public hook fired when the plugin finished base bootstrapping.
         */
        do_action('devawbrentbk_loaded', $this, $container);
    }

    public function container(): ServiceContainer
    {
        if ($this->container === null) {
            throw new \RuntimeException('DevAgent WBR container is not available before init().');
        }

        return $this->container;
    }

    public function loadTextDomain(): void
    {
        /*
         * WordPress.org automatically loads plugin translations for the
         * text domain when needed. Keep this method as a no-op for backward
         * compatibility with the bootstrap flow.
         */
    }

    private function registerBaseServices(ServiceContainer $container): void
    {
        $container->set('plugin', $this);
        $container->set('contracts.api', ApiContract::definition());
        $container->set('contracts.admin_surface', AdminSurfaceContract::definition());
        $container->set('contracts.availability_domain', AvailabilityDomainContract::definition());
        $container->set('contracts.booking_meta', BookingMetaContract::definition());
        $container->set('contracts.persistence_boundaries', PersistenceBoundariesContract::definition());
        $container->set('contracts.extension', ExtensionContract::definition());
        $container->set('contracts.frontend_extension', FrontendExtensionContract::definition());
        $container->set('contracts.pricing_extension', PricingExtensionContract::definition());
        $container->set('extensions.registry', static fn (): array => Extensions::all());
        $container->set('admin.registry', static fn (): AdminRegistry => new AdminRegistry());
        $container->set(
            'domain.effective_availability_settings_resolver',
            static fn (): EffectiveAvailabilitySettingsResolver => new EffectiveAvailabilitySettingsResolver()
        );
        $container->set(
            'infrastructure.booking_repository',
            static fn (): BookingRepositoryInterface => new OrderBookingRepository()
        );
        $container->set(
            'infrastructure.availability_cache_store',
            static fn (): AvailabilityCacheStore => new AvailabilityCacheStore()
        );
        $container->set(
            'services.availability',
            static fn (ServiceContainer $container): AvailabilityServiceInterface => new LiteAvailabilityService(
                $container->get('domain.effective_availability_settings_resolver'),
                $container->get('infrastructure.booking_repository'),
                $container->get('infrastructure.availability_cache_store')
            )
        );
        $container->set(
            'services.pricing',
            static fn (): PricingServiceInterface => new LitePricingService()
        );
        $container->set(
            'services.booking_request_validator',
            static fn (ServiceContainer $container): BookingRequestValidator => new BookingRequestValidator(
                $container->get('domain.effective_availability_settings_resolver'),
                $container->get('services.availability')
            )
        );
        $container->set(
            'services.booking_meta_formatter',
            static fn (ServiceContainer $container): BookingMetaFormatter => new BookingMetaFormatter(
                $container->get('contracts.booking_meta')
            )
        );
        $container->set(
            'infrastructure.availability_cache_invalidator',
            static fn (ServiceContainer $container): AvailabilityCacheInvalidator => new AvailabilityCacheInvalidator(
                $container->get('infrastructure.availability_cache_store')
            )
        );
        $container->set(
            'admin.module',
            static fn (ServiceContainer $container): AdminModule => new AdminModule(
                $container->get('admin.registry'),
                $container->get('contracts.admin_surface')
            )
        );
        $container->set(
            'admin.calendar_bookings_module',
            static fn (ServiceContainer $container): CalendarBookingsModule => new CalendarBookingsModule(
                $container->get('admin.module'),
                $container->get('services.availability'),
                $container->get('infrastructure.booking_repository'),
                $container->get('domain.effective_availability_settings_resolver')
            )
        );
        $container->set(
            'admin.product_booking_module',
            static fn (ServiceContainer $container): ProductBookingModule => new ProductBookingModule(
                $container->get('admin.module'),
                $container->get('contracts.availability_domain')
            )
        );
        $container->set(
            'frontend.booking_module',
            static fn (ServiceContainer $container): FrontendBookingModule => new FrontendBookingModule(
                $container->get('admin.module'),
                $container->get('contracts.api'),
                $container->get('domain.effective_availability_settings_resolver')
            )
        );
        $container->set(
            'api.availability_rest_controller',
            static fn (ServiceContainer $container): AvailabilityRestController => new AvailabilityRestController(
                $container->get('contracts.api'),
                $container->get('services.availability')
            )
        );
        $container->set(
            'infrastructure.booking_purchase_flow_module',
            static fn (ServiceContainer $container): BookingPurchaseFlowModule => new BookingPurchaseFlowModule(
                $container->get('services.booking_request_validator'),
                $container->get('services.pricing'),
                $container->get('services.booking_meta_formatter'),
                $container->get('contracts.booking_meta')
            )
        );
    }
}
