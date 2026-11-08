/**
 * Shotgun Golf Pro - Clubhouse TV Leaderboard Interactive Broadcast Engine
 *
 * Handles pinned Top 5 render, 12s cycling pagination for the field,
 * 20s ETag polling, and realtime clubhouse clock.
 *
 * @package Shotgun_Pro_Golf
 */

(function () {
    'use strict';

    const data = window.SGP_TV_DATA || {};
    const eventId = data.event_id || 0;
    let leaderboard = data.initial_leaderboard || {};
    let currentEtag = '';
    let currentPage = 0;
    const pageSize = 8; // Optimal row count for 1080p without scrolling
    let cycleTimer = null;
    let pollTimer = null;

    // DOM Elements
    const elements = {
        clock: document.getElementById('tvClock'),
        top5Grid: document.getElementById('top5Grid'),
        fieldTableBody: document.getElementById('fieldTableBody'),
        pageIndicator: document.getElementById('pageIndicator'),
        statusPill: document.getElementById('statusPill'),
        statusLabel: document.getElementById('statusLabel'),
    };

    /**
     * Initialize TV Leaderboard Broadcast
     */
    function init() {
        startClock();
        renderTop5();
        renderFieldTable();
        startFieldCarousel();
        startPolling();
    }

    /**
     * Start digital clubhouse clock
     */
    function startClock() {
        function update() {
            if (!elements.clock) return;
            const now = new Date();
            elements.clock.textContent = now.toLocaleTimeString([], {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
            });
        }
        update();
        setInterval(update, 1000);
    }

    /**
     * Render pinned Top 5 leaders
     */
    function renderTop5() {
        if (!elements.top5Grid) return;
        const teams = leaderboard.teams || [];
        const top5 = teams.slice(0, 5);

        elements.top5Grid.innerHTML = '';

        for (let i = 0; i < 5; i++) {
            const t = top5[i];
            const card = document.createElement('div');
            card.className = `sgp-tv-leader-card rank-${i + 1}`;

            if (!t) {
                card.innerHTML = `
                    <div class="sgp-tv-card-top">
                        <span class="sgp-tv-rank-tag">${i + 1}</span>
                        <span class="sgp-tv-thru-tag">-</span>
                    </div>
                    <div class="sgp-tv-team-title" style="color:var(--tv-text-muted);">Awaiting Team</div>
                    <div class="sgp-tv-card-bottom">
                        <span class="sgp-tv-score-to-par even">-</span>
                        <span class="sgp-tv-score-total">-</span>
                    </div>
                `;
            } else {
                const parClass = t.to_par < 0 ? 'under' : (t.to_par > 0 ? 'over' : 'even');
                const thruText = t.thru >= 18 ? 'F' : (t.thru > 0 ? `Thru ${t.thru}` : `Tee ${t.starting_hole}`);
                const playersText = t.players && t.players.length ? t.players.join(', ') : '';

                card.innerHTML = `
                    <div class="sgp-tv-card-top">
                        <span class="sgp-tv-rank-tag">${t.rank || (i + 1)}</span>
                        <span class="sgp-tv-thru-tag">${escapeHtml(thruText)}</span>
                    </div>
                    <div>
                        <div class="sgp-tv-team-title" title="${escapeHtml(t.team_name)}">${escapeHtml(t.team_name)}</div>
                        <div class="sgp-tv-players-micro">${escapeHtml(playersText)}</div>
                    </div>
                    <div class="sgp-tv-card-bottom">
                        <span class="sgp-tv-score-to-par ${parClass}">${escapeHtml(t.to_par_display || 'E')}</span>
                        <span class="sgp-tv-score-total">${t.total > 0 ? `${t.total} strokes` : ''}</span>
                    </div>
                `;
            }

            elements.top5Grid.appendChild(card);
        }
    }

    /**
     * Render cycling field table (ranks 6+)
     */
    function renderFieldTable() {
        if (!elements.fieldTableBody) return;
        const allTeams = leaderboard.teams || [];
        const fieldTeams = allTeams.slice(5);

        if (fieldTeams.length === 0) {
            elements.fieldTableBody.innerHTML = `
                <tr>
                    <td colspan="6" style="text-align:center; padding:32px; color:var(--tv-text-muted);">
                        All registered teams currently displayed in Top 5 above.
                    </td>
                </tr>
            `;
            if (elements.pageIndicator) elements.pageIndicator.textContent = '';
            return;
        }

        const totalPages = Math.ceil(fieldTeams.length / pageSize);
        if (currentPage >= totalPages) {
            currentPage = 0;
        }

        const startIdx = currentPage * pageSize;
        const pageTeams = fieldTeams.slice(startIdx, startIdx + pageSize);

        // Update page indicator
        if (elements.pageIndicator) {
            elements.pageIndicator.textContent = `Page ${currentPage + 1} of ${totalPages} • (${fieldTeams.length} teams)`;
        }

        elements.fieldTableBody.classList.remove('sgp-fade-transition');
        void elements.fieldTableBody.offsetWidth; // Trigger reflow
        elements.fieldTableBody.classList.add('sgp-fade-transition');

        elements.fieldTableBody.innerHTML = '';

        pageTeams.forEach(t => {
            const tr = document.createElement('tr');
            const parColor = t.to_par < 0 ? 'var(--tv-under)' : (t.to_par > 0 ? 'var(--tv-over)' : 'var(--tv-even)');
            const thruText = t.thru >= 18 ? 'F' : (t.thru > 0 ? t.thru : '-');
            const playersStr = t.players && t.players.length ? t.players.join(', ') : '';

            tr.innerHTML = `
                <td class="col-pos">${escapeHtml(t.rank)}</td>
                <td class="col-team">
                    ${escapeHtml(t.team_name)}
                    ${playersStr ? `<small>${escapeHtml(playersStr)}</small>` : ''}
                </td>
                <td class="col-hole">${escapeHtml(t.starting_hole || '1A')}</td>
                <td class="col-thru">${escapeHtml(thruText)}</td>
                <td class="col-par" style="color:${parColor};">${escapeHtml(t.to_par_display || '-')}</td>
                <td class="col-tot">${t.total > 0 ? t.total : '-'}</td>
            `;
            elements.fieldTableBody.appendChild(tr);
        });
    }

    /**
     * Start 12s automatic carousel pagination for remaining field
     */
    function startFieldCarousel() {
        if (cycleTimer) clearInterval(cycleTimer);
        cycleTimer = setInterval(() => {
            const allTeams = leaderboard.teams || [];
            const fieldTeams = allTeams.slice(5);
            const totalPages = Math.ceil(fieldTeams.length / pageSize);

            if (totalPages > 1) {
                currentPage = (currentPage + 1) % totalPages;
                renderFieldTable();
            }
        }, 12000);
    }

    /**
     * 20-second background polling with ETag
     */
    function startPolling() {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(async () => {
            if (!eventId) return;

            try {
                const headers = {};
                if (currentEtag) {
                    headers['If-None-Match'] = currentEtag;
                }

                const res = await fetch(`/wp-json/golf/v1/leaderboard?event_id=${eventId}`, {
                    headers: headers,
                });

                if (res.status === 304) {
                    // Data is unchanged - no re-render needed
                    return;
                }

                if (res.ok) {
                    const newEtag = res.headers.get('ETag');
                    if (newEtag) currentEtag = newEtag;

                    const json = await res.json();
                    if (json.success && json.leaderboard) {
                        leaderboard = json.leaderboard;
                        updateStatusPill(leaderboard.status);
                        renderTop5();
                        renderFieldTable();
                    }
                }
            } catch (err) {
                // Silently retain current broadcast view on transient network blip
            }
        }, 20000);
    }

    /**
     * Update broadcast status indicator pill
     */
    function updateStatusPill(status) {
        if (!elements.statusPill || !elements.statusLabel) return;
        elements.statusPill.className = 'sgp-tv-pill';

        if (status === 'live') {
            elements.statusPill.classList.add('pill-live');
            elements.statusPill.innerHTML = '<span class="pill-pulse"></span> <span id="statusLabel">LIVE SCORING</span>';
        } else if (status === 'certified') {
            elements.statusPill.classList.add('pill-certified');
            elements.statusPill.innerHTML = '<span>FINAL &bull; CERTIFIED</span>';
        } else {
            elements.statusPill.classList.add('pill-closed');
            elements.statusPill.innerHTML = '<span>SCORING CLOSED</span>';
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Run on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
