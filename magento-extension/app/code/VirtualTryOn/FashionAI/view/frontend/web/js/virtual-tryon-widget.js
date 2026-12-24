define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        if (!config || !config.eligible) {
            return;
        }

        const state = {
            views: { FRONT: null, BACK: null, SIDE_1: null, SIDE_2: null },
            sessionToken: null,
            pollTimer: null
        };

        const $modal = $('#vto-modal');
        const $errorBox = $('#vto-error-box');

        $('#vto-product-name').text(config.productName + ' (' + config.sku + ')');
        $('#vto-product-meta').text((config.classification || '') + (config.garmentCategory ? ' · ' + config.garmentCategory : ''));

        const $sizeSelect = $('#vto-size-select');
        (config.availableSizes || ['XS', 'S', 'M', 'L', 'XL', 'XXL']).forEach(function (sz) {
            $sizeSelect.append($('<option>', { value: sz, text: sz }));
        });

        function showError(msg) {
            let $container = $('#vto-toast-container');
            if (!$container.length) {
                $container = $('<div id="vto-toast-container" class="vto-toast-container" aria-live="assertive"></div>').appendTo('body');
            }
            const $toast = $('<div class="vto-toast vto-toast-error" role="alert">')
                .append($('<div class="vto-toast-body">')
                    .append($('<strong class="vto-toast-title">').text('Virtual Try-On Error'))
                    .append($('<p class="vto-toast-msg">').text(msg)))
                .append($('<button type="button" class="vto-toast-close" aria-label="Dismiss">&times;</button>').on('click', function () {
                    $toast.remove();
                }));

            $container.append($toast);
            setTimeout(function () {
                $toast.fadeOut(250, function () { $toast.remove(); });
            }, 6500);
        }

        function clearError() {
            $errorBox.text('').prop('hidden', true);
        }

        function apiCall(path, method, data) {
            return $.ajax({
                url: config.apiBase + path,
                type: method,
                contentType: 'application/json',
                data: data ? JSON.stringify(data) : undefined
            });
        }

        $('#vto-open-btn').on('click', function () {
            clearError();
            $modal.addClass('is-open').attr('aria-hidden', 'false');
        });

        $('#vto-close-btn, .vto-modal-backdrop').on('click', function () {
            $modal.removeClass('is-open').attr('aria-hidden', 'true');
            if (state.pollTimer) {
                clearInterval(state.pollTimer);
            }
        });

        $('.vto-file-input').on('change', function (e) {
            clearError();
            const file = e.target.files[0];
            const viewKey = $(this).data('view');
            if (!file) {
                return;
            }
            if (file.size > config.maxImageSizeMb * 1024 * 1024) {
                showError('Image exceeds maximum allowed size of ' + config.maxImageSizeMb + ' MB.');
                return;
            }
            const reader = new FileReader();
            reader.onload = function (ev) {
                const dataUrl = ev.target.result;
                state.views[viewKey] = dataUrl;
                state.sessionToken = null;
                $('#vto-preview-' + viewKey).html($('<img>', { src: dataUrl, alt: viewKey }));
            };
            reader.readAsDataURL(file);
        });

        function uploadCustomerImages() {
            clearError();
            if (config.requireConsent && !$('#vto-consent-checkbox').is(':checked')) {
                showError('Please accept the privacy consent before uploading photographs.');
                return $.Deferred().reject().promise();
            }
            const missing = Object.keys(state.views).filter(function (k) { return !state.views[k]; });
            if (missing.length > 0) {
                showError('Please upload all 4 customer views: ' + missing.join(', '));
                return $.Deferred().reject().promise();
            }

            $('#vto-photo-status').text('Validating photographs...');
            return apiCall('/customer-images', 'POST', {
                consentAccepted: $('#vto-consent-checkbox').is(':checked'),
                modelCategory: $('#vto-model-category').val(),
                frontImageBase64: state.views.FRONT,
                backImageBase64: state.views.BACK,
                side1ImageBase64: state.views.SIDE_1,
                side2ImageBase64: state.views.SIDE_2
            }).done(function (res) {
                if (res && res.success) {
                    state.sessionToken = res.session_token;
                    $('#vto-photo-status').text('All 4 views validated.');
                } else {
                    $('#vto-photo-status').text('');
                    showError((res && res.message) || 'Photograph validation failed.');
                }
            }).fail(function () {
                $('#vto-photo-status').text('');
                showError('Unable to validate photographs with server.');
            });
        }

        $('#vto-validate-photos-btn').on('click', uploadCustomerImages);

        $('#vto-recommend-size-btn').on('click', function () {
            clearError();
            apiCall('/size/recommend', 'POST', {
                productId: config.productId,
                chestCm: parseFloat($('#vto-chest').val()) || null,
                waistCm: parseFloat($('#vto-waist').val()) || null,
                heightCm: parseFloat($('#vto-height').val()) || null,
                weightKg: parseFloat($('#vto-weight').val()) || null
            }).done(function (res) {
                if (res && res.success) {
                    $sizeSelect.val(res.recommended_size);
                    const est = res.is_estimate ? ' (Estimate)' : '';
                    $('#vto-size-result')
                        .text('Recommended Size: ' + res.recommended_size + est + ' — ' + res.reason)
                        .prop('hidden', false);
                } else {
                    showError((res && res.reason) || 'Unable to recommend size.');
                }
            }).fail(function () {
                showError('Size recommendation service unavailable.');
            });
        });

        function pollJob(jobId) {
            state.pollTimer = setInterval(function () {
                apiCall('/jobs/' + encodeURIComponent(jobId), 'GET').done(function (job) {
                    $('#vto-progress-fill').css('width', (job.progress_percent || 25) + '%');
                    $('#vto-progress-text').text('Status: ' + job.status + ' (' + (job.progress_percent || 0) + '%)');

                    if (job.status === 'COMPLETED') {
                        clearInterval(state.pollTimer);
                        apiCall('/jobs/' + encodeURIComponent(jobId) + '/result', 'GET').done(function (res) {
                            $('#vto-progress-wrap').prop('hidden', true);
                            if (res && res.success && res.result_image_base64) {
                                $('#vto-original-img').attr('src', state.views.FRONT);
                                $('#vto-generated-img').attr('src', 'data:image/png;base64,' + res.result_image_base64);
                                if (res.multi_view_limitation_note) {
                                    $('#vto-limitation-note').text(res.multi_view_limitation_note).prop('hidden', false);
                                }
                                $('#vto-result-section').prop('hidden', false);
                            } else {
                                showError((res && res.message) || 'Try-on result unavailable.');
                            }
                        });
                    } else if (job.status === 'FAILED') {
                        clearInterval(state.pollTimer);
                        $('#vto-progress-wrap').prop('hidden', true);
                        showError(job.message || 'Virtual try-on failed.');
                    }
                });
            }, 1500);
        }

        function startTryon() {
            clearError();
            const run = function () {
                $('#vto-progress-wrap').prop('hidden', false);
                $('#vto-progress-fill').css('width', '15%');
                $('#vto-progress-text').text('Initiating virtual try-on...');
                apiCall('/tryon', 'POST', {
                    productId: config.productId,
                    sessionToken: state.sessionToken,
                    modelCategory: $('#vto-model-category').val(),
                    selectedSize: $sizeSelect.val()
                }).done(function (job) {
                    if (job && job.success && job.job_id) {
                        pollJob(job.job_id);
                    } else {
                        $('#vto-progress-wrap').prop('hidden', true);
                        showError((job && job.message) || 'Unable to start virtual try-on.');
                    }
                }).fail(function () {
                    $('#vto-progress-wrap').prop('hidden', true);
                    showError('Virtual try-on request failed.');
                });
            };

            if (!state.sessionToken) {
                uploadCustomerImages().done(function (res) {
                    if (res && res.success) {
                        run();
                    }
                });
            } else {
                run();
            }
        }

        $('#vto-start-tryon-btn, #vto-retry-btn').on('click', startTryon);

        $('#vto-get-recs-btn').on('click', function () {
            clearError();
            apiCall('/recommendations', 'POST', {
                modelCategory: $('#vto-model-category').val(),
                sizePreference: $sizeSelect.val(),
                productCategory: config.garmentCategory
            }).done(function (res) {
                const $list = $('#vto-recs-list').empty();
                const items = (res && res.recommendations) || [];
                if (items.length === 0) {
                    $list.text('No compatible recommendations found.');
                } else {
                    items.forEach(function (item) {
                        const $card = $('<div class="vto-rec-card">')
                            .append($('<strong>').text(item.name))
                            .append($('<div>').text('SKU: ' + item.sku + ' · $' + item.price))
                            .append($('<a>', { href: item.url, text: 'View Product' }));
                        $list.append($card);
                    });
                }
                $('#vto-recs-section').prop('hidden', false);
            });
        });
    };
});
