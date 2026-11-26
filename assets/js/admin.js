/**
 * Shotgun Golf Pro - Admin Operational Scripts
 * "From registration to the 18th hole."
 */

window.shotgun_pro_admin = window.shotgun_pro_admin || {};

jQuery(function ($) {
    const shotgun_pro_admin = window.shotgun_pro_admin;

    // 1. One-Click AJAX Check-In
    $('.btn-toggle-checkin').on('click', function () {
        const $btn = $(this);
        const regId = $btn.data('id');
        const currentChecked = $btn.data('checked') === 1;
        const newChecked = currentChecked ? 0 : 1;

        $btn.prop('disabled', true).text('Updating...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_toggle_checkin',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
            checked: newChecked,
        }, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $btn.data('checked', newChecked);
                const $row = $btn.closest('tr');
                const $icon = $row.find('td:first .dashicons');

                if (newChecked === 1) {
                    $btn.removeClass('button-primary').addClass('button-secondary').text('Checked In');
                    $row.addClass('row-checked-in');
                    $icon.removeClass('dashicons-marker text-muted').addClass('dashicons-yes-alt text-success');
                } else {
                    $btn.removeClass('button-secondary').addClass('button-primary').text('Check In');
                    $row.removeClass('row-checked-in');
                    $icon.removeClass('dashicons-yes-alt text-success').addClass('dashicons-marker text-muted');
                }
            } else {
                alert('Failed to update check-in status.');
            }
        });
    });

    // 1b. One-Click AJAX Toggle Payment Status (Check Received)
    $(document).on('click', '.btn-toggle-payment', function () {
        const $btn = $(this);
        const regId = $btn.data('id');
        const isPaid = $btn.data('paid') === 1;
        let checkNumber = '';

        if (!isPaid) {
            const entered = prompt('Check Payment Collection:\nEnter physical Check # or transaction memo (or click OK to record on file):', '');
            if (entered === null) {
                return; // User canceled
            }
            checkNumber = entered.trim();
        }

        $btn.prop('disabled', true).text('Updating...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_toggle_payment_status',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
            check_number: checkNumber
        }, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                const cell = $btn.closest('.col-payment-cell');
                const badge = cell.find('.badge-payment-status');
                if (res.data.is_paid) {
                    $btn.data('paid', 1)
                        .removeClass('button-primary')
                        .css({ background: '', borderColor: '' })
                        .text('Mark Unpaid');
                    const checkLabel = res.data.check_number ? ('Check #' + res.data.check_number + ' Paid') : 'Check Paid';
                    badge.css({ background: '#dcfce7', color: '#166534', fontWeight: '600' })
                         .text('✓ ' + checkLabel + ' ($' + res.data.amount_fmt + ')');

                    if (res.data.receipt_sent) {
                        alert('✓ Payment Recorded! Official 501(c)(3) Tax Receipt & Roster Link emailed to ' + res.data.recipient + '.');
                    }
                } else {
                    $btn.data('paid', 0)
                        .addClass('button-primary')
                        .css({ background: '#166534', borderColor: '#166534' })
                        .text('Received Check');
                    badge.css({ background: '#fef3c7', color: '#92400e', fontWeight: '700' })
                         .text('⏳ Check Due ($' + res.data.amount_fmt + ')');
                }
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to update payment status.');
                $btn.text(isPaid ? 'Mark Unpaid' : 'Received Check');
            }
        });
    });

    // 1c. Resend 501(c)(3) Tax Receipt & Roster Link Email
    $(document).on('click', '.btn-resend-tax-receipt', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const regId = $btn.data('id');
        if (!confirm('Email official 501(c)(3) charitable tax receipt & roster link to the purchaser on file?')) {
            return;
        }

        const originalText = $btn.text();
        $btn.text('Sending...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_resend_tax_receipt',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            $btn.text(originalText);
            if (res.success) {
                alert('✓ ' + res.data.message);
            } else {
                alert('Error: ' + (res.data && res.data.message ? res.data.message : 'Failed to dispatch tax receipt.'));
            }
        });
    });

    // 2. Starting Hole Auto-Save
    $('.starting-hole-input').on('change', function () {
        const $input = $(this);
        const regId = $input.data('id');
        const holeVal = $input.val().trim();

        $input.css('background-color', '#fff9c4');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_save_hole',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
            hole: holeVal,
        }, function (res) {
            if (res.success) {
                $input.css('background-color', '#e8f5e9');
                setTimeout(() => $input.css('background-color', '#fff'), 1000);
            } else {
                $input.css('background-color', '#ffebee');
            }
        });
    });

    // 3. Live Roster Table Search Filter
    $('#rosterSearch').on('keyup', function () {
        const query = $(this).val().toLowerCase();
        $('#rosterTable tbody tr.roster-row').each(function () {
            const text = $(this).text().toLowerCase();
            $(this).toggle(text.indexOf(query) > -1);
        });
    });

    // 4. Solo Golfer Pairing Engine Interactions
    function updateSelectedGolfersCount() {
        const checkedCount = $('.unpaired-cb:checked:not(:disabled)').length;
        $('#selectedGolfersCount').text(checkedCount);
        $('#btnGroupSelectedGolfers').prop('disabled', checkedCount < 2);
    }

    $('#selectAllUnpaired').on('change', function () {
        const isChecked = $(this).is(':checked');
        $('.unpaired-cb:not(:disabled)').prop('checked', isChecked);
        updateSelectedGolfersCount();
    });

    $(document).on('change', '.unpaired-cb', function () {
        updateSelectedGolfersCount();
    });

    $('#btnGroupSelectedGolfers').on('click', function () {
        const $btn = $(this);
        const selectedIds = $('.unpaired-cb:checked:not(:disabled)').map(function () {
            return $(this).val();
        }).get();

        if (selectedIds.length < 2) {
            alert('Please select at least 2 golfers to group into a House Foursome.');
            return;
        }

        const groupName = $('#houseTeamNameInput').val().trim() || 'House Team #1';
        const startingHole = $('#houseStartingHoleInput').val().trim();

        $btn.prop('disabled', true).text('Grouping...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_group_solo_golfers',
            nonce: shotgun_pro_admin.nonce,
            reg_ids: selectedIds,
            group_name: groupName,
            hole: startingHole,
        }, function (res) {
            if (res.success) {
                alert(res.data.message || 'House Foursome created successfully!');
                window.location.reload();
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to group golfers.');
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-plus-alt2" style="margin-top:4px;"></span> Group Selected Golfers (<span id="selectedGolfersCount">' + selectedIds.length + '</span>)');
            }
        });
    });

    $(document).on('click', '.btn-ungroup-solo', function () {
        const $btn = $(this);
        const regId = $btn.data('id');

        if (!confirm('Are you sure you want to ungroup this golfer from their house foursome?')) {
            return;
        }

        $btn.prop('disabled', true).text('Ungrouping...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_ungroup_solo_golfers',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            if (res.success) {
                window.location.reload();
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to ungroup golfer.');
                $btn.prop('disabled', false).text('Ungroup');
            }
        });
    });

    // 5. Standby Waitlist Queue Operations
    $(document).on('click', '.btn-promote-waitlist', function () {
        const $btn = $(this);
        const regId = $btn.data('id');

        if (!confirm('Generate a private checkout invitation and email a 48-hour reservation hold to this applicant?')) {
            return;
        }

        $btn.prop('disabled', true).text('Sending Invite...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_promote_waitlist',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            $btn.prop('disabled', false).text('Resend Invite Link');
            if (res.success) {
                const row = $btn.closest('tr');
                row.find('td:eq(5)').html('<span class="badge" style="background:#dbeafe; color:#1e40af; font-weight:700; padding:3px 8px; border-radius:4px; font-size:11px;">✉ Invited (Hold Active)</span><div style="font-size:10px; color:#64748b; margin-top:2px;">Sent: ' + (res.data.invited_at || 'Just now') + '</div>');
                if (res.data.checkout_url) {
                    prompt('Checkout invitation sent! You may also copy the direct reservation hold URL below:', res.data.checkout_url);
                }
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to promote waitlist applicant.');
            }
        });
    });

    $(document).on('click', '.btn-convert-waitlist', function () {
        const $btn = $(this);
        const regId = $btn.data('id');

        if (!confirm('Convert this standby applicant directly into an active, paid tournament registration?')) {
            return;
        }

        $btn.prop('disabled', true).text('Converting...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_convert_waitlist',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            if (res.success) {
                alert(res.data.message || 'Waitlist entry converted to active registration!');
                window.location.reload();
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to convert waitlist entry.');
                $btn.prop('disabled', false).text('Convert to Active');
            }
        });
    });

    $(document).on('click', '.btn-delete-waitlist', function () {
        const $btn = $(this);
        const regId = $btn.data('id');

        if (!confirm('Permanently remove this applicant from the standby waitlist?')) {
            return;
        }

        $btn.prop('disabled', true).text('Removing...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_delete_waitlist',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            if (res.success) {
                $btn.closest('tr').fadeOut(300, function () {
                    $(this).remove();
                });
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to remove waitlist entry.');
                $btn.prop('disabled', false).text('Remove');
            }
        });
    });

    // 8. Send Roster Reminders to All Incomplete Teams
    $('#btnSendAllRosterReminders').on('click', function () {
        const $btn = $(this);
        if (!confirm('Send urgent roster completion reminder emails with 1-click portal links to all captains with incomplete teams?')) {
            return;
        }

        $btn.prop('disabled', true).text('Dispatching Reminders...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_send_roster_reminders',
            nonce: shotgun_pro_admin.nonce,
        }, function (res) {
            $btn.prop('disabled', false).html('<span class="dashicons dashicons-yes"></span> Reminders Dispatched!');
            if (res.success) {
                alert(res.data && res.data.message ? res.data.message : 'Reminders dispatched successfully!');
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to dispatch reminders.');
            }
        });
    });

    // 8b. Send Roster Reminder to Single Team Captain
    $(document).on('click', '.btn-send-single-roster-reminder', function () {
        const $btn = $(this);
        const regId = $btn.data('id');

        $btn.prop('disabled', true).text('Sending...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_send_roster_reminders',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            $btn.prop('disabled', false).text('Reminded ✓');
            if (res.success) {
                alert(res.data && res.data.message ? res.data.message : 'Reminder sent to captain!');
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to send reminder.');
            }
        });
    });

    function updateTeeSheetStatusBadges(regIds, sentAtLabel) {
        if (!Array.isArray(regIds) || !regIds.length) {
            return;
        }
        const suffix = sentAtLabel ? ' (' + sentAtLabel + ')' : '';
        regIds.forEach(function (id) {
            const $badge = $('.sgp-tee-sheet-status[data-id="' + id + '"]');
            if ($badge.length) {
                $badge
                    .css({ color: '#15803d', fontWeight: '700' })
                    .text('\u2713 Tee Sheet Sent' + suffix);
            }
        });
    }

    function runBulkTeeSheetDispatch($btn, onSuccessCloseModal) {
        const originalHtml = $btn.html();
        $btn.prop('disabled', true).text('Dispatching Tee Sheets...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_dispatch_fastpasses',
            nonce: shotgun_pro_admin.nonce,
        }, function (res) {
            if (res.success) {
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-yes"></span> Tee Sheets & FastPasses Dispatched!');
                if (res.data && res.data.sent_reg_ids) {
                    updateTeeSheetStatusBadges(res.data.sent_reg_ids, res.data.sent_at || '');
                }
                if (onSuccessCloseModal) {
                    $('#sgpTeeSheetPreviewModal').hide();
                }
                alert(res.data && res.data.message ? res.data.message : 'Tee sheets & FastPass tickets dispatched successfully!');
            } else {
                $btn.prop('disabled', false).html(originalHtml);
                alert(res.data && res.data.message ? res.data.message : 'Failed to dispatch Tee Sheets & FastPass tickets.');
            }
        }).fail(function () {
            $btn.prop('disabled', false).html(originalHtml);
            alert('Network error while dispatching tee sheets. Please try again.');
        });
    }

    // 9. Open & Confirm Starting Hole / Tee Sheet Preview Modal (Issue #11)
    $('#btnOpenTeeSheetBlastModal').on('click', function () {
        $('#sgpTeeSheetPreviewModal').css('display', 'flex');
    });

    $(document).on('click', '.sgp-close-tee-sheet-modal', function () {
        $('#sgpTeeSheetPreviewModal').hide();
    });

    $('#sgpTeeSheetPreviewModal').on('click', function (e) {
        if (e.target === this) {
            $(this).hide();
        }
    });

    $('#btnConfirmTeeSheetBlast').on('click', function () {
        runBulkTeeSheetDispatch($(this), true);
    });

    // 9a. Dispatch FastPass Tickets to All Players
    $('#btnSendAllFastpasses').on('click', function () {
        if (!confirm('Dispatch Starting Hole Assignments, Cart Staging, Live Scorecard links, Morning Itinerary & QR FastPass tickets to all registered golfers with emails on file?')) {
            return;
        }
        runBulkTeeSheetDispatch($(this), false);
    });

    // 9b. Send FastPass Tickets & Tee Sheet to Single Team
    $(document).on('click', '.btn-send-single-fastpass', function () {
        const $btn = $(this);
        const regId = $btn.data('id');

        $btn.prop('disabled', true).text('Sending...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_dispatch_fastpasses',
            nonce: shotgun_pro_admin.nonce,
            reg_id: regId,
        }, function (res) {
            $btn.prop('disabled', false).text('Pass Sent ✓');
            if (res.success) {
                updateTeeSheetStatusBadges([regId], res.data && res.data.sent_at ? res.data.sent_at : '');
                alert(res.data && res.data.message ? res.data.message : 'FastPass & Tee Sheet sent to team golfers!');
            } else {
                alert(res.data && res.data.message ? res.data.message : 'Failed to send FastPass tickets.');
            }
        });
    });

    // 9c. Dispatch Post-Tournament Thank You & Final Leaderboard Summary (Issue #12)
    $('#btnDispatchPostEventSummary').on('click', function () {
        const $btn = $(this);
        const eventId = $btn.data('event-id') || 0;
        const originalHtml = $btn.html();

        if (!confirm('Dispatch the Post-Tournament Thank You & Final Leaderboard Summary (total funds raised, podium winners, photo gallery & corporate sponsor strip) to all active golfers, captains, and sponsors?')) {
            return;
        }

        $btn.prop('disabled', true).text('Dispatching Summary...');

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_dispatch_post_event_summary',
            nonce: shotgun_pro_admin.nonce,
            event_id: eventId,
        }, function (res) {
            if (res.success) {
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-yes"></span> Summary Dispatched!');
                if (res.data && res.data.sent_at) {
                    $('#sgpPostEventSentAt').text(res.data.sent_at);
                }
                alert(res.data && res.data.message ? res.data.message : 'Post-tournament summary dispatched successfully!');
            } else {
                $btn.prop('disabled', false).html(originalHtml);
                alert(res.data && res.data.message ? res.data.message : 'Failed to dispatch post-tournament summary.');
            }
        }).fail(function () {
            $btn.prop('disabled', false).html(originalHtml);
            alert('Network error while dispatching summary email. Please try again.');
        });
    });

    // 10. Volunteer Kiosk PIN Management (Command Center & Settings)
    const $pinDisplay   = $('#adminKioskPinValue');
    const $btnToggle    = $('#btnToggleKioskPin');
    const $btnCopy      = $('#btnCopyKioskPin');
    const $btnReset     = $('#btnResetKioskPin');
    const $copyFeedback = $('#kioskPinCopyFeedback');
    const $modal        = $('#shotgunPinResetModal');
    const $modalInput   = $('#modalNewPinInput');
    const $modalError   = $('#modalPinError');
    const $btnModalRand = $('#btnModalRandomPin');
    const $btnModalDone = $('#btnModalConfirmPin');
    const $btnModalCanc = $('#btnModalCancelPin');

    // Toggle PIN Visibility on Command Center
    $btnToggle.on('click', function (e) {
        e.preventDefault();
        if (!$pinDisplay.length) return;
        const currentPin = String($pinDisplay.data('pin') || '');
        const isMasked   = $pinDisplay.text().includes('•');

        if (isMasked) {
            $pinDisplay.text(currentPin);
            $btnToggle.find('.dashicons').removeClass('dashicons-visibility').addClass('dashicons-hidden');
            $btnToggle.attr('title', 'Hide PIN');
        } else {
            $pinDisplay.text('••••');
            $btnToggle.find('.dashicons').removeClass('dashicons-hidden').addClass('dashicons-visibility');
            $btnToggle.attr('title', 'Show PIN');
        }
    });

    // Copy PIN to Clipboard
    $btnCopy.on('click', function (e) {
        e.preventDefault();
        if (!$pinDisplay.length) return;
        const currentPin = String($pinDisplay.data('pin') || '');
        if (!currentPin) return;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(currentPin).then(showCopySuccess).catch(() => {
                fallbackCopy(currentPin);
            });
        } else {
            fallbackCopy(currentPin);
        }
    });

    function showCopySuccess() {
        $copyFeedback.text('✓ Copied!').fadeIn(150);
        setTimeout(function () {
            $copyFeedback.fadeOut(300);
        }, 2000);
    }

    function fallbackCopy(text) {
        const temp = $('<input>');
        $('body').append(temp);
        temp.val(text).trigger('select');
        document.execCommand('copy');
        temp.remove();
        showCopySuccess();
    }

    function generateRandomPin() {
        return String(Math.floor(2000 + Math.random() * 7999));
    }

    // Open Reset PIN Modal
    $btnReset.on('click', function (e) {
        e.preventDefault();
        $modalError.hide().text('');
        $modalInput.val(generateRandomPin());
        $modal.css('display', 'flex');
        $modalInput.trigger('focus').trigger('select');
    });

    $btnModalRand.on('click', function (e) {
        e.preventDefault();
        $modalInput.val(generateRandomPin()).trigger('focus').trigger('select');
    });

    $btnModalCanc.on('click', function (e) {
        e.preventDefault();
        $modal.hide();
    });

    // Close modal on background click
    $modal.on('click', function (e) {
        if ($(e.target).is($modal)) {
            $modal.hide();
        }
    });

    // Confirm & Execute PIN Reset
    $btnModalDone.on('click', function (e) {
        e.preventDefault();
        const newPin = $modalInput.val().trim();

        if (!newPin || !/^[0-9]{4,8}$/.test(newPin)) {
            $modalError.text('Passcode must be 4 to 8 numeric digits.').show();
            return;
        }

        if (['1234', '0000', '1111', '12345678'].includes(newPin)) {
            $modalError.text('Trivial passcodes (like 1234 or 0000) are not permitted.').show();
            return;
        }

        $btnModalDone.prop('disabled', true).text('Updating...');
        $modalError.hide();

        $.post(shotgun_pro_admin.ajax_url, {
            action: 'golf_admin_reset_pin',
            nonce: shotgun_pro_admin.nonce,
            pin: newPin,
        }, function (res) {
            $btnModalDone.prop('disabled', false).text('Confirm & Update PIN');
            if (res.success && res.data && res.data.pin) {
                const updatedPin = String(res.data.pin);
                $pinDisplay.data('pin', updatedPin);

                if (!$pinDisplay.text().includes('•')) {
                    $pinDisplay.text(updatedPin);
                }

                $modal.hide();
                $copyFeedback.text('✓ PIN Reset!').fadeIn(150);
                setTimeout(function () {
                    $copyFeedback.fadeOut(300);
                }, 3000);
            } else {
                $modalError.text(res.data && res.data.message ? res.data.message : 'Failed to update PIN.').show();
            }
        }).fail(function () {
            $btnModalDone.prop('disabled', false).text('Confirm & Update PIN');
            $modalError.text('Server connection error. Please try again.').show();
        });
    });

    // Settings Page PIN Field Helpers
    const $settingsInput = $('#settingsStaffPinInput');
    const $btnToggleSet  = $('#btnToggleSettingsPin');
    const $btnGenSet     = $('#btnGenerateSettingsPin');

    if ($settingsInput.length) {
        $btnToggleSet.on('click', function (e) {
            e.preventDefault();
            const currentType = $settingsInput.attr('type');
            if (currentType === 'password') {
                $settingsInput.attr('type', 'text');
                $btnToggleSet.find('.dashicons').removeClass('dashicons-visibility').addClass('dashicons-hidden');
            } else {
                $settingsInput.attr('type', 'password');
                $btnToggleSet.find('.dashicons').removeClass('dashicons-hidden').addClass('dashicons-visibility');
            }
        });

        $btnGenSet.on('click', function (e) {
            e.preventDefault();
            const randomPin = generateRandomPin();
            $settingsInput.val(randomPin).attr('type', 'text');
            $btnToggleSet.find('.dashicons').removeClass('dashicons-visibility').addClass('dashicons-hidden');
            $settingsInput.trigger('focus').trigger('select');
        });
    }

    // Course Holes Par & Yardage Calculation
    function updateCourseSums() {
        var frontPar = 0, backPar = 0, frontYards = 0, backYards = 0;
        document.querySelectorAll('.sgp-hole-par').forEach(function(sel) {
            var val = parseInt(sel.value, 10) || 4;
            if (sel.getAttribute('data-nine') === 'front') frontPar += val;
            else backPar += val;
        });
        document.querySelectorAll('.sgp-hole-yards').forEach(function(inp) {
            var val = parseInt(inp.value, 10) || 0;
            if (inp.getAttribute('data-nine') === 'front') frontYards += val;
            else backYards += val;
        });
        var fpEl = document.getElementById('sgpFrontPar');
        var bpEl = document.getElementById('sgpBackPar');
        var fyEl = document.getElementById('sgpFrontYards');
        var byEl = document.getElementById('sgpBackYards');
        var totParEl = document.getElementById('sgpTotalParSummary');
        var totYdsEl = document.getElementById('sgpTotalYardsSummary');
        if (fpEl) fpEl.textContent = 'Par ' + frontPar;
        if (bpEl) bpEl.textContent = 'Par ' + backPar;
        if (fyEl) fyEl.textContent = frontYards + ' yds';
        if (byEl) byEl.textContent = backYards + ' yds';
        if (totParEl) totParEl.textContent = 'Par ' + (frontPar + backPar);
        if (totYdsEl) totYdsEl.textContent = (frontYards + backYards) + ' Yards';
    }

    if (document.querySelectorAll('.sgp-hole-par, .sgp-hole-yards').length) {
        document.querySelectorAll('.sgp-hole-par, .sgp-hole-yards').forEach(function(el) {
            el.addEventListener('change', updateCourseSums);
            el.addEventListener('input', updateCourseSums);
        });
        updateCourseSums();
    }

    var btnResetPar = document.getElementById('btnResetPar72');
    if (btnResetPar) {
        btnResetPar.addEventListener('click', function(e) {
            e.preventDefault();
            if (!confirm('Reset all 18 holes to standard Par 72 preset (four Par 3s, ten Par 4s, four Par 5s)?')) return;
            var defaultPars = [4, 4, 3, 5, 4, 4, 3, 4, 5, 4, 4, 3, 5, 4, 4, 4, 3, 5];
            var defaultYards = [390, 410, 165, 520, 380, 420, 175, 405, 535, 415, 375, 180, 510, 395, 430, 400, 160, 545];
            for (var h = 1; h <= 18; h++) {
                var parSel = document.querySelector('select[name="golf_course_holes[' + h + '][par]"]');
                var hcpInp = document.querySelector('input[name="golf_course_holes[' + h + '][hcp]"]');
                var ydsInp = document.querySelector('input[name="golf_course_holes[' + h + '][yards]"]');
                if (parSel) parSel.value = defaultPars[h - 1];
                if (hcpInp) hcpInp.value = h;
                if (ydsInp) ydsInp.value = defaultYards[h - 1];
            }
            updateCourseSums();
        });
    }

    // Add Package Tier Card in Admin Settings
    const addPkgBtn = document.getElementById('btnAddPackageTier');
    const pkgList = document.getElementById('golfPkgList');
    if (addPkgBtn && pkgList) {
        let nextIndex = document.querySelectorAll('.wp-golf-pkg-card').length + 1;
        addPkgBtn.addEventListener('click', function () {
            const newKey = 'custom_' + Date.now().toString(36);
            const card = document.createElement('div');
            card.className = 'wp-golf-pkg-card is-sponsor-tier';
            card.setAttribute('data-index', nextIndex);
            card.innerHTML = `
                <div class="wp-golf-pkg-header">
                    <div class="wp-golf-pkg-title-area">
                        <span class="dashicons dashicons-star-filled" style="color:#c99738; font-size:22px;"></span>
                        <h3>New Package Tier</h3>
                        <span class="badge" style="background:#f1f5f9; color:#334155; font-size:12px; font-weight:600;">$0.00</span>
                        <span class="badge badge-title" style="font-size:10px;">New</span>
                    </div>
                    <div style="display:flex; align-items:center; gap:6px;">
                        <button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, 'up');" title="Move Tier Up" style="min-height:28px; padding:0 8px; line-height:26px;">
                            <span class="dashicons dashicons-arrow-up-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>
                        </button>
                        <button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, 'down');" title="Move Tier Down" style="min-height:28px; padding:0 8px; line-height:26px;">
                            <span class="dashicons dashicons-arrow-down-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>
                        </button>
                        <button type="button" class="wp-golf-del-btn" onclick="this.closest('.wp-golf-pkg-card').remove(); if(window.sgpReindexBuilderLists) window.sgpReindexBuilderLists();">
                            <span class="dashicons dashicons-trash" style="font-size:14px; margin-top:2px;"></span> Remove
                        </button>
                    </div>
                </div>
                <div class="wp-golf-pkg-grid-fields">
                    <div class="wp-golf-field-box">
                        <label>Package Key / Slug</label>
                        <input type="text" name="packages[${nextIndex}][id]" value="${newKey}" required>
                    </div>
                    <div class="wp-golf-field-box" style="grid-column: span 2;">
                        <label>Display Title</label>
                        <input type="text" name="packages[${nextIndex}][name]" value="Special Sponsorship" required>
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Price ($ USD)</label>
                        <input type="number" step="0.01" name="packages[${nextIndex}][price]" value="1000.00" required>
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Promotional Badge</label>
                        <input type="text" name="packages[${nextIndex}][badge]" value="Featured" placeholder="e.g. Featured, VIP">
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Included Foursomes</label>
                        <input type="number" min="0" name="packages[${nextIndex}][foursomes]" value="1">
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Included Golfers</label>
                        <input type="number" min="0" name="packages[${nextIndex}][players]" value="4">
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Included Mulligans</label>
                        <input type="number" min="0" name="packages[${nextIndex}][mulligans]" value="4">
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Included Raffle Tickets</label>
                        <input type="number" min="0" name="packages[${nextIndex}][raffle_tickets]" value="2">
                    </div>
                    <div class="wp-golf-field-box">
                        <label>Tier Spot Limit (0 = Unlimited)</label>
                        <input type="number" min="0" max="500" name="packages[${nextIndex}][max_qty]" value="0">
                    </div>
                    <div class="wp-golf-field-box wp-golf-field-full">
                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer; text-transform:none; font-size:14px; font-weight:600; color:#123e25;">
                            <input type="checkbox" name="packages[${nextIndex}][is_sponsor]" value="1" checked>
                            <strong>Corporate Sponsorship Tier</strong> — Requires Company Name, Website URL, and Vector Logo upload at checkout.
                        </label>
                    </div>
                    <div class="wp-golf-field-box wp-golf-field-full">
                        <label>Short Summary Description</label>
                        <textarea name="packages[${nextIndex}][description]" rows="2">1 Foursome, Hole Signage, and Website recognition.</textarea>
                    </div>
                    <div class="wp-golf-field-box wp-golf-field-full">
                        <label>Feature Inclusions (One bullet per line)</label>
                        <textarea name="packages[${nextIndex}][features_raw]" rows="4" style="font-family:monospace;">1 Foursome Included (4 Players)&#10;1 Dedicated Hole Sign with Company Logo&#10;Logo on Website and Banners</textarea>
                    </div>
                </div>
            `;
            pkgList.appendChild(card);
            nextIndex++;
            if (window.sgpReindexBuilderLists) window.sgpReindexBuilderLists();
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    }

    // Add Custom Add-On / Contest Card in Pricing Builder
    window.sgpAddCustomAddon = window.sgpAddCustomAddon || function () {
        const addonsList = document.getElementById('golfAddonsList');
        if (!addonsList) return;
        const existingCards = addonsList.querySelectorAll('.wp-golf-addon-card');
        let maxIdx = 0;
        existingCards.forEach(function (el) {
            const idx = parseInt(el.getAttribute('data-addon-index') || '0', 10);
            if (idx >= maxIdx) maxIdx = idx + 1;
        });
        const nextAddonIndex = Math.max(existingCards.length + 1, maxIdx);
        const newAddonKey = 'addon_' + Date.now().toString(36);
        const card = document.createElement('div');
        card.className = 'wp-golf-pkg-card wp-golf-addon-card';
        card.setAttribute('data-addon-index', nextAddonIndex);
        card.style.marginBottom = '14px';
        card.style.padding = '16px';
        card.innerHTML = `
            <div class="wp-golf-pkg-header" style="margin-bottom:12px; padding-bottom:10px;">
                <div class="wp-golf-pkg-title-area">
                    <span class="dashicons dashicons-plus-alt2" style="color:#123e25; font-size:20px;"></span>
                    <h3 style="margin:0; font-size:15px;">New Custom Add-On</h3>
                    <span class="badge" style="background:#fef3c7; color:#78350f; border:1px solid #c99738; font-size:12px; font-weight:700;">$25.00</span>
                    <label style="margin-left:10px; font-size:12px; font-weight:600; color:#123e25; display:inline-flex; align-items:center; gap:5px; cursor:pointer;">
                        <input type="checkbox" name="addons[${nextAddonIndex}][enabled]" value="1" checked>
                        Active in Checkout
                    </label>
                </div>
                <button type="button" class="wp-golf-del-btn" onclick="this.closest('.wp-golf-addon-card').remove();">
                    <span class="dashicons dashicons-trash" style="font-size:14px; margin-top:2px;"></span> Remove
                </button>
            </div>
            <div class="wp-golf-pkg-grid-fields">
                <div class="wp-golf-field-box">
                    <label>Add-On ID / Slug</label>
                    <input type="text" name="addons[${nextAddonIndex}][id]" value="${newAddonKey}" required>
                </div>
                <div class="wp-golf-field-box" style="grid-column: span 2;">
                    <label>Display Title</label>
                    <input type="text" name="addons[${nextAddonIndex}][title]" value="Putting Contest Entry" required>
                </div>
                <div class="wp-golf-field-box">
                    <label>Price ($ USD)</label>
                    <input type="number" step="0.01" min="0" name="addons[${nextAddonIndex}][price]" value="25.00" required>
                </div>
                <div class="wp-golf-field-box">
                    <label>Selector Style</label>
                    <select name="addons[${nextAddonIndex}][type]">
                        <option value="counter" selected>Quantity Counter (- / +)</option>
                        <option value="checkbox">Single Opt-In Checkbox</option>
                    </select>
                </div>
                <div class="wp-golf-field-box">
                    <label>Max Quantity Limit</label>
                    <input type="number" min="1" max="200" name="addons[${nextAddonIndex}][max_qty]" value="10">
                </div>
                <div class="wp-golf-field-box">
                    <label>Check-In Ledger Credit</label>
                    <select name="addons[${nextAddonIndex}][tracks]">
                        <option value="custom" selected>Custom Item / Contest / Merch</option>
                        <option value="mulligans">Credits Mulligan Count</option>
                        <option value="raffles">Credits Raffle Ticket Count</option>
                    </select>
                </div>
                <div class="wp-golf-field-box">
                    <label>Units Credited per Item</label>
                    <input type="number" min="1" max="100" name="addons[${nextAddonIndex}][units_credited]" value="1">
                </div>
                <div class="wp-golf-field-box wp-golf-field-full">
                    <label>Subtitle / Description (Displayed below title in checkout modal)</label>
                    <input type="text" name="addons[${nextAddonIndex}][description]" value="$25 entry fee per golfer. Winner takes home the prize pot!">
                </div>
            </div>
        `;
        addonsList.appendChild(card);
        card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };
});

// Global Helpers for Admin Actions
window.runGolfLiveDiagnostics = function () {
    const btn = document.getElementById('btnRunDiagnostics');
    const btnText = document.getElementById('diagBtnText');
    const spin = document.getElementById('diagSpinIcon');
    const list = document.getElementById('golfDiagnosticsList');
    if (!btn || !list) return;

    btn.disabled = true;
    if (btnText) btnText.textContent = 'Testing Connections...';
    if (spin) spin.classList.add('spin');

    const data = new FormData();
    data.append('action', 'golf_run_diagnostics');
    const nonce = (window.shotgun_pro_admin && window.shotgun_pro_admin.nonce)
        ? window.shotgun_pro_admin.nonce
        : '';
    data.append('nonce', nonce);

    const ajaxUrl = (window.shotgun_pro_admin && window.shotgun_pro_admin.ajax_url)
        ? window.shotgun_pro_admin.ajax_url
        : (window.ajaxurl || '/wp-admin/admin-ajax.php');

    fetch(ajaxUrl, {
        method: 'POST',
        body: data
    })
    .then(res => res.json())
    .then(res => {
        btn.disabled = false;
        if (btnText) btnText.textContent = 'Run Live Diagnostics Now';
        if (spin) spin.classList.remove('spin');

        if (res.success && res.data && res.data.checks) {
            let html = '';
            Object.keys(res.data.checks).forEach(k => {
                const c = res.data.checks[k];
                const sColor = c.status === 'pass' ? '#166534' : (c.status === 'warning' ? '#b45309' : '#b91c1c');
                const sBg    = c.status === 'pass' ? '#f0fdf4' : (c.status === 'warning' ? '#fffbeb' : '#fef2f2');
                const sBorder= c.status === 'pass' ? '#bbf7d0' : (c.status === 'warning' ? '#fde68a' : '#fecaca');
                const bBg    = c.status === 'pass' ? '#166534' : (c.status === 'warning' ? '#d97706' : '#dc2626');
                html += `
                    <div class="diag-card" style="background: ${sBg}; border: 1px solid ${sBorder}; border-radius: 8px; padding: 14px 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <strong style="font-size: 14px; color: #0f172a;">${c.label}</strong>
                            <span class="badge" style="background: ${bBg}; color: #fff; font-size: 10px; padding: 2px 7px; border-radius: 4px; text-transform: uppercase;">
                                ${c.status}
                            </span>
                        </div>
                        <p style="margin: 0; font-size: 12px; color: ${sColor}; line-height: 1.4;">
                            ${c.message}
                        </p>
                    </div>
                `;
            });
            list.innerHTML = html;
        }
    })
    .catch(() => {
        btn.disabled = false;
        if (btnText) btnText.textContent = 'Run Live Diagnostics Now';
        if (spin) spin.classList.remove('spin');
    });
};

window.shotgunCopy = function (text, btn) {
    if (window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(text).then(function() {
            var orig = btn.innerText;
            btn.innerText = 'Copied!';
            setTimeout(function() { btn.innerText = orig; }, 1600);
        }).catch(function() {
            window.shotgunCopyFallback(text, btn);
        });
    } else {
        window.shotgunCopyFallback(text, btn);
    }
};

window.shotgunCopyFallback = function (text, btn) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try {
        document.execCommand('copy');
        var orig = btn.innerText;
        btn.innerText = 'Copied!';
        setTimeout(function() { btn.innerText = orig; }, 1600);
    } catch (e) {
        prompt('Copy to clipboard:', text);
    }
    document.body.removeChild(ta);
};

window.sgSwitchWizardGateway = function (method) {
    document.querySelectorAll('.sg-method-panel').forEach(function(el) {
        el.style.display = 'none';
    });
    var panel = document.getElementById('sgWizardPanel-' + method);
    if (panel) panel.style.display = 'block';

    document.querySelectorAll('.sg-gateway-choice').forEach(function(card) {
        var r = card.querySelector('input[type="radio"]');
        if (r && r.value === method) {
            card.style.borderColor = '#123e25';
            card.style.borderWidth = '2px';
            card.style.background = '#f8fafc';
        } else {
            card.style.borderColor = '#cbd5e1';
            card.style.borderWidth = '1px';
            card.style.background = '#ffffff';
        }
    });
};

window.sgpOpenLogoUploader = function (btn) {
    var wrap = btn.closest('.sgp-logo-uploader-wrap');
    if (!wrap) return;
    var input = wrap.querySelector('.sgp-logo-url-input');
    var previewBox = wrap.querySelector('.sgp-logo-preview-box');
    var clearBtn = wrap.querySelector('.sgp-btn-clear-logo');

    if (typeof wp === 'undefined' || !wp.media) {
        alert('WordPress Media Library is not available on this screen. You may paste a direct image URL into the text field.');
        return;
    }

    function applyLogoSelection(url) {
        if (!url) return;
        if (input) input.value = url;
        if (previewBox) {
            var img = previewBox.querySelector('img');
            if (img) img.src = url;
            previewBox.style.display = 'inline-flex';
        }
        if (clearBtn) clearBtn.style.display = 'inline-block';
    }

    var canCrop = !!(
        wp.media.controller &&
        wp.media.controller.Cropper &&
        typeof jQuery !== 'undefined' &&
        jQuery.fn &&
        jQuery.fn.imgAreaSelect
    );

    if (canCrop) {
        var cropFrame = wp.media({
            title: 'Select or Upload Organization / Tournament Logo (Recommended: 400×100 px or 300×300 px)',
            button: { text: 'Select & Crop' },
            library: { type: 'image' },
            multiple: false,
            states: [
                new wp.media.controller.Library({
                    title: 'Select or Upload Organization / Tournament Logo (Recommended: 400×100 px or 300×300 px)',
                    library: wp.media.query({ type: 'image' }),
                    multiple: false,
                    date: false,
                    priority: 20,
                    suggestedWidth: 400,
                    suggestedHeight: 100
                }),
                new wp.media.controller.Cropper({
                    imgSelectOptions: function (attachment) {
                        var realWidth = attachment.get('width') || 400;
                        var realHeight = attachment.get('height') || 100;
                        return {
                            handles: true,
                            keys: true,
                            instance: true,
                            persistent: true,
                            imageWidth: realWidth,
                            imageHeight: realHeight,
                            minWidth: 40,
                            minHeight: 40,
                            x1: 0,
                            y1: 0,
                            x2: realWidth,
                            y2: realHeight
                        };
                    },
                    control: {
                        params: {
                            flex_width: true,
                            flex_height: true,
                            width: 400,
                            height: 100
                        }
                    }
                })
            ]
        });

        cropFrame.on('select', function () {
            var attachment = cropFrame.state().get('selection').first();
            if (!attachment) return;
            var json = attachment.toJSON();
            if (json.subtype === 'svg+xml' || (json.url && /\.svg(\?|$)/i.test(json.url))) {
                applyLogoSelection(json.url);
                cropFrame.close();
                return;
            }
            cropFrame.setState('cropper');
        });

        cropFrame.on('cropped', function (croppedImage) {
            if (croppedImage && croppedImage.url) {
                applyLogoSelection(croppedImage.url);
            }
        });

        cropFrame.on('skippedcrop', function (selection) {
            var attachment = selection && typeof selection.first === 'function'
                ? selection.first()
                : cropFrame.state('library').get('selection').first();
            var json = attachment && typeof attachment.toJSON === 'function' ? attachment.toJSON() : attachment;
            if (json && json.url) {
                applyLogoSelection(json.url);
            }
        });

        cropFrame.open();
        return;
    }

    var frame = wp.media({
        title: 'Select or Upload Organization / Tournament Logo (Recommended: 400×100 px or 300×300 px)',
        button: { text: 'Use This Logo' },
        library: { type: 'image' },
        multiple: false
    });

    frame.on('select', function () {
        var attachment = frame.state().get('selection').first().toJSON();
        if (attachment && attachment.url) {
            applyLogoSelection(attachment.url);
        }
    });

    frame.open();
};

window.sgpClearLogoUploader = function (btn) {
    var wrap = btn.closest('.sgp-logo-uploader-wrap');
    if (!wrap) return;
    var input = wrap.querySelector('.sgp-logo-url-input');
    var previewBox = wrap.querySelector('.sgp-logo-preview-box');
    if (input) input.value = '';
    if (previewBox) {
        var img = previewBox.querySelector('img');
        if (img) img.src = '';
        previewBox.style.display = 'none';
    }
    btn.style.display = 'none';
};


