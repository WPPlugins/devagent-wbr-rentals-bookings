<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\BookingModes;

use Devawbrentbk\RentalsBookings\Contracts\BookingFrontendRendererInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingItemPresenterInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingOrderPersistenceInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingPricingStrategyInterface;
use Devawbrentbk\RentalsBookings\Contracts\BookingRequestHandlerInterface;

if (! defined('ABSPATH')) {
    exit;
}

final class BookingModeDefinition
{
    public function __construct(
        private readonly string $id,
        private readonly BookingRequestHandlerInterface $request_handler,
        private readonly BookingFrontendRendererInterface $frontend_renderer,
        private readonly BookingPricingStrategyInterface $pricing_strategy,
        private readonly BookingItemPresenterInterface $item_presenter,
        private readonly BookingOrderPersistenceInterface $order_persistence
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function requestHandler(): BookingRequestHandlerInterface
    {
        return $this->request_handler;
    }

    public function frontendRenderer(): BookingFrontendRendererInterface
    {
        return $this->frontend_renderer;
    }

    public function pricingStrategy(): BookingPricingStrategyInterface
    {
        return $this->pricing_strategy;
    }

    public function itemPresenter(): BookingItemPresenterInterface
    {
        return $this->item_presenter;
    }

    public function orderPersistence(): BookingOrderPersistenceInterface
    {
        return $this->order_persistence;
    }
}
