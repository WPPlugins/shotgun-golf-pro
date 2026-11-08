<?php
/**
 * Standalone Golf Kiosk Canvas Template (App Mode)
 *
 * Fullscreen, distraction-free tablet template for registration desk check-in.
 * Eliminates theme headers, menus, sidebars, and footers while preserving
 * full WordPress script/style enqueueing and security nonces.
 *
 * @package WP_Charity_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

$shotgun_golf_pro_event_id    = WP_Charity_Golf_CPT::get_active_event_id();
$shotgun_golf_pro_event_title = $shotgun_golf_pro_event_id ? get_the_title($shotgun_golf_pro_event_id) : __('Charity Golf Tournament', 'shotgun-golf-pro');
$shotgun_golf_pro_venue_name  = $shotgun_golf_pro_event_id ? get_post_meta($shotgun_golf_pro_event_id, '_golf_course_name', true) : '';
$shotgun_golf_pro_is_staff    = WP_Charity_Golf_Admin::is_staff_authorized();
$shotgun_golf_pro_exit_url    = remove_query_arg('standalone', get_permalink());
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo esc_html($shotgun_golf_pro_event_title); ?> | <?php esc_html_e('Operations Kiosk', 'shotgun-golf-pro'); ?></title>
    <?php
    wp_enqueue_style('shotgun-golf-pro-fonts', SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css', [], SHOTGUN_PRO_GOLF_VERSION);
    wp_enqueue_style('shotgun-golf-pro-kiosk-canvas', SHOTGUN_PRO_GOLF_URL . 'assets/css/kiosk-canvas.css', ['shotgun-golf-pro-fonts'], SHOTGUN_PRO_GOLF_VERSION);
    wp_head();
    ?>
</head>
<body <?php body_class('golf-kiosk-canvas-body'); ?>>
<?php wp_body_open(); ?>

<!-- Standalone App Top Bar -->
<header class="golf-canvas-appbar">
    <div class="golf-canvas-brand">
        <div class="golf-canvas-crest">
            <span class="sg-icon" style="width:22px;height:22px;color:#c99738;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg></span>
        </div>
        <div class="golf-canvas-title-wrap">
            <span class="golf-canvas-title"><?php echo esc_html($shotgun_golf_pro_event_title); ?></span>
            <span class="golf-canvas-subtitle"><?php esc_html_e('Tournament Operations Terminal', 'shotgun-golf-pro'); ?></span>
        </div>
    </div>

    <div class="golf-canvas-center">
        <span class="golf-canvas-live-pill">
            <span class="golf-canvas-pulse"></span>
            <?php esc_html_e('LIVE TERMINAL', 'shotgun-golf-pro'); ?>
        </span>
        <span class="golf-canvas-clock" id="kioskLiveClock">--:--:--</span>
    </div>

    <div class="golf-canvas-actions">
        <?php if ($shotgun_golf_pro_is_staff): ?>
            <button type="button" class="golf-canvas-btn" style="background:#c99738; color:#0d2316; font-weight:700; border:none; display:inline-flex; align-items:center;" onclick="document.getElementById('btnLaunchQrScanner')?.click();">
                <span class="sg-icon" style="width:16px;height:16px;margin-right:6px;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg></span>
                <span><?php esc_html_e('Scan Golfer QR', 'shotgun-golf-pro'); ?></span>
            </button>
            <button type="button" class="golf-canvas-btn golf-canvas-btn-ghost btn-lock-kiosk" id="btnLockKioskCanvas" style="display:inline-flex; align-items:center;" onclick="if(window.shotgunLockTerminal){ window.shotgunLockTerminal(); } else { document.getElementById('btnLockKiosk')?.click(); }">
                <span class="sg-icon" style="width:15px;height:15px;margin-right:6px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg></span>
                <span><?php esc_html_e('Lock Terminal', 'shotgun-golf-pro'); ?></span>
            </button>
        <?php endif; ?>

        <a href="<?php echo esc_url($shotgun_golf_pro_exit_url); ?>" class="golf-canvas-btn golf-canvas-btn-exit" style="display:inline-flex; align-items:center;" title="<?php esc_attr_e('Switch back to regular website layout', 'shotgun-golf-pro'); ?>">
            <span class="sg-icon" style="width:14px;height:14px;margin-right:6px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></span>
            <span><?php esc_html_e('Exit App Mode', 'shotgun-golf-pro'); ?></span>
        </a>
    </div>
</header>

<!-- Main App Content -->
<main class="golf-canvas-content">
    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output rendered and safely escaped inside dashboard renderer.
    echo WP_Charity_Golf_Shortcodes::render_frontend_dashboard(['id' => (int) $shotgun_golf_pro_event_id]);
    ?>
</main>

<footer class="golf-canvas-footer">
    <?php
    printf(
        /* translators: %s: site name */
        esc_html__('%s &bull; Operations Terminal &bull; Protected Tablet Mode', 'shotgun-golf-pro'),
        esc_html(get_bloginfo('name'))
    );
    ?>
</footer>

<?php
wp_register_script('shotgun-golf-pro-kiosk-clock', false, [], SHOTGUN_PRO_GOLF_VERSION, true);
wp_enqueue_script('shotgun-golf-pro-kiosk-clock');
$shotgun_golf_pro_clock_js = "function updateKioskClock(){var el=document.getElementById('kioskLiveClock');if(!el)return;var now=new Date();el.textContent=now.toLocaleTimeString([],{hour:'2-digit',minute:'2-digit',second:'2-digit'});}updateKioskClock();setInterval(updateKioskClock,1000);";
wp_add_inline_script('shotgun-golf-pro-kiosk-clock', $shotgun_golf_pro_clock_js);
wp_footer();
?>
</body>
</html>
