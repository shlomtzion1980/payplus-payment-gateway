# Changelog

All notable changes to this project will be documented in this file.

## [8.4.2]  - 12-24-2026 - (Clint)

- Fix       - Checkout "Other ID for invoice" (classic and Blocks): only a valid Israeli ID / company number is accepted. Spaces, dashes and dots are allowed and the number is saved as 9 digits (e.g. `0465443356` → `465443356`). An invalid number stops the checkout with a message on the field instead of failing at PayPlus with `vat-id-not-valid`. An empty field still falls back to the regular ID.
- Fix       - Payment page reuse: changing the "Other ID for invoice" or "Name on invoice" now creates a new payment page with the new details, instead of reusing the previous page for up to 30 minutes.

## [8.4.1]  - 12-24-2026 - (Eastwood)

- Fix       - Blocks checkout: the PayPlus payment method logos (credit card, bit, Google Pay, MULTIPASS, Embedded) now show on mobile. WooCommerce hides the payment method label icon on narrow checkouts, so the logo is now shown next to the label instead.
- Fix       - Product Syncer: on "Sync now" from PayPlus, the products file is sent only after PayPlus finishes importing the categories (up to 15 minutes, then it is sent anyway), so products are linked to their categories. "Send all products now" sends the categories first as well.
- Fix       - Product Syncer: a product change saved in wp-admin is now sent to PayPlus right away, instead of waiting for the next admin page load or save.
- Tweak     - Product Syncer defaults: all "Events from PayPlus" (stock, orders, transactions) are on and "Update stock from" is Transactions until the settings are saved, and "Automatically send product and category changes" is turned on after a successful connect. Saved settings are kept.

## [8.4.0]  - 12-20-2026 - (Donald)

- Security  - Order page "Get PayPlus Data": the page request UID history only accepts and shows PayPlus UIDs (UUID format). A value sent from the browser to the Hosted Fields payment handler that is not a PayPlus UID is ignored and logged, existing non-UID entries are no longer listed, and the UID selection window shows every value as plain text. Payment handling, statuses, hooks and emails are unchanged. (Reported by dohashelby - Sejong Univ. via Wordfence, CVE-2026-158010)
- Tweak     - Order page "Get PayPlus Data": choosing a page request UID in the selection window now checks that exact UID with PayPlus instead of the UID from the last callback, so unpaid attempts (e.g. an unfinished Embedded or Google Pay page) no longer show as approved. The "Use" button keeps the window open and marks the row red with a "no approved payment found" message when nothing was approved, and reloads the page only on success.
- Tweak     - Storefront performance: the Alertify script and stylesheet now load only on the classic checkout and order-pay pages, where the popup iFrame uses them, instead of on every page of the store (home, shop, product, cart and the Blocks checkout).
- Feature   - Security monitor (hack detection), off by default. Turn it on with the new "Security monitor (hack detection)" setting to get: a "PayPlus Security Scan" page with a "Scan now" button and a daily background scan look for card-skimming loaders (including blockchain "EtherHiding" loaders) in the database, WordPress core files that differ from the official checksums, PHP files in uploads, backdoor code in sensitive files (mu-plugins, wp-config.php, .htaccess, .user.ini, theme functions.php), new administrator accounts and, on manual scans, WordPress.org plugins whose files differ from the official release. A small watchdog on the checkout and order-pay pages reports card fields outside the payment iFrame and calls to blockchain nodes. Serious findings show a warning to store managers in wp-admin. It only reports: nothing is changed or deleted and nothing is sent to PayPlus.
- Tweak     - Product Syncer: the PayPlus App Integration now uses `integration.payplus-dev.co` in test mode and `integration.payplus.co.il` in live mode.
- Fix       - Order view: prevented an "Undefined array key" PHP warning when showing an Invoice+ error whose response has no `error` field.

## [8.3.9]  - 12-16-2026 - (Play)

- Fix       - Blocks checkout: billing details typed or autofilled right after the checkout loads are no longer erased. The payment-method sync used for the J5 "Weight Estimate" fee now runs only on stores that use that fee, and refreshes the totals only when the fee line has to appear or disappear, sending the address as typed instead of reloading it from the server.
- Tweak     - WooCommerce compatibility: declared support for High-Performance Order Storage (HPOS) and the Cart & Checkout blocks, and restored the `WC requires at least` / `WC tested up to` headers (tested up to WooCommerce 11.3).
- Fix       - Admin settings: prevented a possible PHP fatal error ("Cannot redeclare payplus_hide()") when more than one PayPlus gateway's settings are rendered in the same request.
- Tweak     - The admin "ID \ VAT Number" order field is saved through the HPOS-aware order meta handler.

## [8.3.8]  - 12-13-2026 - (Craft)

- Security  - Payment return URL (`?wc-api=payplus_gateway`): the redirect to the order-received page includes the order key only when the request belongs to the order (a per-order return token on the plugin's success URL, the checkout session, the logged-in customer, or a payment page created for that order). Other requests are sent to the order-received page without the key, so WooCommerce asks for the order email before showing order details. Payment handling, statuses, hooks and emails are unchanged. (Reported by Mike Reavey)
- Fix       - "Prevent duplicate payment complete": the order re-read after the status lock now also clears WooCommerce's HPOS Data Caching copy (`orders_data`), so a second request (e.g. callback and Hosted Fields completion arriving together) sees the order is already paid and no longer runs `payment_complete()` a second time. Stores without HPOS Data Caching are unaffected.
- Feature   - Product Syncer replaced by the PayPlus App Integration: Connect logs in with the plugin's API key and secret key, installs the app and registers the selected webhooks; "Sync now" from PayPlus builds a batched export file in `uploads/payplus-syncer/`, sends its link to PayPlus and deletes it once PayPlus finishes; catalog and stock changes are sent automatically. Every login, API call and incoming request is logged.

## [8.3.7]  - 12-08-2026 - (Lights)

- Fix       - Invoice+ (Manual mode): prevented a PHP 8+ fatal `TypeError` when opening an order or subscription in wp-admin with an empty manual document list or non-array payment lookup result.
- Fix       - Blocks checkout (iFrame on the same page / Popup iFrame): refreshed the frontend nonce in the Store API checkout response so newly registered customers who are logged in during checkout no longer get a 403 error loading the payment iframe, and guarded against undefined active payment method checks.
- Fix       - Hosted Fields (Embedded): prevented duplicate stacked "Page Expired" popups when the checkout tab is left idle and switched the OK button to `window.location.reload()` so it always reloads reliably.

## [8.3.6]  - 11-26-2026 - (Neon)

- Feature   - Split-payment refunds (related transactions): on orders paid with multiple PayPlus payment methods (e.g. Multipass / bit + credit card), WooCommerce's Refund panel now lets the admin choose which payment(s) and amount(s) to refund individually via PayPlus, tracks each payment's remaining refundable balance, and passes the refunded payment method(s) to automatic Invoice+ refund documents.
- Tweak     - New option "Prevent double coupon discount & rounding drift" (default off): avoids per-unit 0-decimal rounding drift when `single_quantity_per_line` is enabled and skips adding a duplicate coupon line when a pricing/bundle plugin already applies the coupon discount to item subtotals.
- Tweak     - WordPress 7.2 compatibility: updated admin menu icon styling for inline SVG icons, replaced deprecated jQuery calls ahead of jQuery 4 (jQuery Migrate 3.6.0), and marked Tested up to 7.2.
- Tweak     - "Allow J5 cancel" setting is now shown only when Transactions Type is set to Authorization.

## [8.3.5]  - 11-19-2026 - (Fencing)

- Feature   - WooCommerce Subscriptions "Change payment method": customers can replace the card used for renewals with a saved card or a new card (PayPlus token page, no charge), and admins can edit the "PayPlus card token" on the edit subscription screen. New tokens are confirmed with PayPlus (Token/Check) before they are saved. Every change is logged in `payplus_subscription_payment_method` with the previous and the new token.
- Tweak     - Add payment method: the new card is saved to the logged-in customer only, after PayPlus confirms the token.
- Tweak     - Improved permission checks for the admin order actions (PayPlus payment link / POS EMV, token payment, transaction review, order status and order meta view).

## [8.3.4]  - 11-12-2026 - (Pita)

- Feature   - New option "Allow J5 cancel" (default off): a "Cancel J5" button on authorized (J5) orders cancels the transaction in PayPlus (Transactions/Cancel, releases the credit hold) and sets the order to Cancelled. The PayPlus metabox shows "J5 Cancelled by admin", and the cron, Orders Validator and charge actions skip cancelled J5 orders. Logged in `payplus_process_j5_cancel`.
- Fix       - Saved cards: when the PayPlus payment page returns by POST, the card is now saved to the customer's account if "Save card" was ticked at checkout (it was saved only with a GET return or Embedded).

## [8.3.3]  - 11-09-2026 - (didWeWin?)

- Fix       - Invoice+: the automatic document is created only when the order reaches the selected "Order status for issuing an invoice" (it was created as soon as the payment was saved, regardless of the selected status).

## [8.3.2]  - 11-08-2026 - (Elections)

- Fix       - Embedded (Hosted Fields): checkout no longer shows a critical error ("Cannot access offset of type string on string") when a customer returns to a pending order after the session payload was reset.

## [8.3.1]  - 10-14-2026 - (Animals)

- Tweak     - New advanced option "Prevent duplicate payment records" (on for new installs, off for existing stores): the "PayPlus ... Successful" note, the PayPlus payment row and the saved card token are created once per order.
- Tweak     - New advanced option "Skip repeated payment checks" (on for new installs, off for existing stores): fewer PayPlus and Invoice+ calls when the return page already verified the payment, logged in `payplus_skip_repeated_checks`.
- Tweak     - Invoice+: when a document is not created, the reason is logged in `payplus_process_invoice`; an order note and an order page popup explain how to fix a PayPlus payment method without a PayPlus payment.
- Tweak     - Subscription support is shown only for the main PayPlus, Embedded, Google Pay and Apple Pay gateways.
- Fix       - Blocks checkout: PayPlus and Embedded show for subscription carts when WooCommerce Subscriptions "Accept manual renewals" is off (as in classic checkout).

## [8.3.0]  - 10-07-2026 - (Woman)

- Tweak     - Improved order locking between the return URL and the PayPlus callback: payment complete, order data and payment method sync now run once per order, with or without "Prevent duplicate payment complete".
- Tweak     - Shorter "Payment method changed from ... to ..." order note, and more details in the `payplus_payment_complete` log.
- Tweak     - Error code `error-codes-terminal-type-6-code-4` translated: "Declined - the transaction was not approved" (Hebrew: סירוב העסקה לא אושרה).

## [8.2.9]  - 10-05-2026 - (Man)

- Security  - Fixed critical payment bypass: a forged request to the payment return URL (`?wc-api=payplus_gateway`) could move an unpaid pending order to Processing (emails, stock, integrations) without payment. `ipn_response()` now exits after `payplus_redirect_graceful()` (non-browser requests no longer fall through), and `validateOrder()` no longer sets any status from return-URL fields - the status is set only after PayPlus confirms the transaction server-side (IPN). (Reported by VF Israel / VFC security scan)
- Security  - The return URL is checked only against a payment page created for that order (`page_request_uid` history), and an IPN result whose `more_info` belongs to a different order is rejected - a paid transaction of one order can no longer be replayed to mark another order paid.
- Security  - `payplusIpn()` accepts `payment_request_uid`, `transaction_uid`, `create_invoice` and `get_invoice` from the request only for users who can edit orders (admin buttons); customer-facing calls (payment page POST return) use the order's stored data.

- Fix       - `woocommerce_payment_complete` is now sent on every PayPlus success path when "Payment Completed" is on. The return URL (`validateOrder`), non-cron `payplusIpn()` (POST return, double-check, IPN mode), Hosted Fields completion and saved-card checkout set the successful status directly and never sent the hook, so orders where the customer returned before the callback (callback note present) were missing it. Status changes and emails are unchanged; the hook is sent once per order (`_payplus_payment_complete_sent`).
- Tweak     - New `payplus_payment_complete` log: every order records which process sent `woocommerce_payment_complete`, or why it was not sent / skipped.
- Feature   - Payment page "POST" return mode (redirect, iframe, popup): the POST body is read and the order is confirmed with PayPlus (IPN) and redirected to the thank-you page, same as GET.
- Fix       - Order payment method now updates to the method actually used on the payment page (e.g. opened as bit, paid by credit card), on both the callback and IPN paths.
- Fix       - Invoice+: wire / bank transfer payments are documented as bank transfer with the account number in the description; the PayPlus order metabox shows "Account" instead of "Last Digits" for bank transfers.
- Fix       - Invoice+: PayPal orders (PayPal Payments / PayPal Checkout) are no longer blocked by the PayPlus Authorization setting, and the "do not create" list matches them as PayPal.

## [8.2.8]  - 09-23-2026 - (Bomber)

- Fix       - Invoice+: the payment callback (`payplusIpn`) no longer creates a document when Invoice Creation Mode is Manual. `payplus_invoice_create_order()` now refuses every automatic caller in Manual mode. The admin create-document action still issues the document.
- Fix       - Hosted Fields: the browser completion and the PayPlus callback no longer both call payment_complete(). The second path skips once the order is already paid, so "Payment complete", "New order", and "Processing order" are sent once. Other payment methods are unchanged.

## [8.2.7]  - 09-23-2026 - (Bomber)

- Fix       - Invoice+: Manual invoice creation mode is now properly respected in all code paths. When Invoice Creation Mode is set to "Manual", invoices are no longer automatically created during callback/IPN processing, cron runner execution, validator tool runs, or other automatic triggers. Manual mode now requires explicit admin action to create invoices.

## [8.2.6]  - 09-18-2026 - (Air)

- Security  - Fixed CVSS 6.5 Broken Access Control vulnerability: merchant PayPlus API secret key is no longer exposed in WooCommerce Blocks frontend payment data or Store API checkout response. (Reported by mamgad via Patchstack)
- Security  - Unauthenticated webhook endpoint (`?wc-api=update_payplus_payment_method`) now requires `manage_woocommerce` capability after HMAC verification, preventing gateway settings manipulation via leaked credentials.
- Security  - Callback hash comparison changed from `===` to `hash_equals()` for constant-time verification, preventing timing attacks.
- Security  - Debug endpoint `callback_response_hash` now requires `manage_woocommerce` capability (only active when WP_DEBUG_LOG is enabled).
- Fix       - Blocks support class now correctly selects `dev_secret_key` in sandbox mode instead of always using live production secret.

## [8.2.5]  - 09-14-2026 - (Chihiro)

- Fix       - Hosted Fields (PayPlus Embedded): checkout no longer binds to a generic customer or the wrong order id; payload and completion use the real WooCommerce order.
- Fix       - Invoice+: Multipass (and other club/alternative methods) no longer print as "Other" on documents — the actual method name is stored and used.
- Fix       - Invoice+: overlapping callback and redirect no longer create a second document (`unique-identifier-exists`) or a duplicate invoice payload.
- Fix       - PayPlus order fields are written once when callback and the success URL finish the same payment (HPOS no longer stacks the same custom field twice).
- Tweak     - Optional "Prevent duplicate payment complete" setting (default off). When enabled, overlapping redirect/callback/IPN success paths cannot fire payment_complete() twice.
- Fix       - Express Checkout Google Pay is off by default and stays off unless Active page UID Google Pay is set (approval). Prevents the Google Pay iframe from loading on checkout without a valid UID.
- Tweak     - WordPress "Tested up to" set to 7.1.
- Feature   - Apple Pay: optional "Hide Apple Pay as a standalone checkout option" — keeps Apple Pay enabled for the main PayPlus payment page, but removes it as its own method on Classic and Blocks checkout.
- Feature   - Partners Dev Mode: optional "Block unpaid $0 orders from session desync" (default off; appears under Enable partners dev mode). Stops checkout when products are present but the total dropped to 0 without a real 100% coupon or gift card (WooCommerce session glitch / Instagram and similar apps). Classic $0 coupon orders are treated as legitimate (discount is often stored ex-tax).
- Fix       - Classic $0 / PW Gift Card checkouts empty the cart on thank-you (WooCommerce `wc_empty_cart()` leaves the logged-in persistent cart; gift cards can also skip WooCommerce's hash check).

## [8.2.4]  - 08-10-2026 - (Soda)

- Feature   - New "Open payment page in website language" option under Payment Page Options. When enabled, `language_code` is sent from the storefront language (Polylang / WPML / locale). When disabled, behavior is unchanged (`get_locale()`).
- Fix       - Blocks: `initialize()` no longer calls `payment_gateways()` on every request (settings/options only), avoiding unnecessary gateway boot (e.g. PayPal/Jetpack) site-wide. Per-method payment icons restored via known asset paths.
- Fix       - Blocks checkout: payment processing hook now runs only for the selected PayPlus method, preventing repeated `generatePaymentLink()` builds (~once per registered method).
- Fix       - Classic checkout: Place Order button flicker when switching payment methods — checkout refresh now runs only when J5 Weight Estimate is enabled (Authorization + fee option).
- Fix       - Callback/IPN: more reliable order status updates when multiple success responses arrive for the same payment.
- Tweak     - Plugin bootstrap waits until WooCommerce is active before loading payment gateways on both Classic and Blocks checkout.

## [8.2.3]  - 08-07-2026 - (Soka)

- Feature   - New "Show loader during iframe payment & redirect" option: displays a "Processing payment…" spinner overlay on the iframe when the user submits payment (detected via iframe load event), then transitions to a full-screen "Redirecting…" loader when order status reaches processing/completed (via polling or postMessage). Gated by `show_iframe_redirect_loader` checkbox. Works on both Classic and Blocks checkout.
- Fix       - Classic checkout: reopening an iframe popup or same-page payment after closing without paying no longer falls back to redirect mode. The duplicate payment page fix (`checkPayemntPageTime`) now correctly returns the cached link in the expected object format for inline (popup/samePage) modes.
- Fix       - Blocks checkout: processing loader, if activated, no longer appears immediately when the iframe opens in async mode. The load counter now ignores the initial `about:blank` load and only starts counting once the actual payment page URL is set.
- Fix       - Cron: `payment_complete()` is now called while the order is still in `pending` status (matching the regular callback path in `updateOrderStatus`), ensuring the WooCommerce "Payment complete" order note is recorded. Only applies when `$isCron === true`; non-cron callers of `payplusIpn()` retain their existing behavior.

## [8.2.2]  - 24-06-2026 - (Driver)

- Security  - Hosted payment and order completion AJAX handlers now verify order ownership (session, order key, or logged-in user) before acting. Prevents unauthenticated metadata tampering and order-key disclosure. (Reported by Pedro Pinho and kevin @OPCIA via WPScan/Automattic)
- Fix       - Checkout: "Place Order" button no longer flickers when switching payment methods. The checkout refresh now only fires when switching to/from a PayPlus gateway, and the button is visually preserved during the refresh cycle.
- Fix       - Cron: when "Payment Completed" (fire_completed) is enabled, cron-recovered orders now correctly fire the `woocommerce_payment_complete` hook after a successful IPN status change.

## [8.2.1]  - 10-06-2026 - (DrDoom)

- Fix       - Payment page: prevented duplicate payment page creation per order by saving the meta fields (payplus_time_link, payplus_generate_products_link) that the existing 30-minute duplicate-prevention guard relies on. This eliminates duplicate page_request_uid entries in PRUID history.

## [8.2.0]  - 07-06-2026 - (Loki)

- Fix       - Cron: when "Exclude manually cancelled orders from cron" checkbox is enabled, orders cancelled by an admin or shop manager are now excluded from cron processing via a meta flag instead of deleting payment data.
- Fix       - Cron: order status change hook now registers only once, preventing duplicate order notes on cancellation. Works for any user with order editing capability (admin, shop manager) via admin, AJAX, or REST.
- Fix       - Cron: minimum order age reduced to 10 minutes for faster processing of recent orders.
- Tweak     - Settings: "Delete Page Request UID on Cancel" checkbox relabeled to "Exclude manually cancelled orders from cron" with updated description.

## [8.1.9]  - 03-06-2026 - (Blanka)

- Fix       - Blocks checkout: validation errors (missing address, phone, etc.) no longer show a persistent PayPlus error popup; WooCommerce native inline notices are used instead.
- Fix       - Blocks checkout: corrected set_payment_details calls to pass arrays instead of strings, preventing PHP foreach warnings.
- Fix       - Hosted Fields: card number field now shows a green checkmark when card brand is detected (via pp_ccTypeChange).
- Fix       - Hosted Fields: lock and CVV icons inside iframes now use inline base64 data URIs, eliminating CORS errors on local/dev environments.
- Fix       - SEO: noindex meta tag for PayPlus error page no longer incorrectly applied to other pages when the option is empty.

## [8.1.8]  - 19-05-2026 - (Elbaph)

- Feature   - Invoice+ Documents: Added POS EMV to the "Do not create documents" exclusion list.
- Fix       - Invoice+ Documents: POS EMV exclusion now works correctly (POS EMV orders are detected via transaction meta).
- Fix       - Invoice+ Documents: Payment method detection now uses alternative_method_name (bit, apple-pay, google-pay) when available.
- Fix       - Invoice+ Documents: Payment query is now HPOS-compatible (queries correct meta table on High-Performance Order Storage sites) - Fix for docs that came out as other instead of payment app.
- Fix       - Payment meta is now fully stored before order save, preventing race conditions with automatic invoice creation hooks.

## [8.1.7]  - 05-05-2026 - (Doctorine)

- Fix       - Resolved WC_Order_Item_Coupon::offsetGet deprecation notice (since WooCommerce 4.4.0) when coupons are applied at checkout.
- Feature   - Refund fee: Option to automatic 5% or 100 NIS (whichever is lower) refund fee for PayPlus refunds.
- Feature   - POS Only Mode option for dedicated POS terminal setups.
- Fix       - Hide PayPlus Gateway checkbox now works reliably for all checkout types (Classic and Blocks), regardless of Hosted Fields or EMV configuration.
- Fix       - Hosted Fields: resolved duplicate rendering issues on Blocks checkout.
- Fix       - Subscriptions: token now correctly retrieved from subscription or parent order (ON ALL CASES).
- Fix       - Blocks checkout: payment errors now display correctly to frontend users.
- Fix       - Cron job no longer fires at order creation, only at scheduled intervals.
- Tweak     - Optimized user_has_cap filter: now registers only once and only in admin, eliminating ~200ms overhead on every frontend request.

## [8.1.6]  - 18-03-2026 - (Scary Good)

- Fix       - PayPlus payment gateway now displays correctly in the WooCommerce Blocks checkout page editor (resolved "payment methods not supported" message).
- Feature   - Blocks checkout: closing a payment page (iframe/popup) or re-selecting a payment method no longer requires a full page reload.
- Fix       - Blocks checkout: PayPlus Embedded (hosted fields) no longer requires a full page reload on payment failure or when coupons/gift cards change.
- Fix       - Order status polling now stops correctly when a payment page is closed or the cart total changes (both Classic and Blocks checkout).
- Feature   - J5 Weight Estimate: added a configurable percentage-based cart fee (5%–20%) for Authorization (J5) mode, visible only when a PayPlus gateway is selected.
- Feature   - J5 Weight Estimate: customizable fee name and optional description message displayed below the fee line.
- Feature   - New option to prevent double rendering of the payment page iframe on the receipt page (common with Elementor or other page builders).
- Tweak     - Removed TV power-down effect feature.

## [8.1.5]  - 15-03-2026 - (Stella)

- Feature   - Added VAT selection prompt for partial refunds, allowing admins to choose whether the refunded amount includes VAT or is VAT-exempt.
- Fix       - Resolved an issue where saved payment tokens could override the PayPlus Embedded selection, causing the checkout to revert to a previously saved card instead of using newly entered card details.
- Fix       - Fixed token saving failure when the optional "Name for Invoice" or "Alternative ID/VAT" fields were filled during PayPlus Embedded checkout.
- Feature   - PRUID history tracking: all payment page request UIDs are now stored with timestamps, enabling recovery of orders where the UID changed. The "Get PayPlus Data" button shows a selection popup with a "Try All" option.
- Feature   - Optional order total display inside PayPlus Embedded payment form for both Classic and Blocks checkout, with automatic updates on coupon/shipping changes.
- Tweak     - Reduced checkout order-status polling frequency to prevent excessive server load on slower sites.
- Fix       - Fixed Hebrew character corruption (appearing as raw Unicode escapes) in PayPlus API payloads for certain server configurations.
- Tweak     - PRUID history is now used by the cron job and the Orders Validator for more reliable order status recovery.
- Fix       - Fixed expiry field order in PayPlus Embedded for LTR locales.
- Fix       - The "Include Apple Pay Script" setting now correctly loads the Apple Pay script on Blocks checkout for all iframe display modes.

## [8.1.4]  - 10-03-2026 - (Dereshishishi)

- Fix       - Fixed an issue where redirect URLs after payment could be malformed (& converted to &amp;), potentially causing broken thank-you page loads or missing order details.

## [8.1.3]  - 25-02-2026 - (SJ)

- Fix       - Resolved "Redirect" and "Next page iframe" display issues on the order-pay page for specific customer environments caused by an unnecessary static flag preventing proper rendering.
- Feature   - Added inline loader to PayPlus Embedded "Place Order" button, providing immediate visual feedback during payment processing for improved user experience. 
- Tweak     - Addressed WordPress Plugin Check (PCP) compliance requirements.
- Fix       - Improved Invoice+ error message handling on the orders page to properly display API error details.


## [8.1.2]  - 24-02-2026 - (Nami)

- Feature   - Full PW Gift Cards integration for Blocks Checkout across all PayPlus payment methods, including correct discount handling, order totals, and debit timing.
- Fix       - PW Gift Cards discount now applied correctly in Iframe (next page) and Redirect modes in Blocks Checkout, consistent with Popup and Same-Page Iframe behavior.
- Feature   - Added option to mark the Customer Invoice Name field as required in both Classic and Blocks Checkout.
- Feature   - Added option to set a custom label and placeholder for the Customer Invoice Name field in both Classic and Blocks Checkout.
- Tweak     - PayPlus Embedded loader: when "Hide PayPlus logo when showing loader" is enabled, "Processing Payment..." (or its Hebrew translation) is now always centered in the loader and displayed clearly.


## [8.1.1]  - 23-02-2026 - (Speed)

- Fix       - TV power-down effect in Blocks Checkout is now driven by the plugin setting rather than CSS positioning, ensuring it triggers reliably regardless of theme styles.
- Tweak     - Blocks Checkout popup and same-page iframe modes now open instantly — the PayPlus payment page link is fetched asynchronously after checkout submission instead of blocking the Store API response.

## [8.1.0]  - 22-02-2026 - (Bill)

- Fix       - Improved redirect handling across all browsers with a unified solution, eliminating the need for browser-specific settings and checkboxes.
- Tweak     - Added translated "Payment received - redirecting..." screen that appears briefly when using fallback redirect method.
- Fix       - Resolved issue where changing delivery method in classic checkout would incorrectly switch the selected payment method in the payment list.
- Tweak     - Callback handler now processes orders in "failed" status (in addition to "pending") since callbacks occur after order creation and payment.
- Added     - Optional TV power-down effect for popup iframe mode. When enabled via plugin settings, displays a classic CRT television shutdown animation before redirecting to thank you page.
- Fix       - Order payment method now reflects the actual payment method used (e.g., credit card, Google Pay, Bit) rather than the initially selected gateway, ensuring accuracy in WooCommerce order details and invoices.

## [8.0.9]  - 18-02-2026 - (BBBliss)

- Fix       - Fixed default setting for Firefox-compatible redirect mode - polling fallback is now enabled by default as intended.

## [8.0.7]  - 18-02-2026 - (Bliss+)

- Tweak     - Added automatic polling fallback for iframe payment redirects in both blocks and classic checkouts. This ensures reliable redirects for Firefox users and other scenarios where the iframe cannot communicate via postMessage. The system polls the server for order completion status and redirects to the thank-you page automatically.
- Fix       - Fixed EMV POS device functionality issue when only one admin user was configured.

## [8.0.5]  - 15-02-2026 - (Vaturi)

- Fix      - Local pickup orders are now treated as VAT exempt in Invoice+ only when the corresponding setting is enabled; previously they were always treated as VAT exempt.
- Feature  - Added "Charge VAT for Eilat customers with local pickup" setting: when enabled, local pickup orders from Eilat customers will have VAT applied (overriding Eilat exemption). Only applies when "Treat local pickup as Eilat (VAT exempt)" is disabled.
- Tweak    - Improved plugin update checks.
- Feature  - Enhanced EMV POS Device UID management with an improved admin interface for assigning unique device UIDs to individual admin users, enabling multiple EMV POS devices per store.

## [8.0.4] - 12-02-2026 - (HostedIsMain)

- Fix      - PayPlus Embedded (Hosted Fields) settings no longer affect classic checkout when the feature is disabled; the main PayPlus gateway is no longer hidden in that case.
- Tweak    - Updated applePay script to new version.

## [8.0.3] - 11-02-2026 - (FireBlocked)

- Fix      - Firefox: redirect to thank-you page from payment iframe (parent performs redirect when iframe cannot).

## [8.0.2] - 10-02-2026 - (Zenitsu)

- Tweak    - Improved iframe sizes and heights in auto modes.
- Tweak    - Improved PayPlus Embedded-as-main behavior in classic checkout.
- Fix      - CC icons in Blocks checkout now fit responsive displays.
- Added    - Plugin setting to set iframe width as a percentage.

## [8.0.1] - 14-01-2026 - (Sanji)

- Tweak    - Order notes for IPN and cron processes are now separated for better clarity.
- Tweak    - Improved PRUID validation to prevent duplicate processing after successful payment completion.
- Added    - New setting to skip WooCommerce subscription renewal orders in cron service and invoice runner.

## [8.0.0] - 28-12-2025 - (ZeKore)

- Added    - Custom Invoice ID field to woocommerce checkot, aloowing customers to specify a different ID for Invoice+ documents - Activated via Invoice+ setting.

## [7.9.9] - 23-12-2025 - (MaKore)

- Fix      - Resolved harmless installation warnings that appeared in debug logs for first-time users
- Tweak    - Enhanced frontend error logging and display for payment page loading issues
- Added    - Custom invoice name field to WooCommerce checkout, allowing customers to specify a different name for Invoice+ documents - Activated via Invoice+ settings.
- Tweak    - Enhanced network error handling during IPN verification with automatic retry logic and better fallback behavior
- Tweak    - Orders now marked as "on-hold" instead of "failed" when network errors occur during payment verification (configurable in Advanced Features)
- Fix      - Resolved issue where "PayPlus Error Invoice" note was incorrectly added to cash-only payment orders when no actual error occurred
- Fix      - Standardized background color for "Name" and "ID number" fields in PayPlus Embedded to white across all themes
- Added    - New Advanced Features setting: "Refactor: Do not change status to failed on requestPayPlusIpn failure" - prevents orders from being marked as "failed" during IPN verification failures (enabled by default)
- Tweak    - Improved WordPress Plugin Check (PCP) compliance by updating translator comments and nonce verifications
- Fix      - Pruid was firing wrong notes to PayPlus Embedded orders , now fixed

## [7.9.8] - 17-12-2025 - (PN)

- Added    - Customer ID now displays on Invoice+ documents (supports collection from both payment page and embedded forms).
- Tweak    - Enhanced PRUID handling for order completion.

## [7.9.7] - 08-12-2025 - (Pluribus)

- Fix      - Fixed issue where pp_iframe was loading multiple times on some setups by removing unnecessary function.

## [7.9.6] - 30-11-2025 - (WittiX)

- Tweak    - PRUID: Enabled double IPN check for orders with existing payplus_page_request_uid. Now works for all payment gateways and checks for successful payments before allowing duplicate payment attempts, even if the order status wasn't previously updated.
- Fix      - Hosted Fields (PayPlus Embedded): Fixed issue with orders created using temporary data where order_id was stored as a string instead of a numeric order number. Prevents duplicate order payments.
- Fix      - Admin Dashboard Payments: Fixed redirect issue where payments initiated from the admin dashboard were redirecting to the customer-facing order received page. Now correctly redirects back to the admin order edit page.


## [7.9.5] - 23-11-2025 - (Keaton)

- Tweak   - Deletion of payplus_page_uid and order cancellation now only occur via manual admin action.
- Added   - Checkbox to enable EMV positioning on Classic Checkout.
- Added   - Checkbox to enable POS EMV positioning on Blocks Checkout.
- Fix     - Resolved an issue in PayPlus Embedded where the customer's name could appear incorrectly.
- Tweak   - Code improvements and updates to comply with Plugin Check (PCP) requirements.

## [7.9.4] - 09-10-2025 - (Fixer)

- Fix - Eliminated problematic logging functionality that was causing errors for certain website users.

## [7.9.3] - 08-10-2025 - (MeatClean)

- Added - New setting to automatically remove payplus_page_request_uid HPOS meta data from cancelled orders - prevents cron from processing these orders.

## [7.9.2] - 21-09-2025 - (Gaslite)

- Added - Implemented "Place Order" button integration within PayPlus Embedded for the new block-based checkout experience, maintaining consistency with the classic checkout flow.

## [7.9.1] - 16-09-2025 - (Redford)

- Tweak - Display identification number in PayPlus Order Metabox when available.
- Tweak - Enhanced order handling during IPN processing: improved reliability when processing newly created orders by allowing time for server and database updates to complete.

## [7.9.0] - 10-09-2025 - (Guatemala)

- Tweak - Enhanced loading indicators for iframe pages in new blocks checkout.
- Tweak - Eliminated outdated functions and streamlined legacy code for improved new blocks checkout functionality.
- Fix - Corrected 3D Secure iframe positioning on mobile devices for PayPlus Embedded.

## [7.8.9] - 24-08-2025 - (Dream)

- Fix - Corrected erroneous transactions in PayPlus Embedded that were recorded with an incorrect order number.

## [7.8.8] - 17-08-2025 - (a-ha)

- Fix - Resolved Plugin Check warnings and errors.
- Fix - Resolved Payplus Embedded css issue.

## [7.8.7] - 17-08-2025 - (Ozzy)

- Added - Introduced PayPlus Invoice+ Runner manager - enables batch processing of today's orders to generate invoices for orders missing them.
- Added - Included PayPlus Invoice+ Runner cron functionality in Invoice+ settings - once activated it will automatically execute every 30 minutes to generate invoices, functioning similarly to the manual manager.

## [7.8.6] - 06-08-2025 - (Lennon)

- Tweak - Enhanced the 3D Secure iframe content and positioning in PayPlus Embedded for mobile devices, ensuring correct display in both RTL and LTR languages.

## [7.8.5] - 30-07-2025 - (Commerce)

- Tweak - Improved 3D Secure background and sizing for PayPlus Embedded on mobile devices to ensure proper display.
- Fix - The "Do not create invoices+" option now correctly prevents invoice creation for both charges and refunds, not just charges.
- Fix - Resolved an issue where the Invoice+ cash on delivery refund feature generated multiple duplicate documents instead of a single one when the "POS Override" option was enabled.

## [7.8.4] - 27-07-2025 - (Druze)

- Feature - Previously, PW Gift Cards were redeemed as soon as an order payment was initiated, causing the gift card balance to be deducted even if the payment was not completed or failed. Now, with a new checkbox option, the plugin will refresh and restore the gift card balance for unpaid or failed orders when the same gift card is used again.
- Feature - The same gift card balance restoration logic now also applies to PayPlus Embedded.
- Added - Display Approval ID in the PayPlus Metabox on the order page.
- Fix - Resolved a display overflow issue in the PayPlus Metabox on the order page for Tokens: Long tokens now break correctly instead of overflowing.

## [7.8.3] - 17-07-2025 - (Aleppo)

- Fix - Corrected price rounding errors in Express checkout that occurred on certain system configurations.
- Tweak - Replaced Voucher ID with Approval Number in the PayPlus metabox within order details (Voucher ID was previously showing the same value as voucher number).

## [7.8.2] - 16-07-2025 - (Sylvester)

- Fix - Resolved an issue where, on classic checkout, standard payment pages would always open via redirect on subsequent accesses, disregarding the configured page settings.

## [7.8.1] - 06-07-2025 - (Rocky)

- Added - Option to: Auto-adjust iframe height for screen size and zoom (overrides the Iframe Height setting above) - Only for classic checkout!

## [7.8.0] - 29-06-2025 - (MeDew)

- Added - Do not create invoices+ documents option for Stripe payment gateway.

## [7.7.9] - 11-06-2025 - (Metro)

- Added - Separate VAT configuration options for international customers.

## [7.7.8] - 27-05-2025 - (duckPOS)

- Tweak - Improved the `payPlusRemote()` function to better handle `$payload` issues.
- Tweak - Removed outdated logs and deprecated API calls.
- Tweak - Optimized payment page logic to reuse existing pages when possible, reducing unnecessary API requests.
- Tweak - Corrected inaccurate status reporting in "Orders Reports/Validator".
- Tweak - Streamlined `callback_response` by removing redundant functions and passing data directly instead of using SQL.
- Added - When "Update status in IPN" is enabled, the callback function will skip status updates and related checks.
- Added - Disallow voucher payment for shipping - Enforce a minimum amount for non-voucher payments: voucher payments can no longer be used to pay for shipping, preventing customers from covering delivery costs with vouchers.

## [7.7.7] - 20-05-2025 - (EuroVision)

- Tweak - Improved the handling of payplus_page_request_uid by payPlusIpn function.

## [7.7.6] - 18-05-2025 - (Bundy)

- Added - Invoice+: The option to "Do not create documents for zero-total orders" in Invoice+ settings (Consult your accountant regarding the use of this feature).
- Fix - Invoice+: Resolved issue where invoices for zero-total orders (using gift cards) with shipping costs incorrectly displayed the shipping amount instead of zero.

## [7.7.5] - 11-05-2025 - (HoneyBody)

- Added - Support for Wire Transfers as a PayPlus subgateway.
- Added - Dedicated admin settings menus for POS EMV and Wire Transfers.

## [7.7.4] - 05-05-2025 - (Kaiju)

- Added - Introduced a dedicated metabox to consolidate PayPlus action buttons.
- Tweak - Refreshed the visual design of PayPlus action buttons.
- Tweak - The "Yes/No" button in PayPlus Orders Reports/Validator is now hidden if no orders are found.
- Fix - Addressed a null reference error for `$objectProducts` that appeared in debug logs.

## [7.7.3] - 27-04-2025 - (Sharks)

- Tweak - Express Checkout now displays specific coupon names instead of a generic "discount" label (when applicable).
- Tweak - Enhanced security through updated nonce implementation.
- Added - Option to hide the main PayPlus gateway on the classic checkout page (useful for merchants primarily using POS EMV).
- Added - Setting to prevent automatic Invoice+ document creation for other POS gateways transactions (when using POS Override).
- Added - EMV POS payment option is now hidden during standard customer checkout even when activated.
- Added - Support for including the "Brand" field in EMV POS documents.
- Tweak - Improved error handling for EMV POS transactions.

## [7.7.2] - 14-04-2025 - (LifeLine)

- Fix - Resolved an issue where POS EMV refunds were not processing as expected.
- Tweak - Improved the payment payload generation function while ensuring compatibility with legacy systems.
- Fix - Addressed a problem where Invoice+ documents displayed incorrect details and amounts when Coupons and PW Gift Cards were used together in a transaction, including cases with zero-amount payment invoices.
- Tweak - Enabled support for generating Invoice+ documents for PW Gift Cards at a later time.
- Added - Support for subscriptions in PayPlus Embedded for logged-in users.
- Tweak - The close iframe button in blocks checkout now consistently appears in black.
- Tweak - Initial refactor of the generatePayloadLink function, now renamed to generatePaymentLink. Both the new and "legacy" payloads are supported. If issues arise with the new payload, you can revert to the "legacy" payload by enabling the "Use legacy payload function" checkbox in the plugin settings.
- Added - Feature: Pay with POS EMV as a subgateway from the checkout page.
- Added - Multiple payments details are now included in Invoice+ documents.
- Tweak - Verified compatibility with WordPress version 6.8.
- Fix - Resolved an issue with new checkout blocks where "PayPlus Embedded" was unnecessarily hidden based on tokens.
- Tweak - Updated translations for recently added plugin settings.

## [7.7.1] - 30-03-2025 - (Ippo)

- Tweak - Adjusted custom icons (payplus gateway on checkout) sizes for better display.
- Added - Support for percentage-based coupons.
- Fix - Corrected implementation of Partners mode for certain integrations.
- Tweak - Resolved display issues with PayPlus Embedded.
- Added - Support for Partner coupons and the option for dual delivery warehouses.
- Added - Compatibility with the PW Gift Cards Plugin for PayPlus Embedded and Credit Card payments on "Classic Checkout" (PW Gift Cards are not supported in "Blocks Checkout").
- Tweak - Added an option in Invoice+ settings to choose whether coupons are presented as a discount line or as a product.
- Fix - Resolved the "invalid-app-name" issue during Invoice+ document creation by using the payload object instead of deprecated database queries.
- Fix - Resolved all POS EMV Invoices came out with "General Product".

## [7.7.0] - 11-03-2025 - (Gaara)

- Fix - Subscription orders with the "Mark as paid" option enabled will now correctly be set to "completed" status upon successful renewal.
- Tweak - Disabled cart hash verification for additional testing due to issues on certain payment method pages.

## [7.6.9] - 10-03-2025 - (Zabuza)

- Fix - [Invoice+] - Resolved issue (payments-total-not-equal-to-calculated-total) where J5 transactions with adjusted amounts for items (more or less than the original) did not create an invoice when coupons were used. This is now possible.
- Fix - [Invoice+] - Edited J5 orders (Items and Total) will create an Invoice+ document that accurately reflects the order details instead of just showing "General Product".
- Tweak - [Invoice+] - Subscription orders renewals Invoice+ docs will show correct payment method instead of "other".

## [7.6.8] - 09-03-2025 - (Kakashi)

- Added - Support for payments using EMV POS devices (Admin Only).
- Added - Invoice+: Option to block document creation for "bacs" (Direct bank transfer) and "cod" (Cash on Delivery) in automatic mode.
- Fix - Resolved PHP warning related to array to string conversion.
- Tweak - ForceInvoice can now run with ReportOnly IPN on Orders Validator.
- Added - Create Invoice+ Auto Doc button: This button will create the document without changing status if it wasn't created for any reason, according to document settings.
- Added - Show Create Invoice+ Auto Doc button via checkbox in Invoice+ settings.
- Added - Bank Wire Transfer method to Invoice+ payment types instead of showing "other".
- Added - Cash On Delivery method to Invoice+ payment types instead of showing "other".
- Added - Cheque/Check method to Invoice+ payment types instead of showing "other".
- Fix - Resolved issue where the payment method logo for subgateways was not hidden.
- Fix - Corrected issue where the save payment method checkbox appeared twice in "Blocks Checkout" on some themes.
- Tweak - Empty cart if it exists on ipn_response without nonce but after successful payment.
- Tweak - Subscription renewal payments will now include "payplus_response" and display the data in the metabox.

## [7.6.7] - 06-03-2025 - (Haku)

- Fix - Resolved subscription renewal failure caused by a missing cart.

## [7.6.6] - 05-03-2025 - (Dumb)

- Fix - Resloved status updates issues - orders updated twice on not at all.

## [7.6.5] - 04-03-2025 - (Snarl)

- Fix - Resolved an issue with an undefined JavaScript variable.

## [7.6.4] - 03-03-2025 - (Swoop)

- Tweak - Enhanced security for IPN responses.

## [7.6.2] - 03-03-2025 - (Slag)

- Tweak - Enhanced order IPN event to run 2 minutes after the payment page is triggered when using classic checkout.
- Added - Compatibility with "YITH WooCommerce Gift Cards" (free version) in PayPlus Embedded.
- Fix - Resolved a JS visual bug on the "Orders page" where a variable was defined in the wrong place.

## [7.6.1] - 02-03-2025 - (Fang)

- Tweak - Express Checkout Initialization now displays the payment page UID for the activated feature.
- Tweak - PayPlus Orders Reports/Validator in "Partners mode" now includes a "Create invoice" option.
- Tweak - Express Checkout buttons and phone field are now centered, with improved validation message colors and translations.
- Tweak - Enhanced IPN Response with improved NONCE and Cart Hash testing even more.

## [7.6.0] - 25-02-2025 - (Liebe)

- Tweak - Updated translations for new express checkout settings.
- Tweak - Added sanitation and validation for express checkout data.
- Fix - Resolved issue where "Use global default" wasn't working in subgateways (Display mode).
- Fix - Fixed nonce issue occurring with 3D Secure transactions when redirected to the thank you page - nonce didn't pass.
- Tweak - Enhanced security for nonce exploit issue on the thank you page - with option to disable from settings.

## [7.5.9] - 17-02-2025 - (Zora)

- Added - Option to require a phone number for Google Pay Express Checkout.
- Tweak - Translations to hebrew.
- Tweak - Implemented wp_cache and transient to minimize several database queries.

## [7.5.8] - 11-02-2025 - (Noelle)

- Tweak - Enhanced PayPlus Cron: Now runs every 30 minutes, manages both Invoice+ and non-Invoice+ cancelled orders, and provides improved logging in both logs and order notes.
- Tweak - Optimized callback feature for improved speed and efficiency.
- Fix - Resolved an issue where the custom icons length was undefined in JavaScript when no custom icons were selected for the checkout page.
- Tweak - "Make Payment" button for J5 (Approval) orders with a "processing" status will be hidden, even if they are unpaid.
- Fix - Resolved rounding issue for J5 payment error when order products were removed and the total amount was adjusted.

## [7.5.7] - 09-02-2025 - (Agrippa)

- Fix - Resolved shipping issue with Express Checkout on the product page wasn't working when "Shipping by WooCommerce Via JS" was activated. Now it works in combination with the one of the other options.
- Fix - Corrected rounding error that prevented charging with error message: "Cannot charge more than the total order amount on J5" on specific issues.
- Tweak - PayPlus Orders Validator: When "Enable Partners Dev Mode" is enabled, orders can be selected by year and month. Additionally, a visual table is available when "Enable display of orders table select in PayPlus Orders Validator" is enabled.
- Tweak - PayPlus Orders Validator: When "Enable Partners Dev Mode" is enabled, added "Actions" with the ability to run reports only, force all, get invoice, and force invoice.
- Tweak - PayPlus Orders Validator: Will not mark orders as cron tested, allowing the cron to run on these orders if activated.
- Add - Prevention of double deals under the same order number for websites with heavy traffic and callback issues. The "Double check IPN" feature checks if an order already has a "payplus_page_request_uid" before attempting to start a new payment.

## [7.5.5] - 02-02-2025 - (Greed)

- Fix - Resolved issue where PayPlus Embedded was stuck on loading for certain templates.
- Tweak - If a callback arrives and the order contains no payplus_response, the callback will run IPN as well.
- Tweak - Fixed/Cleaned PHP warnings of missing array keys in specific cases (warning messages only).
- Tweak - Centered display of multiple icons on PayPlus Embedded and main gateway in mobile view to fit cases with many icons.
- Tweak - Improved logging for PayPlus Embedded.
- Added - For PayPlus Partners Only - PayPlus Orders Validator can now run in report mode only, and by month, year, and much more. (For more information, contact PayPlus and ask about the Partners program.)

## [7.5.4] - 28-01-2025 - (Asta)

- Tweak - Adjusted the CSS for the popup iframe close button's top position on iPhones.

## [7.5.3] - 27-01-2025 - (Beer)

- Added - Support for Express Checkout shipping in the classic checkout, consistent with the WooCommerce checkout page.

## [7.5.2] - 20-01-2025 - (Beru)

- Added - Option to show or hide the "Place Order" button within the PayPlus Embedded form.
- Tweak - Updated the Bit payment method logo.
- Tweak - Adjusted the arrow display position for multiple payments in mobile view for PayPlus Embedded.
- Added - Checkbox for "Partners Dev Mode" with initial support for one filter, more to be added soon.

## [7.5.1] - 14-01-2025 - (Talula)

- Fix - Adjusted the inline styling for PayPlus payment logos to ensure correct height and width.
- Fix - Resolved an error when adding a payment method due to logging issues.
- Tweak - Added and corrected missing Hebrew translations.

## [7.5.0] - 08-01-2025 - (Zepplin)

- Fix - Enhanced the previous version to save payloads more efficiently and cleanly.

## [7.4.8] - 08-01-2025 - (Led)

- Tweak - Improved the invoice refund process to avoid relying solely on the invoice payload, preventing issues with unicode conversion.

## [7.4.6] - 07-01-2025 - (Portgas D. Ace)

- Tweak - Added support for the Transaction Type product field in both the PayPlus Embedded and main gateway.
- Tweak - Updated instructions for the Transaction Type product field.
- Added - PayPlus Embedded now supports the Successful Order Status and Payment Completed settings.
- Tweak - Added an indicator message to the Invoice+ VAT Settings to notify users when the WooCommerce taxes feature is enabled.

## [7.4.5] - 06-01-2025 - (Gol D. Roger)

- Fix - If the main VAT settings in Invoice+ are unchecked, the vat-type-exempt will now be sent.
- Tweak - Resolved an issue where the Apple Pay script was loaded multiple times if the payment window was closed and reopened without refreshing.
- Tweak - Refactored and removed unnecessary class calls and queries in the Invoices class for improved efficiency.
- Tweak - Fixed PHP warnings that occurred in the invoice refund parser.
- Added - PayPlus Hash Check button - checks the plugin integrity.
- Fix - Added check if session exists before using it in payplus_get_products_by_order_id() function.

## [7.4.3] - 01-01-2025 - (Jungle.P)

- Tweak - Improved the callback function to avoid repeated executions by adding a proper WooCommerce delay and removing redundant executions.
- Tweak - Removed the "-------- Or ---------" separator on express checkout in the product page.
- Tweak - Ensured that refunds for orders paid in 2024 will include a 17% VAT.
- Tweak - Removed expired admin notices.

## [7.4.2] - 30-12-2024 - (Wheeljack)

- Added - PayPlus Embedded now supports multiple coupons with or without taxes, including "Percentage discount" and mixed types.
- Tweak - Removed $order->payment_complete(); from PayPlus Embedded as it is handled elsewhere.
- Tweak - Adjusted icon positioning in "Design checkout" for right-to-left (RTL) languages.

## [7.4.1] = 29-12-2024 - (Igris)

- Tweak - Enhanced the callback function and improved the display of local time in the callback log.
- Added - Support for split shipping for multiple customer developers.
- Tweak - Refreshed selection of PayPlus Embedded when a coupon is added, ensuring the form is reselected and displayed correctly.
- Tweak - Adjusted logo placement when "Design checkout" is selected.
- Tweak - Updated logo sizes on the checkout page for better display.
- Tweak - Enhanced regeneration of the PayPlus Embedded link when the payment link expires.
- Added - Support for multiple coupons and types in PayPlus Embedded, including "Fixed cart discount" and "Fixed product discount" (both checkouts).
- Tweak - Added a "Page expired" message with a reload option in a popup.
- Tweak - Added nonce verification for admin notices.

## [7.3.8] = 25-12-2024 - (Nico-Robin)

- Fix - Refund invoices were not created if the charge invoice was not created beforehand. This has been corrected.
- Tweak - Adjusted the margin and padding of Express Checkout buttons.

## [7.3.6] = 24-12-2024 - (Sung Jin-woo)

- Fix - Only the main PayPlus gateway is now displayed when adding a payment method (to save a credit card token).
- Added - Option to hide the number of payments for the Bit payment method.
- Added - A special notice regarding the VAT change that will occur January 1st has been added for this version.
- Tweak - Added security check to verify the order ID and improved performance of the PayPlus Embedded Subgateway.
- Tweak - Adjusted the size and framing of Express Checkout buttons on the checkout page.
- Tweak - PayPlus Cron and the PayPlus orders check button will now attempt to run at least 4 times before giving up on an order (up from 2 attempts).

## [7.3.5] = 15-12-2024 - (Saiki K)

- Tweak - Replaced the headline text with the Invoice+ logo at the top of the column on the All Orders page.
- Tweak - Renamed the getPayPlusPayload function to getHostedPayload to correct its inaccurate naming.

## [7.3.3] = 12-12-2024 - (Powder)

- Fix - PayPlus Embedded - Resolved an issue where coupons/discounts did not account for taxes on stores with exclusive prices and tax management enabled.
- Tweak - PayPlus Embedded - Improved payload validation before payment, added error messages with reload functionality for payment failures, and implemented minor refactoring to enhance performance by reducing unnecessary checks.
- Tweak - Alertify is now loaded locally to comply with WordPress plugin check requirements.

## [7.3.2] = 10-12-2024 - (Jinx)

- Fixed - Resolved issues with creating refunds for PayPal through Invoice+ after the refactor.
- Logs - Added logging for the invoice creation process.
- Tweak - Removed "hostedFields" (PayPlus Embedded) from manual payment Invoice+ creation.

## [7.3.1] = 08-12-2024 - (Heimerdinger)

- Added - Error messages in PayPlus Embedded now appear at the bottom of the form with a fade-out animation and counter, consistent with the payment pages.
- Added - Support for the "paying_vat" setup in PayPlus Embedded.
- Added - Plugin integrity check during activation.
- Added - Option to block the creation of Invoice+ documents for PayPal via plugin settings.
- Added - "Select Your Cards" feature (optional) to display selected credit card logos from the plugin settings. This affects both the PayPlus main gateway and PayPlus Embedded.
- Fixed - Apple Pay script now loads correctly on websites using iframes.
- Fixed - Error messages were not displayed properly in the new Blocks Checkout; this issue has been resolved.
- Tweak - Enhanced translations for error messages in PayPlus Embedded.
- Tweak - Updated translations for cron options.
- Tweak - Improved plugin sanitation and adherence to WordPress standards via Plugin Check.
- Refactored - Enhanced the process for Invoice+ refunds.
- Removed - Custom icons added via plugin settings using pasted links have been removed and replaced with the "Select Your Cards" feature.

## [7.3.0] = 27-11-2024 - (Ratchet)

- Fix - Resolved - Addressed an issue where Invoice+ documents for orders paid using a PayPal payment plugin (other than PayPlus) were incorrectly labeled as "Other" These documents will now accurately display "PayPal" as the payment method when applicable.

## [7.2.9] = 26-11-2024 - (Ironhide)

- Added - An option to hide the number of payments on Google Pay and Apple Pay payment pages (e.g., to display only a single payment). This option can be configured in each payment method's settings.
- Tweak - Restricted the optional callback in settings to accept only HTTP or HTTPS links.

## [7.2.8] = 25-11-2024 - (PrimeWithFix3 :)

- Fix - Fix - PayPlus Embedded origin for testmode and production.

## [7.2.7] = 25-11-2024 - (PrimeWithFix2 :)

- Fix - Small fix for refund invoices - removed usage of saved payloads.

## [7.2.6] = 24-11-2024 - (PrimeWithFix)

- Fix - Loading iframe issue in redirect and on the next page fixed.

## [7.2.5] = 24-11-2024 - (Prime)

- Add - PayPlus Embedded: An embedded credit card payment form that eliminates the need for a separate payment page during the checkout process. This form is preloaded on the checkout page, allowing customers to securely enter their payment details and complete the transaction seamlessly.

The new feature can be enabled via the admin settings menu under "Subgateways." It can function as a standalone option or alongside existing payment pages. Note that PayPlus Embedded supports credit card payments exclusively.

## [7.2.3] = 18-11-2024 - (Starscream)

- Added - PayPlus cron now processes "cancelled" or "pending" orders that are over 30 minutes old, created today, have a payment_page_uid, and do not have the cron test flag (to avoid retesting already tested orders).
  Orders that were successful and cancelled manually will not be tested or updated via cron.

## [7.2.1] = 14-11-2024 - (Octopus)

- Tweak - The Apple Pay script is now loaded locally from the plugin.

## [7.2.0] - 10-11-2024 - (Optimus)

- Add - Hide "Create document" (Invoice+) option if `payplus_status` is "rejected".
- Add - Display payment status in the PayPlus metabox.
- Add - Logs for payloads in order meta.
- Add - Utilize saved logs for creating refunds (Invoice+), ensuring refund data for products matches the original invoice creation, rather than the current product or site settings.
- Tweak - Express checkout shipping now supports minimum amount rules for displaying free/flat rate and is sorted.
- Tweak - Improved icon resolution.
- Fix - Resolved missing setting error that occurred on some fresh installations.

## [7.1.8] - 28-10-2024 - (Ken)

- Add - Transaction UID handling to the payPlusIpn function.
- Tweak - Callbacks are now consistently received locally and forwarded to the "Callback URL" when defined in plugin settings.

## [7.1.7] - 27-10-2024 (Ryu)

- Fix - Callback response.

## [7.1.6] - 2024-10-13 - (Kaos)

- Fix - Subscription order renewals.
- Fix - Nonce verification on IPN response for certain users.
- Add - Option to force Apple Pay script from admin settings.
- Add - Updated shipping functions for express checkout.
- Tweak - Improved menu translations.

## [7.1.5] - 2024-09-12 - (MonkeyDLuffy)

- Fix - Fixed post function user-agent.
- Add - Added .pot file.

## [7.1.4] - 2024-09-11 - (Robotnik)

- Add - PayPlus orders validator button in the side menu (can be added via plugin advanced settings) and function added—similar to the cron function but manual—for admins only.
- Add - Show/Hide payment sub-gateways in the side menu (setting available in PayPlus advanced features).
- Add - Displaying manual payments (admin-created) in the PayPlus metabox.
- Add - Apple script is now added automatically to all iframes if needed in both checkouts.
- Add - Added support for free shipping minimum amount conditions for express checkout.
- Fix - Adjusted iframe width in both checkouts on mobile view; also fixed the close frame button to stay at the top of the frame.
- Fix - Resolved PHP warning generated from the IP check function, which was missing an `isset` check.
- Fix - When a translation doesn't exist for "API Mode" in admin settings, display it in English.
- Fix - Corrected behavior of product/item VAT sent to IPN or Invoice+ documents.
- Fix - Express Checkout did not display in the last two versions in the classic checkout due to a sanitation error.
- Fix - Fixed duplicate creation of invoice on "cod - cash on delivery" or "bacs - bank transfer" when "issue an automatic tax invoice" is checked in Invoice+.
- Tweak - Display multiple charge invoice documents on the orders page and inside the order page metabox.
- Tweak - Updated token payment error note (for token payments made from the admin).
- Tweak - Updated Alertify.js version.
- Tweak - Error message display on mobile "New Checkout Blocks" was too small.
- Tweak - Improved PayPlus IPN function to eliminate PHP warnings.
- Tweak - Updated some buttons and colors on the orders page.
- Tweak - Sanitation and security fixes according to "Plugin Check" plugin repository requirements.
- Tweak - Block/Disable editing custom fields option (available in PayPlus advanced features).
- Tweak - Fixed styling of the Express Checkout button in classic checkout.
- Change - On subscription orders (orders that contain at least one subscription product), only credit card payments can be used. Now, only the credit card payment method will be displayed and available.

## [7.1.1] - 2024-08-18 - (The Doctor)

- Fix - Resolved an issue where classic checkout fields were not displaying correctly due to multipass icons logic.
- Fix - Corrected missing CSS class on the order admin page.
- Fix - Fixed a redirect issue on the "Thank You" page for users with specific plugins by sanitizing URLs with ampersands.
- Fix - Addressed a bug where JS was not refreshing payment method fields and totals in classic checkout due to a commented line.
- Fix - Fixed an issue where invoices generated for token payments in certain flows were incorrectly labeled as “other” instead of displaying the correct details.
- Add - Added the ability for store managers or admins to make token payments through the edit orders page.
- Add - Introduced a PayPlus cron checker that, if activated, runs every hour. It checks for orders created in the last two hours with a “pending” status and processes IPNs if a payment page request UID is present.
- Add - Added new settings for token payments and the PayPlus cron checker.
- Add - Introduced an option to add custom icons below or instead of the default PayPlus icon in the Checkout Page Options.

## [7.0.9] - 2024-07-15 - (Street Fighter)

- Add - Multipass icons will change with fade in and out on the checkout page.
- Add - Multipass clubs select in plugin settings.
- Add - Brand UID for Sandbox/Development mode.
- Add - Hide products in Invoice+ documents - Option to use "General Product".
- Add - Transaction CC Issuer and Brand name added to PayPlus metabox.
- Change - Invoice+ admin settings language selector in capital letters.
- Change - Design changes for orders: Manual invoice creation tables,manual refunds creation tables and manual payments creaion tables.
- Tweak - Sandbox/Development mode displayed in RED color in plugin settings.
- Fix - Missing nonce in express checkout.
- Fix - Express Checkout activation.
- Fix - Code Refactor for creation of refunds, invoices and receipts.
- Fix - Invoice+ refunds for "General Product" or partial refunds in automatic and manual creation.
- Fix - WP_Filesystem() function check before usage.
- Fix - Corrected redirect link after order refund action via admin (This occured mainly on sites with order edit links like : /wp-admin/post.php?post=167&action=edit...).
- Fix - Callbacks were blocked for some clients because of imporper nonce handling.

## [7.0.8] - 2024-07-15 - (Shinobi)

- Fix - Enable/Disable option in Basic Settings wasn't connected to the correct setting.
- Fix - On bit successful transactions through "uPay" the redirect to thank you page is now corrected for both mobile and desktop.
- Fix - Major security code refactor and updates.
- Add - Admin settings visual changes - In an approach to make the plugin setup easier and clearer.
- Add - Show current API environment mode.
- Add - According to the current API environment mode, display the correct set of keys and hide the other.
- Add - In MULTIPASS method settings - Show warning if transaction type is set for "Authorization" - MULTIPASS only works with "Charge".
- Add - Iframe display of PayPlus FAQ pages plugin settings.

## [7.0.7] - 2024-07-03 - (Dracula)

- Add - PayPlus response json added for express checkout - PayPlus metabox.
- Add - Option to show/hide the PayPlus dedicated metabox on the order page.
- Add - Option to save the PayPlus transaction data to the order note or not... (appears in the metabox)
- Fix - Update order status (on-hold) on callback ipn response for J5 (Approval).
- Fix - In WooCommerce Classic Checkout Page: Show only the selected method description and hide the others.
- Tweak - Express Checkout button design - corrected height of iframe.

## [7.0.6] - 2024-07-01 - (Belmont)

- Fix - Missing options caused debug errors - After update from older versions some website experienced missing options that should have been created automatically. Code now handles the missing options correctly.
- Fix - Fixed auto create payplus error page function.
- Fix - Malformed json received with " inside a string of the json sometimes returns from the PayPlus CRM (in the company name for example), it is now fixed and re-saved as correct json.
- Change - Blocks file name was changed to the new naming convention - part of code refactoring.

## [7.0.2] - 2024-06-30 - (Alucard)

- Change - If Multipass payment is turned on in the payment page it will always show other payment methods (Due to Multipass demand that if there isn't enough balance to cover the order with the voucher customers will always be able to add credit-card payment or else).
- Add - Payplus data metabox - Show all transactions - not only the last one - including related transactions with the total of all at the bottom.
- Add - Payplus data metabox - Show method of payment in the displayed data.
- Tweak - Design changes in settings and metaboxes - logos and colors.
- Tweak - On all orders display page - if there is only one invoice+ document it will be shown as a link and if more than one the arrow list will be displayed.
- Tweak - Express Checkout - Small design changes for mobile and desktop.

## [7.0.1] - 2024-06-27 - (Megaman)

- Fix - Small but important J5 fix for invoices with split payments.

## [6.6.9] - 2024-06-24 - (WonderBoy)

- Add - Iframe in the same page in WooCommerce Checkout Blocks.
- Add - Iframe popup in WooCommerce Checkout Blocks.
- Add - Error handling in WooCommerce Checkout Blocks.
- Add - Basic Settings Tab - Setup the plugin most important settings and start working immediately. This tab holds the main settings to activate the plugin. These are still available in the regular "Settings" Tab also.
- Fix - Removed filter: 'acf/settings/remove_wp_meta_box' was supposed to show custom fields on website with ACF, However it caused heavy load times - In future releases a diffrent solution will be offered.
- Add - New logos!
- Tweak - Code refactoring - Admin fields and settings were moved to their own files and are loaded with static functions for better readability.
- Fix - Get meta data for products transaction type and balance_name.
- Change - PayPlus Error Page - No longer uses a short code - it displays a simple text message - users can edit it or create a different page with the same permlink instead.
- Tweak - Css cache is updated according to the version, will refresh on update, no need to manually refresh.
- Tweak - Minified all css and js files in use.
- Add - Auto activate newly joined payment method (bit,google-pay,apple-pay...) in settings from PayPlus support (Happens only once on joining to service).
- Add - Payplus data metabox inside order page.
- Fix - Only one payment page per domain.

## [6.6.8] - 2024-05-03 - (Eggman)

### Changes

- Add - Display PayPlus Invoice+ charges and refunds in a dedicated metabox in the order page.
- Add - Option to hide the Invoice+ links in the order notes in Invoice+ settings.
- Add - Display PayPlus Invoice+ docs without activation of Invoice+.
- Add - Display PayPlus Invoice+ refunds and invoices in all orders page via show/hide list arrow button.
- Fix - Fire Completed is fired only if not default-woo is selected and not together.
- Add - Hide Delete/Update custom fields - with option in the settings to be cancelled - default is yes.
- Tweak - Location of plugin credit (bottom of the page in plugin settings).
- Tweak - Hide PayPlus loader if "Make Payment" fails because amount is larger than allowed.
- Change - Disable express checkout functions run if not enabled.
- Fix - Check if product variable is a valid product object in express checkout function.
- Add - Prepare plugin support for Secure3d - with saved cards only.
- Fix - Bit payments redirection after successful order purchase from uPay on mobile phones.
- Tweak - Database version update - refactored options check and settings to run only when needed.
- Add - Payplus data metabox inside order page.
- Fix - Only one payment page per domain.

## [6.6.7] - 2024-05-29 - (Knuckles)

### Changes

- Tweak - Multiple refunds can now be done in an automatic way as well as manual.
- Tweak - Some hebrew translations were fixed.
- Tweak - Added description to fire completed configuration option.
- Tweak - Added error message when an error occurs on "Make Payment" in admin orders edit.
- Fix - "Make Payment" button for J5 payment now allows admin to charge up until original J5 charge.
- Fix - Removed short code usage with payplus error page.

## [6.6.5] - 2024-05-26 - (Tails)

### Changes

- Tweak - New apple developer merchantid domain association file.
- Tweak - Show 0 priced products in invoices.
- Tweak - "Get PayPlus Data" button now adds all payplus meta fields to the order meta.
- Fix - Invoices created with "Get PayPlus Data" button will have correct payment method data.

## [6.6.4] - 2024-05-26 - (Sonic)

### Changes

- Fix - Bug preventing save users in admin.
- Fix - Show correct SKU when invoice with more than one variation product exist.
- Add - Mark in red - When Invoice+ is enabled shows the user which fields must be set.

## [6.6.3] - 2024-05-19 - (The New Way)

### Changes

- Add - Check/Get order - ipn data from payplus in Admin orders via button click.
- Add - "Website code" - Added to Invoice+: Add a unique string for each website if you have more than one website connected to our gateway.
- Add - Save credit card checkbox in new WooCommerce Checkout Blocks.
- Tweak - Refactor for meta data to use High Performance Order Storage - HPOS with support for stores without - will be supported for traditional post meta records - for existing orders and stores that have no current support for HPOS.
- Add - Legacy post meta support checkbox - Default is checked - In future releases this will be unchecked. (Plugin users that have been using our gateway up until now will be able to view all data that was stored in the post meta fields) - for more information regarding HPOS go to: https://woocommerce.com/document/high-performance-order-storage/
- Add - Invoice check and update to admin on creation - If an invoice has already been created and for some reason it has not been updated to the admin orders panel, it's link will appear and it's data will be shown without duplicate creation.
- Add - Notice for customer when they update their billing address. (Regarding saved tokens)
- Fix - Create invoice in a non-automatic management interface in different amount than the original order.
- Fix - Save credit cards tokens - during checkout. (Supported on both classic and new checkout blocks).
- Fix - Payments with saved tokens now work on all checkout pages (Redirect, Iframe, Iframe on the same page, Iframe in a pop-up).
- Fix - Save credit card tokens - no duplicates.
- Fix - Removed log warnings for non-existing keys.
- Fix - Save credit card token with brand name. (works only with newly saved card tokens from now on)
- Fix - Correct display information on invoice for card on invoice creation with token payment.
- Fix - Display correct currency on automatic invoice creation.
- Fix - Add/Save Payment methods through "My account -> Payment methods" now saves the token with customer default billing and will work on checkout (When billing information is the same).
- Fix -J5 Invoice creation from admin with partial amount paid - fixed.

## [6.6.2] - 2024-02-01

### Changes

- Add - Support for the new WooCommerce Checkout Blocks.
