/**
 * Shotgun Golf Pro - Frontend Operations & Registration Engine
 * "From registration to the 18th hole."
 */

window.shotgun_pro_data = window.shotgun_pro_data || {};
var shotgun_pro_data = window.shotgun_pro_data;

function escapeHtml(str) {
    if (!str && str !== 0) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

function sgpOnReady(fn) {
    if (document.readyState !== 'loading') {
        fn();
    } else {
        document.addEventListener('DOMContentLoaded', fn);
    }
}

sgpOnReady(function () {
    initCountdown();
    initRegistrationModal();
    initWaitlistModal();
    initFrontendDashboard();
});

/**
 * 1. Countdown Timer
 */
function initCountdown() {
    const cdContainer = document.querySelector('.golf-countdown');
    if (!cdContainer) return;

    const targetDateStr = cdContainer.getAttribute('data-countdown');
    if (!targetDateStr) return;

    const targetTime = new Date(targetDateStr).getTime();
    if (isNaN(targetTime)) return;

    const daysEl = document.getElementById('cd-days');
    const hoursEl = document.getElementById('cd-hours');
    const minsEl = document.getElementById('cd-mins');
    const secsEl = document.getElementById('cd-secs');

    function update() {
        const now = new Date().getTime();
        const diff = targetTime - now;

        if (diff <= 0) {
            cdContainer.innerHTML = '<span class="golf-badge-pill">Tournament In Progress or Concluded</span>';
            return;
        }

        const d = Math.floor(diff / (1000 * 60 * 60 * 24));
        const h = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const m = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
        const s = Math.floor((diff % (1000 * 60)) / 1000);

        if (daysEl) daysEl.textContent = String(d).padStart(2, '0');
        if (hoursEl) hoursEl.textContent = String(h).padStart(2, '0');
        if (minsEl) minsEl.textContent = String(m).padStart(2, '0');
        if (secsEl) secsEl.textContent = String(s).padStart(2, '0');
    }

    update();
    setInterval(update, 1000);
}

/**
 * 2. Registration Modal & Dynamic Package Logic
 */
function initRegistrationModal() {
    const modal = document.getElementById('golfRegModal');
    if (!modal) return;

    const closeBtn = document.getElementById('golfModalClose');
    const form = document.getElementById('golfRegistrationForm');
    const pkgBadge = document.getElementById('modalPackageBadge');
    const pkgTitle = document.getElementById('modalPackageTitle');
    const pkgPrice = document.getElementById('modalPackagePrice');
    const summaryTotal = document.getElementById('modalSummaryTotal');
    const formPkgId = document.getElementById('formPackageId');
    const slotsContainer = document.getElementById('playerSlotsContainer');
    const submitLaterToggle = document.getElementById('toggleSubmitRosterLater');
    const companyWrap = document.getElementById('companyFieldWrap');
    const websiteWrap = document.getElementById('websiteFieldWrap');
    const logoWrap = document.getElementById('logoUploadWrap');
    const dropzone = document.getElementById('golfLogoDropzone');
    const fileInput = document.getElementById('logoFileInput');
    const logoAttachmentInput = document.getElementById('formLogoAttachmentId');
    const dropPrompt = document.getElementById('dropzonePrompt');
    const dropPreview = document.getElementById('dropzonePreview');
    const previewImg = document.getElementById('logoPreviewImg');
    const removeLogoBtn = document.getElementById('removeLogoBtn');
    const globalError = document.getElementById('golfModalGlobalError');
    const globalErrorText = document.getElementById('golfModalGlobalErrorText');
    const stripeErrorMsg = document.getElementById('stripeErrorMsg');
    const paypalErrorMsg = document.getElementById('paypalErrorMsg');
    const errorMsg = stripeErrorMsg;
    const submitBtn = document.getElementById('btnSubmitRegistration');

    // Donor Processing Fee Offset & Breakdown Elements
    const feeCheckbox = document.getElementById('golfCoverFeeCheckbox');
    const feeOffsetWrap = document.getElementById('golfFeeOffsetWrap');
    const feeAmountDisplay = document.getElementById('golfFeeAmountDisplay');
    const summarySubtotalRow = document.getElementById('modalSummarySubtotalRow');
    const summarySubtotal = document.getElementById('modalSummarySubtotal');
    const summaryFee = document.getElementById('modalSummaryFee');

    // Wizard Navigation Elements & State
    const btnWizardBack = document.getElementById('btnWizardBack');
    const btnWizardNext = document.getElementById('btnWizardNext');
    const btnWizardNextText = document.getElementById('btnWizardNextText');
    const progressFill = document.getElementById('golfWizardProgressFill');
    const mobileStatusStep = document.getElementById('mobileStatusStep');
    const mobileStatusTitle = document.getElementById('mobileStatusTitle');
    const pillStep2 = document.getElementById('pillStep2');
    const reviewPackageName = document.getElementById('reviewPackageName');
    const reviewPackagePrice = document.getElementById('reviewPackagePrice');
    const reviewAddonsList = document.getElementById('reviewAddonsList');
    const reviewTotalAmount = document.getElementById('reviewTotalAmount');

    let currentStep = 1;
    let hasPlayers = true;

    let currentBasePrice = 0;
    let stripeInstance = null;
    let cardElement = null;

    const superTicketCheckbox = document.getElementById('golfSuperTicketCheckbox');
    const waiverCheckbox = document.getElementById('golfWaiverCheckbox');
    const waiverWrap = document.getElementById('golfLiabilityWaiverWrap');

    function highlightWaiver() {
        if (!waiverWrap) return;
        waiverWrap.style.transition = 'all 0.3s ease';
        waiverWrap.style.border = '2px solid #ef4444';
        waiverWrap.style.boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.2)';
        waiverWrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function clearWaiverHighlight() {
        if (!waiverWrap) return;
        waiverWrap.style.border = '1px solid #cbd5e1';
        waiverWrap.style.boxShadow = 'none';
    }

    if (waiverCheckbox) {
        waiverCheckbox.addEventListener('change', function () {
            if (this.checked) {
                clearWaiverHighlight();
                hideError();
            }
        });
    }

    if (superTicketCheckbox) {
        superTicketCheckbox.addEventListener('change', function () {
            updateTotalSummary();
            updateOrderReviewCard();
        });
    }

    if (feeCheckbox) {
        feeCheckbox.addEventListener('change', function () {
            updateTotalSummary();
            updateOrderReviewCard();
        });
    }

    if (submitLaterToggle && slotsContainer) {
        submitLaterToggle.addEventListener('change', function () {
            if (this.checked) {
                slotsContainer.style.display = 'none';
            } else {
                slotsContainer.style.display = 'block';
            }
        });
    }

    // Wizard Navigation Helpers
    function getNextStep(step) {
        if (step === 1) return hasPlayers ? 2 : 3;
        if (step === 2) return 3;
        if (step === 3) return 4;
        return 4;
    }

    function getPrevStep(step) {
        if (step === 4) return 3;
        if (step === 3) return hasPlayers ? 2 : 1;
        if (step === 2) return 1;
        return 1;
    }

    function getStepTitle(step) {
        switch (step) {
            case 1: return 'Contact & Organization';
            case 2: return 'Golfer Roster';
            case 3: return 'Tournament Perks & Add-Ons';
            case 4: return 'Review & Payment';
            default: return '';
        }
    }

    function getStepNextLabel(step) {
        if (step === 1) return hasPlayers ? 'Continue to Roster' : 'Continue to Perks';
        if (step === 2) return 'Continue to Perks';
        if (step === 3) return 'Continue to Payment';
        return 'Complete Registration';
    }

    function updateWizardView() {
        // Toggle step containers
        document.querySelectorAll('.golf-wizard-step').forEach(function (el) {
            const stepNum = parseInt(el.getAttribute('data-step'), 10);
            if (stepNum === currentStep) {
                el.classList.add('active');
                el.style.display = 'block';
            } else {
                el.classList.remove('active');
                el.style.display = 'none';
            }
        });

        // Progress bar calculation
        let pct = 25;
        if (hasPlayers) {
            pct = currentStep === 1 ? 25 : (currentStep === 2 ? 50 : (currentStep === 3 ? 75 : 100));
        } else {
            pct = currentStep === 1 ? 33 : (currentStep === 3 ? 66 : 100);
        }
        if (progressFill) progressFill.style.width = pct + '%';

        // Mobile status indicator
        if (mobileStatusStep) {
            if (hasPlayers) {
                mobileStatusStep.textContent = 'Step ' + currentStep + ' of 4';
            } else {
                const displayStep = currentStep === 1 ? 1 : (currentStep === 3 ? 2 : 3);
                mobileStatusStep.textContent = 'Step ' + displayStep + ' of 3';
            }
        }
        if (mobileStatusTitle) {
            mobileStatusTitle.textContent = getStepTitle(currentStep);
        }

        // Dynamic Step Numbering for packages with/without golfers
        const pill3Num = document.getElementById('pillNum3') || (pillStep3 ? pillStep3.querySelector('.pill-num') : null);
        const pill4Num = document.getElementById('pillNum4') || (pillStep4 ? pillStep4.querySelector('.pill-num') : null);
        const headNum3 = document.getElementById('stepHeadNum3');
        const headNum4 = document.getElementById('stepHeadNum4');

        if (hasPlayers) {
            if (pill3Num) pill3Num.textContent = '3';
            if (pill4Num) pill4Num.textContent = '4';
            if (headNum3) headNum3.textContent = '3';
            if (headNum4) headNum4.textContent = '4';
        } else {
            if (pill3Num) pill3Num.textContent = '2';
            if (pill4Num) pill4Num.textContent = '3';
            if (headNum3) headNum3.textContent = '2';
            if (headNum4) headNum4.textContent = '3';
        }

        // Step pills (Desktop)
        document.querySelectorAll('.golf-wizard-step-pill').forEach(function (pill) {
            const stepNum = parseInt(pill.getAttribute('data-step-target'), 10);
            pill.classList.remove('active', 'completed');

            if (stepNum === 2) {
                pill.style.display = hasPlayers ? 'flex' : 'none';
            }

            if (stepNum === currentStep) {
                pill.classList.add('active');
            } else if (stepNum < currentStep) {
                pill.classList.add('completed');
            }
        });

        // Footer navigation controls
        if (btnWizardBack) {
            btnWizardBack.style.display = (currentStep === 1) ? 'none' : 'inline-flex';
        }

        const activeRadio = form ? form.querySelector('input[name="payment_method_choice"]:checked') : null;
        const currentMethod = activeRadio ? activeRadio.value : (window.shotgun_pro_data && shotgun_pro_data.can_accept_online_payments ? 'stripe' : 'check');

        if (currentStep === 4) {
            if (btnWizardNext) btnWizardNext.style.display = 'none';
            updateOrderReviewCard();
            updatePaymentMethodView(currentMethod);
        } else {
            if (btnWizardNext) {
                btnWizardNext.style.display = 'inline-flex';
                if (btnWizardNextText) btnWizardNextText.textContent = getStepNextLabel(currentStep);
            }
            if (submitBtn) submitBtn.style.display = 'none';
        }

        // Auto scroll dialog to top
        const dialog = modal.querySelector('.golf-modal-dialog');
        if (dialog) dialog.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function updateOrderReviewCard() {
        if (reviewPackageName) reviewPackageName.textContent = pkgTitle.textContent;
        if (reviewPackagePrice) reviewPackagePrice.textContent = pkgPrice.textContent;

        const addons = [];
        if (superTicketCheckbox && superTicketCheckbox.checked) {
            const stPrice = parseFloat(superTicketCheckbox.getAttribute('data-price')) || 40;
            addons.push('Super Ticket Bundle: +$' + stPrice.toFixed(2));
        }
        document.querySelectorAll('.golf-custom-addon-input').forEach(function (inp) {
            const isCheck = inp.getAttribute('data-addon-type') === 'checkbox' || inp.type === 'checkbox';
            const qty = isCheck ? (inp.checked ? 1 : 0) : parseInt(inp.value || 0, 10);
            if (qty > 0) {
                const title = inp.getAttribute('data-addon-title') || 'Add-On';
                const unitPrice = parseFloat(inp.getAttribute('data-addon-price')) || 0;
                const itemTotal = qty * unitPrice;
                addons.push(qty + 'x ' + title + ': +$' + itemTotal.toFixed(2));
            }
        });
        const apparelConfig = (window.shotgun_pro_data && shotgun_pro_data.apparel) ? shotgun_pro_data.apparel : { mode: 'included', price: 35.0, title: 'Tournament Polo' };
        if (apparelConfig.mode === 'addon' && slotsContainer) {
            const checkedShirts = slotsContainer.querySelectorAll('.player-buy-shirt-checkbox:checked');
            if (checkedShirts.length > 0) {
                const shirtPrice = parseFloat(apparelConfig.price) || 35.00;
                addons.push(checkedShirts.length + 'x ' + (apparelConfig.title || 'Tournament Polo') + ': +$' + (checkedShirts.length * shirtPrice).toFixed(2));
            }
        }
        if (feeCheckbox && feeCheckbox.checked) {
            const activeRadio = form ? form.querySelector('input[name="payment_method_choice"]:checked') : null;
            const curM = activeRadio ? activeRadio.value : 'stripe';
            if (curM !== 'check') {
                const feeAmt = feeAmountDisplay ? feeAmountDisplay.textContent : '$0.00';
                addons.push('Donor Fee Offset: +' + feeAmt);
            }
        }
        if (reviewAddonsList) {
            if (addons.length > 0) {
                reviewAddonsList.style.display = 'block';
                reviewAddonsList.innerHTML = addons.map(function (a) {
                    const parts = a.split(': ');
                    return '<div style="display:flex; justify-content:space-between; padding:3px 0;"><span>' + escapeHtml(parts[0]) + '</span><strong style="color:#123e25;">' + escapeHtml(parts[1]) + '</strong></div>';
                }).join('');
            } else {
                reviewAddonsList.style.display = 'none';
                reviewAddonsList.innerHTML = '';
            }
        }
        if (reviewTotalAmount && summaryTotal) {
            reviewTotalAmount.textContent = summaryTotal.textContent;
        }
    }

    function goToStep(targetStep) {
        currentStep = targetStep;
        updateWizardView();
    }

    // Step Pill Click (Jump to completed steps)
    document.querySelectorAll('.golf-wizard-step-pill').forEach(function (pill) {
        pill.addEventListener('click', function () {
            const target = parseInt(this.getAttribute('data-step-target'), 10);
            if (target < currentStep) {
                hideError();
                goToStep(target);
            }
        });
    });

    // Wizard Next Button
    if (btnWizardNext) {
        btnWizardNext.addEventListener('click', function () {
            if (currentStep === 1) {
                const name = document.getElementById('purchaser_name').value.trim();
                const email = document.getElementById('purchaser_email').value.trim();
                const phone = document.getElementById('purchaser_phone').value.trim();

                if (!name) {
                    showError('Please enter your full name.');
                    document.getElementById('purchaser_name').focus();
                    return;
                }
                if (!email || !email.includes('@') || !email.includes('.')) {
                    showError('Please enter a valid email address.');
                    document.getElementById('purchaser_email').focus();
                    return;
                }
                if (!phone) {
                    showError('Please enter your phone number.');
                    document.getElementById('purchaser_phone').focus();
                    return;
                }

                // If primary golfer input exists in slot 1 and is empty, auto-populate from purchaser
                const primaryPlayerInput = slotsContainer ? slotsContainer.querySelector('input[name="player_1_name"]') : null;
                const primaryEmailInput = slotsContainer ? slotsContainer.querySelector('input[name="player_1_email"]') : null;
                if (primaryPlayerInput && !primaryPlayerInput.value.trim()) {
                    primaryPlayerInput.value = name;
                }
                if (primaryEmailInput && !primaryEmailInput.value.trim()) {
                    primaryEmailInput.value = email;
                }

                hideError();
                goToStep(getNextStep(1));
            } else if (currentStep === 2) {
                hideError();
                goToStep(getNextStep(2));
            } else if (currentStep === 3) {
                hideError();
                goToStep(getNextStep(3));
            }
        });
    }

    // Wizard Back Button
    if (btnWizardBack) {
        btnWizardBack.addEventListener('click', function () {
            hideError();
            goToStep(getPrevStep(currentStep));
        });
    }

    // Initialize Stripe if publishable key is set
    if (window.shotgun_pro_data && shotgun_pro_data.stripe_pk && window.Stripe) {
        try {
            stripeInstance = Stripe(shotgun_pro_data.stripe_pk);
            const elements = stripeInstance.elements();
            cardElement = elements.create('card', {
                style: {
                    base: {
                        fontSize: '15px',
                        color: '#1a1a1a',
                        '::placeholder': { color: '#a0aec0' },
                    },
                },
            });
            cardElement.mount('#stripeCardElement');
        } catch (e) {
            console.warn('Stripe initialization note:', e);
        }
    } else {
        // Fallback or Test Mode indicator
        const cardBox = document.getElementById('stripeCardElement');
        if (cardBox) {
            cardBox.innerHTML = '<div style="color:#123e25; font-size:13px; font-weight:500; display:flex; align-items:center; gap:8px;"><svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;flex-shrink:0;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg> <span><strong>Test Mode:</strong> Click complete to record registration. Live card transactions will activate once Stripe keys are set.</span></div>';
        }
    }

    // Open Modal from Package Buttons
    document.querySelectorAll('.golf-btn-open-register').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const pkgId = this.getAttribute('data-package-id');
            const pkgName = this.getAttribute('data-package-name');
            const price = parseFloat(this.getAttribute('data-package-price')) || 0;
            const players = parseInt(this.getAttribute('data-foursomes') || 0, 10) * 4 || parseInt(this.getAttribute('data-players') || 1, 10);
            const isSponsor = this.getAttribute('data-is-sponsor') === '1';

            currentBasePrice = price;
            formPkgId.value = pkgId;
            hasPlayers = (players > 0);

            pkgTitle.textContent = pkgName;
            pkgBadge.textContent = isSponsor ? 'Sponsorship Tier' : 'Tournament Registration';
            pkgPrice.textContent = '$' + price.toLocaleString('en-US', { minimumFractionDigits: 2 });
            
            // Show/hide sponsor fields
            if (isSponsor) {
                if (companyWrap) companyWrap.style.display = 'flex';
                if (websiteWrap) websiteWrap.style.display = 'flex';
                if (logoWrap) logoWrap.style.display = 'block';
            } else {
                if (websiteWrap) websiteWrap.style.display = 'none';
                if (logoWrap) logoWrap.style.display = 'none';
            }

            // Build Player Slots
            buildPlayerSlots(players);
            if (submitLaterToggle) submitLaterToggle.checked = false;
            if (slotsContainer) slotsContainer.style.display = 'block';

            // Reset add-on counts
            document.querySelectorAll('.golf-custom-addon-input').forEach(function (inp) {
                if (inp.type === 'checkbox') {
                    inp.checked = false;
                } else {
                    inp.value = 0;
                }
            });

            const initialMethodRadio = form ? form.querySelector('input[name="payment_method_choice"]:checked') : null;
            const initialMethod = initialMethodRadio ? initialMethodRadio.value : (window.shotgun_pro_data && shotgun_pro_data.can_accept_online_payments ? 'stripe' : 'check');
            updatePaymentMethodView(initialMethod);
            updateTotalSummary();
            hideError();
            clearWaiverHighlight();

            // Reset wizard to Step 1
            currentStep = 1;
            updateWizardView();

            // Open modal
            modal.style.display = 'flex';
        });
    });

    // Close Modal
    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            modal.style.display = 'none';
        });
    }

    // Close on backdrop click
    modal.addEventListener('click', function (e) {
        if (e.target === modal) {
            modal.style.display = 'none';
        }
    });

    // Toggle Submit Later
    if (submitLaterToggle) {
        submitLaterToggle.addEventListener('change', function () {
            if (slotsContainer) {
                slotsContainer.style.display = this.checked ? 'none' : 'block';
            }
        });
    }

    // Auto-trigger registration modal from query parameter (e.g. ?modal=register or ?modal=team_foursome)
    const urlParams = new URLSearchParams(window.location.search);
    const modalParam = urlParams.get('modal');
    if (modalParam === 'register' || modalParam === '1' || modalParam === 'true') {
        setTimeout(function() {
            // Find preferred package (Team Foursome or first package button)
            const preferredBtn = document.querySelector('.golf-btn-open-register[data-package-id*="foursome"]') 
                || document.querySelector('.golf-btn-open-register');
            if (preferredBtn) {
                preferredBtn.click();
            }
        }, 200);
    } else if (modalParam) {
        setTimeout(function() {
            const specificBtn = document.querySelector(`.golf-btn-open-register[data-package-id="${modalParam}"]`);
            if (specificBtn) {
                specificBtn.click();
            }
        }, 200);
    }


    // Build Player Slots dynamically
    function buildPlayerSlots(playerCount) {
        if (!slotsContainer) return;
        slotsContainer.innerHTML = '';

        const apparelConfig = (window.shotgun_pro_data && shotgun_pro_data.apparel) ? shotgun_pro_data.apparel : { mode: 'included', title: 'Official Tournament Polo', price: 35.0 };
        const dietaryConfig = (window.shotgun_pro_data && shotgun_pro_data.dietary) ? shotgun_pro_data.dietary : { enabled: true };
        const apparelMode = apparelConfig.mode || 'included';
        const apparelPrice = parseFloat(apparelConfig.price) || 35.0;
        const apparelTitle = apparelConfig.title || 'Official Tournament Polo';
        const isDietaryEnabled = dietaryConfig.enabled !== false;

        for (let i = 1; i <= playerCount; i++) {
            const card = document.createElement('div');
            card.className = 'golf-player-card';

            let shirtHtml = '';
            if (apparelMode === 'included') {
                shirtHtml = `
                    <div class="golf-field">
                        <label>Polo Shirt Size</label>
                        <select name="player_${i}_shirt" class="player-shirt-select">
                            <option value="">Select Size...</option>
                            <option value="Men's S">Men's S</option>
                            <option value="Men's M">Men's M</option>
                            <option value="Men's L" selected>Men's L</option>
                            <option value="Men's XL">Men's XL</option>
                            <option value="Men's 2XL">Men's 2XL</option>
                            <option value="Men's 3XL">Men's 3XL</option>
                            <option value="Women's S">Women's S</option>
                            <option value="Women's M">Women's M</option>
                            <option value="Women's L">Women's L</option>
                            <option value="Women's XL">Women's XL</option>
                        </select>
                    </div>
                `;
            } else if (apparelMode === 'addon') {
                shirtHtml = `
                    <div class="golf-field golf-field-apparel-addon" style="grid-column: 1 / -1; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 10px 12px; margin-top: 4px;">
                        <label style="display:flex; align-items:center; gap:8px; margin:0; cursor:pointer; font-weight:600; color:#0f172a; font-size:13px;">
                            <input type="checkbox" name="player_${i}_buy_shirt" class="player-buy-shirt-checkbox" data-player-idx="${i}" value="1">
                            <span>Add ${escapeHtml(apparelTitle)} (+$${apparelPrice.toFixed(2)})</span>
                        </label>
                        <div class="player-shirt-select-wrap" style="display:none; margin-top:8px; padding-top:8px; border-top:1px solid #e2e8f0;">
                            <label style="font-size:12px; color:#475569; display:block; margin-bottom:4px; font-weight:500;">Select Polo Size:</label>
                            <select name="player_${i}_shirt" class="player-shirt-select" style="width:100%; max-width:200px;">
                                <option value="Men's S">Men's S</option>
                                <option value="Men's M">Men's M</option>
                                <option value="Men's L" selected>Men's L</option>
                                <option value="Men's XL">Men's XL</option>
                                <option value="Men's 2XL">Men's 2XL</option>
                                <option value="Men's 3XL">Men's 3XL</option>
                                <option value="Women's S">Women's S</option>
                                <option value="Women's M">Women's M</option>
                                <option value="Women's L">Women's L</option>
                                <option value="Women's XL">Women's XL</option>
                            </select>
                        </div>
                    </div>
                `;
            }

            let dietaryHtml = '';
            if (isDietaryEnabled) {
                dietaryHtml = `
                    <div class="golf-field">
                        <label>Dietary Needs</label>
                        <select name="player_${i}_dietary" class="player-dietary-select">
                            <option value="standard" selected>Standard Banquet</option>
                            <option value="vegetarian">Vegetarian</option>
                            <option value="vegan">Vegan</option>
                            <option value="gluten_free">Gluten-Free</option>
                            <option value="other">Special Allergy / Other</option>
                        </select>
                    </div>
                `;
            }

            card.innerHTML = `
                <div class="golf-player-card-title">Golfer #${i} ${i === 1 ? '(Team Captain / Primary)' : ''}</div>
                <div class="golf-form-grid">
                    <div class="golf-field">
                        <label>Golfer Name</label>
                        <input type="text" name="player_${i}_name" class="player-name-input" placeholder="${i === 1 ? 'Primary Golfer' : 'Golfer ' + i + ' Full Name'}">
                    </div>
                    <div class="golf-field">
                        <label>Email Address</label>
                        <input type="email" name="player_${i}_email" class="player-email-input" placeholder="golfer${i}@example.com">
                    </div>
                    <div class="golf-field">
                        <label>Handicap / Avg Score</label>
                        <input type="text" name="player_${i}_handicap" class="player-handicap-input" placeholder="e.g. 14 or 85">
                    </div>
                    ${shirtHtml}
                    ${dietaryHtml}
                    <div class="golf-field">
                        <label>Special Requests / Notes</label>
                        <input type="text" name="player_${i}_notes" class="player-notes-input" placeholder="e.g. Left-handed, pair with Bob">
                    </div>
                </div>
            `;
            slotsContainer.appendChild(card);
        }

        // Attach change listeners to apparel add-on checkboxes
        slotsContainer.querySelectorAll('.player-buy-shirt-checkbox').forEach(function (cb) {
            cb.addEventListener('change', function () {
                const card = cb.closest('.golf-player-card');
                const wrap = card ? card.querySelector('.player-shirt-select-wrap') : null;
                if (wrap) {
                    wrap.style.display = cb.checked ? 'block' : 'none';
                }
                updateTotalSummary();
                updateOrderReviewCard();
            });
        });
    }

    // Add-On Quantity Buttons (+ / -)
    document.querySelectorAll('.btn-qty').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-target');
            const action = this.getAttribute('data-action');
            const input = document.getElementById(targetId);
            if (!input) return;

            let val = parseInt(input.value || 0, 10);
            const min = parseInt(input.min || 0, 10);
            const max = parseInt(input.max || 99, 10);

            if (action === 'inc' && val < max) {
                val++;
            } else if (action === 'dec' && val > min) {
                val--;
            }
            input.value = val;
            updateTotalSummary();
            updateOrderReviewCard();
        });
    });

    // Checkbox-style Custom Add-Ons
    document.querySelectorAll('.golf-custom-addon-input[type="checkbox"]').forEach(function (cb) {
        cb.addEventListener('change', function () {
            updateTotalSummary();
            updateOrderReviewCard();
        });
    });

    function updateTotalSummary() {
        let customAddonsTotal = 0.00;
        document.querySelectorAll('.golf-custom-addon-input').forEach(function (inp) {
            const isCheck = inp.getAttribute('data-addon-type') === 'checkbox' || inp.type === 'checkbox';
            const qty = isCheck ? (inp.checked ? 1 : 0) : parseInt(inp.value || 0, 10);
            if (qty > 0) {
                const unitPrice = parseFloat(inp.getAttribute('data-addon-price')) || 0;
                customAddonsTotal += (qty * unitPrice);
            }
        });
        const superTicketPrice = (superTicketCheckbox && superTicketCheckbox.checked)
            ? (parseFloat(superTicketCheckbox.getAttribute('data-price')) || 40.00)
            : 0.00;

        let paidShirtsCount = 0;
        let paidShirtsTotal = 0;
        const apparelConfig = (window.shotgun_pro_data && shotgun_pro_data.apparel) ? shotgun_pro_data.apparel : { mode: 'included', price: 35.0 };
        if (apparelConfig.mode === 'addon' && slotsContainer) {
            const checkedShirts = slotsContainer.querySelectorAll('.player-buy-shirt-checkbox:checked');
            paidShirtsCount = checkedShirts.length;
            paidShirtsTotal = paidShirtsCount * (parseFloat(apparelConfig.price) || 35.00);
        }

        const subtotal = currentBasePrice + superTicketPrice + customAddonsTotal + paidShirtsTotal;
        
        // Fee offset only applies to online payments (Stripe Credit Card & PayPal), never checks
        const activeRadio = form ? form.querySelector('input[name="payment_method_choice"]:checked') : null;
        const currentMethod = activeRadio ? activeRadio.value : (window.shotgun_pro_data && shotgun_pro_data.can_accept_online_payments ? 'stripe' : 'check');
        const isOnlinePayment = (currentMethod === 'stripe' || currentMethod === 'paypal');
        const isFeeCovered = isOnlinePayment && !!(feeCheckbox && feeCheckbox.checked);

        const feePercent = (window.shotgun_pro_data && shotgun_pro_data.fee_offset_percent) ? parseFloat(shotgun_pro_data.fee_offset_percent) : 3.0;
        const calculatedFee = Math.round(subtotal * (feePercent / 100) * 100) / 100;
        const feeAmount = isFeeCovered ? calculatedFee : 0.00;
        const total = subtotal + feeAmount;

        if (feeAmountDisplay) {
            feeAmountDisplay.textContent = '$' + calculatedFee.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        if (summarySubtotalRow && summarySubtotal && summaryFee) {
            if (isFeeCovered && feeAmount > 0) {
                summarySubtotalRow.style.display = 'block';
                summarySubtotal.textContent = '$' + subtotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                summaryFee.textContent = '+$' + feeAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            } else {
                summarySubtotalRow.style.display = 'none';
            }
        }

        if (summaryTotal) {
            summaryTotal.textContent = '$' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        return { subtotal, feeAmount, total, isFeeCovered };
    }

    // Logo Upload Dropzone
    if (dropzone && fileInput) {
        dropzone.addEventListener('click', function () {
            fileInput.click();
        });

        fileInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                uploadLogoFile(this.files[0]);
            }
        });

        dropzone.addEventListener('dragover', function (e) {
            e.preventDefault();
            dropzone.style.borderColor = '#c99738';
        });

        dropzone.addEventListener('dragleave', function () {
            dropzone.style.borderColor = '#cbd5e1';
        });

        dropzone.addEventListener('drop', function (e) {
            e.preventDefault();
            dropzone.style.borderColor = '#cbd5e1';
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                uploadLogoFile(e.dataTransfer.files[0]);
            }
        });
    }

    if (removeLogoBtn) {
        removeLogoBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (logoAttachmentInput) logoAttachmentInput.value = '';
            if (dropPreview) dropPreview.style.display = 'none';
            if (dropPrompt) dropPrompt.style.display = 'block';
            if (fileInput) fileInput.value = '';
        });
    }

    function uploadLogoFile(file) {
        const formData = new FormData();
        formData.append('logo', file);

        if (dropPrompt) dropPrompt.innerHTML = '<p>Uploading logo...</p>';

        fetch(shotgun_pro_data.rest_url + 'upload-logo', {
            method: 'POST',
            headers: {
                'X-WP-Nonce': shotgun_pro_data.nonce,
            },
            body: formData,
        })
        .then(res => res.json())
        .then(data => {
            if (data.success && data.attachment_id) {
                logoAttachmentInput.value = data.attachment_id;
                previewImg.src = data.image_url;
                if (dropPrompt) dropPrompt.style.display = 'none';
                if (dropPreview) dropPreview.style.display = 'block';
            } else {
                alert(data.error || 'Upload failed. Please try a different image.');
                resetDropzone();
            }
        })
        .catch(err => {
            console.error('Logo upload error:', err);
            resetDropzone();
        });
    }

    function resetDropzone() {
        if (dropPrompt) {
            dropPrompt.style.display = 'block';
            dropPrompt.innerHTML = '<p><strong>Click to upload</strong> or drag and drop logo</p>';
        }
        if (dropPreview) dropPreview.style.display = 'none';
    }

    // Payment Method Switching (Stripe vs PayPal vs Check)
    const paymentRadios = document.querySelectorAll('input[name="payment_method_choice"]');
    const stripeWrap = document.getElementById('stripePaymentElementWrap');
    const paypalWrap = document.getElementById('paypalPaymentElementWrap');
    const checkWrap = document.getElementById('checkPaymentElementWrap');
    let paypalButtonsRendered = false;

    function updatePaymentMethodView(method) {
        // Update choice card borders
        document.querySelectorAll('.golf-payment-choice-label').forEach(label => {
            const radio = label.querySelector('input[type="radio"]');
            if (radio && radio.value === method) {
                label.style.borderColor = '#123e25';
                label.style.borderWidth = '2px';
                label.style.background = '#f8fafc';
            } else {
                label.style.borderColor = '#cbd5e1';
                label.style.borderWidth = '1px';
                label.style.background = '#ffffff';
            }
        });

        if (method === 'stripe') {
            if (stripeWrap) stripeWrap.style.display = 'block';
            if (paypalWrap) paypalWrap.style.display = 'none';
            if (checkWrap) checkWrap.style.display = 'none';
            if (feeOffsetWrap) feeOffsetWrap.style.display = 'block';
            if (submitBtn) {
                submitBtn.style.display = (currentStep === 4) ? 'inline-flex' : 'none';
                submitBtn.querySelector('.btn-text').textContent = 'Complete Secure Registration';
            }
        } else if (method === 'paypal') {
            if (stripeWrap) stripeWrap.style.display = 'none';
            if (paypalWrap) paypalWrap.style.display = 'block';
            if (checkWrap) checkWrap.style.display = 'none';
            if (feeOffsetWrap) feeOffsetWrap.style.display = 'block';
            if (submitBtn) submitBtn.style.display = 'none'; // PayPal button handles submission
            renderPayPalSmartButtons();
        } else if (method === 'check') {
            if (stripeWrap) stripeWrap.style.display = 'none';
            if (paypalWrap) paypalWrap.style.display = 'none';
            if (checkWrap) checkWrap.style.display = 'block';
            if (feeOffsetWrap) feeOffsetWrap.style.display = 'none';
            if (submitBtn) {
                submitBtn.style.display = (currentStep === 4) ? 'inline-flex' : 'none';
                submitBtn.querySelector('.btn-text').textContent = 'Confirm & Reserve Registration';
            }
        }
        updateTotalSummary();
    }

    paymentRadios.forEach(radio => {
        radio.addEventListener('change', function () {
            updatePaymentMethodView(this.value);
        });
    });

    function getRegistrationPayload(paymentMethod) {
        const name = document.getElementById('purchaser_name').value.trim();
        const email = document.getElementById('purchaser_email').value.trim();
        const phone = document.getElementById('purchaser_phone').value.trim();

        if (waiverCheckbox && !waiverCheckbox.checked) {
            showError('Please review and agree to the required Participant Agreement & Waiver to proceed.');
            highlightWaiver();
            return null;
        }

        const apparelConfig = (window.shotgun_pro_data && shotgun_pro_data.apparel) ? shotgun_pro_data.apparel : { mode: 'included', price: 35.0 };
        const isDietaryEnabled = (window.shotgun_pro_data && shotgun_pro_data.dietary) ? shotgun_pro_data.dietary.enabled !== false : true;

        let paidShirtsCount = 0;
        let paidShirtsTotal = 0;
        const players = [];
        const isSubmitLater = submitLaterToggle && submitLaterToggle.checked;
        if (!isSubmitLater && slotsContainer) {
            const cards = slotsContainer.querySelectorAll('.golf-player-card');
            cards.forEach(card => {
                const pName = card.querySelector('.player-name-input')?.value.trim();
                const pEmail = card.querySelector('.player-email-input')?.value.trim();
                const pHcp = card.querySelector('.player-handicap-input')?.value.trim();
                const buyShirtCb = card.querySelector('.player-buy-shirt-checkbox');
                const isShirtBought = apparelConfig.mode === 'addon' ? !!(buyShirtCb && buyShirtCb.checked) : (apparelConfig.mode === 'included');
                if (isShirtBought && apparelConfig.mode === 'addon') {
                    paidShirtsCount++;
                }
                const pShirt = isShirtBought ? (card.querySelector('.player-shirt-select')?.value || "Men's L") : '';
                const pDietary = isDietaryEnabled ? (card.querySelector('.player-dietary-select')?.value || 'standard') : 'standard';
                const pNotes = card.querySelector('.player-notes-input')?.value.trim() || '';
                if (pName) {
                    players.push({
                        name: pName,
                        email: pEmail,
                        handicap: pHcp,
                        shirt: pShirt,
                        buy_shirt: (isShirtBought && apparelConfig.mode === 'addon') ? 1 : 0,
                        dietary: pDietary,
                        notes: pNotes,
                    });
                }
            });
        }
        paidShirtsTotal = paidShirtsCount * (parseFloat(apparelConfig.price) || 35.00);

        const customAddonsMap = {};
        document.querySelectorAll('.golf-custom-addon-input').forEach(function (inp) {
            const addonId = inp.getAttribute('data-addon-id');
            if (!addonId) return;
            const isCheck = inp.getAttribute('data-addon-type') === 'checkbox' || inp.type === 'checkbox';
            const qty = isCheck ? (inp.checked ? 1 : 0) : parseInt(inp.value || 0, 10);
            if (qty > 0) {
                customAddonsMap[addonId] = qty;
            }
        });

        return {
            event_id: form.querySelector('input[name="event_id"]').value,
            package_id: formPkgId.value,
            purchaser_name: name,
            purchaser_email: email,
            purchaser_phone: phone,
            company_name: document.getElementById('company_name')?.value.trim() || '',
            website_url: document.getElementById('website_url')?.value.trim() || '',
            logo_attachment_id: logoAttachmentInput?.value || 0,
            custom_addons: customAddonsMap,
            extra_mulligans: parseInt(document.getElementById('extra_mulligans')?.value || 0, 10),
            extra_raffles: parseInt(document.getElementById('extra_raffles')?.value || 0, 10),
            super_ticket_upsell: (superTicketCheckbox && superTicketCheckbox.checked) ? 1 : 0,
            apparel_count: paidShirtsCount,
            apparel_total: paidShirtsTotal,
            liability_waiver: (waiverCheckbox && waiverCheckbox.checked) ? 1 : 0,
            players: players,
            payment_method: paymentMethod || 'stripe',
            fee_covered: (paymentMethod !== 'check' && paymentMethod !== 'offline' && feeCheckbox && feeCheckbox.checked) ? 1 : 0,
            golf_verification_hp: form.querySelector('input[name="golf_verification_hp"]')?.value || '',
        };
    }

    function renderPayPalSmartButtons() {
        if (paypalButtonsRendered || !window.paypal || !document.getElementById('paypalButtonsContainer')) {
            return;
        }

        try {
            window.paypal.Buttons({
                style: {
                    layout: 'vertical',
                    color: 'gold',
                    shape: 'rect',
                    label: 'pay',
                },
                createOrder: function (data, actions) {
                    const name = document.getElementById('purchaser_name')?.value.trim();
                    const email = document.getElementById('purchaser_email')?.value.trim();
                    const phone = document.getElementById('purchaser_phone')?.value.trim();

                    if (!name || !email || !phone) {
                        showError('Please complete all required contact fields (*) before proceeding with PayPal.');
                        throw new Error('Missing contact details');
                    }

                    if (waiverCheckbox && !waiverCheckbox.checked) {
                        showError('Please review and agree to the required Participant Agreement & Waiver before proceeding with PayPal.');
                        highlightWaiver();
                        throw new Error('Missing waiver agreement');
                    }

                    const payload = getRegistrationPayload('paypal');
                    if (!payload) {
                        throw new Error('Missing waiver agreement');
                    }
                    return fetch(shotgun_pro_data.rest_url + 'create-paypal-order', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': shotgun_pro_data.nonce,
                        },
                        body: JSON.stringify(payload),
                    })
                    .then(res => res.json())
                    .then(res => {
                        if (res.error) {
                            throw new Error(res.error);
                        }
                        return res.order_id;
                    });
                },
                onApprove: function (data, actions) {
                    setLoading(true);
                    hideError();
                    const payload = getRegistrationPayload('paypal');
                    payload.paypal_order_id = data.orderID;

                    return confirmRegistration(payload);
                },
                onError: function (err) {
                    console.error('PayPal checkout error:', err);
                    if (err && (err.message === 'Missing waiver agreement' || err.message === 'Missing contact details')) {
                        setLoading(false);
                        return;
                    }
                    showError('PayPal transaction could not be completed. Please try again or choose another payment method.');
                    setLoading(false);
                }
            }).render('#paypalButtonsContainer');

            paypalButtonsRendered = true;
        } catch (e) {
            console.error('Error rendering PayPal buttons:', e);
        }
    }

    // Form Submission & Checkout
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();

            const name = document.getElementById('purchaser_name').value.trim();
            const email = document.getElementById('purchaser_email').value.trim();
            const phone = document.getElementById('purchaser_phone').value.trim();

            if (!name || !email || !phone) {
                showError('Please complete all required contact fields (*).');
                return;
            }

            if (waiverCheckbox && !waiverCheckbox.checked) {
                showError('Please review and agree to the required Participant Agreement & Waiver to proceed.');
                highlightWaiver();
                return;
            }

            const activeRadio = form.querySelector('input[name="payment_method_choice"]:checked');
            const selectedMethod = activeRadio ? activeRadio.value : (shotgun_pro_data.can_accept_online_payments ? 'stripe' : 'check');

            setLoading(true);
            hideError();

            const payload = getRegistrationPayload(selectedMethod);
            if (!payload) {
                setLoading(false);
                return;
            }

            // 1. Pay by Check / Offline Flow
            if (selectedMethod === 'check') {
                confirmRegistration(payload);
                return;
            }

            // 2. Stripe Credit Card Flow
            fetch(shotgun_pro_data.rest_url + 'create-payment-intent', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': shotgun_pro_data.nonce,
                },
                body: JSON.stringify(payload),
            })
            .then(res => res.json())
            .then(res => {
                if (!res.success) {
                    throw new Error(res.error || 'Payment initialization failed.');
                }

                // If real Stripe card element active
                if (stripeInstance && cardElement && !res.is_sandbox) {
                    return stripeInstance.confirmCardPayment(res.client_secret, {
                        payment_method: {
                            card: cardElement,
                            billing_details: { name: name, email: email, phone: phone },
                        },
                    }).then(stripeRes => {
                        if (stripeRes.error) {
                            throw new Error(stripeRes.error.message);
                        }
                        payload.stripe_intent_id = stripeRes.paymentIntent.id;
                        return confirmRegistration(payload);
                    });
                } else {
                    // Test / Sandbox mode confirmation
                    payload.stripe_intent_id = 'SANDBOX_' + Date.now();
                    return confirmRegistration(payload);
                }
            })
            .catch(err => {
                showError(err.message || 'An error occurred during payment processing.');
                setLoading(false);
            });
        });
    }

    function confirmRegistration(payload) {
        return fetch(shotgun_pro_data.rest_url + 'confirm-registration', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': shotgun_pro_data.nonce,
            },
            body: JSON.stringify(payload),
        })
        .then(res => res.json())
        .then(data => {
            setLoading(false);
            if (data.success) {
                // Show success view
                if (form) form.style.display = 'none';
                const successState = document.getElementById('golfSuccessState');
                if (successState) {
                    successState.style.display = 'block';

                    // 1. Populate Captain Magic Link
                    const portalLink = document.getElementById('golfSuccessPortalLink');
                    const copyBtn = document.getElementById('golfSuccessCopyLink');
                    if (data.magic_link) {
                        if (portalLink) portalLink.href = data.magic_link;
                        if (copyBtn) {
                            copyBtn.onclick = function () {
                                if (navigator.clipboard) {
                                    navigator.clipboard.writeText(data.magic_link).then(() => {
                                        copyBtn.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:14px;height:14px;"><polyline points="20 6 9 17 4 12"></polyline></svg> Copied Link!';
                                        setTimeout(() => {
                                            copyBtn.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg> Copy Portal Link';
                                        }, 3000);
                                    }).catch(() => prompt('Copy Portal Link:', data.magic_link));
                                } else {
                                    prompt('Copy Portal Link:', data.magic_link);
                                }
                            };
                        }
                    }

                    // 2. Populate 501(c)(3) Tax Substantiation Details
                    const taxDetails = document.getElementById('golfSuccessTaxDetails');
                    if (taxDetails && data.tax_substantiation) {
                        const t = data.tax_substantiation;
                        taxDetails.innerHTML = `
                            <p style="margin:0 0 4px;"><strong>${escapeHtml(t.org_name || '')}</strong> ${t.ein ? `&bull; EIN: <code>${escapeHtml(t.ein)}</code>` : ''}</p>
                            <p style="margin:0 0 4px;">Gross Registration Contribution: <strong>$${parseFloat(t.amount_paid).toFixed(2)}</strong></p>
                            <p style="margin:0 0 4px;">Goods & Services FMV Received (Greens/Cart/Luncheon): <strong>$${parseFloat(t.total_fmv).toFixed(2)}</strong></p>
                            <p style="margin:0 0 6px;">Eligible Tax-Deductible Donation: <strong style="color:#166534; font-size:13px;">$${parseFloat(t.deductible_amount).toFixed(2)}</strong></p>
                            <p style="margin:0; font-size:11px; color:#78716c;">No goods or services were provided in exchange for this contribution other than those specified above. Retain this receipt for your personal tax records.</p>
                        `;
                    }
                    const pdfAction = document.getElementById('golfSuccessPdfAction');
                    const pdfLink = document.getElementById('golfSuccessPdfLink');
                    if (pdfAction && pdfLink && data.pdf_receipt_url) {
                        pdfLink.href = data.pdf_receipt_url;
                        pdfAction.style.display = 'block';
                    } else if (pdfAction) {
                        pdfAction.style.display = 'none';
                    }
                }
            } else {
                showError(data.error || 'Failed to finalize registration.');
            }
        });
    }

    function setLoading(isLoading) {
        if (!submitBtn) return;
        submitBtn.disabled = isLoading;
        const txt = submitBtn.querySelector('.btn-text');
        const spinner = submitBtn.querySelector('.btn-spinner');
        if (txt) txt.style.display = isLoading ? 'none' : 'inline';
        if (spinner) spinner.style.display = isLoading ? 'inline' : 'none';
    }

    function showError(msg) {
        if (globalError && globalErrorText) {
            globalErrorText.textContent = msg;
            globalError.style.display = 'block';
        }
        if (stripeErrorMsg) {
            stripeErrorMsg.textContent = msg;
            stripeErrorMsg.style.display = 'block';
        }
        if (paypalErrorMsg) {
            paypalErrorMsg.textContent = msg;
            paypalErrorMsg.style.display = 'block';
        }
    }

    function hideError() {
        if (globalError) {
            globalError.style.display = 'none';
            if (globalErrorText) globalErrorText.textContent = '';
        }
        if (stripeErrorMsg) {
            stripeErrorMsg.style.display = 'none';
            stripeErrorMsg.textContent = '';
        }
        if (paypalErrorMsg) {
            paypalErrorMsg.style.display = 'none';
            paypalErrorMsg.textContent = '';
        }
    }
}

/**
 * 2b. Standby Waitlist Modal & Promotion Logic
 */
function initWaitlistModal() {
    const modal = document.getElementById('golfWaitlistModal');
    if (!modal) return;

    const closeBtn = document.getElementById('golfWaitlistModalClose');
    const cancelBtn = document.getElementById('golfWaitlistCancelBtn');
    const doneBtn = document.getElementById('golfWaitlistDoneBtn');
    const form = document.getElementById('golfWaitlistForm');
    const successState = document.getElementById('golfWaitlistSuccess');
    const errorMsg = document.getElementById('waitlistErrorMsg');
    const submitBtn = document.getElementById('btnSubmitWaitlist');

    const inputEventId = document.getElementById('waitlistEventId');
    const inputPkgId = document.getElementById('waitlistPackageId');
    const displayPkg = document.getElementById('waitlistPackageDisplay');
    const selectSlots = document.getElementById('waitlist_player_count');

    function openModal(data) {
        if (inputEventId && data.eventId) inputEventId.value = data.eventId;
        if (inputPkgId) inputPkgId.value = data.packageId || 'individual';
        if (displayPkg) displayPkg.textContent = data.packageName || 'Tournament Golfer (Standby)';
        if (selectSlots && data.players) selectSlots.value = String(data.players);

        if (form) form.style.display = 'block';
        if (successState) successState.style.display = 'none';
        if (errorMsg) errorMsg.style.display = 'none';

        modal.style.display = 'flex';
    }

    function closeModal() {
        modal.style.display = 'none';
    }

    // Attach to triggers
    document.querySelectorAll('.golf-btn-open-waitlist').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const eventId = this.getAttribute('data-event-id');
            const pkgId = this.getAttribute('data-package-id');
            const pkgName = this.getAttribute('data-package-name');
            const players = this.getAttribute('data-players');
            openModal({ eventId, packageId: pkgId, packageName: pkgName, players });
        });
    });

    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (doneBtn) doneBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });

    // Form submission
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (errorMsg) errorMsg.style.display = 'none';

            const name = (document.getElementById('waitlist_name')?.value || '').trim();
            const email = (document.getElementById('waitlist_email')?.value || '').trim();
            const phone = (document.getElementById('waitlist_phone')?.value || '').trim();
            const company = (document.getElementById('waitlist_company')?.value || '').trim();
            const playerCount = parseInt(selectSlots?.value || '1', 10);
            const notes = (document.getElementById('waitlist_notes')?.value || '').trim();
            const eventId = parseInt(inputEventId?.value || '0', 10);
            const packageId = inputPkgId?.value || 'individual';

            if (!name || !email || !phone) {
                if (errorMsg) {
                    errorMsg.textContent = 'Please fill in all required fields (Name, Email, Phone).';
                    errorMsg.style.display = 'block';
                }
                return;
            }

            if (submitBtn) {
                submitBtn.disabled = true;
                const txt = submitBtn.querySelector('.btn-text');
                const spin = submitBtn.querySelector('.btn-spinner');
                if (txt) txt.style.display = 'none';
                if (spin) spin.style.display = 'inline';
            }

            const restUrl = (window.shotgun_pro_data && window.shotgun_pro_data.rest_url) ? (window.shotgun_pro_data.rest_url + 'waitlist') : '/wp-json/golf/v1/waitlist';

            fetch(restUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (window.shotgun_pro_data && window.shotgun_pro_data.nonce) ? window.shotgun_pro_data.nonce : '',
                },
                body: JSON.stringify({
                    event_id: eventId,
                    package_id: packageId,
                    name: name,
                    email: email,
                    phone: phone,
                    company: company,
                    player_count: playerCount,
                    notes: notes,
                    golf_verification_hp: document.getElementById('waitlist_verification_hp')?.value || '',
                }),
            })
            .then(res => res.json())
            .then(data => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    const txt = submitBtn.querySelector('.btn-text');
                    const spin = submitBtn.querySelector('.btn-spinner');
                    if (txt) txt.style.display = 'inline';
                    if (spin) spin.style.display = 'none';
                }

                if (data.success) {
                    form.style.display = 'none';
                    if (successState) successState.style.display = 'block';
                } else {
                    if (errorMsg) {
                        errorMsg.textContent = data.message || 'Error processing request.';
                        errorMsg.style.display = 'block';
                    }
                }
            })
            .catch(() => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    const txt = submitBtn.querySelector('.btn-text');
                    const spin = submitBtn.querySelector('.btn-spinner');
                    if (txt) txt.style.display = 'inline';
                    if (spin) spin.style.display = 'none';
                }
                if (errorMsg) {
                    errorMsg.textContent = 'Network communication error. Please try again.';
                    errorMsg.style.display = 'block';
                }
            });
        });
    }

    // Auto-open invitation checkout if promote_token in URL
    const urlParams = new URLSearchParams(window.location.search);
    const promoteToken = urlParams.get('promote_token');
    if (promoteToken) {
        const firstRegisterBtn = document.querySelector('.golf-btn-open-register') || document.querySelector('.golf-btn-open-waitlist');
        if (firstRegisterBtn && typeof firstRegisterBtn.click === 'function') {
            firstRegisterBtn.click();
            const modalTitle = document.getElementById('modalPackageTitle');
            if (modalTitle) {
                modalTitle.innerHTML += ' <span style="font-size:12px; background:#dcfce7; color:#166534; padding:2px 6px; border-radius:4px; font-weight:700;">Standby Spot Released</span>';
            }
        }
    }
}

/**
 * 3. Frontend Operations Kiosk & Check-in Terminal Logic
 */
function initFrontendDashboard() {
    const kioskWrap = document.getElementById('golfKioskContainer');
    if (!kioskWrap) return;

    // A. PIN Login Form
    const loginForm = document.getElementById('golfKioskLoginForm');
    const pinInput = document.getElementById('kioskPinInput');
    const loginError = document.getElementById('kioskLoginError');
    const unlockBtn = document.getElementById('btnUnlockKiosk');
    const btnTogglePin = document.getElementById('btnTogglePinVisibility');
    const btnAdminQuickUnlock = document.getElementById('btnAdminQuickUnlock');

    // Show / Hide Passcode Eye Toggle
    if (btnTogglePin && pinInput) {
        btnTogglePin.addEventListener('click', function (e) {
            e.preventDefault();
            if (pinInput.type === 'password') {
                pinInput.type = 'text';
                btnTogglePin.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';
            } else {
                pinInput.type = 'password';
                btnTogglePin.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
            }
            pinInput.focus();
        });
    }

    // Admin Session Quick Unlock
    if (btnAdminQuickUnlock) {
        btnAdminQuickUnlock.addEventListener('click', function (e) {
            e.preventDefault();
            document.cookie = "golf_kiosk_locked=; path=/; expires=Thu, 01 Jan 1970 00:00:00 UTC";
            window.location.reload();
        });
    }

    // Admin Passcode Assistant (Frontend Kiosk Lockscreen)
    const kioskAdminPinDisplay   = document.getElementById('kioskAdminPinDisplay');
    const btnToggleKioskAdminPin = document.getElementById('btnToggleKioskAdminPin');
    const btnCopyKioskAdminPin   = document.getElementById('btnCopyKioskAdminPin');
    const btnResetKioskAdminPin  = document.getElementById('btnResetKioskAdminPin');
    const kioskAdminPinFeedback  = document.getElementById('kioskAdminPinFeedback');

    if (btnToggleKioskAdminPin && kioskAdminPinDisplay) {
        btnToggleKioskAdminPin.addEventListener('click', function (e) {
            e.preventDefault();
            const currentPin = kioskAdminPinDisplay.getAttribute('data-pin') || '';
            const isMasked   = kioskAdminPinDisplay.textContent.includes('•');
            if (isMasked) {
                kioskAdminPinDisplay.textContent = currentPin;
                btnToggleKioskAdminPin.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';
            } else {
                kioskAdminPinDisplay.textContent = '••••';
                btnToggleKioskAdminPin.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
            }
        });
    }

    if (btnCopyKioskAdminPin && kioskAdminPinDisplay) {
        btnCopyKioskAdminPin.addEventListener('click', function (e) {
            e.preventDefault();
            const currentPin = kioskAdminPinDisplay.getAttribute('data-pin') || '';
            if (!currentPin) return;

            const notifyCopied = function () {
                if (kioskAdminPinFeedback) {
                    kioskAdminPinFeedback.textContent = '✓ Passcode copied to clipboard!';
                    kioskAdminPinFeedback.style.display = 'block';
                    setTimeout(function () {
                        kioskAdminPinFeedback.style.display = 'none';
                    }, 2500);
                }
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(currentPin).then(notifyCopied).catch(function () {
                    prompt('Copy passcode:', currentPin);
                });
            } else {
                prompt('Copy passcode:', currentPin);
            }
        });
    }

    if (btnResetKioskAdminPin && kioskAdminPinDisplay) {
        btnResetKioskAdminPin.addEventListener('click', function (e) {
            e.preventDefault();
            const suggested = String(Math.floor(2000 + Math.random() * 7999));
            const promptVal = prompt('Reset Volunteer Passcode:\nEnter a new 4-8 digit passcode (or accept the suggested random PIN):', suggested);
            if (promptVal === null) return;

            const newPin = promptVal.trim();
            if (!newPin || !/^[0-9]{4,8}$/.test(newPin)) {
                alert('Passcode must be 4 to 8 numeric digits.');
                return;
            }
            if (['1234', '0000', '1111', '12345678'].includes(newPin)) {
                alert('Trivial passcodes (like 1234 or 0000) are not permitted.');
                return;
            }

            btnResetKioskAdminPin.disabled = true;
            btnResetKioskAdminPin.textContent = 'Updating...';

            const formNonce = document.querySelector('input[name="nonce"]')?.value;
            const nonce = formNonce || (window.shotgun_pro_data && shotgun_pro_data.kiosk_nonce) || '';
            const ajaxUrl = (window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php';

            const params = new URLSearchParams();
            params.append('action', 'golf_admin_reset_pin');
            params.append('nonce', nonce);
            params.append('pin', newPin);

            fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params
            })
            .then(res => res.json())
            .then(data => {
                btnResetKioskAdminPin.disabled = false;
                btnResetKioskAdminPin.textContent = 'Reset';
                if (data.success && data.data && data.data.pin) {
                    const updatedPin = String(data.data.pin);
                    kioskAdminPinDisplay.setAttribute('data-pin', updatedPin);
                    if (!kioskAdminPinDisplay.textContent.includes('•')) {
                        kioskAdminPinDisplay.textContent = updatedPin;
                    }
                    if (kioskAdminPinFeedback) {
                        kioskAdminPinFeedback.textContent = '✓ Passcode updated successfully!';
                        kioskAdminPinFeedback.style.display = 'block';
                        setTimeout(function () {
                            kioskAdminPinFeedback.style.display = 'none';
                        }, 3000);
                    }
                } else {
                    alert(data.data && data.data.message ? data.data.message : 'Failed to update passcode.');
                }
            })
            .catch(() => {
                btnResetKioskAdminPin.disabled = false;
                btnResetKioskAdminPin.textContent = 'Reset';
                alert('Connection error. Please try again.');
            });
        });
    }

    if (loginForm) {
        loginForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const pin = pinInput ? pinInput.value.trim() : '';
            if (!pin) {
                showLoginError('Please enter the committee passcode.');
                if (pinInput) pinInput.focus();
                return;
            }

            setUnlockLoading(true);
            hideLoginError();

            const formNonce = loginForm.querySelector('input[name="nonce"]')?.value;
            const nonce = formNonce || (window.shotgun_pro_data && shotgun_pro_data.kiosk_nonce) || '';
            const ajaxUrl = (window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php';

            const params = new URLSearchParams();
            params.append('action', 'golf_staff_login');
            params.append('pin', pin);
            params.append('nonce', nonce);

            fetch(ajaxUrl, {
                method: 'POST',
                body: params,
            })
            .then(res => res.json())
            .then(data => {
                setUnlockLoading(false);
                if (data.success) {
                    // Remove client-side explicit lock cookie if present
                    document.cookie = "golf_kiosk_locked=; path=/; expires=Thu, 01 Jan 1970 00:00:00 UTC";
                    const url = new URL(window.location.href);
                    url.searchParams.delete('lock');
                    url.searchParams.delete('action');
                    window.location.href = url.toString();
                } else {
                    const card = document.querySelector('.golf-lock-card');
                    if (card) {
                        card.classList.remove('golf-shake');
                        void card.offsetWidth;
                        card.classList.add('golf-shake');
                    }
                    showLoginError(data.data && data.data.message ? data.data.message : 'Invalid passcode. Please try again.');
                    if (data.data && data.data.locked) {
                        if (pinInput) {
                            pinInput.disabled = true;
                            pinInput.placeholder = 'LOCKED';
                        }
                        if (unlockBtn) {
                            unlockBtn.disabled = true;
                            unlockBtn.classList.add('disabled');
                        }
                    } else if (pinInput) {
                        pinInput.value = '';
                        pinInput.focus();
                    }
                }
            })
            .catch(() => {
                setUnlockLoading(false);
                showLoginError('Connection error. Please try again.');
            });
        });
    }

    function setUnlockLoading(loading) {
        if (!unlockBtn) return;
        unlockBtn.disabled = loading;
        const txt = unlockBtn.querySelector('.btn-text');
        const spinner = unlockBtn.querySelector('.btn-spinner');
        if (txt) txt.style.display = loading ? 'none' : 'inline';
        if (spinner) spinner.style.display = loading ? 'inline' : 'none';
    }

    function showLoginError(msg) {
        if (!loginError) return;
        loginError.textContent = msg;
        loginError.style.display = 'block';
    }

    function hideLoginError() {
        if (!loginError) return;
        loginError.style.display = 'none';
    }

    // B. Lock Terminal Global Function & Buttons
    window.shotgunLockTerminal = function () {
        const lockButtons = document.querySelectorAll('.btn-lock-kiosk, #btnLockKiosk, #btnLockKioskCanvas');
        lockButtons.forEach(b => {
            b.disabled = true;
            b.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg> Locking...';
        });

        // Set explicit lock cookie on client immediately
        document.cookie = "golf_kiosk_locked=1; path=/; max-age=86400";
        document.cookie = "golf_staff_auth=; path=/; expires=Thu, 01 Jan 1970 00:00:00 UTC";

        const formNonce = document.querySelector('input[name="nonce"]')?.value;
        const nonce = formNonce || (window.shotgun_pro_data && shotgun_pro_data.kiosk_nonce) || '';
        const ajaxUrl = (window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php';

        const params = new URLSearchParams();
        params.append('action', 'golf_staff_logout');
        params.append('nonce', nonce);

        fetch(ajaxUrl, {
            method: 'POST',
            body: params,
        })
        .finally(() => {
            const url = new URL(window.location.href);
            url.searchParams.delete('lock');
            window.location.href = url.toString();
        });
    };

    document.querySelectorAll('.btn-lock-kiosk, #btnLockKiosk, #btnLockKioskCanvas').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            window.shotgunLockTerminal();
        });
    });

    // Offline Kiosk Mode & Reconnect Sync Engine
    const kioskContainer = document.getElementById('golfKioskContainer');
    const kioskEventId = kioskContainer ? (kioskContainer.getAttribute('data-event-id') || '0') : '0';

    function getKioskOfflineQueue() {
        try {
            return JSON.parse(localStorage.getItem('shotgun_kiosk_queue_' + kioskEventId) || '[]');
        } catch (e) {
            return [];
        }
    }

    function saveKioskOfflineQueue(queue) {
        try {
            localStorage.setItem('shotgun_kiosk_queue_' + kioskEventId, JSON.stringify(queue));
        } catch (e) {}
        updateKioskSyncBadge();
    }

    function enqueueKioskOfflineCheckin(regId, checked) {
        const queue = getKioskOfflineQueue();
        const existingIdx = queue.findIndex(item => item.reg_id == regId);
        const entry = {
            reg_id: regId,
            checked: checked ? 1 : 0,
            timestamp: new Date().toISOString()
        };
        if (existingIdx >= 0) {
            queue[existingIdx] = entry;
        } else {
            queue.push(entry);
        }
        saveKioskOfflineQueue(queue);
    }

    function updateKioskSyncBadge() {
        const queue = getKioskOfflineQueue();
        const syncBtn = document.getElementById('kioskSyncBtn');
        const syncCount = document.getElementById('kioskSyncCount');
        const statusDot = document.getElementById('kioskStatusDot');
        const statusText = document.getElementById('kioskStatusText');
        const statusWrap = document.getElementById('kioskConnectionStatus');

        const isOnline = navigator.onLine;

        if (statusDot) {
            statusDot.className = 'kiosk-status-dot ' + (isOnline ? 'online' : 'offline');
        }
        if (statusText) {
            statusText.textContent = isOnline ? 'Online' : 'Offline';
        }
        if (statusWrap) {
            statusWrap.classList.toggle('is-offline', !isOnline);
        }

        if (syncBtn && syncCount) {
            if (queue.length > 0) {
                syncBtn.style.display = 'inline-flex';
                syncCount.textContent = queue.length;
            } else {
                syncBtn.style.display = 'none';
            }
        }
    }

    function syncKioskOfflineQueue() {
        const queue = getKioskOfflineQueue();
        if (!queue.length || !navigator.onLine) return;

        const syncBtn = document.getElementById('kioskSyncBtn');
        if (syncBtn) {
            syncBtn.classList.add('is-syncing');
            syncBtn.disabled = true;
        }

        const params = new URLSearchParams();
        params.append('action', 'golf_kiosk_batch_sync');
        params.append('queue', JSON.stringify(queue));
        params.append('nonce', (window.shotgun_pro_data && shotgun_pro_data.kiosk_nonce) ? shotgun_pro_data.kiosk_nonce : '');

        fetch((window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php', {
            method: 'POST',
            body: params,
        })
        .then(res => res.json())
        .then(data => {
            if (syncBtn) {
                syncBtn.classList.remove('is-syncing');
                syncBtn.disabled = false;
            }
            if (data.success) {
                localStorage.removeItem('shotgun_kiosk_queue_' + kioskEventId);
                document.querySelectorAll('.kiosk-offline-badge').forEach(b => b.remove());
                updateKioskSyncBadge();

                if (data.data && data.data.stats) {
                    const cnt = document.getElementById('kioskCheckedInCount');
                    const bar = document.getElementById('kioskProgressBar');
                    if (cnt) cnt.textContent = `${data.data.stats.checked_in} / ${data.data.stats.total_players}`;
                    if (bar && data.data.stats.total_players > 0) {
                        const pct = Math.min(100, Math.round((data.data.stats.checked_in / data.data.stats.total_players) * 100));
                        bar.style.width = pct + '%';
                    }
                }
            }
        })
        .catch(() => {
            if (syncBtn) {
                syncBtn.classList.remove('is-syncing');
                syncBtn.disabled = false;
            }
        });
    }

    // Register Service Worker for offline app shell execution
    if ('serviceWorker' in navigator && (window.location.search.includes('standalone=1') || kioskContainer)) {
        const swUrl = (window.shotgun_pro_data && shotgun_pro_data.plugin_url) ? (shotgun_pro_data.plugin_url + '/assets/js/kiosk-sw.js') : '/wp-content/plugins/shotgun-golf-pro/assets/js/kiosk-sw.js';
        navigator.serviceWorker.register(swUrl).catch(e => {
            console.warn('[Shotgun Golf Pro] Kiosk service worker notice:', e);
        });
    }

    // Network status listeners
    window.addEventListener('online', () => {
        updateKioskSyncBadge();
        syncKioskOfflineQueue();
    });
    window.addEventListener('offline', () => {
        updateKioskSyncBadge();
    });

    // Sync button manual trigger
    const manualSyncBtn = document.getElementById('kioskSyncBtn');
    if (manualSyncBtn) {
        manualSyncBtn.addEventListener('click', (e) => {
            e.preventDefault();
            syncKioskOfflineQueue();
        });
    }

    // Helper to apply checkin state and offline indicator to card
    function applyCardCheckinUI(card, btn, checked, isQueuedOffline) {
        card.setAttribute('data-checked', checked ? '1' : '0');
        let badge = card.querySelector('.kiosk-offline-badge');
        if (checked) {
            card.classList.add('is-checked-in');
            card.classList.remove('is-pending');
            if (btn) {
                btn.classList.add('is-checked');
                const icon = btn.querySelector('.checkin-icon');
                if (icon) icon.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:14px;height:14px;"><polyline points="20 6 9 17 4 12"></polyline></svg>';
                const lbl = btn.querySelector('.checkin-label');
                if (lbl) lbl.textContent = 'Checked In';
            }

            if (isQueuedOffline) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'kiosk-offline-badge';
                    badge.textContent = 'Queued (Offline)';
                    const titleLine = card.querySelector('.kiosk-title-line');
                    if (titleLine) titleLine.appendChild(badge);
                }
            } else if (badge) {
                badge.remove();
            }
        } else {
            card.classList.remove('is-checked-in');
            card.classList.add('is-pending');
            if (btn) {
                btn.classList.remove('is-checked');
                const icon = btn.querySelector('.checkin-icon');
                if (icon) icon.innerHTML = '<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>';
                const lbl = btn.querySelector('.checkin-label');
                if (lbl) lbl.textContent = 'Check In';
            }
            if (badge) badge.remove();
        }
        updateProgressMetrics();
        if (typeof applyFilters === 'function') applyFilters();
    }

    // Initialize sync badge on load
    updateKioskSyncBadge();

    // C. Tab Switching
    const tabBtns = document.querySelectorAll('.kiosk-tab-btn');
    const tabPanes = document.querySelectorAll('.kiosk-tab-pane');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-tab');
            tabBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            tabPanes.forEach(pane => {
                if (pane.id === targetId) {
                    pane.style.display = 'block';
                } else {
                    pane.style.display = 'none';
                }
            });
        });
    });

    // D. Instant Search & Quick Filter Pills
    const searchInput = document.getElementById('kioskSearchInput');
    const searchClear = document.getElementById('kioskSearchClear');
    const filterPills = document.querySelectorAll('.kiosk-filter-pill');
    const cards = document.querySelectorAll('.kiosk-card');
    let currentFilter = 'all';

    function applyFilters() {
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';

        if (searchClear) {
            searchClear.style.display = query.length > 0 ? 'flex' : 'none';
        }

        cards.forEach(card => {
            const searchData = (card.getAttribute('data-search') || '').toLowerCase();
            const isChecked = card.getAttribute('data-checked') === '1';
            const isSponsor = card.getAttribute('data-is-sponsor') === '1';

            // Filter match
            let matchesFilter = true;
            if (currentFilter === 'pending') {
                matchesFilter = !isChecked;
            } else if (currentFilter === 'checked') {
                matchesFilter = isChecked;
            } else if (currentFilter === 'sponsor') {
                matchesFilter = isSponsor;
            } else if (currentFilter === 'unpaired') {
                matchesFilter = (card.getAttribute('data-unpaired') === '1');
            }

            // Search match
            const matchesSearch = !query || searchData.includes(query);

            if (matchesFilter && matchesSearch) {
                card.style.display = '';
            } else {
                card.style.display = 'none';
            }
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    if (searchClear) {
        searchClear.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus();
            }
            applyFilters();
        });
    }

    filterPills.forEach(pill => {
        pill.addEventListener('click', function () {
            filterPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            currentFilter = pill.getAttribute('data-filter') || 'all';
            applyFilters();
        });
    });

    // E. Real-Time Check-In Toggle
    const checkinBtns = document.querySelectorAll('.kiosk-checkin-btn');
    const checkedInCountEl = document.getElementById('kioskCheckedInCount');
    const progressBarEl = document.getElementById('kioskProgressBar');

    function updateProgressMetrics() {
        const total = cards.length;
        const checkedCount = document.querySelectorAll('.kiosk-card[data-checked="1"]').length;
        if (checkedInCountEl) {
            checkedInCountEl.textContent = checkedCount + ' / ' + total;
        }
        if (progressBarEl && total > 0) {
            const pct = Math.min(100, Math.round((checkedCount / total) * 100));
            progressBarEl.style.width = pct + '%';
        }
    }

    checkinBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const regId = btn.getAttribute('data-reg-id');
            const card = document.getElementById('kioskCard-' + regId);
            if (!card) return;

            const wasChecked = card.getAttribute('data-checked') === '1';
            const newChecked = wasChecked ? 0 : 1;

            btn.disabled = true;

            // If terminal is currently offline, queue check-in locally & update UI immediately
            if (!navigator.onLine) {
                btn.disabled = false;
                applyCardCheckinUI(card, btn, newChecked, true);
                enqueueKioskOfflineCheckin(regId, newChecked);
                if (newChecked) playCheckinChime();
                return;
            }

            const params = new URLSearchParams();
            params.append('action', 'golf_toggle_checkin');
            params.append('reg_id', regId);
            params.append('checked', newChecked);
            params.append('nonce', (window.shotgun_pro_data && shotgun_pro_data.kiosk_nonce) ? shotgun_pro_data.kiosk_nonce : '');

            fetch((window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: params,
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    applyCardCheckinUI(card, btn, newChecked, false);
                    if (newChecked) playCheckinChime();
                } else {
                    applyCardCheckinUI(card, btn, wasChecked ? 1 : 0, false);
                }
            })
            .catch(() => {
                // If fetch failed due to network drop, seamlessly queue offline
                btn.disabled = false;
                applyCardCheckinUI(card, btn, newChecked, true);
                enqueueKioskOfflineCheckin(regId, newChecked);
                if (newChecked) playCheckinChime();
            });
        });
    });

    // F. Starting Hole Autosave
    const holeInputs = document.querySelectorAll('.kiosk-hole-input');
    holeInputs.forEach(input => {
        input.addEventListener('change', function () {
            const regId = input.getAttribute('data-reg-id');
            const holeVal = input.value.trim().toUpperCase();
            input.value = holeVal;

            const params = new URLSearchParams();
            params.append('action', 'golf_save_hole');
            params.append('reg_id', regId);
            params.append('hole', holeVal);
            params.append('nonce', (window.shotgun_pro_data && shotgun_pro_data.kiosk_nonce) ? shotgun_pro_data.kiosk_nonce : '');

            fetch((window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: params,
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const originalBorder = input.style.borderColor;
                    input.style.border = '2px solid #10b981';
                    setTimeout(() => {
                        input.style.border = '';
                    }, 1200);

                    // Update search attribute on parent card
                    const card = document.getElementById('kioskCard-' + regId);
                    if (card) {
                        const curSearch = card.getAttribute('data-search') || '';
                        card.setAttribute('data-search', curSearch + ' ' + holeVal.toLowerCase());
                    }
                }
            });
        });
    });

    // G. Scores & Awards Save Form
    const awardsForm = document.getElementById('kioskAwardsForm');
    const saveScoresBtn = document.getElementById('btnSaveScores');
    const scoresFeedback = document.getElementById('scoresFeedback');

    if (awardsForm) {
        awardsForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!saveScoresBtn) return;

            saveScoresBtn.disabled = true;
            const txt = saveScoresBtn.querySelector('.btn-text');
            const spinner = saveScoresBtn.querySelector('.btn-spinner');
            if (txt) txt.style.display = 'none';
            if (spinner) spinner.style.display = 'inline';
            if (scoresFeedback) scoresFeedback.style.display = 'none';

            const formData = new FormData(awardsForm);

            fetch((window.shotgun_pro_data && shotgun_pro_data.ajax_url) ? shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: formData,
            })
            .then(res => res.json())
            .then(data => {
                saveScoresBtn.disabled = false;
                if (txt) txt.style.display = 'inline';
                if (spinner) spinner.style.display = 'none';

                if (scoresFeedback) {
                    if (data.success) {
                        scoresFeedback.className = 'scores-feedback success';
                        scoresFeedback.textContent = data.data && data.data.message ? data.data.message : 'Scores and podium published successfully!';
                    } else {
                        scoresFeedback.className = 'scores-feedback error';
                        scoresFeedback.textContent = data.data && data.data.message ? data.data.message : 'Failed to save scores.';
                    }
                    scoresFeedback.style.display = 'inline-block';
                    setTimeout(() => {
                        scoresFeedback.style.display = 'none';
                    }, 5000);
                }
            })
            .catch(() => {
                saveScoresBtn.disabled = false;
                if (txt) txt.style.display = 'inline';
                if (spinner) spinner.style.display = 'none';
                if (scoresFeedback) {
                    scoresFeedback.className = 'scores-feedback error';
                    scoresFeedback.textContent = 'Network error saving scores.';
                    scoresFeedback.style.display = 'inline-block';
                }
            });
        });
    }

    // G2. Live Scoring Controls & Committee Score Overrides
    const eventId = kioskWrap.getAttribute('data-event-id');
    const restBase = (window.shotgun_pro_data && shotgun_pro_data.rest_url) ? shotgun_pro_data.rest_url : '/wp-json/golf/v1/';
    const restNonce = (window.shotgun_pro_data && shotgun_pro_data.nonce) ? shotgun_pro_data.nonce : '';

    const btnOpenScoring = document.getElementById('btnOpenScoring');
    const btnCloseScoring = document.getElementById('btnCloseScoring');
    const btnCertifyScoring = document.getElementById('btnCertifyScoring');
    const kioskScoringDot = document.getElementById('kioskScoringDot');
    const kioskScoringStatusText = document.getElementById('kioskScoringStatusText');

    function updateScoringStatus(status) {
        if (!eventId) return;
        const url = restBase + 'scoring-status';
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            },
            body: JSON.stringify({
                event_id: parseInt(eventId, 10),
                status: status
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (kioskScoringDot) {
                    kioskScoringDot.className = 'kiosk-status-dot status-' + status;
                }
                if (kioskScoringStatusText) {
                    if (status === 'live') {
                        kioskScoringStatusText.innerHTML = 'LIVE &bull; Accepting Hole Scores';
                    } else if (status === 'certified') {
                        kioskScoringStatusText.innerHTML = 'CERTIFIED &bull; Results & Podium Locked';
                    } else {
                        kioskScoringStatusText.innerHTML = 'CLOSED &bull; Scoring Suspended';
                    }
                }
                if (btnOpenScoring) {
                    btnOpenScoring.disabled = (status === 'live');
                    btnOpenScoring.style.opacity = (status === 'live') ? '0.6' : '1';
                }
                if (btnCloseScoring) {
                    btnCloseScoring.disabled = (status === 'closed');
                    btnCloseScoring.style.opacity = (status === 'closed') ? '0.6' : '1';
                }

                if (status === 'certified') {
                    // Fetch latest certified leaderboard and populate podium champions
                    fetch(restBase + 'leaderboard?event_id=' + eventId)
                        .then(r => r.json())
                        .then(lbData => {
                            if (lbData.success && lbData.leaderboard && lbData.leaderboard.teams) {
                                const teams = lbData.leaderboard.teams;
                                const champTeamInp = document.getElementById('champTeamInput');
                                const champScoreInp = document.getElementById('champScoreInput');
                                const secondTeamInp = document.getElementById('secondTeamInput');
                                const secondScoreInp = document.getElementById('secondScoreInput');
                                const thirdTeamInp = document.getElementById('thirdTeamInput');
                                const thirdScoreInp = document.getElementById('thirdScoreInput');

                                if (teams[0] && teams[0].thru > 0) {
                                    if (champTeamInp) champTeamInp.value = teams[0].team_name;
                                    if (champScoreInp) champScoreInp.value = teams[0].total + ' (' + teams[0].to_par_display + ')';
                                }
                                if (teams[1] && teams[1].thru > 0) {
                                    if (secondTeamInp) secondTeamInp.value = teams[1].team_name;
                                    if (secondScoreInp) secondScoreInp.value = teams[1].total + ' (' + teams[1].to_par_display + ')';
                                }
                                if (teams[2] && teams[2].thru > 0) {
                                    if (thirdTeamInp) thirdTeamInp.value = teams[2].team_name;
                                    if (thirdScoreInp) thirdScoreInp.value = teams[2].total + ' (' + teams[2].to_par_display + ')';
                                }

                                alert('Tournament officially certified! USGA retrogression tie-breakers applied and 1st, 2nd, and 3rd place champions auto-populated into awards form below.');
                            }
                        });
                }
            } else {
                alert(data.message || 'Failed to update scoring status.');
            }
        })
        .catch(() => {
            alert('Network error communicating with scoring engine.');
        });
    }

    if (btnOpenScoring) {
        btnOpenScoring.addEventListener('click', function() {
            updateScoringStatus('live');
        });
    }
    if (btnCloseScoring) {
        btnCloseScoring.addEventListener('click', function() {
            updateScoringStatus('closed');
        });
    }
    if (btnCertifyScoring) {
        btnCertifyScoring.addEventListener('click', function() {
            if (confirm('Certify official tournament results and lock podium? This will compute USGA retrogression tie-breakers and finalize 1st, 2nd, and 3rd place champions.')) {
                updateScoringStatus('certified');
            }
        });
    }

    // Copy Scorecard URL buttons
    document.querySelectorAll('.btn-copy-score-url').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const url = btn.getAttribute('data-url');
            if (!url) return;
            navigator.clipboard.writeText(url).then(() => {
                const orig = btn.innerHTML;
                btn.innerHTML = '<span style="color:#059669; font-weight:700;">✓ Copied!</span>';
                setTimeout(() => { btn.innerHTML = orig; }, 2000);
            }).catch(() => {
                prompt('Copy Scorecard URL:', url);
            });
        });
    });

    // Score Override Modal Handlers
    const overrideModal = document.getElementById('golfScoreOverrideModal');
    const overrideForm = document.getElementById('golfScoreOverrideForm');
    const closeOverrideBtn = document.getElementById('btnCloseOverrideModal');
    const cancelOverrideBtn = document.getElementById('btnCancelOverride');
    const overrideBackdrop = document.getElementById('golfOverrideBackdrop');
    const overrideRegIdInput = document.getElementById('overrideRegId');
    const overrideTeamTitle = document.getElementById('overrideTeamTitle');
    const overrideTeamSubtitle = document.getElementById('overrideTeamSubtitle');
    const overrideThruDisplay = document.getElementById('overrideThruDisplay');
    const overrideTotalDisplay = document.getElementById('overrideTotalDisplay');
    const overrideToParDisplay = document.getElementById('overrideToParDisplay');
    const overridePuttsDisplay = document.getElementById('overridePuttsDisplay');
    const overrideModalFeedback = document.getElementById('overrideModalFeedback');
    const saveOverrideBtn = document.getElementById('btnSaveOverride');

    function closeOverrideModal() {
        if (overrideModal) overrideModal.style.display = 'none';
        if (overrideModalFeedback) overrideModalFeedback.style.display = 'none';
    }

    if (closeOverrideBtn) closeOverrideBtn.addEventListener('click', closeOverrideModal);
    if (cancelOverrideBtn) cancelOverrideBtn.addEventListener('click', closeOverrideModal);
    if (overrideBackdrop) overrideBackdrop.addEventListener('click', closeOverrideModal);

    function recalcOverrideTotals() {
        if (!overrideModal) return;
        let thru = 0;
        let grossTotal = 0;
        let puttsTotal = 0;
        let parSum = 0;

        overrideModal.querySelectorAll('.override-gross-input').forEach(inp => {
            const h = inp.getAttribute('data-hole');
            const par = parseInt(inp.getAttribute('data-par'), 10) || 4;
            const puttsInp = overrideModal.querySelector(`.override-putts-input[data-hole="${h}"]`);
            const gVal = parseInt(inp.value, 10);
            const pVal = puttsInp ? parseInt(puttsInp.value, 10) : 0;

            if (!isNaN(gVal) && gVal > 0) {
                thru++;
                grossTotal += gVal;
                parSum += par;
                if (!isNaN(pVal)) puttsTotal += pVal;
            }
        });

        if (overrideThruDisplay) overrideThruDisplay.textContent = thru + ' / 18';
        if (overrideTotalDisplay) overrideTotalDisplay.textContent = (thru > 0) ? grossTotal : '—';
        if (overridePuttsDisplay) overridePuttsDisplay.textContent = (thru > 0) ? puttsTotal : '—';

        if (overrideToParDisplay) {
            if (thru === 0) {
                overrideToParDisplay.textContent = 'E';
                overrideToParDisplay.style.color = '#ffffff';
            } else {
                const diff = grossTotal - parSum;
                if (diff === 0) {
                    overrideToParDisplay.textContent = 'E';
                    overrideToParDisplay.style.color = '#ffffff';
                } else if (diff < 0) {
                    overrideToParDisplay.textContent = diff;
                    overrideToParDisplay.style.color = '#10b981';
                } else {
                    overrideToParDisplay.textContent = '+' + diff;
                    overrideToParDisplay.style.color = '#fbbf24';
                }
            }
        }
    }

    if (overrideModal) {
        overrideModal.querySelectorAll('.override-gross-input, .override-putts-input').forEach(inp => {
            inp.addEventListener('input', recalcOverrideTotals);
            inp.addEventListener('change', recalcOverrideTotals);
        });
    }

    document.querySelectorAll('.btn-override-score').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const regId = btn.getAttribute('data-reg-id');
            const team = btn.getAttribute('data-team') || 'Team';
            const startHole = btn.getAttribute('data-start') || '1A';
            let scores = {};
            try {
                scores = JSON.parse(btn.getAttribute('data-scores') || '{}');
            } catch(e) {
                scores = {};
            }

            if (overrideRegIdInput) overrideRegIdInput.value = regId;
            if (overrideTeamTitle) overrideTeamTitle.textContent = team;
            if (overrideTeamSubtitle) overrideTeamSubtitle.textContent = 'Starting Hole: ' + startHole;
            if (overrideModalFeedback) overrideModalFeedback.style.display = 'none';

            if (overrideModal) {
                for (let h = 1; h <= 18; h++) {
                    const gInp = overrideModal.querySelector(`.override-gross-input[data-hole="${h}"]`);
                    const pInp = overrideModal.querySelector(`.override-putts-input[data-hole="${h}"]`);
                    const hScore = scores[h] || {};
                    if (gInp) gInp.value = (hScore.g !== undefined && hScore.g !== null) ? hScore.g : '';
                    if (pInp) pInp.value = (hScore.p !== undefined && hScore.p !== null) ? hScore.p : '';
                }
                recalcOverrideTotals();
                overrideModal.style.display = 'flex';
            }
        });
    });

    if (overrideForm) {
        overrideForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const regId = overrideRegIdInput ? overrideRegIdInput.value : '';
            if (!regId) return;

            const scores = {};
            for (let h = 1; h <= 18; h++) {
                const gInp = overrideModal.querySelector(`.override-gross-input[data-hole="${h}"]`);
                const pInp = overrideModal.querySelector(`.override-putts-input[data-hole="${h}"]`);
                const gVal = gInp && gInp.value ? parseInt(gInp.value, 10) : null;
                const pVal = pInp && pInp.value ? parseInt(pInp.value, 10) : 0;
                if (gVal !== null && !isNaN(gVal)) {
                    scores[h] = {
                        g: gVal,
                        p: isNaN(pVal) ? 0 : pVal,
                        ts: Date.now(),
                        dev: 'kiosk-director'
                    };
                }
            }

            if (saveOverrideBtn) {
                saveOverrideBtn.disabled = true;
                const txt = saveOverrideBtn.querySelector('.btn-text');
                const spin = saveOverrideBtn.querySelector('.btn-spinner');
                if (txt) txt.style.display = 'none';
                if (spin) spin.style.display = 'inline';
            }

            fetch(restBase + 'score-override', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({
                    event_id: parseInt(eventId, 10),
                    registration_id: parseInt(regId, 10),
                    scores: scores
                })
            })
            .then(res => res.json())
            .then(data => {
                if (saveOverrideBtn) {
                    saveOverrideBtn.disabled = false;
                    const txt = saveOverrideBtn.querySelector('.btn-text');
                    const spin = saveOverrideBtn.querySelector('.btn-spinner');
                    if (txt) txt.style.display = 'inline';
                    if (spin) spin.style.display = 'none';
                }

                if (data.success) {
                    if (overrideModalFeedback) {
                        overrideModalFeedback.className = 'override-feedback success';
                        overrideModalFeedback.textContent = 'Team scorecard updated successfully! Recalculating leaderboard...';
                        overrideModalFeedback.style.display = 'block';
                    }
                    setTimeout(() => {
                        window.location.reload();
                    }, 1200);
                } else {
                    if (overrideModalFeedback) {
                        overrideModalFeedback.className = 'override-feedback error';
                        overrideModalFeedback.textContent = data.message || 'Failed to update scorecard.';
                        overrideModalFeedback.style.display = 'block';
                    }
                }
            })
            .catch(() => {
                if (saveOverrideBtn) {
                    saveOverrideBtn.disabled = false;
                    const txt = saveOverrideBtn.querySelector('.btn-text');
                    const spin = saveOverrideBtn.querySelector('.btn-spinner');
                    if (txt) txt.style.display = 'inline';
                    if (spin) spin.style.display = 'none';
                }
                if (overrideModalFeedback) {
                    overrideModalFeedback.className = 'override-feedback error';
                    overrideModalFeedback.textContent = 'Network error saving scores.';
                    overrideModalFeedback.style.display = 'block';
                }
            });
        });
    }

    // H. Tablet QR FastPass Scanner & Melodic Web Audio Chime
    const qrModal = document.getElementById('golfQrModal');
    const launchQrBtn = document.getElementById('btnLaunchQrScanner');
    const closeQrBtn = document.getElementById('btnCloseQrModal');
    const qrBackdrop = document.getElementById('golfQrBackdrop');
    const qrVideo = document.getElementById('golfQrVideo');
    const qrCamError = document.getElementById('golfQrCameraError');
    const qrResult = document.getElementById('golfQrScanResult');
    const manualPassInput = document.getElementById('manualPassIdInput');
    const manualCheckinBtn = document.getElementById('btnManualPassCheckin');

    let stream = null;
    let scanInterval = null;
    let isScanningActive = false;

    // Dual-tone melodic audio chime via Web Audio API (Zero external audio file dependency)
    function playCheckinChime() {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;

            // Tone 1: D5 (587.33 Hz)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, now);
            gain1.gain.setValueAtTime(0.25, now);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.2);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.2);

            // Tone 2: A5 (880 Hz) - Ascending octave fifth
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880, now + 0.12);
            gain2.gain.setValueAtTime(0.3, now + 0.12);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.45);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.12);
            osc2.stop(now + 0.45);
        } catch (e) {
            console.warn('AudioContext notice:', e);
        }
    }

    function openQrScanner() {
        if (!qrModal) return;
        qrModal.style.display = 'flex';
        if (qrResult) qrResult.style.display = 'none';
        if (qrCamError) qrCamError.style.display = 'none';
        isScanningActive = true;

        if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
            navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } }
            })
            .then(s => {
                stream = s;
                if (qrVideo) {
                    qrVideo.srcObject = stream;
                    qrVideo.play();
                }
                startDecodingLoop();
            })
            .catch(err => {
                console.warn('Camera access denied or unavailable:', err);
                if (qrCamError) qrCamError.style.display = 'flex';
            });
        } else {
            if (qrCamError) qrCamError.style.display = 'flex';
        }
    }

    function closeQrScanner() {
        isScanningActive = false;
        if (scanInterval) {
            clearInterval(scanInterval);
            scanInterval = null;
        }
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        if (qrVideo) {
            qrVideo.srcObject = null;
        }
        if (qrModal) qrModal.style.display = 'none';
    }

    function startDecodingLoop() {
        if (!('BarcodeDetector' in window)) {
            return;
        }

        const barcodeDetector = new BarcodeDetector({ formats: ['qr_code'] });
        scanInterval = setInterval(() => {
            if (!isScanningActive || !qrVideo || qrVideo.readyState < 2) return;
            barcodeDetector.detect(qrVideo)
                .then(barcodes => {
                    if (barcodes.length > 0 && isScanningActive) {
                        const rawVal = barcodes[0].rawValue;
                        handleQrPayloadDetected(rawVal);
                    }
                })
                .catch(() => {});
        }, 200);
    }

    function handleQrPayloadDetected(rawPayload) {
        if (!isScanningActive) return;
        isScanningActive = false;
        playCheckinChime();
        processCheckinRequest(rawPayload);
    }

    function processCheckinRequest(qrPayload) {
        if (qrResult) {
            qrResult.className = 'golf-qr-result processing';
            qrResult.innerHTML = `<span>⏳</span> Verifying FastPass & Recording Check-In...`;
            qrResult.style.display = 'block';
        }

        function extractRegIdFromPayload(payload) {
            if (!payload) return null;
            if (typeof payload === 'number') return payload;
            try {
                const parsed = JSON.parse(payload);
                if (parsed.reg_id) return parseInt(parsed.reg_id, 10);
                if (parsed.id) return parseInt(parsed.id, 10);
            } catch (e) {}
            const match = String(payload).match(/(\d+)/);
            return match ? parseInt(match[1], 10) : null;
        }

        function handleOfflineQrCheckin(payload) {
            const regId = extractRegIdFromPayload(payload);
            const card = regId ? (document.getElementById('kioskCard-' + regId) || document.querySelector(`.kiosk-card[data-reg-id="${regId}"]`)) : null;

            if (card && regId) {
                const teamName = card.querySelector('.kiosk-team-name')?.textContent || ('Team #' + regId);
                const holeInput = card.querySelector('.kiosk-hole-input');
                const hole = holeInput ? holeInput.value : 'TBD';
                const btn = card.querySelector('.kiosk-checkin-btn');

                applyCardCheckinUI(card, btn, 1, true);
                enqueueKioskOfflineCheckin(regId, 1);
                playCheckinChime();

                if (qrResult) {
                    qrResult.className = 'golf-qr-result success';
                    qrResult.innerHTML = `
                        <div style="font-size:18px; margin-bottom:4px; display:flex; align-items:center; justify-content:center; gap:8px;">
                            <svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:20px;height:20px;"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <strong>Checked In (Queued Offline)</strong>
                        </div>
                        <div style="font-size:16px; font-weight:700; color:#123e25;">${escapeHtml(teamName)}</div>
                        <div style="font-size:13px; color:#334155; margin-top:4px;">
                            Starting Hole: <strong style="background:#ffd700; padding:2px 8px; border-radius:4px;">${escapeHtml(hole)}</strong>
                            &bull; <span style="color:#b45309; font-weight:700;">Will sync when reconnected</span>
                        </div>
                    `;
                }

                setTimeout(() => {
                    if (qrResult) qrResult.style.display = 'none';
                    isScanningActive = true;
                }, 3500);
            } else {
                if (qrResult) {
                    qrResult.className = 'golf-qr-result error';
                    qrResult.innerHTML = `<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg> Terminal is offline and this QR could not be resolved from local canvas.`;
                }
                setTimeout(() => {
                    isScanningActive = true;
                }, 2500);
            }
        }

        if (!navigator.onLine) {
            handleOfflineQrCheckin(qrPayload);
            return;
        }

        const formData = new FormData();
        formData.append('action', 'golf_qr_checkin');
        formData.append('qr_data', qrPayload);
        formData.append('nonce', (window.shotgun_pro_data && window.shotgun_pro_data.kiosk_nonce) ? window.shotgun_pro_data.kiosk_nonce : '');

        fetch((window.shotgun_pro_data && window.shotgun_pro_data.ajax_url) ? window.shotgun_pro_data.ajax_url : '/wp-admin/admin-ajax.php', {
            method: 'POST',
            body: formData,
        })
        .then(res => res.json())
        .then(data => {
            if (data.success && data.data) {
                const info = data.data;
                playCheckinChime();

                if (qrResult) {
                    qrResult.className = 'golf-qr-result success';
                    qrResult.innerHTML = `
                        <div style="font-size:18px; margin-bottom:4px; display:flex; align-items:center; justify-content:center; gap:8px;">
                            <svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:20px;height:20px;"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <strong>Checked In Successfully</strong>
                        </div>
                        <div style="font-size:16px; font-weight:700; color:#123e25;">${escapeHtml(info.team_name)}</div>
                        <div style="font-size:13px; color:#334155; margin-top:4px;">
                            Starting Hole: <strong style="background:#ffd700; padding:2px 8px; border-radius:4px;">${escapeHtml(info.starting_hole)}</strong>
                            &bull; Mulligans: <strong>${escapeHtml(info.mulligans)}</strong>
                            &bull; Raffles: <strong>${escapeHtml(info.raffle_tickets)}</strong>
                        </div>
                    `;
                }

                // Update UI Card
                const card = document.getElementById('kioskCard-' + info.reg_id) || document.querySelector(`.kiosk-card[data-reg-id="${info.reg_id}"]`);
                if (card) {
                    const btn = card.querySelector('.kiosk-checkin-btn');
                    applyCardCheckinUI(card, btn, 1, false);
                }

                // Update KPI Metrics
                if (info.stats) {
                    const countEl = document.getElementById('kioskCheckedInCount');
                    const barEl = document.getElementById('kioskProgressBar');
                    if (countEl) countEl.textContent = `${info.stats.checked_in} / ${info.stats.total_players}`;
                    if (barEl && info.stats.total_players > 0) {
                        const pct = Math.min(100, Math.round((info.stats.checked_in / Math.max(1, info.stats.total_players)) * 100));
                        barEl.style.width = `${pct}%`;
                    }
                }

                // Resume scanning after 3.5s delay
                setTimeout(() => {
                    if (qrResult) qrResult.style.display = 'none';
                    isScanningActive = true;
                }, 3500);
            } else {
                if (qrResult) {
                    qrResult.className = 'golf-qr-result error';
                    qrResult.innerHTML = `<svg class="sg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg> ${data.data && data.data.message ? data.data.message : 'Invalid or unverified FastPass QR.'}`;
                }
                setTimeout(() => {
                    isScanningActive = true;
                }, 2000);
            }
        })
        .catch(() => {
            handleOfflineQrCheckin(qrPayload);
        });
    }

    if (launchQrBtn) launchQrBtn.addEventListener('click', openQrScanner);
    if (closeQrBtn) closeQrBtn.addEventListener('click', closeQrScanner);
    if (qrBackdrop) qrBackdrop.addEventListener('click', closeQrScanner);

    // Manual Pass ID input fallback
    if (manualCheckinBtn && manualPassInput) {
        manualCheckinBtn.addEventListener('click', function () {
            const val = manualPassInput.value.trim();
            if (val) {
                processCheckinRequest(val);
                manualPassInput.value = '';
            }
        });
        manualPassInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                manualCheckinBtn.click();
            }
        });
    }

    window.openGolfQrScanner = openQrScanner;
}


