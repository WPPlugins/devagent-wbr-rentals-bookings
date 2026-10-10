(function () {
    'use strict';

    var config = window.devawbrentbkBooking || null;

    function resolveConfigFromSurface() {
        if (config && config.restUrl) {
            return config;
        }

        var surface = document.querySelector('.devawbrentbk-booking-surface[data-devawbrentbk-config]');
        if (!surface) {
            return null;
        }

        var serialized = surface.getAttribute('data-devawbrentbk-config');
        if (!serialized) {
            return null;
        }

        try {
            var parsed = JSON.parse(serialized);
            if (!parsed || !parsed.restUrl) {
                return null;
            }

            config = parsed;
            window.devawbrentbkBooking = parsed;
            return parsed;
        } catch (error) {
            return null;
        }
    }

    if (typeof window.AirDatepicker === 'undefined') {
        return;
    }

    function pad(value) {
        return String(value).padStart(2, '0');
    }

    function formatYmd(date) {
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    }

    function parseYmd(value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return null;
        }

        var parts = value.split('-');
        var date = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        if (formatYmd(date) !== value) {
            return null;
        }

        return date;
    }

    function compareYmd(left, right) {
        if (left === right) {
            return 0;
        }

        return left < right ? -1 : 1;
    }

    function addDays(date, amount) {
        var clone = new Date(date.getFullYear(), date.getMonth(), date.getDate());
        clone.setDate(clone.getDate() + amount);
        return clone;
    }

    function monthRange(viewDate) {
        var start = new Date(viewDate.getFullYear(), viewDate.getMonth(), 1);
        var end = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 0);
        return {
            start: start,
            end: end
        };
    }

    function eachDate(startDate, endDate, callback) {
        var cursor = new Date(startDate.getFullYear(), startDate.getMonth(), startDate.getDate());
        while (cursor <= endDate) {
            callback(new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate()));
            cursor.setDate(cursor.getDate() + 1);
        }
    }

    function humanDate(value) {
        var parsed = parseYmd(value);
        if (!parsed) {
            return value;
        }

        try {
            return parsed.toLocaleDateString(config.dateLocale || 'en-US', {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
        } catch (error) {
            return value;
        }
    }

    function unitLabel(units) {
        if (config.billingMode === 'night') {
            return units === 1 ? config.i18n.singleNight : units + ' ' + config.i18n.nights;
        }

        return units === 1 ? config.i18n.singleDay : units + ' ' + config.i18n.days;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function remainingAvailabilityLabel(quantity) {
        var label = quantity === 1 ? config.resourceLabelSingular : config.resourceLabelPlural;
        if (!label) {
            label = quantity === 1 ? 'unit' : 'units';
        }

        return String(quantity) + ' ' + label;
    }

    function showRemainingAvailabilityIsEnabled() {
        return config.showRemainingAvailability === true
            || config.showRemainingAvailability === 1
            || config.showRemainingAvailability === '1'
            || config.showRemainingAvailability === 'yes'
            || config.showRemainingAvailability === 'true'
            || config.showRemainingAvailability === 'on';
    }

    function dayAvailableQuantity(dayInfo) {
        if (!dayInfo || dayInfo.status === 'blocked') {
            return null;
        }

        var rawQuantity = null;
        if (typeof dayInfo.available_qty !== 'undefined' && dayInfo.available_qty !== null) {
            rawQuantity = dayInfo.available_qty;
        } else if (typeof dayInfo.available_quantity !== 'undefined' && dayInfo.available_quantity !== null) {
            rawQuantity = dayInfo.available_quantity;
        } else if (typeof dayInfo.remaining_qty !== 'undefined' && dayInfo.remaining_qty !== null) {
            rawQuantity = dayInfo.remaining_qty;
        } else if (typeof dayInfo.remaining_quantity !== 'undefined' && dayInfo.remaining_quantity !== null) {
            rawQuantity = dayInfo.remaining_quantity;
        }

        if (rawQuantity === null) {
            return null;
        }

        var quantity = parseInt(rawQuantity, 10);
        return Number.isNaN(quantity) ? null : quantity;
    }

    function renderFeedback(target, message, type) {
        if (!target) {
            return;
        }

        target.textContent = message || '';
        target.className = 'devawbrentbk-booking-feedback' + (type ? ' is-' + type : '');
        if (!message) {
            target.classList.add('is-empty');
        }
    }

    function renderSelection(target, startDate, endDate) {
        if (!target) {
            return;
        }

        if (!startDate && !endDate) {
            target.textContent = '';
            target.classList.add('is-empty');
            return;
        }

        var units = 1;
        if (startDate && endDate) {
            var start = parseYmd(startDate);
            var end = parseYmd(endDate);
            if (start && end) {
                var diff = Math.round((end.getTime() - start.getTime()) / 86400000);
                units = config.billingMode === 'night' ? Math.max(1, diff) : Math.max(1, diff + 1);
            }
        }

        var label = config.i18n.selectionReady + ' ' + humanDate(startDate || endDate);
        if (endDate && endDate !== startDate) {
            label += ' ' + config.i18n.rangeSeparator + ' ' + humanDate(endDate);
        }
        label += ' · ' + unitLabel(units);

        target.textContent = label;
        target.classList.remove('is-empty');
    }

    function updateVariationId(surface) {
        var variationForm = surface.closest('form.variations_form') || document.querySelector('form.variations_form');
        var variationInput = variationForm ? variationForm.querySelector('input.variation_id') : document.querySelector('input.variation_id');
        var hiddenVariation = surface.querySelector('.devawbrentbk-hidden-variation-id');
        if (!hiddenVariation) {
            return 0;
        }

        var variationId = variationInput ? parseInt(variationInput.value || '0', 10) : 0;
        if (Number.isNaN(variationId)) {
            variationId = 0;
        }

        hiddenVariation.value = variationId > 0 ? String(variationId) : '';
        return variationId;
    }

    function initSurface(surface) {
        var calendarEl = surface.querySelector('[data-devawbrentbk-calendar]');
        var feedback = surface.querySelector('[data-devawbrentbk-feedback]');
        var selection = surface.querySelector('[data-devawbrentbk-selection]');
        var hiddenStart = surface.querySelector('.devawbrentbk-hidden-start-date');
        var hiddenEnd = surface.querySelector('.devawbrentbk-hidden-end-date');
        var requiresVariation = surface.getAttribute('data-devawbrentbk-requires-variation') === 'yes';
        var productId = parseInt(surface.getAttribute('data-devawbrentbk-product-id') || String(config.productId || '0'), 10);
        var addToCartForm = surface.closest('form.cart');

        if (!calendarEl || !feedback || !selection || !hiddenStart || !hiddenEnd || Number.isNaN(productId) || productId <= 0) {
            return;
        }

        var monthData = new Map();
        var monthMeta = new Map();
        var pendingMonths = new Set();
        var todayYmd = typeof config.todayYmd === 'string' ? config.todayYmd : formatYmd(new Date());
        var picker = null;
        var minUnits = Math.max(1, parseInt(config.minUnits, 10) || 1);

        function monthKeyFromDate(date) {
            return date.getFullYear() + '-' + pad(date.getMonth() + 1);
        }

        function variationIsReady() {
            return !requiresVariation || updateVariationId(surface) > 0;
        }

        function getDayInfo(ymd) {
            if (compareYmd(ymd, todayYmd) < 0) {
                return {
                    status: 'blocked',
                    available_qty: null,
                    reason_codes: ['past']
                };
            }

            if (!variationIsReady()) {
                return {
                    status: 'blocked',
                    available_qty: null,
                    reason_codes: ['variation_required']
                };
            }

            var key = ymd.slice(0, 7);
            if (!monthData.has(key)) {
                return null;
            }

            var days = monthData.get(key);
            return days && Object.prototype.hasOwnProperty.call(days, ymd) ? days[ymd] : null;
        }

        function isBlockedDate(ymd) {
            var info = getDayInfo(ymd);
            return !!(info && info.status === 'blocked');
        }

        function proposedRangeIsSelectable(startDate, endDate) {
            if (!startDate || !endDate) {
                return true;
            }

            var normalizedStartDate = compareYmd(startDate, endDate) <= 0 ? startDate : endDate;
            var normalizedEndDate = compareYmd(startDate, endDate) <= 0 ? endDate : startDate;
            var start = parseYmd(normalizedStartDate);
            var end = parseYmd(normalizedEndDate);
            if (!start || !end) {
                return false;
            }

            if (config.billingMode === 'night' && compareYmd(normalizedStartDate, normalizedEndDate) >= 0) {
                renderFeedback(feedback, config.i18n.sameDayNotAllowed, 'warning');
                return false;
            }

            var allowed = true;
            eachDate(start, end, function (date) {
                if (!allowed) {
                    return;
                }

                var ymd = formatYmd(date);
                if (config.billingMode === 'night' && ymd === normalizedEndDate) {
                    return;
                }

                if (isBlockedDate(ymd)) {
                    allowed = false;
                }
            });

            return allowed;
        }

        function selectedUnits() {
            if (!hiddenStart.value || !hiddenEnd.value) {
                return null;
            }

            var start = parseYmd(hiddenStart.value);
            var end = parseYmd(hiddenEnd.value);
            if (!start || !end) {
                return null;
            }

            var diff = Math.round((end.getTime() - start.getTime()) / 86400000);
            if (config.billingMode === 'night') {
                return diff > 0 ? diff : null;
            }

            return diff >= 0 ? diff + 1 : null;
        }

        function minimumUnitsAreSatisfied(showNotice) {
            var units = selectedUnits();
            if (units === null || units < minUnits) {
                if (showNotice && units !== null) {
                    renderFeedback(
                        feedback,
                        (config.i18n.minimumUnitsRequired || 'This booking requires at least %d units.').replace('%d', String(minUnits)),
                        'warning'
                    );
                }
                return false;
            }
            return true;
        }

        function selectionIsValid() {
            var units = selectedUnits();
            if (!variationIsReady() || units === null || units < minUnits || !selectionReadyForSubmit()) {
                return false;
            }

            var availableQty = selectedRangeAvailableQuantity();
            return availableQty === null || selectedQuantity() <= availableQty;
        }

        function emitSelectionChanged(source) {
            var allowedSources = ['init', 'dates', 'variation', 'quantity', 'clear'];
            if (allowedSources.indexOf(source) === -1) {
                source = 'dates';
            }

            surface.dispatchEvent(new CustomEvent('devawbrentbk_booking_selection_changed', {
                bubbles: true,
                detail: {
                    productId: productId,
                    variationId: updateVariationId(surface),
                    startDate: hiddenStart.value || '',
                    endDate: hiddenEnd.value || '',
                    billingMode: config.billingMode === 'night' ? 'night' : 'day',
                    units: selectedUnits(),
                    quantity: selectedQuantity(),
                    valid: selectionIsValid(),
                    source: source
                }
            }));

            surface.dispatchEvent(new CustomEvent('devawbrentbk_booking_context_changed', {
                bubbles: true,
                detail: {
                    bookingMode: 'date_range',
                    productId: productId,
                    variationId: updateVariationId(surface),
                    quantity: selectedQuantity(),
                    valid: selectionIsValid(),
                    source: source,
                    payload: {
                        startDate: hiddenStart.value || '',
                        endDate: hiddenEnd.value || '',
                        billingMode: config.billingMode === 'night' ? 'night' : 'day',
                        units: selectedUnits()
                    }
                }
            }));
        }

        function syncSelectionFromPicker(source, shouldEmit) {
            if (!picker) {
                return;
            }

            var selectedDates = Array.isArray(picker.selectedDates) ? picker.selectedDates.slice() : [];
            selectedDates.sort(function (left, right) {
                return left.getTime() - right.getTime();
            });

            var startDate = selectedDates[0] ? formatYmd(selectedDates[0]) : '';
            var endDate = selectedDates[1] ? formatYmd(selectedDates[1]) : '';

            if (config.billingMode === 'day' && startDate && !endDate) {
                endDate = startDate;
            }

            hiddenStart.value = startDate;
            hiddenEnd.value = endDate;
            renderSelection(selection, startDate, endDate);

            if (startDate && endDate) {
                renderFeedback(feedback, '', '');
            }

            if (shouldEmit !== false) {
                emitSelectionChanged(startDate || endDate ? (source || 'dates') : 'clear');
            }
        }

        function clearSelection(source, shouldEmit) {
            hiddenStart.value = '';
            hiddenEnd.value = '';
            renderSelection(selection, '', '');
            if (picker) {
                picker.clear({ silent: true });
            }

            if (shouldEmit !== false) {
                emitSelectionChanged(source || 'clear');
            }
        }

        function selectionReadyForSubmit() {
            if (!hiddenStart.value) {
                return false;
            }

            if (config.billingMode === 'night') {
                return !!hiddenEnd.value && hiddenEnd.value !== hiddenStart.value;
            }

            return !!hiddenEnd.value;
        }

        function selectedQuantity() {
            if (!addToCartForm) {
                return 1;
            }

            var quantityInput = addToCartForm.querySelector('input.qty[name="quantity"], input[name="quantity"], select[name="quantity"]');
            if (!quantityInput) {
                return 1;
            }

            var quantity = parseInt(quantityInput.value || '1', 10);
            return Number.isNaN(quantity) || quantity < 1 ? 1 : quantity;
        }

        function selectedRangeAvailableQuantity() {
            if (!hiddenStart.value || !hiddenEnd.value) {
                return null;
            }

            var normalizedStartDate = compareYmd(hiddenStart.value, hiddenEnd.value) <= 0 ? hiddenStart.value : hiddenEnd.value;
            var normalizedEndDate = compareYmd(hiddenStart.value, hiddenEnd.value) <= 0 ? hiddenEnd.value : hiddenStart.value;
            var start = parseYmd(normalizedStartDate);
            var end = parseYmd(normalizedEndDate);
            if (!start || !end) {
                return null;
            }

            var minAvailable = null;
            var hasKnownQuantity = false;

            eachDate(start, end, function (date) {
                var ymd = formatYmd(date);
                if (config.billingMode === 'night' && ymd === normalizedEndDate) {
                    return;
                }

                var availableQty = dayAvailableQuantity(getDayInfo(ymd));
                if (availableQty === null) {
                    return;
                }

                hasKnownQuantity = true;
                minAvailable = minAvailable === null ? availableQty : Math.min(minAvailable, availableQty);
            });

            return hasKnownQuantity ? minAvailable : null;
        }

        function quantityIsAllowedForSelection() {
            var availableQty = selectedRangeAvailableQuantity();
            if (availableQty === null) {
                return true;
            }

            if (selectedQuantity() <= availableQty) {
                return true;
            }

            renderFeedback(
                feedback,
                (config.i18n.quantityExceedsAvailability || 'Selected quantity exceeds the remaining availability for the selected dates. Available: %s.').replace('%s', String(availableQty)),
                'warning'
            );

            return false;
        }

        function fetchAvailabilityForMonth(viewDate) {
            if (!picker) {
                return Promise.resolve();
            }

            var range = monthRange(viewDate);
            var key = monthKeyFromDate(range.start);

            if (monthData.has(key) || pendingMonths.has(key)) {
                return Promise.resolve();
            }

            pendingMonths.add(key);

            var variationId = updateVariationId(surface);
            if (requiresVariation && variationId <= 0) {
                monthData.set(key, {});
                monthMeta.set(key, 1);
                pendingMonths.delete(key);
                picker.update({}, { silent: true });
                renderFeedback(feedback, config.i18n.selectVariation, 'info');
                return Promise.resolve();
            }

            var url = new URL(config.restUrl, window.location.origin);
            url.searchParams.set('product_id', String(productId));
            url.searchParams.set('variation_id', String(variationId));
            url.searchParams.set('range_start', formatYmd(range.start));
            url.searchParams.set('range_end', formatYmd(range.end));
            url.searchParams.set('quantity', '1');

            return window.fetch(url.toString(), {
                method: 'GET',
                credentials: 'same-origin'
            })
                .then(function (response) {
                    return response.json().then(function (payload) {
                        return {
                            ok: response.ok,
                            payload: payload
                        };
                    });
                })
                .then(function (result) {
                    if (!result.ok || !result.payload || !result.payload.data || !Array.isArray(result.payload.data.days)) {
                        throw new Error('invalid_response');
                    }

                    var mapped = {};
                    result.payload.data.days.forEach(function (day) {
                        if (!day || typeof day.date !== 'string') {
                            return;
                        }
                        mapped[day.date] = day;
                    });

                    monthData.set(key, mapped);
                    if (result.payload.data.effective_settings && typeof result.payload.data.effective_settings.min_units !== 'undefined') {
                        minUnits = Math.max(1, parseInt(result.payload.data.effective_settings.min_units, 10) || 1);
                    }
                    monthMeta.set(
                        key,
                        result.payload.data.effective_settings && typeof result.payload.data.effective_settings.effective_capacity_per_day !== 'undefined'
                            ? parseInt(result.payload.data.effective_settings.effective_capacity_per_day, 10) || 1
                            : 1
                    );
                    renderFeedback(feedback, '', '');
                    picker.update({}, { silent: true });
                })
                .catch(function () {
                    monthData.set(key, {});
                    monthMeta.set(key, 1);
                    renderFeedback(feedback, config.i18n.requestFailed, 'error');
                })
                .finally(function () {
                    pendingMonths.delete(key);
                });
        }

        function fetchAvailabilityAround(viewDate) {
            var current = new Date(viewDate.getFullYear(), viewDate.getMonth(), 1);
            var previous = new Date(viewDate.getFullYear(), viewDate.getMonth() - 1, 1);
            var next = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 1);

            return Promise.all([
                fetchAvailabilityForMonth(previous),
                fetchAvailabilityForMonth(current),
                fetchAvailabilityForMonth(next)
            ]).then(function () {
                if (picker) {
                    picker.update({}, { silent: true });
                }
            });
        }

        function availabilityTag(dayInfo) {
            if (!showRemainingAvailabilityIsEnabled()) {
                return '';
            }

            var availableQty = dayAvailableQuantity(dayInfo);
            if (availableQty === null || availableQty <= 0) {
                return '';
            }

            var label = remainingAvailabilityLabel(availableQty);
            return '<span class="devawbrentbk-day-capacity" aria-label="' + escapeHtml(label) + '">' + escapeHtml(label) + '</span>';
        }

        picker = new AirDatepicker(calendarEl, {
            inline: true,
            range: true,
            multipleDatesSeparator: ' ' + config.i18n.rangeSeparator + ' ',
            autoClose: false,
            dateFormat: 'yyyy-MM-dd',
            locale: config.calendarLocale || undefined,
            firstDay: config.calendarLocale && typeof config.calendarLocale.firstDay !== 'undefined' ? config.calendarLocale.firstDay : 1,
            navTitles: {
                days: 'MMMM, <i>yyyy</i>',
                months: 'yyyy',
                years: 'yyyy1 - yyyy2'
            },
            minDate: parseYmd(todayYmd) || undefined,
            onBeforeSelect: function (_context) {
                var selectedDates = Array.isArray(picker.selectedDates) ? picker.selectedDates.slice() : [];
                if (selectedDates.length !== 1) {
                    return true;
                }

                var startDate = formatYmd(selectedDates[0]);
                var endDate = formatYmd(_context.date);
                return proposedRangeIsSelectable(startDate, endDate);
            },
            onChangeViewDate: function () {
                fetchAvailabilityAround(picker.viewDate);
            },
            onRenderCell: function (context) {
                var date = context && context.date ? context.date : null;
                var cellType = context && context.cellType ? context.cellType : '';
                if (cellType !== 'day' || !date) {
                    return {};
                }

                var ymd = formatYmd(date);
                var dayInfo = getDayInfo(ymd);
                var classes = ['devawbrentbk-day'];
                var disabled = false;
                var title = '';

                if (compareYmd(ymd, todayYmd) < 0) {
                    classes.push('is-unavailable', 'is-past');
                    disabled = true;
                    title = config.i18n.unavailable || 'Unavailable';
                } else if (!dayInfo) {
                    classes.push('is-loading');
                    disabled = true;
                    title = config.i18n.loading || 'Loading availability…';
                } else if (dayInfo.status === 'blocked') {
                    classes.push('is-unavailable');
                    disabled = true;
                    title = config.i18n.unavailable || 'Unavailable';
                } else if (dayInfo.status === 'limited') {
                    classes.push('is-limited');
                    title = config.i18n.limited || 'Limited';
                } else {
                    classes.push('is-available');
                    title = config.i18n.available || 'Available';
                }

                // Mark only dates strictly between two confirmed selections.
                // Air Datepicker also applies -in-range- to hover previews, so that
                // class alone cannot identify a completed booking selection.
                if (!disabled && picker && Array.isArray(picker.selectedDates) && picker.selectedDates.length === 2) {
                    var firstDate = formatYmd(picker.selectedDates[0]);
                    var secondDate = formatYmd(picker.selectedDates[1]);
                    var rangeStart = compareYmd(firstDate, secondDate) <= 0 ? firstDate : secondDate;
                    var rangeEnd = compareYmd(firstDate, secondDate) <= 0 ? secondDate : firstDate;

                    if (compareYmd(ymd, rangeStart) > 0 && compareYmd(ymd, rangeEnd) < 0) {
                        classes.push('is-confirmed-range-interior');
                    }
                }

                return {
                    disabled: disabled,
                    classes: classes.join(' '),
                    attrs: {
                        title: title,
                        'aria-disabled': disabled ? 'true' : 'false'
                    },
                    html: '<span class="devawbrentbk-day-number">' + date.getDate() + '</span>' + availabilityTag(dayInfo)
                };
            },
            onSelect: function (_context) {
                syncSelectionFromPicker('dates', true);
                // Refresh custom day classes after selecting/clearing either endpoint.
                picker.update({}, { silent: true });
                if (selectionReadyForSubmit()) {
                    minimumUnitsAreSatisfied(true);
                }
            }
        });

        updateVariationId(surface);
        renderSelection(selection, '', '');
        renderFeedback(feedback, requiresVariation ? config.i18n.selectVariation : '', requiresVariation ? 'info' : '');
        emitSelectionChanged('init');
        fetchAvailabilityAround(picker.viewDate);

        if (addToCartForm) {
            var quantityInput = addToCartForm.querySelector('input.qty[name="quantity"], input[name="quantity"], select[name="quantity"]');
            if (quantityInput) {
                ['input', 'change'].forEach(function (eventName) {
                    quantityInput.addEventListener(eventName, function () {
                        if (hiddenStart.value && hiddenEnd.value) {
                            quantityIsAllowedForSelection();
                        }
                        emitSelectionChanged('quantity');
                    });
                });
            }

            addToCartForm.addEventListener('submit', function (event) {
                updateVariationId(surface);
                syncSelectionFromPicker('dates', false);

                if (requiresVariation && updateVariationId(surface) <= 0) {
                    event.preventDefault();
                    renderFeedback(feedback, config.i18n.selectVariation, 'warning');
                    return;
                }

                if (!selectionReadyForSubmit()) {
                    event.preventDefault();
                    renderFeedback(feedback, config.i18n.selectionRequired, 'error');
                    return;
                }

                if (!minimumUnitsAreSatisfied(true)) {
                    event.preventDefault();
                    return;
                }

                if (!quantityIsAllowedForSelection()) {
                    event.preventDefault();
                }
            });
        }

        calendarEl.addEventListener('click', function (event) {
            var target = event.target;
            if (target && target.closest && target.closest('.air-datepicker-nav--action, .air-datepicker-nav--title')) {
                window.setTimeout(function () {
                    fetchAvailabilityAround(picker.viewDate);
                }, 0);
            }
        });

        var variationForm = surface.closest('form.variations_form') || document.querySelector('form.variations_form');
        if (variationForm) {
            var refreshForVariationChange = function () {
                minUnits = Math.max(1, parseInt(config.minUnits, 10) || 1);
                monthData.clear();
                monthMeta.clear();
                clearSelection('clear', true);
                updateVariationId(surface);
                emitSelectionChanged('variation');
                fetchAvailabilityAround(picker.viewDate);
            };

            variationForm.addEventListener('change', function (event) {
                var target = event.target;
                if (target && target.matches && (target.matches('select') || target.matches('input.variation_id'))) {
                    window.setTimeout(refreshForVariationChange, 0);
                }
            });

            if (window.jQuery) {
                window.jQuery(variationForm).on('woocommerce_variation_has_changed found_variation hide_variation', function () {
                    window.setTimeout(refreshForVariationChange, 0);
                });
            }
        }
    }

    function boot() {
        config = resolveConfigFromSurface();
        if (!config || !config.restUrl) {
            return;
        }

        var surfaces = document.querySelectorAll('.devawbrentbk-booking-surface');
        surfaces.forEach(initSurface);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();