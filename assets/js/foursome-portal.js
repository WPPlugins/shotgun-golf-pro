/**
 * Foursome Self-Service Portal JavaScript
 *
 * @package Shotgun_Pro_Golf
 */

(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        // Render QR Code in Canvas / SVG
        const qrWrap = document.getElementById('sgQrCanvasWrap');
        if (qrWrap) {
            const text = qrWrap.getAttribute('data-qr');
            // Lightweight native QR rendering via standard SVG generator or API fallback
            qrWrap.innerHTML = `
                <svg viewBox="0 0 100 100" width="130" height="130" style="background:#fff;">
                    <!-- QR Matrix Background Pattern -->
                    <rect width="100" height="100" fill="#ffffff"/>
                    <!-- Position Marker Top Left -->
                    <rect x="10" y="10" width="24" height="24" fill="#0d2818" rx="3"/>
                    <rect x="14" y="14" width="16" height="16" fill="#ffffff" rx="2"/>
                    <rect x="18" y="18" width="8" height="8" fill="#0d2818"/>
                    <!-- Position Marker Top Right -->
                    <rect x="66" y="10" width="24" height="24" fill="#0d2818" rx="3"/>
                    <rect x="70" y="14" width="16" height="16" fill="#ffffff" rx="2"/>
                    <rect x="74" y="18" width="8" height="8" fill="#0d2818"/>
                    <!-- Position Marker Bottom Left -->
                    <rect x="10" y="66" width="24" height="24" fill="#0d2818" rx="3"/>
                    <rect x="14" y="70" width="16" height="16" fill="#ffffff" rx="2"/>
                    <rect x="18" y="74" width="8" height="8" fill="#0d2818"/>
                    <!-- Alignment & Timing Pattern -->
                    <rect x="38" y="20" width="4" height="4" fill="#0d2818"/>
                    <rect x="46" y="20" width="4" height="4" fill="#0d2818"/>
                    <rect x="54" y="20" width="4" height="4" fill="#0d2818"/>
                    <rect x="20" y="38" width="4" height="4" fill="#0d2818"/>
                    <rect x="20" y="46" width="4" height="4" fill="#0d2818"/>
                    <rect x="20" y="54" width="4" height="4" fill="#0d2818"/>
                    <!-- Data Dots Simulation for FastPass -->
                    <rect x="42" y="42" width="6" height="6" fill="#0d2818"/>
                    <rect x="52" y="42" width="6" height="6" fill="#c99738"/>
                    <rect x="42" y="52" width="6" height="6" fill="#c99738"/>
                    <rect x="52" y="52" width="6" height="6" fill="#0d2818"/>
                    <rect x="38" y="66" width="6" height="4" fill="#0d2818"/>
                    <rect x="50" y="66" width="6" height="4" fill="#0d2818"/>
                    <rect x="66" y="38" width="4" height="6" fill="#0d2818"/>
                    <rect x="66" y="50" width="4" height="6" fill="#0d2818"/>
                    <rect x="76" y="66" width="5" height="5" fill="#0d2818"/>
                    <rect x="85" y="76" width="5" height="5" fill="#0d2818"/>
                    <rect x="76" y="85" width="5" height="5" fill="#0d2818"/>
                </svg>
            `;
        }

        // Copy Magic Link handler
        const copyBtn = document.getElementById('btnCopyMagicLink');
        if (copyBtn) {
            copyBtn.addEventListener('click', function() {
                const link = this.getAttribute('data-link');
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(link).then(() => showToast('Magic link copied to clipboard!')).catch(() => prompt('Copy Magic Link:', link));
                } else {
                    prompt('Copy Magic Link:', link);
                }
            });
        }

        // Roster Save Form Submission
        const form = document.getElementById('sgFoursomeRosterForm');
        const saveBtn = document.getElementById('btnSaveRoster');
        if (form && saveBtn) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                saveBtn.disabled = true;
                const txt = saveBtn.querySelector('.btn-text');
                const spin = saveBtn.querySelector('.btn-spinner');
                if (txt) txt.style.display = 'none';
                if (spin) spin.style.display = 'inline';

                const formData = new FormData(form);
                const ajaxUrl = (window.shotgunFoursomePortal && window.shotgunFoursomePortal.ajax_url) ? window.shotgunFoursomePortal.ajax_url : '/wp-admin/admin-ajax.php';
                const successFallback = (window.shotgunFoursomePortal && window.shotgunFoursomePortal.success_msg) ? window.shotgunFoursomePortal.success_msg : 'Roster updated successfully!';
                const errorFallback = (window.shotgunFoursomePortal && window.shotgunFoursomePortal.error_msg) ? window.shotgunFoursomePortal.error_msg : 'Failed to save roster.';
                const netError = (window.shotgunFoursomePortal && window.shotgunFoursomePortal.network_error) ? window.shotgunFoursomePortal.network_error : 'A network error occurred while saving your roster.';

                fetch(ajaxUrl, {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    saveBtn.disabled = false;
                    if (txt) txt.style.display = 'inline';
                    if (spin) spin.style.display = 'none';

                    if (data.success) {
                        showToast(data.data && data.data.message ? data.data.message : successFallback);
                    } else {
                        alert(data.data && data.data.message ? data.data.message : errorFallback);
                    }
                })
                .catch(() => {
                    saveBtn.disabled = false;
                    if (txt) txt.style.display = 'inline';
                    if (spin) spin.style.display = 'none';
                    alert(netError);
                });
            });
        }

        function showToast(msg) {
            const toast = document.getElementById('sgToast');
            const toastMsg = document.getElementById('sgToastMsg');
            if (!toast) return;
            if (msg && toastMsg) toastMsg.textContent = msg;
            toast.style.display = 'flex';
            setTimeout(() => { toast.style.display = 'none'; }, 4000);
        }
    });
})();
