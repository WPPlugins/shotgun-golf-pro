<?php
/**
 * Native Lightweight PayPal REST API Client (Orders v2)
 *
 * Implements direct HTTP calls using WordPress HTTP API (wp_remote_post).
 * Zero external Composer SDK dependencies required.
 *
 * @package Shotgun_Pro_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_PayPal {

    /**
     * Get Base API URL depending on Sandbox / Live mode
     */
    public static function get_api_base_url(): string {
        $settings = get_option('shotgun_pro_golf_settings', []);
        $is_sandbox = !empty($settings['paypal_sandbox_mode']) || !empty($settings['test_mode']);
        return $is_sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    /**
     * Get configured PayPal credentials
     */
    public static function get_credentials(): array {
        $settings   = get_option('shotgun_pro_golf_settings', []);
        $is_sandbox = !empty($settings['paypal_sandbox_mode']) || !empty($settings['test_mode']);

        $client_id = $is_sandbox 
            ? ($settings['paypal_sandbox_client_id'] ?? '') 
            : ($settings['paypal_live_client_id'] ?? '');

        $client_secret = $is_sandbox 
            ? ($settings['paypal_sandbox_secret'] ?? '') 
            : ($settings['paypal_live_secret'] ?? '');

        return [
            'client_id'     => trim($client_id),
            'client_secret' => trim($client_secret),
            'is_sandbox'    => $is_sandbox,
        ];
    }

    /**
     * Check if PayPal is configured and enabled
     */
    public static function is_enabled(): bool {
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (empty($settings['enable_paypal'])) {
            return false;
        }

        $creds = self::get_credentials();
        return !empty($creds['client_id']) && !empty($creds['client_secret']);
    }

    /**
     * Obtain OAuth2 Access Token (Cached in WordPress Transient)
     */
    public static function get_access_token(): ?string {
        $creds = self::get_credentials();
        if (empty($creds['client_id']) || empty($creds['client_secret'])) {
            return null;
        }

        $cache_key = 'shotgun_pro_paypal_token_' . md5($creds['client_id']);
        $token = get_transient($cache_key);
        if ($token) {
            return $token;
        }

        $url = self::get_api_base_url() . '/v1/oauth2/token';
        $auth_header = 'Basic ' . base64_encode($creds['client_id'] . ':' . $creds['client_secret']);

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => $auth_header,
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Accept'        => 'application/json',
            ],
            'body'    => 'grant_type=client_credentials',
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('[Shotgun Golf Pro PayPal] Token Request Failed: ' . $response->get_error_message());
            }
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || empty($body['access_token'])) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('[Shotgun Golf Pro PayPal] Token HTTP ' . $code . ': ' . wp_remote_retrieve_body($response));
            }
            return null;
        }

        $access_token = $body['access_token'];
        $expires_in   = (int) ($body['expires_in'] ?? 3600);

        // Cache for 90% of expiry time to ensure freshness
        set_transient($cache_key, $access_token, max(60, $expires_in - 120));

        return $access_token;
    }

    /**
     * Create PayPal Order (Orders v2 API)
     *
     * @param float  $amount      Total price in dollars
     * @param string $currency    3-letter ISO currency (e.g. USD)
     * @param array  $metadata    Registration metadata
     * @return array Response payload with order ID or error
     */
    public static function create_order(float $amount, string $currency, array $metadata = []): array {
        $token = self::get_access_token();
        if (!$token) {
            return ['error' => __('Failed to authenticate with PayPal. Please verify PayPal API credentials.', 'shotgun-golf-pro')];
        }

        $url = self::get_api_base_url() . '/v2/checkout/orders';

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                [
                    'reference_id' => 'tournament_' . ($metadata['event_id'] ?? 0),
                    'description'  => substr($metadata['description'] ?? 'Golf Tournament Registration', 0, 127),
                    'custom_id'    => wp_json_encode([
                        'event_id'   => $metadata['event_id'] ?? 0,
                        'package_id' => $metadata['package_id'] ?? '',
                        'email'      => $metadata['email'] ?? '',
                    ]),
                    'amount' => [
                        'currency_code' => strtoupper($currency),
                        'value'         => number_format($amount, 2, '.', ''),
                    ],
                ],
            ],
            'application_context' => [
                'brand_name'          => get_bloginfo('name'),
                'landing_page'        => 'NO_PREFERENCE',
                'user_action'         => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Prefer'        => 'return=representation',
            ],
            'body'    => wp_json_encode($payload),
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || empty($body['id'])) {
            $msg = $body['message'] ?? $body['details'][0]['description'] ?? ('PayPal error HTTP ' . $code);
            return ['error' => $msg];
        }

        return [
            'success'  => true,
            'order_id' => $body['id'],
            'status'   => $body['status'] ?? 'CREATED',
        ];
    }

    /**
     * Capture PayPal Order (Orders v2 API)
     *
     * @param string $order_id PayPal Order ID returned by create_order
     * @return array
     */
    public static function capture_order(string $order_id): array {
        $token = self::get_access_token();
        if (!$token) {
            return ['error' => __('Failed to authenticate with PayPal.', 'shotgun-golf-pro')];
        }

        $url = self::get_api_base_url() . '/v2/checkout/orders/' . rawurlencode($order_id) . '/capture';

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Prefer'        => 'return=representation',
            ],
            'body'    => '{}',
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || empty($body['status'])) {
            $msg = $body['message'] ?? $body['details'][0]['description'] ?? ('PayPal Capture error HTTP ' . $code);
            return ['error' => $msg];
        }

        $status = $body['status'];
        if ($status === 'COMPLETED') {
            $capture_id = $body['purchase_units'][0]['payments']['captures'][0]['id'] ?? $order_id;
            return [
                'success'    => true,
                'status'     => 'COMPLETED',
                'capture_id' => $capture_id,
                'order_id'   => $order_id,
                'payer'      => $body['payer'] ?? [],
            ];
        }

        return [
            /* translators: %s: PayPal payment status */
            'error'  => sprintf(__('PayPal payment was not completed. Status: %s', 'shotgun-golf-pro'), $status),
            'status' => $status,
        ];
    }
}
