<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

use Devawbrentbk\RentalsBookings\Contracts\AvailabilityServiceInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingRepositoryInterface;
use Devawbrentbk\RentalsBookings\Domain\BlackoutIndex;
use Devawbrentbk\RentalsBookings\Domain\EffectiveAvailabilitySettingsResolver;

if (! defined('ABSPATH')) {
    exit;
}

final class CalendarBookingsModule
{
    private bool $initialized = false;

    public function __construct(
        private AdminModule $adminModule,
        private AvailabilityServiceInterface $availabilityService,
        private BookingRepositoryInterface $bookingRepository,
        private EffectiveAvailabilitySettingsResolver $settingsResolver
    ) {
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;

        add_action('admin_init', [$this, 'handleActions']);
        add_action('devawbrentbk_admin_render_page_calendar', [$this, 'renderPage'], 10, 2);
    }

    public function handleActions(): void
    {
        if (! is_admin()) {
            return;
        }

        $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
        if ($page !== 'devawbrentbk-calendar') {
            return;
        }

        $action = isset($_POST['devawbrentbk_calendar_action']) ? sanitize_key((string) wp_unslash($_POST['devawbrentbk_calendar_action'])) : '';
        if ($action === '') {
            return;
        }

        if (! current_user_can((string) ($this->adminModule->capabilities()['actions']['view_calendar'] ?? 'manage_woocommerce'))) {
            wp_die(esc_html__('You do not have permission to manage this calendar.', 'devagent-wbr-rentals-bookings'));
        }

        if (! isset($_POST['devawbrentbk_calendar_nonce']) || ! wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST['devawbrentbk_calendar_nonce'])), 'devawbrentbk_calendar_action')) {
            wp_die(esc_html__('The calendar action could not be verified.', 'devagent-wbr-rentals-bookings'));
        }

        if ($action === 'invalidate_all_cache') {
            $command = $this->adminModule->registryNode('commands', 'devawbrentbk.commands.cache.invalidate_all');
            $capability = is_array($command) ? (string) ($command['capability'] ?? 'manage_woocommerce') : 'manage_woocommerce';

            if (! current_user_can($capability)) {
                wp_die(esc_html__('You do not have permission to invalidate cache.', 'devagent-wbr-rentals-bookings'));
            }

            $this->availabilityService->invalidateAll();
            $this->redirectWithNotice(['devawbrentbk_notice' => 'cache_all_invalidated']);
        }

        if ($action === 'invalidate_product_cache') {
            $command = $this->adminModule->registryNode('commands', 'devawbrentbk.commands.cache.invalidate_product');
            $capability = is_array($command) ? (string) ($command['capability'] ?? 'manage_woocommerce') : 'manage_woocommerce';

            if (! current_user_can($capability)) {
                wp_die(esc_html__('You do not have permission to invalidate product cache.', 'devagent-wbr-rentals-bookings'));
            }

            $productId = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
            $variationId = isset($_POST['variation_id']) ? absint(wp_unslash($_POST['variation_id'])) : 0;
            if ($productId > 0) {
                $this->availabilityService->invalidateForProduct($productId, $variationId);
            }

            $this->redirectWithNotice([
                'devawbrentbk_notice' => 'cache_product_invalidated',
                'product_id' => $productId,
                'variation_id' => $variationId,
            ]);
        }

        if ($action === 'save_blackouts') {
            if (! current_user_can((string) ($this->adminModule->capabilities()['actions']['manage_blackouts'] ?? 'manage_woocommerce'))) {
                wp_die(esc_html__('You do not have permission to manage blackouts.', 'devagent-wbr-rentals-bookings'));
            }

            $productId = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
            $variationId = isset($_POST['variation_id']) ? absint(wp_unslash($_POST['variation_id'])) : 0;
            $targetId = $this->resolveWritableBookingTarget($productId, $variationId);

            if ($targetId <= 0) {
                $this->redirectWithNotice(['devawbrentbk_notice' => 'blackouts_invalid_target']);
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized deeply by sanitizeBlackoutsRows().
            $rawBlackouts = isset($_POST['blackouts']) ? wp_unslash($_POST['blackouts']) : [];
            $blackouts = self::sanitizeBlackoutsRows(is_array($rawBlackouts) ? $rawBlackouts : []);
            update_post_meta($targetId, '_devawbrentbk_blackouts', $blackouts);
            $this->availabilityService->invalidateForProduct($productId, $variationId);

            $this->redirectWithNotice([
                'devawbrentbk_notice' => 'blackouts_saved',
                'product_id' => $productId,
                'variation_id' => $variationId,
            ]);
        }


        if (in_array($action, ['toggle_full_block', 'capacity_decrease', 'capacity_increase', 'capacity_clear'], true)) {
            if (! current_user_can((string) ($this->adminModule->capabilities()['actions']['manage_blackouts'] ?? 'manage_woocommerce'))) {
                wp_die(esc_html__('You do not have permission to manage day rules.', 'devagent-wbr-rentals-bookings'));
            }

            $productId = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
            $variationId = isset($_POST['variation_id']) ? absint(wp_unslash($_POST['variation_id'])) : 0;
            $targetId = $this->resolveWritableBookingTarget($productId, $variationId);
            $date = isset($_POST['date']) ? sanitize_text_field((string) wp_unslash($_POST['date'])) : '';
            $currentCapacity = isset($_POST['current_capacity']) ? max(0, absint(wp_unslash($_POST['current_capacity']))) : 0;

            if ($targetId <= 0 || ! $this->isValidYmdDate($date)) {
                $this->redirectWithNotice(['devawbrentbk_notice' => 'blackouts_invalid_target']);
            }

            $rulesByDate = [];
            foreach (self::normalizedBlackoutsForEntity($targetId) as $rule) {
                $rulesByDate[(string) $rule['date']] = $rule;
            }

            $existing = $rulesByDate[$date] ?? [
                'date' => $date,
                'blocked' => false,
                'capacity_override' => null,
            ];

            if ($action === 'toggle_full_block') {
                $existing['blocked'] = ! (bool) $existing['blocked'];
                if ((bool) $existing['blocked']) {
                    $existing['capacity_override'] = null;
                }
            } elseif ($action === 'capacity_decrease' || $action === 'capacity_increase') {
                $nextCapacity = $existing['capacity_override'] !== null ? (int) $existing['capacity_override'] : $currentCapacity;
                $nextCapacity += $action === 'capacity_increase' ? 1 : -1;
                $existing['blocked'] = false;
                $existing['capacity_override'] = max(0, $nextCapacity);
            } elseif ($action === 'capacity_clear') {
                $existing['capacity_override'] = null;
            }

            if (! (bool) $existing['blocked'] && $existing['capacity_override'] === null) {
                unset($rulesByDate[$date]);
            } else {
                $rulesByDate[$date] = $existing;
            }

            ksort($rulesByDate);
            update_post_meta($targetId, '_devawbrentbk_blackouts', array_values($rulesByDate));
            $this->availabilityService->invalidateForProduct($productId, $variationId);

            $this->redirectWithNotice([
                'devawbrentbk_notice' => 'day_rule_saved',
                'product_id' => $productId,
                'variation_id' => $variationId,
            ]);
        }
    }

    private function resolveWritableBookingTarget(int $productId, int $variationId): int
    {
        $targetId = $variationId > 0 ? $variationId : $productId;

        if ($targetId <= 0) {
            return 0;
        }

        $postType = get_post_type($targetId);
        if ($postType !== 'product' && $postType !== 'product_variation') {
            return 0;
        }

        if ($variationId > 0) {
            if ($productId <= 0 || (int) wp_get_post_parent_id($variationId) !== $productId) {
                return 0;
            }
        }

        return $targetId;
    }

    private function isValidYmdDate(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());

        return $parsed instanceof \DateTimeImmutable && $parsed->format('Y-m-d') === $date;
    }

    public function renderPage(AdminRegistry $registry, AdminModule $adminModule): void
    {
        unset($adminModule);

        if (! current_user_can((string) ($this->adminModule->capabilities()['pages']['calendar'] ?? 'manage_woocommerce'))) {
            wp_die(esc_html__('You do not have permission to view this page.', 'devagent-wbr-rentals-bookings'));
        }

        $filters = $this->readFilters();
        $productId = (int) $filters['product_id'];
        $variationId = (int) $filters['variation_id'];
        $monthStart = (string) $filters['month_start'];
        $monthEnd = (string) $filters['month_end'];
        $settings = $productId > 0 ? $this->settingsResolver->resolve($productId, $variationId) : null;
        $calendar = $productId > 0 ? $this->buildCalendarData($productId, $variationId, $monthStart, $monthEnd) : null;
        $listViewPlaceholder = $registry->get('premium_placeholders', 'devawbrentbk.premium.calendar.list_view');
        $listViewMessage = is_array($listViewPlaceholder) ? (string) ($listViewPlaceholder['message'] ?? '') : '';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Calendar / Bookings', 'devagent-wbr-rentals-bookings') . '</h1>';
        echo '<p>' . esc_html__('Review availability derived from real bookings, inspect occupied days and manage blackouts without editing JSON manually.', 'devagent-wbr-rentals-bookings') . '</p>';

        $this->renderAdminNotice();
        $this->renderFiltersSection($filters);
        do_action('devawbrentbk_addon_hooks_calendar_after_filters', $registry, $filters);

        echo '<hr />';
        echo '<h2>' . esc_html__('Month view', 'devagent-wbr-rentals-bookings') . '</h2>';

        if ($productId <= 0) {
            echo '<p>' . esc_html__('Select a product to load the calendar.', 'devagent-wbr-rentals-bookings') . '</p>';
        } elseif (! is_array($calendar) || ! is_array($settings)) {
            echo '<p>' . esc_html__('The calendar data could not be loaded.', 'devagent-wbr-rentals-bookings') . '</p>';
        } else {
            $this->renderCalendarSummary($productId, $variationId, $settings, $calendar);
            $this->renderMonthGrid($calendar, $settings, $productId, $variationId, (string) $filters['month']);
            echo '<div class="notice notice-info inline"><p>' . esc_html($listViewMessage !== '' ? $listViewMessage : __('The list calendar view can be provided by add-ons.', 'devagent-wbr-rentals-bookings')) . '</p></div>';
        }

        do_action('devawbrentbk_addon_hooks_calendar_after_calendar', $registry, $calendar, $settings);

        echo '<hr />';
        echo '<h2>' . esc_html__('Legend', 'devagent-wbr-rentals-bookings') . '</h2>';
        $this->renderLegend();

        echo '</div>';
    }

    /**
     * @return array<int, array{date:string, blocked:bool, capacity_override:int|null}>
     */
    public static function normalizedBlackoutsForEntity(int $entityId): array
    {
        if ($entityId <= 0) {
            return [];
        }

        return array_values(BlackoutIndex::fromRaw(get_post_meta($entityId, '_devawbrentbk_blackouts', true))->all());
    }

    /**
     * @param mixed $raw
     * @return array<int, array<string, mixed>>
     */
    public static function sanitizeBlackoutsRows(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }

            $date = isset($row['date']) ? sanitize_text_field((string) $row['date']) : '';
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }

            $mode = isset($row['mode']) ? sanitize_key((string) $row['mode']) : 'block';
            if ($mode === 'capacity_override') {
                $normalized[] = [
                    'date' => $date,
                    'blocked' => false,
                    'capacity_override' => max(0, absint($row['capacity_override'] ?? 0)),
                ];
                continue;
            }

            $normalized[] = [
                'date' => $date,
                'blocked' => true,
                'capacity_override' => null,
            ];
        }

        return array_values(BlackoutIndex::fromRaw($normalized)->all());
    }

    /**
     * @param array<int, array{date:string, blocked:bool, capacity_override:int|null}> $blackouts
     */
    public static function blackoutsEditorMarkup(array $blackouts, string $fieldPrefix = 'blackouts', int $extraRows = 3): string
    {
        $rows = array_values($blackouts);
        for ($i = 0; $i < max(0, $extraRows); $i++) {
            $rows[] = ['date' => '', 'blocked' => true, 'capacity_override' => null];
        }

        ob_start();
        echo '<table class="widefat striped" style="max-width:900px;">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Date', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Mode', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Capacity override', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($rows as $index => $entry) {
            $date = (string) ($entry['date'] ?? '');
            $blocked = ! isset($entry['blocked']) || ! empty($entry['blocked']);
            $capacityOverride = $entry['capacity_override'] ?? null;

            echo '<tr>';
            echo '<td><input type="date" name="' . esc_attr($fieldPrefix . '[' . $index . '][date]') . '" value="' . esc_attr($date) . '" /></td>';
            echo '<td><select name="' . esc_attr($fieldPrefix . '[' . $index . '][mode]') . '">';
            echo '<option value="block"' . selected($blocked, true, false) . '>' . esc_html__('Full block', 'devagent-wbr-rentals-bookings') . '</option>';
            echo '<option value="capacity_override"' . selected($blocked, false, false) . '>' . esc_html__('Capacity override', 'devagent-wbr-rentals-bookings') . '</option>';
            echo '</select></td>';
            echo '<td><input type="number" min="0" step="1" name="' . esc_attr($fieldPrefix . '[' . $index . '][capacity_override]') . '" value="' . esc_attr($capacityOverride === null ? '' : (string) $capacityOverride) . '" />';
            echo '<p class="description" style="margin:4px 0 0;">' . esc_html__('Use 0 to fully close the date while keeping the rule explicit as a capacity override.', 'devagent-wbr-rentals-bookings') . '</p></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        return (string) ob_get_clean();
    }

    /**
     * @return array<string, mixed>
     */
    private function readFilters(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin filters.
        $month = isset($_GET['month']) ? sanitize_text_field((string) wp_unslash($_GET['month'])) : '';

        if ($month === '' && isset($_GET['month_number'], $_GET['month_year'])) {
            $monthNumber = absint(wp_unslash($_GET['month_number']));
            $monthYear = absint(wp_unslash($_GET['month_year']));

            if ($monthNumber >= 1 && $monthNumber <= 12 && $monthYear >= 1000 && $monthYear <= 9999) {
                $month = sprintf('%04d-%02d', $monthYear, $monthNumber);
            }
        }

        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = wp_date('Y-m', null, wp_timezone());
        }

        $monthStart = $month . '-01';
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $monthStart, wp_timezone());
        if (! $start instanceof \DateTimeImmutable) {
            $start = new \DateTimeImmutable(wp_date('Y-m-01', null, wp_timezone()), wp_timezone());
        }

        $productId = isset($_GET['product_id']) ? absint(wp_unslash($_GET['product_id'])) : 0;
        $variationId = isset($_GET['variation_id']) ? absint(wp_unslash($_GET['variation_id'])) : 0;

        if (isset($_GET['booking_target'])) {
            $target = sanitize_text_field((string) wp_unslash($_GET['booking_target']));
            if (preg_match('/^(\d+):(\d+)$/', $target, $matches)) {
                $productId = absint($matches[1]);
                $variationId = absint($matches[2]);
            }
        }

        return [
            'product_id' => $productId,
            'variation_id' => $variationId,
            'month' => $start->format('Y-m'),
            'month_start' => $start->format('Y-m-d'),
            'month_end' => $start->modify('last day of this month')->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCalendarData(int $productId, int $variationId, string $monthStart, string $monthEnd): array
    {
        $availability = $this->availabilityService->getAvailability([
            'product_id' => $productId,
            'variation_id' => $variationId,
            'range_start' => $monthStart,
            'range_end' => $monthEnd,
            'quantity' => 1,
        ]);

        $bookings = $this->bookingRepository->findBookings([
            'product_id' => $productId,
            'variation_id' => $variationId,
        ]);

        $dayBookings = [];
        foreach ($bookings as $booking) {
            $affectedDates = isset($booking['affected_dates']) && is_array($booking['affected_dates']) ? $booking['affected_dates'] : [];
            foreach ($affectedDates as $date) {
                if ($date < $monthStart || $date > $monthEnd) {
                    continue;
                }

                if (! isset($dayBookings[$date])) {
                    $dayBookings[$date] = [];
                }

                $dayBookings[$date][] = [
                    'order_id' => (int) ($booking['order_id'] ?? 0),
                    'order_status' => (string) ($booking['order_status'] ?? ''),
                    'start_date' => (string) ($booking['start_date'] ?? ''),
                    'end_date' => (string) ($booking['end_date'] ?? ''),
                    'quantity' => max(1, (int) ($booking['quantity'] ?? 1)),
                    'occupied' => in_array($date, isset($booking['occupied_dates']) && is_array($booking['occupied_dates']) ? $booking['occupied_dates'] : [], true),
                ];
            }
        }

        return [
            'availability' => $availability,
            'day_bookings' => $dayBookings,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function renderFiltersSection(array $filters): void
    {
        $selectedProductId = (int) $filters['product_id'];
        $selectedVariationId = (int) $filters['variation_id'];
        $selectedMonth = (string) $filters['month'];
        [$selectedYear, $selectedMonthNumber] = array_map('intval', explode('-', $selectedMonth));
        $selectedTarget = $selectedProductId . ':' . $selectedVariationId;
        $products = wc_get_products([
            'status' => ['publish', 'private'],
            'limit' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
            'type' => ['devawbrentbk_booking_simple', 'devawbrentbk_booking_variable'],
            'return' => 'objects',
        ]);
        $productOptions = $this->calendarProductOptions($products);

        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '">';
        echo '<input type="hidden" name="page" value="devawbrentbk-calendar" />';
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr>';
        echo '<th scope="row"><label for="devawbrentbk-calendar-product">' . esc_html__('Product', 'devagent-wbr-rentals-bookings') . '</label></th>';
        echo '<td><select id="devawbrentbk-calendar-product" name="booking_target">';
        echo '<option value="0:0">' . esc_html__('Select a booking product', 'devagent-wbr-rentals-bookings') . '</option>';
        foreach ($productOptions as $option) {
            $value = (string) ($option['value'] ?? '0:0');
            $label = (string) ($option['label'] ?? '');
            if ($value === '0:0' || $label === '') {
                continue;
            }

            echo '<option value="' . esc_attr($value) . '"' . selected($selectedTarget, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('For products using the Variable booking type, choose the product variation directly from this list.', 'devagent-wbr-rentals-bookings') . '</p></td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row"><label for="devawbrentbk-calendar-month">' . esc_html__('Month', 'devagent-wbr-rentals-bookings') . '</label></th>';
        echo '<td><div class="devawbrentbk-calendar-month-filter">';
        echo '<select id="devawbrentbk-calendar-month" name="month_number" aria-label="' . esc_attr__('Month', 'devagent-wbr-rentals-bookings') . '">';
        for ($monthNumber = 1; $monthNumber <= 12; $monthNumber++) {
            $monthDate = \DateTimeImmutable::createFromFormat(
                '!Y-n-j',
                sprintf('%04d-%d-1', $selectedYear, $monthNumber),
                wp_timezone()
            );
            $monthLabel = $monthDate instanceof \DateTimeImmutable
                ? wp_date('F', $monthDate->getTimestamp(), wp_timezone())
                : (string) $monthNumber;

            echo '<option value="' . esc_attr((string) $monthNumber) . '"' . selected($selectedMonthNumber, $monthNumber, false) . '>' . esc_html($monthLabel) . '</option>';
        }
        echo '</select>';
        echo '<label class="screen-reader-text" for="devawbrentbk-calendar-year">' . esc_html__('Year', 'devagent-wbr-rentals-bookings') . '</label>';
        echo '<input id="devawbrentbk-calendar-year" type="number" name="month_year" min="1000" max="9999" step="1" value="' . esc_attr((string) $selectedYear) . '" />';
        echo '</div></td>';
        echo '</tr>';
        echo '</tbody></table>';

        submit_button(__('Filter calendar', 'devagent-wbr-rentals-bookings'), 'primary', '', false);
        echo '</form>';
    }

    private function variationHumanLabel(\WC_Product_Variation $variation): string
    {
        $label = wc_get_formatted_variation($variation, true, false, true);
        $label = trim(wp_strip_all_tags((string) $label));

        if ($label !== '') {
            return $label;
        }

        $attributes = [];
        foreach ($variation->get_attributes() as $attributeName => $attributeValue) {
            $attributeValue = is_scalar($attributeValue) ? trim((string) $attributeValue) : '';
            if ($attributeValue === '') {
                continue;
            }

            $taxonomy = str_starts_with((string) $attributeName, 'pa_') ? (string) $attributeName : '';
            if ($taxonomy !== '' && taxonomy_exists($taxonomy)) {
                $term = get_term_by('slug', $attributeValue, $taxonomy);
                if ($term instanceof \WP_Term) {
                    $attributeValue = $term->name;
                }
            }

            $attributes[] = wc_attribute_label((string) $attributeName) . ': ' . $attributeValue;
        }

        if ($attributes !== []) {
            return implode(', ', $attributes);
        }

        $name = trim(wp_strip_all_tags($variation->get_name()));
        if ($name !== '') {
            return $name;
        }

        /* translators: %d: variation ID used as a fallback label. */
        return sprintf(__('Variation %d', 'devagent-wbr-rentals-bookings'), $variation->get_id());
    }
    /**
     * @param array<int, mixed> $products
     * @return array<int, array{value:string,label:string}>
     */
    private function calendarProductOptions(array $products): array
    {
        $options = [];

        foreach ($products as $product) {
            if (! $product instanceof \WC_Product) {
                continue;
            }

            if ($product->is_type('devawbrentbk_booking_variable') && $product instanceof \WC_Product_Variable) {
                foreach ($product->get_children() as $childId) {
                    $variation = wc_get_product((int) $childId);
                    if (! $variation instanceof \WC_Product_Variation) {
                        continue;
                    }

                    $variationLabel = $this->variationHumanLabel($variation);

                    $options[] = [
                        'value' => $product->get_id() . ':' . $variation->get_id(),
                        'label' => sprintf('%s - %s', $product->get_name(), $variationLabel),
                    ];
                }

                continue;
            }

            if ($product->is_type('devawbrentbk_booking_simple')) {
                $options[] = [
                    'value' => $product->get_id() . ':0',
                    'label' => $product->get_name(),
                ];
            }
        }

        usort($options, static function (array $a, array $b): int {
            return strcasecmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
        });

        return $options;
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $calendar
     */
    private function renderCalendarSummary(int $productId, int $variationId, array $settings, array $calendar): void
    {
        $product = wc_get_product($variationId > 0 ? $variationId : $productId);
        $productName = $product instanceof \WC_Product ? $product->get_name() : __('Selected product', 'devagent-wbr-rentals-bookings');
        $bookingsCount = 0;
        foreach ((array) ($calendar['day_bookings'] ?? []) as $dayBookings) {
            if (is_array($dayBookings)) {
                $bookingsCount += count($dayBookings);
            }
        }

        echo '<p><strong>' . esc_html__('Selection', 'devagent-wbr-rentals-bookings') . ':</strong> ' . esc_html($productName) . '</p>';
        echo '<ul style="list-style:disc;padding-left:20px;">';
        /* translators: %s: booking billing mode. */
        echo '<li>' . esc_html(sprintf(__('Billing mode: %s', 'devagent-wbr-rentals-bookings'), (string) $settings['billing_mode'])) . '</li>';
        /* translators: %d: effective daily booking capacity. */
        echo '<li>' . esc_html(sprintf(__('Effective daily capacity: %d', 'devagent-wbr-rentals-bookings'), (int) $settings['effective_capacity_per_day'])) . '</li>';
        /* translators: %d: number of booking entries shown for the selected month. */
        echo '<li>' . esc_html(sprintf(__('Booking entries shown this month: %d', 'devagent-wbr-rentals-bookings'), $bookingsCount)) . '</li>';
        echo '</ul>';

        echo '<div style="display:flex;gap:12px;flex-wrap:wrap;margin:16px 0;">';
        $this->renderCommandForm('invalidate_product_cache', $productId, $variationId, __('Invalidate selected cache', 'devagent-wbr-rentals-bookings'));
        $this->renderCommandForm('invalidate_all_cache', $productId, $variationId, __('Invalidate all availability cache', 'devagent-wbr-rentals-bookings'));
        echo '</div>';
    }

    /**
     * @param array<string, mixed> $calendar
     * @param array<string, mixed> $settings
     */
    private function renderMonthGrid(array $calendar, array $settings, int $productId = 0, int $variationId = 0, string $month = ''): void
    {
        $days = isset($calendar['availability']['days']) && is_array($calendar['availability']['days']) ? $calendar['availability']['days'] : [];
        $dayBookings = isset($calendar['day_bookings']) && is_array($calendar['day_bookings']) ? $calendar['day_bookings'] : [];

        echo '<table class="widefat striped devawbrentbk-calendar-table">';
        echo '<thead><tr>';
        echo '<th scope="col" class="devawbrentbk-calendar-table__date">' . esc_html__('Date', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Status', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Remaining', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Reasons', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Bookings', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '<th>' . esc_html__('Day rules', 'devagent-wbr-rentals-bookings') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($days as $day) {
            if (! is_array($day)) {
                continue;
            }

            $calendar_day_context = [
                'product_id' => $productId,
                'variation_id' => $variationId,
                'month' => $month,
                'settings' => $settings,
            ];
            $filtered_day = apply_filters('devawbrentbk_calendar_day_data', $day, $calendar_day_context);
            if (is_array($filtered_day)) {
                $day = $filtered_day;
            }

            $date = (string) ($day['date'] ?? '');
            $status = (string) ($day['status'] ?? 'available');
            $availableQty = $day['available_qty'] ?? null;
            $reasons = isset($day['reason_codes']) && is_array($day['reason_codes']) ? $day['reason_codes'] : [];
            $entries = isset($dayBookings[$date]) && is_array($dayBookings[$date]) ? $dayBookings[$date] : [];
            $capacityOverrideActive = in_array('capacity_override', $reasons, true);
            $isFullBlock = in_array('blackout', $reasons, true);
            $effectiveCapacity = (int) ($settings['effective_capacity_per_day'] ?? 1);
            if ($capacityOverrideActive && $availableQty !== null) {
                $bookedQty = 0;
                foreach ($entries as $entry) {
                    if (! empty($entry['occupied'])) {
                        $bookedQty += max(1, (int) ($entry['quantity'] ?? 1));
                    }
                }
                $effectiveCapacity = max(0, (int) $availableQty + $bookedQty);
            }

            $rowClasses = ['devawbrentbk-calendar-table__row'];
            if ($status === 'blocked') {
                $rowClasses[] = 'devawbrentbk-calendar-table__row--blocked';
            }

            $statusLabel = match ($status) {
                'blocked' => __('Blocked', 'devagent-wbr-rentals-bookings'),
                'limited' => __('Limited', 'devagent-wbr-rentals-bookings'),
                default => __('Available', 'devagent-wbr-rentals-bookings'),
            };

            echo '<tr class="' . esc_attr(implode(' ', $rowClasses)) . '">';
            echo '<td class="devawbrentbk-calendar-table__date"><strong>' . esc_html($date) . '</strong></td>';
            echo '<td>' . esc_html($statusLabel) . '</td>';
            echo '<td>';
            echo esc_html((string) max(0, (int) $availableQty));
            echo '</td>';
            echo '<td>';
            if ($entries === []) {
                echo '<span aria-hidden="true">—</span>';
            } else {
                echo '<ul style="margin:0;padding-left:18px;">';
                foreach ($entries as $entry) {
                    $label = sprintf(
                        /* translators: 1: order id, 2: booking quantity, 3: start date, 4: end date */
                        /* translators: 1: order ID, 2: quantity, 3: start date, 4: end date. */
                        __('Order #%1$d · Qty %2$d · %3$s → %4$s', 'devagent-wbr-rentals-bookings'),
                        (int) ($entry['order_id'] ?? 0),
                        (int) ($entry['quantity'] ?? 1),
                        (string) ($entry['start_date'] ?? ''),
                        (string) ($entry['end_date'] ?? '')
                    );
                    $flags = [];
                    if (! empty($entry['occupied'])) {
                        $flags[] = __('occupied', 'devagent-wbr-rentals-bookings');
                    }
                    $orderId = (int) ($entry['order_id'] ?? 0);
                    $labelWithFlags = $label . ($flags !== [] ? ' (' . implode(', ', $flags) . ')' : '');
                    if ($orderId > 0) {
                        echo '<li><a href="' . esc_url(admin_url('post.php?post=' . $orderId . '&action=edit')) . '">' . esc_html($labelWithFlags) . '</a></li>';
                    } else {
                        echo '<li>' . esc_html($labelWithFlags) . '</li>';
                    }
                }
                echo '</ul>';
            }
            echo '</td>';
            echo '<td>';
            if ($productId <= 0) {
                echo '<span aria-hidden="true">—</span>';
            } else {
                echo '<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">';
                $this->renderDayRuleButton('toggle_full_block', $productId, $variationId, $date, $month, $effectiveCapacity, $isFullBlock ? __('Unblock', 'devagent-wbr-rentals-bookings') : __('Full block', 'devagent-wbr-rentals-bookings'), 'secondary');
                $this->renderDayRuleButton('capacity_decrease', $productId, $variationId, $date, $month, $effectiveCapacity, __('− Capacity', 'devagent-wbr-rentals-bookings'), 'secondary');
                $this->renderDayRuleButton('capacity_increase', $productId, $variationId, $date, $month, $effectiveCapacity, __('+ Capacity', 'devagent-wbr-rentals-bookings'), 'secondary');
                if ($capacityOverrideActive) {
                    $this->renderDayRuleButton('capacity_clear', $productId, $variationId, $date, $month, $effectiveCapacity, __('Clear override', 'devagent-wbr-rentals-bookings'), 'link');
                }
                echo '</div>';
                if ($capacityOverrideActive) {
                    /* translators: %d: custom capacity override for a calendar day. */
                    echo '<p class="description" style="margin:4px 0 0;">' . esc_html(sprintf(__('Override capacity: %d', 'devagent-wbr-rentals-bookings'), $effectiveCapacity)) . '</p>';
                }
            }
            echo '</td>';
            echo '</tr>';

            do_action('devawbrentbk_calendar_day_row_after', $day, $calendar_day_context);
        }

        echo '</tbody></table>';
    }

    private function renderLegend(): void
    {
        echo '<ul style="list-style:disc;padding-left:20px;">';
        echo '<li><strong>' . esc_html__('Available', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('The day can still accept the requested quantity.', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '<li><strong>' . esc_html__('Limited', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('The day is partially occupied but still has remaining capacity.', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '<li><strong>' . esc_html__('Blocked', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('The day is unavailable because of past date, blackout or insufficient capacity.', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '<li><strong>' . esc_html__('Capacity override', 'devagent-wbr-rentals-bookings') . '</strong> — ' . esc_html__('A custom capacity value was set for that date, including zero.', 'devagent-wbr-rentals-bookings') . '</li>';
        echo '</ul>';
    }

    /**
     * @param array<int, array{date:string, blocked:bool, capacity_override:int|null}> $blackouts
     * @param array<string, mixed> $filters
     */
    private function renderBlackoutsEditor(int $productId, int $variationId, array $blackouts, array $filters): void
    {
        if ($productId <= 0) {
            echo '<p>' . esc_html__('Select a product first to edit blackouts.', 'devagent-wbr-rentals-bookings') . '</p>';
            return;
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=devawbrentbk-calendar&product_id=' . $productId . '&variation_id=' . $variationId . '&month=' . rawurlencode((string) $filters['month']))) . '">';
        wp_nonce_field('devawbrentbk_calendar_action', 'devawbrentbk_calendar_nonce');
        echo '<input type="hidden" name="devawbrentbk_calendar_action" value="save_blackouts" />';
        echo '<input type="hidden" name="product_id" value="' . esc_attr((string) $productId) . '" />';
        echo '<input type="hidden" name="variation_id" value="' . esc_attr((string) $variationId) . '" />';
        echo wp_kses(self::blackoutsEditorMarkup($blackouts), self::allowedBlackoutsEditorHtml());
        submit_button(__('Save blackouts', 'devagent-wbr-rentals-bookings'));
        echo '</form>';
    }

    private function renderDayRuleButton(string $action, int $productId, int $variationId, string $date, string $month, int $currentCapacity, string $label, string $buttonClass = 'secondary'): void
    {
        echo '<form method="post" style="margin:0;display:inline-block;">';
        wp_nonce_field('devawbrentbk_calendar_action', 'devawbrentbk_calendar_nonce');
        echo '<input type="hidden" name="devawbrentbk_calendar_action" value="' . esc_attr($action) . '" />';
        echo '<input type="hidden" name="product_id" value="' . esc_attr((string) $productId) . '" />';
        echo '<input type="hidden" name="variation_id" value="' . esc_attr((string) $variationId) . '" />';
        echo '<input type="hidden" name="date" value="' . esc_attr($date) . '" />';
        echo '<input type="hidden" name="month" value="' . esc_attr($month) . '" />';
        echo '<input type="hidden" name="current_capacity" value="' . esc_attr((string) max(0, $currentCapacity)) . '" />';
        submit_button($label, $buttonClass, '', false);
        echo '</form>';
    }

    private function renderCommandForm(string $action, int $productId, int $variationId, string $label): void
    {
        echo '<form method="post" style="margin:0;">';
        wp_nonce_field('devawbrentbk_calendar_action', 'devawbrentbk_calendar_nonce');
        echo '<input type="hidden" name="devawbrentbk_calendar_action" value="' . esc_attr($action) . '" />';
        echo '<input type="hidden" name="product_id" value="' . esc_attr((string) $productId) . '" />';
        echo '<input type="hidden" name="variation_id" value="' . esc_attr((string) $variationId) . '" />';
        submit_button($label, 'secondary', '', false);
        echo '</form>';
    }

    private function renderAdminNotice(): void
    {
        $notice = isset($_GET['devawbrentbk_notice']) ? sanitize_key((string) wp_unslash($_GET['devawbrentbk_notice'])) : '';
        if ($notice === '') {
            return;
        }

        $messages = [
            'cache_all_invalidated' => __('All availability cache entries were invalidated.', 'devagent-wbr-rentals-bookings'),
            'cache_product_invalidated' => __('The selected product availability cache was invalidated.', 'devagent-wbr-rentals-bookings'),
            'blackouts_saved' => __('Blackouts were saved and related cache was invalidated.', 'devagent-wbr-rentals-bookings'),
            'day_rule_saved' => __('The day rule was saved and related availability cache was invalidated.', 'devagent-wbr-rentals-bookings'),
            'blackouts_invalid_target' => __('The blackout target was not valid.', 'devagent-wbr-rentals-bookings'),
        ];

        if (! isset($messages[$notice])) {
            return;
        }

        $class = $notice === 'blackouts_invalid_target' ? 'notice notice-error' : 'notice notice-success';
        echo '<div class="' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($messages[$notice]) . '</p></div>';
    }

    /**
     * @param array<string, scalar> $args
     */
    private function redirectWithNotice(array $args): void
    {
        $query = [
            'page' => 'devawbrentbk-calendar',
        ];

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Preserves read-only month filter across admin redirects.
        if (isset($_REQUEST['month'])) {
            $query['month'] = sanitize_text_field((string) wp_unslash($_REQUEST['month']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        foreach ($args as $key => $value) {
            $query[$key] = $value;
        }

        wp_safe_redirect(add_query_arg($query, admin_url('admin.php')));
        exit;
    }
}