<?php
/**
 * Multi-Year Event Cloner Engine
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Cloner {

    public static function init(): void {
        add_action('admin_post_golf_duplicate_event', [__CLASS__, 'handle_duplicate_event']);
    }

    public static function handle_duplicate_event(): void {
        check_admin_referer('golf_duplicate_event_nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Unauthorized user', 'shotgun-golf-pro'));
        }

        if (!class_exists('Shotgun_Pro_Gate') || !Shotgun_Pro_Gate::can_use_cloner()) {
            wp_die(
                wp_kses_post(Shotgun_Pro_Gate::render_upgrade_card(
                    __('Multi-Year Event Cloner Requires Shotgun Golf Pro', 'shotgun-golf-pro'),
                    __('Instantly clone tournament packages, sponsor tiers, course information, and schedules into next season with 1-click in Shotgun Golf Pro.', 'shotgun-golf-pro'),
                    __('PRO FEATURE', 'shotgun-golf-pro')
                )),
                esc_html__('Pro License Required', 'shotgun-golf-pro'),
                ['back_link' => true]
            );
        }

        $source_id = absint(wp_unslash($_POST['source_event_id'] ?? 0));
        $new_year  = absint(wp_unslash($_POST['new_year'] ?? ((int) gmdate('Y') + 1)));

        if (!$source_id) {
            wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro&error=no_source'));
            exit;
        }

        $source = get_post($source_id);
        if (!$source) {
            wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro&error=not_found'));
            exit;
        }

        // Generate title for new year
        $old_title = $source->post_title;
        // Replace 4-digit year if present
        $new_title = preg_match('/\b(20\d\d)\b/', $old_title) 
            ? preg_replace('/\b(20\d\d)\b/', (string)$new_year, $old_title)
            : $new_year . ' ' . $old_title;

        // Insert new golf_event post
        $new_post_id = wp_insert_post([
            'post_title'   => $new_title,
            'post_content' => $source->post_content,
            'post_status'  => 'draft',
            'post_type'    => 'golf_event',
            'post_author'  => get_current_user_id(),
        ]);

        if (is_wp_error($new_post_id) || !$new_post_id) {
            wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro&error=insert_failed'));
            exit;
        }

        // Clone relevant metadata
        $meta_keys = [
            '_golf_event_time',
            '_golf_player_cap',
            '_golf_course_name',
            '_golf_course_address',
            '_golf_course_phone',
            '_golf_map_embed_url',
            '_golf_givelify_url',
            '_golf_custom_packages',
            '_golf_event_schedule',
        ];

        foreach ($meta_keys as $key) {
            $val = get_post_meta($source_id, $key, true);
            if ($val !== '') {
                update_post_meta($new_post_id, $key, $val);
            }
        }

        // Compute new projected date (same month & day if possible, or adjusted)
        $old_date = get_post_meta($source_id, '_golf_event_date', true);
        if ($old_date) {
            $m_d = gmdate('m-d', strtotime($old_date));
            $new_date = $new_year . '-' . $m_d;
            update_post_meta($new_post_id, '_golf_event_date', $new_date);
        }

        update_post_meta($new_post_id, '_golf_event_status', 'upcoming');

        // Copy featured image thumbnail
        $thumb_id = get_post_thumbnail_id($source_id);
        if ($thumb_id) {
            set_post_thumbnail($new_post_id, $thumb_id);
        }

        // Redirect to new draft event edit screen
        wp_safe_redirect(admin_url('post.php?post=' . $new_post_id . '&action=edit&cloned=1'));
        exit;
    }
}
