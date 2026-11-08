<?php
/**
 * Standalone Mobile Scorecard Canvas Template
 *
 * Fullscreen, distraction-free mobile web app for on-course golfer scoring.
 * Bypasses theme chrome and visual page builders for instant sub-second load times.
 *
 * @package Shotgun_Pro_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public token-based scorecard link from golf cart QR code.
$shotgun_golf_pro_token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';

// 2. Token Resolution
$shotgun_golf_pro_reg = WP_Charity_Golf_Live_Scoring::get_registration_by_score_token($shotgun_golf_pro_token);

if (!$shotgun_golf_pro_reg) {
    wp_die(
        esc_html__('We could not locate this team scorecard. Please scan the QR code on your golf cart or contact tournament committee staff.', 'shotgun-golf-pro'),
        esc_html__('Invalid or Expired Scorecard', 'shotgun-golf-pro'),
        ['response' => 404]
    );
}

$shotgun_golf_pro_event_id = (int) get_post_meta($shotgun_golf_pro_reg->ID, '_golf_event_id', true);
$shotgun_golf_pro_event    = get_post($shotgun_golf_pro_event_id);

$shotgun_golf_pro_roster   = get_post_meta($shotgun_golf_pro_reg->ID, '_golf_roster_data', true);
$shotgun_golf_pro_company  = get_post_meta($shotgun_golf_pro_reg->ID, '_golf_purchaser_company', true);
$shotgun_golf_pro_contact  = get_post_meta($shotgun_golf_pro_reg->ID, '_golf_purchaser_name', true);
$shotgun_golf_pro_start_h  = get_post_meta($shotgun_golf_pro_reg->ID, '_golf_starting_hole', true);
$shotgun_golf_pro_scores   = get_post_meta($shotgun_golf_pro_reg->ID, '_golf_hole_scores', true);
$shotgun_golf_pro_thru     = (int) get_post_meta($shotgun_golf_pro_reg->ID, '_golf_score_thru', true);
$shotgun_golf_pro_total    = (int) get_post_meta($shotgun_golf_pro_reg->ID, '_golf_score_total', true);
$shotgun_golf_pro_to_par   = (int) get_post_meta($shotgun_golf_pro_reg->ID, '_golf_score_to_par', true);
$shotgun_golf_pro_putts    = (int) get_post_meta($shotgun_golf_pro_reg->ID, '_golf_total_putts', true);

if (!is_array($shotgun_golf_pro_scores)) {
    $shotgun_golf_pro_scores = [];
}

$shotgun_golf_pro_team_name = !empty($shotgun_golf_pro_roster['team_name']) ? $shotgun_golf_pro_roster['team_name'] : ($shotgun_golf_pro_company ?: ($shotgun_golf_pro_contact ? $shotgun_golf_pro_contact . "'s Foursome" : $shotgun_golf_pro_reg->post_title));

$shotgun_golf_pro_players = [];
if (!empty($shotgun_golf_pro_roster['players']) && is_array($shotgun_golf_pro_roster['players'])) {
    foreach ($shotgun_golf_pro_roster['players'] as $shotgun_golf_pro_p) {
        if (!empty($shotgun_golf_pro_p['name'])) {
            $shotgun_golf_pro_players[] = [
                'name'     => sanitize_text_field($shotgun_golf_pro_p['name']),
                'handicap' => sanitize_text_field($shotgun_golf_pro_p['handicap'] ?? ''),
            ];
        }
    }
}

$shotgun_golf_pro_course_holes = WP_Charity_Golf_Live_Scoring::get_course_holes($shotgun_golf_pro_event_id);
$shotgun_golf_pro_total_par    = WP_Charity_Golf_Live_Scoring::get_course_total_par($shotgun_golf_pro_event_id);
$shotgun_golf_pro_status       = WP_Charity_Golf_Live_Scoring::get_scoring_status($shotgun_golf_pro_event_id);

$shotgun_golf_pro_scorecard_payload = [
    'token'      => $shotgun_golf_pro_token,
    'team'       => [
        'registration_id' => $shotgun_golf_pro_reg->ID,
        'team_name'       => $shotgun_golf_pro_team_name,
        'starting_hole'   => $shotgun_golf_pro_start_h ?: '1A',
        'players'         => $shotgun_golf_pro_players,
        'thru'            => $shotgun_golf_pro_thru,
        'total'           => $shotgun_golf_pro_total,
        'to_par'          => $shotgun_golf_pro_to_par,
        'putts'           => $shotgun_golf_pro_putts,
        'scores'          => $shotgun_golf_pro_scores,
    ],
    'tournament' => [
        'event_id'       => $shotgun_golf_pro_event_id,
        'title'          => $shotgun_golf_pro_event ? $shotgun_golf_pro_event->post_title : 'Tournament',
        'course_name'    => get_post_meta($shotgun_golf_pro_event_id, '_golf_course_name', true) ?: 'Championship Course',
        'course_holes'   => $shotgun_golf_pro_course_holes,
        'total_par'      => $shotgun_golf_pro_total_par,
        'scoring_status' => $shotgun_golf_pro_status,
    ],
];

$shotgun_golf_pro_css_url = SHOTGUN_PRO_GOLF_URL . 'assets/css/scorecard.css';
$shotgun_golf_pro_js_url  = SHOTGUN_PRO_GOLF_URL . 'assets/js/scorecard.js';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="theme-color" content="#123e25">
    <title><?php echo esc_html($shotgun_golf_pro_team_name); ?> | <?php esc_html_e('Live Scorecard', 'shotgun-golf-pro'); ?></title>

    <?php
    wp_enqueue_style('shotgun-golf-pro-fonts', SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css', [], SHOTGUN_PRO_GOLF_VERSION);
    wp_enqueue_style('shotgun-golf-pro-scorecard-css', $shotgun_golf_pro_css_url, ['shotgun-golf-pro-fonts'], SHOTGUN_PRO_GOLF_VERSION);
    wp_head();
    ?>
</head>
<body>

<div class="sgp-scorecard-app">
    <!-- Sticky Header -->
    <header class="sgp-header">
        <div class="sgp-header-top">
            <div class="sgp-team-badge">
                <span class="sgp-tee-badge"><?php echo esc_html($shotgun_golf_pro_start_h ?: '1A'); ?></span>
                <span class="sgp-team-name"><?php echo esc_html($shotgun_golf_pro_team_name); ?></span>
            </div>
            <div class="sgp-header-actions">
                <!-- Sun Mode Toggle -->
                <button type="button" class="sgp-icon-btn" id="btnSunMode" title="<?php esc_attr_e('Sunlight High Contrast Mode', 'shotgun-golf-pro'); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                </button>
                <!-- Full Scorecard Modal -->
                <button type="button" class="sgp-icon-btn" id="btnFullCard" title="<?php esc_attr_e('View 18-Hole Card', 'shotgun-golf-pro'); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/></svg>
                </button>
                <!-- Roster Modal -->
                <button type="button" class="sgp-icon-btn" id="btnRoster" title="<?php esc_attr_e('Team Players', 'shotgun-golf-pro'); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </button>
            </div>
        </div>

        <!-- Live Scoreboard Metrics -->
        <div class="sgp-header-summary">
            <div class="sgp-metric-item">
                <span class="sgp-metric-label"><?php esc_html_e('To Par', 'shotgun-golf-pro'); ?></span>
                <span class="sgp-metric-val" id="metricToPar">E</span>
            </div>
            <div class="sgp-metric-item">
                <span class="sgp-metric-label"><?php esc_html_e('Thru', 'shotgun-golf-pro'); ?></span>
                <span class="sgp-metric-val" id="metricThru">-</span>
            </div>
            <div class="sgp-metric-item">
                <span class="sgp-metric-label"><?php esc_html_e('Total Gross', 'shotgun-golf-pro'); ?></span>
                <span class="sgp-metric-val" id="metricTotal">-</span>
            </div>
        </div>
    </header>

    <!-- Offline Sync Banner -->
    <div class="sgp-sync-banner">
        <div class="sgp-sync-status">
            <span class="sgp-dot" id="syncDot"></span>
            <span id="syncText"><?php esc_html_e('All scores synced live', 'shotgun-golf-pro'); ?></span>
        </div>
        <div class="sgp-putts-badge">
            <span style="color:var(--sgp-text-muted);"><?php esc_html_e('Putts:', 'shotgun-golf-pro'); ?></span> <strong id="metricPutts">0</strong>
        </div>
    </div>

    <!-- 18-Hole Carousel Strip -->
    <div class="sgp-hole-strip-wrap">
        <div class="sgp-hole-strip" id="holeStrip">
            <!-- Rendered by JS -->
        </div>
    </div>

    <!-- Active Hole Card -->
    <main class="sgp-content">
        <div class="sgp-hole-card">
            <div class="sgp-hole-info">
                <div class="sgp-hole-hero">
                    <span style="font-size:14px; color:var(--sgp-text-muted); font-weight:700; text-transform:uppercase; letter-spacing:1px;"><?php esc_html_e('Hole', 'shotgun-golf-pro'); ?></span>
                    <span class="sgp-hole-title" id="activeHoleNum">1</span>
                </div>
                <div class="sgp-hole-meta-pills">
                    <span class="sgp-pill par-pill" id="activePar">Par 4</span>
                    <span class="sgp-pill" id="activeYards">380 yds</span>
                    <span class="sgp-pill" id="activeHcp">Hcp 1</span>
                </div>
            </div>

            <!-- Tactile Gross Score Stepper -->
            <div class="sgp-stepper-wrap">
                <div class="sgp-stepper-title"><?php esc_html_e('Team Gross Strokes', 'shotgun-golf-pro'); ?></div>
                <div class="sgp-stepper">
                    <button type="button" class="sgp-step-btn" id="btnMinusGross" aria-label="<?php esc_attr_e('Decrease Score', 'shotgun-golf-pro'); ?>">−</button>
                    <div class="sgp-score-display">
                        <span id="grossVal">-</span>
                        <span class="sgp-score-term" id="scoreTerm"><?php esc_html_e('Not Scored', 'shotgun-golf-pro'); ?></span>
                    </div>
                    <button type="button" class="sgp-step-btn" id="btnPlusGross" aria-label="<?php esc_attr_e('Increase Score', 'shotgun-golf-pro'); ?>">+</button>
                </div>

                <!-- Quick-Pick Chips -->
                <div class="sgp-quick-scores" id="quickScores">
                    <!-- Rendered by JS -->
                </div>
            </div>

            <!-- Putts Section -->
            <div class="sgp-putts-wrap">
                <div class="sgp-putts-label">
                    <strong><?php esc_html_e('Hole Putts', 'shotgun-golf-pro'); ?></strong>
                    <span><?php esc_html_e('Team putts on green', 'shotgun-golf-pro'); ?></span>
                </div>
                <div class="sgp-putts-stepper">
                    <button type="button" class="sgp-putt-btn" id="btnMinusPutts" aria-label="<?php esc_attr_e('Decrease Putts', 'shotgun-golf-pro'); ?>">−</button>
                    <span class="sgp-putts-val" id="puttsVal">0</span>
                    <button type="button" class="sgp-putt-btn" id="btnPlusPutts" aria-label="<?php esc_attr_e('Increase Putts', 'shotgun-golf-pro'); ?>">+</button>
                </div>
            </div>
        </div>

        <!-- Hole Navigation Row -->
        <div class="sgp-nav-row">
            <button type="button" class="sgp-nav-btn sgp-btn-prev" id="btnPrevHole">← <?php esc_html_e('Prev', 'shotgun-golf-pro'); ?></button>
            <button type="button" class="sgp-nav-btn sgp-btn-next" id="btnNextHole"><?php esc_html_e('Next Hole →', 'shotgun-golf-pro'); ?></button>
        </div>
    </main>

    <!-- Modal: Full 18 Scorecard -->
    <div class="sgp-modal-overlay" id="modalFullCard">
        <div class="sgp-modal">
            <div class="sgp-modal-header">
                <h3><?php esc_html_e('Official Scorecard Summary', 'shotgun-golf-pro'); ?></h3>
                <button type="button" class="sgp-modal-close">&times;</button>
            </div>
            <table class="sgp-table-mini">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Hole', 'shotgun-golf-pro'); ?></th>
                        <th><?php esc_html_e('Par', 'shotgun-golf-pro'); ?></th>
                        <th><?php esc_html_e('Score', 'shotgun-golf-pro'); ?></th>
                        <th><?php esc_html_e('Putts', 'shotgun-golf-pro'); ?></th>
                        <th><?php esc_html_e('To Par', 'shotgun-golf-pro'); ?></th>
                    </tr>
                </thead>
                <tbody id="fullCardBody">
                    <!-- Rendered by JS -->
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Team Roster -->
    <div class="sgp-modal-overlay" id="modalRoster">
        <div class="sgp-modal">
            <div class="sgp-modal-header">
                <h3><?php echo esc_html($shotgun_golf_pro_team_name); ?></h3>
                <button type="button" class="sgp-modal-close">&times;</button>
            </div>
            <div style="font-size:13px; color:var(--sgp-text-muted); margin-bottom:12px;">
                <?php
                /* translators: %s: starting hole assignment */
                printf(esc_html__('Starting Tee: %s &bull; Format: Scramble', 'shotgun-golf-pro'), esc_html($shotgun_golf_pro_start_h ?: '1A'));
                ?>
            </div>
            <div class="sgp-roster-list">
                <?php if (empty($shotgun_golf_pro_players)): ?>
                    <p style="color:var(--sgp-text-muted); font-size:13px;"><?php esc_html_e('No golfers assigned to roster yet.', 'shotgun-golf-pro'); ?></p>
                <?php else: ?>
                    <?php foreach ($shotgun_golf_pro_players as $shotgun_golf_pro_idx => $shotgun_golf_pro_player): ?>
                        <div class="sgp-roster-item">
                            <span><strong>#<?php echo (int) ($shotgun_golf_pro_idx + 1); ?></strong> <?php echo esc_html($shotgun_golf_pro_player['name']); ?></span>
                            <?php if (!empty($shotgun_golf_pro_player['handicap'])): ?>
                                <span class="sgp-pill">Hcp <?php echo esc_html($shotgun_golf_pro_player['handicap']); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
wp_enqueue_script('shotgun-golf-pro-scorecard-js', $shotgun_golf_pro_js_url, [], SHOTGUN_PRO_GOLF_VERSION, true);
wp_add_inline_script('shotgun-golf-pro-scorecard-js', 'window.SGP_SCORECARD_DATA = ' . wp_json_encode($shotgun_golf_pro_scorecard_payload) . ';', 'before');
wp_footer();
?>
</body>
</html>
