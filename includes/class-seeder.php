<?php
/**
 * Demo Data Seeder & Event Reset Engine
 *
 * Provides 1-click seeding of an authentic 144-player field, 36 foursomes,
 * 18 sponsors, and shotgun hole assignments for marketplace evaluations & demos,
 * plus a 1-click reset tool to wipe demo registrations before going live.
 *
 * @package Shotgun_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Seeder {

    public static function init(): void {
        add_action('admin_post_shotgun_seed_demo', [__CLASS__, 'handle_seed_action']);
        add_action('admin_post_shotgun_clear_demo', [__CLASS__, 'handle_clear_action']);
    }

    /**
     * Handle Admin POST request for seeding demo data
     */
    public static function handle_seed_action(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access', 'shotgun-golf-pro'));
        }

        check_admin_referer('shotgun_seed_demo_nonce');

        $event_id = !empty($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            wp_safe_redirect(add_query_arg(['error' => 'no_event'], admin_url('admin.php?page=shotgun-pro')));
            exit;
        }

        // Safety guard: prevent accidental destruction of real paid registrations without explicit confirmation
        $existing_paid = get_posts([
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                ['key' => '_golf_event_id', 'value' => $event_id],
                ['key' => '_golf_payment_status', 'value' => 'paid'],
            ],
        ]);

        if (!empty($existing_paid) && empty($_POST['confirm_overwrite'])) {
            wp_safe_redirect(add_query_arg(['page' => 'shotgun-pro', 'error' => 'seed_has_existing_registrations'], admin_url('admin.php')));
            exit;
        }

        $results = self::seed_event($event_id);

        wp_safe_redirect(add_query_arg([
            'page'     => 'shotgun-pro',
            'seeded'   => 1,
            'teams'    => $results['teams'],
            'players'  => $results['players'],
            'revenue'  => $results['revenue'],
            'sponsors' => $results['sponsors'] ?? 0,
        ], admin_url('admin.php')));
        exit;
    }

    /**
     * Handle Admin POST request for wiping demo data
     */
    public static function handle_clear_action(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access', 'shotgun-golf-pro'));
        }

        check_admin_referer('shotgun_clear_demo_nonce');

        $event_id = !empty($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            wp_safe_redirect(add_query_arg(['error' => 'no_event'], admin_url('admin.php?page=shotgun-pro')));
            exit;
        }

        $deleted = self::clear_event_data($event_id);

        wp_safe_redirect(add_query_arg([
            'page'             => 'shotgun-pro',
            'cleared'          => 1,
            'count'            => $deleted['deleted_registrations'],
            'sponsors_cleared' => $deleted['deleted_sponsors'] ?? 0,
        ], admin_url('admin.php')));
        exit;
    }

    /**
     * Seed a realistic 128-player field, 32 foursomes, and 12 corporate sponsors
     * Leaves holes 17A-18B (16 spots) open for live kiosk & organizer registration testing.
     */
    public static function seed_event(int $event_id): array {
        // First wipe existing registrations & sponsors to prevent duplicate bloat
        self::clear_event_data($event_id);

        $course_holes = class_exists('WP_Charity_Golf_Live_Scoring') ? WP_Charity_Golf_Live_Scoring::get_course_holes($event_id) : [];
        update_post_meta($event_id, '_golf_course_holes', $course_holes);
        update_post_meta($event_id, '_golf_scoring_status', 'live');
        update_post_meta($event_id, '_golf_scoring_format', 'scramble');

        $first_names = ['Marcus', 'David', 'James', 'Robert', 'Michael', 'William', 'Charles', 'Anthony', 'Brian', 'Christopher', 'Daniel', 'Eric', 'Frank', 'George', 'Harold', 'Jason', 'Kevin', 'Lawrence', 'Matthew', 'Nathan', 'Patrick', 'Richard', 'Steven', 'Thomas', 'Vincent', 'Walter', 'Andre', 'Brandon', 'Cedric', 'Derrick', 'Darnell', 'Jamal', 'Terrence', 'Reginald', 'Corey', 'Travis'];
        $last_names  = ['Johnson', 'Williams', 'Smith', 'Jackson', 'Brown', 'Davis', 'Miller', 'Wilson', 'Moore', 'Taylor', 'Anderson', 'Thomas', 'Harris', 'Martin', 'Robinson', 'Clark', 'Lewis', 'Lee', 'Walker', 'Hall', 'Allen', 'Young', 'King', 'Wright', 'Scott', 'Torrence', 'Hubbard', 'Freeman', 'Richardson', 'Henderson', 'Washington', 'Campbell', 'Franklin', 'Barnes'];
        $sizes       = ["Men's M", "Men's L", "Men's XL", "Men's XXL", "Women's M", "Women's L"];

        $sponsor_page_url = home_url('/sponsor/');

        $teams_data = [
            // Title Sponsor: Medical & Healthcare (4 Foursomes = 16 golfers)
            ['company' => 'Pinnacle Health & Surgical Systems', 'pkg' => 'title', 'paid' => 3000.00, 'holes' => ['1A', '1B', '2A', '2B'], 'sponsor' => 1, 'contact' => 'Dr. Robert Pinnacle', 'email' => 'r.pinnacle@pinnaclehealth.demo', 'foursomes' => 4, 'website' => $sponsor_page_url],
            // Gold Sponsors: Finance & Energy (1 Foursome each = 8 golfers)
            ['company' => 'Sovereign Capital Partners', 'pkg' => 'gold', 'paid' => 750.00, 'holes' => ['3A'], 'sponsor' => 1, 'contact' => 'Derrick Henderson', 'email' => 'dhenderson@sovereigncap.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Nexus Energy Solutions', 'pkg' => 'gold', 'paid' => 750.00, 'holes' => ['3B'], 'sponsor' => 1, 'contact' => 'Angela Mitchell', 'email' => 'amitchell@nexusenergy.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            // Silver Sponsors: Sports Teams, Apparel, Aerospace, Hospitality (1 Foursome each = 16 golfers)
            ['company' => 'Summit Performance Apparel', 'pkg' => 'silver', 'paid' => 600.00, 'holes' => ['4A'], 'sponsor' => 1, 'contact' => 'Marcus Sterling', 'email' => 'sales@summitapparel.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Metro City Aviators Hockey Club', 'pkg' => 'silver', 'paid' => 600.00, 'holes' => ['4B'], 'sponsor' => 1, 'contact' => 'Dexter Fowler', 'email' => 'foundation@aviatorshockey.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Stratosphere Aviation Group', 'pkg' => 'silver', 'paid' => 600.00, 'holes' => ['5A'], 'sponsor' => 1, 'contact' => 'Corey Jenkins', 'email' => 'cjenkins@stratosphereair.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Heritage Hospitality Group', 'pkg' => 'silver', 'paid' => 600.00, 'holes' => ['5B'], 'sponsor' => 1, 'contact' => 'Darren Truett', 'email' => 'dtruett@heritagehospitality.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            // Bronze Sponsors: Automotive, Technology, Architecture, Legal, Banking (1 Foursome each = 20 golfers)
            ['company' => 'Silverstone Luxury Motors', 'pkg' => 'bronze', 'paid' => 500.00, 'holes' => ['6A'], 'sponsor' => 1, 'contact' => 'Kevin Miles', 'email' => 'kmiles@silverstonemotors.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Quantum Dynamics Tech', 'pkg' => 'bronze', 'paid' => 500.00, 'holes' => ['6B'], 'sponsor' => 1, 'contact' => 'Terrence Allen', 'email' => 'tallen@quantumdynamics.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Highland Architecture & Development', 'pkg' => 'bronze', 'paid' => 500.00, 'holes' => ['7A'], 'sponsor' => 1, 'contact' => 'Harold Freeman', 'email' => 'hfreeman@highlandarch.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'Sterling & Sterling Corporate Law', 'pkg' => 'bronze', 'paid' => 500.00, 'holes' => ['7B'], 'sponsor' => 1, 'contact' => 'Jamal Franklin', 'email' => 'jfranklin@sterlinglaw.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            ['company' => 'First Keystone Commercial Bank', 'pkg' => 'bronze', 'paid' => 500.00, 'holes' => ['8A'], 'sponsor' => 1, 'contact' => 'Brian Piedmont', 'email' => 'bpiedmont@firstkeystone.demo', 'foursomes' => 1, 'website' => $sponsor_page_url],
            // Team Foursomes ($400 each = 68 golfers across holes 8B-16B)
            ['company' => 'Crestline Orthopedic Specialists', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['8B'], 'sponsor' => 0, 'contact' => 'Dr. Vincent Clark', 'email' => 'vclark@crestlineortho.demo', 'foursomes' => 1],
            ['company' => 'Granite Peak Construction Group', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['9A'], 'sponsor' => 0, 'contact' => 'Travis Scott', 'email' => 'tscott@granitepeak.demo', 'foursomes' => 1],
            ['company' => 'Vanguard Wealth Strategies', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['9B'], 'sponsor' => 0, 'contact' => 'Reginald Taylor', 'email' => 'rtaylor@vanguardwealth.demo', 'foursomes' => 1],
            ['company' => 'Fairway Senior Golf Syndicate', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['10A'], 'sponsor' => 0, 'contact' => 'Walter Davis', 'email' => 'wdavis@fairwaysenior.demo', 'foursomes' => 1],
            ['company' => 'Metro Educators Foundation', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['10B'], 'sponsor' => 0, 'contact' => 'Principal Cedric King', 'email' => 'cking@metroedu.demo', 'foursomes' => 1],
            ['company' => 'Delta Lambda Nu Alumni Association', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['11A'], 'sponsor' => 0, 'contact' => 'Derrick Wilson', 'email' => 'dwilson@dlnalumni.demo', 'foursomes' => 1],
            ['company' => 'Physicians Diagnostic Alliance', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['11B'], 'sponsor' => 0, 'contact' => 'Dr. Andre Harris', 'email' => 'aharris@physiciansdiag.demo', 'foursomes' => 1],
            ['company' => 'Ironstone Logistics & Freight', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['12A'], 'sponsor' => 0, 'contact' => 'Brandon Miller', 'email' => 'bmiller@ironstonelogistics.demo', 'foursomes' => 1],
            ['company' => 'Trident Marine & Nautical', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['12B'], 'sponsor' => 0, 'contact' => 'Jason Robinson', 'email' => 'jrobinson@tridentmarine.demo', 'foursomes' => 1],
            ['company' => 'Central Electric Power Cooperative', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['13A'], 'sponsor' => 0, 'contact' => 'Frank Walker', 'email' => 'fwalker@centralelectric.demo', 'foursomes' => 1],
            ['company' => 'Blue Ridge BioPharma', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['13B'], 'sponsor' => 0, 'contact' => 'Christopher Lee', 'email' => 'clee@blueridgebio.demo', 'foursomes' => 1],
            ['company' => 'Civic Leadership Council', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['14A'], 'sponsor' => 0, 'contact' => 'Matthew Wright', 'email' => 'mwright@civicleaders.demo', 'foursomes' => 1],
            ['company' => 'Kensington Trial Attorneys', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['14B'], 'sponsor' => 0, 'contact' => 'Nathan Torrence', 'email' => 'ntorrence@kensingtonlaw.demo', 'foursomes' => 1],
            ['company' => 'Argus Defense Systems', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['15A'], 'sponsor' => 0, 'contact' => 'George Hall', 'email' => 'ghall@argusdefense.demo', 'foursomes' => 1],
            ['company' => 'Beacon Point Environmental', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['15B'], 'sponsor' => 0, 'contact' => 'Patrick Anderson', 'email' => 'panderson@beaconpoint.demo', 'foursomes' => 1],
            ['company' => 'Metro Protective Services Guild', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['16A'], 'sponsor' => 0, 'contact' => 'Captain Charles Brown', 'email' => 'cbrown@protectiveguild.demo', 'foursomes' => 1],
            ['company' => 'Founders Civic Rotary Club', 'pkg' => 'foursome', 'paid' => 400.00, 'holes' => ['16B'], 'sponsor' => 0, 'contact' => 'Lawrence Allen', 'email' => 'lallen@foundersrotary.demo', 'foursomes' => 1],
            // Note: Holes 17A, 17B, 18A, and 18B (16 player slots) remain open for testing
        ];

        $total_reg_count  = 0;
        $total_players    = 0;
        $total_gross      = 0.00;
        $name_idx         = 0;
        $sponsor_priority = 1;
        $created_sponsors = [];

        foreach ($teams_data as $group) {
            // 1. Create golf_sponsor CPT post for corporate sponsors
            if (!empty($group['sponsor']) && !isset($created_sponsors[$group['company']])) {
                $spon_id = wp_insert_post([
                    'post_title'   => $group['company'],
                    'post_type'    => 'golf_sponsor',
                    'post_status'  => 'publish',
                    'post_date'    => gmdate('Y-m-d H:i:s', strtotime('-' . wp_rand(10, 30) . ' days')),
                ]);

                if ($spon_id && !is_wp_error($spon_id)) {
                    update_post_meta($spon_id, '_golf_event_id', $event_id);
                    update_post_meta($spon_id, '_golf_sponsor_tier', $group['pkg']);
                    update_post_meta($spon_id, '_golf_sponsor_website', $group['website'] ?? '');
                    update_post_meta($spon_id, '_golf_sponsor_priority', $sponsor_priority++);
                    $created_sponsors[$group['company']] = $spon_id;
                }
            }

            $foursome_count = $group['foursomes'];
            $paid_per_entry = $group['paid'] / $foursome_count;

            for ($f = 0; $f < $foursome_count; $f++) {
                $starting_hole = $group['holes'][$f] ?? '1A';
                $team_title = ($foursome_count > 1) ? $group['company'] . ' Team #' . ($f + 1) : $group['company'];

                // Build 4 players
                $players = [];
                for ($p = 1; $p <= 4; $p++) {
                    $fn = $first_names[($name_idx + $p) % count($first_names)];
                    $ln = $last_names[($name_idx * 3 + $p) % count($last_names)];
                    $players[] = [
                        'name'     => ($p === 1 && $f === 0) ? $group['contact'] : "$fn $ln",
                        'email'    => ($p === 1 && $f === 0) ? $group['email'] : strtolower($fn . '.' . $ln . '@example.com'),
                        'handicap' => (string) wp_rand(2, 24),
                        'shirt'    => $sizes[wp_rand(0, count($sizes) - 1)],
                    ];
                }
                $name_idx += 4;

                // Random check-in status (approx 70% checked in for realistic morning look)
                $checked_in = ($total_reg_count < 22) ? 1 : (wp_rand(0, 10) > 4 ? 1 : 0);

                $post_id = wp_insert_post([
                    'post_title'   => $team_title . ' (' . $group['contact'] . ')',
                    'post_type'    => 'golf_registration',
                    'post_status'  => 'publish',
                    'post_date'    => gmdate('Y-m-d H:i:s', strtotime('-' . wp_rand(2, 30) . ' days')),
                ]);

                if ($post_id && !is_wp_error($post_id)) {
                    update_post_meta($post_id, '_golf_event_id', $event_id);
                    update_post_meta($post_id, '_golf_package_id', $group['pkg']);
                    update_post_meta($post_id, '_golf_player_slots', 4);
                    update_post_meta($post_id, '_golf_is_sponsor', $group['sponsor']);
                    update_post_meta($post_id, '_golf_amount_paid', $paid_per_entry);
                    update_post_meta($post_id, '_golf_payment_status', 'paid');
                    update_post_meta($post_id, '_golf_stripe_intent_id', 'pi_demo_' . wp_generate_password(16, false));
                    update_post_meta($post_id, '_golf_purchaser_name', $group['contact']);
                    update_post_meta($post_id, '_golf_purchaser_email', $group['email']);
                    update_post_meta($post_id, '_golf_purchaser_phone', '(404) ' . wp_rand(200, 899) . '-' . wp_rand(1000, 9999));
                    update_post_meta($post_id, '_golf_purchaser_company', $group['company']);
                    update_post_meta($post_id, '_golf_mulligans', 8);
                    update_post_meta($post_id, '_golf_mulligans_count', 8);
                    update_post_meta($post_id, '_golf_raffle_tickets', 4);
                    update_post_meta($post_id, '_golf_raffle_count', 4);
                    update_post_meta($post_id, '_golf_edit_token', bin2hex(random_bytes(16)));
                    update_post_meta($post_id, '_golf_score_token', bin2hex(random_bytes(16)));
                    update_post_meta($post_id, '_golf_starting_hole', $starting_hole);
                    update_post_meta($post_id, '_golf_checked_in', $checked_in);
                    update_post_meta($post_id, '_golf_roster_data', [
                        'team_name' => $team_title,
                        'players'   => $players,
                    ]);

                    // Seed realistic hole-by-hole scores
                    $thru_target = 0;
                    if ($total_reg_count < 6) {
                        $thru_target = 18; // Finished 18 holes
                    } elseif ($total_reg_count < 18) {
                        $thru_target = wp_rand(11, 17);
                    } elseif ($total_reg_count < 26) {
                        $thru_target = wp_rand(4, 10);
                    }

                    if ($thru_target > 0 && class_exists('WP_Charity_Golf_Live_Scoring') && !empty($course_holes)) {
                        $seeded_holes = [];
                        $now = time();
                        for ($h = 1; $h <= $thru_target; $h++) {
                            $par = $course_holes[$h - 1]['par'] ?? 4;
                            $skill_bias = ($total_reg_count < 4) ? -1 : ($total_reg_count < 14 ? 0 : 1);
                            $delta = ($skill_bias < 0) ? (wp_rand(0, 10) > 4 ? -1 : 0) : (wp_rand(0, 10) > 7 ? 1 : 0);
                            $gross = max(2, $par + $delta);
                            $putts = ($gross <= $par) ? 1 : 2;
                            $seeded_holes[] = [
                                'hole'      => $h,
                                'gross'     => $gross,
                                'putts'     => $putts,
                                'timestamp' => $now - (($thru_target - $h) * 480),
                                'device_id' => 'seeder-bot',
                            ];
                        }
                        WP_Charity_Golf_Live_Scoring::save_hole_scores($post_id, $seeded_holes, 'seeder-bot');
                    }

                    // Link registration to sponsor post
                    if (!empty($group['sponsor']) && isset($created_sponsors[$group['company']])) {
                        update_post_meta($created_sponsors[$group['company']], '_golf_registration_id', $post_id);
                    }

                    $total_reg_count++;
                    $total_players += 4;
                    $total_gross += $paid_per_entry;
                }
            }
        }

        // Set realistic awards & leaderboard data
        update_post_meta($event_id, '_golf_awards_data', [
            'champ_team'    => 'Pinnacle Health Foursome #1',
            'champ_score'   => '54 (-18)',
            'second_team'   => 'Nexus Energy Solutions',
            'second_score'  => '56 (-16)',
            'third_team'    => 'Metro City Aviators Hockey Club',
            'third_score'   => '58 (-14)',
            'longest_drive' => 'David Williams (Hole #9 - 315 yds)',
            'closest_pin'   => 'Robert Smith (Hole #14 - 2ft 4in)',
            'scorecard_url' => '',
        ]);

        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        return [
            'teams'    => $total_reg_count,
            'players'  => $total_players,
            'revenue'  => $total_gross,
            'sponsors' => count($created_sponsors),
        ];
    }

    /**
     * Clear all registrations, sponsors, and scoring data for an event
     */
    public static function clear_event_data(int $event_id): array {
        $registrations = get_posts([
            'post_type'      => 'golf_registration',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
            ],
        ]);

        $deleted_count = 0;
        foreach ($registrations as $reg_id) {
            if (wp_delete_post($reg_id, true)) {
                $deleted_count++;
            }
        }

        // Clear associated golf_sponsor posts
        $sponsors = get_posts([
            'post_type'      => 'golf_sponsor',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
            ],
        ]);

        $deleted_sponsors = 0;
        foreach ($sponsors as $spon_id) {
            if (wp_delete_post($spon_id, true)) {
                $deleted_sponsors++;
            }
        }

        // Clear awards leaderboard
        delete_post_meta($event_id, '_golf_awards_data');
        delete_post_meta($event_id, '_golf_course_holes');
        delete_post_meta($event_id, '_golf_scoring_status');
        delete_post_meta($event_id, '_golf_scoring_certified_at');
        delete_post_meta($event_id, '_golf_scoring_certified_by');

        if (class_exists('WP_Charity_Golf_Live_Scoring')) {
            WP_Charity_Golf_Live_Scoring::clear_leaderboard_cache($event_id);
        }

        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        return [
            'deleted_registrations' => $deleted_count,
            'deleted_sponsors'      => $deleted_sponsors,
        ];
    }
}
