<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * PayPlus Product Syncer - PayPlus App Integration (developer guide v1.3).
 *
 * The store is a "PayPlus app" for one merchant:
 *  - signs every request with the app key / secret (X-App-Key, X-Timestamp, X-Hmac),
 *  - logs in with the merchant's own PayPlus API key + secret key to get a bearer token,
 *  - installs the app and registers the merchant's BULK_PRODUCTS / BULK_CATEGORIES import routes,
 *  - answers "Sync now" with a JSON Lines catalog file,
 *  - sends catalog events (create / update / delete) when products or categories change,
 *  - receives signed INVENTORY events and applies the stock delta.
 */
class WC_PayPlus_Product_Syncer
{
    const LOG_SOURCE       = 'payplus-product-syncer';
    const API_PATH         = '/v1/payplus-api';
    const REST_NAMESPACE   = 'payplus/v1';
    const EXPORT_DIR       = 'payplus-syncer';
    const MAX_LINE_BYTES   = 2000000;
    const EXPORT_BATCH     = 200;
    const EXPORT_STALL     = 900;
    const STATUS_POLL      = 120;
    const STATUS_MAX_POLLS = 60;
    const CATEGORIES_GATE  = 'payplus_syncer_categories_export';
    const CATEGORIES_GRACE = 30;
    const CATEGORIES_WAIT  = 20;

    /** @var bool Set while applying a stock change that came from PayPlus, so it is not echoed back. */
    private static $skip_stock_sync = false;

    /** @var array<int,string> Product ids queued during this request (id => ISO time). */
    private static $pending_products = array();

    /** @var array<int,string> Product ids queued for delete during this request (id => ISO time). */
    private static $pending_deletes = array();

    /** @var bool */
    private static $shutdown_registered = false;

    /**
     * Constructor - register hooks.
     */
    public function __construct()
    {
        add_action('wp_ajax_payplus_syncer_save_settings', [__CLASS__, 'ajax_save_settings']);
        add_action('wp_ajax_payplus_syncer_connect', [__CLASS__, 'ajax_connect']);
        add_action('wp_ajax_payplus_syncer_disconnect', [__CLASS__, 'ajax_disconnect']);
        add_action('wp_ajax_payplus_syncer_force_disconnect', [__CLASS__, 'ajax_force_disconnect']);
        add_action('wp_ajax_payplus_syncer_toggle_auto_sync', [__CLASS__, 'ajax_toggle_auto_sync']);
        add_action('wp_ajax_payplus_syncer_sync_all', [__CLASS__, 'ajax_sync_all']);
        add_action('admin_post_payplus_syncer_download_export', [__CLASS__, 'download_export_file']);

        // Background jobs (Action Scheduler when available, WP-Cron otherwise).
        add_action('payplus_syncer_run_export', [__CLASS__, 'run_export_job'], 10, 3);
        add_action('payplus_syncer_export_batch', [__CLASS__, 'job_export_batch'], 10, 1);
        add_action('payplus_syncer_export_finalize', [__CLASS__, 'job_export_finalize'], 10, 1);
        add_action('payplus_syncer_export_send', [__CLASS__, 'job_export_send'], 10, 1);
        add_action('payplus_syncer_export_status', [__CLASS__, 'job_export_status'], 10, 1);
        add_action('payplus_syncer_export_watchdog', [__CLASS__, 'job_export_watchdog'], 10, 1);
        add_action('payplus_syncer_send_product', [__CLASS__, 'job_send_product'], 10, 2);
        add_action('payplus_syncer_delete_product', [__CLASS__, 'job_delete_product'], 10, 2);
        add_action('payplus_syncer_send_category', [__CLASS__, 'job_send_category'], 10, 2);
        add_action('payplus_syncer_delete_category', [__CLASS__, 'job_delete_category'], 10, 2);
        add_action('payplus_syncer_sync_all_job', [__CLASS__, 'job_sync_all'], 10, 1);
        add_action('payplus_syncer_cleanup_file', [__CLASS__, 'job_cleanup_file'], 10, 1);

        $settings = get_option('woocommerce_payplus-payment-gateway_settings');
        if (empty($settings['enable_partners_features']) || $settings['enable_partners_features'] !== 'yes') {
            return;
        }

        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);

        if (self::is_installed() && get_option('payplus_syncer_auto_sync', 'no') === 'yes') {
            add_action('woocommerce_new_product', [__CLASS__, 'on_product_saved'], 20, 1);
            add_action('woocommerce_update_product', [__CLASS__, 'on_product_saved'], 20, 1);
            add_action('woocommerce_new_product_variation', [__CLASS__, 'on_product_saved'], 20, 1);
            add_action('woocommerce_update_product_variation', [__CLASS__, 'on_product_saved'], 20, 1);
            add_action('untrashed_post', [__CLASS__, 'on_product_saved'], 20, 1);
            add_action('wp_trash_post', [__CLASS__, 'on_product_removed'], 10, 1);
            add_action('before_delete_post', [__CLASS__, 'on_product_removed'], 10, 1);
            add_action('woocommerce_product_set_stock', [__CLASS__, 'on_stock_changed'], 10, 1);
            add_action('woocommerce_variation_set_stock', [__CLASS__, 'on_stock_changed'], 10, 1);
            add_action('created_product_cat', [__CLASS__, 'on_category_saved'], 10, 1);
            add_action('edited_product_cat', [__CLASS__, 'on_category_saved'], 10, 1);
            add_action('delete_product_cat', [__CLASS__, 'on_category_deleted'], 10, 4);
        }
    }

    /* ------------------------------------------------------------------
     * Settings / state helpers
     * ---------------------------------------------------------------- */

    private static function log($level, $message)
    {
        if (!function_exists('wc_get_logger')) {
            return;
        }
        wc_get_logger()->log($level, $message, array('source' => self::LOG_SOURCE));
    }

    private static function is_test_mode()
    {
        $options = get_option('woocommerce_payplus-payment-gateway_settings');
        return isset($options['api_test_mode']) && $options['api_test_mode'] === 'yes';
    }

    /**
     * Merchant's own PayPlus API key + secret key (used only for the login).
     *
     * @return array{0:string,1:string}
     */
    private static function get_merchant_keys()
    {
        $options = get_option('woocommerce_payplus-payment-gateway_settings');
        $test    = self::is_test_mode();
        $api     = $test ? ($options['dev_api_key'] ?? '') : ($options['api_key'] ?? '');
        $secret  = $test ? ($options['dev_secret_key'] ?? '') : ($options['secret_key'] ?? '');
        return array((string) $api, (string) $secret);
    }

    /**
     * Integration gateway base URL for the current mode (plugin constants, like the payment API URLs).
     * The syncer calls {base}/v1/payplus-api/...
     */
    public static function get_base_url()
    {
        if (self::is_test_mode()) {
            $base = defined('PAYPLUS_INTEGRATION_URL_DEV') ? PAYPLUS_INTEGRATION_URL_DEV : '';
        } else {
            $base = defined('PAYPLUS_INTEGRATION_URL_PRODUCTION') ? PAYPLUS_INTEGRATION_URL_PRODUCTION : '';
        }
        return untrailingslashit((string) apply_filters('payplus_syncer_base_url', $base));
    }

    /**
     * Identity (login / refresh) URL for the current mode (plugin constants).
     */
    public static function get_identity_url()
    {
        if (self::is_test_mode()) {
            $url = defined('PAYPLUS_INTEGRATION_IDENTITY_URL_DEV') ? PAYPLUS_INTEGRATION_IDENTITY_URL_DEV : '';
        } else {
            $url = defined('PAYPLUS_INTEGRATION_IDENTITY_URL_PRODUCTION') ? PAYPLUS_INTEGRATION_IDENTITY_URL_PRODUCTION : '';
        }
        return untrailingslashit((string) apply_filters('payplus_syncer_identity_url', $url));
    }

    private static function get_app_key()
    {
        return trim((string) get_option('payplus_syncer_app_key', ''));
    }

    private static function get_app_secret()
    {
        return self::decrypt((string) get_option('payplus_syncer_app_secret', ''));
    }

    private static function is_installed()
    {
        return get_option('payplus_syncer_company_uuid', '') !== '' && get_option('payplus_syncer_installed', 'no') === 'yes';
    }

    private static function has_app_config()
    {
        return self::get_app_key() !== '' && self::get_app_secret() !== '' && self::get_base_url() !== '' && self::get_identity_url() !== '';
    }

    private static function missing_config_message()
    {
        $missing = array();
        if (self::get_app_key() === '') {
            $missing[] = __('app key', 'payplus-payment-gateway');
        }
        if (self::get_app_secret() === '') {
            $missing[] = __('app secret', 'payplus-payment-gateway');
        }
        $parts = array();
        if ($missing) {
            $parts[] = sprintf(
                /* translators: %s: missing fields */
                __('Missing %s: issued by PayPlus when the app is registered (not returned by the login). Enter them above and save.', 'payplus-payment-gateway'),
                implode(', ', $missing)
            );
        }
        if (self::get_base_url() === '' || self::get_identity_url() === '') {
            $parts[] = self::is_test_mode()
                ? __('The test integration URLs are not set.', 'payplus-payment-gateway')
                : __('Live mode: the production integration URLs from PayPlus are not set yet. Use test mode for now.', 'payplus-payment-gateway');
        }
        return implode(' ', $parts);
    }

    /* Secrets and tokens are stored encrypted (never autoloaded). */
    private static function encrypt($plain)
    {
        $plain = (string) $plain;
        if ($plain === '') {
            return '';
        }
        if (!function_exists('openssl_encrypt')) {
            return 'p:' . bin2hex($plain); // No OpenSSL on this server: stored as-is (never autoloaded).
        }
        $key    = hash('sha256', wp_salt('auth'), true);
        $iv     = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return 'e:' . bin2hex($iv . $cipher);
    }

    private static function decrypt($stored)
    {
        $stored = (string) $stored;
        if ($stored === '') {
            return '';
        }
        if (strpos($stored, 'p:') === 0) {
            $plain = hex2bin(substr($stored, 2));
            return is_string($plain) ? $plain : '';
        }
        if (strpos($stored, 'e:') !== 0 || !function_exists('openssl_decrypt')) {
            return '';
        }
        $raw = hex2bin(substr($stored, 2));
        if (!is_string($raw) || strlen($raw) < 17) {
            return '';
        }
        $key   = hash('sha256', wp_salt('auth'), true);
        $plain = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, 16));
        return is_string($plain) ? $plain : '';
    }

    private static function update_secret_option($name, $value)
    {
        if (get_option($name, null) === null) {
            add_option($name, $value, '', 'no');
        } else {
            update_option($name, $value, false);
        }
    }

    private static function iso_now()
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    /* ------------------------------------------------------------------
     * HTTP: signing, login / refresh, requests
     * ---------------------------------------------------------------- */

    /**
     * Low level request. Returns array(code, json, raw) or WP_Error.
     */
    private static function http($method, $url, $body, $headers)
    {
        $args = array(
            'method'      => $method,
            'timeout'     => 25,
            'redirection' => 0,
            'headers'     => $headers,
        );
        if ($body !== null && $body !== '') {
            $args['body'] = $body;
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $raw = wp_remote_retrieve_body($response);
        return array(
            'code' => (int) wp_remote_retrieve_response_code($response),
            'json' => json_decode($raw, true),
            'raw'  => $raw,
        );
    }

    /**
     * Identity service call (login / refresh): JSON, NOT signed.
     */
    private static function identity_call($path, $payload)
    {
        $identity = self::get_identity_url();
        if ($identity === '') {
            return new WP_Error('payplus_syncer_no_identity', __('Identity URL is not set.', 'payplus-payment-gateway'));
        }
        $url = $identity . $path;
        self::log('info', 'Identity request: POST ' . $url . ' payload ' . wp_json_encode(self::mask_secrets($payload)));

        $res = self::http('POST', $url, wp_json_encode($payload), array('Content-Type' => 'application/json'));

        if (is_wp_error($res)) {
            self::log('error', 'Identity response: POST ' . $url . ' - ' . $res->get_error_message());
            return $res;
        }
        $body = is_array($res['json']) ? wp_json_encode(self::mask_secrets($res['json'])) : self::trunc($res['raw'], 2000);
        self::log($res['code'] === 200 ? 'info' : 'error', 'Identity response: POST ' . $url . ' -> HTTP ' . $res['code'] . ' body ' . $body);
        return $res;
    }

    /**
     * Copy of a login / refresh payload or response that is safe to log: keys, secrets and tokens are masked.
     */
    private static function mask_secrets($data)
    {
        if (!is_array($data)) {
            return $data;
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::mask_secrets($value);
            } elseif ($key === 'password' && is_string($value)) {
                $data[$key] = '*** (' . strlen($value) . ' chars)';
            } elseif (in_array($key, array('username', 'access_token', 'refresh_token'), true) && is_string($value)) {
                $data[$key] = self::mask_value($value);
            }
        }
        return $data;
    }

    /**
     * Whole incoming body for the log, with customer and card details masked.
     */
    private static function loggable_incoming_body($raw)
    {
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            return self::trunc($raw, 2000);
        }
        return self::trunc(wp_json_encode(self::mask_event_pii($json)), 50000);
    }

    private static function mask_event_pii($data)
    {
        foreach ($data as $key => $value) {
            if ($key === 'card_information' && is_array($value)) {
                $data[$key] = array('four_digits' => $value['four_digits'] ?? null);
            } elseif (is_array($value)) {
                $data[$key] = self::mask_event_pii($value);
            } elseif (is_string($value) && $value !== '' && in_array($key, array('customer_email', 'email', 'phone', 'vat_number', 'card_holder_name', 'street', 'house_number', 'apartment', 'entrance'), true)) {
                $data[$key] = self::mask_value($value);
            }
        }
        return $data;
    }

    private static function mask_value($value)
    {
        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($value, 0, 4) . '...' . substr($value, -4) . ' (' . $len . ' chars)';
    }

    private static function store_tokens($json)
    {
        if (is_array($json) && empty($json['access_token']) && isset($json['data']) && is_array($json['data'])) {
            $json = $json['data'];
        }
        if (!is_array($json) || empty($json['access_token'])) {
            return false;
        }
        $old     = self::get_tokens();
        $expires = isset($json['expires_in']) ? (int) $json['expires_in'] : 86400;
        $refresh = !empty($json['refresh_token']) ? (string) $json['refresh_token'] : ($old['refresh_token'] ?? '');
        $refresh_expires = 0;
        if (!empty($json['refresh_token_expires_at'])) {
            $ts = strtotime((string) $json['refresh_token_expires_at']);
            $refresh_expires = $ts ? $ts : 0;
        } elseif (!empty($old['refresh_expires_at']) && empty($json['refresh_token'])) {
            $refresh_expires = (int) $old['refresh_expires_at'];
        }
        $data = array(
            'access_token'       => (string) $json['access_token'],
            'expires_at'         => time() + $expires,
            'refresh_token'      => $refresh,
            'refresh_expires_at' => $refresh_expires,
        );
        self::update_secret_option('payplus_syncer_tokens', self::encrypt(wp_json_encode($data)));
        return true;
    }

    private static function get_tokens()
    {
        $data = json_decode(self::decrypt((string) get_option('payplus_syncer_tokens', '')), true);
        return is_array($data) ? $data : array();
    }

    private static function login()
    {
        list($api_key, $secret_key) = self::get_merchant_keys();
        $mode = self::is_test_mode() ? 'test (dev_api_key / dev_secret_key)' : 'live (api_key / secret_key)';
        self::log('info', 'Merchant login started, mode ' . $mode . '.');
        if ($api_key === '' || $secret_key === '') {
            self::log('error', 'Merchant login aborted: API key or secret key is empty in the gateway settings for mode ' . $mode . '.');
            return new WP_Error('payplus_syncer_no_keys', __('The PayPlus API key / secret key are not set in the gateway settings (for the current mode).', 'payplus-payment-gateway'));
        }
        $res = self::identity_call('/login', array(
            'username'  => $api_key,
            'password'  => $secret_key,
            'user_type' => 'company',
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        if ($res['code'] !== 200 || !self::store_tokens($res['json'])) {
            $json = is_array($res['json']) ? $res['json'] : array();
            $desc = $json['results']['description'] ?? $json['description'] ?? $json['message'] ?? $json['error'] ?? '';
            $desc = is_string($desc) ? $desc : '';
            self::log('error', 'Merchant login failed: HTTP ' . $res['code'] . ' ' . $desc);
            return new WP_Error('payplus_syncer_login_failed', sprintf(
                /* translators: 1: HTTP status, 2: reason */
                __('Merchant login failed (HTTP %1$d) %2$s', 'payplus-payment-gateway'),
                $res['code'],
                $desc
            ));
        }
        $tokens = self::get_tokens();
        self::log('info', 'Merchant login OK. Token expires ' . gmdate('Y-m-d H:i:s', (int) ($tokens['expires_at'] ?? 0)) . ' UTC, refresh token ' . (empty($tokens['refresh_token']) ? 'missing' : 'saved') . '.');
        return true;
    }

    /**
     * Returns a valid merchant access token (refreshing / logging in when needed).
     *
     * @param bool $force Discard the stored token and get a new one.
     * @return string|WP_Error
     */
    private static function get_access_token($force = false)
    {
        $tokens = self::get_tokens();
        if (!$force && !empty($tokens['access_token']) && (int) $tokens['expires_at'] > time() + 300) {
            return $tokens['access_token'];
        }
        if (!empty($tokens['refresh_token']) && (empty($tokens['refresh_expires_at']) || (int) $tokens['refresh_expires_at'] > time() + 60)) {
            $res = self::identity_call('/refresh', array('refresh_token' => $tokens['refresh_token']));
            if (!is_wp_error($res) && $res['code'] === 200 && self::store_tokens($res['json'])) {
                $tokens = self::get_tokens();
                return $tokens['access_token'];
            }
        }
        $logged = self::login();
        if (is_wp_error($logged)) {
            return $logged;
        }
        $tokens = self::get_tokens();
        return $tokens['access_token'] ?? new WP_Error('payplus_syncer_no_token', __('No access token.', 'payplus-payment-gateway'));
    }

    /**
     * Signed request to the PayPlus app gateway.
     *
     * @param string      $method     HTTP method.
     * @param string      $path       Path relative to {base}/v1/payplus-api, or an absolute https URL (callback_url).
     * @param array|null  $body       JSON body, or null for none.
     * @param bool        $with_token Add the merchant's bearer token.
     * @param bool        $retry      Internal: retry once on 401 with a fresh token.
     * @return array|WP_Error array(code, json, raw)
     */
    private static function api_call($method, $path, $body = null, $with_token = true, $retry = true)
    {
        if (!self::has_app_config()) {
            return new WP_Error('payplus_syncer_no_config', __('App key and app secret must be set first, and the integration gateway and identity URLs must be configured for the current mode.', 'payplus-payment-gateway'));
        }

        $url = (strpos($path, 'https://') === 0) ? $path : self::get_base_url() . self::API_PATH . $path;

        $raw_body  = ($body === null) ? '' : wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $headers   = array(
            'X-App-Key'   => self::get_app_key(),
            'X-Timestamp' => $timestamp,
            'X-Hmac'      => hash_hmac('sha256', $timestamp . '.' . $raw_body, self::get_app_secret()),
        );
        if ($raw_body !== '') {
            $headers['Content-Type'] = 'application/json';
        }
        if ($with_token) {
            $token = self::get_access_token(false);
            if (is_wp_error($token)) {
                return $token;
            }
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        self::log('info', sprintf(
            'Request: %s %s | X-App-Key %s | X-Timestamp %s (%s UTC) | X-Hmac %s | Authorization %s | body %s',
            $method,
            $url,
            $headers['X-App-Key'] === '' ? '(empty)' : self::mask_value($headers['X-App-Key']),
            $timestamp,
            gmdate('Y-m-d H:i:s', (int) $timestamp),
            substr($headers['X-Hmac'], 0, 8) . '...',
            isset($headers['Authorization']) ? 'Bearer ' . self::mask_value(substr($headers['Authorization'], 7)) : '(none)',
            $raw_body === '' ? '(none)' : self::trunc($raw_body, 2000)
        ));

        $res = self::http($method, $url, $raw_body, $headers);
        if (is_wp_error($res)) {
            self::log('error', $method . ' ' . $path . ' - ' . $res->get_error_message());
            return $res;
        }

        $logged_body = is_array($res['json']) ? wp_json_encode(self::mask_secrets($res['json'])) : self::trunc($res['raw'], 2000);
        self::log($res['code'] === 200 ? 'info' : 'error', 'Response: ' . $method . ' ' . $url . ' -> HTTP ' . $res['code'] . ' body ' . $logged_body);

        if ($res['code'] === 401 && $with_token && $retry) {
            self::log('info', $method . ' ' . $path . ': HTTP 401, retrying once with a new merchant token.');
            $fresh = self::get_access_token(true);
            if (!is_wp_error($fresh)) {
                return self::api_call($method, $path, $body, $with_token, false);
            }
        }

        $desc = is_array($res['json']) ? ($res['json']['results']['description'] ?? '') : '';
        self::log($res['code'] === 200 ? 'info' : 'error', $method . ' ' . $path . ' -> HTTP ' . $res['code'] . ($desc ? ' ' . $desc : ''));
        return $res;
    }

    /**
     * Turn a failed api_call result into a readable message.
     */
    private static function error_message($res)
    {
        if (is_wp_error($res)) {
            return $res->get_error_message();
        }
        $json = is_array($res['json']) ? $res['json'] : array();
        $desc = $json['results']['description'] ?? '';
        $msg  = $json['results']['message'] ?? '';
        $out  = 'HTTP ' . $res['code'];
        if ($desc) {
            $out .= ' ' . $desc;
        }
        if ($msg) {
            $out .= ' - ' . $msg;
        }
        if (!$desc && !empty($json['error'])) {
            $out .= ' ' . (is_string($json['error']) ? $json['error'] : '');
        }
        return $out;
    }

    private static function is_ok($res)
    {
        return !is_wp_error($res) && $res['code'] === 200;
    }

    /* ------------------------------------------------------------------
     * Incoming requests from PayPlus (signed with the app secret)
     * ---------------------------------------------------------------- */

    /**
     * REST permission callback: X-PayPlus-Timestamp / X-PayPlus-Hmac = HMAC-SHA256("payplus.{ts}.{raw body}").
     */
    public static function verify_payplus_request(WP_REST_Request $request)
    {
        $timestamp = (string) $request->get_header('x_payplus_timestamp');
        $hmac      = (string) $request->get_header('x_payplus_hmac');
        $secret    = self::get_app_secret();

        // WordPress runs the permission callback twice per request (the second time for the Allow header).
        static $checked = array();
        $check_key = md5($request->get_route() . '|' . $timestamp . '|' . $hmac . '|' . $request->get_body());
        if (isset($checked[$check_key])) {
            return $checked[$check_key];
        }
        $checked[$check_key] = self::check_payplus_signature($request, $timestamp, $hmac, $secret);
        return $checked[$check_key];
    }

    private static function check_payplus_signature(WP_REST_Request $request, $timestamp, $hmac, $secret)
    {
        $remote_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        self::log('info', sprintf(
            'Incoming request: %s %s from %s | X-PayPlus-Timestamp %s | X-PayPlus-Hmac %s | body %s',
            $request->get_method(),
            $request->get_route(),
            $remote_ip,
            $timestamp === '' ? '(missing)' : $timestamp,
            $hmac === '' ? '(missing)' : substr($hmac, 0, 8) . '...',
            self::loggable_incoming_body($request->get_body())
        ));

        $reason = '';
        if ($timestamp === '' || $hmac === '') {
            $reason = 'signature headers missing';
        } elseif ($secret === '') {
            $reason = 'no app secret saved in the plugin';
        } elseif (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            $reason = 'timestamp more than 5 minutes off (server time ' . time() . ')';
        }
        if ($reason !== '') {
            self::log('error', 'Rejected request from PayPlus (' . $request->get_route() . '): ' . $reason);
            return new WP_Error('payplus_unauthorized', __('Unauthorized', 'payplus-payment-gateway'), array('status' => 401));
        }
        $expected = hash_hmac('sha256', 'payplus.' . $timestamp . '.' . $request->get_body(), $secret);
        if (!hash_equals($expected, strtolower($hmac))) {
            self::log('error', 'Rejected request from PayPlus: bad signature (' . $request->get_route() . ')');
            return new WP_Error('payplus_unauthorized', __('Unauthorized', 'payplus-payment-gateway'), array('status' => 401));
        }
        return true;
    }

    public static function register_rest_routes()
    {
        register_rest_route(self::REST_NAMESPACE, '/syncer/export/products', array(
            'methods'             => 'POST',
            'callback'            => function (WP_REST_Request $request) {
                return self::rest_bulk_export($request, 'products');
            },
            'permission_callback' => [__CLASS__, 'verify_payplus_request'],
        ));
        register_rest_route(self::REST_NAMESPACE, '/syncer/export/categories', array(
            'methods'             => 'POST',
            'callback'            => function (WP_REST_Request $request) {
                return self::rest_bulk_export($request, 'categories');
            },
            'permission_callback' => [__CLASS__, 'verify_payplus_request'],
        ));
        register_rest_route(self::REST_NAMESPACE, '/syncer/events', array(
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_events'],
            'permission_callback' => [__CLASS__, 'verify_payplus_request'],
        ));
    }

    /**
     * "Sync now": PayPlus asks for a catalog file. Answer 200 fast, build the file in the background.
     */
    private static function rest_bulk_export(WP_REST_Request $request, $type)
    {
        $body   = $request->get_json_params();
        $op     = isset($body['operation_id']) ? sanitize_text_field($body['operation_id']) : '';
        $raw_cb = isset($body['callback_url']) ? sanitize_text_field($body['callback_url']) : '';
        $cb     = self::resolve_callback_url($raw_cb);
        $co     = isset($body['company_uuid']) ? sanitize_text_field($body['company_uuid']) : '';

        if ($op === '' || $cb === '') {
            self::log('error', 'Bulk ' . $type . ' request refused: ' . ($op === '' ? 'no operation_id' : 'callback_url not on the PayPlus gateway (' . $raw_cb . ')'));
            return new WP_Error('payplus_bad_request', __('Invalid request.', 'payplus-payment-gateway'), array('status' => 400));
        }
        $my_company = (string) get_option('payplus_syncer_company_uuid', '');
        if ($my_company === '' || ($co !== '' && !hash_equals($my_company, $co))) {
            self::log('error', 'Bulk ' . $type . ' request for another / unknown company ignored.');
            return new WP_Error('payplus_bad_request', __('Unknown company.', 'payplus-payment-gateway'), array('status' => 400));
        }

        // Same operation_id can arrive more than once (retries): export only once.
        $seen = (array) get_option('payplus_syncer_seen_ops', array());
        if (in_array($op, $seen, true)) {
            self::log('info', 'Bulk ' . $type . ' operation ' . $op . ' already received - skipped.');
            return new WP_REST_Response(array('received' => true), 200);
        }
        $seen[] = $op;
        $seen   = array_slice($seen, -50);
        self::update_secret_option('payplus_syncer_seen_ops', $seen);

        self::log('info', 'Bulk ' . $type . ' operation ' . $op . ' received.');
        self::enqueue('payplus_syncer_run_export', array($type, $op, $cb));

        return new WP_REST_Response(array('received' => true), 200);
    }

    /**
     * callback_url can be absolute ({base}/v1/payplus-api/...) or relative to the gateway (/v1/payplus-api/...).
     * Only URLs on the configured gateway are accepted, because the merchant token is sent there.
     *
     * @return string Absolute URL, or '' when not allowed.
     */
    private static function resolve_callback_url($callback_url)
    {
        $callback_url = trim((string) $callback_url);
        $base         = self::get_base_url();
        if ($callback_url === '' || $base === '' || strpos($callback_url, '..') !== false) {
            return '';
        }
        if (strpos($callback_url, self::API_PATH . '/') === 0) {
            return $base . $callback_url;
        }
        if (strpos($callback_url, $base . self::API_PATH . '/') === 0) {
            return $callback_url;
        }
        return '';
    }

    /**
     * Where WooCommerce stock changes come from: PayPlus stock events (default) or PayPlus transactions.
     * Only one source is applied, so a sale is never counted twice.
     *
     * @return string 'inventory' | 'transactions'
     */
    private static function get_stock_source()
    {
        return get_option('payplus_syncer_stock_source', 'inventory') === 'transactions' ? 'transactions' : 'inventory';
    }

    /**
     * App events (INVENTORY / ORDER / TRANSACTION). Stock changes come from INVENTORY or TRANSACTION, per the stock source setting.
     */
    public static function rest_events(WP_REST_Request $request)
    {
        $body     = $request->get_json_params();
        $event_id = isset($body['event_id']) ? sanitize_text_field($body['event_id']) : '';
        $event    = isset($body['event']) ? sanitize_text_field($body['event']) : '';

        if ($event_id === '' || $event === '') {
            return new WP_Error('payplus_bad_request', __('Invalid event.', 'payplus-payment-gateway'), array('status' => 400));
        }

        // App webhooks can be shared by several merchants: only act on this store's company.
        $company    = isset($body['company_uuid']) ? sanitize_text_field($body['company_uuid']) : '';
        $my_company = (string) get_option('payplus_syncer_company_uuid', '');
        if ($my_company === '' || !hash_equals($my_company, $company)) {
            self::log('info', 'Event ' . $event . ' ' . $event_id . ' for company ' . $company . ' ignored (not this store).');
            return new WP_REST_Response(array('received' => true, 'ignored' => true), 200);
        }

        $key = 'payplus_syncer_ev_' . md5($event_id);
        if (get_transient($key)) {
            return new WP_REST_Response(array('received' => true, 'duplicate' => true), 200);
        }
        set_transient($key, 1, DAY_IN_SECONDS);

        $source = self::get_stock_source();
        if ($event === 'INVENTORY_CHANGED' && !empty($body['items']) && is_array($body['items'])) {
            if ($source === 'inventory') {
                self::apply_inventory_event($body);
            } else {
                self::log('info', 'Event ' . $event . ' ' . $event_id . ' not applied: stock is updated from transactions.');
            }
        } elseif (strpos($event, 'TRANSACTION_') === 0 && $source === 'transactions') {
            self::apply_transaction_event($body, $event_id);
        } else {
            self::log('info', 'Event received (not applied): ' . $event . ' ' . $event_id);
        }
        return new WP_REST_Response(array('received' => true), 200);
    }

    private static function apply_inventory_event($body)
    {
        $reason = isset($body['reason']) ? sanitize_text_field($body['reason']) : '';
        foreach ($body['items'] as $item) {
            if (!is_array($item) || !isset($item['delta'])) {
                continue;
            }
            $ext_id = $item['external_variant_id'] ?? ($item['external_product_id'] ?? '');
            $delta  = (int) $item['delta'];
            $pid    = absint($ext_id);
            if (!$pid || $delta === 0) {
                continue;
            }
            $product = wc_get_product($pid);
            if (!$product || !$product->managing_stock()) {
                continue;
            }
            self::$skip_stock_sync = true;
            wc_update_product_stock($product, abs($delta), $delta < 0 ? 'decrease' : 'increase');
            self::$skip_stock_sync = false;
            self::log('info', sprintf('Inventory %s: #%d delta %d', $reason, $pid, $delta));
        }
    }

    /**
     * A successful PayPlus sale lowers stock, a refund raises it. Sales of this store's own
     * WooCommerce orders are skipped: WooCommerce already changed their stock.
     *
     * @param array  $body
     * @param string $event_id
     */
    private static function apply_transaction_event($body, $event_id)
    {
        $tx     = isset($body['transaction']) && is_array($body['transaction']) ? $body['transaction'] : array();
        $data   = isset($body['data']) && is_array($body['data']) ? $body['data'] : array();
        $type   = strtolower(sanitize_text_field((string) ($body['transaction_type'] ?? '')));
        $uid    = sanitize_text_field((string) ($tx['uid'] ?? ''));
        $status = sanitize_text_field((string) ($tx['status_code'] ?? ''));
        $items  = isset($data['items']) && is_array($data['items']) ? $data['items'] : array();
        $label  = 'Transaction ' . ($type !== '' ? $type : '?') . ' ' . ($uid !== '' ? $uid : $event_id);

        if (!in_array($type, array('charge', 'refund'), true)) {
            self::log('info', $label . ': not a charge or refund - stock unchanged.');
            return;
        }
        if ($status !== '000' || $uid === '') {
            self::log('info', $label . ': not successful (status ' . $status . ') - stock unchanged.');
            return;
        }
        if (!$items) {
            self::log('info', $label . ': no items - stock unchanged.');
            return;
        }
        $order_id = self::store_order_for_transaction($tx);
        if ($order_id) {
            self::log('info', $label . ': belongs to WooCommerce order #' . $order_id . ' - stock already handled by WooCommerce.');
            return;
        }

        global $wpdb;
        $lock = 'pp_syncer_tx_' . md5($uid);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            self::log('error', $label . ': busy (another request is applying it) - skipped.');
            return;
        }
        $applied = (array) get_option('payplus_syncer_applied_tx', array());
        if (in_array($uid, $applied, true)) {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            self::log('info', $label . ': already applied - skipped.');
            return;
        }

        $direction = $type === 'refund' ? 'increase' : 'decrease';
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = sanitize_text_field((string) ($item['name'] ?? ''));
            $qty  = abs((int) ($item['quantity'] ?? 0));
            if ($qty === 0) {
                continue;
            }
            $product = self::find_product_for_item($item);
            if (!$product) {
                self::log('info', sprintf('%s: line "%s" x%d not matched to a product (external ids / SKU / barcode) - skipped.', $label, $name, $qty));
                continue;
            }
            if (!$product->managing_stock()) {
                self::log('info', sprintf('%s: line "%s" -> #%d does not manage stock - skipped.', $label, $name, $product->get_id()));
                continue;
            }
            self::$skip_stock_sync = true;
            $new_stock = wc_update_product_stock($product, $qty, $direction);
            self::$skip_stock_sync = false;
            self::log('info', sprintf('%s: #%d %s %d (now %s).', $label, $product->get_id(), $direction, $qty, $new_stock === false ? '?' : (string) $new_stock));
        }

        $applied[] = $uid;
        self::update_secret_option('payplus_syncer_applied_tx', array_slice($applied, -1000));
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /**
     * WooCommerce order of this store that a PayPlus transaction belongs to (0 when none):
     * more_info carries our order id (subscriptions: WP_SUB_{id}), or the page / transaction is saved on an order.
     *
     * @param array $tx
     * @return int
     */
    private static function store_order_for_transaction($tx)
    {
        $more_info = preg_replace('/^WP_SUB_/', '', trim((string) ($tx['more_info'] ?? '')));
        $order_id  = WC_PayPlus_Statics::order_id_from_more_info($more_info);
        if ($order_id && wc_get_order($order_id)) {
            return $order_id;
        }
        $lookups = array(
            'payplus_page_request_uid' => (string) ($tx['payment_page_request_uid'] ?? ''),
            'payplus_transaction_uid'  => (string) ($tx['uid'] ?? ''),
        );
        foreach ($lookups as $meta_key => $value) {
            $value = sanitize_text_field($value);
            if ($value === '') {
                continue;
            }
            $ids = wc_get_orders(array(
                'limit'      => 1,
                'return'     => 'ids',
                'type'       => 'shop_order',
                'status'     => 'any',
                'meta_query' => array(array('key' => $meta_key, 'value' => $value)), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            ));
            if ($ids) {
                return (int) $ids[0];
            }
        }
        return 0;
    }

    /**
     * Product for a transaction line: our ids first (sent as external ids), then SKU, then barcode (GTIN).
     *
     * @param array $item
     * @return WC_Product|null
     */
    private static function find_product_for_item($item)
    {
        foreach (array('external_variant_id', 'external_product_id') as $key) {
            $id = absint($item[$key] ?? 0);
            if ($id) {
                $product = wc_get_product($id);
                if ($product) {
                    return $product;
                }
            }
        }
        $sku = sanitize_text_field((string) ($item['sku'] ?? ''));
        if ($sku !== '') {
            $id = wc_get_product_id_by_sku($sku);
            if ($id) {
                return wc_get_product($id) ?: null;
            }
        }
        $barcode = sanitize_text_field((string) ($item['barcode'] ?? ''));
        if ($barcode !== '' && function_exists('wc_get_product_id_by_global_unique_id')) {
            $id = wc_get_product_id_by_global_unique_id($barcode);
            if ($id) {
                return wc_get_product($id) ?: null;
            }
        }
        return null;
    }

    /* ------------------------------------------------------------------
     * Background job queue
     * ---------------------------------------------------------------- */

    private static function enqueue($hook, $args, $delay = 0)
    {
        if (function_exists('as_enqueue_async_action') && $delay === 0) {
            as_enqueue_async_action($hook, $args, 'payplus-syncer');
            return;
        }
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time() + $delay, $hook, $args, 'payplus-syncer');
            return;
        }
        wp_schedule_single_event(time() + $delay, $hook, $args);
        if ($delay === 0) {
            spawn_cron();
        }
    }

    /* ------------------------------------------------------------------
     * Full catalog export (JSON Lines) for "Sync now"
     * ---------------------------------------------------------------- */

    /*
     * The export runs as a chain of background jobs so no single request has to handle the whole catalog:
     *   run_export_job   -> creates a work folder and the export state
     *   export_batch     -> EXPORT_BATCH items per job, each batch written to its own part file
     *   export_finalize  -> joins the parts into one .jsonl.gz in uploads and sends the link to callback_url
     *   export_status    -> polls GET /bulk-operations/{id} and deletes the file when PayPlus is done
     *   export_watchdog  -> reports FAILED to PayPlus when the chain stops, then cleans up
     */

    private static function export_state_key($operation_id)
    {
        return 'payplus_syncer_export_' . md5((string) $operation_id);
    }

    private static function get_export_state($key)
    {
        $state = get_option($key, array());
        return is_array($state) ? $state : array();
    }

    private static function save_export_state($key, $state)
    {
        $state['updated'] = time();
        self::update_secret_option($key, $state);
        return $state;
    }

    /**
     * @return WP_Filesystem_Base|WP_Error
     */
    private static function filesystem()
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
        global $wp_filesystem;
        if (!$wp_filesystem) {
            return new WP_Error('payplus_syncer_fs', __('The file system is not writable.', 'payplus-payment-gateway'));
        }
        return $wp_filesystem;
    }

    /**
     * Export folder in uploads.
     *
     * @return array{path:string,url:string}|WP_Error
     */
    private static function export_dir()
    {
        $upload = wp_upload_dir();
        if (!empty($upload['error'])) {
            return new WP_Error('payplus_syncer_upload', $upload['error']);
        }
        $path = trailingslashit($upload['basedir']) . self::EXPORT_DIR;
        $url  = trailingslashit($upload['baseurl']) . self::EXPORT_DIR;
        if (strpos($url, 'https://') !== 0) {
            return new WP_Error('payplus_syncer_https', __('The uploads URL is not a public https URL.', 'payplus-payment-gateway'));
        }
        if (!wp_mkdir_p($path)) {
            return new WP_Error('payplus_syncer_dir', __('Could not create the export folder.', 'payplus-payment-gateway'));
        }
        $fs = self::filesystem();
        if (is_wp_error($fs)) {
            return $fs;
        }
        if (!$fs->exists($path . '/index.php')) {
            $fs->put_contents($path . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE);
        }
        return array('path' => $path, 'url' => $url);
    }

    public static function run_export_job($type, $operation_id, $callback_url)
    {
        $type = $type === 'categories' ? 'categories' : 'products';
        $key  = self::export_state_key($operation_id);
        if (self::get_export_state($key)) {
            self::log('info', 'Export ' . $operation_id . ' already running - skipped.');
            return;
        }
        self::log('info', 'Export started: ' . $type . ' ' . $operation_id);

        $dir = self::export_dir();
        if (is_wp_error($dir)) {
            self::report_export_failure($callback_url, $operation_id, $dir->get_error_message());
            return;
        }
        self::purge_old_exports($dir['path']);

        $work = 'work-' . $type . '-' . wp_generate_password(24, false);
        if (!wp_mkdir_p($dir['path'] . '/' . $work)) {
            self::report_export_failure($callback_url, $operation_id, __('Could not create the export folder.', 'payplus-payment-gateway'));
            return;
        }

        self::save_export_state($key, array(
            'operation_id' => (string) $operation_id,
            'type'         => $type,
            'callback'     => (string) $callback_url,
            'work'         => $work,
            'parts'        => array(),
            'page'         => 1,
            'count'        => 0,
            'skipped'      => 0,
            'status'       => 'building',
            'file'         => '',
            'send_tries'   => 0,
            'polls'        => 0,
            'started'      => time(),
        ));
        if ($type === 'categories') {
            self::update_secret_option(self::CATEGORIES_GATE, $key);
        }
        self::enqueue('payplus_syncer_export_batch', array($key));
        self::enqueue('payplus_syncer_export_watchdog', array($key), self::EXPORT_STALL);
    }

    public static function job_export_batch($key)
    {
        $state = self::get_export_state($key);
        if (!$state || $state['status'] !== 'building') {
            return;
        }
        $fs  = self::filesystem();
        $dir = self::export_dir();
        if (is_wp_error($fs) || is_wp_error($dir)) {
            self::fail_export($key, $state, is_wp_error($fs) ? $fs->get_error_message() : $dir->get_error_message());
            return;
        }

        $batch = self::export_batch_size();
        $page  = (int) $state['page'];
        $built = self::build_export_lines($state['type'], $page, $batch);
        if (is_wp_error($built)) {
            self::fail_export($key, $state, $built->get_error_message());
            return;
        }
        $lines   = $built['lines'];
        $fetched = $built['fetched'];
        $state['skipped'] += $built['skipped'];

        if ($lines) {
            $part = sprintf('part-%05d.jsonl', $page);
            if (!$fs->put_contents($dir['path'] . '/' . $state['work'] . '/' . $part, implode("\n", $lines) . "\n", FS_CHMOD_FILE)) {
                self::fail_export($key, $state, __('Could not write the export file.', 'payplus-payment-gateway'));
                return;
            }
            $state['parts'][] = $part;
            $state['count']  += count($lines);
        }
        $state['page'] = $page + 1;

        self::log('info', sprintf('Export %s %s: batch %d done, %d lines so far, %d skipped.', $state['type'], $state['operation_id'], $page, $state['count'], $state['skipped']));

        if ($fetched === $batch) {
            self::save_export_state($key, $state);
            self::enqueue('payplus_syncer_export_batch', array($key));
            return;
        }
        $state['status'] = 'finalizing';
        self::save_export_state($key, $state);
        self::enqueue('payplus_syncer_export_finalize', array($key));
    }

    public static function job_export_finalize($key)
    {
        $state = self::get_export_state($key);
        if (!$state || $state['status'] !== 'finalizing') {
            return;
        }
        $fs  = self::filesystem();
        $dir = self::export_dir();
        if (is_wp_error($fs) || is_wp_error($dir)) {
            self::fail_export($key, $state, is_wp_error($fs) ? $fs->get_error_message() : $dir->get_error_message());
            return;
        }

        // Read the parts one by one; only the compressed result is kept in memory.
        $gzip = function_exists('deflate_init');
        $ctx  = $gzip ? deflate_init(ZLIB_ENCODING_GZIP) : null;
        $out  = '';
        foreach ($state['parts'] as $part) {
            $chunk = $fs->get_contents($dir['path'] . '/' . $state['work'] . '/' . $part);
            if ($chunk === false) {
                self::fail_export($key, $state, __('Could not read the export file.', 'payplus-payment-gateway'));
                return;
            }
            $out .= $gzip ? deflate_add($ctx, $chunk, ZLIB_NO_FLUSH) : $chunk;
        }
        if ($gzip) {
            $out .= deflate_add($ctx, '', ZLIB_FINISH);
        }

        $name = sprintf('catalog-%s-%s-%s.%s', $state['type'], gmdate('Ymd-His'), wp_generate_password(24, false), $gzip ? 'jsonl.gz' : 'jsonl');
        if (!$fs->put_contents($dir['path'] . '/' . $name, $out, FS_CHMOD_FILE)) {
            self::fail_export($key, $state, __('Could not write the export file.', 'payplus-payment-gateway'));
            return;
        }
        unset($out);
        $fs->delete($dir['path'] . '/' . $state['work'], true);

        $state['file']   = $name;
        $state['status'] = 'sending';
        self::save_export_state($key, $state);
        self::log('info', sprintf('Export %s %s: file ready (%d lines, %d skipped) %s', $state['type'], $state['operation_id'], $state['count'], $state['skipped'], $name));

        self::job_export_send($key);
    }

    /**
     * Send the file link to callback_url (retried up to 3 times on network / server errors).
     */
    public static function job_export_send($key)
    {
        $state = self::get_export_state($key);
        if (!$state || $state['status'] !== 'sending') {
            return;
        }
        $dir = self::export_dir();
        if (is_wp_error($dir)) {
            self::fail_export($key, $state, $dir->get_error_message());
            return;
        }
        $url = $dir['url'] . '/' . $state['file'];

        // PayPlus imports both files in parallel: products must only arrive once their categories exist there.
        if ($state['type'] === 'products' && $state['send_tries'] === 0) {
            $waiting = self::categories_import_pending($state);
            if ($waiting !== '') {
                if (empty($state['waiting_since'])) {
                    $state['waiting_since'] = time();
                    self::log('info', 'Export products ' . $state['operation_id'] . ': waiting before sending the link (' . $waiting . ').');
                }
                self::save_export_state($key, $state);
                self::enqueue('payplus_syncer_export_send', array($key), self::CATEGORIES_WAIT);
                return;
            }
            if (!empty($state['waiting_since'])) {
                self::log('info', sprintf('Export products %s: categories ready after %ds, sending the link.', $state['operation_id'], time() - (int) $state['waiting_since']));
            }
        }

        $state['send_tries']++;
        $res = self::api_call('POST', $state['callback'], array('operation_id' => $state['operation_id'], 'url' => $url), true);
        if (self::is_ok($res)) {
            $state['status'] = 'sent';
            self::save_export_state($key, $state);
            self::log('info', 'Export link sent for ' . $state['type'] . ' ' . $state['operation_id'] . ': ' . $url);
            self::enqueue('payplus_syncer_export_status', array($key), self::STATUS_POLL);
            return;
        }

        $code = is_wp_error($res) ? 0 : (int) $res['code'];
        self::log('error', 'Could not send export link (try ' . $state['send_tries'] . '): ' . self::error_message($res));
        if (($code === 0 || $code >= 500 || $code === 401) && $state['send_tries'] < 3) {
            self::save_export_state($key, $state);
            self::enqueue('payplus_syncer_export_send', array($key), MINUTE_IN_SECONDS);
            return;
        }
        // PayPlus refused the link (expired / closed operation) or kept failing: nothing more to do.
        self::finish_export($key, $state, 'link not accepted');
    }

    /**
     * Why the products link should still wait for a categories import, or '' when it can be sent.
     */
    private static function categories_import_pending($state)
    {
        $waited = empty($state['waiting_since']) ? 0 : time() - (int) $state['waiting_since'];
        if ($waited >= self::EXPORT_STALL) {
            self::log('info', 'Export products ' . $state['operation_id'] . ': categories import still not finished after ' . $waited . 's, sending the link anyway.');
            return '';
        }
        $gate = (string) get_option(self::CATEGORIES_GATE, '');
        if ($gate !== '') {
            if (self::get_export_state($gate)) {
                return 'categories import in progress';
            }
            delete_option(self::CATEGORIES_GATE);
        }
        if (time() - (int) $state['started'] < self::CATEGORIES_GRACE) {
            return 'a categories request may still arrive';
        }
        return '';
    }

    /**
     * Follow the import in PayPlus and delete the file once it is done.
     */
    public static function job_export_status($key)
    {
        $state = self::get_export_state($key);
        if (!$state || $state['status'] !== 'sent') {
            return;
        }
        $res    = self::api_call('GET', '/bulk-operations/' . rawurlencode($state['operation_id']), null, true);
        $op     = self::is_ok($res) && is_array($res['json']['data'] ?? null) ? $res['json']['data'] : array();
        $status = isset($op['status']) ? (string) $op['status'] : '';

        if (in_array($status, array('COMPLETED', 'FAILED', 'EXPIRED'), true)) {
            $result = isset($op['result']) && is_array($op['result']) ? $op['result'] : array();
            self::log($status === 'COMPLETED' ? 'info' : 'error', sprintf(
                'Import %s %s: %s. lines %s, queued %s, invalid %s%s',
                $state['type'],
                $state['operation_id'],
                $status,
                $result['lines'] ?? '-',
                $result['queued'] ?? '-',
                $result['invalid'] ?? '-',
                !empty($op['error']) ? ', error: ' . (is_string($op['error']) ? $op['error'] : wp_json_encode($op['error'])) : ''
            ));
            if (!empty($result['errors'])) {
                self::log('error', 'Import ' . $state['operation_id'] . ' errors: ' . self::trunc(wp_json_encode($result['errors']), 4000));
            }
            self::finish_export($key, $state, strtolower($status));
            return;
        }

        $state['polls']++;
        if ($state['polls'] >= self::STATUS_MAX_POLLS) {
            self::finish_export($key, $state, 'no final status after ' . $state['polls'] . ' checks');
            return;
        }
        self::save_export_state($key, $state);
        self::enqueue('payplus_syncer_export_status', array($key), self::STATUS_POLL);
    }

    /**
     * Runs every EXPORT_STALL seconds while an export exists. A chain that stopped moving is reported and cleaned up.
     */
    public static function job_export_watchdog($key)
    {
        $state = self::get_export_state($key);
        if (!$state) {
            return;
        }
        if ((int) $state['updated'] < time() - self::EXPORT_STALL) {
            if ($state['status'] === 'sent') {
                self::finish_export($key, $state, 'status checks stopped');
            } else {
                self::fail_export($key, $state, __('The export stopped before it was finished. Please sync again.', 'payplus-payment-gateway'));
            }
            return;
        }
        self::enqueue('payplus_syncer_export_watchdog', array($key), self::EXPORT_STALL);
    }

    private static function fail_export($key, $state, $reason)
    {
        self::report_export_failure($state['callback'], $state['operation_id'], $reason);
        self::finish_export($key, $state, 'failed: ' . $reason);
    }

    /**
     * Delete the export file, the work folder and the state.
     */
    private static function finish_export($key, $state, $reason)
    {
        $dir = self::export_dir();
        $fs  = self::filesystem();
        if (!is_wp_error($dir) && !is_wp_error($fs)) {
            if (!empty($state['file']) && $fs->exists($dir['path'] . '/' . $state['file'])) {
                $fs->delete($dir['path'] . '/' . $state['file']);
            }
            if (!empty($state['work']) && $fs->exists($dir['path'] . '/' . $state['work'])) {
                $fs->delete($dir['path'] . '/' . $state['work'], true);
            }
        }
        delete_option($key);
        if (get_option(self::CATEGORIES_GATE, '') === $key) {
            delete_option(self::CATEGORIES_GATE);
        }
        self::log('info', 'Export ' . ($state['type'] ?? '') . ' ' . ($state['operation_id'] ?? '') . ' finished (' . $reason . '), local files deleted.');
    }

    private static function report_export_failure($callback_url, $operation_id, $reason)
    {
        self::log('error', 'Export failed: ' . $reason);
        self::api_call('POST', $callback_url, array(
            'operation_id' => $operation_id,
            'status'       => 'FAILED',
            'error'        => self::trunc($reason, 250),
        ), true);
    }

    private static function export_batch_size()
    {
        return max(10, (int) apply_filters('payplus_syncer_export_batch_size', self::EXPORT_BATCH));
    }

    /**
     * Lines of one export page, shared by the PayPlus export and the admin download.
     *
     * @return array|WP_Error { lines: string[], fetched: int, skipped: int }
     */
    private static function build_export_lines($type, $page, $batch)
    {
        $lines   = array();
        $skipped = 0;

        if ($type === 'categories') {
            $terms = get_terms(array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'orderby'    => 'term_id',
                'order'      => 'ASC',
                'number'     => $batch,
                'offset'     => ($page - 1) * $batch,
            ));
            if (is_wp_error($terms)) {
                return $terms;
            }
            $fetched = count($terms);
            foreach ($terms as $term) {
                $cat  = self::build_category($term);
                $line = $cat ? self::encode_line($cat) : '';
                if ($line === '') {
                    $skipped++;
                    continue;
                }
                $lines[] = $line;
            }
        } else {
            $ids = wc_get_products(array(
                'status'  => array('publish', 'draft', 'pending', 'private'),
                'limit'   => $batch,
                'page'    => $page,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'return'  => 'ids',
            ));
            $fetched = count($ids);
            foreach ($ids as $id) {
                $product = wc_get_product($id);
                $data    = $product ? self::build_product($product) : null;
                $line    = $data ? self::encode_line($data) : '';
                if ($line === '') {
                    $skipped++;
                    continue;
                }
                $lines[] = $line;
            }
        }

        return array('lines' => $lines, 'fetched' => $fetched, 'skipped' => $skipped);
    }

    /**
     * Admin download of the export file PayPlus would receive (plain JSONL). Nothing is sent to PayPlus.
     */
    public static function download_export_file()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'payplus-payment-gateway'), '', array('response' => 403));
        }
        check_admin_referer('payplus_syncer_download_export');

        $type  = isset($_GET['type']) && sanitize_key(wp_unslash($_GET['type'])) === 'categories' ? 'categories' : 'products';
        $batch = self::export_batch_size();
        $lines = array();
        $skipped = 0;
        for ($page = 1; ; $page++) {
            $built = self::build_export_lines($type, $page, $batch);
            if (is_wp_error($built)) {
                wp_die(esc_html($built->get_error_message()));
            }
            $lines    = array_merge($lines, $built['lines']);
            $skipped += $built['skipped'];
            if ($built['fetched'] < $batch) {
                break;
            }
        }

        self::log('info', sprintf('Export file downloaded by user #%d: %s, %d lines, %d skipped (not sent to PayPlus).', get_current_user_id(), $type, count($lines), $skipped));

        nocache_headers();
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Content-Disposition: attachment; filename="catalog-' . $type . '-' . gmdate('Ymd-His') . '.jsonl"');
        echo $lines ? implode("\n", $lines) . "\n" : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML.
        exit;
    }

    /**
     * One product per line, up to 2 MB per line.
     */
    private static function encode_line($data)
    {
        $line = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($line)) {
            return '';
        }
        if (strlen($line) > self::MAX_LINE_BYTES) {
            unset($data['description']);
            $line = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($line) || strlen($line) > self::MAX_LINE_BYTES) {
                return '';
            }
        }
        return $line;
    }

    /**
     * Safety net: remove export files and work folders left for more than a day.
     */
    private static function purge_old_exports($dir)
    {
        $fs = self::filesystem();
        if (is_wp_error($fs)) {
            return;
        }
        foreach (array_merge((array) glob($dir . '/catalog-*'), (array) glob($dir . '/work-*')) as $path) {
            if ($path && file_exists($path) && filemtime($path) < time() - DAY_IN_SECONDS) {
                $fs->delete($path, true);
            }
        }
    }

    public static function job_cleanup_file($name)
    {
        $name = sanitize_file_name($name);
        if (strpos($name, 'catalog-') !== 0) {
            return;
        }
        $upload = wp_upload_dir();
        $path   = trailingslashit($upload['basedir']) . self::EXPORT_DIR . '/' . $name;
        if (file_exists($path)) {
            wp_delete_file($path);
        }
    }

    /* ------------------------------------------------------------------
     * Data builders (section 9 of the guide)
     * ---------------------------------------------------------------- */

    private static function trunc($text, $max)
    {
        $text = (string) $text;
        return function_exists('mb_substr') ? mb_substr($text, 0, $max) : substr($text, 0, $max);
    }

    private static function clean_text($text, $max)
    {
        $text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
        return self::trunc(trim($text), $max);
    }

    /**
     * Image as { url, alt } or null when it breaks the rules (public https, jpg/jpeg/png/gif/webp, <= 2048).
     */
    private static function build_image($attachment_id)
    {
        $url = wp_get_attachment_url($attachment_id);
        if (!$url || strlen($url) > 2048 || strpos($url, 'https://') !== 0) {
            return null;
        }
        $path = wp_parse_url($url, PHP_URL_PATH);
        if (!$path || !preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)) {
            return null;
        }
        $image = array('url' => $url);
        $alt   = self::clean_text(get_post_meta($attachment_id, '_wp_attachment_image_alt', true), 255);
        if ($alt !== '') {
            $image['alt'] = $alt;
        }
        return $image;
    }

    private static function build_category($term)
    {
        $name = self::clean_text($term->name, 255);
        if ($name === '') {
            return null;
        }
        $cat = array('id' => (int) $term->term_id, 'name' => $name);
        $description = self::clean_text($term->description, 65535);
        if ($description !== '') {
            $cat['description'] = $description;
        }
        $thumb = (int) get_term_meta($term->term_id, 'thumbnail_id', true);
        if ($thumb) {
            $image = self::build_image($thumb);
            if ($image) {
                $cat['image'] = $image;
            }
        }
        return $cat;
    }

    private static function price_for($product, $price, $taxable)
    {
        $price = ($price === '' || $price === null) ? 0 : (float) $price;
        if ($taxable && $price > 0) {
            $price = (float) wc_get_price_including_tax($product, array('price' => $price));
        }
        return round(max(0, $price), 2);
    }

    /**
     * One variant (a simple product, or a variation of a variable product).
     */
    private static function build_variant($variant_product, $variant_id, $taxable, $with_options, $parent)
    {
        $variant = array(
            'id'    => (int) $variant_id,
            'price' => self::price_for($variant_product, $variant_product->get_price(), $taxable),
        );

        $regular = $variant_product->get_regular_price();
        if ($variant_product->is_on_sale() && $regular !== '' && (float) $regular > 0) {
            $compare = self::price_for($variant_product, $regular, $taxable);
            if ($compare > $variant['price']) {
                $variant['compare_at_price'] = $compare;
            }
        }

        $sku = self::trunc($variant_product->get_sku(), 255);
        if ($sku !== '') {
            $variant['sku'] = $sku;
        }
        if (method_exists($variant_product, 'get_global_unique_id')) {
            $barcode = self::trunc($variant_product->get_global_unique_id(), 255);
            if ($barcode !== '') {
                $variant['barcode'] = $barcode;
            }
        }

        if ($variant_product->managing_stock()) {
            $qty = $variant_product->get_stock_quantity();
            $variant['inventory_quantity'] = (int) ($qty === null ? 0 : $qty);
        } elseif ($variant_product->get_stock_status() === 'outofstock') {
            $variant['inventory_quantity'] = 0;
        }
        if ($variant_product->backorders_allowed()) {
            $variant['continue_selling_out_of_stock'] = true;
        }

        if ($with_options) {
            $options = array();
            foreach ((array) $variant_product->get_attributes() as $taxonomy => $value) {
                if ($value === '' || $value === null) {
                    return null; // "Any ..." variation: no fixed option value.
                }
                $label = self::clean_text(wc_attribute_label($taxonomy, $parent), 255);
                if (taxonomy_exists($taxonomy)) {
                    $term  = get_term_by('slug', $value, $taxonomy);
                    $value = $term ? $term->name : $value;
                }
                $value = self::clean_text($value, 255);
                if ($label === '' || $value === '') {
                    return null;
                }
                $options[$label] = $value;
            }
            if (!$options || count($options) > 10) {
                return null;
            }
            $variant['options'] = $options;
        }

        $image_id = $variant_product->get_image_id();
        if ($image_id && $with_options) {
            $image = self::build_image($image_id);
            if ($image) {
                $variant['images'] = array($image);
            }
        }
        return $variant;
    }

    /**
     * Whole product object as it is now (never partial).
     *
     * @return array|null
     */
    public static function build_product($product)
    {
        $id   = $product->get_id();
        $name = self::clean_text($product->get_name(), 255);
        if ($name === '') {
            $name = 'Product #' . $id;
        }
        $taxable = (bool) $product->is_taxable();

        $data = array(
            'id'            => (int) $id,
            'name'          => $name,
            'active'        => $product->get_status() === 'publish',
            'taxable'       => $taxable,
            'currency_code' => strtoupper(get_woocommerce_currency()),
        );

        $description = self::clean_text($product->get_description() !== '' ? $product->get_description() : $product->get_short_description(), 65535);
        if ($description !== '') {
            $data['description'] = $description;
        }

        // Categories (all of them, so PayPlus can create unknown ones from id + name).
        $categories = array();
        $terms      = wp_get_post_terms($id, 'product_cat');
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) {
                $cat_name = self::clean_text($term->name, 255);
                if ($cat_name !== '' && count($categories) < 250) {
                    $categories[] = array('id' => (int) $term->term_id, 'name' => $cat_name);
                }
            }
        }
        $data['categories'] = $categories;

        $tags      = array();
        $tag_terms = wp_get_post_terms($id, 'product_tag');
        if (!is_wp_error($tag_terms)) {
            foreach ($tag_terms as $tag) {
                $tag_name = self::clean_text($tag->name, 255);
                if ($tag_name !== '' && count($tags) < 250) {
                    $tags[] = $tag_name;
                }
            }
        }
        if ($tags) {
            $data['tags'] = $tags;
        }

        $images    = array();
        $image_ids = array_merge(array($product->get_image_id()), (array) $product->get_gallery_image_ids());
        foreach ($image_ids as $image_id) {
            $image = $image_id ? self::build_image($image_id) : null;
            if ($image && count($images) < 250) {
                $images[] = $image;
            }
        }
        if ($images) {
            $data['images'] = $images;
        }

        // Variants.
        $variants        = array();
        $manage_inventory = (bool) $product->managing_stock();
        if ($product->is_type('variable')) {
            $seen_values = array();
            $name_set    = null;
            foreach ($product->get_children() as $child_id) {
                if (count($variants) >= 250) {
                    break;
                }
                $child = wc_get_product($child_id);
                if (!$child || $child->get_status() !== 'publish') {
                    continue;
                }
                $variant = self::build_variant($child, $child_id, $taxable, true, $product);
                if (!$variant) {
                    self::log('info', 'Product #' . $id . ': variation #' . $child_id . ' skipped (no fixed option values).');
                    continue;
                }
                $names = array_keys($variant['options']);
                sort($names);
                if ($name_set === null) {
                    $name_set = $names;
                } elseif ($names !== $name_set) {
                    self::log('info', 'Product #' . $id . ': variation #' . $child_id . ' skipped (different option names).');
                    continue;
                }
                $combo = md5(wp_json_encode($variant['options']));
                if (isset($seen_values[$combo])) {
                    self::log('info', 'Product #' . $id . ': variation #' . $child_id . ' skipped (same option values).');
                    continue;
                }
                $seen_values[$combo] = true;
                $variants[]          = $variant;
                $manage_inventory    = $manage_inventory || $child->managing_stock();
            }
        }

        if (!$variants) {
            // Simple product, or a variable product without usable variations: one variant, same id as the product.
            $variant = self::build_variant($product, $id, $taxable, false, $product);
            if (!$variant) {
                return null;
            }
            $variants[] = $variant;
        }

        $data['manage_inventory'] = $manage_inventory;
        $data['variants']         = $variants;
        return $data;
    }

    /* ------------------------------------------------------------------
     * Catalog events (section 8)
     * ---------------------------------------------------------------- */

    private static function resolve_parent_id($post_id)
    {
        $type = get_post_type($post_id);
        if ($type === 'product_variation') {
            return (int) wp_get_post_parent_id($post_id);
        }
        return $type === 'product' ? (int) $post_id : 0;
    }

    private static function register_shutdown()
    {
        if (!self::$shutdown_registered) {
            self::$shutdown_registered = true;
            // Before Action Scheduler's shutdown check (priority 10), so the queued job starts in this request.
            add_action('shutdown', [__CLASS__, 'flush_pending'], 5);
        }
    }

    public static function on_product_saved($post_id)
    {
        $id = self::resolve_parent_id($post_id);
        if (!$id || self::$skip_stock_sync || isset(self::$pending_deletes[$id])) {
            return;
        }
        if (in_array(get_post_status($id), array('trash', 'auto-draft'), true)) {
            return;
        }
        self::$pending_products[$id] = self::iso_now();
        self::register_shutdown();
    }

    public static function on_stock_changed($product)
    {
        if (self::$skip_stock_sync || !$product) {
            return;
        }
        self::on_product_saved($product->get_id());
    }

    public static function on_product_removed($post_id)
    {
        $type = get_post_type($post_id);
        if ($type === 'product_variation') {
            self::on_product_saved($post_id); // the product loses a variant: whole object again
            return;
        }
        if ($type !== 'product') {
            return;
        }
        unset(self::$pending_products[(int) $post_id]);
        self::$pending_deletes[(int) $post_id] = self::iso_now();
        self::register_shutdown();
    }

    /**
     * Queue (once per request) the events collected during this request.
     */
    public static function flush_pending()
    {
        foreach (self::$pending_deletes as $id => $time) {
            self::enqueue('payplus_syncer_delete_product', array($id, $time));
        }
        foreach (self::$pending_products as $id => $time) {
            self::enqueue('payplus_syncer_send_product', array($id, $time));
        }
        self::$pending_deletes  = array();
        self::$pending_products = array();
    }

    public static function job_send_product($product_id, $updated_at)
    {
        $product = wc_get_product($product_id);
        if (!$product || $product->get_status() === 'trash') {
            return;
        }
        $data = self::build_product($product);
        if (!$data) {
            return;
        }
        $res = self::api_call('POST', '/products/update', array('updated_at' => $updated_at, 'product' => $data), true);
        if (!self::is_ok($res)) {
            self::log('error', 'Product #' . $product_id . ' event failed: ' . self::error_message($res));
        }
    }

    public static function job_delete_product($product_id, $deleted_at)
    {
        $res = self::api_call('POST', '/products/delete', array('deleted_at' => $deleted_at, 'id' => (int) $product_id), true);
        if (!self::is_ok($res)) {
            self::log('error', 'Product #' . $product_id . ' delete event failed: ' . self::error_message($res));
        }
    }

    public static function on_category_saved($term_id)
    {
        self::enqueue('payplus_syncer_send_category', array((int) $term_id, self::iso_now()));
    }

    public static function on_category_deleted($term_id, $tt_id, $deleted_term, $object_ids)
    {
        self::enqueue('payplus_syncer_delete_category', array((int) $term_id, self::iso_now()));
        // Products must stop listing the deleted category: send them again.
        foreach (array_slice((array) $object_ids, 0, 500) as $object_id) {
            self::on_product_saved($object_id);
        }
    }

    public static function job_send_category($term_id, $updated_at)
    {
        $term = get_term($term_id, 'product_cat');
        if (!$term || is_wp_error($term)) {
            return;
        }
        $cat = self::build_category($term);
        if (!$cat) {
            return;
        }
        $res = self::api_call('POST', '/categories/update', array('updated_at' => $updated_at, 'category' => $cat), true);
        if (!self::is_ok($res)) {
            self::log('error', 'Category #' . $term_id . ' event failed: ' . self::error_message($res));
        }
    }

    public static function job_delete_category($term_id, $deleted_at)
    {
        $res = self::api_call('POST', '/categories/delete', array('deleted_at' => $deleted_at, 'id' => (int) $term_id), true);
        if (!self::is_ok($res)) {
            self::log('error', 'Category #' . $term_id . ' delete event failed: ' . self::error_message($res));
        }
    }

    /**
     * Initial load: send every category, then every product, as catalog events (batched).
     */
    public static function job_sync_all($page)
    {
        $page = max(1, (int) $page);
        if ($page === 1) {
            // Categories first, one by one, so every product finds its categories in PayPlus.
            $terms = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'ids'));
            foreach ((array) $terms as $term_id) {
                self::job_send_category((int) $term_id, self::iso_now());
            }
        }
        $ids = wc_get_products(array(
            'status'  => array('publish', 'draft', 'pending', 'private'),
            'limit'   => 100,
            'page'    => $page,
            'orderby' => 'ID',
            'order'   => 'ASC',
            'return'  => 'ids',
        ));
        foreach ($ids as $id) {
            self::enqueue('payplus_syncer_send_product', array((int) $id, self::iso_now()));
        }
        if (count($ids) === 100) {
            self::enqueue('payplus_syncer_sync_all_job', array($page + 1));
        }
    }

    /* ------------------------------------------------------------------
     * Admin AJAX (connect / disconnect / settings)
     * ---------------------------------------------------------------- */

    private static function ajax_guard()
    {
        check_ajax_referer('payplus_product_sync', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'payplus-payment-gateway')));
        }
    }

    public static function ajax_save_settings()
    {
        check_ajax_referer('payplus_product_sync', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'payplus-payment-gateway')));
        }

        $app_key  = isset($_POST['app_key']) ? sanitize_text_field(wp_unslash($_POST['app_key'])) : '';
        $secret   = isset($_POST['app_secret']) ? sanitize_text_field(wp_unslash($_POST['app_secret'])) : '';

        $webhooks = isset($_POST['app_webhooks']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['app_webhooks'])) : array();
        $webhooks = array_values(array_intersect(array_keys(self::app_webhook_actions()), $webhooks));
        $stock_source = isset($_POST['stock_source']) && sanitize_text_field(wp_unslash($_POST['stock_source'])) === 'transactions' ? 'transactions' : 'inventory';
        if (get_option('payplus_syncer_stock_source', 'inventory') !== $stock_source) {
            self::log('info', 'Stock source changed to: ' . $stock_source);
        }
        self::update_secret_option('payplus_syncer_stock_source', $stock_source);

        self::update_secret_option('payplus_syncer_app_key', $app_key);
        if ($secret !== '') { // blank keeps the stored secret
            self::update_secret_option('payplus_syncer_app_secret', self::encrypt($secret));
        }
        self::update_secret_option('payplus_syncer_app_webhooks', $webhooks);

        if (!self::is_installed()) {
            wp_send_json_success(array('message' => __('Settings saved. Webhooks are registered when you connect.', 'payplus-payment-gateway')));
        }

        $hooks = self::sync_app_webhooks($webhooks);
        if ($hooks['errors']) {
            self::log('error', 'App webhooks: ' . implode(' | ', $hooks['errors']));
            wp_send_json_error(array(
                'message' => __('Settings saved, but some webhooks failed: ', 'payplus-payment-gateway') . implode(' | ', $hooks['errors']),
                'steps'   => $hooks['steps'],
            ));
        }
        wp_send_json_success(array('message' => __('Settings saved.', 'payplus-payment-gateway'), 'steps' => $hooks['steps']));
    }

    /**
     * Public URL that PayPlus calls for a merchant import route. Must be https and public.
     */
    private static function route_url($type)
    {
        $url = rest_url(self::REST_NAMESPACE . '/syncer/export/' . $type);
        /**
         * Filter the public URL registered with PayPlus for the BULK_PRODUCTS / BULK_CATEGORIES routes.
         * Useful when testing behind a tunnel, because local / private addresses are not accepted.
         */
        return (string) apply_filters('payplus_syncer_webhook_url', $url, $type);
    }

    private static function validate_public_url($url)
    {
        $parts = wp_parse_url($url);
        $host  = $parts['host'] ?? '';
        if (!$host || ($parts['scheme'] ?? '') !== 'https' || strlen($url) > 255) {
            return new WP_Error('payplus_syncer_url', sprintf(
                /* translators: %s: URL */
                __('PayPlus needs a public https:// URL of at most 255 characters. Current: %s', 'payplus-payment-gateway'),
                $url
            ));
        }
        $private = in_array($host, array('localhost'), true)
            || preg_match('/\.(test|local|localhost|invalid|example)$/i', $host)
            || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        if ($private) {
            return new WP_Error('payplus_syncer_url', sprintf(
                /* translators: %s: host name */
                __('PayPlus cannot reach %s (private / local address). Use a public site or a tunnel, see the payplus_syncer_webhook_url filter.', 'payplus-payment-gateway'),
                $host
            ));
        }
        return true;
    }

    /**
     * App webhooks the store owner can choose (section 5). They belong to the app, not to the merchant.
     *
     * @return array<string,string> action => label
     */
    private static function app_webhook_actions()
    {
        return array(
            'INVENTORY'   => __('Stock changes (INVENTORY) - applied to WooCommerce stock when "Update stock from" is Stock events', 'payplus-payment-gateway'),
            'ORDER'       => __('Paid and refunded orders (ORDER) - logged only', 'payplus-payment-gateway'),
            'TRANSACTION' => __('Transactions (TRANSACTION) - applied to WooCommerce stock when "Update stock from" is Transactions', 'payplus-payment-gateway'),
        );
    }

    /**
     * @return string[]
     */
    private static function get_selected_app_webhooks()
    {
        $selected = (array) get_option('payplus_syncer_app_webhooks', array());
        return array_values(array_intersect(array_keys(self::app_webhook_actions()), $selected));
    }

    private static function events_url()
    {
        return (string) apply_filters('payplus_syncer_webhook_url', rest_url(self::REST_NAMESPACE . '/syncer/events'), 'events');
    }

    /**
     * GET /webhooks. Without a token: the app webhooks. With a token: also the merchant's import routes.
     *
     * @return array|WP_Error list of { uuid, webhook_url, webhook_action }
     */
    private static function list_webhooks($with_token)
    {
        $list = self::api_call('GET', '/webhooks', null, $with_token);
        if (!self::is_ok($list)) {
            return new WP_Error('payplus_syncer_route', self::error_message($list));
        }
        $items = $list['json']['data'] ?? array();
        if (isset($items['webhooks']) && is_array($items['webhooks'])) {
            $items = $items['webhooks'];
        }
        return array_values(array_filter((array) $items, 'is_array'));
    }

    /**
     * Register (or move) one webhook. Merchant import routes use the token, app webhooks don't.
     */
    private static function register_webhook($action, $url, $with_token)
    {
        $res = self::api_call('POST', '/webhooks', array('webhook_url' => $url, 'webhook_action' => $action), $with_token);
        if (self::is_ok($res)) {
            return true;
        }
        $desc = is_array($res) && is_array($res['json']) ? ($res['json']['results']['description'] ?? '') : '';
        if ($desc !== 'WEBHOOK_ALREADY_EXISTS') {
            return new WP_Error('payplus_syncer_route', $action . ': ' . self::error_message($res));
        }

        // Already there: find it and move it to this URL.
        $items = self::list_webhooks($with_token);
        if (is_wp_error($items)) {
            return new WP_Error('payplus_syncer_route', $action . ': ' . $items->get_error_message());
        }
        foreach ($items as $item) {
            if (($item['webhook_action'] ?? '') === $action && !empty($item['uuid'])) {
                if (($item['webhook_url'] ?? '') === $url) {
                    return true;
                }
                self::log('info', 'Webhook ' . $action . ' moved from ' . ($item['webhook_url'] ?? '') . ' to ' . $url);
                $put = self::api_call('PUT', '/webhooks/' . rawurlencode($item['uuid']), array('webhook_url' => $url), $with_token);
                return self::is_ok($put) ? true : new WP_Error('payplus_syncer_route', $action . ': ' . self::error_message($put));
            }
        }
        return new WP_Error('payplus_syncer_route', $action . ': ' . self::error_message($res));
    }

    /**
     * Register the app webhooks the store owner selected, and delete unselected ones that point at this store.
     * Webhooks of other URLs are never deleted.
     *
     * @param string[]|null $selected Actions to keep; null = none (used on disconnect).
     * @return array{steps:string[],errors:string[]}
     */
    private static function sync_app_webhooks($selected)
    {
        $out      = array('steps' => array(), 'errors' => array());
        $selected = (array) $selected;
        $url      = self::events_url();

        if ($selected) {
            $valid = self::validate_public_url($url);
            if (is_wp_error($valid)) {
                $out['errors'][] = $valid->get_error_message();
                return $out;
            }
        }

        foreach ($selected as $action) {
            $ok = self::register_webhook($action, $url, false);
            if (is_wp_error($ok)) {
                $out['errors'][] = $ok->get_error_message();
            } else {
                $out['steps'][] = sprintf(
                    /* translators: 1: webhook action, 2: URL */
                    __('Webhook %1$s registered: %2$s', 'payplus-payment-gateway'),
                    $action,
                    $url
                );
            }
        }

        $unselected = array_diff(array_keys(self::app_webhook_actions()), $selected);
        if (!$unselected) {
            return $out;
        }
        $items = self::list_webhooks(false);
        if (is_wp_error($items)) {
            $out['errors'][] = $items->get_error_message();
            return $out;
        }
        foreach ($items as $item) {
            $action = $item['webhook_action'] ?? '';
            if (!in_array($action, $unselected, true) || ($item['webhook_url'] ?? '') !== $url || empty($item['uuid'])) {
                continue;
            }
            $del = self::api_call('DELETE', '/webhooks/' . rawurlencode($item['uuid']), null, false);
            if (self::is_ok($del)) {
                /* translators: %s: webhook action */
                $out['steps'][] = sprintf(__('Webhook %s removed.', 'payplus-payment-gateway'), $action);
            } else {
                $out['errors'][] = $action . ': ' . self::error_message($del);
            }
        }
        return $out;
    }

    public static function ajax_connect()
    {
        self::ajax_guard();

        if (!self::has_app_config()) {
            wp_send_json_error(array('message' => self::missing_config_message()));
        }

        $steps = array();

        // 1. Log in with the plugin's PayPlus API key + secret key (current mode) to get the merchant token.
        delete_option('payplus_syncer_tokens');
        $logged = self::login();
        if (is_wp_error($logged)) {
            wp_send_json_error(array('message' => $logged->get_error_message(), 'steps' => $steps));
        }
        $steps[] = sprintf(
            /* translators: %s: URL */
            __('Login: OK (%s)', 'payplus-payment-gateway'),
            self::get_identity_url() . '/login'
        );

        // 2. Install the app for the merchant, with the token from step 1.
        $res  = self::api_call('POST', '/install', null, true);
        $data = self::is_ok($res) && is_array($res['json']['data'] ?? null) ? $res['json']['data'] : array();
        if (empty($data['company_uuid'])) {
            wp_send_json_error(array('message' => __('Install failed: ', 'payplus-payment-gateway') . self::error_message($res), 'steps' => $steps));
        }
        self::update_secret_option('payplus_syncer_company_uuid', sanitize_text_field($data['company_uuid']));
        if (!empty($data['installation_uuid'])) {
            self::update_secret_option('payplus_syncer_installation_uuid', sanitize_text_field($data['installation_uuid']));
        }
        self::update_secret_option('payplus_syncer_installed', 'yes');
        $steps[] = sprintf(
            /* translators: 1: URL, 2: company uuid */
            __('Install: OK (%1$s) company %2$s', 'payplus-payment-gateway'),
            self::get_base_url() . self::API_PATH . '/install',
            $data['company_uuid']
        );

        // 3. Register the merchant's import routes (hooks), with the same token.
        foreach (array('BULK_CATEGORIES' => 'categories', 'BULK_PRODUCTS' => 'products') as $action => $type) {
            $url   = self::route_url($type);
            $valid = self::validate_public_url($url);
            if (is_wp_error($valid)) {
                wp_send_json_error(array('message' => $valid->get_error_message(), 'steps' => $steps));
            }
            $ok = self::register_webhook($action, $url, true);
            if (is_wp_error($ok)) {
                wp_send_json_error(array('message' => __('Import route failed: ', 'payplus-payment-gateway') . $ok->get_error_message(), 'steps' => $steps));
            }
            $steps[] = sprintf(
                /* translators: 1: route name, 2: URL */
                __('Import route %1$s registered: %2$s', 'payplus-payment-gateway'),
                $action,
                $url
            );
        }

        // 4. App webhooks the store owner selected (no merchant token).
        $hooks = self::sync_app_webhooks(self::get_selected_app_webhooks());
        $steps = array_merge($steps, $hooks['steps']);

        self::log('info', 'Connected. Company ' . get_option('payplus_syncer_company_uuid'));
        if ($hooks['errors']) {
            self::log('error', 'App webhooks: ' . implode(' | ', $hooks['errors']));
            wp_send_json_success(array(
                'message' => __('Connected, but some webhooks failed: ', 'payplus-payment-gateway') . implode(' | ', $hooks['errors']),
                'steps'   => $steps,
            ));
        }
        wp_send_json_success(array('message' => __('Connected.', 'payplus-payment-gateway'), 'steps' => $steps));
    }

    private static function clear_local_connection()
    {
        foreach (array('payplus_syncer_company_uuid', 'payplus_syncer_installation_uuid', 'payplus_syncer_installed', 'payplus_syncer_tokens', 'payplus_syncer_auto_sync', 'payplus_syncer_seen_ops') as $option) {
            delete_option($option);
        }
    }

    public static function ajax_disconnect()
    {
        self::ajax_guard();
        $hooks = self::sync_app_webhooks(null);
        if ($hooks['errors']) {
            self::log('error', 'App webhooks on disconnect: ' . implode(' | ', $hooks['errors']));
        }
        $res = self::api_call('POST', '/uninstall', null, true);
        if (!self::is_ok($res)) {
            wp_send_json_error(array('message' => self::error_message($res)));
        }
        self::clear_local_connection();
        self::log('info', 'Disconnected (uninstalled for the merchant).');
        wp_send_json_success(array('message' => __('Disconnected.', 'payplus-payment-gateway')));
    }

    public static function ajax_force_disconnect()
    {
        self::ajax_guard();
        self::clear_local_connection();
        self::log('info', 'Force disconnect: local connection data cleared.');
        wp_send_json_success(array('message' => __('Local connection cleared.', 'payplus-payment-gateway')));
    }

    public static function ajax_toggle_auto_sync()
    {
        check_ajax_referer('payplus_product_sync', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'payplus-payment-gateway')));
        }
        $enabled = isset($_POST['enabled']) && sanitize_text_field(wp_unslash($_POST['enabled'])) === 'yes' ? 'yes' : 'no';
        self::update_secret_option('payplus_syncer_auto_sync', $enabled);
        wp_send_json_success(array('auto_sync' => $enabled));
    }

    public static function ajax_sync_all()
    {
        self::ajax_guard();
        if (!self::is_installed()) {
            wp_send_json_error(array('message' => __('Connect first.', 'payplus-payment-gateway')));
        }
        self::enqueue('payplus_syncer_sync_all_job', array(1));
        wp_send_json_success(array('message' => __('Started. Products are sent in the background.', 'payplus-payment-gateway')));
    }

    /* ------------------------------------------------------------------
     * Admin page
     * ---------------------------------------------------------------- */

    private static function get_products_count()
    {
        $ids = wc_get_products(array(
            'status' => array('publish', 'draft', 'pending', 'private'),
            'limit'  => -1,
            'return' => 'ids',
        ));
        return count($ids);
    }

    public static function render_product_syncer_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'payplus-payment-gateway'));
        }

        $installed   = self::is_installed();
        $has_secret  = self::get_app_secret() !== '';
        $company     = (string) get_option('payplus_syncer_company_uuid', '');
        $auto_sync   = get_option('payplus_syncer_auto_sync', 'no');
        $selected_hooks = self::get_selected_app_webhooks();
        $stock_source   = self::get_stock_source();

        $js = 'jQuery(function($){'
            . 'var nonce=' . wp_json_encode(wp_create_nonce('payplus_product_sync')) . ';'
            . 'function call(action,data,btn){var $s=$("#payplus-syncer-status").text("..."); if(btn){btn.prop("disabled",true);}'
            . '$.post(ajaxurl,$.extend({action:action,nonce:nonce},data||{})).done(function(r){'
            . 'var d=r&&r.data?r.data:{};var t=(d.message||"")+(d.steps?"\n"+d.steps.join("\n"):"");'
            . '$s.css("color",r&&r.success?"green":"#b32d2e").text(t);'
            . 'if(r&&r.success&&action!=="payplus_syncer_save_settings"&&action!=="payplus_syncer_sync_all"&&action!=="payplus_syncer_toggle_auto_sync"){setTimeout(function(){location.reload();},1500);}'
            . '}).fail(function(x){$s.css("color","#b32d2e").text("HTTP "+x.status+" "+x.statusText);}).always(function(){if(btn){btn.prop("disabled",false);}});}'
            . '$("#payplus-syncer-save").on("click",function(){var hooks=$(".payplus-syncer-hook:checked").map(function(){return this.value;}).get();call("payplus_syncer_save_settings",{app_key:$("#payplus-syncer-app-key").val(),app_secret:$("#payplus-syncer-app-secret").val(),app_webhooks:hooks,stock_source:$("input[name=payplus-syncer-stock-source]:checked").val()},$(this));});'
            . '$("#payplus-syncer-connect").on("click",function(){call("payplus_syncer_connect",{},$(this));});'
            . '$("#payplus-syncer-disconnect").on("click",function(){if(confirm(' . wp_json_encode(__('Disconnect the Product Syncer from PayPlus?', 'payplus-payment-gateway')) . ')){call("payplus_syncer_disconnect",{},$(this));}});'
            . '$("#payplus-syncer-force").on("click",function(){if(confirm(' . wp_json_encode(__('Clear the local connection without notifying PayPlus?', 'payplus-payment-gateway')) . ')){call("payplus_syncer_force_disconnect",{},$(this));}});'
            . '$("#payplus-syncer-sync-all").on("click",function(){call("payplus_syncer_sync_all",{},$(this));});'
            . '$("#payplus-syncer-auto").on("change",function(){call("payplus_syncer_toggle_auto_sync",{enabled:$(this).is(":checked")?"yes":"no"});});'
            . '});';

        wp_register_script('payplus-product-syncer-admin', false, array('jquery'), PAYPLUS_VERSION, true);
        wp_enqueue_script('payplus-product-syncer-admin');
        wp_add_inline_script('payplus-product-syncer-admin', $js);

        wp_register_style('payplus-product-syncer-admin', false, array(), PAYPLUS_VERSION);
        wp_enqueue_style('payplus-product-syncer-admin');
        wp_add_inline_style('payplus-product-syncer-admin', '.payplus-syncer-box{background:#fff;padding:20px;margin:20px 0;border:1px solid #ccc;border-radius:5px;box-shadow:0 1px 3px rgba(0,0,0,.1)}.payplus-syncer-box h2{margin-top:0;padding-bottom:10px;border-bottom:1px solid #eee}#payplus-syncer-status{white-space:pre-wrap;margin-top:12px;display:block}');

        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('PayPlus Product Syncer', 'payplus-payment-gateway'); ?></h1>
            <p><?php echo esc_html__('Keeps your WooCommerce products and categories up to date in PayPlus (PayPlus App Integration).', 'payplus-payment-gateway'); ?></p>

            <div class="payplus-syncer-box">
                <h2><?php echo esc_html__('App settings', 'payplus-payment-gateway'); ?></h2>
                <p><?php echo esc_html__('App key and app secret are issued by PayPlus for this app. Connect logs in with the API key and secret key from the PayPlus gateway settings (current mode), then installs the app and registers the import routes.', 'payplus-payment-gateway'); ?></p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="payplus-syncer-app-key"><?php echo esc_html__('App key', 'payplus-payment-gateway'); ?></label></th>
                        <td><input type="text" class="regular-text" id="payplus-syncer-app-key" value="<?php echo esc_attr(self::get_app_key()); ?>" autocomplete="off"></td>
                    </tr>
                    <tr>
                        <th><label for="payplus-syncer-app-secret"><?php echo esc_html__('App secret', 'payplus-payment-gateway'); ?></label></th>
                        <td><input type="password" class="regular-text" id="payplus-syncer-app-secret" value="" placeholder="<?php echo $has_secret ? esc_attr__('(saved - leave blank to keep)', 'payplus-payment-gateway') : ''; ?>" autocomplete="new-password"></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Events from PayPlus', 'payplus-payment-gateway'); ?></th>
                        <td>
                            <?php foreach (self::app_webhook_actions() as $action => $label) : ?>
                                <label style="display:block;margin-bottom:6px;">
                                    <input type="checkbox" class="payplus-syncer-hook" value="<?php echo esc_attr($action); ?>" <?php checked(in_array($action, $selected_hooks, true)); ?>>
                                    <?php echo esc_html($label); ?>
                                </label>
                            <?php endforeach; ?>
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: %s: URL */
                                __('Registered with PayPlus on connect (or on save when connected), sent to %s. These webhooks belong to the app: use them only when this app key is not shared with other stores.', 'payplus-payment-gateway'),
                                self::events_url()
                            )); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Update stock from', 'payplus-payment-gateway'); ?></th>
                        <td>
                            <label style="display:block;margin-bottom:6px;">
                                <input type="radio" name="payplus-syncer-stock-source" value="inventory" <?php checked($stock_source, 'inventory'); ?>>
                                <?php echo esc_html__('Stock events (INVENTORY_CHANGED)', 'payplus-payment-gateway'); ?>
                            </label>
                            <label style="display:block;margin-bottom:6px;">
                                <input type="radio" name="payplus-syncer-stock-source" value="transactions" <?php checked($stock_source, 'transactions'); ?>>
                                <?php echo esc_html__('Transactions (successful sales lower stock, refunds raise it)', 'payplus-payment-gateway'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Only the selected source changes WooCommerce stock, so a sale is never counted twice. Payments of your own WooCommerce orders are always skipped (WooCommerce already handles their stock). Transaction lines are matched by external ids, then SKU, then barcode (GTIN).', 'payplus-payment-gateway'); ?></p>
                            <?php if ($stock_source === 'transactions' && !in_array('TRANSACTION', $selected_hooks, true)) : ?>
                                <p style="color:#b32d2e;"><?php echo esc_html__('Select the Transactions (TRANSACTION) event above, otherwise PayPlus will not send sales to this store.', 'payplus-payment-gateway'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
                <button type="button" id="payplus-syncer-save" class="button"><?php echo esc_html__('Save settings', 'payplus-payment-gateway'); ?></button>
            </div>

            <div class="payplus-syncer-box">
                <h2><?php echo esc_html__('Connection', 'payplus-payment-gateway'); ?></h2>
                <?php if ($installed) : ?>
                    <p style="color:green;font-weight:bold;"><?php echo esc_html__('Connected to PayPlus.', 'payplus-payment-gateway'); ?></p>
                    <p><strong><?php echo esc_html__('Company:', 'payplus-payment-gateway'); ?></strong> <code><?php echo esc_html($company); ?></code></p>
                    <p>
                        <label>
                            <input type="checkbox" id="payplus-syncer-auto" <?php checked($auto_sync, 'yes'); ?>>
                            <?php echo esc_html__('Automatically send product and category changes (create, update, delete, stock) to PayPlus', 'payplus-payment-gateway'); ?>
                        </label>
                    </p>
                    <p>
                        <button type="button" id="payplus-syncer-sync-all" class="button button-primary"><?php echo esc_html__('Send all products now', 'payplus-payment-gateway'); ?></button>
                        <span class="description"><?php echo esc_html(sprintf(
                            /* translators: %d: number of products */
                            __('%d products. You can also use "Sync now" in PayPlus.', 'payplus-payment-gateway'),
                            self::get_products_count()
                        )); ?></span>
                    </p>
                    <p>
                        <button type="button" id="payplus-syncer-disconnect" class="button" style="background:#d63638;color:#fff;border-color:#d63638;"><?php echo esc_html__('Disconnect', 'payplus-payment-gateway'); ?></button>
                        <button type="button" id="payplus-syncer-force" class="button"><?php echo esc_html__('Force disconnect (local only)', 'payplus-payment-gateway'); ?></button>
                    </p>
                <?php else : ?>
                    <p><?php echo esc_html__('Not connected. Save the app settings, then connect.', 'payplus-payment-gateway'); ?></p>
                    <button type="button" id="payplus-syncer-connect" class="button button-primary"><?php echo esc_html__('Connect to PayPlus', 'payplus-payment-gateway'); ?></button>
                <?php endif; ?>
                <span id="payplus-syncer-status"></span>
            </div>

            <div class="payplus-syncer-box">
                <h2><?php echo esc_html__('Export file', 'payplus-payment-gateway'); ?></h2>
                <p><?php echo esc_html__('Download the same file PayPlus receives on "Sync now", one JSON line per item. Nothing is sent to PayPlus.', 'payplus-payment-gateway'); ?></p>
                <p>
                    <?php foreach (array('products' => __('Download products file', 'payplus-payment-gateway'), 'categories' => __('Download categories file', 'payplus-payment-gateway')) as $export_type => $export_label) : ?>
                        <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=payplus_syncer_download_export&type=' . $export_type), 'payplus_syncer_download_export')); ?>"><?php echo esc_html($export_label); ?></a>
                    <?php endforeach; ?>
                </p>
            </div>
        </div>
        <?php
    }
}
