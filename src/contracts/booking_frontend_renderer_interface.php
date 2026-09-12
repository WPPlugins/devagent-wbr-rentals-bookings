<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

interface BookingFrontendRendererInterface
{
    public function registerAssets(): void;

    public function render(int $product_id, bool $requires_variation): void;
}
