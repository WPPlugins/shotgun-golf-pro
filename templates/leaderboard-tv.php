<?php
/**
 * Standalone Clubhouse TV Broadcast Leaderboard Canvas Template
 *
 * Fullscreen 1080p & 4K television layout designed for clubhouse screens,
 * banquet projectors, and patio monitors. Features pinned Top 5 cards,
 * 12-second cycling field pagination, 20-second ETag polling, and sponsor marquee.
 *
 * @package Shotgun_Pro_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public TV display route accessed by screen browsers.
$shotgun_golf_pro_event_id = !empty($_GET['sgp_leaderboard']) ? absint(wp_unslash($_GET['sgp_leaderboard'])) : WP_Charity_Golf_CPT::get_active_event_id();

$shotgun_golf_pro_event = get_post($shotgun_golf_pro_event_id);
if (!$shotgun_golf_pro_event || $shotgun_golf_pro_event->post_type !== 'golf_event') {
    wp_die(esc_html__('Tournament event not found.', 'shotgun-golf-pro'));
}

$shotgun_golf_pro_leaderboard = WP_Charity_Golf_Live_Scoring::get_leaderboard($shotgun_golf_pro_event_id);

// Query corporate sponsors for the footer marquee
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
$shotgun_golf_pro_sponsors = get_posts([
    'post_type'      => 'golf_sponsor',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'meta_query'     => [
        [
            'key'     => '_golf_event_id',
            'value'   => $shotgun_golf_pro_event_id,
            'compare' => '=',
        ],
    ],
]);
// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

$shotgun_golf_pro_sponsor_items = [];
foreach ($shotgun_golf_pro_sponsors as $shotgun_golf_pro_s) {
    $shotgun_golf_pro_tier = get_post_meta($shotgun_golf_pro_s->ID, '_golf_sponsor_tier', true) ?: 'sponsor';
    $shotgun_golf_pro_sponsor_items[] = [
        'name' => $shotgun_golf_pro_s->post_title,
        'tier' => strtoupper($shotgun_golf_pro_tier),
    ];
}

$shotgun_golf_pro_status = $shotgun_golf_pro_leaderboard['status'] ?? 'closed';
$shotgun_golf_pro_status_label = ($shotgun_golf_pro_status === 'live') ? 'LIVE SCORING' : (($shotgun_golf_pro_status === 'certified') ? 'FINAL &bull; CERTIFIED' : 'SCORING CLOSED');
$shotgun_golf_pro_status_class = ($shotgun_golf_pro_status === 'live') ? 'pill-live' : (($shotgun_golf_pro_status === 'certified') ? 'pill-certified' : 'pill-closed');

$shotgun_golf_pro_css_url = SHOTGUN_PRO_GOLF_URL . 'assets/css/leaderboard-tv.css';
$shotgun_golf_pro_js_url  = SHOTGUN_PRO_GOLF_URL . 'assets/js/leaderboard-tv.js';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($shotgun_golf_pro_leaderboard['event_title']); ?> | <?php esc_html_e('Clubhouse TV Leaderboard', 'shotgun-golf-pro'); ?></title>

    <?php
    wp_enqueue_style('shotgun-golf-pro-fonts', SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css', [], SHOTGUN_PRO_GOLF_VERSION);
    wp_enqueue_style('shotgun-golf-pro-tv-css', $shotgun_golf_pro_css_url, ['shotgun-golf-pro-fonts'], SHOTGUN_PRO_GOLF_VERSION);
    wp_head();
    ?>
</head>
<body>

<div class="sgp-tv-container">
    <!-- TV Broadcast Header -->
    <header class="sgp-tv-header">
        <div class="sgp-tv-branding">
            <div class="sgp-tv-title-group">
                <h1><?php echo esc_html($shotgun_golf_pro_leaderboard['event_title']); ?></h1>
                <div class="sgp-tv-meta">
                    <span><?php echo esc_html($shotgun_golf_pro_leaderboard['course_name']); ?></span>
                    <span>&bull;</span>
                    <span><?php
                    /* translators: %d: course total par */
                    printf(esc_html__('Par %d', 'shotgun-golf-pro'), (int) $shotgun_golf_pro_leaderboard['total_par']);
                    ?></span>
                    <span>&bull;</span>
                    <span><?php
                    /* translators: %d: number of foursomes */
                    printf(esc_html__('%d Foursomes Competing', 'shotgun-golf-pro'), (int) $shotgun_golf_pro_leaderboard['total_teams']);
                    ?></span>
                </div>
            </div>
        </div>

        <div class="sgp-tv-status-cluster">
            <div class="sgp-tv-clock" id="tvClock">--:--:--</div>
            <div class="sgp-tv-pill <?php echo esc_attr($shotgun_golf_pro_status_class); ?>" id="statusPill">
                <?php if ($shotgun_golf_pro_status === 'live'): ?><span class="pill-pulse"></span><?php endif; ?>
                <span id="statusLabel"><?php echo esc_html($shotgun_golf_pro_status_label); ?></span>
            </div>
        </div>
    </header>

    <!-- Pinned Top 5 Leaders Row -->
    <section class="sgp-tv-top5-section">
        <div class="sgp-tv-section-label">
            <span><?php esc_html_e('Tournament Leaders &bull; Top 5 Standings', 'shotgun-golf-pro'); ?></span>
            <span style="color:var(--tv-text-muted); font-weight:600; font-size:12px;"><?php esc_html_e('USGA Retrogression Tie-Break Applied', 'shotgun-golf-pro'); ?></span>
        </div>
        <div class="sgp-tv-top5-grid" id="top5Grid">
            <!-- Rendered by JS -->
        </div>
    </section>

    <!-- Cycling Field Section (Ranks 6+) -->
    <section class="sgp-tv-field-section">
        <div class="sgp-tv-table-card">
            <table class="sgp-tv-table">
                <thead>
                    <tr>
                        <th class="col-pos"><?php esc_html_e('Pos', 'shotgun-golf-pro'); ?></th>
                        <th class="col-team"><?php esc_html_e('Team / Foursome Roster', 'shotgun-golf-pro'); ?></th>
                        <th class="col-hole"><?php esc_html_e('Start Tee', 'shotgun-golf-pro'); ?></th>
                        <th class="col-thru"><?php esc_html_e('Thru', 'shotgun-golf-pro'); ?></th>
                        <th class="col-par" style="text-align:right;"><?php esc_html_e('To Par', 'shotgun-golf-pro'); ?></th>
                        <th class="col-tot" style="text-align:right;"><?php esc_html_e('Total', 'shotgun-golf-pro'); ?></th>
                    </tr>
                </thead>
                <tbody id="fieldTableBody">
                    <!-- Rendered & Cycled by JS -->
                </tbody>
            </table>
        </div>
    </section>

    <!-- Footer & Sponsor Logo Marquee -->
    <footer class="sgp-tv-footer">
        <div class="sgp-tv-sponsor-strip">
            <span class="sgp-tv-sponsor-label"><?php esc_html_e('Tournament Sponsors:', 'shotgun-golf-pro'); ?></span>
            <div class="sgp-tv-sponsors-track">
                <?php if (!empty($shotgun_golf_pro_sponsor_items)): ?>
                    <?php foreach ($shotgun_golf_pro_sponsor_items as $shotgun_golf_pro_item): ?>
                        <div class="sgp-tv-sponsor-chip">
                            <span class="sgp-tv-sponsor-tier-badge"><?php echo esc_html($shotgun_golf_pro_item['tier']); ?></span>
                            <span><?php echo esc_html($shotgun_golf_pro_item['name']); ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span style="color:var(--tv-text-muted); font-size:14px;"><?php esc_html_e('Thank you to all our generous sponsors and foundation donors!', 'shotgun-golf-pro'); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="sgp-tv-page-indicator" id="pageIndicator">
            Page 1 &bull; Next in 12s
        </div>
    </footer>
</div>

<?php
wp_enqueue_script('shotgun-golf-pro-tv-js', $shotgun_golf_pro_js_url, [], SHOTGUN_PRO_GOLF_VERSION, true);
wp_add_inline_script('shotgun-golf-pro-tv-js', 'window.SGP_TV_DATA = ' . wp_json_encode([
    'event_id' => (int) $shotgun_golf_pro_event_id,
    'initial_leaderboard' => $shotgun_golf_pro_leaderboard,
]) . ';', 'before');
wp_footer();
?>
</body>
</html>
