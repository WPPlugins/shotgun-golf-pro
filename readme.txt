=== Shotgun Golf Pro — Tournament Command Center & Operations Kiosk ===
Contributors: blastedcoders
Tags: golf, tournament, charity, scramble, event management
Requires at least: 6.0
Tested up to: 7.2
Stable tag: 2.9.3
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Charity golf tournaments, mobile cart scoring, TV leaderboards, tiered sponsorships, and volunteer check-in kiosks.

== Description ==

**Shotgun Golf Pro** is the all-in-one tournament management system engineered specifically for charity golf scrambles, foundation outings, school booster clubs, and alumni associations.

Most charity golf outings raise $15,000 to $100,000+ in a single day, but organizers are often forced to choose between third-party SaaS platforms that take **5% to 10% platform cuts** off gross proceeds or messy paper clipboards and fragile spreadsheets.

Shotgun Golf Pro turns any WordPress site into a private tournament command center: retain every dollar of donor proceeds with 0% platform cuts, project executive-grade corporate sponsorship tiers, run volunteer check-in from iPads in under 30 minutes, provide live mobile hole-by-hole scoring on golf carts, broadcast real-time television leaderboards to clubhouse displays, and export 1-click manifests for your head golf professional.

### ⛳ Key Tournament Features

* **0% Platform Fees:** Connect your own Stripe or PayPal merchant accounts. Zero platform commissions or per-player ticketing cuts. Standard payment processing applies directly to your merchant account (or donors can cover fees at checkout).
* **Live Hole-by-Hole Mobile Scoring:** Zero-install mobile web scorecard (`?sgp_scorecard=1`) accessible via cart QR codes. Large 56px touch targets, quick score chips (Birdie, Par, Bogey), outdoor daylight Sun Mode, and offline `localStorage` synchronization for distant fairway dead zones.
* **Clubhouse Television Broadcast Leaderboard:** Fullscreen 1080p and 4K television broadcast layout (`?sgp_leaderboard={id}&tv=1`) with pinned Top 5 podium cards, smooth carousel pagination for field scores, sponsor marquee branding, and 20-second low-overhead ETag background polling.
* **USGA Retrogression Tie-Breaker & Podium Certification:** 1-click director certification applying standard USGA scramble tie-breakers (Back 9, Last 6, Last 3, Hole 18, and Putts), automatically populating 1st, 2nd, and 3rd place champion podiums.
* **18-Hole Course Par & Yardage Matrix:** Interactive 18-hole course scorecard editor with customizable par (3–6), handicap index, and yardage with 1-click Par 72 preset.
* **Tiered Corporate Sponsorships:** Bundled packages (Title, Gold, Silver, Bronze, Team Foursome, Individual Golfer) with player slots, company logo showcase, and custom perk allocations.
* **Mulligan & Raffle Super Ticket Upsell:** High-converting in-modal upsell card directly in the registration checkout flow.
* **Donor Covers Processing Fee Offset:** Optional 3% fee offset checkbox allowing generous donors to cover credit card processing costs.
* **Event-Day Volunteer Check-In Kiosk:** Dedicated tablet kiosk mode protected by a 4-digit volunteer passcode. Search golfers instantly, assign shotgun starting holes (1A–18B), and monitor morning arrival velocity in real time.
* **Contactless QR FastPass:** Camera-based QR check-in terminal with targeting crosshairs, animated laser scanline, and audio chime.
* **"Manage My Foursome" Captain Magic Links:** Secure 32-character tokenized self-service portal allowing captains to update player names, handicaps, polo shirt sizes, and dietary needs up to 48 hours before tee time without creating WordPress accounts.
* **1-Click Clubhouse Manifests:**
  * **Cart Scorecards Manifest:** Printable roster with starting holes, cart assignments, and direct mobile scoring links for carts.
  * **Pro Shop Cart Manifest & Catering Summary:** Cart pairings, player names, handicaps, starting holes, and aggregate banquet dietary counts.
  * **Tee Sign & Banner List:** Company names, sponsor tiers, and vector logo URLs for print shop hand-off.
  * **Treasurer Financial Audit:** Quid pro quo IRS Section 170(f)(8) 501(c)(3) tax deduction calculations.
* **Universal Builder Compatibility:** 100% builder-agnostic. Runs seamlessly on standard WordPress block themes, classic themes, and visual page builders (Oxygen, Breakdance, Elementor, Bricks).

== External Services ==

This plugin integrates with third-party payment gateways to allow tournament directors to process registration and sponsorship fees directly into their own merchant accounts with 0% platform cuts:

* **Stripe (Stripe, Inc.):**
    * **Purpose:** Enables secure direct credit card, debit card, Apple Pay, and Google Pay processing during attendee tournament registration and sponsorship checkout.
    * **When Data is Sent:** When a tournament registrant or sponsor submits payment via credit card or digital wallet on the checkout modal.
    * **Data Transmitted:** Purchaser name, billing email, payment intent amount, currency, and temporary payment token. No raw payment card numbers or sensitive CVV codes are ever stored on or transmitted to your WordPress database.
    * **Endpoints Called:** 
        * `https://js.stripe.com/v3/` (Frontend Stripe.js script loaded to tokenize payment credentials securely within an isolated iframe).
        * `https://api.stripe.com/v1/` (Server-to-server API requests executed to create PaymentIntents and verify settlement status).
    * **Legal Documentation:** [Stripe Terms of Service](https://stripe.com/legal/consumer) | [Stripe Privacy Policy](https://stripe.com/privacy)

* **PayPal (PayPal Holdings, Inc.):**
    * **Purpose:** Enables digital wallet processing (PayPal, Venmo, Pay in 4) directly to the tournament director's PayPal merchant account.
    * **When Data is Sent:** When an attendee or sponsor selects PayPal as their preferred checkout method.
    * **Data Transmitted:** Order total amount, currency, tournament order identifier, and transaction authorization token.
    * **Endpoints Called:** 
        * `https://www.paypal.com/sdk/js` (Frontend PayPal JavaScript SDK loaded to render Smart Payment Buttons).
        * `https://api.paypal.com` or `https://api-m.sandbox.paypal.com` (Server-to-server REST API requests executed to authorize and capture orders).
    * **Legal Documentation:** [PayPal User Agreement](https://www.paypal.com/us/legalhub/useragreement-full) | [PayPal Privacy Statement](https://www.paypal.com/us/legalhub/privacy-full)

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/shotgun-golf-pro` directory, or install directly through the WordPress plugins screen.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Launch the **Shotgun Golf Pro Quick-Start Wizard** under the WordPress admin menu to configure your tournament details, pricing presets, and payment settings.
4. Add the `[golf_tournament]` shortcode or the **Shotgun Golf Pro** block to any page to publish your tournament portal.

== Frequently Asked Questions ==

= Does Shotgun Golf Pro charge transaction fees on donations or registrations? =
No. Shotgun Golf Pro never takes a percentage cut of your registrations or sponsorships. Payments go directly to your Stripe or PayPal account under standard merchant rates.

= Can volunteers use their personal iPads or Android tablets on tournament morning? =
Yes. The volunteer kiosk runs in any standard mobile or tablet web browser. Simply load your tournament URL with `?standalone=1` (e.g. `yoursite.com/golf-dashboard/?standalone=1`) and enter your 4-digit staff passcode.

= How do team captains enter their foursome roster if they don't know all player names yet? =
Captains can register and pay immediately. Shotgun Golf Pro generates a unique, passwordless "Magic Link" sent via email, allowing captains to update player names, emails, handicaps, shirt sizes, and dietary preferences anytime up to 48 hours before tee time.

= How does Live Mobile Scoring work for golfers on the course? =
Each cart receives a dedicated QR code or link (`?sgp_scorecard=1&token=...`) that opens a lightweight, zero-install mobile web scorecard. Scores entered by golfers are stored in offline `localStorage` and automatically sync to the server when connected.

= Are charitable 501(c)(3) receipts generated automatically? =
Yes. Shotgun Golf Pro calculates the IRS Section 170(f)(8) Quid Pro Quo tax substantiation (Total Paid minus Fair Market Value of greens fees, cart, and banquet lunch) and includes official legal receipt wording in donor confirmation emails.

== Screenshots ==

1. **Public Tournament Landing Page:** Responsive countdown clock, tiered sponsorship cards, schedule agenda, and corporate sponsor showcase.
2. **Registration & Super Ticket Modal:** Multi-step player checkout with donor fee offset and in-modal Super Ticket upsell.
3. **Morning Check-In Operations Kiosk:** Dedicated volunteer tablet terminal with player search and shotgun starting hole assignments.
4. **Live Mobile Cart Scorecard:** Daylight-optimized mobile web app for hole-by-hole scoring with offline synchronization.
5. **Clubhouse Television Broadcast:** Fullscreen 1080p/4K TV broadcast leaderboard with rotating field carousels and sponsor marquee.
6. **Captain's Self-Service Roster Portal:** Passwordless roster manager for handicaps, polo sizes, and banquet dietary requirements.
7. **Clubhouse Manifest Exports:** 1-click CSV reports for the golf pro shop, cart scorecards, and sign printer.

== Changelog ==

= 2.9.3 =
* Security: Restricted destructive and configuration Abilities API actions (`get-settings`, `update-settings`, `seed-demo`, `reset-demo`) strictly to WordPress Administrators (`manage_options`) and redacted Stripe/PayPal secrets and staff PIN from API output.
* Security: Applied shared 5-attempt / 15-minute IP brute-force lockout to `x-golf-kiosk-pin` / `kiosk_pin` verification on Live Scoring REST routes.
* Security: Added Stripe/PayPal transaction replay protection (`409 Conflict`) and server-side PayPal captured amount verification (`WP_Charity_Golf_PayPal::get_order()`).
* Security: Hardened `get_client_ip()` against spoofed proxy headers (`X-Forwarded-For` / `CF-Connecting-IP`) and added `SameSite=Lax` to kiosk session cookies.
* Fix: Restored public sponsor logo uploads during checkout (`POST /golf/v1/upload-logo`) with strict `wp_rest` nonce, rate limiting, and MIME validation.
* Fix: Added tournament stats cache invalidation in `handle_stripe_webhook()` and achieved 0 Errors / 0 Warnings on WordPress Plugin Check.

= 2.9.2 =
* WordPress 7.2 & PHP 8.6 Compatibility: Verified against WordPress 7.2-RC3 and updated `Tested up to: 7.2`.
* Abilities API Hardening: Added `'default' => []` to optional-input ability schemas, normalized nullable inputs, and returned `WP_Error` on missing active events for WP 7.2 strict input validation.
* PHP 8.5 / 8.6 Deprecation Fixes: Removed deprecated `finfo_close()` in logo upload MIME validation and replaced deprecated `imagedestroy()` with `unset($im)` in PDF receipt rendering.
* Block Registration Fix: Fixed `WP_Charity_Golf_Blocks::init()` registration timing so all 7 PHP-only blocks and 5 block patterns register reliably during `init`, and removed duplicate pattern calls.
* jQuery 4 Preparation: Replaced deprecated `jQuery(document).ready(...)` and `.focus()`/`.select()` shorthands in admin scripts.

= 2.9.1 =
* Fix: Adjusted `assets/images/demo-foundation-crest.svg` (`360x68` explicit viewBox/dimensions, fallback-safe text sizing, and `&#8226;` entity encoding) to prevent right-edge text clipping across browsers.
* Fix: Added `?ver=` plugin version cache-busting to bundled demo logo URLs returned by `WP_Charity_Golf_CPT::get_organization_logo()`.

= 2.9.0 =
* Tee Sheet & Starting Hole Assignment Blast: Added Dispatch Preview modal on Roster & Check-In desk, per-player Cart A/B & Partner assignment, Morning Itinerary block, 1-click Live Mobile Scorecard CTA, and per-team delivery status tracking badges (Closes #11).
* Post-Tournament Thank You & Final Leaderboard Summary: Added automated stewardship email generator and 1-click bulk dispatch under Scores & Awards featuring total charitable funds raised, certified podium & contest winners, Photo Gallery URL CTA, impact highlight, and Title/Platinum/Gold corporate sponsor recognition strip (Closes #12).
* Custom Hero Background Course Photo & Contrast Overlay Controls: Upload custom golf course photography with adjustable dark overlay opacity (40% - 85%) for crisp typography contrast (Closes #66).
* Embedded Raster Organization Logo & Authorized Signature on PDF Tax Receipts: Embed PNG/JPEG organization logos and authorized officer signatures directly into downloadable 501(c)(3) PDF tax receipts with automatic SVG fallback (Closes #67).
* Title Sponsor Co-Branding Lockup (Pro): Automatically render a "Presented by [Title Sponsor]" dual-crest header across the Hero banner, Volunteer Kiosk, Captain Portal, Live TV Leaderboard, and tournament emails (Closes #68).
* Organization Logo Spacing & Guidance: Widened SVG crest viewport and expanded logo display dimensions across public and kiosk headers.

= 2.8.0 =
* Major Feature: Dynamic Custom Add-Ons, Contests & Perks Builder: Create unlimited standalone checkout add-ons (Mulligans, 50/50 Raffles, Putting Contests, Extra Banquet Dinner Tickets, T-Shirts) with quantity counters, opt-in checkboxes, maximum quantity caps, check-in ledger tracking, and post-checkout 1-click 501(c)(3) PDF tax receipt downloads.
* Reordering Controls: Added intuitive Move Up (↑) and Move Down (↓) buttons with real-time DOM re-indexing for Package Tiers and Custom Add-Ons in the Packages & Pricing builder.
* Registration Cutoff & Status Enforcement: Added automated registration cutoff enforcement based on the roster deadline or event status (Completed / Closed), rendering on-brand notice banners and disabled button states across the frontend grid and securing Stripe, PayPal, and Check checkout REST endpoints.
* Per-Package Sponsorship Inventory Limits: Added customizable spot limits (max_qty) per package/sponsorship tier with dynamic scarcity badges ("Only 1 Spot Remaining", "All Sponsorship Spots Claimed") and server-side sold-out protections.
* Organization & Tournament Logo Uploader: "Upload Once, Brand Everywhere" integration with 1-click WordPress Media Library uploader and live preview across Command Center, CPT Editor, and Settings, seamlessly branding the Public Tournament Hero, Registration Checkout Modal, Volunteer Tablet Kiosk, Captain Portal, and all 7 HTML emails.
* UI & Accessibility Enhancements: High-contrast modal back buttons (11.9:1 ratio), dynamic wizard step indicators for non-player sponsors, and tabular numeric spacing for stable, jitter-free countdown timers with ample padding for 3-digit days.

= 2.7.0 =
* Tiered Architecture & Freemius Preprocessor Integration: Configured official Freemius preprocessor directives (`__premium_only` and `@fs_premium_only`) to deliver a 100% WordPress.org Guideline 5 & 6 compliant Free Starter build alongside the full commercial Pro distribution.
* Pro Tier Gating: Added `Shotgun_Pro_Gate::can_use_pdf_receipts()` gate for Official IRS 501(c)(3) Native PDF 1.4 Tax Receipt attachments and downloads, while keeping all 8 branded HTML tournament emails and the Email Templates preview tool in the Free Starter tier.
* Demo Sandbox Support: Added `SHOTGUN_PRO_DEMO_MODE` support in `Shotgun_Pro_Gate` for live interactive sandbox evaluation environments.
* Automated CI/CD Pipeline: Updated WordPress.org SVN deployment workflow to automatically unpack and verify the Freemius-preprocessed `shotgun-golf-pro__free.zip` artifact.

= 2.6.0 =
* Major Feature: Native PDF 1.4 Vector Tax Receipt Engine: Zero-dependency compiler generating official IRS-compliant 501(c)(3) Quid Pro Quo tax receipts in < 2ms without third-party vendor bloat (Closes #65).
* Automated PDF Email Attachments: Automatically generates and attaches the official PDF tax receipt to donor confirmation and check-cleared emails.
* Self-Service Captain Portal Download: Donors and captains can download their official tax receipt PDF anytime directly from their private Captain Portal.
* Administrative Tools: 1-click PDF download row action in Registrations table, Registration details metabox, and Email Templates preview console.
* Standards & Compliance: Achieved 100% compliance with official WordPress Plugin Check (PCP) with 0 Errors and 0 Warnings.

= 2.5.0 =
* Major Enhancement: Institutional 501(c)(3) Quid Pro Quo Tax Receipt HTML email template engine meeting IRS § 170(f)(8) & § 6115 requirements (#64).
* Cross-Client Compatibility: Outlook-bulletproof table architecture with MSO conditionals, VML buttons, and auto-generated plain text multipart.
* Print & Accounting Ready: Embedded @media print rules for crisp monochrome physical printing and PDF archiving directly from email clients.
* Brand & Logo Controls: Added Organization Logo URL setting with org-first visual hierarchy (Masters Pine & Championship Gold accents).
* Email Template Previewer: Interactive preview console with live "Send Test to Me" test-dispatch tool under Settings -> Email Templates.
* Bug Fix: Resolved latent post_type bug in check-cleared receipts and admin "Resend Tax Receipt" AJAX handler.
* Modernized Calendar Integration: Updated email calendar block to bulletproof table markup.
* Admin Menu Optimization: Reordered back-end menus to follow the natural tournament lifecycle with subtle section dividers.
* Dashboard UI: Redesigned tournament command center header card into balanced 2-row layout.
* Slug Standardization: Normalized canonical handles and slugs to shotgun-golf-pro.

= 2.4.1 =
* Official WordPress.org Review & Standards Compliance:
  - Achieved 100% compliance with official WordPress Plugin Check (PCP) and PHPCS rules with 0 Errors and 0 Warnings across all plugin modules.
  - Enforced strict `wp_unslash()` and explicit type casting/sanitization across all `$_POST`, `$_GET`, and `$_SERVER` parameters.
  - Hardened nonces, permissions, and staff passcode authorization across admin AJAX handlers, foursome captain portal, and REST endpoints.
  - Scoped tournament registration, sponsor, and active event database queries to eliminate slow query warnings.
  - Implemented comprehensive output escaping (`esc_html`, `esc_attr`, `esc_url`) and local variable prefixing across volunteer kiosk, TV leaderboard, and scorecard canvases.
  - Conditionally registered external Stripe and PayPal scripts to only load when online payments are enabled with valid credentials.

= 2.4.0 =
* Major Feature: Tournament Apparel & Banquet Catering Preferences:
  - Added tournament apparel configuration modes: Complimentary Sizing (`included`), Per-Golfer Add-On (`addon`) with customizable item title and pricing, or complete omission (`none`).
  - Added Banquet Catering Dietary Collection toggle allowing tournament directors to enable or disable dietary preferences.
  - Dynamic checkout wizard integration with live subtotal calculation, fee offset adjustments, and Step 4 Order Review line items.
  - Automatic synchronization with attendee confirmation emails, director alerts, and Captain Roster Management portal.
* Mobile UX & Viewport Polish:
  - Optimized mobile navigation and layout ergonomics across iOS and Android viewports (Issues #27, #28, #29).
* Quality & Verification:
  - Added end-to-end automated pre-tournament registration pipeline tests with 47 comprehensive validation assertions.
* Security & Standards Hardening:
  - Required manage permissions for `/get-tournament-stats` Abilities API endpoint to protect sensitive financial totals.
  - Removed legacy JavaScript objects (WPGolfAdmin, WPGolfData) and sgp_fs shims in favor of shotgun_pro_* naming.
  - Staged official WordPress.org directory assets (banners and icons) in `assets/wporg/` while strictly excluding them from the distributable release ZIP.
* Updated plugin Author to "Shotgun Golf Pro" with primary link to `shotgungolfpro.com`.

= 2.3.0 =
* Major Feature: Automated RFC 5545 iCal & Google Calendar (.ics) Dispatch: Enclosed invite.ics on registration receipts, and 1-click "Add to Google Calendar", "Apple Calendar", and "Outlook" buttons on confirmation modals, emails, and Captain Portal.
* Major Feature: Automated 501(c)(3) Charitable Tax Receipt Dispatch for Offline Check & Wire Remittances with IRS Section 170(f)(8) Quid Pro Quo substantiation and check clearance tracking.
* Added Admin Registration List check number display and 1-click "Resend Tax Receipt" AJAX action.
* Added Tournament Edit Registration metabox controls for Check # / Reference, Payment Status synchronization, and on-save receipt dispatch.
* Added Operations Kiosk check payment status badge (`$ Check Due` vs `$ Paid (Check #...)`).
* Added Self-Service Operations Kiosk PIN Reset & Retrieval with organizer authentication.
* Added Anti-Spam Registration Protection: honeypot trap field and IP-based rate limiting.

= 2.2.0 =
* Major Feature: Live Hole-by-Hole Mobile Scoring web app (`?sgp_scorecard=1`) with offline `localStorage` queue and Sun Mode.
* Major Feature: 1080p and 4K Clubhouse Television Broadcast Leaderboard (`?sgp_leaderboard={id}&tv=1`) with pinned Top 5 podium cards, rotating field carousel, and 20-second ETag caching.
* Added USGA Retrogression tie-breaking engine (Back 9, Last 6, Last 3, Hole 18, Putts) with automatic podium certification.
* Added Director Live Scoring Controls to Operations Kiosk (Open/Close/Certify and Hole Score Override modal).
* Added Course 18-Hole Par & Yardage Matrix metabox with Par 72 preset.
* Added Cart Scorecards CSV manifest with direct mobile scoring links.

= 2.1.1 =
* Standardized release artifact as single production package `shotgun-golf-pro.zip`.
* Updated Freemius SDK integration wrapper with automated free/paid deactivation flow.
* Configured sandbox and live checkout links for Single Site, Club, and Agency plans.
* Refined customer-facing copy for volunteer tablet kiosk mode across all pages.

= 2.1.0 =
* Confirmed commercial branding as Shotgun Golf Pro (`shotgungolfpro.com`).
* Added Mulligan & Raffle Super Ticket in-checkout upsell bundles.
* Added Mandatory Tournament Liability & Cart Safety Waiver verification.
* Added Golfer Dietary Needs (Standard, Vegetarian, Vegan, Gluten-Free, Allergies) with aggregate banquet catering summary.
* Added Dynamic Tournament Color Palette Pickers (Primary & Championship Gold).
* Upgraded confirmation emails to responsive branded HTML receipts with IRS §170(f)(8) Quid Pro Quo tax substantiation.

= 2.0.0 =
* Added Dual Online Payment Gateways (Stripe + PayPal) and Offline Check fallback.
* Added Donor Covers Processing Fee Offset calculation.
* Added Freemius commercial licensing engine.

= 1.2.1 =
* Complete security audit, MIME upload restrictions, and rate-limiting.
* Zero-dependency native Stripe HTTP API client.
* Timezone-aware 48-hour print lockout for Captain Magic Links.

== Upgrade Notice ==

= 2.9.3 =
Important security and maintenance release hardening Abilities API permissions, Live Scoring PIN rate limiting, Stripe/PayPal replay and amount verification, SameSite kiosk cookies, and fixing public sponsor logo uploads during checkout. Recommended for all sites.

= 2.9.2 =
Full WordPress 7.2 and PHP 8.6 compatibility release with Abilities API strict-input hardening, PHP 8.5/8.6 deprecation cleanup, PHP-only block registration fix, and jQuery 4 preparation.

= 2.9.1 =
Patch release fixing SVG clipping on the demo organization crest logo across fallback browser fonts and adding `?ver=` cache-busting for bundled logo assets.

= 2.9.0 =
Major branding and tournament operations release adding Starting Hole Tee Sheet Blasts with Live Mobile Scorecard access, Post-Tournament Thank You & Leaderboard Summaries, Custom Hero Course Backgrounds, Embedded Raster Logos & Signatures on PDF Tax Receipts, and Title Sponsor Co-Branding.

= 2.8.0 =
Major feature release adding the Dynamic Custom Add-Ons & Contests Builder, Package & Add-On Reordering Controls, Registration Deadline & Status Enforcement, Sponsorship Spot Limits (max_qty), and the Organization Logo Uploader across Hero, Kiosk, Modal, and Emails.

= 2.7.0 =
Updates Freemius Free Starter and Pro tier architecture, adds Pro gating for automated PDF 1.4 tax receipt attachments, and synchronizes WordPress.org and Freemius release pipelines.

= 2.6.0 =
Major feature release adding the zero-dependency Native PDF 1.4 Tax Receipt engine with automatic email attachments and self-service downloads for 501(c)(3) tournament donations. Highly recommended for all charity tournaments.

= 2.5.0 =
Features the new institutional email template engine, IRS-compliant 501(c)(3) quid pro quo tax receipts, email preview/test tools, and critical check-cleared receipt bug fixes. Recommended for all tournaments.

= 2.4.1 =
Maintenance release resolving all official WordPress Plugin Check (PCP) and PHPCS standards warnings, hardening input sanitization, nonce verification, and conditional external asset loading.

= 2.4.0 =
Adds tournament apparel configuration modes (Complimentary, Add-On with custom pricing, or None), banquet dietary preferences toggle, mobile registration improvements, and updated plugin brand metadata.

= 2.3.0 =
Adds automated iCal & Google Calendar (.ics) dispatch, automated 501(c)(3) tax receipt emailing for offline check payments, WP Admin check clearance controls, kiosk PIN retrieval, and registration anti-spam protections.

= 2.2.0 =
Major release introducing Live Hole-by-Hole Mobile Cart Scoring, 4K Clubhouse Television Leaderboard, USGA retrogression tie-breaking, and 18-hole course scorecard management.

= 2.1.1 =
Maintenance and commercial release with Freemius plan checkout integration and volunteer tablet kiosk mode copy refinements.
