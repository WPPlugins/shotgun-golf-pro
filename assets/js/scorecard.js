/**
 * Shotgun Golf Pro - Mobile Scorecard Interactive App
 *
 * Implements tactile hole stepper, instant client-side calculation,
 * localStorage offline queue with auto-reconnect, and Sun Mode.
 *
 * @package Shotgun_Pro_Golf
 */

(function () {
    'use strict';

    const data = window.SGP_SCORECARD_DATA || {};
    const token = data.token || '';
    const team = data.team || {};
    const tournament = data.tournament || {};
    const holes = tournament.course_holes || [];
    const queueKey = 'sgp_q_' + token;

    // State
    let currentHoleNum = 1;
    let scores = team.scores || {};
    let isSyncing = false;

    // DOM Elements
    const elements = {
        toPar: document.getElementById('metricToPar'),
        thru: document.getElementById('metricThru'),
        total: document.getElementById('metricTotal'),
        puttsTotal: document.getElementById('metricPutts'),
        syncDot: document.getElementById('syncDot'),
        syncText: document.getElementById('syncText'),
        holeStrip: document.getElementById('holeStrip'),
        activeHoleNum: document.getElementById('activeHoleNum'),
        activePar: document.getElementById('activePar'),
        activeYards: document.getElementById('activeYards'),
        activeHcp: document.getElementById('activeHcp'),
        grossVal: document.getElementById('grossVal'),
        scoreTerm: document.getElementById('scoreTerm'),
        quickScores: document.getElementById('quickScores'),
        puttsVal: document.getElementById('puttsVal'),
        btnMinusGross: document.getElementById('btnMinusGross'),
        btnPlusGross: document.getElementById('btnPlusGross'),
        btnMinusPutts: document.getElementById('btnMinusPutts'),
        btnPlusPutts: document.getElementById('btnPlusPutts'),
        btnPrevHole: document.getElementById('btnPrevHole'),
        btnNextHole: document.getElementById('btnNextHole'),
        btnSunMode: document.getElementById('btnSunMode'),
        btnFullCard: document.getElementById('btnFullCard'),
        btnRoster: document.getElementById('btnRoster'),
        modalCard: document.getElementById('modalFullCard'),
        modalRoster: document.getElementById('modalRoster'),
    };

    /**
     * Initialize the mobile scorecard app
     */
    function init() {
        // Restore Sun Mode preference
        const savedTheme = localStorage.getItem('sgp_theme');
        if (savedTheme === 'sun') {
            document.documentElement.setAttribute('data-theme', 'sun');
        }

        // Determine starting hole from team assignment (e.g. "14B" -> 14)
        const startingTee = team.starting_hole || '1A';
        const parsedTee = parseInt(startingTee, 10);
        if (!isNaN(parsedTee) && parsedTee >= 1 && parsedTee <= 18) {
            currentHoleNum = parsedTee;
        }

        // Render carousel chips
        renderHoleStrip();

        // Render current hole view
        renderCurrentHole();

        // Recalculate metrics
        recalculateTotals();

        // Bind DOM events
        bindEvents();

        // Setup background sync engine
        setupSyncEngine();
    }

    /**
     * Render horizontal hole carousel strip
     */
    function renderHoleStrip() {
        if (!elements.holeStrip) return;
        elements.holeStrip.innerHTML = '';

        for (let i = 1; i <= 18; i++) {
            const chip = document.createElement('div');
            chip.className = 'sgp-hole-chip';
            chip.dataset.hole = i;

            const hasScore = scores[i] && scores[i].g > 0;
            if (hasScore) {
                chip.classList.add('completed');
            }
            if (i === currentHoleNum) {
                chip.classList.add('active');
            }

            const numSpan = document.createElement('span');
            numSpan.className = 'chip-num';
            numSpan.textContent = i;

            const scoreSpan = document.createElement('span');
            scoreSpan.className = 'chip-score';
            scoreSpan.textContent = hasScore ? scores[i].g : '-';

            chip.appendChild(numSpan);
            chip.appendChild(scoreSpan);

            chip.addEventListener('click', () => {
                selectHole(i);
            });

            elements.holeStrip.appendChild(chip);
        }

        // Scroll active chip into view
        scrollActiveChipIntoView();
    }

    /**
     * Scroll active hole chip into horizontal view
     */
    function scrollActiveChipIntoView() {
        const activeChip = elements.holeStrip?.querySelector(`.sgp-hole-chip[data-hole="${currentHoleNum}"]`);
        if (activeChip) {
            activeChip.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
    }

    /**
     * Select active hole
     */
    function selectHole(holeNum) {
        if (holeNum < 1 || holeNum > 18) return;
        currentHoleNum = holeNum;

        // Update strip active class
        elements.holeStrip?.querySelectorAll('.sgp-hole-chip').forEach(c => {
            c.classList.toggle('active', parseInt(c.dataset.hole, 10) === currentHoleNum);
        });

        scrollActiveChipIntoView();
        renderCurrentHole();
    }

    /**
     * Render the active hole card details
     */
    function renderCurrentHole() {
        const hSpec = holes[currentHoleNum - 1] || { hole: currentHoleNum, par: 4, hcp: currentHoleNum, yards: 380 };
        const hScore = scores[currentHoleNum] || { g: 0, p: 0 };

        if (elements.activeHoleNum) elements.activeHoleNum.textContent = currentHoleNum;
        if (elements.activePar) elements.activePar.textContent = `Par ${hSpec.par}`;
        if (elements.activeYards) elements.activeYards.textContent = `${hSpec.yards} yds`;
        if (elements.activeHcp) elements.activeHcp.textContent = `Hcp ${hSpec.hcp}`;

        // Current gross
        const g = hScore.g || 0;
        if (elements.grossVal) {
            elements.grossVal.textContent = g > 0 ? g : '-';
        }

        // Golf terminology
        updateScoreTerm(g, hSpec.par);

        // Putts
        if (elements.puttsVal) {
            elements.puttsVal.textContent = hScore.p || (g > 0 ? 2 : 0);
        }

        // Quick score chips
        renderQuickChips(hSpec.par, g);

        // Prev / Next button labels
        if (elements.btnPrevHole) {
            elements.btnPrevHole.disabled = (currentHoleNum === 1);
            elements.btnPrevHole.style.opacity = (currentHoleNum === 1) ? '0.4' : '1';
        }
        if (elements.btnNextHole) {
            elements.btnNextHole.textContent = (currentHoleNum === 18) ? 'Finish Round ✓' : `Hole ${currentHoleNum + 1} →`;
        }
    }

    /**
     * Update score term (Eagle, Birdie, Par, Bogey...)
     */
    function updateScoreTerm(gross, par) {
        if (!elements.scoreTerm) return;
        if (!gross || gross === 0) {
            elements.scoreTerm.textContent = 'Not Scored';
            elements.scoreTerm.className = 'sgp-score-term';
            return;
        }

        const delta = gross - par;
        elements.scoreTerm.className = 'sgp-score-term';

        if (delta <= -2) {
            elements.scoreTerm.textContent = 'Eagle or Better';
            elements.scoreTerm.classList.add('term-eagle');
        } else if (delta === -1) {
            elements.scoreTerm.textContent = 'Birdie';
            elements.scoreTerm.classList.add('term-birdie');
        } else if (delta === 0) {
            elements.scoreTerm.textContent = 'Par';
            elements.scoreTerm.classList.add('term-par');
        } else if (delta === 1) {
            elements.scoreTerm.textContent = 'Bogey';
            elements.scoreTerm.classList.add('term-bogey');
        } else {
            elements.scoreTerm.textContent = `+${delta} Bogey`;
            elements.scoreTerm.classList.add('term-double');
        }
    }

    /**
     * Render quick-select chips (e.g. Eagle, Birdie, Par, Bogey, Double)
     */
    function renderQuickChips(par, currentGross) {
        if (!elements.quickScores) return;
        elements.quickScores.innerHTML = '';

        const options = [
            { label: 'Eagle', gross: Math.max(1, par - 2) },
            { label: 'Birdie', gross: par - 1 },
            { label: 'Par', gross: par },
            { label: 'Bogey', gross: par + 1 },
            { label: 'Dbl', gross: par + 2 },
        ];

        options.forEach(opt => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'sgp-quick-chip';
            if (currentGross === opt.gross) {
                chip.classList.add('selected');
            }
            chip.textContent = `${opt.label} (${opt.gross})`;
            chip.addEventListener('click', () => {
                setHoleScore(currentHoleNum, opt.gross, scores[currentHoleNum]?.p || 2);
            });
            elements.quickScores.appendChild(chip);
        });
    }

    /**
     * Set score for a hole, recompute immediately, and enqueue sync
     */
    function setHoleScore(holeNum, gross, putts) {
        gross = Math.max(0, Math.min(15, parseInt(gross, 10) || 0));
        putts = Math.max(0, Math.min(9, parseInt(putts, 10) || 0));

        if (gross === 0) {
            delete scores[holeNum];
        } else {
            scores[holeNum] = {
                g: gross,
                p: putts,
                ts: Math.floor(Date.now() / 1000),
            };
        }

        // Update UI immediately
        renderCurrentHole();
        renderHoleStrip();
        recalculateTotals();

        // Enqueue update to localStorage
        enqueueUpdate(holeNum, gross, putts);

        // Trigger sync
        flushQueue();
    }

    /**
     * Recalculate totals client-side
     */
    function recalculateTotals() {
        let thru = 0;
        let total = 0;
        let toPar = 0;
        let putts = 0;

        for (let h = 1; h <= 18; h++) {
            if (scores[h] && scores[h].g > 0) {
                const g = scores[h].g;
                const p = scores[h].p || 0;
                const par = holes[h - 1]?.par || 4;

                thru++;
                total += g;
                putts += p;
                toPar += (g - par);
            }
        }

        if (elements.thru) elements.thru.textContent = thru > 0 ? (thru === 18 ? '18 (F)' : `${thru}`) : '-';
        if (elements.total) elements.total.textContent = total > 0 ? total : '-';
        if (elements.puttsTotal) elements.puttsTotal.textContent = putts > 0 ? putts : '-';

        if (elements.toPar) {
            elements.toPar.className = 'sgp-metric-val';
            if (thru === 0) {
                elements.toPar.textContent = 'E';
                elements.toPar.classList.add('sgp-even');
            } else if (toPar < 0) {
                elements.toPar.textContent = `${toPar}`;
                elements.toPar.classList.add('sgp-under');
            } else if (toPar === 0) {
                elements.toPar.textContent = 'E';
                elements.toPar.classList.add('sgp-even');
            } else {
                elements.toPar.textContent = `+${toPar}`;
                elements.toPar.classList.add('sgp-over');
            }
        }
    }

    /* -------------------------------------------------------------------------
     * Offline localStorage Synchronization Engine
     * ------------------------------------------------------------------------- */

    /**
     * Enqueue an update to localStorage
     */
    function enqueueUpdate(holeNum, gross, putts) {
        let queue = getQueue();
        // Remove existing item for this hole if already queued
        queue = queue.filter(item => item.hole !== holeNum);
        queue.push({
            hole: holeNum,
            gross: gross,
            putts: putts,
            timestamp: Math.floor(Date.now() / 1000),
            device_id: getDeviceId(),
        });
        saveQueue(queue);
        updateSyncIndicator();
    }

    function getQueue() {
        try {
            const raw = localStorage.getItem(queueKey);
            return raw ? JSON.parse(raw) : [];
        } catch (e) {
            return [];
        }
    }

    function saveQueue(queue) {
        try {
            localStorage.setItem(queueKey, JSON.stringify(queue));
        } catch (e) {}
    }

    function clearQueue() {
        try {
            localStorage.removeItem(queueKey);
        } catch (e) {}
    }

    function getDeviceId() {
        let dev = localStorage.getItem('sgp_dev_id');
        if (!dev) {
            dev = 'dev_' + Math.random().toString(36).substring(2, 10);
            localStorage.setItem('sgp_dev_id', dev);
        }
        return dev;
    }

    /**
     * Update sync banner status indicator
     */
    function updateSyncIndicator() {
        const queue = getQueue();
        const isOnline = navigator.onLine;

        if (!elements.syncDot || !elements.syncText) return;

        elements.syncDot.className = 'sgp-dot';

        if (!isOnline) {
            elements.syncDot.classList.add('offline');
            elements.syncText.textContent = queue.length > 0
                ? `Offline • ${queue.length} score${queue.length > 1 ? 's' : ''} saved locally`
                : 'Offline • Live scores saved on device';
        } else if (queue.length > 0) {
            elements.syncDot.classList.add('pending');
            elements.syncText.textContent = `Syncing ${queue.length} pending update${queue.length > 1 ? 's' : ''}...`;
        } else {
            elements.syncText.textContent = 'All scores synced live';
        }
    }

    /**
     * Flush queued updates to WordPress REST API
     */
    async function flushQueue() {
        if (isSyncing || !navigator.onLine) {
            updateSyncIndicator();
            return;
        }

        const queue = getQueue();
        if (queue.length === 0) {
            updateSyncIndicator();
            return;
        }

        isSyncing = true;
        updateSyncIndicator();

        try {
            const response = await fetch('/wp-json/golf/v1/score', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    token: token,
                    scores: queue,
                    device_id: getDeviceId(),
                }),
            });

            if (response.ok) {
                const resJson = await response.json();
                if (resJson.success) {
                    clearQueue();
                }
            } else {
                const errJson = await response.json().catch(() => ({}));
                if (errJson.scoring_status === 'certified') {
                    if (elements.syncText) elements.syncText.textContent = 'Tournament scoring certified (closed)';
                    elements.syncDot?.classList.add('certified');
                    return;
                }
            }
        } catch (err) {
            // Network failure - updates stay safely in localStorage
        } finally {
            isSyncing = false;
            updateSyncIndicator();
        }
    }

    /**
     * Bind listeners for sync engine
     */
    function setupSyncEngine() {
        updateSyncIndicator();

        // Flush immediately upon load
        flushQueue();

        // Reconnect listener
        window.addEventListener('online', () => {
            updateSyncIndicator();
            flushQueue();
        });

        window.addEventListener('offline', () => {
            updateSyncIndicator();
        });

        // Visibility change (when switching back to browser from camera or scorecard)
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                flushQueue();
            }
        });

        // 15s heartbeat polling
        setInterval(flushQueue, 15000);
    }

    /* -------------------------------------------------------------------------
     * Event Listeners & Modals
     * ------------------------------------------------------------------------- */
    function bindEvents() {
        // Stepper: Gross
        elements.btnMinusGross?.addEventListener('click', () => {
            const hSpec = holes[currentHoleNum - 1] || { par: 4 };
            const cur = scores[currentHoleNum]?.g || hSpec.par;
            setHoleScore(currentHoleNum, Math.max(1, cur - 1), scores[currentHoleNum]?.p || 2);
        });

        elements.btnPlusGross?.addEventListener('click', () => {
            const hSpec = holes[currentHoleNum - 1] || { par: 4 };
            const cur = scores[currentHoleNum]?.g || (hSpec.par - 1);
            setHoleScore(currentHoleNum, Math.min(15, cur + 1), scores[currentHoleNum]?.p || 2);
        });

        // Stepper: Putts
        elements.btnMinusPutts?.addEventListener('click', () => {
            const curP = scores[currentHoleNum]?.p || 2;
            const curG = scores[currentHoleNum]?.g || (holes[currentHoleNum - 1]?.par || 4);
            setHoleScore(currentHoleNum, curG, Math.max(0, curP - 1));
        });

        elements.btnPlusPutts?.addEventListener('click', () => {
            const curP = scores[currentHoleNum]?.p || 1;
            const curG = scores[currentHoleNum]?.g || (holes[currentHoleNum - 1]?.par || 4);
            setHoleScore(currentHoleNum, curG, Math.min(9, curP + 1));
        });

        // Nav: Prev / Next Hole
        elements.btnPrevHole?.addEventListener('click', () => {
            if (currentHoleNum > 1) {
                selectHole(currentHoleNum - 1);
            }
        });

        elements.btnNextHole?.addEventListener('click', () => {
            if (currentHoleNum < 18) {
                selectHole(currentHoleNum + 1);
            } else {
                openFullScorecardModal();
            }
        });

        // Sun Mode toggle
        elements.btnSunMode?.addEventListener('click', () => {
            const isSun = document.documentElement.getAttribute('data-theme') === 'sun';
            if (isSun) {
                document.documentElement.removeAttribute('data-theme');
                localStorage.setItem('sgp_theme', 'dark');
            } else {
                document.documentElement.setAttribute('data-theme', 'sun');
                localStorage.setItem('sgp_theme', 'sun');
            }
        });

        // Full Scorecard Summary modal
        elements.btnFullCard?.addEventListener('click', openFullScorecardModal);

        // Team Roster modal
        elements.btnRoster?.addEventListener('click', () => {
            elements.modalRoster?.classList.add('open');
        });

        // Modal close buttons
        document.querySelectorAll('.sgp-modal-close').forEach(btn => {
            btn.addEventListener('click', () => {
                elements.modalCard?.classList.remove('open');
                elements.modalRoster?.classList.remove('open');
            });
        });

        // Backdrop click close
        document.querySelectorAll('.sgp-modal-overlay').forEach(modal => {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) {
                    modal.classList.remove('open');
                }
            });
        });
    }

    /**
     * Populate and open Full 18 Scorecard Modal
     */
    function openFullScorecardModal() {
        const body = document.getElementById('fullCardBody');
        if (!body) return;
        body.innerHTML = '';

        let outGross = 0, outPar = 0;
        let inGross = 0, inPar = 0;

        for (let h = 1; h <= 18; h++) {
            const par = holes[h - 1]?.par || 4;
            const g = scores[h]?.g || 0;
            const p = scores[h]?.p || 0;

            if (h <= 9) {
                outPar += par;
                if (g > 0) outGross += g;
            } else {
                inPar += par;
                if (g > 0) inGross += g;
            }

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><strong>${h}</strong></td>
                <td>${par}</td>
                <td><strong>${g > 0 ? g : '-'}</strong></td>
                <td>${g > 0 ? p : '-'}</td>
                <td>${g > 0 ? (g - par === 0 ? 'E' : (g - par < 0 ? `${g - par}` : `+${g - par}`)) : '-'}</td>
            `;
            body.appendChild(tr);

            // Subtotals
            if (h === 9) {
                const trOut = document.createElement('tr');
                trOut.style.background = 'var(--sgp-pine-dark)';
                trOut.style.fontWeight = 'bold';
                trOut.innerHTML = `
                    <td>OUT</td>
                    <td>${outPar}</td>
                    <td>${outGross > 0 ? outGross : '-'}</td>
                    <td>-</td>
                    <td>${outGross > 0 ? (outGross - outPar === 0 ? 'E' : (outGross - outPar < 0 ? `${outGross - outPar}` : `+${outGross - outPar}`)) : '-'}</td>
                `;
                body.appendChild(trOut);
            } else if (h === 18) {
                const trIn = document.createElement('tr');
                trIn.style.background = 'var(--sgp-pine-dark)';
                trIn.style.fontWeight = 'bold';
                trIn.innerHTML = `
                    <td>IN</td>
                    <td>${inPar}</td>
                    <td>${inGross > 0 ? inGross : '-'}</td>
                    <td>-</td>
                    <td>${inGross > 0 ? (inGross - inPar === 0 ? 'E' : (inGross - inPar < 0 ? `${inGross - inPar}` : `+${inGross - inPar}`)) : '-'}</td>
                `;
                body.appendChild(trIn);

                const trTot = document.createElement('tr');
                trTot.style.background = 'var(--sgp-gold-bg)';
                trTot.style.color = 'var(--sgp-gold)';
                trTot.style.fontWeight = '900';
                trTot.innerHTML = `
                    <td>TOTAL</td>
                    <td>${outPar + inPar}</td>
                    <td>${(outGross + inGross) > 0 ? (outGross + inGross) : '-'}</td>
                    <td>-</td>
                    <td>${(outGross + inGross) > 0 ? ((outGross + inGross) - (outPar + inPar) === 0 ? 'E' : ((outGross + inGross) - (outPar + inPar) < 0 ? `${(outGross + inGross) - (outPar + inPar)}` : `+${(outGross + inGross) - (outPar + inPar)}`)) : '-'}</td>
                `;
                body.appendChild(trTot);
            }
        }

        elements.modalCard?.classList.add('open');
    }

    // Run on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
