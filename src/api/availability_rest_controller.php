<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Api;

use Devawbrentbk\RentalsBookings\Contracts\AvailabilityServiceInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class AvailabilityRestController
{
    /**
     * @param array<string, mixed> $apiContract
     */
    public function __construct(
        private array $apiContract,
        private AvailabilityServiceInterface $availabilityService
    ) {
    }

    public function init(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route(
            (string) $this->apiContract['namespace'],
            (string) $this->apiContract['route'],
            [
                'methods' => (string) $this->apiContract['method'],
                'callback' => [$this, 'handleAvailabilityRequest'],
                'permission_callback' => '__return_true',
                'args' => $this->routeArgs(),
            ]
        );
    }

    public function handleAvailabilityRequest(\WP_REST_Request $request): \WP_REST_Response
    {
        if (! $this->checkRateLimit()) {
            return new \WP_REST_Response([
                'success' => false,
                'data' => null,
                'errors' => [__('Too many requests. Please try again in a moment.', 'devagent-wbr-rentals-bookings')],
            ], 429);
        }

        $productId = absint((string) $request->get_param('product_id'));
        $variationId = absint((string) $request->get_param('variation_id'));
        $rangeStart = sanitize_text_field((string) $request->get_param('range_start'));
        $rangeEnd = sanitize_text_field((string) $request->get_param('range_end'));
        $quantity = max(1, absint((string) $request->get_param('quantity')) ?: 1);

        if ($productId <= 0) {
            return new \WP_REST_Response([
                'success' => false,
                'data' => null,
                'errors' => [__('A valid product_id is required.', 'devagent-wbr-rentals-bookings')],
            ], 400);
        }

        if (! $this->validateDateParam($rangeStart) || ! $this->validateDateParam($rangeEnd)) {
            return new \WP_REST_Response([
                'success' => false,
                'data' => null,
                'errors' => [__('Dates must use the YYYY-MM-DD format.', 'devagent-wbr-rentals-bookings')],
            ], 400);
        }

        if ($rangeEnd < $rangeStart) {
            return new \WP_REST_Response([
                'success' => false,
                'data' => null,
                'errors' => [__('range_end must be on or after range_start.', 'devagent-wbr-rentals-bookings')],
            ], 400);
        }

        try {
            $availability = $this->availabilityService->getAvailability([
                'product_id' => $productId,
                'variation_id' => $variationId,
                'range_start' => $rangeStart,
                'range_end' => $rangeEnd,
                'quantity' => $quantity,
            ]);
        } catch (\InvalidArgumentException $exception) {
            return new \WP_REST_Response([
                'success' => false,
                'data' => null,
                'errors' => [$exception->getMessage()],
            ], 400);
        } catch (\Throwable) {
            return new \WP_REST_Response([
                'success' => false,
                'data' => null,
                'errors' => [__('Availability could not be resolved.', 'devagent-wbr-rentals-bookings')],
            ], 500);
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $availability,
            'errors' => [],
        ], 200);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function routeArgs(): array
    {
        return [
            'product_id' => [
                'required' => true,
                'sanitize_callback' => 'absint',
                'validate_callback' => static fn (mixed $value): bool => absint((string) $value) > 0,
            ],
            'variation_id' => [
                'required' => false,
                'default' => 0,
                'sanitize_callback' => 'absint',
                'validate_callback' => static fn (mixed $value): bool => absint((string) $value) >= 0,
            ],
            'range_start' => [
                'required' => true,
                'sanitize_callback' => [$this, 'sanitizeDateParam'],
                'validate_callback' => [$this, 'validateDateParam'],
            ],
            'range_end' => [
                'required' => true,
                'sanitize_callback' => [$this, 'sanitizeDateParam'],
                'validate_callback' => [$this, 'validateDateParam'],
            ],
            'quantity' => [
                'required' => false,
                'default' => 1,
                'sanitize_callback' => 'absint',
                'validate_callback' => static fn (mixed $value): bool => absint((string) $value) >= 1,
            ],
        ];
    }

    public function sanitizeDateParam(mixed $value): string
    {
        return sanitize_text_field((string) $value);
    }

    public function validateDateParam(mixed $value): bool
    {
        $value = sanitize_text_field((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, wp_timezone());
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
    }

    private function checkRateLimit(): bool
    {
        $config = isset($this->apiContract['light_rate_limit']) && is_array($this->apiContract['light_rate_limit'])
            ? $this->apiContract['light_rate_limit']
            : [];

        $enabled = isset($config['enabled']) ? (bool) $config['enabled'] : true;
        if (! $enabled) {
            return true;
        }

        $window = max(1, (int) apply_filters('devawbrentbk_api_rate_limit_window', (int) ($config['window_seconds'] ?? MINUTE_IN_SECONDS), $config, $this->apiContract));
        $maxHits = max(1, (int) apply_filters('devawbrentbk_api_rate_limit_max_hits', (int) ($config['max_hits'] ?? 60), $config, $this->apiContract));
        $clientKey = apply_filters('devawbrentbk_api_rate_limit_client_key', $this->resolveClientKey(), $config, $this->apiContract);
        $clientKey = is_scalar($clientKey) ? sanitize_text_field((string) $clientKey) : 'unknown';
        $clientKey = substr($clientKey, 0, 128);

        if ($clientKey === '') {
            $clientKey = 'unknown';
        }

        $key = 'devawbrentbk_rate_limit_' . md5($clientKey);
        $hits = (int) get_transient($key);

        if ($hits >= $maxHits) {
            return false;
        }

        set_transient($key, $hits + 1, $window);
        return true;
    }

    private function resolveClientKey(): string
    {
        $candidate = filter_input(INPUT_SERVER, 'REMOTE_ADDR', FILTER_UNSAFE_RAW);

        if (! is_scalar($candidate)) {
            return 'unknown';
        }

        $remoteAddress = sanitize_text_field((string) wp_unslash((string) $candidate));
        if ($remoteAddress === '' || ! filter_var($remoteAddress, FILTER_VALIDATE_IP)) {
            return 'unknown';
        }

        return $remoteAddress;
    }
}
