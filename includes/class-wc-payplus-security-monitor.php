<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * PayPlus Security Monitor - warns the store admin about signs of a hacked site
 * (card skimmers, injected loaders, backdoors). It never changes or deletes anything.
 *
 *  - Database scan: options, posts and page-builder meta that hold injected scripts.
 *  - File scan: WordPress core checksums, PHP files in uploads, suspicious code in
 *    mu-plugins / wp-config.php, and (manual scan only) WordPress.org plugin checksums.
 *  - Recently created administrators.
 *  - Checkout watchdog: a small script on checkout / order-pay that reports card fields
 *    outside the payment provider's iframe and calls to blockchain RPC nodes.
 *
 * Results are shown on the PayPlus Security Scan page and as an admin notice.
 * No data is sent to PayPlus.
 */
class WC_PayPlus_Security_Monitor
{
    const SETTING         = 'payplus_security_monitor';
    const OPTION_RESULTS  = 'payplus_security_scan_results';
    const OPTION_REPORTS  = 'payplus_security_watchdog_reports';
    const OPTION_IGNORED  = 'payplus_security_ignored';
    const CRON_HOOK       = 'payplus_security_daily_scan';
    const PAGE_SLUG       = 'payplus-security-scan';
    const NONCE_ADMIN     = 'payplus_security_admin';
    const NONCE_REPORT    = 'payplus_security_report';
    const LOG_SOURCE      = 'payplus-security-monitor';
    const MAX_REPORTS     = 30;
    const MAX_UPLOAD_FILES = 30000;

    /**
     * Hosts of public blockchain RPC nodes. A store checkout has no reason to call them;
     * "EtherHiding" skimmer loaders read their next stage from a smart contract this way.
     */
    const RPC_HOSTS = array(
        'bsc-dataseed', 'bsc-rpc', 'binance.org', 'bnbchain.org', 'publicnode.com', 'rpc.ankr.com',
        'mainnet.base.org', 'base.llamarpc.com', 'llamarpc.com', 'polygon-rpc.com', 'cloudflare-eth.com',
        'infura.io', 'alchemy.com', 'alchemyapi.io', 'quiknode.pro', 'blastapi.io', 'drpc.org',
        'rpc.flashbots.net', '1rpc.io', 'nodereal.io', 'getblock.io', 'tronweb', 'trongrid.io',
    );

    public function __construct()
    {
        add_action('wp_ajax_payplus_security_report', [__CLASS__, 'ajax_report']);
        add_action('wp_ajax_nopriv_payplus_security_report', [__CLASS__, 'ajax_report']);
        add_action(self::CRON_HOOK, [__CLASS__, 'run_daily_scan']);

        if (!self::is_enabled()) {
            add_action('admin_init', [__CLASS__, 'unschedule']);
            return;
        }

        add_action('admin_init', [__CLASS__, 'schedule']);
        add_action('admin_menu', [__CLASS__, 'register_page'], 60);
        add_action('admin_notices', [__CLASS__, 'admin_notice']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_notice_style']);
        add_action('wp_ajax_payplus_security_scan', [__CLASS__, 'ajax_scan']);
        add_action('wp_ajax_payplus_security_ignore', [__CLASS__, 'ajax_ignore']);
        add_action('wp_ajax_payplus_security_clear_reports', [__CLASS__, 'ajax_clear_reports']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_watchdog'], 30);
    }

    /* ------------------------------------------------------------------
     * Settings / scheduling
     * ---------------------------------------------------------------- */

    public static function is_enabled()
    {
        $settings = get_option('woocommerce_payplus-payment-gateway_settings', array());
        if (!is_array($settings) || !isset($settings[self::SETTING])) {
            return false;
        }
        return $settings[self::SETTING] === 'yes';
    }

    public static function schedule()
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    public static function unschedule()
    {
        if (wp_next_scheduled(self::CRON_HOOK)) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    private static function log($level, $message)
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->log($level, $message, array('source' => self::LOG_SOURCE));
        }
    }

    public static function page_url()
    {
        return admin_url('admin.php?page=' . self::PAGE_SLUG);
    }

    /* ------------------------------------------------------------------
     * Scans
     * ---------------------------------------------------------------- */

    public static function run_daily_scan()
    {
        if (!self::is_enabled()) {
            self::unschedule();
            return;
        }
        self::run_scan(false);
    }

    /**
     * @param bool $full Also verify WordPress.org plugin checksums (slow, manual scan only).
     * @return array
     */
    public static function run_scan($full)
    {
        $started  = microtime(true);
        $findings = array();
        $errors   = array();
        $checked  = array();

        $findings = array_merge($findings, self::scan_database($checked));
        $findings = array_merge($findings, self::scan_core_checksums($checked, $errors));
        $findings = array_merge($findings, self::scan_uploads_php($checked));
        $findings = array_merge($findings, self::scan_php_hotspots($checked));
        $findings = array_merge($findings, self::scan_new_admins($checked));
        if ($full) {
            $findings = array_merge($findings, self::scan_plugin_checksums($checked, $errors));
        }

        $results = array(
            'time'     => time(),
            'full'     => (bool) $full,
            'duration' => round(microtime(true) - $started, 1),
            'findings' => $findings,
            'checked'  => $checked,
            'errors'   => $errors,
        );
        update_option(self::OPTION_RESULTS, $results, false);

        $high = count(array_filter($findings, function ($f) {
            return $f['severity'] === 'high';
        }));
        self::log($high ? 'warning' : 'info', sprintf(
            '%s scan finished in %ss: %d finding(s), %d high. Checked: %s%s',
            $full ? 'Manual' : 'Daily',
            $results['duration'],
            count($findings),
            $high,
            wp_json_encode($checked),
            $errors ? ' Errors: ' . implode(' | ', $errors) : ''
        ));
        return $results;
    }

    private static function finding($severity, $category, $title, $location, $detail, $snippet = '', $content_key = '')
    {
        return array(
            'id'       => md5($category . '|' . $location . '|' . $content_key),
            'severity' => $severity,
            'category' => $category,
            'title'    => $title,
            'location' => $location,
            'detail'   => $detail,
            'snippet'  => $snippet,
        );
    }

    /**
     * Indicators of malicious JavaScript / HTML stored in the database.
     *
     * @return array{0:string,1:array<int,string>,2:int} severity ('' if clean), reasons, offset of first match
     */
    private static function js_indicators($text)
    {
        $reasons = array();
        $high    = false;
        $offset  = -1;
        $mark    = function ($pos) use (&$offset) {
            if ($pos !== false && ($offset < 0 || $pos < $offset)) {
                $offset = (int) $pos;
            }
        };

        $lower = strtolower($text);
        foreach (self::RPC_HOSTS as $host) {
            $pos = strpos($lower, $host);
            if ($pos !== false) {
                /* translators: %s: blockchain node host */
                $reasons[] = sprintf(__('calls a blockchain node (%s) - used by "EtherHiding" skimmer loaders', 'payplus-payment-gateway'), $host);
                $high      = true;
                $mark($pos);
                break;
            }
        }
        if (preg_match('/eth_call|"method"\s*:\s*"eth_|\bethers\.|\bweb3\b/i', $text, $m, PREG_OFFSET_CAPTURE) && preg_match('/0x[a-f0-9]{40}/i', $text)) {
            $reasons[] = __('reads data from a smart contract address', 'payplus-payment-gateway');
            $high      = true;
            $mark($m[0][1]);
        }
        if (preg_match('/(eval|new\s+Function|setTimeout|document\.write)\s*\(\s*(atob|unescape|decodeURIComponent|String\.fromCharCode|escape)\s*\(/i', $text, $m, PREG_OFFSET_CAPTURE)) {
            $reasons[] = __('executes code hidden with base64 / char codes', 'payplus-payment-gateway');
            $high      = true;
            $mark($m[0][1]);
        }
        if (preg_match('/(cvv|cvc|card[\s_-]?number|cc[\s_-]?number|credit[\s_-]?card|expir(y|ation)[\s_-]?(date|month|year))/i', $text, $m, PREG_OFFSET_CAPTURE)
            && preg_match('/(sendBeacon|XMLHttpRequest|fetch\s*\(|WebSocket|\.src\s*=|new\s+Image)/i', $text)
            && preg_match('/<script|addEventListener|querySelector|getElementById/i', $text)
        ) {
            $reasons[] = __('script reads card fields and sends data out', 'payplus-payment-gateway');
            $high      = true;
            $mark($m[0][1]);
        }
        if (preg_match('/place_order|wc-ajax=checkout|checkout_place_order/i', $text, $m, PREG_OFFSET_CAPTURE) && preg_match('/<script/i', $text)) {
            $reasons[] = __('hooks into the WooCommerce "Place order" button', 'payplus-payment-gateway');
            $mark($m[0][1]);
        }
        if (preg_match_all('/_0x[a-f0-9]{4,6}/i', $text) > 15) {
            $reasons[] = __('heavily obfuscated JavaScript', 'payplus-payment-gateway');
            $mark(stripos($text, '_0x'));
        }
        if (preg_match('/atob\s*\(\s*[\'"][A-Za-z0-9+\/=]{300,}/', $text, $m, PREG_OFFSET_CAPTURE)) {
            $reasons[] = __('decodes a long hidden base64 string', 'payplus-payment-gateway');
            $mark($m[0][1]);
        }
        if (preg_match('/payplus/i', $text, $m, PREG_OFFSET_CAPTURE) && preg_match('/<script/i', $text)) {
            $reasons[] = __('mentions PayPlus inside a script that is not part of the PayPlus plugin', 'payplus-payment-gateway');
            $mark($m[0][1]);
        }

        if ($high) {
            return array('high', $reasons, $offset);
        }
        if (count($reasons) >= 2) {
            return array('medium', $reasons, $offset);
        }
        return array('', $reasons, $offset);
    }

    private static function snippet($text, $offset)
    {
        $offset = max(0, (int) $offset - 80);
        $piece  = substr($text, $offset, 320);
        $piece  = preg_replace('/\s+/', ' ', $piece);
        return ($offset > 0 ? '... ' : '') . $piece . ' ...';
    }

    private static function scan_database(&$checked)
    {
        global $wpdb;
        $findings = array();
        $contains = function ($text) use ($wpdb) {
            return '%' . $wpdb->esc_like($text) . '%';
        };
        $starts   = function ($text) use ($wpdb) {
            return $wpdb->esc_like($text) . '%';
        };
        $like = array_map($contains, array('<script', 'eval(', 'atob(', 'fromCharCode', 'eth_call', 'bsc-dataseed', '_0x'));

        // Options (header/footer code plugins, theme custom code, widgets, page-builder globals).
        $where  = implode(' OR ', array_fill(0, count($like), 'option_value LIKE %s'));
        $params = array_merge(array_map($starts, array('_transient', '_site_transient', 'payplus_', 'woocommerce_payplus')), $like);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where only holds %s placeholders.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND ({$where}) LIMIT 2000", $params));
        $checked['options'] = count((array) $rows);
        foreach ((array) $rows as $row) {
            // Security plugins keep malware signatures in their settings.
            if (preg_match('/wordfence|sucuri|itsec|malcare|wpscan|aiowps|jetpack_scan|ninjafirewall|secupress|bbq_|wf_/i', $row->option_name)) {
                continue;
            }
            $value = maybe_unserialize($row->option_value);
            $text  = is_string($value) ? $value : wp_json_encode($value);
            list($severity, $reasons, $offset) = self::js_indicators((string) $text);
            if ($severity) {
                $findings[] = self::finding(
                    $severity,
                    'database',
                    __('Suspicious code saved in a site setting', 'payplus-payment-gateway'),
                    /* translators: %s: option name */
                    sprintf(__('Option "%s" (wp_options)', 'payplus-payment-gateway'), $row->option_name),
                    implode('; ', $reasons),
                    self::snippet((string) $text, $offset),
                    md5((string) $text)
                );
            }
        }

        // Posts (pages, widgets, code-snippet and page-builder post types).
        $where = implode(' OR ', array_fill(0, count($like), 'post_content LIKE %s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where only holds %s placeholders.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ID, post_type, post_title, post_content FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','shop_order','shop_order_placehold','shop_order_refund','product','product_variation','attachment') AND post_status IN ('publish','private','draft','future') AND ({$where}) LIMIT 1000", $like));
        $checked['posts'] = count((array) $rows);
        foreach ((array) $rows as $row) {
            list($severity, $reasons, $offset) = self::js_indicators((string) $row->post_content);
            if ($severity) {
                $findings[] = self::finding(
                    $severity,
                    'database',
                    __('Suspicious code inside content', 'payplus-payment-gateway'),
                    /* translators: 1: post type, 2: post id, 3: post title */
                    sprintf(__('%1$s #%2$d "%3$s"', 'payplus-payment-gateway'), $row->post_type, $row->ID, wp_strip_all_tags($row->post_title)),
                    implode('; ', $reasons),
                    self::snippet((string) $row->post_content, $offset),
                    md5((string) $row->post_content)
                );
            }
        }

        // Page-builder / code-snippet meta (Elementor custom code, header/footer meta boxes).
        $where  = implode(' OR ', array_fill(0, count($like), 'meta_value LIKE %s'));
        $params = array_merge(array($starts('_elementor'), $contains('code'), $contains('header'), $contains('footer'), $contains('script')), $like);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where only holds %s placeholders.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE (meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s) AND ({$where}) LIMIT 1000", $params));
        $checked['post_meta'] = count((array) $rows);
        foreach ((array) $rows as $row) {
            list($severity, $reasons, $offset) = self::js_indicators((string) $row->meta_value);
            if ($severity) {
                $findings[] = self::finding(
                    $severity,
                    'database',
                    __('Suspicious code in page-builder / custom code data', 'payplus-payment-gateway'),
                    /* translators: 1: post id, 2: meta key */
                    sprintf(__('Post #%1$d, meta "%2$s"', 'payplus-payment-gateway'), $row->post_id, $row->meta_key),
                    implode('; ', $reasons),
                    self::snippet((string) $row->meta_value, $offset),
                    md5((string) $row->meta_value)
                );
            }
        }

        return $findings;
    }

    /**
     * Indicators of a PHP backdoor / web shell.
     *
     * @return array<int,string>
     */
    private static function php_indicators($code)
    {
        $reasons = array();
        $checks  = array(
            '/\b(eval|assert)\s*\(\s*(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|strrev|hex2bin|rawurldecode)\s*\(/i' => __('runs hidden (encoded) PHP code', 'payplus-payment-gateway'),
            '/\b(eval|assert|system|shell_exec|passthru|exec|popen|proc_open)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE|SERVER)/i' => __('runs code or commands sent in a web request (web shell)', 'payplus-payment-gateway'),
            '/\$_(GET|POST|REQUEST|COOKIE)\s*\[[^\]]+\]\s*\(/i' => __('calls a function named by a web request (web shell)', 'payplus-payment-gateway'),
            '/preg_replace\s*\(\s*[\'"](.).*\1[a-z]*e[a-z]*[\'"]\s*,/i' => __('uses preg_replace /e to execute code', 'payplus-payment-gateway'),
            '/create_function\s*\(.*(base64_decode|\$_(GET|POST|REQUEST))/i' => __('builds a function from hidden or request data', 'payplus-payment-gateway'),
            '/move_uploaded_file\s*\(.*\$_FILES.*\)\s*;.*(eval|include|require)/is' => __('uploads and runs files', 'payplus-payment-gateway'),
        );
        foreach ($checks as $pattern => $label) {
            if (preg_match($pattern, $code)) {
                $reasons[] = $label;
            }
        }
        // Wordfence's firewall legitimately prepends wordfence-waf.php; anything else is suspicious.
        if (preg_match_all('/auto_(?:prepend|append)_file["\'\s=]+([^\s"\';]+)/i', $code, $m)) {
            foreach ($m[1] as $target) {
                if (stripos($target, 'wordfence-waf.php') === false && $target !== 'none' && $target !== '') {
                    $reasons[] = sprintf(
                        /* translators: %s: file path */
                        __('forces a PHP file to run before every request (%s)', 'payplus-payment-gateway'),
                        $target
                    );
                    break;
                }
            }
        }
        if (preg_match('/[A-Za-z0-9+\/=]{2000,}/', $code) && preg_match('/base64_decode|gzinflate|str_rot13/i', $code)) {
            $reasons[] = __('contains a large encoded payload', 'payplus-payment-gateway');
        }
        return $reasons;
    }

    /**
     * Recursive file iterator that skips unreadable folders instead of throwing.
     *
     * @return Iterator
     */
    private static function walk($dir)
    {
        try {
            return new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );
        } catch (Exception $e) {
            return new ArrayIterator(array());
        }
    }

    private static function relative_path($path)
    {
        $path = wp_normalize_path($path);
        $root = wp_normalize_path(ABSPATH);
        return strpos($path, $root) === 0 ? substr($path, strlen($root)) : $path;
    }

    private static function scan_core_checksums(&$checked, &$errors)
    {
        global $wp_version, $wp_local_package;
        if (!function_exists('get_core_checksums')) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        $locale    = isset($wp_local_package) ? $wp_local_package : 'en_US';
        $checksums = get_core_checksums($wp_version, $locale);
        if (!is_array($checksums) && $locale !== 'en_US') {
            $checksums = get_core_checksums($wp_version, 'en_US');
        }
        if (!is_array($checksums)) {
            $errors[] = __('WordPress core checksums could not be downloaded from WordPress.org.', 'payplus-payment-gateway');
            return array();
        }

        $modified = array();
        $count    = 0;
        foreach ($checksums as $file => $md5) {
            if (strpos($file, 'wp-content/') === 0) {
                continue;
            }
            $path = ABSPATH . $file;
            if (!is_file($path)) {
                continue;
            }
            $count++;
            if (md5_file($path) !== $md5) {
                $modified[] = $file;
            }
        }

        $extra = array();
        foreach (array('wp-admin', 'wp-includes') as $dir) {
            $it = self::walk(ABSPATH . $dir);
            foreach ($it as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $rel = self::relative_path($file->getPathname());
                if (!isset($checksums[$rel])) {
                    $extra[] = $rel;
                }
                if (count($extra) >= 50) {
                    break 2;
                }
            }
        }
        $checked['core_files'] = $count;

        $findings = array();
        if ($modified) {
            $findings[] = self::finding(
                'high',
                'files',
                __('WordPress core files were modified', 'payplus-payment-gateway'),
                implode(', ', array_slice($modified, 0, 15)) . (count($modified) > 15 ? sprintf(' (+%d)', count($modified) - 15) : ''),
                __('These files differ from the official WordPress release. Reinstall WordPress (Dashboard > Updates > Re-install) after checking them.', 'payplus-payment-gateway'),
                '',
                md5(implode('|', $modified))
            );
        }
        if ($extra) {
            $findings[] = self::finding(
                'medium',
                'files',
                __('Unknown PHP files inside WordPress core folders', 'payplus-payment-gateway'),
                implode(', ', array_slice($extra, 0, 15)) . (count($extra) > 15 ? sprintf(' (+%d)', count($extra) - 15) : ''),
                __('wp-admin and wp-includes should only contain WordPress files. Extra PHP files there are a common hiding place for backdoors.', 'payplus-payment-gateway'),
                '',
                md5(implode('|', $extra))
            );
        }
        return $findings;
    }

    private static function scan_uploads_php(&$checked)
    {
        $uploads = wp_upload_dir(null, false);
        $base    = isset($uploads['basedir']) ? $uploads['basedir'] : '';
        if (!$base || !is_dir($base)) {
            return array();
        }
        $found = array();
        $count = 0;
        $it    = self::walk($base);
        foreach ($it as $file) {
            if (++$count > self::MAX_UPLOAD_FILES) {
                break;
            }
            if (!$file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, array('php', 'phtml', 'php5', 'php7', 'phar', 'pht', 'phps'), true)) {
                continue;
            }
            $size = $file->getSize();
            if ($size <= 200) {
                $content = (string) file_get_contents($file->getPathname()); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                if (stripos($content, 'silence is golden') !== false || trim(preg_replace('/<\?php|\?>|\/\/.*|\s/', '', $content)) === '') {
                    continue;
                }
            }
            $found[] = self::relative_path($file->getPathname());
        }
        $checked['upload_files'] = min($count, self::MAX_UPLOAD_FILES);
        if (!$found) {
            return array();
        }
        return array(self::finding(
            'high',
            'files',
            __('PHP files in the uploads folder', 'payplus-payment-gateway'),
            implode(', ', array_slice($found, 0, 15)) . (count($found) > 15 ? sprintf(' (+%d)', count($found) - 15) : ''),
            __('The uploads folder is for images and documents. PHP files there are usually uploaded backdoors. Check each file before deleting it.', 'payplus-payment-gateway'),
            '',
            md5(implode('|', $found))
        ));
    }

    private static function scan_php_hotspots(&$checked)
    {
        $files = array();
        if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR)) {
            foreach ((array) glob(trailingslashit(WPMU_PLUGIN_DIR) . '*.php') as $file) {
                $files[] = $file;
            }
        }
        foreach (array(ABSPATH . 'wp-config.php', dirname(ABSPATH) . '/wp-config.php', ABSPATH . 'index.php', ABSPATH . '.user.ini', ABSPATH . '.htaccess') as $file) {
            if (is_file($file)) {
                $files[] = $file;
            }
        }
        $theme_functions = get_stylesheet_directory() . '/functions.php';
        if (is_file($theme_functions)) {
            $files[] = $theme_functions;
        }
        if (get_template_directory() !== get_stylesheet_directory() && is_file(get_template_directory() . '/functions.php')) {
            $files[] = get_template_directory() . '/functions.php';
        }

        $findings = array();
        foreach (array_unique($files) as $file) {
            if (filesize($file) > 3 * MB_IN_BYTES) {
                continue;
            }
            $code    = (string) file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $reasons = self::php_indicators($code);
            if ($reasons) {
                $findings[] = self::finding(
                    'high',
                    'files',
                    __('Backdoor-like code in a sensitive file', 'payplus-payment-gateway'),
                    self::relative_path($file),
                    implode('; ', $reasons),
                    '',
                    md5($code)
                );
            }
        }
        $checked['sensitive_files'] = count($files);
        return $findings;
    }

    private static function scan_new_admins(&$checked)
    {
        $admins = get_users(array(
            'role'       => 'administrator',
            'fields'     => array('ID', 'user_login', 'user_email', 'user_registered'),
            'date_query' => array(array('after' => '30 days ago', 'column' => 'user_registered')),
            'number'     => 20,
        ));
        $checked['new_admins'] = count($admins);
        if (!$admins) {
            return array();
        }
        $list = array();
        foreach ($admins as $user) {
            $list[] = sprintf('%s <%s> (%s)', $user->user_login, $user->user_email, $user->user_registered);
        }
        return array(self::finding(
            'medium',
            'users',
            __('New administrator accounts (last 30 days)', 'payplus-payment-gateway'),
            implode(', ', $list),
            __('Attackers often create a hidden admin user. If you do not recognize an account, remove it and change all passwords.', 'payplus-payment-gateway'),
            '',
            md5(implode('|', $list))
        ));
    }

    private static function scan_plugin_checksums(&$checked, &$errors)
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $findings = array();
        $verified = 0;
        $deadline = microtime(true) + 90;
        foreach (get_plugins() as $file => $data) {
            if (microtime(true) > $deadline) {
                $errors[] = __('Plugin checksum check stopped after 90 seconds; some plugins were not checked.', 'payplus-payment-gateway');
                break;
            }
            $slug = dirname($file);
            if ($slug === '.' || empty($data['Version']) || $slug === 'payplus-payment-gateway') {
                continue;
            }
            $response = wp_remote_get(sprintf('https://downloads.wordpress.org/plugin-checksums/%s/%s.json', rawurlencode($slug), rawurlencode($data['Version'])), array('timeout' => 10));
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                continue; // Not hosted on WordPress.org (or that version is not listed).
            }
            $json = json_decode(wp_remote_retrieve_body($response), true);
            if (empty($json['files']) || !is_array($json['files'])) {
                continue;
            }
            $verified++;
            $dir      = trailingslashit(WP_PLUGIN_DIR . '/' . $slug);
            $modified = array();
            foreach ($json['files'] as $rel => $sums) {
                if (preg_match('/\.(txt|md|pot|po|mo|json|png|jpe?g|gif|svg|css|map)$/i', $rel) || !is_file($dir . $rel)) {
                    continue;
                }
                $expected = isset($sums['md5']) ? (array) $sums['md5'] : array();
                if ($expected && !in_array(md5_file($dir . $rel), $expected, true)) {
                    $modified[] = $rel;
                }
            }
            $extra = array();
            $it    = self::walk($dir);
            foreach ($it as $f) {
                if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
                    $rel = ltrim(str_replace(wp_normalize_path($dir), '', wp_normalize_path($f->getPathname())), '/');
                    if (!isset($json['files'][$rel])) {
                        $extra[] = $rel;
                    }
                }
                if (count($extra) >= 20) {
                    break;
                }
            }
            if ($modified || $extra) {
                $parts = array();
                if ($modified) {
                    /* translators: %s: list of files */
                    $parts[] = sprintf(__('modified: %s', 'payplus-payment-gateway'), implode(', ', array_slice($modified, 0, 10)) . (count($modified) > 10 ? sprintf(' (+%d)', count($modified) - 10) : ''));
                }
                if ($extra) {
                    /* translators: %s: list of files */
                    $parts[] = sprintf(__('unknown PHP files: %s', 'payplus-payment-gateway'), implode(', ', array_slice($extra, 0, 10)));
                }
                $findings[] = self::finding(
                    $modified ? 'high' : 'medium',
                    'files',
                    /* translators: %s: plugin name and version */
                    sprintf(__('Plugin files differ from WordPress.org: %s', 'payplus-payment-gateway'), $data['Name'] . ' ' . $data['Version']),
                    'wp-content/plugins/' . $slug,
                    implode('; ', $parts) . '. ' . __('Reinstall the plugin from WordPress.org after checking these files.', 'payplus-payment-gateway'),
                    '',
                    md5(implode('|', $modified) . '#' . implode('|', $extra))
                );
            }
        }
        $checked['wporg_plugins'] = $verified;
        return $findings;
    }

    /* ------------------------------------------------------------------
     * Checkout watchdog
     * ---------------------------------------------------------------- */

    public static function enqueue_watchdog()
    {
        if (!function_exists('is_checkout') || !is_checkout() || is_order_received_page()) {
            return;
        }
        $file = 'assets/js/payplus-security-watchdog.min.js';
        $version = file_exists(PAYPLUS_PLUGIN_DIR . '/' . $file) ? (string) filemtime(PAYPLUS_PLUGIN_DIR . '/' . $file) : PAYPLUS_VERSION;
        wp_enqueue_script('payplus-security-watchdog', PAYPLUS_PLUGIN_URL . $file, array(), $version, true);
        wp_localize_script('payplus-security-watchdog', 'payplusSecurityWatchdog', array(
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE_REPORT),
            'rpcHosts' => self::RPC_HOSTS,
        ));
    }

    /**
     * Report from a visitor's browser. Public and unauthenticated by nature, so it only ever
     * records a capped list of short, sanitized signatures and is rate limited per IP.
     */
    public static function ajax_report()
    {
        if (!self::is_enabled() || !check_ajax_referer(self::NONCE_REPORT, 'nonce', false)) {
            wp_send_json_error(null, 403);
        }

        $ip      = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $rate_id = 'payplus_secwd_' . md5($ip . wp_salt('nonce'));
        $hits    = (int) get_transient($rate_id);
        if ($hits >= 5) {
            wp_send_json_error(null, 429);
        }
        set_transient($rate_id, $hits + 1, HOUR_IN_SECONDS);

        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';
        if (!in_array($type, array('card_fields', 'blockchain_rpc'), true)) {
            wp_send_json_error(null, 400);
        }
        $clean_list = function ($key, $max) {
            $raw  = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
            $list = array_filter(array_map(function ($v) {
                return substr(preg_replace('/[^A-Za-z0-9_.:\-\/# ]/', '', trim($v)), 0, 80);
            }, explode(',', $raw)));
            return array_slice(array_values(array_unique($list)), 0, $max);
        };
        $items   = $clean_list('items', 10);
        $scripts = $clean_list('scripts', 20);
        $page    = isset($_POST['page']) ? sanitize_key(wp_unslash($_POST['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!$items) {
            wp_send_json_error(null, 400);
        }

        $reports = get_option(self::OPTION_REPORTS, array());
        $reports = is_array($reports) ? $reports : array();
        $sig     = md5($type . '|' . implode(',', $items));
        if (isset($reports[$sig])) {
            $reports[$sig]['count']++;
            $reports[$sig]['last'] = time();
            $reports[$sig]['scripts'] = array_slice(array_values(array_unique(array_merge($reports[$sig]['scripts'], $scripts))), 0, 20);
        } elseif (count($reports) < self::MAX_REPORTS) {
            $reports[$sig] = array(
                'type'    => $type,
                'items'   => $items,
                'scripts' => $scripts,
                'page'    => $page,
                'first'   => time(),
                'last'    => time(),
                'count'   => 1,
            );
            self::log('warning', sprintf('Checkout watchdog report (%s) on %s: %s | scripts: %s', $type, $page, implode(', ', $items), implode(', ', $scripts)));
        }
        update_option(self::OPTION_REPORTS, $reports, false);
        wp_send_json_success();
    }

    /* ------------------------------------------------------------------
     * Admin: page, notice, AJAX
     * ---------------------------------------------------------------- */

    private static function ignored()
    {
        $ignored = get_option(self::OPTION_IGNORED, array());
        return is_array($ignored) ? $ignored : array();
    }

    /**
     * @return array{0:array,1:array} active findings, active watchdog reports
     */
    private static function active_items()
    {
        $ignored  = self::ignored();
        $results  = get_option(self::OPTION_RESULTS, array());
        $findings = isset($results['findings']) && is_array($results['findings']) ? $results['findings'] : array();
        $findings = array_values(array_filter($findings, function ($f) use ($ignored) {
            return !isset($ignored[$f['id']]);
        }));
        $reports = get_option(self::OPTION_REPORTS, array());
        $reports = is_array($reports) ? $reports : array();
        foreach (array_keys($reports) as $sig) {
            if (isset($ignored['r_' . $sig])) {
                unset($reports[$sig]);
            }
        }
        return array($findings, $reports);
    }

    public static function register_page()
    {
        add_submenu_page(
            'payplus-payment-gateway',
            __('PayPlus Security Scan', 'payplus-payment-gateway'),
            __('PayPlus Security Scan', 'payplus-payment-gateway'),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [__CLASS__, 'render_page']
        );
    }

    private static function notice_count()
    {
        static $count = null;
        if ($count !== null) {
            return $count;
        }
        $count = 0;
        if (!current_user_can('manage_woocommerce')) {
            return $count;
        }
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
        if ($page === self::PAGE_SLUG) {
            return $count;
        }
        list($findings, $reports) = self::active_items();
        $count = count(array_filter($findings, function ($f) {
            return $f['severity'] === 'high';
        })) + count($reports);
        return $count;
    }

    public static function enqueue_notice_style()
    {
        if (!self::notice_count()) {
            return;
        }
        wp_register_style('payplus-security-notice', false, array(), PAYPLUS_VERSION);
        wp_enqueue_style('payplus-security-notice');
        wp_add_inline_style('payplus-security-notice', '
            .notice.payplus-security-notice{background:#d63638;border-left-color:#8a2424;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
            .payplus-security-notice .dashicons{font-size:28px;width:28px;height:28px;color:#fff}
            .payplus-security-notice p{margin:0;padding:0;font-size:14px;flex:1 1 300px;color:#fff}
            .payplus-security-notice strong{font-size:15px;display:block;margin-bottom:2px}
            .payplus-security-notice a.button{background:#fff;color:#b32d2e;border-color:#fff;font-weight:600}
            .payplus-security-notice a.button:hover,.payplus-security-notice a.button:focus{background:#fcf0f1;color:#8a2424;border-color:#fcf0f1}
        ');
    }

    public static function admin_notice()
    {
        $high = self::notice_count();
        if (!$high) {
            return;
        }
        printf(
            '<div class="notice payplus-security-notice"><span class="dashicons dashicons-warning" aria-hidden="true"></span><p><strong>%1$s</strong>%2$s</p><a class="button" href="%3$s">%4$s</a></div>',
            esc_html__('PayPlus Security Warning:', 'payplus-payment-gateway'),
            esc_html(sprintf(
                /* translators: %d: number of findings */
                _n('%d possible sign that this site was hacked (for example card-skimming code) was found.', '%d possible signs that this site was hacked (for example card-skimming code) were found.', $high, 'payplus-payment-gateway'),
                $high
            )),
            esc_url(self::page_url()),
            esc_html__('Review the security scan', 'payplus-payment-gateway')
        );
    }

    private static function check_admin_request()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer(self::NONCE_ADMIN, 'nonce', false)) {
            wp_send_json_error(array('message' => __('Not allowed.', 'payplus-payment-gateway')), 403);
        }
    }

    public static function ajax_scan()
    {
        self::check_admin_request();
        if (function_exists('set_time_limit')) {
            @set_time_limit(180); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- the manual scan verifies plugin checksums and needs more than 30s.
        }
        $results = self::run_scan(true);
        wp_send_json_success(array('findings' => count($results['findings'])));
    }

    public static function ajax_ignore()
    {
        self::check_admin_request();
        $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in check_admin_request().
        if (!preg_match('/^(r_)?[a-f0-9]{32}$/', $id)) {
            wp_send_json_error(null, 400);
        }
        $ignored      = self::ignored();
        $ignored[$id] = time();
        update_option(self::OPTION_IGNORED, array_slice($ignored, -300, null, true), false);
        wp_send_json_success();
    }

    public static function ajax_clear_reports()
    {
        self::check_admin_request();
        delete_option(self::OPTION_REPORTS);
        wp_send_json_success();
    }

    public static function render_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $results = get_option(self::OPTION_RESULTS, array());
        list($findings, $reports) = self::active_items();
        $ignored_count = count(self::ignored());

        wp_register_script('payplus-security-admin', '', array(), PAYPLUS_VERSION, true);
        wp_enqueue_script('payplus-security-admin');
        wp_add_inline_script('payplus-security-admin', 'var payplusSecurityAdmin=' . wp_json_encode(array(
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE_ADMIN),
            'scanning' => __('Scanning... this can take up to a minute.', 'payplus-payment-gateway'),
            'failed'   => __('The scan failed. Check the PayPlus security monitor log under WooCommerce > Status > Logs.', 'payplus-payment-gateway'),
        )) . ';' . self::admin_js());
        ?>
        <div class="wrap payplus-security">
            <h1><?php esc_html_e('PayPlus Security Scan', 'payplus-payment-gateway'); ?></h1>
            <p><?php esc_html_e('Looks for signs that this site was hacked: card-skimming scripts, injected loaders, backdoors and changed WordPress files. It only reports - nothing is changed or deleted, and no data is sent to PayPlus.', 'payplus-payment-gateway'); ?></p>
            <p>
                <button type="button" class="button button-primary" id="payplus-security-scan"><?php esc_html_e('Scan now', 'payplus-payment-gateway'); ?></button>
                <span id="payplus-security-status" style="margin-inline-start:10px;"></span>
            </p>
            <p class="description">
                <?php
                if (!empty($results['time'])) {
                    printf(
                        /* translators: 1: date, 2: scan type, 3: seconds */
                        esc_html__('Last scan: %1$s (%2$s, %3$ss).', 'payplus-payment-gateway'),
                        esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $results['time'])),
                        !empty($results['full']) ? esc_html__('full', 'payplus-payment-gateway') : esc_html__('daily automatic', 'payplus-payment-gateway'),
                        esc_html((string) $results['duration'])
                    );
                    if (!empty($results['checked'])) {
                        echo ' ' . esc_html__('Checked:', 'payplus-payment-gateway') . ' ' . esc_html(implode(', ', array_map(function ($k, $v) {
                            return str_replace('_', ' ', $k) . ' ' . (int) $v;
                        }, array_keys($results['checked']), $results['checked']))) . '.';
                    }
                } else {
                    esc_html_e('No scan has run yet. A daily scan runs automatically; "Scan now" also checks plugins against WordPress.org.', 'payplus-payment-gateway');
                }
                if ($ignored_count) {
                    /* translators: %d: number of items */
                    echo ' ' . esc_html(sprintf(__('%d item(s) marked as safe are hidden.', 'payplus-payment-gateway'), $ignored_count));
                }
                ?>
            </p>
            <?php foreach ((array) ($results['errors'] ?? array()) as $error) : ?>
                <div class="notice notice-warning inline"><p><?php echo esc_html($error); ?></p></div>
            <?php endforeach; ?>

            <h2><?php esc_html_e('Checkout watchdog (reported by visitors\' browsers)', 'payplus-payment-gateway'); ?></h2>
            <?php if (!$reports) : ?>
                <p><?php esc_html_e('Nothing reported. The watchdog runs on the checkout and order-pay pages and reports card fields outside the payment iframe or calls to blockchain nodes.', 'payplus-payment-gateway'); ?></p>
            <?php else : ?>
                <p><?php esc_html_e('Some skimmers hide from admins and office IPs, so these come from real visitors. Reports are not verified: an attacker could also send fake ones.', 'payplus-payment-gateway'); ?></p>
                <table class="widefat striped">
                    <thead><tr><th><?php esc_html_e('What was seen', 'payplus-payment-gateway'); ?></th><th><?php esc_html_e('Details', 'payplus-payment-gateway'); ?></th><th><?php esc_html_e('Scripts on the page', 'payplus-payment-gateway'); ?></th><th><?php esc_html_e('Seen', 'payplus-payment-gateway'); ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($reports as $sig => $r) : ?>
                        <tr>
                            <td><strong><?php echo $r['type'] === 'card_fields' ? esc_html__('Card fields outside the payment iframe', 'payplus-payment-gateway') : esc_html__('Calls to a blockchain node', 'payplus-payment-gateway'); ?></strong><br><span class="description"><?php echo esc_html($r['page']); ?></span></td>
                            <td><code><?php echo esc_html(implode(', ', $r['items'])); ?></code></td>
                            <td><?php echo esc_html(implode(', ', $r['scripts'])); ?></td>
                            <td><?php /* translators: 1: count, 2: date */ echo esc_html(sprintf(__('%1$d time(s), last %2$s', 'payplus-payment-gateway'), (int) $r['count'], wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $r['last']))); ?></td>
                            <td><button type="button" class="button payplus-security-ignore" data-id="<?php echo esc_attr('r_' . $sig); ?>"><?php esc_html_e('Mark as safe', 'payplus-payment-gateway'); ?></button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button" id="payplus-security-clear"><?php esc_html_e('Clear all reports', 'payplus-payment-gateway'); ?></button></p>
            <?php endif; ?>

            <h2><?php esc_html_e('Scan results', 'payplus-payment-gateway'); ?></h2>
            <?php if (empty($results['time'])) : ?>
                <p><?php esc_html_e('Run a scan to see results.', 'payplus-payment-gateway'); ?></p>
            <?php elseif (!$findings) : ?>
                <div class="notice notice-success inline"><p><?php esc_html_e('No signs of a hack were found. This does not guarantee the site is clean.', 'payplus-payment-gateway'); ?></p></div>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th style="width:90px;"><?php esc_html_e('Severity', 'payplus-payment-gateway'); ?></th><th><?php esc_html_e('Finding', 'payplus-payment-gateway'); ?></th><th><?php esc_html_e('Where', 'payplus-payment-gateway'); ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($findings as $f) : ?>
                        <tr>
                            <td><strong style="color:<?php echo $f['severity'] === 'high' ? '#b32d2e' : '#996800'; ?>;"><?php echo $f['severity'] === 'high' ? esc_html__('High', 'payplus-payment-gateway') : esc_html__('Review', 'payplus-payment-gateway'); ?></strong></td>
                            <td>
                                <strong><?php echo esc_html($f['title']); ?></strong><br>
                                <?php echo esc_html($f['detail']); ?>
                                <?php if ($f['snippet'] !== '') : ?>
                                    <br><code style="display:block;margin-top:6px;white-space:pre-wrap;word-break:break-all;max-height:120px;overflow:auto;"><?php echo esc_html($f['snippet']); ?></code>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($f['location']); ?></td>
                            <td><button type="button" class="button payplus-security-ignore" data-id="<?php echo esc_attr($f['id']); ?>"><?php esc_html_e('Mark as safe', 'payplus-payment-gateway'); ?></button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p class="description"><?php esc_html_e('If a finding is real: save a copy as evidence, remove the code, change all admin / hosting / FTP / database passwords, and check for unknown admin users. A clean scan cannot prove a site is safe.', 'payplus-payment-gateway'); ?></p>
        </div>
        <?php
    }

    private static function admin_js()
    {
        return <<<'JS'
(function(){
    var cfg = window.payplusSecurityAdmin;
    function post(action, data, done){
        var body = new FormData();
        body.append('action', action);
        body.append('nonce', cfg.nonce);
        Object.keys(data || {}).forEach(function(k){ body.append(k, data[k]); });
        fetch(cfg.ajaxUrl, {method: 'POST', credentials: 'same-origin', body: body})
            .then(function(r){ return r.json(); })
            .then(function(json){ done(json && json.success); })
            .catch(function(){ done(false); });
    }
    document.addEventListener('click', function(e){
        var t = e.target;
        if (t.id === 'payplus-security-scan') {
            var status = document.getElementById('payplus-security-status');
            t.disabled = true;
            status.textContent = cfg.scanning;
            post('payplus_security_scan', {}, function(ok){
                if (ok) { window.location.reload(); return; }
                t.disabled = false;
                status.textContent = cfg.failed;
            });
        } else if (t.classList.contains('payplus-security-ignore')) {
            t.disabled = true;
            post('payplus_security_ignore', {id: t.getAttribute('data-id')}, function(ok){
                if (ok) { var row = t.closest('tr'); if (row) { row.parentNode.removeChild(row); } }
                else { t.disabled = false; }
            });
        } else if (t.id === 'payplus-security-clear') {
            t.disabled = true;
            post('payplus_security_clear_reports', {}, function(){ window.location.reload(); });
        }
    });
})();
JS;
    }
}
