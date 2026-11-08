<?php
/**
 * Native PDF 1.4 Vector Tax Receipt Compiler & Downloader
 *
 * Compiles institutional, IRS-compliant 501(c)(3) Quid Pro Quo tax substantiation
 * receipts into standalone PDF 1.4 vector documents with zero third-party dependencies.
 *
 * Complies with IRS § 170(f)(8) & § 6115 requirements for charity golf tournaments.
 *
 * @package Shotgun_Golf_Pro
 */

defined('ABSPATH') || exit;

class WP_Charity_Golf_PDF_Receipt {

    /**
     * Master Pine Default Primary (Hex)
     */
    const MASTER_PINE = '#123e25';

    /**
     * Championship Gold Default Accent (Hex)
     */
    const CHAMPIONSHIP_GOLD = '#c99738';

    /**
     * Initialize hooks and endpoints
     */
    public static function init(): void {
        add_action('template_redirect', [__CLASS__, 'handle_template_redirect']);

        // AJAX download endpoints
        add_action('wp_ajax_golf_download_tax_receipt_pdf', [__CLASS__, 'ajax_download_pdf']);
        add_action('wp_ajax_nopriv_golf_download_tax_receipt_pdf', [__CLASS__, 'ajax_download_pdf']);
        add_action('wp_ajax_golf_download_sample_tax_receipt_pdf', [__CLASS__, 'ajax_download_sample_pdf']);
    }

    /**
     * Verify request authorization for a specific registration record
     */
    public static function is_reg_authorized(int $reg_id, string $token = ''): bool {
        if ($reg_id <= 0) {
            return false;
        }
        if (current_user_can('edit_posts')) {
            return true;
        }
        if (class_exists('WP_Charity_Golf_Admin') && WP_Charity_Golf_Admin::is_staff_authorized()) {
            return true;
        }

        $saved_token = get_post_meta($reg_id, '_golf_edit_token', true);
        if (!empty($token) && !empty($saved_token) && hash_equals($saved_token, $token)) {
            return true;
        }

        $score_token = get_post_meta($reg_id, '_golf_score_token', true);
        if (!empty($token) && !empty($score_token) && hash_equals($score_token, $token)) {
            return true;
        }

        return false;
    }

    /**
     * Handle template redirect for direct tokenized PDF receipt downloads
     */
    public static function handle_template_redirect(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action = isset($_GET['sgp_action']) ? sanitize_key(wp_unslash($_GET['sgp_action'])) : '';
        if ($action !== 'download_receipt_pdf' && $action !== 'tax_receipt_pdf') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $reg_id = isset($_GET['reg_id']) ? absint(wp_unslash($_GET['reg_id'])) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $token  = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';

        if (!$reg_id || get_post_type($reg_id) !== 'golf_registration') {
            wp_die(esc_html__('Invalid or missing tournament registration record.', 'shotgun-golf-pro'), 404);
        }

        if (!self::is_reg_authorized($reg_id, $token)) {
            wp_die(esc_html__('Unauthorized receipt access. Please use the official link in your confirmation email.', 'shotgun-golf-pro'), 403);
        }

        self::serve_pdf_download($reg_id);
    }

    /**
     * AJAX endpoint: Download PDF tax receipt for authorized captain or admin
     */
    public static function ajax_download_pdf(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $reg_id = isset($_GET['reg_id']) ? absint(wp_unslash($_GET['reg_id'])) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $token  = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';

        if (!$reg_id || get_post_type($reg_id) !== 'golf_registration') {
            wp_die(esc_html__('Invalid registration ID.', 'shotgun-golf-pro'), 404);
        }

        if (!self::is_reg_authorized($reg_id, $token)) {
            wp_die(esc_html__('Access denied. Valid security token required.', 'shotgun-golf-pro'), 403);
        }

        self::serve_pdf_download($reg_id);
    }

    /**
     * AJAX endpoint: Download sample PDF tax receipt (for admin preview & testing)
     */
    public static function ajax_download_sample_pdf(): void {
        if (!current_user_can('edit_posts') && (!class_exists('WP_Charity_Golf_Admin') || !WP_Charity_Golf_Admin::is_staff_authorized())) {
            wp_die(esc_html__('Unauthorized.', 'shotgun-golf-pro'), 403);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : (class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_active_event_id() : 0);
        $sample_data = self::build_sample_tax_data($event_id);
        $pdf_bytes   = self::generate_pdf_bytes($sample_data);

        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="sample-501c3-tax-receipt.pdf"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Content-Length: ' . strlen($pdf_bytes));

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF output
        echo $pdf_bytes;
        exit;
    }

    /**
     * Stream PDF download to browser
     */
    public static function serve_pdf_download(int $reg_id): void {
        $data      = self::build_tax_data_from_registration($reg_id);
        $pdf_bytes = self::generate_pdf_bytes($data);
        $slug      = sanitize_title($data['event_title'] ?? 'tournament');
        $filename  = sprintf('%s-tax-receipt-order-%d.pdf', $slug, $reg_id);

        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . esc_attr($filename) . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Content-Length: ' . strlen($pdf_bytes));

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF output
        echo $pdf_bytes;
        exit;
    }

    /**
     * Build standard tax data array from registration post ID
     */
    public static function build_tax_data_from_registration(int $reg_id): array {
        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: (class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_active_event_id() : 0);
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $raw_date    = get_post_meta($event_id, '_golf_event_date', true);
        $event_date  = $raw_date ? date_i18n(get_option('date_format'), strtotime($raw_date)) : '';
        $course_name = get_post_meta($event_id, '_golf_course_name', true) ?: '';
        $course_addr = get_post_meta($event_id, '_golf_course_address', true) ?: '';

        $colors  = class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_event_colors($event_id) : [];
        $primary = $colors['primary'] ?? self::MASTER_PINE;
        $accent  = $colors['accent'] ?? self::CHAMPIONSHIP_GOLD;

        $pkg_id    = get_post_meta($reg_id, '_golf_package_id', true);
        $packages  = class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_event_packages($event_id) : [];
        $package   = $packages[$pkg_id] ?? ['name' => ucfirst($pkg_id), 'price' => 0, 'players' => 4];
        $pkg_name  = $package['name'] ?? __('Tournament Package', 'shotgun-golf-pro');

        $name       = get_post_meta($reg_id, '_golf_purchaser_name', true) ?: __('Tournament Supporter', 'shotgun-golf-pro');
        $company    = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $amount     = (float) get_post_meta($reg_id, '_golf_total_amount', true) ?: (float) get_post_meta($reg_id, '_golf_amount_paid', true);
        $fee_amount = (float) get_post_meta($reg_id, '_golf_fee_amount', true);

        $roster     = get_post_meta($reg_id, '_golf_roster_data', true);
        $players    = !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [];
        $slot_count = !empty($package['players']) ? (int) $package['players'] : (count($players) ?: 4);

        $tax = class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_tax_substantiation($amount, $slot_count) : [];

        $pay_method = get_post_meta($reg_id, '_golf_payment_method', true) ?: 'online';
        $pay_label  = __('Electronic Payment (Stripe)', 'shotgun-golf-pro');
        if ($pay_method === 'check' || $pay_method === 'offline') {
            $chk = get_post_meta($reg_id, '_golf_check_number', true);
            /* translators: %s: check number */
            $pay_label = $chk
            /* translators: %s: check number */
            ? sprintf(__('Physical Check (%s)', 'shotgun-golf-pro'), $chk)
            : __('Physical Check / Remittance', 'shotgun-golf-pro');
        } elseif ($pay_method === 'paypal') {
            $pay_label = __('PayPal Checkout', 'shotgun-golf-pro');
        }

        $pay_status = get_post_meta($reg_id, '_golf_payment_status', true) ?: 'completed';
        $status_key = ($pay_status === 'completed' || $pay_status === 'paid') ? 'paid' : 'pending_check';

        return [
            'org_name'             => $tax['org_name'] ?? get_bloginfo('name'),
            'ein'                  => $tax['ein'] ?? '',
            'receipt_number'       => $reg_id,
            'donor_name'           => $name,
            'donor_company'        => $company,
            'date'                 => date_i18n(get_option('date_format')),
            'payment_method'       => $pay_label,
            'total_contributed'    => $amount,
            'total_fmv'            => $tax['total_fmv'] ?? 0.0,
            'deductible_amount'    => $tax['deductible_amount'] ?? max(0.0, $amount - ($tax['total_fmv'] ?? 0.0)),
            'fmv_breakdown'        => $tax['fmv_breakdown'] ?? [],
            'disclosure_statement' => $tax['disclosure'] ?? '',
            'status'               => $status_key,
            'primary_color'        => $primary,
            'accent_color'         => $accent,
            'event_title'          => $event_title,
            'event_date'           => $event_date,
            'course_name'          => $course_name,
            'course_address'       => $course_addr,
            'package_name'         => $pkg_name,
            'golfer_count'         => $slot_count,
            'fee_amount'           => $fee_amount,
        ];
    }

    /**
     * Build sample tax data for testing & admin previews
     */
    public static function build_sample_tax_data(int $event_id = 0): array {
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (!$event_id && class_exists('WP_Charity_Golf_CPT')) {
            $event_id = WP_Charity_Golf_CPT::get_active_event_id();
        }

        $event_title = $event_id ? get_the_title($event_id) : __('Riverside Scholars Charity Shootout', 'shotgun-golf-pro');
        $raw_date    = $event_id ? get_post_meta($event_id, '_golf_event_date', true) : '';
        $event_date  = $raw_date ? date_i18n(get_option('date_format'), strtotime($raw_date)) : date_i18n(get_option('date_format'), strtotime('+30 days'));
        $course_name = $event_id ? get_post_meta($event_id, '_golf_course_name', true) : __('Fairway Pines Championship Course', 'shotgun-golf-pro');
        $course_addr = $event_id ? get_post_meta($event_id, '_golf_course_address', true) : '100 Championship Way, Douglasville, GA';

        $colors  = ($event_id && class_exists('WP_Charity_Golf_CPT')) ? WP_Charity_Golf_CPT::get_event_colors($event_id) : [];
        $primary = $colors['primary'] ?? self::MASTER_PINE;
        $accent  = $colors['accent'] ?? self::CHAMPIONSHIP_GOLD;

        $org_name = !empty($settings['tax_org_name']) ? $settings['tax_org_name'] : get_bloginfo('name');
        $ein      = !empty($settings['tax_ein']) ? $settings['tax_ein'] : '58-1234567';
        $fmv_rate = isset($settings['tax_fmv_per_golfer']) ? (float) $settings['tax_fmv_per_golfer'] : 100.00;
        $total_fmv = 4 * $fmv_rate;
        $gross    = 1200.00;
        $deduct   = max(0.0, $gross - $total_fmv);

        $disc = !empty($settings['tax_disclosure_notes'])
            ? $settings['tax_disclosure_notes']
            : __('In accordance with Internal Revenue Code Section 170(f)(8) and Section 6115, the tax-deductible portion of your contribution is limited to the excess of the total funds received over the fair market value of goods or services provided by the organization. No goods or services were provided in exchange for this contribution other than the recreational greens privileges, golf cart, tournament gift bag, and awards luncheon described herein. Retain this official PDF document for your federal income tax records.', 'shotgun-golf-pro');

        return [
            'org_name'             => $org_name,
            'ein'                  => $ein,
            'receipt_number'       => 1042,
            'donor_name'           => 'Jane Doe',
            'donor_company'        => 'Acme Global Partners, Inc.',
            'date'                 => date_i18n(get_option('date_format')),
            'payment_method'       => __('Electronic Credit Card (Stripe)', 'shotgun-golf-pro'),
            'total_contributed'    => $gross,
            'total_fmv'            => $total_fmv,
            'deductible_amount'    => $deduct,
            'fmv_breakdown'        => [
                [
                    'item'       => __('Tournament Golfer Amenities (Green Fee, Cart, Lunch)', 'shotgun-golf-pro'),
                    'qty'        => 4,
                    'unit_fmv'   => $fmv_rate,
                    'total_fmv'  => $total_fmv,
                ],
            ],
            'disclosure_statement' => $disc,
            'status'               => 'paid',
            'primary_color'        => $primary,
            'accent_color'         => $accent,
            'event_title'          => $event_title,
            'event_date'           => $event_date,
            'course_name'          => $course_name,
            'course_address'       => $course_addr,
            'package_name'         => __('Corporate Title Sponsor Foursome', 'shotgun-golf-pro'),
            'golfer_count'         => 4,
            'fee_amount'           => 36.00,
        ];
    }

    /**
     * Generate or retrieve cached file path to the PDF tax receipt
     *
     * Saves into a hardened directory in wp-content/uploads/shotgun-golf-pro-receipts/
     * protected by .htaccess and index.php.
     *
     * @param int   $reg_id   Registration post ID.
     * @param array $tax_data Optional tax data array override.
     * @return string Absolute file path to the generated PDF.
     */
    public static function get_pdf_file_path(int $reg_id, array $tax_data = []): string {
        $upload_dir = wp_upload_dir();
        $base_dir   = trailingslashit($upload_dir['basedir']) . 'shotgun-golf-pro-receipts';

        if (!file_exists($base_dir)) {
            wp_mkdir_p($base_dir);
            // Silence is golden
            @file_put_contents($base_dir . '/index.php', '<?php // Silence is golden');
            // Deny public execution/direct web listing
            @file_put_contents($base_dir . '/.htaccess', "Options -Indexes\n<Files *.php>\nOrder Deny,Allow\nDeny from all\n</Files>");
        }

        if (empty($tax_data)) {
            $tax_data = self::build_tax_data_from_registration($reg_id);
        }

        $slug      = sanitize_title($tax_data['event_title'] ?? 'tournament');
        $token     = get_post_meta($reg_id, '_golf_edit_token', true);
        $hash_salt = substr(md5($reg_id . $token . wp_salt()), 0, 8);
        $file_name = sprintf('%s-tax-receipt-order-%d-%s.pdf', $slug, $reg_id, $hash_salt);
        $file_path = $base_dir . '/' . $file_name;

        $bytes   = self::generate_pdf_bytes($tax_data);
        $written = @file_put_contents($file_path, $bytes);

        return ($written !== false) ? $file_path : '';
    }

    /**
     * Generate 1-click tokenized download URL for Captain Portal & emails
     */
    public static function get_pdf_download_url(int $reg_id): string {
        $token = get_post_meta($reg_id, '_golf_edit_token', true);
        return add_query_arg([
            'action' => 'golf_download_tax_receipt_pdf',
            'reg_id' => $reg_id,
            'token'  => $token,
        ], admin_url('admin-ajax.php'));
    }

    /**
     * Compile standard 501(c)(3) Quid Pro Quo Tax Receipt PDF binary
     *
     * @param array $data Tax receipt metadata.
     * @return string Raw PDF 1.4 binary string.
     */
    public static function generate_pdf_bytes(array $data): string {
        $compiler = new WP_Charity_Golf_PDF_Stream();

        $primary_rgb = self::hex_to_rgb($data['primary_color'] ?? self::MASTER_PINE);
        $accent_rgb  = self::hex_to_rgb($data['accent_color'] ?? self::CHAMPIONSHIP_GOLD);

        // Core Palette
        $dark_rgb        = [0.059, 0.090, 0.165]; // #0f172a
        $slate_rgb       = [0.278, 0.333, 0.412]; // #475569
        $light_slate_rgb = [0.392, 0.455, 0.545]; // #64748b
        $border_gray_rgb = [0.886, 0.910, 0.941]; // #e2e8f0
        $bg_gray_rgb     = [0.973, 0.980, 0.988]; // #f8fafc
        $emerald_rgb     = [0.086, 0.502, 0.243]; // #16803d
        $emerald_bg_rgb  = [0.941, 0.992, 0.957]; // #f0fdf4
        $emerald_bd_rgb  = [0.525, 0.937, 0.675]; // #86efac

        $org_name = !empty($data['org_name']) ? $data['org_name'] : get_bloginfo('name');
        $ein      = !empty($data['ein']) ? $data['ein'] : '';
        $rec_no   = $data['receipt_number'] ?? '';
        $donor    = !empty($data['donor_name']) ? $data['donor_name'] : __('Supporter', 'shotgun-golf-pro');
        $comp     = !empty($data['donor_company']) ? $data['donor_company'] : '';
        $date     = !empty($data['date']) ? $data['date'] : date_i18n(get_option('date_format'));
        $method   = !empty($data['payment_method']) ? $data['payment_method'] : __('Electronic Payment', 'shotgun-golf-pro');
        $status   = $data['status'] ?? 'paid';

        $gross    = (float) ($data['total_contributed'] ?? 0.0);
        $fmv      = (float) ($data['total_fmv'] ?? 0.0);
        $deduct   = (float) ($data['deductible_amount'] ?? max(0.0, $gross - $fmv));

        $event_title = !empty($data['event_title']) ? $data['event_title'] : __('Charity Golf Tournament', 'shotgun-golf-pro');
        $event_date  = !empty($data['event_date']) ? $data['event_date'] : '';
        $course_name = !empty($data['course_name']) ? $data['course_name'] : '';
        $pkg_name    = !empty($data['package_name']) ? $data['package_name'] : __('Tournament Package', 'shotgun-golf-pro');
        $slots       = !empty($data['golfer_count']) ? (int) $data['golfer_count'] : 4;
        $fee_amount  = (float) ($data['fee_amount'] ?? 0.0);

        // -------------------------------------------------------------
        // 1. Institutional Header Banner (Y: 710 to 766, height 56pt)
        // -------------------------------------------------------------
        $compiler->rect(36, 710, 540, 56, $primary_rgb);
        $compiler->rect(36, 707, 540, 3, $accent_rgb);

        $org_banner_title = strtoupper(substr($org_name, 0, 68));
        $compiler->text($org_banner_title, 48, 748, 'F2', 8.5, $accent_rgb);
        $compiler->text(__('501(c)(3) QUID PRO QUO DONOR TAX RECEIPT', 'shotgun-golf-pro'), 48, 729, 'F2', 14.5, [1, 1, 1]);

        $sub_parts = array_filter([$event_title, $event_date, $course_name]);
        $sub_line  = implode('  |  ', $sub_parts);
        $compiler->text(substr($sub_line, 0, 95), 48, 716, 'F1', 8, [0.88, 0.91, 0.94]);

        // Status Badge Pill in Header
        if ($status === 'paid') {
            $compiler->rect(428, 726, 136, 18, [0.863, 0.988, 0.906], $emerald_bd_rgb, 1.0);
            $compiler->text(__('TAX RECORD • PAID IN FULL', 'shotgun-golf-pro'), 428, 731, 'F2', 7.5, [0.086, 0.396, 0.204], 'center', 136);
        } else {
            $compiler->rect(428, 726, 136, 18, [0.996, 0.953, 0.780], [0.996, 0.902, 0.541], 1.0);
            $compiler->text(__('PLEDGE • PAYMENT PENDING', 'shotgun-golf-pro'), 428, 731, 'F2', 7.5, [0.573, 0.251, 0.055], 'center', 136);
        }

        // -------------------------------------------------------------
        // 2. Entity & Donor Grid (Y: 612 to 695, height 83pt)
        // -------------------------------------------------------------
        $compiler->rect(36, 612, 540, 83, $bg_gray_rgb, $border_gray_rgb, 1.0);

        // Left column: Organization
        $compiler->text(__('CHARITABLE ORGANIZATION (RECIPIENT)', 'shotgun-golf-pro'), 48, 680, 'F2', 7.5, $light_slate_rgb);
        $compiler->text(substr($org_name, 0, 48), 48, 666, 'F2', 10.5, $dark_rgb);
        if (!empty($ein)) {
            $compiler->text(
                sprintf(
                    /* translators: %s: Federal Employer Identification Number */
                    __('Federal Tax ID (EIN): %s', 'shotgun-golf-pro'),
                    $ein
                ),
                48,
                653,
                'F4',
                9,
                $dark_rgb
            );
        }
        $compiler->text(__('Tax-exempt public charity under IRC Section 501(c)(3)', 'shotgun-golf-pro'), 48, 642, 'F1', 8, $slate_rgb);
        if (!empty($course_name)) {
            $compiler->text(
                sprintf(
                    /* translators: %s: venue course name */
                    __('Venue: %s', 'shotgun-golf-pro'),
                    substr($course_name, 0, 50)
                ),
                48,
                631,
                'F1',
                8,
                $slate_rgb
            );
        }

        // Column divider
        $compiler->line(306, 620, 306, 687, $border_gray_rgb, 1.0);

        // Right column: Donor
        $compiler->text(__('DONOR / CONTRIBUTOR DETAILS', 'shotgun-golf-pro'), 318, 680, 'F2', 7.5, $light_slate_rgb);
        $compiler->text(substr($donor, 0, 42), 318, 666, 'F2', 10.5, $dark_rgb);
        if (!empty($comp)) {
            $compiler->text(substr($comp, 0, 46), 318, 653, 'F1', 9, $slate_rgb);
        }
        $ref_str = !empty($rec_no)
            ? sprintf(
                /* translators: 1: order or receipt number, 2: receipt date */
                __('Order / Receipt: #%1$s  |  Date: %2$s', 'shotgun-golf-pro'),
                (string) $rec_no,
                $date
            )
            : sprintf(
                /* translators: %s: date issued */
                __('Date Issued: %s', 'shotgun-golf-pro'),
                $date
            );
        $compiler->text($ref_str, 318, 642, 'F1', 8, $slate_rgb);
        $compiler->text(
            sprintf(
                /* translators: %s: payment method name */
                __('Payment Method: %s', 'shotgun-golf-pro'),
                substr($method, 0, 45)
            ),
            318,
            631,
            'F1',
            8,
            $slate_rgb
        );

        // -------------------------------------------------------------
        // 3. 3-Column Financial Substantiation Ledger (Y: 530 to 600, height 70pt)
        // -------------------------------------------------------------
        $box_w = 172;
        $gap   = 12;

        // Box 1: Gross Received
        $b1_x = 36;
        $compiler->rect($b1_x, 530, $box_w, 70, $bg_gray_rgb, $border_gray_rgb, 1.0);
        $compiler->text(__('1. GROSS CONTRIBUTION', 'shotgun-golf-pro'), $b1_x + 12, 584, 'F2', 8, $light_slate_rgb);
        $compiler->text('$' . number_format($gross, 2), $b1_x + 12, 562, 'F2', 17.5, $dark_rgb);
        $compiler->text(__('Total contribution received', 'shotgun-golf-pro'), $b1_x + 12, 548, 'F1', 7.5, $slate_rgb);
        $compiler->text(__('USD Currency', 'shotgun-golf-pro'), $b1_x + 12, 538, 'F4', 7, $light_slate_rgb);

        // Box 2: FMV of Goods & Services
        $b2_x = $b1_x + $box_w + $gap;
        $compiler->rect($b2_x, 530, $box_w, 70, [0.996, 0.992, 0.976], [0.996, 0.941, 0.541], 1.0);
        $compiler->text(__('2. LESS: VALUE OF PERKS', 'shotgun-golf-pro'), $b2_x + 12, 584, 'F2', 8, [0.706, 0.325, 0.035]);
        $compiler->text('$' . number_format($fmv, 2), $b2_x + 12, 562, 'F2', 17.5, [0.584, 0.255, 0.047]);
        $compiler->text(__('Fair market value (FMV) of perks', 'shotgun-golf-pro'), $b2_x + 12, 548, 'F1', 7.5, $slate_rgb);
        /* translators: 1: number of golfers, 2: unit FMV */
        $fmv_sub = sprintf(
            /* translators: 1: number of golfer spots, 2: fair market value per slot */
            __('%1$d Golfer Spots @ $%2$s FMV', 'shotgun-golf-pro'),
            $slots,
            number_format($slots > 0 ? ($fmv / $slots) : 0, 2)
        );
        $compiler->text($fmv_sub, $b2_x + 12, 538, 'F2', 7, [0.706, 0.325, 0.035]);

        // Box 3: Net Deductible Amount
        $b3_x = $b2_x + $box_w + $gap;
        $compiler->rect($b3_x, 530, $box_w, 70, $emerald_bg_rgb, $emerald_bd_rgb, 1.5);
        $compiler->text(__('3. NET TAX-DEDUCTIBLE', 'shotgun-golf-pro'), $b3_x + 12, 584, 'F2', 8, $emerald_rgb);
        $compiler->text('$' . number_format($deduct, 2), $b3_x + 12, 562, 'F2', 18.5, $emerald_rgb);
        $compiler->text(__('Eligible charitable contribution', 'shotgun-golf-pro'), $b3_x + 12, 548, 'F2', 7.5, $emerald_rgb);
        $compiler->text(__('IRC Section 170(f)(8) Compliance', 'shotgun-golf-pro'), $b3_x + 12, 538, 'F1', 7, $emerald_rgb);

        // -------------------------------------------------------------
        // 4. Itemized Fair Market Value Table (Y: 422 to 518, height 96pt)
        // -------------------------------------------------------------
        $tbl_y = 422;
        $tbl_h = 96;
        $compiler->rect(36, $tbl_y, 540, $tbl_h, [1, 1, 1], $border_gray_rgb, 1.0);

        // Table Header
        $compiler->rect(36, $tbl_y + $tbl_h - 20, 540, 20, $bg_gray_rgb, $border_gray_rgb, 1.0);
        $compiler->text(__('ITEMIZED CONTRIBUTION & FAIR MARKET VALUE SCHEDULE', 'shotgun-golf-pro'), 46, $tbl_y + $tbl_h - 13, 'F2', 7.5, $light_slate_rgb);
        $compiler->text(__('QTY', 'shotgun-golf-pro'), 320, $tbl_y + $tbl_h - 13, 'F2', 7.5, $light_slate_rgb, 'right', 40);
        $compiler->text(__('UNIT FMV', 'shotgun-golf-pro'), 380, $tbl_y + $tbl_h - 13, 'F2', 7.5, $light_slate_rgb, 'right', 55);
        $compiler->text(__('TOTAL FMV', 'shotgun-golf-pro'), 450, $tbl_y + $tbl_h - 13, 'F2', 7.5, $light_slate_rgb, 'right', 55);
        $compiler->text(__('GROSS PAID', 'shotgun-golf-pro'), 510, $tbl_y + $tbl_h - 13, 'F2', 7.5, $light_slate_rgb, 'right', 56);

        // Table Row 1: Tournament Package
        $unit_fmv_val = $slots > 0 ? ($fmv / $slots) : 0.0;
        $pkg_gross    = max(0.0, $gross - $fee_amount);
        $compiler->text(substr($pkg_name, 0, 48), 46, $tbl_y + 57, 'F2', 9, $dark_rgb);
        $compiler->text(
            sprintf(
                /* translators: %d: number of player spots */
                __('Includes %d player spots, green fees, GPS carts, banquet lunch & gift bags', 'shotgun-golf-pro'),
                $slots
            ),
            46,
            $tbl_y + 47,
            'F1',
            7.5,
            $light_slate_rgb
        );
        $compiler->text((string) $slots, 320, $tbl_y + 52, 'F1', 9, $dark_rgb, 'right', 40);
        $compiler->text('$' . number_format($unit_fmv_val, 2), 380, $tbl_y + 52, 'F1', 9, $dark_rgb, 'right', 55);
        $compiler->text('$' . number_format($fmv, 2), 450, $tbl_y + 52, 'F2', 9, [0.706, 0.325, 0.035], 'right', 55);
        $compiler->text('$' . number_format($pkg_gross, 2), 510, $tbl_y + 52, 'F2', 9, $dark_rgb, 'right', 56);

        $compiler->line(46, $tbl_y + 38, 566, $tbl_y + 38, $border_gray_rgb, 0.5);

        // Table Row 2: Fee Offset or General Donation
        if ($fee_amount > 0) {
            $compiler->text(__('Donor Processing Fee Offset Contribution', 'shotgun-golf-pro'), 46, $tbl_y + 24, 'F2', 9, $emerald_rgb);
            $compiler->text(__('Optional donor contribution covering processing fees (100% tax-deductible)', 'shotgun-golf-pro'), 46, $tbl_y + 14, 'F1', 7.5, $light_slate_rgb);
            $compiler->text('1', 320, $tbl_y + 19, 'F1', 9, $dark_rgb, 'right', 40);
            $compiler->text('$0.00', 380, $tbl_y + 19, 'F1', 9, $dark_rgb, 'right', 55);
            $compiler->text('$0.00', 450, $tbl_y + 19, 'F2', 9, $emerald_rgb, 'right', 55);
            $compiler->text('$' . number_format($fee_amount, 2), 510, $tbl_y + 19, 'F2', 9, $emerald_rgb, 'right', 56);
        } else {
            $compiler->text(__('Direct Charitable Tournament Contribution', 'shotgun-golf-pro'), 46, $tbl_y + 24, 'F2', 9, $emerald_rgb);
            $compiler->text(__('Funds directly allocated to foundation philanthropic programs and scholarships', 'shotgun-golf-pro'), 46, $tbl_y + 14, 'F1', 7.5, $light_slate_rgb);
            $compiler->text('1', 320, $tbl_y + 19, 'F1', 9, $dark_rgb, 'right', 40);
            $compiler->text('$0.00', 380, $tbl_y + 19, 'F1', 9, $dark_rgb, 'right', 55);
            $compiler->text('$0.00', 450, $tbl_y + 19, 'F2', 9, $emerald_rgb, 'right', 55);
            $compiler->text('$' . number_format($deduct, 2), 510, $tbl_y + 19, 'F2', 9, $emerald_rgb, 'right', 56);
        }

        // -------------------------------------------------------------
        // 5. Statutory Disclosure Box (Y: 332 to 410, height 78pt)
        // -------------------------------------------------------------
        $disc_y = 332;
        $disc_h = 78;
        $compiler->rect(36, $disc_y, 540, $disc_h, [0.992, 0.984, 0.969], [0.906, 0.886, 0.831], 1.0, [3, 3, 0]);
        // Gold accent bar
        $compiler->rect(36, $disc_y, 4, $disc_h, $accent_rgb);

        $compiler->text(__('INTERNAL REVENUE CODE SECTION 170(f)(8) & SECTION 6115 WRITTEN DISCLOSURE', 'shotgun-golf-pro'), 50, $disc_y + $disc_h - 15, 'F2', 8, [0.584, 0.255, 0.047]);

        $disc_text = !empty($data['disclosure_statement']) ? $data['disclosure_statement'] : __('In accordance with Internal Revenue Code Section 170(f)(8) and Section 6115, the tax-deductible portion of your contribution is limited to the excess of the total funds received over the fair market value of goods or services provided by the organization. No goods or services were provided in exchange for this contribution other than the recreational greens privileges, golf cart, tournament gift bag, and awards luncheon described herein. Retain this official PDF document for your federal income tax records.', 'shotgun-golf-pro');

        $lines  = $compiler->wrap_text($disc_text, 510, 'F1', 8);
        $line_y = $disc_y + $disc_h - 28;
        foreach (array_slice($lines, 0, 4) as $line) {
            $compiler->text($line, 50, $line_y, 'F1', 8, [0.267, 0.251, 0.235]);
            $line_y -= 11;
        }

        // -------------------------------------------------------------
        // 6. Sign-off & Audit Trail Box (Y: 215 to 320, height 105pt)
        // -------------------------------------------------------------
        $foot_y = 215;
        $foot_h = 105;
        $compiler->rect(36, $foot_y, 540, $foot_h, $bg_gray_rgb, $border_gray_rgb, 1.0);

        // Left signature block
        $compiler->text(__('AUTHORIZED CHARITY REPRESENTATIVE', 'shotgun-golf-pro'), 48, $foot_y + 88, 'F2', 7.5, $light_slate_rgb);
        $compiler->text(substr($org_name, 0, 45), 48, $foot_y + 74, 'F2', 10, $dark_rgb);
        $compiler->text(__('Tournament Organizing Committee & Board of Directors', 'shotgun-golf-pro'), 48, $foot_y + 62, 'F1', 8.5, $slate_rgb);
        $compiler->line(48, $foot_y + 44, 260, $foot_y + 44, $slate_rgb, 0.75);
        $compiler->text(__('Authorized Officer Signature & Date', 'shotgun-golf-pro'), 48, $foot_y + 32, 'F1', 7.5, $light_slate_rgb);

        // Right audit verification block
        $audit_hash = strtoupper(substr(md5($rec_no . $donor . $gross . $deduct), 0, 16));
        $compiler->text(__('AUDIT TRAIL & SYSTEM VERIFICATION', 'shotgun-golf-pro'), 318, $foot_y + 88, 'F2', 7.5, $light_slate_rgb);
        $compiler->text(
            sprintf(
                /* translators: %s: audit hash verification ID */
                __('Verification ID: SGP-TX-%s', 'shotgun-golf-pro'),
                $audit_hash
            ),
            318,
            $foot_y + 74,
            'F4',
            8.5,
            $dark_rgb
        );
        $compiler->text(
            sprintf(
                /* translators: %s: recorded MySQL timestamp string */
                __('Recorded Timestamp: %s', 'shotgun-golf-pro'),
                current_time('mysql')
            ),
            318,
            $foot_y + 62,
            'F4',
            7.5,
            $slate_rgb
        );
        $compiler->text(__('Software Engine: Shotgun Golf Pro (Institutional Edition)', 'shotgun-golf-pro'), 318, $foot_y + 50, 'F1', 8, $slate_rgb);
        $compiler->text(__('Retain this official electronic PDF record for IRS tax substantiation.', 'shotgun-golf-pro'), 318, $foot_y + 38, 'F2', 7.5, $primary_rgb);

        // -------------------------------------------------------------
        // Bottom Footer Line (Y: 195)
        // -------------------------------------------------------------
        $bottom_note = sprintf(
            /* translators: 1: receipt number, 2: event title */
            __('Official 501(c)(3) Quid Pro Quo Tax Substantiation  |  Form 1040 Schedule A Compliance  |  Order #%1$s  |  %2$s', 'shotgun-golf-pro'),
            (string) $rec_no,
            substr($event_title, 0, 35)
        );
        $compiler->text($bottom_note, 36, 195, 'F1', 7.5, $light_slate_rgb, 'center', 540);

        return $compiler->compile();
    }

    /**
     * Convert hex color string to normalized RGB array (0.0 to 1.0)
     */
    public static function hex_to_rgb(string $hex): array {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6) {
            return [0.071, 0.243, 0.145]; // Fallback Masters Pine
        }
        return [
            round(hexdec(substr($hex, 0, 2)) / 255.0, 3),
            round(hexdec(substr($hex, 2, 2)) / 255.0, 3),
            round(hexdec(substr($hex, 4, 2)) / 255.0, 3),
        ];
    }
}

/**
 * Lightweight PDF 1.4 Low-Level Vector Stream Builder
 */
class WP_Charity_Golf_PDF_Stream {
    private string $stream = '';
    private array $font_resources = [];

    public function __construct() {
        $this->font_resources = [
            'F1' => '/Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding',
            'F2' => '/Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding',
            'F3' => '/Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding',
            'F4' => '/Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding',
        ];
    }

    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lw = 1.0, ?array $dash = null): void {
        $cmd = '';
        if ($dash) {
            $cmd .= sprintf("[%d %d] %d d\n", (int) $dash[0], (int) $dash[1], (int) $dash[2]);
        } else {
            $cmd .= "[] 0 d\n";
        }
        $cmd .= sprintf("%.2f w\n", $lw);

        $mode = '';
        if ($fill && $stroke) {
            $cmd .= sprintf("%.3f %.3f %.3f rg\n", $fill[0], $fill[1], $fill[2]);
            $cmd .= sprintf("%.3f %.3f %.3f RG\n", $stroke[0], $stroke[1], $stroke[2]);
            $mode = 'B';
        } elseif ($fill) {
            $cmd .= sprintf("%.3f %.3f %.3f rg\n", $fill[0], $fill[1], $fill[2]);
            $mode = 'f';
        } elseif ($stroke) {
            $cmd .= sprintf("%.3f %.3f %.3f RG\n", $stroke[0], $stroke[1], $stroke[2]);
            $mode = 'S';
        }

        if ($mode) {
            $cmd .= sprintf("%.2f %.2f %.2f %.2f re %s\n", $x, $y, $w, $h, $mode);
            $this->stream .= $cmd;
        }
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $stroke, float $lw = 1.0, ?array $dash = null): void {
        $cmd = '';
        if ($dash) {
            $cmd .= sprintf("[%d %d] %d d\n", (int) $dash[0], (int) $dash[1], (int) $dash[2]);
        } else {
            $cmd .= "[] 0 d\n";
        }
        $cmd .= sprintf("%.2f w\n", $lw);
        $cmd .= sprintf("%.3f %.3f %.3f RG\n", $stroke[0], $stroke[1], $stroke[2]);
        $cmd .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $x1, $y1, $x2, $y2);
        $this->stream .= $cmd;
    }

    public function text(string $text, float $x, float $y, string $font = 'F1', float $size = 10.0, array $rgb = [0, 0, 0], string $align = 'left', float $max_w = 0.0): void {
        if ($align === 'right' && $max_w > 0.0) {
            $w = $this->estimate_text_width($text, $font, $size);
            $x = $x + $max_w - $w;
        } elseif ($align === 'center' && $max_w > 0.0) {
            $w = $this->estimate_text_width($text, $font, $size);
            $x = $x + ($max_w - $w) / 2.0;
        }

        $escaped = $this->escape_pdf_str($text);
        $cmd  = "BT\n";
        $cmd .= sprintf("%.3f %.3f %.3f rg\n", $rgb[0], $rgb[1], $rgb[2]);
        $cmd .= sprintf("/%s %.2f Tf\n", $font, $size);
        $cmd .= sprintf("%.2f %.2f Td\n", $x, $y);
        $cmd .= "({$escaped}) Tj\n";
        $cmd .= "ET\n";
        $this->stream .= $cmd;
    }

    public function wrap_text(string $text, float $max_width, string $font = 'F1', float $size = 10.0): array {
        $words = preg_split('/\s+/', $text);
        $lines = [];
        $cur   = '';

        foreach ($words as $word) {
            $test = ($cur === '') ? $word : ($cur . ' ' . $word);
            $w    = $this->estimate_text_width($test, $font, $size);
            if ($w <= $max_width) {
                $cur = $test;
            } else {
                if ($cur !== '') {
                    $lines[] = $cur;
                }
                $cur = $word;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }
        return $lines;
    }

    public function estimate_text_width(string $text, string $font, float $size): float {
        $len = strlen($text);
        $factor = ($font === 'F2' || $font === 'F4') ? 0.56 : 0.52;
        if ($font === 'F3' || $font === 'F4') {
            $factor = 0.60;
        }
        return (float) ($len * $size * $factor);
    }

    public function escape_pdf_str(string $str): string {
        $str = str_replace('\\', '\\\\', $str);
        $str = str_replace('(', '\\(', $str);
        $str = str_replace(')', '\\)', $str);
        return $str;
    }

    public function compile(): string {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';

        $font_refs = '';
        $next_id   = 5;
        foreach ($this->font_resources as $k => $fdef) {
            $font_refs .= "/{$k} {$next_id} 0 R ";
            $objs[$next_id] = '<< ' . $fdef . ' >>';
            $next_id++;
        }

        $objs[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << ' . $font_refs . '>> >> >>';

        $stream_len = strlen($this->stream);
        $objs[4]    = '<< /Length ' . $stream_len . " >>\nstream\n" . $this->stream . "\nendstream";

        $out     = "%PDF-1.4\n";
        $offsets = [];
        ksort($objs);
        foreach ($objs as $id => $obj) {
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $obj . "\nendobj\n";
        }

        $xref_offset = strlen($out);
        $count       = count($objs) + 1;
        $out        .= "xref\n0 " . $count . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $out .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\nstartxref\n" . $xref_offset . "\n%%EOF\n";

        return $out;
    }
}

