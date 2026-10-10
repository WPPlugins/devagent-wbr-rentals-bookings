<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes\DateRange;

use Devawbrentbk\RentalsBookings\Admin\AdminModule;
use Devawbrentbk\RentalsBookings\Contracts\BookingFrontendRendererInterface;
use Devawbrentbk\RentalsBookings\Domain\EffectiveAvailabilitySettingsResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DateRangeFrontendRenderer implements BookingFrontendRendererInterface {

	/** @param array<string, mixed> $api_contract */
	public function __construct(
		private readonly AdminModule $admin_module,
		private readonly array $api_contract,
		private readonly EffectiveAvailabilitySettingsResolver $availability_settings_resolver
	) {
	}

	public function registerAssets(): void {
		$vendor_asset      = $this->resolveVendorAsset();
		$frontend_css_path = DEVAWBRENTBK_PLUGIN_DIR . '/assets/css/frontend_booking.css';
		$frontend_js_path  = DEVAWBRENTBK_PLUGIN_DIR . '/assets/js/frontend_booking.js';

		wp_register_style(
			'devawbrentbk-air-datepicker',
			$vendor_asset['css_url'],
			array(),
			$vendor_asset['version']
		);

		wp_register_script(
			'devawbrentbk-air-datepicker',
			$vendor_asset['js_url'],
			array(),
			$vendor_asset['version'],
			true
		);

		wp_register_style(
			'devawbrentbk-frontend-booking',
			DEVAWBRENTBK_PLUGIN_URL . 'assets/css/frontend_booking.css',
			array( 'devawbrentbk-air-datepicker' ),
			file_exists( $frontend_css_path ) ? (string) filemtime( $frontend_css_path ) : DEVAWBRENTBK_VERSION
		);

		wp_register_script(
			'devawbrentbk-frontend-booking',
			DEVAWBRENTBK_PLUGIN_URL . 'assets/js/frontend_booking.js',
			array( 'devawbrentbk-air-datepicker' ),
			file_exists( $frontend_js_path ) ? (string) filemtime( $frontend_js_path ) : DEVAWBRENTBK_VERSION,
			true
		);
	}

	public function render( int $product_id, bool $requires_variation ): void {
		$config = $this->buildFrontendConfig( $product_id, $requires_variation );

		$this->enqueuePickerAssets( $config );
		$this->renderPickerMarkup( $product_id, $requires_variation, $config );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildFrontendConfig( int $product_id, bool $requires_variation ): array {
		$settings           = $this->admin_module->settings();
		$namespace          = (string) ( $this->api_contract['namespace'] ?? 'devawbrentbk/v1' );
		$route              = (string) ( $this->api_contract['route'] ?? '/availability' );
		$effective_settings = $this->availability_settings_resolver->resolve( $product_id, 0 );

		return array(
			'restUrl'                   => esc_url_raw( rest_url( trim( $namespace, '/' ) . $route ) ),
			'productId'                 => $product_id,
			'billingMode'               => (string) ( $effective_settings['billing_mode'] ?? $settings['billing_mode'] ),
			'minUnits'                  => max( 1, (int) ( $effective_settings['min_units'] ?? 1 ) ),
			'showRemainingAvailability' => (string) $settings['show_remaining_availability'],
			'showQuantitySelector'      => (string) ( $settings['show_quantity_selector'] ?? 'no' ),
			'resourceLabelSingular'     => (string) $settings['resource_label_singular'],
			'resourceLabelPlural'       => (string) $settings['resource_label_plural'],
			'todayYmd'                  => wp_date( 'Y-m-d', null, wp_timezone() ),
			'dateFormat'                => get_option( 'date_format' ),
			'dateLocale'                => str_replace( '_', '-', determine_locale() ),
			'requiresVariation'         => $requires_variation ? 'yes' : 'no',
			'bookingNonce'              => wp_create_nonce( 'devawbrentbk_booking_request' ),
			'i18n'                      => array(
				'selectVariation'             => __( 'Select a variation before choosing booking dates.', 'devagent-wbr-rentals-bookings' ),
				'loading'                     => __( 'Loading availability...', 'devagent-wbr-rentals-bookings' ),
				'requestFailed'               => __( 'Availability could not be loaded. Please reload the page and try again.', 'devagent-wbr-rentals-bookings' ),
				'selectionRequired'           => __( 'Choose the booking date or date range before adding the product to the cart.', 'devagent-wbr-rentals-bookings' ),
				'selectionReady'              => __( 'Selected booking:', 'devagent-wbr-rentals-bookings' ),
				/* translators: %d: minimum number of days or nights required for a booking. */
				'minimumUnitsRequired'        => __( 'This booking requires at least %d units.', 'devagent-wbr-rentals-bookings' ),
				'available'                   => __( 'Available', 'devagent-wbr-rentals-bookings' ),
				'limited'                     => __( 'Limited', 'devagent-wbr-rentals-bookings' ),
				'unavailable'                 => __( 'Unavailable', 'devagent-wbr-rentals-bookings' ),
				'remainingLabel'              => __( 'Remaining availability', 'devagent-wbr-rentals-bookings' ),
				'remainingAvailabilityHelp'   => __( 'The text below each date shows the remaining availability for this product.', 'devagent-wbr-rentals-bookings' ),
				'makeReservation'             => __( 'Make a reservation', 'devagent-wbr-rentals-bookings' ),
				'rangeSeparator'              => __( 'to', 'devagent-wbr-rentals-bookings' ),
				'singleDay'                   => __( '1 day', 'devagent-wbr-rentals-bookings' ),
				'singleNight'                 => __( '1 night', 'devagent-wbr-rentals-bookings' ),
				'days'                        => __( 'days', 'devagent-wbr-rentals-bookings' ),
				'nights'                      => __( 'nights', 'devagent-wbr-rentals-bookings' ),
				'sameDayNotAllowed'           => __( 'For night bookings, choose a check-in date before the check-out date.', 'devagent-wbr-rentals-bookings' ),
				/* translators: %s: available quantity for the selected booking dates. */
				'quantityExceedsAvailability' => __( 'Selected quantity exceeds the remaining availability for the selected dates. Available: %s.', 'devagent-wbr-rentals-bookings' ),
			),
			'calendarLocale'            => array(
				'days'        => array( __( 'Sunday', 'devagent-wbr-rentals-bookings' ), __( 'Monday', 'devagent-wbr-rentals-bookings' ), __( 'Tuesday', 'devagent-wbr-rentals-bookings' ), __( 'Wednesday', 'devagent-wbr-rentals-bookings' ), __( 'Thursday', 'devagent-wbr-rentals-bookings' ), __( 'Friday', 'devagent-wbr-rentals-bookings' ), __( 'Saturday', 'devagent-wbr-rentals-bookings' ) ),
				'daysShort'   => array( __( 'Sun', 'devagent-wbr-rentals-bookings' ), __( 'Mon', 'devagent-wbr-rentals-bookings' ), __( 'Tue', 'devagent-wbr-rentals-bookings' ), __( 'Wed', 'devagent-wbr-rentals-bookings' ), __( 'Thu', 'devagent-wbr-rentals-bookings' ), __( 'Fri', 'devagent-wbr-rentals-bookings' ), __( 'Sat', 'devagent-wbr-rentals-bookings' ) ),
				'daysMin'     => array( __( 'SU', 'devagent-wbr-rentals-bookings' ), __( 'MO', 'devagent-wbr-rentals-bookings' ), __( 'TU', 'devagent-wbr-rentals-bookings' ), __( 'WE', 'devagent-wbr-rentals-bookings' ), __( 'TH', 'devagent-wbr-rentals-bookings' ), __( 'FR', 'devagent-wbr-rentals-bookings' ), __( 'SA', 'devagent-wbr-rentals-bookings' ) ),
				'months'      => array( __( 'January', 'devagent-wbr-rentals-bookings' ), __( 'February', 'devagent-wbr-rentals-bookings' ), __( 'March', 'devagent-wbr-rentals-bookings' ), __( 'April', 'devagent-wbr-rentals-bookings' ), __( 'May', 'devagent-wbr-rentals-bookings' ), __( 'June', 'devagent-wbr-rentals-bookings' ), __( 'July', 'devagent-wbr-rentals-bookings' ), __( 'August', 'devagent-wbr-rentals-bookings' ), __( 'September', 'devagent-wbr-rentals-bookings' ), __( 'October', 'devagent-wbr-rentals-bookings' ), __( 'November', 'devagent-wbr-rentals-bookings' ), __( 'December', 'devagent-wbr-rentals-bookings' ) ),
				'monthsShort' => array( __( 'Jan', 'devagent-wbr-rentals-bookings' ), __( 'Feb', 'devagent-wbr-rentals-bookings' ), __( 'Mar', 'devagent-wbr-rentals-bookings' ), __( 'Apr', 'devagent-wbr-rentals-bookings' ), __( 'May', 'devagent-wbr-rentals-bookings' ), __( 'Jun', 'devagent-wbr-rentals-bookings' ), __( 'Jul', 'devagent-wbr-rentals-bookings' ), __( 'Aug', 'devagent-wbr-rentals-bookings' ), __( 'Sep', 'devagent-wbr-rentals-bookings' ), __( 'Oct', 'devagent-wbr-rentals-bookings' ), __( 'Nov', 'devagent-wbr-rentals-bookings' ), __( 'Dec', 'devagent-wbr-rentals-bookings' ) ),
				'today'       => __( 'Today', 'devagent-wbr-rentals-bookings' ),
				'clear'       => __( 'Clear', 'devagent-wbr-rentals-bookings' ),
				'dateFormat'  => 'yyyy-MM-dd',
				'timeFormat'  => 'HH:mm',
				'firstDay'    => 1,
			),
		);
	}

	/**
	 * @param array<string, mixed> $config
	 */
	private function enqueuePickerAssets( array $config ): void {
		wp_enqueue_style( 'devawbrentbk-air-datepicker' );
		wp_enqueue_style( 'devawbrentbk-frontend-booking' );
		wp_enqueue_script( 'devawbrentbk-air-datepicker' );
		wp_enqueue_script( 'devawbrentbk-frontend-booking' );

		wp_localize_script(
			'devawbrentbk-frontend-booking',
			'devawbrentbkBooking',
			$config
		);
	}

	/**
	 * @param array<string, mixed> $config
	 */
	private function renderPickerMarkup( int $product_id, bool $requires_variation, array $config ): void {
		$config_json = wp_json_encode( $config );
		if ( ! is_string( $config_json ) ) {
			$config_json = '{}';
		}

		echo '<div class="devawbrentbk-booking-surface" data-devawbrentbk-product-id="' . esc_attr( (string) $product_id ) . '" data-devawbrentbk-requires-variation="' . esc_attr( $requires_variation ? 'yes' : 'no' ) . '" data-devawbrentbk-config="' . esc_attr( $config_json ) . '">';
		echo '<h3>' . esc_html__( 'Booking dates', 'devagent-wbr-rentals-bookings' ) . '</h3>';
		echo '<p class="devawbrentbk-booking-help">' . esc_html__( 'Choose your booking dates directly on the calendar. Unavailable dates are disabled automatically.', 'devagent-wbr-rentals-bookings' ) . '</p>';

		$settings = $this->admin_module->settings();
		if ( ( $settings['show_remaining_availability'] ?? 'no' ) === 'yes' ) {
			echo '<p class="devawbrentbk-booking-availability-help">' . esc_html__( 'The text below each date shows the remaining availability for this product.', 'devagent-wbr-rentals-bookings' ) . '</p>';
		}

		echo '<div class="devawbrentbk-booking-calendar" data-devawbrentbk-calendar></div>';
		echo '<div class="devawbrentbk-booking-selection" data-devawbrentbk-selection aria-live="polite"></div>';
		echo '<div class="devawbrentbk-booking-feedback" data-devawbrentbk-feedback aria-live="polite"></div>';
		wp_nonce_field( 'devawbrentbk_booking_request', 'devawbrentbk_booking_nonce' );
		echo '<input type="hidden" name="devawbrentbk_start_date" class="devawbrentbk-hidden-start-date" value="" />';
		echo '<input type="hidden" name="devawbrentbk_end_date" class="devawbrentbk-hidden-end-date" value="" />';
		echo '<input type="hidden" name="devawbrentbk_variation_id" class="devawbrentbk-hidden-variation-id" value="" />';

		do_action( 'devawbrentbk_frontend_booking_surface_after', $product_id, $requires_variation );

		echo '</div>';
	}

	/** @return array{css_url:string,js_url:string,version:string} */
	private function resolveVendorAsset(): array {
		$css_path = DEVAWBRENTBK_PLUGIN_DIR . '/vendor/air-datepicker/air-datepicker.css';
		$js_path  = DEVAWBRENTBK_PLUGIN_DIR . '/vendor/air-datepicker/air-datepicker.js';

		return array(
			'css_url' => DEVAWBRENTBK_PLUGIN_URL . 'vendor/air-datepicker/air-datepicker.css',
			'js_url'  => DEVAWBRENTBK_PLUGIN_URL . 'vendor/air-datepicker/air-datepicker.js',
			'version' => (string) max(
				file_exists( $css_path ) ? ( filemtime( $css_path ) ?: 0 ) : 0,
				file_exists( $js_path ) ? ( filemtime( $js_path ) ?: 0 ) : 0,
				1
			),
		);
	}
}
