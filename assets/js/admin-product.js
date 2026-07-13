(function ($) {
    function devawbrentbkProductType() {
        return $('select#product-type').val() || '';
    }

    function devawbrentbkSet($items, show) {
        if (show) {
            $items.removeClass('devawbrentbk-booking-admin-hidden').show();
            return;
        }

        $items.addClass('devawbrentbk-booking-admin-hidden').hide();
    }

    function devawbrentbkVisible($el) {
        return $el.length && $el.is(':visible') && ! $el.hasClass('devawbrentbk-booking-admin-hidden');
    }

    function devawbrentbkActiveTabVisible() {
        return devawbrentbkVisible($('.product_data_tabs li.active').first());
    }

    function devawbrentbkTab(selector) {
        return $('.product_data_tabs li' + selector).first();
    }

    function devawbrentbkGeneralTab() {
        return devawbrentbkTab('.general_tab,.general_options');
    }

    function devawbrentbkAttributeTab() {
        return devawbrentbkTab('.attribute_tab');
    }

    function devawbrentbkSelectTab($tab) {
        if (! $tab.length) {
            return;
        }

        $tab.removeClass('devawbrentbk-booking-admin-hidden').show();

        if (! devawbrentbkVisible($tab) || ! $tab.hasClass('active')) {
            $tab.find('a').trigger('click');
        }
    }

    function devawbrentbkForceVariableUi(show) {
        if (! show) {
            return;
        }

        var $variableItems = $('.show_if_variable, .options_group.show_if_variable, .woocommerce_variations, #variable_product_options, .variations_options, li.variations_tab');
        $variableItems.removeClass('devawbrentbk-booking-admin-hidden').show();
        $('.hide_if_variable').hide();
        $('li.attribute_tab, li.variations_tab').removeClass('devawbrentbk-booking-admin-hidden').show();
        $('#product_attributes .enable_variation, #product_attributes .show_if_variable, .product_attributes .enable_variation, .product_attributes .show_if_variable').removeClass('devawbrentbk-booking-admin-hidden').show();
    }

    function devawbrentbkBookingSimplePricingGroups() {
        return $('#general_product_data .options_group.pricing').addClass('show_if_devawbrentbk_booking_simple');
    }

    function devawbrentbkSyncProductType(selectDefaultTab) {
        var type = devawbrentbkProductType();
        var isBookingSimple = type === 'devawbrentbk_booking_simple';
        var isBookingVariable = type === 'devawbrentbk_booking_variable';

        devawbrentbkBookingSimplePricingGroups();
        devawbrentbkSet($('.devawbrentbk-product-booking-simple-fields'), isBookingSimple);

        if (isBookingSimple) {
            devawbrentbkBookingSimplePricingGroups().removeClass('hidden devawbrentbk-booking-admin-hidden').show();
        }

        devawbrentbkSet($('.devawbrentbk-product-booking-variable-notice'), isBookingVariable);
        devawbrentbkSet($('.devawbrentbk-variation-booking-fields'), isBookingVariable);

        if (isBookingSimple) {
            $('li.general_tab,li.general_options').removeClass('devawbrentbk-booking-admin-hidden').show();
            $('li.shipping_tab,#shipping_product_data,.show_if_shipping').hide();
            if (selectDefaultTab) {
                devawbrentbkSelectTab(devawbrentbkGeneralTab());
            }
        }

        if (isBookingVariable) {
            devawbrentbkForceVariableUi(true);
            if (selectDefaultTab && ! devawbrentbkActiveTabVisible()) {
                devawbrentbkSelectTab(devawbrentbkAttributeTab());
            }
        }
    }

    function devawbrentbkReloadVariationsForBookingVariable() {
        var type = devawbrentbkProductType();
        if (type !== 'devawbrentbk_booking_variable') {
            return;
        }

        var $variations = $('#variable_product_options');
        if ($variations.length && ! $variations.find('.woocommerce_variation').length && typeof woocommerce_admin_meta_boxes_variations !== 'undefined' && woocommerce_admin_meta_boxes_variations.load_variations) {
            woocommerce_admin_meta_boxes_variations.load_variations(1);
        }
    }

    $(document).on('change', 'select#product-type', function () {
        setTimeout(function () { devawbrentbkSyncProductType(true); }, 0);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 100);
        setTimeout(devawbrentbkReloadVariationsForBookingVariable, 150);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 300);
    });

    $(document).on('click', '.add_attribute, .save_attributes', function () {
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 100);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 300);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 700);
    });

    $(document.body).on('woocommerce-product-type-change woocommerce_product_type_changed woocommerce_variations_loaded woocommerce_variations_added woocommerce_added_attribute woocommerce_attributes_saved', function () {
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 0);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 100);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 300);
    });

    $(function () {
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 0);
        setTimeout(function () { devawbrentbkSyncProductType(false); }, 250);
        setTimeout(devawbrentbkReloadVariationsForBookingVariable, 300);
    });
}(jQuery));
