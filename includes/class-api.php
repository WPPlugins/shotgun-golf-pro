<?php
/**
 * REST API Endpoints & Payment Processing
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_API {

    public static function init(): void {
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
    }

    public static function register_rest_routes(): void {
        register_rest_route('golf/v1', '/create-payment-intent', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_create_payment_intent'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ]);

        register_rest_route('golf/v1', '/create-paypal-order', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_create_paypal_order'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ]);

        register_rest_route('golf/v1', '/capture-paypal-order', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_capture_paypal_order'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ]);

        register_rest_route('golf/v1', '/confirm-registration', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_confirm_registration'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ]);

        register_rest_route('golf/v1', '/upload-logo', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_upload_logo'],
            'permission_callback' => [__CLASS__, 'permission_admin'],
        ]);

        register_rest_route('golf/v1', '/stripe-webhook', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_stripe_webhook'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ]);

        register_rest_route('golf/v1', '/waitlist', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_waitlist_submission'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ]);
    }

    /**
     * Resolve the client IP address with reverse proxy / Cloudflare header awareness and strict IP validation
     */
    public static function get_client_ip(): string {
        $raw_remote = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        $ip         = filter_var($raw_remote, FILTER_VALIDATE_IP) ? $raw_remote : '127.0.0.1';

        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $candidate = sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = $candidate;
            }
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $raw_forwarded = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
            $parts         = explode(',', $raw_forwarded);
            $candidate     = trim($parts[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = $candidate;
            }
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
    }

    /**
     * Public permission callback for REST API routes.
     * Allows all users (including unauthenticated) to access the endpoint.
     * If a REST nonce is supplied, it must be valid.
     */
    public static function permission_public( WP_REST_Request $request ): bool {
        $nonce = $request->get_header( 'X-WP-Nonce' );
        // If a nonce is provided, verify it. Absence is allowed for public endpoints.
        if ( $nonce && ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return false;
        }
        return true;
    }

    /**
     * Admin permission callback for REST API routes.
     * Restricts access to users with the 'manage_options' capability (typically admins).
     * Requires a valid REST nonce for added CSRF protection.
     */
    public static function permission_admin( WP_REST_Request $request ): bool {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }
        $nonce = $request->get_header( 'X-WP-Nonce' );
        return $nonce && wp_verify_nonce( $nonce, 'wp_rest' );
    }

    /**
     * Check IP-based sliding rate limit using WordPress transients
     * Returns a 429 WP_REST_Response if limit reached, or null if allowed.
     */
    public static function check_rate_limit(string $action, int $default_max = 10, int $default_window = 600): ?WP_REST_Response {
        // Logged-in administrators bypass rate limits for testing & operational convenience
        if (current_user_can('manage_options')) {
            return null;
        }

        $ip = self::get_client_ip();
        $params = apply_filters('shotgun_golf_rate_limit_params', [
            'max'    => $default_max,
            'window' => $default_window,
        ], $action, $ip);

        $max    = max(1, absint($params['max'] ?? $default_max));
        $window = max(10, absint($params['window'] ?? $default_window));

        $transient_key = 'shotgun_rl_' . sanitize_key($action) . '_' . md5($ip);
        $attempts      = (int) get_transient($transient_key);

        if ($attempts >= $max) {
            $minutes_wait = max(1, ceil($window / 60));
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log(sprintf(
                    '[Shotgun Pro Security] Rate limit exceeded on route "%s" by IP %s (%d attempts in %ds window). HTTP 429 returned.',
                    $action,
                    $ip,
                    $attempts,
                    $window
                ));
            }

            $response = new WP_REST_Response([
                'success'     => false,
                'error'       => sprintf(
                    /* translators: 1: number of minutes to wait, 2: plural suffix 's' or empty */
                    esc_html__('Too many requests. Please wait %1$d minute%2$s before trying again.', 'shotgun-golf-pro'),
                    (int) $minutes_wait,
                    $minutes_wait > 1 ? 's' : ''
                ),
                'retry_after' => $window,
            ], 429);
            $response->header('Retry-After', (string) $window);
            return $response;
        }

        set_transient($transient_key, $attempts + 1, $window);
        return null;
    }

    /**
     * Anti-bot honeypot evaluation
     * Returns true if bot detected, false if human
     */
    public static function is_honeypot_triggered(array $params): bool {
        if (!empty($params['golf_verification_hp'])) {
            $ip = self::get_client_ip();
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log(sprintf('[Shotgun Pro Security] Spam bot honeypot trap triggered by IP %s.', $ip));
            }
            return true;
        }
        return false;
    }

    /**
     * Native lightweight Stripe API client using WordPress HTTP API
     */
    public static function call_stripe_api(string $endpoint, array $data = [], string $method = 'POST', string $secret_key = ''): array {
        if (empty($secret_key)) {
            $settings = get_option('shotgun_pro_golf_settings', []);
            $is_test = !empty($settings['test_mode']);
            $secret_key = $is_test ? ($settings['stripe_test_sk'] ?? '') : ($settings['stripe_live_sk'] ?? '');
        }

        if (empty($secret_key)) {
            return ['error' => 'Stripe secret key is not configured.'];
        }

        $url = 'https://api.stripe.com/v1/' . ltrim($endpoint, '/');
        $args = [
            'method'  => $method,
            'headers' => [
                'Authorization' => 'Bearer ' . $secret_key,
            ],
            'timeout' => 15,
        ];

        if ($method === 'POST') {
            $args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            $args['body'] = http_build_query($data);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $msg = $body['error']['message'] ?? ('Stripe API error HTTP ' . $code);
            return ['error' => $msg];
        }

        return $body ?: [];
    }

    /**
     * Native Stripe webhook signature verification (HMAC-SHA256 with replay tolerance)
     */
    public static function verify_stripe_signature(string $payload, string $sig_header, string $secret): bool {
        if (empty($sig_header) || empty($secret)) {
            return false;
        }

        $items = explode(',', $sig_header);
        $timestamp = null;
        $signatures = [];

        foreach ($items as $item) {
            $parts = explode('=', trim($item), 2);
            if (count($parts) === 2) {
                if ($parts[0] === 't') {
                    $timestamp = $parts[1];
                } elseif ($parts[0] === 'v1') {
                    $signatures[] = $parts[1];
                }
            }
        }

        if (!$timestamp || empty($signatures)) {
            return false;
        }

        // Replay attack prevention: Allow up to 5 minutes clock skew
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $signed_payload = $timestamp . '.' . $payload;
        $expected_sig   = hash_hmac('sha256', $signed_payload, $secret);

        foreach ($signatures as $sig) {
            if (hash_equals($expected_sig, $sig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Endpoint: Create Stripe Payment Intent or Sandbox Intent
     */
    public static function handle_create_payment_intent(WP_REST_Request $request): WP_REST_Response {
        $raw_nonce = $request->get_header('x_wp_nonce');
        $nonce     = $raw_nonce ? sanitize_text_field(wp_unslash($raw_nonce)) : '';
        if ($nonce && !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Security check failed. Please refresh the page.'], 403);
        }

        if (!Shotgun_Pro_Gate::can_accept_online_payments()) {
            return new WP_REST_Response([
                'error'       => __('Online credit card processing requires an active Shotgun Pro license.', 'shotgun-golf-pro'),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }

        $params   = $request->get_json_params() ?: $request->get_params();

        if (self::is_honeypot_triggered($params)) {
            return new WP_REST_Response(['error' => __('Verification check failed.', 'shotgun-golf-pro')], 400);
        }

        $rate_limit = self::check_rate_limit('create_payment_intent', 10, 600);
        if ($rate_limit !== null) {
            return $rate_limit;
        }

        $event_id = absint($params['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id());
        $pkg_id   = sanitize_key($params['package_id'] ?? '');
        $packages = WP_Charity_Golf_CPT::get_event_packages($event_id);

        if (!isset($packages[$pkg_id])) {
            return new WP_REST_Response(['error' => 'Invalid package selected.'], 400);
        }

        $package = $packages[$pkg_id];

        // Capacity check: Only enforce player limits for packages that include golfer spots
        $stats       = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $pkg_players = (int) ($package['players'] ?? 0);

        if ($pkg_players > 0) {
            $avail = (int) $stats['available_slots'];
            if ($avail <= 0 || $pkg_players > $avail) {
                return new WP_REST_Response([
                    'error' => sprintf(
                        /* translators: %d: number of open golfer spots remaining */
                        esc_html__('Tournament player capacity is full! Only %d golfer spot(s) remain open for this event.', 'shotgun-golf-pro'),
                        max(0, $avail)
                    ),
                ], 400);
            }
        }

        // Add-ons
        $extra_mulligans = max(0, absint($params['extra_mulligans'] ?? 0));
        $extra_raffles   = max(0, absint($params['extra_raffles'] ?? 0));

        // Super Ticket Upsell calculation
        $upsell_config = WP_Charity_Golf_CPT::get_event_upsell_config($event_id);
        $has_upsell    = !empty($params['super_ticket_upsell']) && !empty($upsell_config['enabled']);
        $upsell_price  = $has_upsell ? floatval($upsell_config['price']) : 0.00;

        // Apparel Add-On calculation
        $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config($event_id);
        $paid_shirts    = 0;
        if ($apparel_config['mode'] === 'addon') {
            if (!empty($params['players']) && is_array($params['players'])) {
                foreach ($params['players'] as $p) {
                    if (!empty($p['buy_shirt'])) {
                        $paid_shirts++;
                    }
                }
            } elseif (isset($params['apparel_count'])) {
                $paid_shirts = max(0, absint($params['apparel_count']));
            }
        }
        $apparel_total = $paid_shirts * floatval($apparel_config['price']);

        $base_total = (float) $package['price'] + $upsell_price + $apparel_total;
        $base_total += ($extra_mulligans * 10.00); // $10 per extra mulligan
        $base_total += ($extra_raffles * 20.00);   // $20 per extra raffle ticket bundle

        $settings = get_option('shotgun_pro_golf_settings', []);
        $is_test  = !empty($settings['test_mode']);
        $secret_key = $is_test 
            ? ($settings['stripe_test_sk'] ?? '') 
            : ($settings['stripe_live_sk'] ?? '');

        // Donor Covers Processing Fee Offset calculation
        $fee_offset_enabled = !isset($settings['enable_fee_offset']) || !empty($settings['enable_fee_offset']);
        $fee_covered        = !empty($params['fee_covered']) && $fee_offset_enabled;
        $fee_percent        = floatval($settings['fee_offset_percent'] ?? 3.0);
        $fee_amount         = $fee_covered ? round($base_total * ($fee_percent / 100), 2) : 0.00;
        $total              = $base_total + $fee_amount;

        // If Stripe secret key is configured, create real Stripe PaymentIntent via native API call
        if (!empty($secret_key)) {
            $intent_params = [
                'amount'               => (int) round($total * 100),
                'currency'             => strtolower($settings['currency'] ?? 'usd'),
                'description'          => sprintf('%s - %s', get_the_title($event_id), $package['name']),
                'metadata'             => [
                    'event_id'            => $event_id,
                    'package_id'          => $pkg_id,
                    'purchaser_email'     => sanitize_email($params['email'] ?? ''),
                    'purchaser_name'      => sanitize_text_field($params['name'] ?? ''),
                    'extra_mulligans'     => $extra_mulligans,
                    'extra_raffles'       => $extra_raffles,
                    'super_ticket_upsell' => $has_upsell ? '1' : '0',
                    'apparel_count'       => $paid_shirts,
                    'apparel_total'       => $apparel_total,
                    'fee_covered'         => $fee_covered ? '1' : '0',
                    'fee_amount'          => $fee_amount,
                    'base_total'          => $base_total,
                ],
            ];

            // Enable Stripe ACH direct bank transfers if enabled
            $enable_ach = !isset($settings['enable_stripe_ach']) || !empty($settings['enable_stripe_ach']);
            if ($enable_ach) {
                $intent_params['payment_method_types'] = ['card', 'us_bank_account'];
            }

            $intent_res = self::call_stripe_api('payment_intents', $intent_params, 'POST', $secret_key);

            if (!empty($intent_res['client_secret'])) {
                return new WP_REST_Response([
                    'success'       => true,
                    'client_secret' => $intent_res['client_secret'],
                    'total'         => $total,
                    'base_total'    => $base_total,
                    'fee_amount'    => $fee_amount,
                    'fee_covered'   => $fee_covered,
                    'is_sandbox'    => false,
                ], 200);
            }

            // In live mode, fail if real intent creation was rejected
            if (!$is_test) {
                return new WP_REST_Response([
                    'error' => 'Payment processor error: ' . ($intent_res['error'] ?? 'Failed to initialize payment.'),
                ], 500);
            }
        }

        // Fallback to Test Mode Sandbox intent only if test mode is explicitly enabled
        if ($is_test) {
            return new WP_REST_Response([
                'success'       => true,
                'client_secret' => 'mock_secret_' . wp_generate_password(24, false),
                'total'         => $total,
                'base_total'    => $base_total,
                'fee_amount'    => $fee_amount,
                'fee_covered'   => $fee_covered,
                'is_sandbox'    => true,
                'message'       => 'Sandbox test mode active.',
            ], 200);
        }

        return new WP_REST_Response(['error' => 'Stripe secret key not configured in settings.'], 500);
    }

    /**
     * Endpoint: Create PayPal Order (Pro Only)
     */
    public static function handle_create_paypal_order(WP_REST_Request $request): WP_REST_Response {
        $raw_nonce = $request->get_header('x_wp_nonce');
        $nonce     = $raw_nonce ? sanitize_text_field(wp_unslash($raw_nonce)) : '';
        if ($nonce && !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Security check failed. Please refresh the page.'], 403);
        }

        if (!Shotgun_Pro_Gate::can_accept_online_payments()) {
            return new WP_REST_Response([
                'error'       => __('Online PayPal processing requires an active Shotgun Pro license.', 'shotgun-golf-pro'),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }

        $params   = $request->get_json_params() ?: $request->get_params();

        if (self::is_honeypot_triggered($params)) {
            return new WP_REST_Response(['error' => __('Verification check failed.', 'shotgun-golf-pro')], 400);
        }

        $rate_limit = self::check_rate_limit('create_paypal_order', 10, 600);
        if ($rate_limit !== null) {
            return $rate_limit;
        }

        $event_id = absint($params['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id());
        $pkg_id   = sanitize_key($params['package_id'] ?? '');
        $packages = WP_Charity_Golf_CPT::get_event_packages($event_id);

        if (!isset($packages[$pkg_id])) {
            return new WP_REST_Response(['error' => 'Invalid package selected.'], 400);
        }

        $package = $packages[$pkg_id];

        // Capacity check
        $stats       = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $pkg_players = (int) ($package['players'] ?? 0);

        if ($pkg_players > 0) {
            $avail = (int) $stats['available_slots'];
            if ($avail <= 0 || $pkg_players > $avail) {
                return new WP_REST_Response([
                    'error' => sprintf(
                        /* translators: %d: number of open golfer spots remaining */
                        esc_html__('Tournament player capacity is full! Only %d golfer spot(s) remain open for this event.', 'shotgun-golf-pro'),
                        max(0, $avail)
                    ),
                ], 400);
            }
        }

        $extra_mulligans = max(0, absint($params['extra_mulligans'] ?? 0));
        $extra_raffles   = max(0, absint($params['extra_raffles'] ?? 0));

        // Super Ticket Upsell calculation
        $upsell_config = WP_Charity_Golf_CPT::get_event_upsell_config($event_id);
        $has_upsell    = !empty($params['super_ticket_upsell']) && !empty($upsell_config['enabled']);
        $upsell_price  = $has_upsell ? floatval($upsell_config['price']) : 0.00;

        // Apparel Add-On calculation
        $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config($event_id);
        $paid_shirts    = 0;
        if ($apparel_config['mode'] === 'addon') {
            if (!empty($params['players']) && is_array($params['players'])) {
                foreach ($params['players'] as $p) {
                    if (!empty($p['buy_shirt'])) {
                        $paid_shirts++;
                    }
                }
            } elseif (isset($params['apparel_count'])) {
                $paid_shirts = max(0, absint($params['apparel_count']));
            }
        }
        $apparel_total = $paid_shirts * floatval($apparel_config['price']);

        $base_total = (float) $package['price'] + $upsell_price + $apparel_total;
        $base_total += ($extra_mulligans * 10.00);
        $base_total += ($extra_raffles * 20.00);

        $settings = get_option('shotgun_pro_golf_settings', []);
        $currency = $settings['currency'] ?? 'USD';

        // Donor Covers Processing Fee Offset calculation
        $fee_offset_enabled = !isset($settings['enable_fee_offset']) || !empty($settings['enable_fee_offset']);
        $fee_covered        = !empty($params['fee_covered']) && $fee_offset_enabled;
        $fee_percent        = floatval($settings['fee_offset_percent'] ?? 3.0);
        $fee_amount         = $fee_covered ? round($base_total * ($fee_percent / 100), 2) : 0.00;
        $total              = $base_total + $fee_amount;

        $metadata = [
            'event_id'            => $event_id,
            'package_id'          => $pkg_id,
            'email'               => sanitize_email($params['email'] ?? ''),
            'description'         => sprintf('%s - %s', get_the_title($event_id), $package['name']),
            'super_ticket_upsell' => $has_upsell ? '1' : '0',
            'fee_covered'         => $fee_covered ? '1' : '0',
            'fee_amount'          => $fee_amount,
        ];

        $res = WP_Charity_Golf_PayPal::create_order($total, $currency, $metadata);

        if (!empty($res['error'])) {
            return new WP_REST_Response(['error' => $res['error']], 500);
        }

        return new WP_REST_Response([
            'success'     => true,
            'order_id'    => $res['order_id'],
            'total'       => $total,
            'base_total'  => $base_total,
            'fee_amount'  => $fee_amount,
            'fee_covered' => $fee_covered,
        ], 200);
    }

    /**
     * Endpoint: Capture PayPal Order (Pro Only)
     */
    public static function handle_capture_paypal_order(WP_REST_Request $request): WP_REST_Response {
        $raw_nonce = $request->get_header('x_wp_nonce');
        $nonce     = $raw_nonce ? sanitize_text_field(wp_unslash($raw_nonce)) : '';
        if ($nonce && !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Security check failed. Please refresh the page.'], 403);
        }

        if (!Shotgun_Pro_Gate::can_accept_online_payments()) {
            return new WP_REST_Response([
                'error'       => __('Online PayPal processing requires an active Shotgun Pro license.', 'shotgun-golf-pro'),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }

        $params   = $request->get_json_params() ?: $request->get_params();

        $rate_limit = self::check_rate_limit('capture_paypal_order', 10, 600);
        if ($rate_limit !== null) {
            return $rate_limit;
        }

        $order_id = sanitize_text_field($params['order_id'] ?? '');

        if (empty($order_id)) {
            return new WP_REST_Response(['error' => 'PayPal Order ID is required.'], 400);
        }

        $res = WP_Charity_Golf_PayPal::capture_order($order_id);

        if (!empty($res['error'])) {
            return new WP_REST_Response(['error' => $res['error']], 500);
        }

        return new WP_REST_Response($res, 200);
    }

    /**
     * Endpoint: Confirm Registration & Store Roster / Sponsor
     */
    public static function handle_confirm_registration(WP_REST_Request $request): WP_REST_Response {
        $raw_nonce = $request->get_header('x_wp_nonce');
        $nonce     = $raw_nonce ? sanitize_text_field(wp_unslash($raw_nonce)) : '';
        if ($nonce && !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Security check failed. Please refresh the page.'], 403);
        }

        $data     = $request->get_json_params() ?: $request->get_params();

        if (self::is_honeypot_triggered($data)) {
            return new WP_REST_Response(['error' => __('Verification check failed.', 'shotgun-golf-pro')], 400);
        }

        $rate_limit = self::check_rate_limit('confirm_registration', 10, 600);
        if ($rate_limit !== null) {
            return $rate_limit;
        }

        $event_id = absint($data['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id());
        $pkg_id   = sanitize_key($data['package_id'] ?? '');
        $packages = WP_Charity_Golf_CPT::get_event_packages($event_id);

        if (!isset($packages[$pkg_id])) {
            return new WP_REST_Response(['error' => 'Invalid package'], 400);
        }

        $package = $packages[$pkg_id];

        // Capacity check: Only enforce player limits for packages that include golfer spots
        $stats       = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $pkg_players = (int) ($package['players'] ?? 0);

        if ($pkg_players > 0) {
            $avail = (int) $stats['available_slots'];
            if ($avail <= 0 || $pkg_players > $avail) {
                return new WP_REST_Response([
                    'error' => sprintf(
                        /* translators: %d: number of open golfer spots remaining */
                        esc_html__('Tournament player capacity is full! Only %d golfer spot(s) remain open for this event.', 'shotgun-golf-pro'),
                        max(0, $avail)
                    ),
                ], 400);
            }
        }

        $purchaser_name   = sanitize_text_field($data['purchaser_name'] ?? '');
        $purchaser_email  = strtolower(sanitize_email($data['purchaser_email'] ?? ''));
        $purchaser_phone  = sanitize_text_field($data['purchaser_phone'] ?? '');
        $company_name     = sanitize_text_field($data['company_name'] ?? '');
        $website_url      = esc_url_raw($data['website_url'] ?? '');
        $logo_id          = absint($data['logo_attachment_id'] ?? 0);
        $payment_method   = sanitize_key($data['payment_method'] ?? 'stripe');
        $stripe_intent_id = sanitize_text_field($data['stripe_intent_id'] ?? '');
        $paypal_order_id  = sanitize_text_field($data['paypal_order_id'] ?? '');
        $extra_mulligans  = max(0, absint($data['extra_mulligans'] ?? 0));
        $extra_raffles    = max(0, absint($data['extra_raffles'] ?? 0));

        // Liability Waiver verification
        $waiver_config = WP_Charity_Golf_CPT::get_event_waiver_config($event_id);
        if (!empty($waiver_config['required']) && empty($data['liability_waiver'])) {
            return new WP_REST_Response([
                'error' => __('You must review and agree to the tournament liability and player participation waiver before registering.', 'shotgun-golf-pro'),
            ], 400);
        }

        // Super Ticket Upsell check
        $upsell_config    = WP_Charity_Golf_CPT::get_event_upsell_config($event_id);
        $has_upsell       = !empty($data['super_ticket_upsell']) && !empty($upsell_config['enabled']);
        $upsell_price     = $has_upsell ? floatval($upsell_config['price']) : 0.00;
        $upsell_mulligans = $has_upsell ? intval($upsell_config['mulligans']) : 0;
        $upsell_raffles   = $has_upsell ? intval($upsell_config['raffles']) : 0;

        $total_mulligans = $package['mulligans'] + $extra_mulligans + $upsell_mulligans;
        $total_raffles   = $package['raffle_tickets'] + $extra_raffles + $upsell_raffles;

        // Apparel Add-On calculation
        $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config($event_id);
        $paid_shirts    = 0;
        if ($apparel_config['mode'] === 'addon') {
            if (!empty($data['players']) && is_array($data['players'])) {
                foreach ($data['players'] as $p) {
                    if (!empty($p['buy_shirt'])) {
                        $paid_shirts++;
                    }
                }
            } elseif (isset($data['apparel_count'])) {
                $paid_shirts = max(0, absint($data['apparel_count']));
            }
        }
        $apparel_total = $paid_shirts * floatval($apparel_config['price']);

        // Calculate amount paid or due with optional donor fee offset
        $base_total         = (float) $package['price'] + $upsell_price + $apparel_total + ($extra_mulligans * 10.00) + ($extra_raffles * 20.00);
        $settings           = get_option('shotgun_pro_golf_settings', []);
        $fee_offset_enabled = !isset($settings['enable_fee_offset']) || !empty($settings['enable_fee_offset']);
        $is_online_payment  = in_array($payment_method, ['stripe', 'paypal'], true);
        $fee_covered        = !empty($data['fee_covered']) && $fee_offset_enabled && $is_online_payment;
        $fee_percent        = floatval($settings['fee_offset_percent'] ?? 3.0);
        $fee_amount         = $fee_covered ? round($base_total * ($fee_percent / 100), 2) : 0.00;
        $amount_paid        = $base_total + $fee_amount;

        $is_test    = !empty($settings['test_mode']);
        $secret_key = $is_test ? ($settings['stripe_test_sk'] ?? '') : ($settings['stripe_live_sk'] ?? '');

        // 1. Check / Offline RSVP
        if ($payment_method === 'check' || $payment_method === 'offline') {
            $payment_status   = 'pending_check';
            $transaction_id   = 'CHECK_' . strtoupper(wp_generate_password(8, false));
        } elseif ($payment_method === 'paypal') {
            // 2. PayPal Online Checkout
            if (!Shotgun_Pro_Gate::can_accept_online_payments()) {
                return new WP_REST_Response([
                    'error' => __('Online PayPal processing requires an active Shotgun Pro license.', 'shotgun-golf-pro'),
                ], 403);
            }

            if (empty($paypal_order_id)) {
                return new WP_REST_Response(['error' => __('PayPal order ID is missing.', 'shotgun-golf-pro')], 400);
            }

            $is_sandbox_paypal = strpos($paypal_order_id, 'mock_') === 0 || strpos($paypal_order_id, 'SANDBOX_') === 0;
            if ($is_sandbox_paypal) {
                if (!$is_test) {
                    return new WP_REST_Response(['error' => 'Sandbox PayPal orders are not allowed when live mode is active.'], 403);
                }
                $payment_status = 'paid';
                $transaction_id = $paypal_order_id;
            } else {
                $capture_check = WP_Charity_Golf_PayPal::capture_order($paypal_order_id);
                // If it was already captured earlier on client-side onApprove, continue, otherwise check error
                if (!empty($capture_check['error']) && strpos($capture_check['error'], 'ORDER_ALREADY_CAPTURED') === false) {
                    return new WP_REST_Response(['error' => 'PayPal verification error: ' . $capture_check['error']], 400);
                }
                $payment_status = 'paid';
                $transaction_id = $paypal_order_id;
            }
        } else {
            // 3. Stripe Credit Card
            if (!Shotgun_Pro_Gate::can_accept_online_payments()) {
                return new WP_REST_Response([
                    'error' => __('Online credit card processing requires an active Shotgun Pro license.', 'shotgun-golf-pro'),
                ], 403);
            }

            $is_sandbox_intent = empty($stripe_intent_id) || strpos($stripe_intent_id, 'mock_') === 0 || strpos($stripe_intent_id, 'SANDBOX_') === 0;

            if ($is_sandbox_intent) {
                if (!$is_test) {
                    return new WP_REST_Response(['error' => 'Sandbox payments are not allowed when live mode is active.'], 403);
                }
                $payment_status   = 'paid';
                $stripe_intent_id = $stripe_intent_id ?: 'SANDBOX_' . uniqid();
                $transaction_id   = $stripe_intent_id;
            } else {
                if (empty($secret_key)) {
                    return new WP_REST_Response(['error' => 'Payment processor configuration missing.'], 500);
                }

                $intent_check = self::call_stripe_api('payment_intents/' . urlencode($stripe_intent_id), [], 'GET', $secret_key);
                if (!empty($intent_check['error'])) {
                    return new WP_REST_Response(['error' => 'Unable to verify payment with Stripe: ' . $intent_check['error']], 400);
                }

                $intent_status   = $intent_check['status'] ?? '';
                $intent_amount   = (int) ($intent_check['amount'] ?? 0);
                $expected_amount = (int) round($amount_paid * 100);

                if (!in_array($intent_status, ['succeeded', 'processing'], true)) {
                    return new WP_REST_Response(['error' => 'Payment has not been completed. Status: ' . $intent_status], 400);
                }

                if ($intent_amount < $expected_amount) {
                    return new WP_REST_Response([
                        'error' => sprintf('Payment amount mismatch. Expected $%s, received $%s.', number_format($amount_paid, 2), number_format($intent_amount / 100, 2)),
                    ], 400);
                }

                $payment_status = ($intent_status === 'succeeded') ? 'paid' : 'pending';
                $transaction_id = $stripe_intent_id;
            }
        }

        // Sanitize player roster with dietary preferences and notes
        $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config($event_id);
        $raw_players    = $data['players'] ?? [];
        $players        = [];
        if (is_array($raw_players)) {
            foreach ($raw_players as $p) {
                if (!empty($p['name'])) {
                    $players[] = [
                        'name'      => sanitize_text_field($p['name']),
                        'email'     => sanitize_email($p['email'] ?? ''),
                        'handicap'  => sanitize_text_field($p['handicap'] ?? ''),
                        'shirt'     => ($apparel_config['mode'] === 'none') ? '' : sanitize_text_field($p['shirt'] ?? ''),
                        'buy_shirt' => !empty($p['buy_shirt']) ? 1 : 0,
                        'dietary'   => $dietary_config['enabled'] ? sanitize_text_field($p['dietary'] ?? 'standard') : 'standard',
                        'notes'     => sanitize_text_field($p['notes'] ?? ''),
                    ];
                }
            }
        }

        $reg_title = sprintf('%s - %s (%s)', 
            $company_name ?: $purchaser_name, 
            $package['name'], 
            gmdate('M j, Y')
        );

        // 1. Insert golf_registration post
        $reg_id = wp_insert_post([
            'post_title'   => $reg_title,
            'post_status'  => 'publish',
            'post_type'    => 'golf_registration',
        ]);

        if (is_wp_error($reg_id) || !$reg_id) {
            return new WP_REST_Response(['error' => 'Failed to record registration.'], 500);
        }

        // Save registration meta
        update_post_meta($reg_id, '_golf_event_id', $event_id);
        update_post_meta($reg_id, '_golf_package_id', $pkg_id);
        update_post_meta($reg_id, '_golf_is_sponsor', !empty($package['is_sponsor']));
        update_post_meta($reg_id, '_golf_amount_paid', $amount_paid);
        update_post_meta($reg_id, '_golf_net_amount', $base_total);
        update_post_meta($reg_id, '_golf_fee_covered', $fee_covered ? 1 : 0);
        update_post_meta($reg_id, '_golf_fee_amount', $fee_amount);
        update_post_meta($reg_id, '_golf_payment_status', $payment_status);
        update_post_meta($reg_id, '_golf_payment_method', $payment_method);
        update_post_meta($reg_id, '_golf_transaction_id', $transaction_id);
        update_post_meta($reg_id, '_golf_stripe_intent_id', $stripe_intent_id ?: $transaction_id);
        update_post_meta($reg_id, '_golf_paypal_order_id', $paypal_order_id);
        update_post_meta($reg_id, '_golf_purchaser_name', $purchaser_name);
        update_post_meta($reg_id, '_golf_purchaser_email', $purchaser_email);
        update_post_meta($reg_id, '_golf_purchaser_phone', $purchaser_phone);
        update_post_meta($reg_id, '_golf_purchaser_company', $company_name);
        if ($logo_id) {
            update_post_meta($reg_id, '_golf_logo_attachment_id', $logo_id);
        }
        update_post_meta($reg_id, '_golf_mulligans', $total_mulligans);
        update_post_meta($reg_id, '_golf_mulligans_count', $total_mulligans);
        update_post_meta($reg_id, '_golf_raffle_tickets', $total_raffles);
        update_post_meta($reg_id, '_golf_raffle_count', $total_raffles);
        update_post_meta($reg_id, '_golf_upsell_purchased', $has_upsell ? 1 : 0);
        update_post_meta($reg_id, '_golf_upsell_price', $upsell_price);
        update_post_meta($reg_id, '_golf_apparel_purchased', $paid_shirts);
        update_post_meta($reg_id, '_golf_apparel_total', $apparel_total);
        update_post_meta($reg_id, '_golf_waiver_agreed', !empty($data['liability_waiver']) ? 1 : 0);
        if (!empty($data['liability_waiver'])) {
            update_post_meta($reg_id, '_golf_waiver_timestamp', current_time('mysql'));
        }
        update_post_meta($reg_id, '_golf_checked_in', 0);
        update_post_meta($reg_id, '_golf_roster_data', [
            'team_name' => $company_name ?: ($purchaser_name . ' Team'),
            'players'   => $players,
        ]);

        // 2. If Sponsorship, create or update golf_sponsor post
        $sponsor_id = 0;
        if (!empty($package['is_sponsor']) && ($company_name || $purchaser_name)) {
            $sponsor_name = $company_name ?: $purchaser_name;
            $sponsor_id = wp_insert_post([
                'post_title'  => $sponsor_name,
                'post_status' => 'publish',
                'post_type'   => 'golf_sponsor',
            ]);

            if ($sponsor_id && !is_wp_error($sponsor_id)) {
                update_post_meta($sponsor_id, '_golf_event_id', $event_id);
                update_post_meta($sponsor_id, '_golf_sponsor_tier', $pkg_id);
                update_post_meta($sponsor_id, '_golf_sponsor_website', $website_url);
                update_post_meta($sponsor_id, '_golf_sponsor_priority', 10);
                update_post_meta($sponsor_id, '_golf_registration_id', $reg_id);

                if ($logo_id) {
                    set_post_thumbnail($sponsor_id, $logo_id);
                }
            }
        }

        // Generate Token & Magic Link
        $token = WP_Charity_Golf_Foursome_Portal::get_edit_token($reg_id);
        $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id);
        $slot_count = !empty($package['players']) ? (int)$package['players'] : 4;
        $tax = WP_Charity_Golf_CPT::get_tax_substantiation($amount_paid, $slot_count);

        // Invalidate event stats cache so capacity immediately reflects new registration
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        // Send confirmation email
        self::send_confirmation_emails($reg_id, $event_id, $package, $purchaser_name, $purchaser_email, $amount_paid, $players, $magic_link, $tax, $payment_method, $payment_status, $fee_amount, $has_upsell, $upsell_config);

        return new WP_REST_Response([
            'success'            => true,
            'registration_id'    => $reg_id,
            'sponsor_id'         => $sponsor_id,
            'token'              => $token,
            'magic_link'         => $magic_link,
            'tax_substantiation' => $tax,
            'payment_status'     => $payment_status,
            'payment_method'     => $payment_method,
            'message'            => ($payment_status === 'pending_check')
                ? __('Registration reserved! Please remit check payment per instructions.', 'shotgun-golf-pro')
                : __('Registration successfully confirmed! See you on the green.', 'shotgun-golf-pro'),
        ], 200);
    }

    /**
     * Endpoint: Handle Logo Upload (Secured & Validated)
     */
    public static function handle_upload_logo(WP_REST_Request $request): WP_REST_Response {
        $raw_nonce = $request->get_header('x_wp_nonce');
        $nonce     = $raw_nonce ? sanitize_text_field(wp_unslash($raw_nonce)) : '';
        if ($nonce && !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Security check failed. Please refresh the page.'], 403);
        }

        // IP Rate Limiting: Max 15 uploads per hour
        $rate_limit = self::check_rate_limit('upload_logo', 15, 3600);
        if ($rate_limit !== null) {
            return $rate_limit;
        }

        if (empty($_FILES['logo']) || empty($_FILES['logo']['tmp_name'])) {
            return new WP_REST_Response(['error' => 'No logo file uploaded.'], 400);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via size check and wp_check_filetype below.
        $file = $_FILES['logo'];

        // Maximum 5MB
        if ($file['size'] > 5 * 1024 * 1024) {
            return new WP_REST_Response(['error' => 'Logo file exceeds the 5MB size limit.'], 400);
        }

        // Extension validation
        $file_info = wp_check_filetype(basename($file['name']));
        $ext = strtolower($file_info['ext'] ?? '');
        $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];

        // Only allow SVG for authenticated users with upload_files capability to prevent Stored XSS/XXE
        if ($ext === 'svg' && current_user_can('upload_files')) {
            $allowed_exts[] = 'svg';
        }

        if (!in_array($ext, $allowed_exts, true)) {
            return new WP_REST_Response([
                'error' => __('Invalid file format. Please upload JPG, PNG, or WebP.', 'shotgun-golf-pro'),
            ], 400);
        }

        // Real MIME type validation
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        } elseif (function_exists('mime_content_type')) {
            $mime = mime_content_type($file['tmp_name']);
        } else {
            $mime = $file_info['type'];
        }

        $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
        if ($ext === 'svg') {
            $allowed_mimes[] = 'image/svg+xml';
        }

        if (!in_array($mime, $allowed_mimes, true)) {
            return new WP_REST_Response(['error' => 'File content does not match allowed image formats.'], 400);
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $attachment_id = media_handle_upload('logo', 0);
        if (is_wp_error($attachment_id)) {
            return new WP_REST_Response(['error' => $attachment_id->get_error_message()], 500);
        }

        $image_url = wp_get_attachment_image_url($attachment_id, 'medium_large') ?: wp_get_attachment_url($attachment_id);

        return new WP_REST_Response([
            'success'       => true,
            'attachment_id' => $attachment_id,
            'image_url'     => $image_url,
        ], 200);
    }

    /**
     * Endpoint: Stripe Webhook Listener (Native Signature Verification)
     */
    public static function handle_stripe_webhook(WP_REST_Request $request): WP_REST_Response {
        $payload    = $request->get_body();
        $sig_header = sanitize_text_field(wp_unslash($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''));
        $settings   = get_option('shotgun_pro_golf_settings', []);
        $secret     = $settings['stripe_webhook_secret'] ?? '';

        if (!empty($secret)) {
            if (!self::verify_stripe_signature($payload, $sig_header, $secret)) {
                return new WP_REST_Response(['error' => 'Invalid webhook signature.'], 400);
            }

            $event = json_decode($payload, true);
            if (!empty($event['type']) && $event['type'] === 'payment_intent.succeeded') {
                $intent = $event['data']['object'] ?? [];
                $intent_id = $intent['id'] ?? '';
                if ($intent_id) {
                    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                    $existing = get_posts([
                        'post_type'      => 'golf_registration',
                        'meta_key'       => '_golf_stripe_intent_id',
                        'meta_value'     => $intent_id,
                        'posts_per_page' => 1,
                    ]);
                    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

                    if (!empty($existing)) {
                        update_post_meta($existing[0]->ID, '_golf_payment_status', 'paid');
                    }
                }
            }
        }

        return new WP_REST_Response(['received' => true], 200);
    }

    /**
     * Branded Responsive Confirmation Email & 501(c)(3) Tax Receipt Dispatcher
     */
    private static function send_confirmation_emails(
        int $reg_id,
        int $event_id,
        array $package,
        string $name,
        string $email,
        float $amount,
        array $players,
        string $magic_link = '',
        array $tax = [],
        string $payment_method = 'stripe',
        string $payment_status = 'paid',
        float $fee_amount = 0.0,
        bool $has_upsell = false,
        array $upsell_config = []
    ): void {
        if (empty($email)) {
            return;
        }

        $event_title = get_the_title($event_id) ?: 'Charity Golf Tournament';
        $event_date  = get_post_meta($event_id, '_golf_event_date', true);
        $course      = get_post_meta($event_id, '_golf_course_name', true);
        $address     = get_post_meta($event_id, '_golf_course_address', true);

        $colors  = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary = esc_attr($colors['primary'] ?? '#123e25');
        $accent  = esc_attr($colors['accent'] ?? '#c99738');

        $subject = ($payment_status === 'pending_check')
            ? sprintf('Registration Reserved (Check Payment Due): %s', $event_title)
            : sprintf('Registration Confirmed & Receipt: %s', $event_title);
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $calendar_html = class_exists('WP_Charity_Golf_Calendar')
            ? WP_Charity_Golf_Calendar::render_email_calendar_block($event_id, $reg_id, $primary, $accent)
            : '';

        // Itemized Line Items Calculation
        $pkg_price = (float) ($package['price'] ?? 0);
        $upsell_price = ($has_upsell && !empty($upsell_config['price'])) ? floatval($upsell_config['price']) : 0.00;
        $total_base = $amount - $fee_amount;

        $spots_label = !empty($package['players']) ? sprintf(
            /* translators: %d: number of golfer spots */
            esc_html__('%d Golfer Spots Included', 'shotgun-golf-pro'),
            (int) $package['players']
        ) : esc_html__('Non-Playing Sponsorship', 'shotgun-golf-pro');

        // Build itemized rows
        $items_html = "
            <tr>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; color:#1e293b;'>
                    <strong>" . esc_html($package['name']) . "</strong>
                    <div style='font-size:12px; color:#64748b;'>" . $spots_label . "</div>
                </td>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; text-align:right; font-weight:600; color:#1e293b;'>
                    $" . number_format($pkg_price, 2) . "
                </td>
            </tr>";

        if ($has_upsell && $upsell_price > 0) {
            $u_title = !empty($upsell_config['title']) ? $upsell_config['title'] : __('Super Ticket Player Bundle', 'shotgun-golf-pro');
            $u_mull  = (int) ($upsell_config['mulligans'] ?? 2);
            $u_raf   = (int) ($upsell_config['raffles'] ?? 5);
            $items_html .= "
            <tr>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; color:#1e293b;'>
                    <strong style='color:#047857;'>★ " . esc_html($u_title) . "</strong>
                    <div style='font-size:12px; color:#065f46;'>Includes {$u_mull} Mulligans &amp; {$u_raf} Raffle Tickets</div>
                </td>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; text-align:right; font-weight:600; color:#047857;'>
                    $" . number_format($upsell_price, 2) . "
                </td>
            </tr>";
        }

        if ($fee_amount > 0) {
            $items_html .= "
            <tr>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; color:#15803d;'>
                    <strong>" . __('Donor Fee Offset Contribution (3%)', 'shotgun-golf-pro') . "</strong>
                    <div style='font-size:12px; color:#166534;'>" . __('Thank you for covering transaction fees so 100% of your gift goes to our cause!', 'shotgun-golf-pro') . "</div>
                </td>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; text-align:right; font-weight:600; color:#15803d;'>
                    +$" . number_format($fee_amount, 2) . "
                </td>
            </tr>";
        }

        // Roster Table HTML
        $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config($event_id);
        $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config($event_id);
        $show_shirt_col = ($apparel_config['mode'] !== 'none');
        $show_diet_col  = !empty($dietary_config['enabled']);

        $roster_html = '';
        if (!empty($players) && is_array($players)) {
            $dietary_labels = [
                'standard'    => __('Standard', 'shotgun-golf-pro'),
                'vegetarian'  => __('Vegetarian', 'shotgun-golf-pro'),
                'vegan'       => __('Vegan', 'shotgun-golf-pro'),
                'gluten_free' => __('Gluten-Free', 'shotgun-golf-pro'),
                'other'       => __('Special/Allergy', 'shotgun-golf-pro'),
            ];

            $roster_rows = '';
            foreach ($players as $idx => $p) {
                $p_name  = !empty($p['name']) ? esc_html($p['name']) : __('Golfer TBD', 'shotgun-golf-pro');
                $p_shirt = !empty($p['shirt']) ? esc_html($p['shirt']) : ($apparel_config['mode'] === 'addon' ? __('None', 'shotgun-golf-pro') : "Men's L");
                $p_diet  = !empty($p['dietary']) && isset($dietary_labels[$p['dietary']]) ? $dietary_labels[$p['dietary']] : __('Standard', 'shotgun-golf-pro');
                $p_notes = !empty($p['notes']) ? esc_html($p['notes']) : '&mdash;';

                $shirt_cell = $show_shirt_col ? "<td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>{$p_shirt}</td>" : "";
                $diet_cell  = $show_diet_col ? "<td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>{$p_diet}</td>" : "";

                $roster_rows .= "
                <tr>
                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>#" . ($idx + 1) . " <strong>{$p_name}</strong></td>
                    {$shirt_cell}
                    {$diet_cell}
                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#64748b; font-style:italic;'>{$p_notes}</td>
                </tr>";
            }

            $shirt_header = $show_shirt_col ? "<th style='padding:8px 10px; font-size:12px; text-align:left; color:#64748b; text-transform:uppercase;'>" . __('Shirt', 'shotgun-golf-pro') . "</th>" : "";
            $diet_header  = $show_diet_col ? "<th style='padding:8px 10px; font-size:12px; text-align:left; color:#64748b; text-transform:uppercase;'>" . __('Dietary', 'shotgun-golf-pro') . "</th>" : "";

            $table_title = ($show_diet_col && $show_shirt_col)
                ? __('Team Roster & Dietary Preferences', 'shotgun-golf-pro')
                : __('Team Roster Details', 'shotgun-golf-pro');

            $roster_html = "
            <div style='margin:24px 0;'>
                <h4 style='margin:0 0 10px; font-size:15px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>
                    {$table_title}
                </h4>
                <table style='width:100%; border-collapse:collapse; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; overflow:hidden;'>
                    <thead>
                        <tr style='background:#f8fafc; border-bottom:1px solid #e2e8f0;'>
                            <th style='padding:8px 10px; font-size:12px; text-align:left; color:#64748b; text-transform:uppercase;'>" . __('Golfer', 'shotgun-golf-pro') . "</th>
                            {$shirt_header}
                            {$diet_header}
                            <th style='padding:8px 10px; font-size:12px; text-align:left; color:#64748b; text-transform:uppercase;'>" . __('Notes', 'shotgun-golf-pro') . "</th>
                        </tr>
                    </thead>
                    <tbody>
                        {$roster_rows}
                    </tbody>
                </table>
            </div>";
        }

        // Magic Link CTA Box
        $magic_link_html = '';
        if (!empty($magic_link)) {
            $portal_prompt_items = [__('player names', 'shotgun-golf-pro'), __('emails', 'shotgun-golf-pro')];
            if ($show_shirt_col) {
                $portal_prompt_items[] = __('polo shirt sizes', 'shotgun-golf-pro');
            }
            if ($show_diet_col) {
                $portal_prompt_items[] = __('dietary restrictions', 'shotgun-golf-pro');
            }
            $portal_prompt_text = sprintf(
                /* translators: %s: list of editable items */
                __('Need to update %s? Click below to access your secure Captain Portal without needing a password:', 'shotgun-golf-pro'),
                implode(', ', $portal_prompt_items)
            );

            $magic_link_html = "
            <div style='background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:20px; margin:24px 0; text-align:center;'>
                <h3 style='margin:0 0 8px; color:{$primary}; font-size:17px; font-weight:700;'>
                    " . __('Manage Your Foursome Roster Anytime', 'shotgun-golf-pro') . "
                </h3>
                <p style='margin:0 0 16px; font-size:14px; color:#374151; line-height:1.5;'>
                    {$portal_prompt_text}
                </p>
                <div>
                    <a href='{$magic_link}' style='display:inline-block; background:{$primary}; color:#ffffff; text-decoration:none; padding:12px 28px; font-weight:700; border-radius:8px; font-size:15px; border:2px solid {$accent}; box-shadow:0 3px 6px rgba(0,0,0,0.12);'>
                        " . __('Manage Roster &amp; View Mobile FastPass &rarr;', 'shotgun-golf-pro') . "
                    </a>
                </div>
                <p style='margin:12px 0 0; font-size:12px; color:#6b7280;'>
                    " . __('Changes can be made anytime up to 48 hours before tournament morning.', 'shotgun-golf-pro') . "
                </p>
            </div>";
        }

        // Check instructions box if pending check
        $check_instructions_html = '';
        if ($payment_status === 'pending_check') {
            $settings = get_option('shotgun_pro_golf_settings', []);
            $payable_to = esc_html($settings['check_payable_to'] ?? get_bloginfo('name'));
            $mail_address = nl2br(esc_html($settings['check_mailing_address'] ?? ''));
            $due_notes = esc_html($settings['check_due_notes'] ?? 'Please remit check within 14 days or before tournament date.');

            $check_instructions_html = "
            <div style='background:#fffbeb; border:1.5px solid #fde68a; border-left:6px solid #d97706; padding:20px; border-radius:8px; margin:24px 0;'>
                <h3 style='margin:0 0 8px; color:#92400e; font-size:16px; font-weight:700;'>" . __('Action Required: Check Payment Instructions', 'shotgun-golf-pro') . "</h3>
                <p style='margin:0 0 12px; font-size:14px; color:#78350f;'>" . __('Your registration spot is held. Please remit payment by check to finalize your reservation:', 'shotgun-golf-pro') . "</p>
                <div style='background:#ffffff; padding:14px; border-radius:6px; border:1px solid #fcd34d; font-size:14px; color:#1f2937; margin-bottom:10px;'>
                    <p style='margin:0 0 6px;'><strong>" . __('Make Check Payable To:', 'shotgun-golf-pro') . "</strong> {$payable_to}</p>
                    " . ($mail_address ? "<p style='margin:0 0 6px;'><strong>" . __('Mailing Address:', 'shotgun-golf-pro') . "</strong><br>{$mail_address}</p>" : "") . "
                    <p style='margin:0;'><strong>" . __('Memo Line:', 'shotgun-golf-pro') . "</strong> Order #{$reg_id} - {$name}</p>
                </div>
                <p style='margin:0; font-size:12px; color:#92400e;'><em>{$due_notes}</em></p>
            </div>";
        }

        // 501(c)(3) Quid Pro Quo Tax Substantiation Box
        $tax_html = '';
        if (!empty($tax) && $payment_status === 'paid') {
            $tax_deduct = number_format($tax['deductible_amount'] ?? 0, 2);
            $total_paid = number_format($tax['amount_paid'] ?? $amount, 2);
            $total_fmv  = number_format($tax['total_fmv'] ?? 0, 2);
            $org_name   = esc_html($tax['org_name'] ?? get_bloginfo('name'));
            $ein_str    = !empty($tax['ein']) ? " &bull; EIN: <strong>" . esc_html($tax['ein']) . "</strong>" : '';

            $tax_html = "
            <div style='background:#fdfcf7; border:1.5px dashed #d4c5a9; padding:20px; border-radius:8px; margin:24px 0; font-size:13px; color:#44403c;'>
                <div style='display:flex; align-items:center; justify-content:space-between; border-bottom:1px solid #e7e2d4; padding-bottom:10px; margin-bottom:12px;'>
                    <h4 style='margin:0; color:{$primary}; font-size:15px; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>
                        " . __('Official 501(c)(3) Charitable Tax Substantiation', 'shotgun-golf-pro') . "
                    </h4>
                </div>
                <p style='margin:0 0 8px;'><strong>{$org_name}</strong>{$ein_str}</p>
                <div style='margin:10px 0; font-size:13px;'>
                    <p style='margin:4px 0;'><strong>" . __('Total Amount Contributed:', 'shotgun-golf-pro') . "</strong> \${$total_paid}</p>
                    <p style='margin:4px 0;'><strong>" . __('Fair Market Value of Goods/Meal Received:', 'shotgun-golf-pro') . "</strong> \${$total_fmv}</p>
                    <p style='margin:6px 0; font-size:14px;'><strong>" . __('Eligible Charitable Tax Deduction:', 'shotgun-golf-pro') . "</strong> <span style='background:#dcfce7; color:#166534; font-weight:800; padding:2px 8px; border-radius:4px;'>\${$tax_deduct}</span></p>
                </div>
                <p style='margin:10px 0 0; font-size:11px; color:#78716c; line-height:1.4;'>
                    " . __('In accordance with IRS Section 170(f)(8), no goods or services were provided in exchange for this contribution other than the recreational greens privileges and tournament luncheon described above. Please keep this receipt with your tax records.', 'shotgun-golf-pro') . "
                </p>
            </div>";
        }

        $status_badge = ($payment_status === 'pending_check')
            ? "<span style='background:#fef3c7; color:#92400e; font-weight:700; padding:4px 12px; border-radius:14px; font-size:12px; border:1px solid #fde68a; text-transform:uppercase;'>Pending Check Payment</span>"
            : "<span style='background:#dcfce7; color:#166534; font-weight:700; padding:4px 12px; border-radius:14px; font-size:12px; border:1px solid #86efac; text-transform:uppercase;'>Paid in Full &bull; Confirmed</span>";

        $date_formatted = $event_date ? gmdate('l, F j, Y', strtotime($event_date)) : 'Date To Be Announced';

        $greeting_msg = sprintf(
            /* translators: %s: recipient name */
            esc_html__('Dear %s,', 'shotgun-golf-pro'),
            esc_html($name)
        );
        $thank_you_msg = sprintf(
            /* translators: %s: event title */
            esc_html__('Thank you for registering for the <strong>%s</strong>. We are thrilled to welcome you to the green!', 'shotgun-golf-pro'),
            esc_html($event_title)
        );

        $body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='utf-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>{$subject}</title>
        </head>
        <body style='margin:0; padding:20px; background-color:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing:antialiased;'>
            <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                <tr>
                    <td align='center'>
                        <table width='100%' style='max-width:640px; background-color:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 4px 16px rgba(0,0,0,0.06); border:1px solid #e2e8f0;' border='0' cellspacing='0' cellpadding='0'>
                            
                            <!-- Header Bar -->
                            <tr>
                                <td style='background-color:{$primary}; padding:32px 28px; text-align:center; border-bottom:4px solid {$accent};'>
                                    <div style='color:{$accent}; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                        " . esc_html(get_bloginfo('name')) . "
                                    </div>
                                    <h1 style='color:#ffffff; margin:0 0 10px; font-size:24px; font-weight:800; line-height:1.25;'>
                                        " . esc_html($event_title) . "
                                    </h1>
                                    <div style='color:#e2e8f0; font-size:14px;'>
                                        {$date_formatted} &bull; " . esc_html($course) . "
                                    </div>
                                </td>
                            </tr>

                            <!-- Body Content -->
                            <tr>
                                <td style='padding:28px;'>
                                    
                                    <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                                        <div>
                                            <div style='font-size:12px; color:#64748b; text-transform:uppercase; font-weight:600;'>" . __('Registration Reference', 'shotgun-golf-pro') . "</div>
                                            <div style='font-size:18px; font-weight:800; color:#0f172a;'>#{$reg_id}</div>
                                        </div>
                                        <div>
                                            {$status_badge}
                                        </div>
                                    </div>

                                    <p style='font-size:15px; color:#334155; line-height:1.5; margin:0 0 16px;'>
                                        {$greeting_msg}
                                    </p>
                                    <p style='font-size:15px; color:#334155; line-height:1.5; margin:0 0 20px;'>
                                        {$thank_you_msg}
                                    </p>

                                    <!-- Itemized Financial Breakdown -->
                                    <div style='margin:20px 0;'>
                                        <table style='width:100%; border-collapse:collapse; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px;'>
                                            <thead>
                                                <tr style='background:#f1f5f9;'>
                                                    <th style='padding:10px 12px; font-size:12px; text-align:left; color:#64748b; text-transform:uppercase;'>" . __('Package & Item Details', 'shotgun-golf-pro') . "</th>
                                                    <th style='padding:10px 12px; font-size:12px; text-align:right; color:#64748b; text-transform:uppercase;'>" . __('Amount', 'shotgun-golf-pro') . "</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {$items_html}
                                            </tbody>
                                            <tfoot>
                                                <tr style='background:#ffffff;'>
                                                    <td style='padding:12px; font-size:15px; font-weight:800; color:{$primary}; border-top:2px solid #cbd5e1;'>" . (($payment_status === 'pending_check') ? esc_html__('Total Due', 'shotgun-golf-pro') : esc_html__('Total Paid', 'shotgun-golf-pro')) . "</td>
                                                    <td style='padding:12px; font-size:16px; font-weight:800; text-align:right; color:{$primary}; border-top:2px solid #cbd5e1;'>$" . number_format($amount, 2) . "</td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>

                                    {$check_instructions_html}
                                    {$magic_link_html}
                                    {$roster_html}
                                    {$tax_html}

                                    <!-- Event Schedule & Location Card -->
                                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:24px 0;'>
                                        <h4 style='margin:0 0 8px; font-size:14px; color:{$primary}; font-weight:700;'>" . __('Tournament Venue & Location', 'shotgun-golf-pro') . "</h4>
                                        <p style='margin:0 0 4px; font-size:14px; color:#1e293b; font-weight:600;'>" . esc_html($course) . "</p>
                                        <p style='margin:0; font-size:13px; color:#64748b;'>" . esc_html($address) . "</p>
                                    </div>

                                    {$calendar_html}

                                    <p style='font-size:14px; color:#475569; line-height:1.5; margin:24px 0 0;'>
                                        " . __('If you have any questions or require custom sponsorship coordination, simply reply directly to this email.', 'shotgun-golf-pro') . "
                                    </p>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style='background:#f1f5f9; padding:20px 28px; text-align:center; font-size:12px; color:#64748b; border-top:1px solid #e2e8f0;'>
                                    <p style='margin:0 0 4px;'><strong>" . esc_html(get_bloginfo('name')) . "</strong></p>
                                    <p style='margin:0;'>" . __('Automated tournament confirmation dispatched by Shotgun Pro for WordPress.', 'shotgun-golf-pro') . "</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        $attachments = [];
        if (class_exists('WP_Charity_Golf_Calendar')) {
            $ics_file = WP_Charity_Golf_Calendar::get_ics_file_path($event_id, $reg_id);
            if (!empty($ics_file) && file_exists($ics_file)) {
                $attachments[] = $ics_file;
            }
        }

        wp_mail($email, $subject, $body, $headers, $attachments);

        // Dispatch branded committee & organizer notification alerts
        self::send_organizer_registration_alert(
            $reg_id,
            $event_id,
            $package,
            $name,
            $email,
            $amount,
            $players,
            $payment_method,
            $payment_status,
            $has_upsell,
            $magic_link
        );
    }

    /**
     * Dispatch 501(c)(3) Charitable Tax Receipt & Payment Cleared Confirmation Email
     *
     * Used when an offline check, invoice remittance, or tournament desk payment
     * is recorded and cleared in WP-Admin or the Operations Kiosk.
     *
     * @param int    $reg_id       Registration post ID.
     * @param string $check_number Check number or reference string.
     * @param string $admin_notes  Optional internal or donor notes.
     * @param bool   $force        Whether to force send even if already sent.
     * @return array Status and details.
     */
    public static function send_offline_payment_cleared_receipt(
        int $reg_id,
        string $check_number = '',
        string $admin_notes = '',
        bool $force = false
    ): array {
        $reg = get_post($reg_id);
        if (!$reg || $reg->post_type !== 'golf_reg') {
            return ['success' => false, 'message' => __('Invalid registration record.', 'shotgun-golf-pro')];
        }

        $email = get_post_meta($reg_id, '_golf_purchaser_email', true);
        if (empty($email) || !is_email($email)) {
            return ['success' => false, 'message' => __('No valid purchaser email found on file.', 'shotgun-golf-pro')];
        }

        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $event_date  = get_post_meta($event_id, '_golf_event_date', true);
        $course      = get_post_meta($event_id, '_golf_course_name', true) ?: __('Tournament Course', 'shotgun-golf-pro');
        $address     = get_post_meta($event_id, '_golf_course_address', true);

        $colors  = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary = esc_attr($colors['primary'] ?? '#123e25');
        $accent  = esc_attr($colors['accent'] ?? '#c99738');

        $pkg_id    = get_post_meta($reg_id, '_golf_package_id', true);
        $packages  = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $package   = $packages[$pkg_id] ?? ['name' => ucfirst($pkg_id), 'price' => 0, 'players' => 4];
        $pkg_name  = $package['name'] ?? __('Tournament Package', 'shotgun-golf-pro');

        $name      = get_post_meta($reg_id, '_golf_purchaser_name', true) ?: __('Tournament Supporter', 'shotgun-golf-pro');
        $company   = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $amount    = (float) get_post_meta($reg_id, '_golf_total_amount', true) ?: (float) get_post_meta($reg_id, '_golf_amount_paid', true);
        $fee_amount= (float) get_post_meta($reg_id, '_golf_fee_amount', true);
        $has_upsell= (bool) get_post_meta($reg_id, '_golf_has_upsell', true);
        $mulligans = WP_Charity_Golf_CPT::get_registration_mulligans($reg_id);
        $raffles   = WP_Charity_Golf_CPT::get_registration_raffles($reg_id);

        $roster    = get_post_meta($reg_id, '_golf_roster_data', true);
        $players   = !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [];
        $slot_count= !empty($package['players']) ? (int)$package['players'] : (count($players) ?: 4);

        $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id);
        $tax        = WP_Charity_Golf_CPT::get_tax_substantiation($amount, $slot_count);

        if (empty($check_number)) {
            $check_number = get_post_meta($reg_id, '_golf_check_number', true);
        }
        $check_display = !empty($check_number) ? esc_html($check_number) : __('Check on File', 'shotgun-golf-pro');
        $received_date = current_time('mysql');
        $formatted_received = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($received_date));

        // Format dates
        $date_formatted = $event_date ? date_i18n('l, F j, Y', strtotime($event_date)) : __('Date To Be Announced', 'shotgun-golf-pro');

        // Tax details
        $tax_deduct = number_format($tax['deductible_amount'] ?? 0, 2);
        $total_paid = number_format($amount, 2);
        $total_fmv  = number_format($tax['total_fmv'] ?? 0, 2);
        $org_name   = esc_html($tax['org_name'] ?? get_bloginfo('name'));
        $ein_str    = !empty($tax['ein']) ? " &bull; EIN: <strong>" . esc_html($tax['ein']) . "</strong>" : '';

        // Subject line
        $subject = sprintf(
            /* translators: 1: event title, 2: order ID */
            esc_html__('Payment Cleared & 501(c)(3) Tax Receipt: %1$s (Order #%2$d)', 'shotgun-golf-pro'),
            $event_title,
            (int) $reg_id
        );
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $spots_label = !empty($package['players']) ? sprintf(
            /* translators: %d: number of golfer spots */
            esc_html__('%d Golfer Spots Included', 'shotgun-golf-pro'),
            (int) $package['players']
        ) : esc_html__('Non-Playing Sponsorship Tier', 'shotgun-golf-pro');

        // Itemized rows
        $items_html = "
            <tr>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; color:#1e293b;'>
                    <strong>" . esc_html($pkg_name) . "</strong>
                    <div style='font-size:12px; color:#64748b;'>" . $spots_label . "</div>
                </td>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; text-align:right; font-weight:600; color:#1e293b;'>
                    $" . number_format($amount - $fee_amount, 2) . "
                </td>
            </tr>";

        if ($fee_amount > 0) {
            $items_html .= "
            <tr>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; color:#15803d;'>
                    <strong>" . __('Donor Fee Offset Contribution', 'shotgun-golf-pro') . "</strong>
                </td>
                <td style='padding:10px 12px; border-bottom:1px solid #e2e8f0; font-size:14px; text-align:right; font-weight:600; color:#15803d;'>
                    +$" . number_format($fee_amount, 2) . "
                </td>
            </tr>";
        }

        // Perks note
        $perks_html = '';
        if ($mulligans > 0 || $raffles > 0) {
            $mulligans_txt = $mulligans > 0 ? sprintf(
                /* translators: %d: number of mulligans */
                esc_html__('%d Mulligans', 'shotgun-golf-pro'),
                (int) $mulligans
            ) . ' &bull; ' : '';
            $raffles_txt = $raffles > 0 ? sprintf(
                /* translators: %d: number of raffle tickets */
                esc_html__('%d Raffle Tickets', 'shotgun-golf-pro'),
                (int) $raffles
            ) : '';
            $perks_html = "
            <div style='background:#f0fdf4; border:1px solid #bbf7d0; border-radius:6px; padding:10px 14px; margin:16px 0; font-size:13px; color:#166534;'>
                <strong>" . esc_html__('Included Player Perks on File:', 'shotgun-golf-pro') . "</strong> " .
                $mulligans_txt .
                $raffles_txt . "
            </div>";
        }

        // Roster preview
        $roster_html = '';
        if (!empty($players)) {
            $roster_rows = '';
            foreach ($players as $idx => $p) {
                $p_name  = !empty($p['name']) ? esc_html($p['name']) : __('Golfer TBD', 'shotgun-golf-pro');
                $p_shirt = !empty($p['shirt']) ? esc_html($p['shirt']) : "Men's L";
                $p_notes = !empty($p['notes']) ? esc_html($p['notes']) : '&mdash;';
                $roster_rows .= "
                <tr>
                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>#" . ($idx + 1) . " <strong>{$p_name}</strong></td>
                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>{$p_shirt}</td>
                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#64748b;'>{$p_notes}</td>
                </tr>";
            }
            $roster_html = "
            <div style='margin:20px 0;'>
                <h4 style='margin:0 0 8px; font-size:14px; color:{$primary}; font-weight:700; text-transform:uppercase;'>
                    " . __('Team Roster on File', 'shotgun-golf-pro') . "
                </h4>
                <table style='width:100%; border-collapse:collapse; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; overflow:hidden;'>
                    <thead>
                        <tr style='background:#f8fafc; border-bottom:1px solid #e2e8f0;'>
                            <th style='padding:8px 10px; font-size:11px; text-align:left; color:#64748b; text-transform:uppercase;'>Golfer</th>
                            <th style='padding:8px 10px; font-size:11px; text-align:left; color:#64748b; text-transform:uppercase;'>Polo Size</th>
                            <th style='padding:8px 10px; font-size:11px; text-align:left; color:#64748b; text-transform:uppercase;'>Dietary / Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        {$roster_rows}
                    </tbody>
                </table>
            </div>";
        }

        // Magic link CTA
        $magic_link_html = '';
        if (!empty($magic_link)) {
            $magic_link_html = "
            <div style='background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:20px; margin:24px 0; text-align:center;'>
                <h3 style='margin:0 0 6px; color:{$primary}; font-size:16px; font-weight:700;'>
                    " . __('Manage Your Foursome &amp; Access Mobile FastPass', 'shotgun-golf-pro') . "
                </h3>
                <p style='margin:0 0 14px; font-size:13px; color:#374151; line-height:1.5;'>
                    " . __('Finalizing player names, handicaps, or polo shirt sizes? Click below to open your private Captain Portal anytime without a password:', 'shotgun-golf-pro') . "
                </p>
                <div>
                    <a href='{$magic_link}' style='display:inline-block; background:{$primary}; color:#ffffff; text-decoration:none; padding:12px 26px; font-weight:700; border-radius:8px; font-size:14px; border:2px solid {$accent}; box-shadow:0 3px 6px rgba(0,0,0,0.12);'>
                        " . __('Open Captain Portal &amp; View FastPass &rarr;', 'shotgun-golf-pro') . "
                    </a>
                </div>
            </div>";
        }

        // Admin notes callout if provided
        $notes_html = '';
        if (!empty($admin_notes)) {
            $notes_html = "
            <div style='background:#eff6ff; border:1px solid #bfdbfe; border-radius:6px; padding:12px 14px; margin:16px 0; font-size:13px; color:#1e40af;'>
                <strong>" . __('Tournament Committee Note:', 'shotgun-golf-pro') . "</strong> " . esc_html($admin_notes) . "
            </div>";
        }

        $subject = sprintf(
            /* translators: %s: event title */
            esc_html__('Official 501(c)(3) Tax Receipt & Payment Confirmed: %s', 'shotgun-golf-pro'),
            $event_title
        );
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $calendar_html = class_exists('WP_Charity_Golf_Calendar')
            ? WP_Charity_Golf_Calendar::render_email_calendar_block($event_id, $reg_id, $primary, $accent)
            : '';

        $greeting_msg = sprintf(
            /* translators: %s: recipient name */
            esc_html__('Dear %s,', 'shotgun-golf-pro'),
            esc_html($name)
        );
        $cleared_msg = sprintf(
            /* translators: %s: event title */
            esc_html__('We have successfully received and cleared your check payment for the <strong>%s</strong>. Your registration is confirmed in full.', 'shotgun-golf-pro'),
            esc_html($event_title)
        );

        // Build Email Body
        $body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='utf-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>{$subject}</title>
        </head>
        <body style='margin:0; padding:20px; background-color:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif;'>
            <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                <tr>
                    <td align='center'>
                        <table width='100%' style='max-width:640px; background-color:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 4px 16px rgba(0,0,0,0.06); border:1px solid #e2e8f0;' border='0' cellspacing='0' cellpadding='0'>
                            
                            <!-- Header Bar -->
                            <tr>
                                <td style='background-color:{$primary}; padding:32px 28px; text-align:center; border-bottom:4px solid {$accent};'>
                                    <div style='color:{$accent}; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                        " . esc_html(get_bloginfo('name')) . "
                                    </div>
                                    <h1 style='color:#ffffff; margin:0 0 10px; font-size:24px; font-weight:800; line-height:1.25;'>
                                        " . esc_html($event_title) . "
                                    </h1>
                                    <div style='color:#e2e8f0; font-size:14px;'>
                                        {$date_formatted} &bull; " . esc_html($course) . "
                                    </div>
                                </td>
                            </tr>

                            <!-- Body Content -->
                            <tr>
                                <td style='padding:28px;'>
                                    
                                    <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                                        <div>
                                            <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700;'>" . __('Official Payment Receipt', 'shotgun-golf-pro') . "</div>
                                            <div style='font-size:18px; font-weight:800; color:#0f172a;'>Order #{$reg_id}</div>
                                        </div>
                                        <div>
                                            <span style='background:#dcfce7; color:#166534; font-weight:800; padding:6px 14px; border-radius:20px; font-size:12px; border:1px solid #86efac; text-transform:uppercase; display:inline-block;'>
                                                ✓ " . __('Payment Cleared &bull; Paid in Full', 'shotgun-golf-pro') . "
                                            </span>
                                        </div>
                                    </div>

                                    <p style='font-size:15px; color:#334155; line-height:1.5; margin:0 0 12px;'>
                                        {$greeting_msg}
                                    </p>
                                    <p style='font-size:15px; color:#334155; line-height:1.5; margin:0 0 20px;'>
                                        {$cleared_msg}
                                    </p>

                                    <!-- Payment Clearance Details Box -->
                                    <div style='background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 18px; margin:20px 0;'>
                                        <div style='font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>
                                            " . __('Payment Clearance Details', 'shotgun-golf-pro') . "
                                        </div>
                                        <table style='width:100%; border-collapse:collapse; font-size:13px;'>
                                            <tr>
                                                <td style='padding:4px 0; color:#64748b; width:40%;'><strong>" . __('Total Amount Received:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:4px 0; color:#0f172a; font-weight:700; font-size:15px;'>$" . number_format($amount, 2) . " USD</td>
                                            </tr>
                                            <tr>
                                                <td style='padding:4px 0; color:#64748b;'><strong>" . __('Payment Method:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:4px 0; color:#0f172a;'>" . __('Physical Check / Remittance', 'shotgun-golf-pro') . "</td>
                                            </tr>
                                            <tr>
                                                <td style='padding:4px 0; color:#64748b;'><strong>" . __('Check # / Reference:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:4px 0; color:#0f172a; font-weight:600;'><code>{$check_display}</code></td>
                                            </tr>
                                            <tr>
                                                <td style='padding:4px 0; color:#64748b;'><strong>" . __('Date Recorded:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:4px 0; color:#0f172a;'>{$formatted_received}</td>
                                            </tr>
                                        </table>
                                    </div>

                                    {$notes_html}

                                    <!-- Itemized Table -->
                                    <div style='margin:20px 0;'>
                                        <table style='width:100%; border-collapse:collapse; background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden;'>
                                            <thead>
                                                <tr style='background:#f1f5f9;'>
                                                    <th style='padding:10px 12px; font-size:12px; text-align:left; color:#64748b; text-transform:uppercase;'>" . __('Package / Tier Details', 'shotgun-golf-pro') . "</th>
                                                    <th style='padding:10px 12px; font-size:12px; text-align:right; color:#64748b; text-transform:uppercase;'>" . __('Amount', 'shotgun-golf-pro') . "</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {$items_html}
                                            </tbody>
                                            <tfoot>
                                                <tr style='background:#f8fafc;'>
                                                    <td style='padding:12px; font-size:14px; font-weight:800; color:{$primary}; border-top:2px solid #cbd5e1;'>" . __('Total Paid in Full', 'shotgun-golf-pro') . "</td>
                                                    <td style='padding:12px; font-size:16px; font-weight:800; text-align:right; color:{$primary}; border-top:2px solid #cbd5e1;'>$" . number_format($amount, 2) . "</td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>

                                    {$perks_html}

                                    <!-- Official 501(c)(3) Quid Pro Quo Tax Substantiation Box -->
                                    <div style='background:#fdfcf7; border:2px dashed #d4c5a9; padding:20px; border-radius:8px; margin:24px 0; font-size:13px; color:#44403c;'>
                                        <div style='border-bottom:1px solid #e7e2d4; padding-bottom:8px; margin-bottom:12px;'>
                                            <h4 style='margin:0; color:{$primary}; font-size:15px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px;'>
                                                " . __('Official 501(c)(3) Charitable Tax Substantiation', 'shotgun-golf-pro') . "
                                            </h4>
                                        </div>
                                        <p style='margin:0 0 10px;'><strong>{$org_name}</strong>{$ein_str}</p>
                                        <div style='margin:12px 0; font-size:13px;'>
                                            <p style='margin:4px 0;'><strong>" . __('Total Amount Received:', 'shotgun-golf-pro') . "</strong> \${$total_paid}</p>
                                            <p style='margin:4px 0;'><strong>" . __('Fair Market Value of Goods/Meals Provided:', 'shotgun-golf-pro') . "</strong> \${$total_fmv}</p>
                                            <p style='margin:8px 0; font-size:14px;'><strong>" . __('Eligible Charitable Tax Deduction:', 'shotgun-golf-pro') . "</strong> <span style='background:#dcfce7; color:#166534; font-weight:800; padding:3px 10px; border-radius:4px;'>\${$tax_deduct}</span></p>
                                        </div>
                                        <p style='margin:10px 0 0; font-size:11px; color:#78716c; line-height:1.4;'>
                                            " . __('In accordance with IRS Section 170(f)(8), no goods or services were provided in exchange for this contribution other than the recreational greens privileges and tournament luncheon described above. Please retain this official receipt for your CPA and tax archives.', 'shotgun-golf-pro') . "
                                        </p>
                                    </div>

                                    {$magic_link_html}
                                    {$roster_html}

                                    <!-- Event Schedule & Location Card -->
                                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:24px 0;'>
                                        <h4 style='margin:0 0 8px; font-size:14px; color:{$primary}; font-weight:700;'>" . __('Tournament Venue & Location', 'shotgun-golf-pro') . "</h4>
                                        <p style='margin:0 0 4px; font-size:14px; color:#1e293b; font-weight:600;'>" . esc_html($course) . "</p>
                                        <p style='margin:0; font-size:13px; color:#64748b;'>" . esc_html($address) . "</p>
                                    </div>

                                    {$calendar_html}

                                    <p style='font-size:13px; color:#64748b; line-height:1.5; margin:24px 0 0;'>
                                        " . __('If you have questions regarding your check payment, sponsorship display, or player changes, simply reply directly to this email.', 'shotgun-golf-pro') . "
                                    </p>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style='background:#f1f5f9; padding:20px 28px; text-align:center; font-size:12px; color:#64748b; border-top:1px solid #e2e8f0;'>
                                    <p style='margin:0 0 4px;'><strong>" . esc_html(get_bloginfo('name')) . "</strong></p>
                                    <p style='margin:0;'>" . __('Automated tournament confirmation dispatched by Shotgun Pro for WordPress.', 'shotgun-golf-pro') . "</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        $attachments = [];
        if (class_exists('WP_Charity_Golf_Calendar')) {
            $ics_file = WP_Charity_Golf_Calendar::get_ics_file_path($event_id, $reg_id);
            if (!empty($ics_file) && file_exists($ics_file)) {
                $attachments[] = $ics_file;
            }
        }

        $sent = wp_mail($email, $subject, $body, $headers, $attachments);

        if ($sent) {
            update_post_meta($reg_id, '_golf_receipt_sent_at', current_time('mysql'));
            update_post_meta($reg_id, '_golf_receipt_sent_to', $email);
        }

        return [
            'success'      => (bool) $sent,
            'recipient'    => $email,
            'amount_fmt'   => number_format($amount, 2),
            'check_number' => $check_number,
            'sent_at'      => current_time('mysql'),
            'message'      => $sent 
                ? sprintf(
                    /* translators: %s: recipient email address */
                    esc_html__('Official 501(c)(3) tax receipt dispatched to %s', 'shotgun-golf-pro'),
                    $email
                )
                : esc_html__('Failed to send email via wp_mail.', 'shotgun-golf-pro')
        ];
    }

    /**
     * REST Handler: Process Public Waitlist Submission
     */
    public static function handle_waitlist_submission(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_params();
        }

        if (self::is_honeypot_triggered($params)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Verification check failed.', 'shotgun-golf-pro'),
            ], 400);
        }

        $rate_limit = self::check_rate_limit('waitlist_submission', 5, 600);
        if ($rate_limit !== null) {
            return $rate_limit;
        }

        $event_id     = absint($params['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id());
        $name         = sanitize_text_field($params['name'] ?? '');
        $email        = sanitize_email($params['email'] ?? '');
        $phone        = sanitize_text_field($params['phone'] ?? '');
        $company      = sanitize_text_field($params['company'] ?? '');
        $package_id   = sanitize_text_field($params['package_id'] ?? 'individual');
        $player_count = max(1, absint($params['player_count'] ?? 1));
        $notes        = sanitize_textarea_field($params['notes'] ?? '');

        if (empty($name) || empty($email) || !is_email($email)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Please provide a valid full name and email address.', 'shotgun-golf-pro'),
            ], 400);
        }

        $packages = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $pkg_name = isset($packages[$package_id]['name']) ? $packages[$package_id]['name'] : ucfirst($package_id);

        $token = bin2hex(random_bytes(16));

        $reg_id = wp_insert_post([
            'post_type'   => 'golf_registration',
            'post_status' => 'publish',
            'post_title'  => sprintf(
                /* translators: 1: registrant name, 2: package name, 3: player count, 4: plural 's' or empty */
                esc_html__('Waitlist: %1$s - %2$s (%3$d Golfer%4$s)', 'shotgun-golf-pro'),
                $name,
                $pkg_name,
                (int) $player_count,
                $player_count > 1 ? 's' : ''
            ),
        ]);

        if (is_wp_error($reg_id) || !$reg_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Could not record waitlist entry. Please try again.', 'shotgun-golf-pro'),
            ], 500);
        }

        update_post_meta($reg_id, '_golf_event_id', $event_id);
        update_post_meta($reg_id, '_golf_package_id', $package_id);
        update_post_meta($reg_id, '_golf_purchaser_name', $name);
        update_post_meta($reg_id, '_golf_purchaser_email', $email);
        update_post_meta($reg_id, '_golf_purchaser_phone', $phone);
        update_post_meta($reg_id, '_golf_purchaser_company', $company);
        update_post_meta($reg_id, '_golf_player_slots', $player_count);
        update_post_meta($reg_id, '_golf_is_waitlist', 1);
        update_post_meta($reg_id, '_golf_payment_status', 'waitlist');
        update_post_meta($reg_id, '_golf_waitlist_status', 'standby');
        update_post_meta($reg_id, '_golf_waitlist_token', $token);
        update_post_meta($reg_id, '_golf_waitlist_notes', $notes);
        update_post_meta($reg_id, '_golf_waitlist_timestamp', current_time('timestamp'));

        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        // Send confirmation email to applicant & admin
        self::send_waitlist_confirmation_email($reg_id, $event_id, $name, $email, $pkg_name, $player_count, $phone, $company, $notes);

        return new WP_REST_Response([
            'success'     => true,
            'message'     => __('You have been placed on the official standby waitlist! We will notify you immediately if a spot opens up.', 'shotgun-golf-pro'),
            'waitlist_id' => $reg_id,
        ], 200);
    }

    /**
     * Send waitlist confirmation email
     */
    private static function send_waitlist_confirmation_email(
        int $reg_id,
        int $event_id,
        string $name,
        string $email,
        string $pkg_name,
        int $player_count,
        string $phone = '',
        string $company = '',
        string $notes = ''
    ): void {
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $primary     = get_post_meta($event_id, '_golf_primary_color', true) ?: '#123e25';
        $accent      = get_post_meta($event_id, '_golf_accent_color', true) ?: '#c99738';
        $course      = get_post_meta($event_id, '_golf_course_name', true) ?: '';
        $date        = get_post_meta($event_id, '_golf_event_date', true);
        $date_str    = $date ? gmdate('l, F j, Y', strtotime($date)) : '';

        $subject = sprintf(
            /* translators: %s: event title */
            esc_html__('Official Standby Waitlist Confirmation: %s', 'shotgun-golf-pro'),
            $event_title
        );
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        ];

        $body = "
        <!DOCTYPE html>
        <html>
        <head><meta charset='utf-8'></head>
        <body style='margin:0; padding:24px 12px; background:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif;'>
            <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                <tr>
                    <td align='center'>
                        <table width='100%' style='max-width:600px; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(0,0,0,0.06);'>
                            <tr>
                                <td style='background:{$primary}; padding:30px 24px; text-align:center; border-bottom:4px solid {$accent};'>
                                    <div style='color:{$accent}; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                        " . esc_html(get_bloginfo('name')) . "
                                    </div>
                                    <h1 style='color:#ffffff; margin:0 0 8px; font-size:22px; font-weight:800;'>
                                        " . esc_html($event_title) . "
                                    </h1>
                                    <div style='color:#e2e8f0; font-size:13px;'>
                                        " . esc_html($date_str . ($course ? ' &bull; ' . $course : '')) . "
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td style='padding:28px;'>
                                    <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>
                                        <div style='font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase;'>Waitlist Priority #{$reg_id}</div>
                                        <span style='background:#fef3c7; color:#92400e; font-weight:700; padding:3px 10px; border-radius:12px; font-size:11px; text-transform:uppercase; border:1px solid #fde68a;'>Standby Registered</span>
                                    </div>
                                    <p style='font-size:15px; color:#334155; margin:0 0 14px;'>Dear <strong>" . esc_html($name) . "</strong>,</p>
                                    <p style='font-size:15px; color:#334155; line-height:1.5; margin:0 0 18px;'>
                                        Thank you for requesting to join the <strong>" . esc_html($event_title) . "</strong>! The player field is currently at maximum capacity, but we have placed your reservation on our <strong>Official Standby Priority Queue</strong>.
                                    </p>
                                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:20px 0;'>
                                        <div style='font-size:12px; color:#64748b; text-transform:uppercase; font-weight:600; margin-bottom:4px;'>Requested Tier:</div>
                                        <div style='font-size:16px; color:#0f172a; font-weight:700;'>" . esc_html($pkg_name) . " (" . intval($player_count) . " Golfer" . ($player_count > 1 ? 's' : '') . ")</div>
                                    </div>
                                    <div style='background:#f0fdf4; border:1px solid #86efac; border-radius:8px; padding:16px; margin:20px 0;'>
                                        <h4 style='margin:0 0 6px; color:#166534; font-size:14px; font-weight:700;'>How Standby Spot Releases Work:</h4>
                                        <p style='margin:0; font-size:13px; color:#374151; line-height:1.5;'>
                                            If a registered foursome cancels, reschedules, or an open spot becomes available, our committee will immediately email you a private, time-locked link allowing you to complete your checkout and claim your spot.
                                        </p>
                                    </div>
                                    <p style='font-size:13px; color:#64748b; margin:20px 0 0;'>
                                        If you have any questions or wish to update your player count, simply reply directly to this email.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        wp_mail($email, $subject, $body, $headers);

        // Notify committee & organizers of waitlist standby entry
        self::send_organizer_waitlist_alert(
            $reg_id,
            $event_id,
            $name,
            $email,
            $phone,
            $company,
            $pkg_name,
            $player_count,
            $notes
        );
    }

    /**
     * Dispatch luxury branded email alerts to tournament committee members upon registration.
     */
    private static function send_organizer_registration_alert(
        int $reg_id,
        int $event_id,
        array $package,
        string $name,
        string $email,
        float $amount,
        array $players,
        string $payment_method = 'stripe',
        string $payment_status = 'paid',
        bool $has_upsell = false,
        string $magic_link = ''
    ): void {
        $settings = get_option('shotgun_pro_golf_settings', []);

        $is_sponsor = !empty($package['is_sponsor']) || get_post_meta($reg_id, '_golf_is_sponsor', true);

        // Check granular trigger toggles
        if ($is_sponsor) {
            $notify_sponsor = !isset($settings['notify_on_sponsorship']) || !empty($settings['notify_on_sponsorship']);
            if (!$notify_sponsor) {
                return;
            }
        } else {
            $notify_player = !isset($settings['notify_on_player_registration']) || !empty($settings['notify_on_player_registration']);
            if (!$notify_player) {
                return;
            }
        }

        $recipients = WP_Charity_Golf_CPT::get_organizer_notification_emails($event_id);
        if (empty($recipients)) {
            return;
        }

        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $event_date  = get_post_meta($event_id, '_golf_event_date', true);
        $date_str    = $event_date ? gmdate('l, F j, Y', strtotime($event_date)) : '';
        $course      = get_post_meta($event_id, '_golf_course_name', true);
        $colors      = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary     = esc_attr($colors['primary'] ?? '#123e25');
        $accent      = esc_attr($colors['accent'] ?? '#c99738');

        $phone        = get_post_meta($reg_id, '_golf_purchaser_phone', true);
        $company      = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $display_name = $company ? ($company . ' (' . $name . ')') : $name;

        // Check if high-resolution vector/sponsor logo was uploaded
        $logo_id = absint(get_post_meta($reg_id, '_golf_logo_attachment_id', true));
        if (!$logo_id && $is_sponsor) {
            // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            $sponsors = get_posts([
                'post_type'      => 'golf_sponsor',
                'meta_key'       => '_golf_registration_id',
                'meta_value'     => $reg_id,
                'posts_per_page' => 1,
            ]);
            // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            if (!empty($sponsors)) {
                $logo_id = get_post_thumbnail_id($sponsors[0]->ID);
            }
        }

        $logo_html = '';
        if ($logo_id) {
            $logo_url   = wp_get_attachment_url($logo_id);
            $logo_thumb = wp_get_attachment_image_url($logo_id, 'medium') ?: $logo_url;
            $logo_html  = "
            <div style='background:#f8fafc; border:1.5px dashed #cbd5e1; border-radius:10px; padding:18px; margin:22px 0; text-align:center;'>
                <div style='font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>
                    " . __('Official Sponsor Logo Asset Attached', 'shotgun-golf-pro') . "
                </div>
                <div style='margin-bottom:12px;'>
                    <img src='" . esc_url($logo_thumb) . "' alt='Sponsor Logo' style='max-height:85px; max-width:260px; object-fit:contain; border-radius:6px; background:#ffffff; padding:6px; box-shadow:0 1px 3px rgba(0,0,0,0.08);'>
                </div>
                <div>
                    <a href='" . esc_url($logo_url) . "' target='_blank' style='display:inline-block; background:#0f172a; color:#ffffff; font-size:12px; font-weight:700; text-decoration:none; padding:9px 18px; border-radius:6px; box-shadow:0 2px 4px rgba(0,0,0,0.1);'>
                        " . __('Download High-Res Logo Asset &rarr;', 'shotgun-golf-pro') . "
                    </a>
                </div>
                <div style='font-size:11px; color:#64748b; margin-top:8px;'>
                    " . __('Direct asset link ready for tournament signage printers, banners, and digital clubhouse leaderboards.', 'shotgun-golf-pro') . "
                </div>
            </div>";
        }

        // Status badge & payment guidance
        if ($payment_status === 'pending_check') {
            $status_badge = "<span style='background:#fef3c7; color:#92400e; font-weight:700; padding:4px 12px; border-radius:14px; font-size:11px; border:1px solid #fde68a; text-transform:uppercase;'>" . __('Action Required: Check Payment Due', 'shotgun-golf-pro') . "</span>";
            $status_notice = "
            <div style='background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:12px 16px; margin:18px 0; font-size:13px; color:#92400e; line-height:1.4;'>
                <strong>" . __('Offline Payment Pending:', 'shotgun-golf-pro') . "</strong> " . __('This registrant reserved with Pay by Check. Verify physical check receipt or check-in morning collection before marking as Paid.', 'shotgun-golf-pro') . "
            </div>";
        } else {
            $status_badge = "<span style='background:#dcfce7; color:#166534; font-weight:700; padding:4px 12px; border-radius:14px; font-size:11px; border:1px solid #86efac; text-transform:uppercase;'>" . sprintf(
                /* translators: %s: payment method */
                esc_html__('Paid in Full &bull; %s', 'shotgun-golf-pro'),
                strtoupper($payment_method)
            ) . "</span>";
            $status_notice = '';
        }

        // Golfer list preview (if players exist)
        $roster_preview = '';
        if (!empty($players) && is_array($players)) {
            $player_items = '';
            foreach ($players as $idx => $p) {
                $p_name  = !empty($p['name']) ? esc_html($p['name']) : __('Golfer TBD', 'shotgun-golf-pro');
                $p_shirt = !empty($p['shirt']) ? esc_html($p['shirt']) : "Men's L";
                $p_diet  = !empty($p['dietary']) && $p['dietary'] !== 'standard' ? ' &bull; ' . esc_html(ucfirst(str_replace('_', ' ', $p['dietary']))) : '';
                $player_items .= "<li style='margin:4px 0; font-size:13px; color:#334155;'><strong>Player " . ($idx + 1) . ":</strong> {$p_name} <span style='color:#64748b;'>({$p_shirt}{$p_diet})</span></li>";
            }
            $roster_preview = "
            <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:14px 16px; margin:18px 0;'>
                <div style='font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px;'>
                    " . __('Registered Golfer Roster', 'shotgun-golf-pro') . "
                </div>
                <ul style='margin:0; padding-left:18px;'>
                    {$player_items}
                </ul>
            </div>";
        }

        $kiosk_url     = admin_url('admin.php?page=golf-roster-checkin');
        $reg_admin_url = admin_url('post.php?post=' . $reg_id . '&action=edit');
        $type_badge    = $is_sponsor ? __('Corporate Sponsor', 'shotgun-golf-pro') : __('Player / Team Foursome', 'shotgun-golf-pro');

        $subject = $is_sponsor
            ? sprintf('[New Sponsor] %s - %s ($%s)', ($company ?: $name), $package['name'], number_format($amount, 2))
            : sprintf('[New Registration] %s - %s ($%s)', $name, $package['name'], number_format($amount, 2));

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        ];

        $body = "
        <!DOCTYPE html>
        <html>
        <head><meta charset='utf-8'></head>
        <body style='margin:0; padding:24px 12px; background:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif;'>
            <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                <tr>
                    <td align='center'>
                        <table width='100%' style='max-width:620px; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(0,0,0,0.06);'>
                            
                            <!-- Header -->
                            <tr>
                                <td style='background:{$primary}; padding:28px 24px; text-align:center; border-bottom:4px solid {$accent};'>
                                    <div style='color:{$accent}; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                        " . esc_html(get_bloginfo('name')) . " &bull; " . __('Committee Alert', 'shotgun-golf-pro') . "
                                    </div>
                                    <h1 style='color:#ffffff; margin:0 0 6px; font-size:22px; font-weight:800;'>
                                        " . esc_html($event_title) . "
                                    </h1>
                                    <div style='color:#e2e8f0; font-size:13px;'>
                                        " . esc_html($date_str . ($course ? ' &bull; ' . $course : '')) . "
                                    </div>
                                </td>
                            </tr>

                            <!-- Body Content -->
                            <tr>
                                <td style='padding:28px;'>
                                    <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>
                                        <div style='font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase;'>Registration #{$reg_id} &bull; {$type_badge}</div>
                                        <div>{$status_badge}</div>
                                    </div>

                                    <h2 style='font-size:18px; color:#0f172a; margin:0 0 16px; font-weight:700;'>
                                        " . sprintf(
                                            /* translators: %s: registration or sponsorship type */
                                            esc_html__('New %s Recorded', 'shotgun-golf-pro'),
                                            $type_badge
                                        ) . "
                                    </h2>

                                    <!-- Key Details Grid -->
                                    <table width='100%' style='border-collapse:collapse; margin-bottom:16px;'>
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; width:35%; border-bottom:1px solid #f1f5f9;'><strong>" . __('Contact Name:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html($name) . "</td>
                                        </tr>
                                        " . ($company ? "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Company / Org:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html($company) . "</td>
                                        </tr>" : "") . "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Email Address:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='mailto:" . esc_attr($email) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html($email) . "</a></td>
                                        </tr>
                                        " . ($phone ? "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Phone Number:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='tel:" . esc_attr($phone) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html($phone) . "</a></td>
                                        </tr>" : "") . "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Package / Tier:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>" . esc_html($package['name']) . "</td>
                                        </tr>
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Total Amount:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:16px; color:#15803d; font-weight:800; border-bottom:1px solid #f1f5f9;'>$" . number_format($amount, 2) . "</td>
                                        </tr>
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Super Ticket Upsell:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:13px; color:#0f172a; border-bottom:1px solid #f1f5f9;'>" . ($has_upsell ? '<span style="color:#15803d; font-weight:700;">' . __('Yes (Mulligans &amp; Raffles Added)', 'shotgun-golf-pro') . '</span>' : __('None', 'shotgun-golf-pro')) . "</td>
                                        </tr>
                                    </table>

                                    {$status_notice}
                                    {$logo_html}
                                    {$roster_preview}

                                    <!-- Committee Action CTAs -->
                                    <div style='margin-top:24px; padding-top:20px; border-top:1px solid #e2e8f0; text-align:center;'>
                                        <a href='{$kiosk_url}' style='display:inline-block; background:{$primary}; color:#ffffff; font-size:13px; font-weight:700; text-decoration:none; padding:10px 20px; border-radius:6px; margin:4px; border:1px solid {$accent};'>
                                            " . __('Open Tournament Roster Desk &rarr;', 'shotgun-golf-pro') . "
                                        </a>
                                        " . (!empty($magic_link) ? "
                                        <a href='{$magic_link}' style='display:inline-block; background:#f1f5f9; color:#0f172a; font-size:13px; font-weight:700; text-decoration:none; padding:10px 20px; border-radius:6px; margin:4px; border:1px solid #cbd5e1;'>
                                            " . __('View Captain Roster Portal &rarr;', 'shotgun-golf-pro') . "
                                        </a>" : "") . "
                                        <a href='{$reg_admin_url}' style='display:inline-block; background:#ffffff; color:#64748b; font-size:12px; font-weight:600; text-decoration:none; padding:10px 16px; border-radius:6px; margin:4px; border:1px solid #e2e8f0;'>
                                            " . __('Edit in WP Admin', 'shotgun-golf-pro') . "
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style='background:#f8fafc; padding:16px 24px; text-align:center; font-size:11px; color:#64748b; border-top:1px solid #e2e8f0;'>
                                    <p style='margin:0;'>" . sprintf(
                                        /* translators: %d: number of recipients */
                                        esc_html__('Dispatched to %d committee recipient(s) by Shotgun Pro for WordPress.', 'shotgun-golf-pro'),
                                        (int) count($recipients)
                                    ) . "</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        wp_mail($recipients, $subject, $body, $headers);
    }

    /**
     * Dispatch luxury branded email alerts to tournament committee members upon new standby waitlist entry.
     */
    private static function send_organizer_waitlist_alert(
        int $reg_id,
        int $event_id,
        string $name,
        string $email,
        string $phone,
        string $company,
        string $pkg_name,
        int $player_count,
        string $notes = ''
    ): void {
        $settings = get_option('shotgun_pro_golf_settings', []);

        $notify_waitlist = !isset($settings['notify_on_waitlist']) || !empty($settings['notify_on_waitlist']);
        if (!$notify_waitlist) {
            return;
        }

        $recipients = WP_Charity_Golf_CPT::get_organizer_notification_emails($event_id);
        if (empty($recipients)) {
            return;
        }

        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $colors      = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary     = esc_attr($colors['primary'] ?? '#123e25');
        $accent      = esc_attr($colors['accent'] ?? '#c99738');

        $waitlist_admin_url = admin_url('admin.php?page=golf-roster-checkin&tab=waitlist');

        $subject = sprintf('[New Waitlist Request] %s - %s (%d Golfer%s)', $name, $pkg_name, $player_count, $player_count > 1 ? 's' : '');

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        ];

        $body = "
        <!DOCTYPE html>
        <html>
        <head><meta charset='utf-8'></head>
        <body style='margin:0; padding:24px 12px; background:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif;'>
            <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                <tr>
                    <td align='center'>
                        <table width='100%' style='max-width:620px; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(0,0,0,0.06);'>
                            
                            <!-- Header -->
                            <tr>
                                <td style='background:{$primary}; padding:28px 24px; text-align:center; border-bottom:4px solid {$accent};'>
                                    <div style='color:{$accent}; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                        " . esc_html(get_bloginfo('name')) . " &bull; " . __('Committee Alert', 'shotgun-golf-pro') . "
                                    </div>
                                    <h1 style='color:#ffffff; margin:0 0 6px; font-size:22px; font-weight:800;'>
                                        " . esc_html($event_title) . "
                                    </h1>
                                    <div style='color:#e2e8f0; font-size:13px;'>
                                        " . __('New Standby Priority Queue Submission', 'shotgun-golf-pro') . "
                                    </div>
                                </td>
                            </tr>

                            <!-- Body Content -->
                            <tr>
                                <td style='padding:28px;'>
                                    <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>
                                        <div style='font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase;'>Waitlist Priority #{$reg_id}</div>
                                        <span style='background:#fef3c7; color:#92400e; font-weight:700; padding:4px 12px; border-radius:14px; font-size:11px; border:1px solid #fde68a; text-transform:uppercase;'>Standby Waiting</span>
                                    </div>

                                    <h2 style='font-size:18px; color:#0f172a; margin:0 0 16px; font-weight:700;'>
                                        " . __('New Golfer / Team Standby Request', 'shotgun-golf-pro') . "
                                    </h2>

                                    <!-- Key Details Grid -->
                                    <table width='100%' style='border-collapse:collapse; margin-bottom:16px;'>
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; width:35%; border-bottom:1px solid #f1f5f9;'><strong>" . __('Applicant Name:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html($name) . "</td>
                                        </tr>
                                        " . ($company ? "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Company / Org:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html($company) . "</td>
                                        </tr>" : "") . "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Email Address:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='mailto:" . esc_attr($email) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html($email) . "</a></td>
                                        </tr>
                                        " . ($phone ? "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Phone Number:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='tel:" . esc_attr($phone) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html($phone) . "</a></td>
                                        </tr>" : "") . "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Requested Package:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>" . esc_html($pkg_name) . "</td>
                                        </tr>
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Player Spots:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>" . sprintf(
                                                /* translators: 1: player count, 2: plural suffix 's' or empty */
                                                esc_html__('%1$d Golfer%2$s', 'shotgun-golf-pro'),
                                                (int) $player_count,
                                                $player_count > 1 ? 's' : ''
                                            ) . "</td>
                                        </tr>
                                        " . ($notes ? "
                                        <tr>
                                            <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Notes / Comments:', 'shotgun-golf-pro') . "</strong></td>
                                            <td style='padding:8px 0; font-size:13px; color:#334155; line-height:1.4; border-bottom:1px solid #f1f5f9;'>" . esc_html($notes) . "</td>
                                        </tr>" : "") . "
                                    </table>

                                    <!-- Committee Action CTAs -->
                                    <div style='margin-top:24px; padding-top:20px; border-top:1px solid #e2e8f0; text-align:center;'>
                                        <a href='{$waitlist_admin_url}' style='display:inline-block; background:{$primary}; color:#ffffff; font-size:13px; font-weight:700; text-decoration:none; padding:11px 24px; border-radius:6px; border:1px solid {$accent}; box-shadow:0 2px 4px rgba(0,0,0,0.1);'>
                                            " . __('Review Waitlist Queue &amp; Release Spots &rarr;', 'shotgun-golf-pro') . "
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style='background:#f8fafc; padding:16px 24px; text-align:center; font-size:11px; color:#64748b; border-top:1px solid #e2e8f0;'>
                                    <p style='margin:0;'>" . sprintf(
                                        /* translators: %d: number of recipients */
                                        esc_html__('Dispatched to %d committee recipient(s) by Shotgun Pro for WordPress.', 'shotgun-golf-pro'),
                                        (int) count($recipients)
                                    ) . "</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        wp_mail($recipients, $subject, $body, $headers);
    }

    /**
     * Dispatch an urgent, luxury branded roster completion reminder to team captain.
     */
    public static function send_captain_roster_reminder(int $reg_id): bool {
        $reg = get_post($reg_id);
        if (!$reg || $reg->post_type !== 'golf_registration') {
            return false;
        }

        $purchaser_email = get_post_meta($reg_id, '_golf_purchaser_email', true);
        if (empty($purchaser_email) || !is_email($purchaser_email)) {
            return false;
        }

        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $event_date  = get_post_meta($event_id, '_golf_event_date', true);
        $date_str    = $event_date ? gmdate('l, F j, Y', strtotime($event_date)) : '';
        $course      = get_post_meta($event_id, '_golf_course_name', true);
        $colors      = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary     = esc_attr($colors['primary'] ?? '#123e25');
        $accent      = esc_attr($colors['accent'] ?? '#c99738');

        $packages    = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $pkg_id      = get_post_meta($reg_id, '_golf_package_id', true);
        $package     = $packages[$pkg_id] ?? null;
        $max_players = !empty($package['players']) ? (int) $package['players'] : (int) get_post_meta($reg_id, '_golf_player_slots', true);
        if ($max_players <= 0) {
            return false;
        }

        $purchaser_name = get_post_meta($reg_id, '_golf_purchaser_name', true) ?: __('Team Captain', 'shotgun-golf-pro');
        $company        = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $roster_data    = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
        $team_name      = !empty($roster_data['team_name']) ? $roster_data['team_name'] : ($company ?: ($purchaser_name . ' Team'));
        $players        = $roster_data['players'] ?? [];

        // Determine filled vs missing
        $filled_players = [];
        if (is_array($players)) {
            foreach ($players as $p) {
                $name = trim($p['name'] ?? '');
                if (!empty($name) && strcasecmp($name, 'Golfer TBD') !== 0 && strcasecmp($name, 'TBD') !== 0 && strcasecmp($name, 'Player TBD') !== 0) {
                    $filled_players[] = $p;
                }
            }
        }

        $filled_count  = count($filled_players);
        $missing_count = max(0, $max_players - $filled_count);
        $magic_link    = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id);
        $deadline      = WP_Charity_Golf_CPT::get_roster_deadline($event_id);

        $subject = sprintf(
            /* translators: %s: event title */
            esc_html__('[Action Required] Complete Your Foursome Roster for %s', 'shotgun-golf-pro'),
            $event_title
        );
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        ];

        // Build roster slots preview list
        $roster_list_html = '';
        for ($i = 1; $i <= $max_players; $i++) {
            $p = $filled_players[$i - 1] ?? null;
            if ($p) {
                $p_name  = esc_html($p['name']);
                $p_shirt = esc_html($p['shirt'] ?? "Men's L");
                $roster_list_html .= "
                <li style='margin:6px 0; font-size:14px; color:#1e293b;'>
                    <span style='color:#15803d; font-weight:700;'>✓ Player {$i}:</span> <strong>{$p_name}</strong> <span style='color:#64748b; font-size:12px;'>({$p_shirt})</span>
                </li>";
            } else {
                $roster_list_html .= "
                <li style='margin:6px 0; font-size:14px; color:#b45309;'>
                    <span style='color:#d97706; font-weight:700;'>⏳ Player {$i}:</span> <em>" . __('Open Spot (Name &amp; Polo Size Needed)', 'shotgun-golf-pro') . "</em>
                </li>";
            }
        }

        $urgency_banner = "
        <div style='background:#fef3c7; border:1.5px solid #fde68a; border-radius:10px; padding:16px 20px; margin:22px 0;'>
            <div style='display:flex; align-items:center; gap:8px;'>
                <span style='font-size:18px;'>⏰</span>
                <div>
                    <div style='font-size:13px; font-weight:800; color:#92400e; text-transform:uppercase; letter-spacing:0.5px;'>
                        " . __('Roster Lock Deadline Notice', 'shotgun-golf-pro') . "
                    </div>
                    <div style='font-size:15px; font-weight:700; color:#78350f; margin-top:2px;'>
                        " . sprintf(
                            /* translators: %s: roster cut-off deadline */
                            esc_html__('Final Cut-Off: %s', 'shotgun-golf-pro'),
                            esc_html($deadline['formatted'])
                        ) . "
                    </div>
                </div>
            </div>
            <p style='margin:8px 0 0; font-size:12px; color:#92400e; line-height:1.4;'>
                " . sprintf(
                    /* translators: %d: hours remaining until freeze */
                    esc_html__('Rosters will freeze %d hours before tournament morning to finalize custom apparel orders, printed cart tags, and luncheon catering.', 'shotgun-golf-pro'),
                    (int) ($deadline['hours_remaining'] > 0 ? $deadline['hours_remaining'] : 72)
                ) . "
            </p>
        </div>";

        $body = "
        <!DOCTYPE html>
        <html>
        <head><meta charset='utf-8'></head>
        <body style='margin:0; padding:24px 12px; background:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif;'>
            <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                <tr>
                    <td align='center'>
                        <table width='100%' style='max-width:620px; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(0,0,0,0.06);'>
                            
                            <!-- Header -->
                            <tr>
                                <td style='background:{$primary}; padding:28px 24px; text-align:center; border-bottom:4px solid {$accent};'>
                                    <div style='color:{$accent}; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                        " . esc_html(get_bloginfo('name')) . "
                                    </div>
                                    <h1 style='color:#ffffff; margin:0 0 6px; font-size:22px; font-weight:800;'>
                                        " . esc_html($event_title) . "
                                    </h1>
                                    <div style='color:#e2e8f0; font-size:13px;'>
                                        " . esc_html($date_str . ($course ? ' &bull; ' . $course : '')) . "
                                    </div>
                                </td>
                            </tr>

                            <!-- Content -->
                            <tr>
                                <td style='padding:28px;'>
                                    <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>
                                        <div style='font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase;'>Registration #{$reg_id} &bull; " . esc_html($package['name'] ?? 'Foursome') . "</div>
                                        <span style='background:#fef3c7; color:#92400e; font-weight:700; padding:3px 10px; border-radius:12px; font-size:11px; text-transform:uppercase; border:1px solid #fde68a;'>{$missing_count} Open Spot" . ($missing_count > 1 ? 's' : '') . "</span>
                                    </div>

                                    <h2 style='font-size:18px; color:#0f172a; margin:0 0 14px; font-weight:700;'>
                                        " . sprintf(
                                            /* translators: %s: team captain name */
                                            esc_html__('Hi %s, your team roster is still missing player details!', 'shotgun-golf-pro'),
                                            esc_html($purchaser_name)
                                        ) . "
                                    </h2>
                                    <p style='font-size:14px; color:#334155; line-height:1.5; margin:0 0 16px;'>
                                        " . sprintf(
                                            /* translators: 1: team name, 2: filled player slots count, 3: total player slots */
                                            esc_html__('Thank you for registering <strong>%1$s</strong> for the upcoming tournament! We are getting ready for tee-off and currently show <strong>%2$d of %3$d player slots</strong> assigned on your team roster.', 'shotgun-golf-pro'),
                                            esc_html($team_name),
                                            (int) $filled_count,
                                            (int) $max_players
                                        ) . "
                                    </p>

                                    {$urgency_banner}

                                    <!-- Current Roster Breakdown -->
                                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; margin:20px 0;'>
                                        <div style='font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>
                                            " . __('Current Team Roster Status:', 'shotgun-golf-pro') . "
                                        </div>
                                        <ul style='margin:0; padding-left:18px; list-style:none;'>
                                            {$roster_list_html}
                                        </ul>
                                    </div>

                                    <!-- Why Timely Submission Matters -->
                                    <div style='background:#f0fdf4; border:1px solid #86efac; border-radius:8px; padding:14px 18px; margin:20px 0;'>
                                        <h4 style='margin:0 0 6px; color:#166534; font-size:13px; font-weight:700;'>
                                            " . __('Why We Need Player Details Now:', 'shotgun-golf-pro') . "
                                        </h4>
                                        <p style='margin:0; font-size:12px; color:#374151; line-height:1.5;'>
                                            " . __('Our volunteer committee is currently packing tournament gift bags (to ensure correct polo shirt sizes), printing custom golf cart scorecards, and submitting final dietary numbers to the banquet caterer.', 'shotgun-golf-pro') . "
                                        </p>
                                    </div>

                                    <!-- 1-Click Magic Link Button -->
                                    <div style='text-align:center; margin:28px 0 16px;'>
                                        <a href='{$magic_link}' style='display:inline-block; background:{$primary}; color:#ffffff; font-size:15px; font-weight:700; text-decoration:none; padding:14px 32px; border-radius:8px; border:2px solid {$accent}; box-shadow:0 4px 12px rgba(0,0,0,0.12);'>
                                            " . __('Complete Your Team Roster Now &rarr;', 'shotgun-golf-pro') . "
                                        </a>
                                        <p style='margin:10px 0 0; font-size:12px; color:#64748b;'>
                                            " . __('No password required! Click the secure link above to edit player names, polo sizes, and handicaps anytime.', 'shotgun-golf-pro') . "
                                        </p>
                                    </div>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style='background:#f8fafc; padding:18px 24px; text-align:center; font-size:12px; color:#64748b; border-top:1px solid #e2e8f0;'>
                                    <p style='margin:0 0 4px;'><strong>" . esc_html(get_bloginfo('name')) . "</strong></p>
                                    <p style='margin:0;'>" . __('Tournament automated communication dispatched by Shotgun Pro for WordPress.', 'shotgun-golf-pro') . "</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        $sent = wp_mail($purchaser_email, $subject, $body, $headers);
        if ($sent) {
            update_post_meta($reg_id, '_golf_last_roster_reminder_sent', current_time('mysql'));
        }
        return (bool) $sent;
    }

    /**
     * Dispatch an individual Golfer Welcome & Mobile FastPass QR email.
     * If $player_idx is -1, sends to all players on the roster who have emails on file.
     */
    public static function send_golfer_fastpass_email(int $reg_id, int $player_idx = -1): array {
        $reg = get_post($reg_id);
        if (!$reg || $reg->post_type !== 'golf_registration') {
            return ['success' => false, 'sent' => 0, 'message' => __('Invalid registration record.', 'shotgun-golf-pro')];
        }

        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $event_date  = get_post_meta($event_id, '_golf_event_date', true);
        $date_str    = $event_date ? gmdate('l, F j, Y', strtotime($event_date)) : '';
        $course      = get_post_meta($event_id, '_golf_course_name', true);
        $address     = get_post_meta($event_id, '_golf_course_address', true);
        $colors      = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary     = esc_attr($colors['primary'] ?? '#123e25');
        $accent      = esc_attr($colors['accent'] ?? '#c99738');

        $starting_hole = get_post_meta($reg_id, '_golf_starting_hole', true) ?: __('Assigned at Check-In', 'shotgun-golf-pro');
        $token         = WP_Charity_Golf_Foursome_Portal::get_edit_token($reg_id);
        $token_prefix  = substr($token, 0, 8);
        $qr_payload    = sprintf('SHOTGUN:REG:%d:%s', $reg_id, $token_prefix);
        $qr_image_url  = 'https://quickchart.io/qr?text=' . urlencode($qr_payload) . '&size=200&ecLevel=M&margin=1';

        $purchaser_name = get_post_meta($reg_id, '_golf_purchaser_name', true) ?: __('Team Captain', 'shotgun-golf-pro');
        $company        = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $roster_data    = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
        $team_name      = !empty($roster_data['team_name']) ? $roster_data['team_name'] : ($company ?: ($purchaser_name . ' Team'));
        $players        = $roster_data['players'] ?? [];

        // If roster is empty, fallback to purchaser
        if (empty($players)) {
            $players = [[
                'name'    => $purchaser_name,
                'email'   => get_post_meta($reg_id, '_golf_purchaser_email', true),
                'shirt'   => "Men's L",
                'dietary' => 'standard',
            ]];
        }

        $sent_count = 0;
        $failed_count = 0;

        foreach ($players as $idx => $player) {
            if ($player_idx >= 0 && $idx !== $player_idx) {
                continue;
            }

            $p_email = sanitize_email($player['email'] ?? '');
            if (empty($p_email) || !is_email($p_email)) {
                // If player has no email and is player 0, fallback to purchaser email
                if ($idx === 0) {
                    $p_email = sanitize_email(get_post_meta($reg_id, '_golf_purchaser_email', true));
                }
            }

            if (empty($p_email) || !is_email($p_email)) {
                $failed_count++;
                continue;
            }

            $p_name  = !empty($player['name']) ? esc_html($player['name']) : esc_html($purchaser_name);
            $p_shirt = !empty($player['shirt']) ? esc_html($player['shirt']) : "Men's L";
            $p_diet  = !empty($player['dietary']) && $player['dietary'] !== 'standard' ? esc_html(ucfirst(str_replace('_', ' ', $player['dietary']))) : __('Standard', 'shotgun-golf-pro');

            $subject = sprintf(
                /* translators: %s: event title */
                esc_html__('Your Mobile FastPass Ticket & Schedule: %s', 'shotgun-golf-pro'),
                $event_title
            );
            $headers = [
                'Content-Type: text/html; charset=UTF-8',
                'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
            ];

            $body = "
            <!DOCTYPE html>
            <html>
            <head><meta charset='utf-8'></head>
            <body style='margin:0; padding:24px 12px; background:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif;'>
                <table width='100%' border='0' cellspacing='0' cellpadding='0'>
                    <tr>
                        <td align='center'>
                            <table width='100%' style='max-width:620px; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(0,0,0,0.06);'>
                                
                                <!-- Header -->
                                <tr>
                                    <td style='background:{$primary}; padding:28px 24px; text-align:center; border-bottom:4px solid {$accent};'>
                                        <div style='color:{$accent}; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                                            " . esc_html(get_bloginfo('name')) . "
                                        </div>
                                        <h1 style='color:#ffffff; margin:0 0 6px; font-size:22px; font-weight:800;'>
                                            " . esc_html($event_title) . "
                                        </h1>
                                        <div style='color:#e2e8f0; font-size:13px;'>
                                            " . esc_html($date_str . ($course ? ' &bull; ' . $course : '')) . "
                                        </div>
                                    </td>
                                </tr>

                                <!-- Body -->
                                <tr>
                                    <td style='padding:28px;'>
                                        <div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>
                                            <div style='font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase;'>" . esc_html($team_name) . " &bull; Player " . ($idx + 1) . "</div>
                                            <span style='background:#dcfce7; color:#166534; font-weight:700; padding:3px 10px; border-radius:12px; font-size:11px; text-transform:uppercase; border:1px solid #86efac;'>Confirmed Golfer</span>
                                        </div>

                                        <h2 style='font-size:18px; color:#0f172a; margin:0 0 12px; font-weight:700;'>
                                            " . sprintf(
                                                /* translators: %s: player name */
                                                esc_html__('Welcome, %s!', 'shotgun-golf-pro'),
                                                $p_name
                                            ) . "
                                        </h2>
                                        <p style='font-size:14px; color:#334155; line-height:1.5; margin:0 0 20px;'>
                                            " . sprintf(
                                                /* translators: 1: tournament event title, 2: team or company name */
                                                esc_html__('You are confirmed to play in the <strong>%1$s</strong> as part of <strong>%2$s</strong>. Here is your official tournament day Mobile FastPass and event itinerary.', 'shotgun-golf-pro'),
                                                esc_html($event_title),
                                                esc_html($team_name)
                                            ) . "
                                        </p>

                                        <!-- FastPass QR Ticket Box -->
                                        <div style='background:#0f172a; border-radius:12px; padding:24px 20px; margin:22px 0; text-align:center; color:#ffffff; box-shadow:0 6px 20px rgba(15,23,42,0.15);'>
                                            <div style='color:{$accent}; font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:1px; margin-bottom:12px;'>
                                                " . __('Official Mobile FastPass QR Pass', 'shotgun-golf-pro') . "
                                            </div>
                                            <div style='display:inline-block; background:#ffffff; padding:12px; border-radius:10px; margin-bottom:14px; box-shadow:0 2px 8px rgba(0,0,0,0.1);'>
                                                <img src='{$qr_image_url}' alt='FastPass QR Code' width='180' height='180' style='display:block; border:0;'>
                                            </div>
                                            <div style='font-size:13px; font-weight:700; color:#e2e8f0; margin-bottom:4px;'>
                                                " . __('Present this QR Code upon arrival at check-in', 'shotgun-golf-pro') . "
                                            </div>
                                            <div style='font-size:11px; color:#94a3b8;'>
                                                " . __('Volunteers will scan this code from your mobile screen for instant 3-second check-in.', 'shotgun-golf-pro') . "
                                            </div>
                                        </div>

                                        <!-- Player Details Grid -->
                                        <table width='100%' style='border-collapse:collapse; margin-bottom:20px; font-size:13px;'>
                                            <tr>
                                                <td style='padding:8px 0; color:#64748b; width:40%; border-bottom:1px solid #f1f5f9;'><strong>" . __('Starting Hole:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:8px 0; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'><span style='background:#f1f5f9; padding:3px 8px; border-radius:4px;'>Hole {$starting_hole}</span></td>
                                            </tr>
                                            <tr>
                                                <td style='padding:8px 0; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Team Captain:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:8px 0; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html($purchaser_name) . "</td>
                                            </tr>
                                            <tr>
                                                <td style='padding:8px 0; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Polo Shirt Size:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:8px 0; color:#0f172a; border-bottom:1px solid #f1f5f9;'>{$p_shirt}</td>
                                            </tr>
                                            <tr>
                                                <td style='padding:8px 0; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Dietary Preference:', 'shotgun-golf-pro') . "</strong></td>
                                                <td style='padding:8px 0; color:#0f172a; border-bottom:1px solid #f1f5f9;'>{$p_diet}</td>
                                            </tr>
                                        </table>

                                        <!-- Tournament Day Agenda -->
                                        <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; margin:20px 0;'>
                                            <div style='font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>
                                                " . __('Tournament Morning Schedule:', 'shotgun-golf-pro') . "
                                            </div>
                                            <ul style='margin:0; padding-left:18px; font-size:13px; color:#334155; line-height:1.6;'>
                                                <li><strong>7:30 AM:</strong> Registration Desk &amp; Practice Range Open</li>
                                                <li><strong>8:00 AM:</strong> Breakfast Buffet &amp; Putting Contest Prelims</li>
                                                <li><strong>8:45 AM:</strong> Player Briefing &amp; Cart Call</li>
                                                <li><strong>9:00 AM:</strong> Shotgun Horn Start (18-Hole Scramble)</li>
                                                <li><strong>1:30 PM:</strong> Awards Luncheon Banquet, Auction &amp; Raffles</li>
                                            </ul>
                                        </div>

                                        <!-- Venue & Dress Code Rules -->
                                        <div style='background:#f0fdf4; border:1px solid #86efac; border-radius:8px; padding:16px 18px; margin:20px 0;'>
                                            <h4 style='margin:0 0 6px; color:#166534; font-size:13px; font-weight:700;'>
                                                " . __('Course Location &amp; Player Guidelines:', 'shotgun-golf-pro') . "
                                            </h4>
                                            <p style='margin:0 0 8px; font-size:12px; color:#374151;'>
                                                <strong>" . esc_html($course) . "</strong><br>
                                                " . esc_html($address) . "
                                            </p>
                                            <p style='margin:0; font-size:11px; color:#64748b; line-height:1.4;'>
                                                <strong>Dress Code:</strong> Collared golf shirts and soft spikes required. No denim or cutoff athletic apparel. Scramble rules apply for all flights.
                                            </p>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Footer -->
                                <tr>
                                    <td style='background:#f8fafc; padding:18px 24px; text-align:center; font-size:12px; color:#64748b; border-top:1px solid #e2e8f0;'>
                                        <p style='margin:0 0 4px;'><strong>" . esc_html(get_bloginfo('name')) . "</strong></p>
                                        <p style='margin:0;'>" . __('Tournament automated communication dispatched by Shotgun Pro for WordPress.', 'shotgun-golf-pro') . "</p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </body>
            </html>";

            $sent = wp_mail($p_email, $subject, $body, $headers);
            if ($sent) {
                $sent_count++;
                update_post_meta($reg_id, '_golf_fastpass_sent_' . $idx, current_time('mysql'));
            } else {
                $failed_count++;
            }
        }

        return [
            'success' => $sent_count > 0,
            'sent'    => $sent_count,
            'failed'  => $failed_count,
            'message' => sprintf(
                /* translators: %d: number of dispatched FastPass tickets */
                esc_html__('Dispatched %d FastPass ticket(s).', 'shotgun-golf-pro'),
                (int) $sent_count
            ),
        ];
    }
}
