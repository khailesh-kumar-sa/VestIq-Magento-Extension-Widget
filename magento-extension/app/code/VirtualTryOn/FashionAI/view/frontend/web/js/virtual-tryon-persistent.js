define(['jquery'], function ($) {
    'use strict';

    function showPopupNotification(message, type) {
        let $container = $('#vto-toast-container');
        if (!$container.length) {
            $container = $('<div id="vto-toast-container" class="vto-toast-container" aria-live="assertive"></div>').appendTo('body');
        }
        const isError = type !== 'success';
        const $toast = $('<div class="vto-toast ' + (isError ? 'vto-toast-error' : 'vto-toast-success') + '" role="alert">')
            .append($('<div class="vto-toast-body">')
                .append($('<strong class="vto-toast-title">').text(isError ? 'Virtual Try-On Error' : 'Virtual Try-On'))
                .append($('<p class="vto-toast-msg">').text(message)))
            .append($('<button type="button" class="vto-toast-close" aria-label="Dismiss">&times;</button>').on('click', function () {
                $toast.remove();
            }));

        $container.append($toast);
        setTimeout(function () {
            $toast.fadeOut(250, function () { $toast.remove(); });
        }, 6500);
    }

    return function (config) {
        if (!config || !config.enabled) {
            return;
        }

        const $drawer = $('#vto-global-drawer');
        let filtersLoaded = false;

        function loadDynamicFilters() {
            if (filtersLoaded) {
                return;
            }
            $.ajax({
                url: config.apiBase + '/catalogue-filters',
                type: 'GET'
            }).done(function (res) {
                if (!res || !res.success) {
                    return;
                }
                filtersLoaded = true;
                const $cat = $('#vto-global-category');
                const $col = $('#vto-global-color');
                const $sz = $('#vto-global-size');

                (res.categories || []).forEach(function (c) {
                    $cat.append($('<option>', { value: c, text: c.charAt(0).toUpperCase() + c.slice(1) }));
                });
                (res.colors || []).forEach(function (c) {
                    $col.append($('<option>', { value: c, text: c }));
                });
                (res.sizes || []).forEach(function (s) {
                    $sz.append($('<option>', { value: s, text: s }));
                });
            }).fail(function () {
                showPopupNotification('Could not load store catalogue filters.', 'error');
            });
        }

        $('#vto-floating-launcher').on('click', function () {
            const $productOpenBtn = $('#vto-open-btn');
            if (config.isProductPage && config.productEligible && $productOpenBtn.length) {
                $productOpenBtn.trigger('click');
                return;
            }
            loadDynamicFilters();
            $drawer.addClass('is-open').attr('aria-hidden', 'false');
        });

        $('#vto-global-close, #vto-global-drawer .vto-modal-backdrop').on('click', function () {
            $drawer.removeClass('is-open').attr('aria-hidden', 'true');
        });

        $('#vto-global-find-btn').on('click', function () {
            const $list = $('#vto-global-recs').text('Searching store catalogue...');
            $.ajax({
                url: config.apiBase + '/recommendations',
                type: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({
                    modelCategory: $('#vto-global-model').val(),
                    productCategory: $('#vto-global-category').val() || null,
                    colorPreference: $('#vto-global-color').val() || null,
                    sizePreference: $('#vto-global-size').val() || null
                })
            }).done(function (res) {
                if (res && res.success === false) {
                    $list.empty();
                    showPopupNotification(res.message || 'Unable to load recommendations.', 'error');
                    return;
                }
                $list.empty();
                const items = (res && res.recommendations) || [];
                if (!items.length) {
                    $list.text('No compatible products found in catalogue for these filters.');
                    return;
                }
                items.forEach(function (item) {
                    const badge = item.tryon_eligible ? 'Virtual Try-On Ready' : 'Catalogue Item';
                    const $card = $('<div class="vto-rec-card">')
                        .append($('<strong>').text(item.name))
                        .append($('<div>').text('SKU: ' + item.sku + ' · ' + badge))
                        .append(item.color ? $('<div>').text('Colour: ' + item.color) : null)
                        .append($('<a>', { href: item.url, text: 'Open Product' }));
                    $list.append($card);
                });
            }).fail(function () {
                $list.empty();
                showPopupNotification('Unable to connect to store recommendation service.', 'error');
            });
        });
    };
});
