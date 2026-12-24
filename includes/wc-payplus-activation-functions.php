<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if POS Only Mode is enabled in PayPlus settings.
 * Used to conditionally skip checkout-affecting hooks.
 */
function payplus_is_pos_only_mode()
{
    $settings = get_option('woocommerce_payplus-payment-gateway_settings');
    return is_array($settings) && isset($settings['pos_only_mode']) && $settings['pos_only_mode'] === 'yes';
}

add_action('init', 'payplus_register_order_statuses');
/**
 * @return void
 */
function payplus_register_order_statuses()
{
    /* translators: Order status label for recurring subscriptions */
    $messageOrderStatuses = _n_noop('Recurring subscription created <span class="count">(%s)</span>', 'Recurring subscription created<span class="count">(%s)</span>', 'payplus-payment-gateway');
    register_post_status('wc-recsubc', array(
        'label' => _x('Recurring subscription created', 'Order status', 'payplus-payment-gateway'),
        'public' => true,
        'exclude_from_search' => false,
        'show_in_admin_all_list' => true,
        'show_in_admin_status_list' => true,
        'label_count' => $messageOrderStatuses,
    ));
}
add_filter('wc_order_statuses', 'payplus_wc_order_statuses');
/**
 * @param array $order_statuses
 * @return array
 */
function payplus_wc_order_statuses($order_statuses)
{
    $order_statuses['wc-recsubc'] = _x('Recurring subscription created', 'Order status', 'payplus-payment-gateway');

    return $order_statuses;
}
add_filter('handle_bulk_actions-edit-shop_order', 'payplus_orders_bulk_actions', 10, 3);
/**
 * @param $redirect_to
 * @param $action
 * @param $post_ids
 * @return mixed
 */
function payplus_orders_bulk_actions($redirect_to, $action, $post_ids)
{
    $invoice = new PayplusInvoice();
    $statusOrder = $invoice->payplus_get_invoice_status_order();

    $pos = strpos($action, "mark");

    if ($pos !== false) {
        $postStr = get_option('payplus_create_invoice');
        if (!$postStr) {
            $postStr = "";
        }
        $action = explode("_", $action);
        if ($action[1] == $statusOrder) {
            if ($invoice->payplus_get_invoice_enable()) {
                if (count($post_ids)) {
                    foreach ($post_ids as $key => $value) {
                        $postStr .= $value . ",";
                    }
                }
            }
        }
        update_option('payplus_create_invoice', $postStr);
    }
    return $redirect_to;
}

function payplus_display_hash_check_notice()
{
    $plugin_dir = PAYPLUS_PLUGIN_DIR;
    $integrity_check_result = payplus_verify_plugin_integrity($plugin_dir);
    if ($integrity_check_result !== 'All files are intact.') {
        set_transient('payplus_plugin_integrity_check_failed', $integrity_check_result);
    }
}

function payplus_verify_plugin_integrity($plugin_dir)
{
    $trunk_url = 'https://plugins.svn.wordpress.org/payplus-payment-gateway/tags/' . PAYPLUS_VERSION . '/';
    $hashes_file_url = $trunk_url . 'hashes.json';

    // Fetch the hashes.json file
    $response = wp_remote_get($hashes_file_url);
    if (is_wp_error($response)) {
        return 'Failed to fetch integrity file.';
    }

    $body = wp_remote_retrieve_body($response);
    $expected_hashes = json_decode($body, true);
    if (!$expected_hashes) {
        return 'Invalid integrity file.';
    }

    $current_hashes = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin_dir));
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $relative_path = str_replace($plugin_dir, '', $file->getPathname());
            $current_hashes[$relative_path] = hash_file('sha256', $file->getPathname());
        }
    }

    foreach ($expected_hashes as $path => $expected_hash) {
        if (!isset($current_hashes[$path]) || $current_hashes[$path] !== $expected_hash) {
            return "File integrity check failed: $path";
        }
    }

    return 'All files are intact.';
}

add_action('payplus_cron_send_order', function () {
    $invoice = new PayplusInvoice();

    if ($invoice->payplus_get_invoice_enable()) {
        $orders = get_option('payplus_create_invoice');
        $orders = explode(",", $orders);
        if (count($orders)) {
            foreach ($orders as $key => $order) {
                if (!empty($order)) {
                    $currentOrder = wc_get_order($order);
                    if ($invoice->payplus_get_invoice_status_order() == $currentOrder->get_status()) {
                        $invoice->payplus_invoice_create_order($order);
                    }
                }
            }
        }
        delete_option('payplus_create_invoice');
    }
});
/**
 * @param string $title
 * @param string $payment_id
 * @return string
 */
if (!payplus_is_pos_only_mode()) {
    add_filter('woocommerce_gateway_title', 'payplus_change_payment_gateway_title', 100, 2);
}

function payplus_change_payment_gateway_title($title, $payment_id)
{
    $WC_PayPlus_Gateway = new WC_PayPlus_Gateway();
    if (is_checkout() && !is_admin() && $WC_PayPlus_Gateway->enable_design_checkout && strpos($payment_id, 'payplus-payment-gateway') !== false) {
        echo
        '<script>
            for(let label of document.querySelectorAll(`label`)){
                label.htmlFor.search(`payplus-payment-gateway`) !== -1 ? label.style.display = "inline-flex" : null;
                label.htmlFor.search(`payplus-payment-gateway`) !== -1 ? label.style.position = "relative" : null;
                label.htmlFor.search(`payment_method_payplus-payment-gateway`) !== -1 ? label.style.top = "9px" : label.style.top = "0px";
            };
        </script>';
        $title = "&nbsp;&nbsp;$title";
    }
    return $title;
}
/**
 * @return bool
 */
function payplus_check_woocommerce_custom_orders_table_enabled()
{
    return (get_option('woocommerce_custom_orders_table_enabled')) == "yes" ? true : false;
}

/**
 * @param $order
 * @return float | array
 */
function payplus_woocommerce_get_tax_rates($order)
{
    $rates = array();
    foreach ($order->get_items('tax') as $item_id => $item) {
        $tax_rate_id = $item->get_rate_id();
        $rates[] = WC_Tax::get_rate_percent_value($tax_rate_id);
    }
    if (count($rates) == 1) {
        return $rates[0];
    }
    return $rates;
}
function payplusUpdateActivate()
{
    $dataBaseVersion = get_option('payplus_db_version');
    if (PAYPLUS_VERSION_DB != $dataBaseVersion) {
        payplus_create_table_order();
        payplus_create_table_process();
        payplus_check_set_payplus_options();
        update_option('payplus_db_version', PAYPLUS_VERSION_DB);
    }
}

function payplus_check_if_page_exists_by_slug($page_slug)
{
    $page = get_page_by_path($page_slug, OBJECT, 'page');
    $pageId = $page->ID ?? null;
    return $pageId;
}
/**
 * Create the payplus error page
 * @return void
 */
function payplusGenerateErrorPage()
{
    $page_slug = 'error-payment-payplus';
    $errorPageOptions = get_option('settings_payplus_page_error_option') ?? false;
    $pageId = payplus_check_if_page_exists_by_slug($page_slug);
    if ($pageId) {
        payplus_check_payplus_error_page($errorPageOptions);
        update_option('error_page_payplus', $pageId);
        return;
    } else {
        $error_page_payplus = get_option('error_page_payplus');
        if (!empty($error_page_payplus)) {
            $errorPagePayPlus = get_post($error_page_payplus);
        }
        if (isset($errorPagePayPlus) && !$errorPagePayPlus) {
            $errorPagePayPlus = wp_insert_post(array(
                'post_status' => 'publish',
                'post_type' => 'page',
                'post_title' => ucwords('error payment payplus'),
                "post_content" => "The transaction has failed, please contact the seller."
            ));
            update_option('error_page_payplus', $errorPagePayPlus);
        }
    }
}

/**
 * To get rid of the shortcodes...
 * Check if the payplus error page has to shortcode instead of content if so replace it.
 * 
 * @return void
 */
function payplus_check_payplus_error_page($errorPageOptions)
{
    $error_page_payplus = get_option('error_page_payplus') ?? false;

    if ($error_page_payplus) {
        $errorPagePayPlus = get_post($error_page_payplus);
        if ($errorPagePayPlus->post_content !== null && strpos($errorPagePayPlus->post_content, "[error-payplus-content]") === 0 || $errorPagePayPlus->post_content !== null && strpos($errorPagePayPlus->post_content, "[error-payplus-content]") > 0) {
            wp_update_post(array(
                'ID' => $error_page_payplus,
                "post_content" => "The transaction has failed, please contact the seller."
            ));
        }
    }
}

/**
 * Checks if the new options exist and if not adds them // this is version dependant and should be 
 * changed and edited after few version updates. before it becomes redundant!
 * 
 * @return void
 */
function payplus_check_set_payplus_options()
{
    $invoiceOptions = !is_bool(get_option('payplus_invoice_option', [])) ? get_option('payplus_invoice_option', []) : [];
    $payPlusOptions = !is_bool(get_option('woocommerce_payplus-payment-gateway_settings', [])) ? get_option('woocommerce_payplus-payment-gateway_settings', []) : [];
    $payPlusErrorOptions = !is_bool(get_option('settings_payplus_page_error_option', [])) ? get_option('settings_payplus_page_error_option', []) : [];

    $newPayPlusOptionsYes = ['hide_custom_fields_buttons', 'show_payplus_data_metabox'];
    $newPayPlusOptionsNo  = ['use_old_fields', 'enable_design_checkout', 'balance_name', 'add_product_field_transaction_type', 'payplus_data_save_order_note'];

    // On for new installs, off for stores that already had PayPlus settings before this version.
    $newStoreOnlyOptions = ['prevent_duplicate_side_effects', 'skip_repeated_payment_checks'];
    if (!empty($payPlusOptions)) {
        $newPayPlusOptionsNo = array_merge($newPayPlusOptionsNo, $newStoreOnlyOptions);
    } else {
        $newPayPlusOptionsYes = array_merge($newPayPlusOptionsYes, $newStoreOnlyOptions);
    }

    $newInvoicOptionsYes  = ['dedicated_invoice_metabox'];
    $newInvoiceOptionsNo  = ['payplus_invoice_enable', 'display_only_invoice_docs'];

    // New installs: Invoice+ document links stay in the metabox only. Existing stores keep links in order notes.
    if (empty($invoiceOptions)) {
        $newInvoicOptionsYes[] = 'invoices_notes_no';
    } else {
        $newInvoiceOptionsNo[] = 'invoices_notes_no';
    }

    delete_option('wc_payplus_display_embedded_count');

    $removeOptions = ['enable'];

    foreach ($removeOptions as $option) {
        if (array_key_exists($option, $payPlusOptions)) {
            unset($payPlusOptions[$option]);
            $savePayPlus = true;
        }
    }
    foreach ($newInvoicOptionsYes as $option) {
        if (!array_key_exists($option, $invoiceOptions)) {
            $invoiceOptions[$option] = 'yes';
            $saveInvoice = true;
        }
    }
    foreach ($newInvoiceOptionsNo as $option) {
        if (!array_key_exists($option, $invoiceOptions)) {
            $invoiceOptions[$option] = 'no';
            $saveInvoice = true;
        }
    }
    ($saveInvoice ?? false) ? update_option('payplus_invoice_option', $invoiceOptions) : null;

    foreach ($newPayPlusOptionsYes as $option) {
        if (!array_key_exists($option, $payPlusOptions)) {
            $payPlusOptions[$option] = 'yes';
            $savePayPlus = true;
        }
    }
    foreach ($newPayPlusOptionsNo as $option) {
        if (!array_key_exists($option, $payPlusOptions)) {
            $payPlusOptions[$option] = 'no';
            $savePayPlus = true;
        }
    }
    // One-time migration: Enable enable_double_check_if_pruid_exists if unchecked (version 7.9.5)
    $migration_flag = 'payplus_migration_enable_double_check_796';
    if (!get_option($migration_flag)) {
        $current_value = isset($payPlusOptions['enable_double_check_if_pruid_exists']) ? $payPlusOptions['enable_double_check_if_pruid_exists'] : 'no';
        if ($current_value !== 'yes') {
            $payPlusOptions['enable_double_check_if_pruid_exists'] = 'yes';
            $savePayPlus = true;
        }
        // Mark migration as complete - this ensures it never runs again, even if code is left in place
        update_option($migration_flag, true);
    }

    ($savePayPlus ?? false) ? update_option('woocommerce_payplus-payment-gateway_settings', $payPlusOptions) : null;

    if (!array_key_exists('post-content', $payPlusErrorOptions)) {
        $payPlusErrorOptions['post-content'] = "The transaction failed, please contact the seller.";
        update_option('settings_payplus_page_error_option', $payPlusErrorOptions);
    }
}


/**
 * @return void
 */

function payplus_create_table_order()
{

    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $table_name = $wpdb->prefix . 'payplus_order';

    $sql = "CREATE TABLE " . $table_name . " (
                id  int(11) NOT NULL AUTO_INCREMENT,
                create_at timestamp  default CURRENT_TIMESTAMP,
                order_id BIGINT NOT NULL,
                parent_id int(11) DEFAULT  0,
                transaction_uid varchar(255) DEFAULT NULL,
                method_payment  varchar(255) DEFAULT NULL,
                page_request_uid  varchar(255) DEFAULT NULL,
                four_digits varchar(4) DEFAULT NULL,
                number_of_payments int(11) DEFAULT  0,
                brand_name varchar(255) DEFAULT NULL,
                approval_num varchar(255) DEFAULT NULL,
                alternative_method_name varchar(20) DEFAULT NULL,
                type_payment  varchar(255) DEFAULT NULL ,
                token_uid varchar(255) DEFAULT NULL,
                price   int(11) DEFAULT  0,
                refund   int(11) DEFAULT  0,
                payplus_response  LONGTEXT  DEFAULT NULL,
                related_transactions int(11) DEFAULT  0 ,
                delete_at  int(11) DEFAULT  0 ,
                status_code  varchar(255) DEFAULT NULL ,
                invoice_refund int(11) DEFAULT  0,
                first_payment  int(11) DEFAULT  0,
                subsequent_payments int(11) DEFAULT  0,
                transaction_type varchar(255) DEFAULT NULL ,
                notes  LONGTEXT DEFAULT NULL,
                account_number  varchar(255) DEFAULT NULL,
                branch_number  varchar(255) DEFAULT NULL,
                 bank_number  varchar(255) DEFAULT NULL,
                 check_number  varchar(255) DEFAULT NULL,
                 transaction_id  varchar(255) DEFAULT NULL,
                 payer_account  varchar(255) DEFAULT NULL,
                PRIMARY KEY  (id)
                ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
    if ($wpdb->last_error) {

        payplus_Add_log_payplus($wpdb->last_error);
    }
}

/**
 * @return void
 */
function payplus_create_table_change_status_order()
{

    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $table_name = $wpdb->prefix . 'payplus_order_status';

    $sql = "CREATE TABLE " . $table_name . " (
                id  BIGINT NOT NULL AUTO_INCREMENT,
                order_id BIGINT NOT NULL,
                create_at timestamp  default CURRENT_TIMESTAMP,
                update_at  datetime DEFAULT NULL,
                create_at_refURL_success datetime  DEFAULT NULL,
                create_at_refURL_callback datetime  DEFAULT NULL,
                status  varchar(255) DEFAULT NULL,
                PRIMARY KEY  (id)
                ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
    if ($wpdb->last_error) {
        payplus_Add_log_payplus($wpdb->last_error);
    }
}

/**
 * Check if a database table exists and cache the result.
 *
 * @param string $nameTable The table name to check.
 * @return bool True if the table exists, false otherwise.
 */
function payplus_check_table_exist_db($nameTable)
{
    global $wpdb;

    $cache_key = 'payplus_check_table_exist_' . $nameTable;

    // Use wp_cache_get() if persistent cache exists, otherwise use get_transient()
    $flag = wp_using_ext_object_cache() ? wp_cache_get($cache_key, 'payplus') : get_transient($cache_key);

    // If cache is missing, run the query
    if ($flag === false || $flag === null) {
        $result = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($nameTable)));
        $flag = ($result == $nameTable);

        // Store the result using the appropriate caching method
        if (wp_using_ext_object_cache()) {
            wp_cache_set($cache_key, $flag, 'payplus');
        } else {
            set_transient($cache_key, $flag, HOUR_IN_SECONDS);
        }
    }

    return $flag;
}

/**
 * @return void
 */
function payplus_create_table_process()
{
    global $wpdb;
    $tblname = 'payplus_payment_process';
    $payplus_table = $wpdb->prefix . $tblname;
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE $payplus_table (
                  id int(11) NOT NULL AUTO_INCREMENT,
                  order_id BIGINT NOT NULL,
                  create_at timestamp  default CURRENT_TIMESTAMP,
                  function_begin  varchar(255)  DEFAULT NULL ,
                  status_code  varchar(255)  DEFAULT NULL ,
                  count_process int(11) NOT NULL,
                  function_end varchar(255)  DEFAULT NULL ,
                  PRIMARY KEY (id)
                ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
    if ($wpdb->last_error) {
        payplus_Add_log_payplus($wpdb->last_error);
    }
}
/**
 * @return bool|void
 */
function payplus_add_file_ApplePay()
{
    global $wp_filesystem;

    // Initialize the WordPress filesystem
    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    // Setup the filesystem if it's not already initialized
    if (!WP_Filesystem()) {
        return false;
    }

    $sourceFile = PAYPLUS_SRC_FILE_APPLE . '/' . PAYPLUS_APPLE_FILE;
    $destinationFile = PAYPLUS_DEST_FILE_APPLE . '/' . PAYPLUS_APPLE_FILE;

    // Check if destination file exists
    if (file_exists($destinationFile)) {
        return true; // File already exists, nothing to do
    }

    // Ensure source file exists
    if (!file_exists($sourceFile)) {
        return false; // Source file does not exist
    }

    // Ensure destination directory exists
    WP_Filesystem();
    global $wp_filesystem;

    if (!$wp_filesystem->is_dir(PAYPLUS_DEST_FILE_APPLE)) {
        if (!$wp_filesystem->mkdir(PAYPLUS_DEST_FILE_APPLE, 0777)) {
            return false; // Failed to create destination directory
        }
    }

    // Copy the file using WordPress filesystem API
    if ($wp_filesystem->copy($sourceFile, $destinationFile, true)) {
        return true; // File copied successfully
    } else {
        return false; // Failed to copy the file
    }
}


function payplus_Add_log_payplus($last_error)
{
    $beforeMsg = 'Plugin Version: ' . PAYPLUS_VERSION;
    $logger = wc_get_logger();
    $logger->add('error-db-payplus', $beforeMsg . "\n" . $last_error . "\n" . str_repeat("=", 232));
}

if (!payplus_is_pos_only_mode()) {
    add_filter('woocommerce_price_trim_zeros', '__return_true');
    add_filter('woocommerce_admin_billing_fields', 'payplus_order_admin_custom_fields');
    add_filter('woocommerce_billing_fields', 'payplus_add_custom_checkout_fields', 10, 1);
    add_action('woocommerce_after_checkout_validation', 'payplus_validate_customer_other_id', 10, 2);
}

/**
 * Israeli ID / company number (ח.פ.) as PayPlus accepts it for vat_number: 9 digits with a valid check digit.
 *
 * @param string $value Customer input.
 * @return string|false The 9-digit number, or false when it is not a valid ID.
 */
function payplus_normalize_israeli_id($value)
{
    $digits = preg_replace('/[\s\-.\/]/', '', (string) $value);
    if ($digits === '' || !ctype_digit($digits)) {
        return false;
    }
    if (strlen($digits) > 9) {
        $digits = ltrim($digits, '0');
        if (strlen($digits) > 9) {
            return false;
        }
    }
    $digits = str_pad($digits, 9, '0', STR_PAD_LEFT);
    if ($digits === '000000000') {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $n = (int) $digits[$i] * (($i % 2) + 1);
        $sum += $n > 9 ? $n - 9 : $n;
    }
    return $sum % 10 === 0 ? $digits : false;
}

function payplus_customer_other_id_error_message()
{
    return __('The ID / company number for the invoice is not valid.', 'payplus-payment-gateway');
}

function payplus_validate_customer_other_id($data, $errors)
{
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce before this hook
    $value = isset($_POST['billing_customer_other_id']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_customer_other_id']))) : '';
    if ($value !== '' && payplus_normalize_israeli_id($value) === false) {
        $errors->add('billing_customer_other_id_invalid', payplus_customer_other_id_error_message(), array('id' => 'billing_customer_other_id'));
    }
}

function payplus_add_custom_checkout_fields($fields)
{
    $payplus_settings = get_option('woocommerce_payplus-payment-gateway_settings');
    $enable_customer_invoice_name   = isset($payplus_settings['enable_customer_invoice_name']) && $payplus_settings['enable_customer_invoice_name'] === 'yes';
    $customer_invoice_name_required = $enable_customer_invoice_name && isset($payplus_settings['customer_invoice_name_required']) && $payplus_settings['customer_invoice_name_required'] === 'yes';
    $customer_invoice_name_label    = $enable_customer_invoice_name && !empty($payplus_settings['customer_invoice_name_label']) ? trim($payplus_settings['customer_invoice_name_label']) : '';
    $enable_customer_other_id = isset($payplus_settings['enable_customer_other_id']) && $payplus_settings['enable_customer_other_id'] === 'yes';

    // Get current language
    $current_locale = get_locale();
    $is_hebrew = (strpos($current_locale, 'he') === 0 || strpos($current_locale, 'iw') === 0);

    if ($enable_customer_invoice_name) {
        if ($customer_invoice_name_label !== '') {
            // Admin-defined label overrides language-based defaults.
            $label       = $customer_invoice_name_label;
            $placeholder = $customer_invoice_name_label;
        } elseif ($customer_invoice_name_required) {
            $label       = $is_hebrew ? __('שם על החשבונית', 'payplus-payment-gateway') : __('Name on invoice', 'payplus-payment-gateway');
            $placeholder = $is_hebrew ? __('שם לחשבונית', 'payplus-payment-gateway') : __('Name for invoice', 'payplus-payment-gateway');
        } else {
            $label       = $is_hebrew ? __('שם על החשבונית', 'payplus-payment-gateway') : __('Name on invoice', 'payplus-payment-gateway');
            $placeholder = $is_hebrew ? __('שם לחשבונית (אופציונלי)', 'payplus-payment-gateway') : __('Name for invoice (optional)', 'payplus-payment-gateway');
        }
        $fields['billing_customer_invoice_name'] = array(
            'label'       => $label,
            'placeholder' => $placeholder,
            'required'    => $customer_invoice_name_required,
            'class'       => array('form-row-wide'),
            'clear'       => true,
            'priority'    => 35,
        );
    }
    
    if ($enable_customer_other_id) {
        // Add other ID field for invoice
        $fields['billing_customer_other_id'] = array(
            'label' => $is_hebrew ? __('מספר זהות אחר לחשבונית', 'payplus-payment-gateway') : __('Other ID for invoice', 'payplus-payment-gateway'),
            'placeholder' => $is_hebrew ? __('מספר זהות/ח.פ אחר (אופציונלי)', 'payplus-payment-gateway') : __('Alternative ID/VAT (optional)', 'payplus-payment-gateway'),
            'required' => false,
            'class' => array('form-row-wide'),
            'clear' => true,
            'priority' => 36,
            'custom_attributes' => array('inputmode' => 'numeric', 'maxlength' => '12'),
        );
    }
    
    return $fields;
}

function payplus_order_admin_custom_fields($fields)
{
    global $theorder;

    if ($theorder) {
        $sorted_fields = [];
        foreach ($fields as $key => $values) {
            if ($key === 'company') {
                $sorted_fields[$key] = $values;
                $sorted_fields['vat_number'] = array(
                    'label' => __('ID \ VAT Number', 'payplus-payment-gateway'),
                    'value' => WC_PayPlus_Meta_Data::get_meta($theorder->get_id(), '_billing_vat_number'),
                    'show' => true,
                    'wrapper_class' => 'form-field-wide',
                    'position ' => 1,
                    'style' => '',
                );
                // Add customer invoice name field
                $customer_invoice_name = WC_PayPlus_Meta_Data::get_meta($theorder->get_id(), '_billing_customer_invoice_name');
                if (!empty($customer_invoice_name)) {
                    $sorted_fields['customer_invoice_name'] = array(
                        'label' => __('Name on Invoice', 'payplus-payment-gateway'),
                        'value' => $customer_invoice_name,
                        'show' => true,
                        'wrapper_class' => 'form-field-wide',
                        'position ' => 2,
                        'style' => '',
                    );
                }
                // Add customer other ID field
                $customer_other_id = WC_PayPlus_Meta_Data::get_meta($theorder->get_id(), '_billing_customer_other_id');
                if (!empty($customer_other_id)) {
                    $sorted_fields['customer_other_id'] = array(
                        'label' => __('Other ID for Invoice', 'payplus-payment-gateway'),
                        'value' => $customer_other_id,
                        'show' => true,
                        'wrapper_class' => 'form-field-wide',
                        'position ' => 3,
                        'style' => '',
                    );
                }
            } else {
                $sorted_fields[$key] = $values;
            }
        }
        return $sorted_fields;
    }
    return $fields;
}

if (!payplus_is_pos_only_mode()) {
    add_action('woocommerce_after_checkout_billing', 'payplus_add_vat_number_nonce_field');
}
function payplus_add_vat_number_nonce_field()
{
    wp_nonce_field('vat_number_nonce_action', 'vat_number_nonce');
}

if (!payplus_is_pos_only_mode()) {
    add_action('woocommerce_checkout_update_order_meta', 'payplus_save_customer_invoice_name', 10, 1);
}
function payplus_save_customer_invoice_name($order_id)
{
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    
    // Check if this is classic checkout (has POST data) or blocks checkout (no POST data)
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before this hook
    $is_classic_checkout = isset($_POST['billing_customer_invoice_name']) || isset($_POST['billing_customer_other_id']);
    
    if ($is_classic_checkout) {
        // CLASSIC CHECKOUT: Save from POST data
        
        // Save invoice name from regular checkout field
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before this hook
        if (isset($_POST['billing_customer_invoice_name'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before this hook
            $customer_invoice_name = sanitize_text_field(wp_unslash($_POST['billing_customer_invoice_name']));
            if (!empty($customer_invoice_name)) {
                WC_PayPlus_Meta_Data::update_meta($order, ['_billing_customer_invoice_name' => $customer_invoice_name]);
            } else {
                // If field is empty, delete the meta to ensure fallback to regular name
                WC_PayPlus_Meta_Data::delete_meta($order, '_billing_customer_invoice_name');
            }
        }
        
        // Save other ID from regular checkout field
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before this hook
        if (isset($_POST['billing_customer_other_id'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before this hook
            $customer_other_id = trim(sanitize_text_field(wp_unslash($_POST['billing_customer_other_id'])));
            if (!empty($customer_other_id)) {
                WC_PayPlus_Meta_Data::update_meta($order, ['_billing_customer_other_id' => payplus_normalize_israeli_id($customer_other_id) ?: $customer_other_id]);
            } else {
                // If field is empty, delete the meta to ensure fallback to regular ID
                WC_PayPlus_Meta_Data::delete_meta($order, '_billing_customer_other_id');
            }
        }
    } else {
        // BLOCKS CHECKOUT: Save from blocks checkout fields
        
        // Save invoice name from blocks checkout field
        $blocks_field_value = $order->get_meta('_wc_other/payplus/customer-invoice-name', true);
        if (!empty($blocks_field_value)) {
            WC_PayPlus_Meta_Data::update_meta($order, ['_billing_customer_invoice_name' => sanitize_text_field($blocks_field_value)]);
        } else {
            // If field is empty, delete the meta to ensure fallback to regular name
            WC_PayPlus_Meta_Data::delete_meta($order, '_billing_customer_invoice_name');
        }
        
        // Save other ID from blocks checkout field
        $blocks_other_id_value = $order->get_meta('_wc_other/payplus/customer-other-id', true);
        if (!empty($blocks_other_id_value)) {
            $blocks_other_id_value = sanitize_text_field($blocks_other_id_value);
            WC_PayPlus_Meta_Data::update_meta($order, ['_billing_customer_other_id' => payplus_normalize_israeli_id($blocks_other_id_value) ?: $blocks_other_id_value]);
        } else {
            // If field is empty, delete the meta to ensure fallback to regular ID
            WC_PayPlus_Meta_Data::delete_meta($order, '_billing_customer_other_id');
        }
    }
}

// Hook to save blocks checkout field values to our unified meta keys
if (!payplus_is_pos_only_mode()) {
    add_action('woocommerce_set_additional_field_value', 'payplus_sync_blocks_checkout_fields', 10, 4);
}
function payplus_sync_blocks_checkout_fields($key, $value, $group, $wc_object)
{
    // Check if this is our customer invoice name field
    if ($key === 'payplus/customer-invoice-name') {
        // If it's an order object, save to our unified meta key
        if (is_a($wc_object, 'WC_Order')) {
            if (!empty($value)) {
                // Use the PayPlus meta data handler to ensure compatibility with both HPOS and classic
                WC_PayPlus_Meta_Data::update_meta($wc_object, ['_billing_customer_invoice_name' => sanitize_text_field($value)]);
            } else {
                // If field is empty, delete the meta to ensure fallback to regular name
                WC_PayPlus_Meta_Data::delete_meta($wc_object, '_billing_customer_invoice_name');
            }
        }
    }
    
    // Check if this is our customer other ID field
    if ($key === 'payplus/customer-other-id') {
        // If it's an order object, save to our unified meta key
        if (is_a($wc_object, 'WC_Order')) {
            if (!empty($value)) {
                $value = sanitize_text_field($value);
                // Use the PayPlus meta data handler to ensure compatibility with both HPOS and classic
                WC_PayPlus_Meta_Data::update_meta($wc_object, ['_billing_customer_other_id' => payplus_normalize_israeli_id($value) ?: $value]);
            } else {
                // If field is empty, delete the meta to ensure fallback to regular ID
                WC_PayPlus_Meta_Data::delete_meta($wc_object, '_billing_customer_other_id');
            }
        }
    }
}

if (!payplus_is_pos_only_mode()) {
    add_action('woocommerce_process_shop_order_meta', 'payplus_checkout_field_update_order_meta', 10,);
}
function payplus_checkout_field_update_order_meta($order_id)
{
    if (!isset($_POST['vat_number_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vat_number_nonce'])), 'vat_number_nonce_action')) {
        return;
    }

    if (isset($_POST['_billing_vat_number'])) {
        $order = wc_get_order($order_id);
        if ($order) {
            WC_PayPlus_Meta_Data::update_meta($order, ['_billing_vat_number' => sanitize_text_field(wp_unslash($_POST['_billing_vat_number']))]);
        }
    }
}

function payplus_cron_deactivate()
{
    $timestamp = wp_next_scheduled('payplus_hourly_cron_job');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'payplus_hourly_cron_job');
    }

    // Also clean up the new twice hourly cron job
    $timestamp_twice_hourly = wp_next_scheduled('payplus_twice_hourly_cron_job');
    if ($timestamp_twice_hourly) {
        wp_unschedule_event($timestamp_twice_hourly, 'payplus_twice_hourly_cron_job');
    }

    wp_clear_scheduled_hook('payplus_security_daily_scan');

    // Clean up the invoice runner cron job
    $timestamp_invoice_runner = wp_next_scheduled('payplus_invoice_runner_cron_job');
    if ($timestamp_invoice_runner) {
        wp_unschedule_event($timestamp_invoice_runner, 'payplus_invoice_runner_cron_job');
    }
}
