<?php
defined('ABSPATH') || exit; // Exit if accessed directly
define("COUNT_PAY_PLUS", 3);
define('CLUB_CARD', array('multipass', 'valuecard', 'tav-zahav', 'finitione'));
define('CREDIT_CARD', 'credit-card');
define('PAYPLUS_PAYMENT_URL_PRODUCTION', 'https://restapi.payplus.co.il/api/v1.0/');
define('PAYPLUS_PAYMENT_URL_DEV', 'https://restapidev.payplus.co.il/api/v1.0/');
// Product Syncer (PayPlus App Integration) gateway: {url}/v1/payplus-api/...
define('PAYPLUS_INTEGRATION_URL_PRODUCTION', 'https://integration.payplus.co.il/app');
define('PAYPLUS_INTEGRATION_URL_DEV', 'https://integration.payplus-dev.co/app');
// Merchant login / token refresh ({url}/login, {url}/refresh).
define('PAYPLUS_INTEGRATION_IDENTITY_URL_PRODUCTION', 'https://integration.payplus.co.il/auth');
define('PAYPLUS_INTEGRATION_IDENTITY_URL_DEV', 'https://integration.payplus-dev.co/auth');
define('PAYPLUS_GOOGLE_PAY_IFRAME_ONECLICK_PRODUCTION', 'https://payments.payplus.co.il/occ/google-pay');
define('PAYPLUS_GOOGLE_PAY_IFRAME_ONECLICK_DEV', 'https://paymentsdev.payplus.co.il/occ/google-pay');
define('ROUNDING_DECIMALS', 2);
define("EMPTY_STRING_PAYPLUS", "");
define('PAYPLUS_WC_VERSION', WC_VERSION);
define('PAYPLUS_SRC_FILE_APPLE', PAYPLUS_PLUGIN_DIR);
define('PAYPLUS_DEST_FILE_APPLE', ABSPATH . ".well-known");
define('PAYPLUS_APPLE_FILE', 'apple-developer-merchantid-domain-association');
define('PAYPLUS_LOG_INFO_LEVEL', 'info');

class WC_PayPlus_Gateway extends WC_Payment_Gateway_CC
{

    private static $page_protect_registered = false;
    private static $subscription_pm_hooks_registered = false;

    public $id = 'payplus-payment-gateway';
    public $add_product_field_transaction_type;
    public $disable_menu_side;
    public $disable_menu_header;
    public $invoice_api;
    public $check_amount_authorization;
    public $api_test_mode;
    public $block_ip_transactions;
    public $block_ip_transactions_hour;
    public $is_Local_pickup;
    public $single_quantity_per_line;
    public $prevent_double_coupon_discount;
    public $rounding_decimals;
    public $hide_icon;
    public $api_key;
    public $transaction_type;
    public $secret_key;
    public $device_uid;
    public $payment_page_id;
    public $disable_woocommerce_scheduler;
    public $initial_invoice;
    public $paying_vat;
    public $paying_vat_all_order;
    public $change_vat_in_eilat;
    public $keywords_eilat;
    public $is_local_pickup;
    public $eilat_local_pickup_with_vat;
    public $paying_vat_iso_code;
    public $foreign_invoices_lang;
    public $exist_company;
    public $display_mode;
    public $iframe_height;
    public $send_products;
    public $import_applepay_script;
    public $use_ipn;
    public $send_variations;
    public $create_pp_token;
    public $send_add_data;
    public $hide_identification_id;
    public $hide_payments_field;
    public $default_charge_method;
    public $hide_other_charge_methods;
    public $send_payment_page_language;
    public $vat_number_field;
    public $sendEmailApproval;
    public $sendEmailFailure;
    public $recurring_order_set_to_paid;
    public $balance_name;
    public $successful_order_status;
    public $failure_order_status;
    public $prevent_failed_on_ipn_error;
    public $callback_addr;
    public $allowSendCallBack;
    public $logging;
    public $fire_completed;
    public $preventDuplicatePaymentComplete;
    public $preventDuplicateSideEffects;
    public $skipRepeatedPaymentChecks;
    public $invoice_lang;
    public $response_url;
    public $payplus_generate_key_dashboard;
    public $response_error_url;
    public $add_payment_res_url;
    public $api_url;
    public $payment_url;
    public $devicePaymentUrl;
    public $ipn_url;
    public $invoice_search;
    public $refund_url;
    public $clearing_companies_url;
    public $issuers_companies_url;
    public $brands_list_url;
    public $enable_design_checkout;
    public $payplus_iframe_google_pay_oneclick;
    public $shipping_woo;
    public $global_shipping;
    public $global_shipping_tax;
    public $global_shipping_tax_rate;
    public $token_apple_pay;
    public $google_apple_pay_page_uid;
    public $enable_google_pay;
    public $enable_apple_pay;
    public $enable_product;
    public $enable_create_user;
    public $hide_custom_fields_buttons;
    public $saveOrderNote;
    public $currentApiKey;
    public $currentSecret;
    public $applePaySettings;
    public $allSettings;
    private $_wpnonce;
    private $current_time;
    public $hostedFieldsOptions;
    public $isHostedEnabled;
    public $enableDevMode;
    public $enableDoubleCheckIfPruidExists;
    public $updateStatusesIpn;
    public $pwGiftCardData; // Store gift card data
    public $useLegacyPayload;
    public $isPosOverrideGateways;
    public $posOverrideGateways;
    public $pw_gift_card_auto_cancel_unpaid_order;
    public $delete_page_request_uid_on_cancel;
    private static $_order_status_hook_registered = false;

    /**
     *
     */
    public function __construct()
    {

        /******  VARIBLES START ******/
        $payplus_invoice_api_key = null;
        $payplus_invoice_secret_key = null;
        $this->has_fields = false;
        $this->method_title = __('PayPlus', 'payplus-payment-gateway');
        $this->method_description = __('PayPlus Credit Card Secure Payment', 'payplus-payment-gateway');
        $this->supports = [
            'products',
            'subscriptions',
            'subscription_cancellation',
            'subscription_suspension',
            'subscription_reactivation',
            'subscription_amount_changes',
            'subscription_date_changes',
            'subscription_payment_method_change',
            'subscription_payment_method_change_customer',
            'subscription_payment_method_change_admin',
            'multiple_subscriptions',
            'refunds',
            'pre-orders',
            'tokenization',
        ];
        $this->add_product_field_transaction_type =
            $this->get_option('add_product_field_transaction_type') == "yes" ? true : false;
        // menu
        $this->disable_menu_header = $this->get_option('disable_menu_header') == 'yes' ? false : true;
        $this->disable_menu_side = $this->get_option('disable_menu_side') == 'yes' ? false : true;
        $this->check_amount_authorization = $this->get_option('check_amount_authorization') == 'yes' ? false : true;
        $this->_wpnonce = wp_create_nonce('PayPlusGateWayNonce');
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->api_test_mode = $this->get_option('api_test_mode') === 'yes' ? true : false;
        $this->block_ip_transactions = $this->get_option('block_ip_transactions') == 'yes' ? true : false;
        $this->is_Local_pickup = $this->get_option('is_Local_pickup') == 'yes' ? true : false;
        $this->block_ip_transactions_hour = $this->get_option('block_ip_transactions_hour');
        $this->api_key = $this->api_test_mode ? $this->get_option('dev_api_key') ?? null : $this->get_option('api_key');
        $this->secret_key = $this->api_test_mode ? $this->get_option('dev_secret_key') ?? null : $this->get_option('secret_key');
        $this->isPosOverrideGateways = $this->get_option('pos_override') == 'yes' ? true : false;
        $this->posOverrideGateways = $this->get_option('pos_override_gateways');
        $this->device_uid = $this->api_test_mode ? $this->get_option('dev_device_uid') ?? null : $this->get_option('device_uid');
        $this->device_uid = $this->getPayPlusDeviceId($this->device_uid);
        $this->payment_page_id = $this->api_test_mode ? $this->get_option('dev_payment_page_id') ?? null : $this->get_option('payment_page_id');
        $this->current_time = wp_date('Y-m-d H:i:s', current_time('timestamp'), new DateTimeZone('Asia/Jerusalem'));
        $this->rounding_decimals = ROUNDING_DECIMALS;
        $this->hide_custom_fields_buttons = $this->get_option('hide_custom_fields_buttons') == 'yes' ? true : false;
        $this->hostedFieldsOptions = get_option('woocommerce_payplus-payment-gateway-hostedfields_settings');
        $this->isHostedEnabled = boolval(isset($this->hostedFieldsOptions['enabled']) && $this->hostedFieldsOptions['enabled'] === "yes");
        $this->enableDoubleCheckIfPruidExists = $this->get_option('enable_double_check_if_pruid_exists') == 'yes' ? true : false;
        $this->useLegacyPayload = $this->get_option('use_legacy_payload') == 'yes' ? true : false;
        $this->updateStatusesIpn = $this->get_option('update_statuses_in_ipn') === 'yes' ? true : false;
        $this->pw_gift_card_auto_cancel_unpaid_order = $this->get_option('pw_gift_card_auto_cancel_unpaid_order') == 'yes' ? true : false;
        $this->delete_page_request_uid_on_cancel = $this->get_option('delete_page_request_uid_on_cancel') == 'yes' ? true : false;

        if (wc_get_price_decimals() < ROUNDING_DECIMALS) {
            $this->rounding_decimals = wc_get_price_decimals();
        }
        $this->single_quantity_per_line = $this->get_option('single_quantity_per_line');

        // - PayPlus Payment Options
        $this->enableDevMode = $this->get_option('enable_dev_mode') == 'yes' ? true : false;
        $this->hide_icon = $this->get_option('hide_icon');
        $this->transaction_type = $this->get_option('transaction_type');
        $this->disable_woocommerce_scheduler = $this->get_option('disable_woocommerce_scheduler');
        $this->initial_invoice = $this->get_option('initial_invoice');
        $this->paying_vat = $this->get_option('paying_vat');
        $this->paying_vat_all_order = $this->get_option('paying_vat_all_order');

        $this->change_vat_in_eilat = ($this->get_option('change_vat_in_eilat') == "yes") ? true : false;
        $this->keywords_eilat = explode(",", $this->get_option('keywords_eilat'));
        $this->is_local_pickup = ($this->get_option('is_local_pickup') == "yes");
        $this->eilat_local_pickup_with_vat = ($this->get_option('eilat_local_pickup_with_vat') == "yes");

        $this->paying_vat_iso_code = $this->get_option('paying_vat_iso_code');
        $this->foreign_invoices_lang = $this->get_option('foreign_invoices_lang');
        $this->send_products = $this->get_option('send_products') == 'yes' ? true : false;
        $this->prevent_double_coupon_discount = ($this->get_option('prevent_double_coupon_discount') === 'yes');
        $this->exist_company = $this->get_option('exist_company') == 'yes' ? true : false;
        // - PayPlus Settings Options
        $this->use_ipn = true;
        $this->send_variations = $this->get_option('send_variations') == 'yes' ? true : false;

        $this->create_pp_token = $this->get_option('create_pp_token') == 'yes' ? true : false;
        $this->send_add_data = $this->get_option('send_add_data') == 'yes' ? true : false;
        $this->hide_identification_id = $this->get_option('hide_identification_id');
        $this->vat_number_field = $this->get_option('vat_number_field');
        $this->hide_payments_field = $this->get_option('hide_payments_field');
        $this->default_charge_method = $this->get_option('default_charge_method');
        $this->hide_other_charge_methods = $this->get_option('hide_other_charge_methods');
        $this->send_payment_page_language = $this->get_option('send_payment_page_language') === 'yes';
        $this->sendEmailApproval = $this->get_option('sendEmailApproval');
        $this->sendEmailFailure = $this->get_option('sendEmailFailure');
        $this->recurring_order_set_to_paid = $this->get_option('recurring_order_set_to_paid');
        $this->paying_vat = $this->get_option('paying_vat');
        $this->balance_name = $this->get_option('balance_name') == 'yes' ? true : false;
        $this->saveOrderNote = isset($this->settings['payplus_data_save_order_note']) ? boolval($this->settings['payplus_data_save_order_note'] === 'yes') : null;
        $this->successful_order_status = $this->get_option('successful_order_status');
        $this->failure_order_status = $this->get_option('failure_order_status');
        $this->prevent_failed_on_ipn_error = $this->get_option('prevent_failed_on_ipn_error') === 'yes';
        $this->callback_addr = $this->get_option('callback_addr');
        $this->allowSendCallBack = isset($this->callback_addr) && (strpos($this->callback_addr, 'https://') === 0 || strpos($this->callback_addr, 'http://') === 0) ? true : false;

        $this->logging = wc_get_logger();
        $this->fire_completed = $this->get_option('fire_completed') == 'yes' ? true : false;
        $this->preventDuplicatePaymentComplete = $this->get_option('prevent_duplicate_payment_complete') === 'yes';
        $this->preventDuplicateSideEffects = $this->get_option('prevent_duplicate_side_effects', 'yes') === 'yes';
        $this->skipRepeatedPaymentChecks = $this->get_option('skip_repeated_payment_checks', 'yes') === 'yes';
        $this->invoice_lang = $this->get_option('invoice_lang') == 'en' ? 'en' : '';

        //wc-api=payplus_gateway added to the response url will initiate the woocommerce_api_payplus_gateway action - which will start the ipn_response
        $this->response_url = add_query_arg('wc-api', 'payplus_gateway', home_url('/'));
        $this->enable_design_checkout = ($this->get_option('enable_design_checkout') == "yes") ? true : false;

        $this->display_mode = $this->get_option('display_mode');
        $this->iframe_height = $this->get_option('iframe_height');
        $this->allSettings = get_option('woocommerce_payplus-payment-gateway_settings');
        $this->applePaySettings = get_option('woocommerce_payplus-payment-gateway-applepay_settings');
        $this->import_applepay_script = boolval(boolval(isset($this->allSettings['enable_apple_pay']) && $this->allSettings['enable_apple_pay'] === 'yes') || boolval(isset($this->applePaySettings['enabled']) && $this->applePaySettings['enabled'] === "yes"));

        $payPlusErrorPage = get_option('error_page_payplus');
        $payplusLinkError = isset($payPlusErrorPage) ? get_permalink($payPlusErrorPage) : site_url() . "/error-payment-payplus/";

        $this->payplus_generate_key_dashboard = $this->payplus_generate_key_dashboard();
        $this->response_error_url = $payplusLinkError;
        //wc-api=payplus_gateway added to the response url will initiate the woocommerce_api_payplus_add_payment action - which will start the add_payment_ipn_response
        $this->add_payment_res_url = add_query_arg('wc-api', 'payplus_add_payment', home_url('/'));

        $this->api_url = ($this->api_test_mode) ? PAYPLUS_PAYMENT_URL_DEV : PAYPLUS_PAYMENT_URL_PRODUCTION;
        $this->payment_url = $this->api_url . 'PaymentPages/generateLink';
        $this->devicePaymentUrl = $this->api_url . 'Device/TransactionByDevice';
        $this->ipn_url = $this->api_url . 'PaymentPages/ipn';
        $this->invoice_search = $this->api_url . 'books/docs/list';
        $this->refund_url = $this->api_url . 'Transactions/RefundByTransactionUID';
        $this->clearing_companies_url = $this->api_url . 'ClearingCompanies';
        $this->issuers_companies_url = $this->api_url . 'issuerscompanies';
        $this->brands_list_url = $this->api_url . 'BrandsList';

        if ($this->hide_icon == "no") {
            $this->icon = PAYPLUS_PLUGIN_URL . 'assets/images/PayPlusLogo.svg';
        }
        $this->payplus_iframe_google_pay_oneclick = ($this->api_test_mode) ? PAYPLUS_GOOGLE_PAY_IFRAME_ONECLICK_DEV : PAYPLUS_GOOGLE_PAY_IFRAME_ONECLICK_PRODUCTION;

        $this->shipping_woo = ($this->get_option('shipping_woo') === "yes") ? true : false;
        $this->global_shipping = $this->get_option('global_shipping');
        $this->global_shipping_tax = $this->get_option('global_shipping_tax');
        $this->global_shipping_tax_rate = $this->get_option('global_shipping_tax_rate');
        $this->token_apple_pay = $this->get_option('apple_pay_identifier');
        $this->google_apple_pay_page_uid = $this->get_option('google_apple_pay_page_uid');
        $this->enable_google_pay = self::is_google_pay_express_enabled($this->settings);
        $this->enable_apple_pay = $this->get_option('enable_apple_pay') == 'yes' ? true : false;
        $this->enable_product = $this->get_option('enable_product') == 'yes' ? true : false;
        $this->enable_create_user = $this->get_option('enable_create_user') == 'yes' ? true : false;
        /****** VARIBLES END ******/

        $this->init_form_fields();
        $this->init_settings();
        $this->update_option('logging', 'yes');
        $this->update_option('exceptpayplus', '6279071307118');

        /****** ACTION START ******/

        add_action('admin_enqueue_scripts', [$this, 'load_admin_assets']);
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('admin_notices', [$this, 'payplus_display_admin_notice']);

        add_action('woocommerce_receipt_' . $this->id, [$this, 'receipt_page']);
        add_action('woocommerce_api_payplus_add_payment', [$this, 'add_payment_ipn_response']);
        add_action('woocommerce_customer_save_address', [$this, 'show_update_card_notice'], 10, 2);
        add_action('woocommerce_api_update_payplus_payment_method', [$this, 'updatePaymentMethodHook']);

        // Hook the custom function to the scheduled event
        add_action('payplus_after_process_payment_event', array($this, 'payplus_after_process_payment_function'));
        add_action('woocommerce_checkout_order_processed', [$this, 'pwGiftCardsOnNoPayment'], 10, 3);
        add_action('woocommerce_payment_complete', [__CLASS__, 'payplusMarkPaymentCompleteSent'], 1);
        $this->isPosOverrideGateways ? add_action('woocommerce_order_status_changed', [$this, 'payplusCheckPaymentGatewayId'], 10, 1) : null;

        /****** ACTION END ******/

        /****** FILTER START ******/

        if (is_admin() && !self::$page_protect_registered) {
            self::$page_protect_registered = true;
            add_filter('user_has_cap', [$this, 'payplus_disbale_page_delete'], 10, 3);
            add_filter('page_row_actions', [$this, 'payplus_remove_row_actions_post'], 10, 1);
        }

        /****** FILTER END ******/

        // Subscription Handler
        if (class_exists('WC_Subscriptions_Order') && $this->disable_woocommerce_scheduler !== 'yes') {
            add_action('woocommerce_scheduled_subscription_payment_' . $this->id, array($this, 'scheduled_subscription_payment'), 10, 2);
        }

        // Change payment method (WooCommerce Subscriptions): main gateway only, registered once.
        if ($this->id === 'payplus-payment-gateway' && class_exists('WC_Subscriptions_Order') && !self::$subscription_pm_hooks_registered) {
            self::$subscription_pm_hooks_registered = true;
            add_action('woocommerce_api_payplus_subscription_pm', [$this, 'subscription_payment_method_response']);
            add_filter('woocommerce_subscription_payment_meta', [$this, 'subscription_payment_meta'], 10, 2);
            add_action('woocommerce_subscription_validate_payment_meta_' . $this->id, [$this, 'validate_subscription_payment_meta'], 10, 2);
        }

        // Hook to handle order status changes — register only once across all gateway instances
        if (empty(self::$_order_status_hook_registered)) {
            self::$_order_status_hook_registered = true;
            add_action('woocommerce_order_status_changed', array($this, 'handle_order_status_change'), 10, 4);
        }

        $this->invoice_api = new PayplusInvoice();
        $payplus_invoice_option = get_option('payplus_invoice_option');
        if ($payplus_invoice_option) {
            $payplus_invoice_api_key = $payplus_invoice_option['payplus_invoice_api_key'] ?? null;
            $payplus_invoice_secret_key = $payplus_invoice_option['payplus_invoice_secret_key'] ?? null;
        }
        if (($this->api_key && $payplus_invoice_api_key !== $this->api_key)
            || ($this->secret_key && $payplus_invoice_secret_key !== $this->secret_key)
        ) {
            $payplus_invoice_option['payplus_invoice_api_key'] = $this->api_key;
            $payplus_invoice_option['payplus_invoice_secret_key'] = $this->secret_key;
            update_option('payplus_invoice_option', $payplus_invoice_option);
        }
    }

    public function getPayPlusDeviceId($deviceUid)
    {
        $cStoreId = get_current_user_id();
        if (strlen($deviceUid) > 0 && isset($cStoreId)) {
            $currentDevice = $deviceUid;  // Default to original value

            // Check if the value contains user_id:uid format (single or multiple)
            if (strpos($deviceUid, ':') !== false) {
                $devices = strpos($deviceUid, ',') !== false ? explode(',', $deviceUid) : array($deviceUid);

                foreach ($devices as $device) {
                    $device = trim($device);
                    $deviceParts = explode(':', $device);
                    if (count($deviceParts) >= 2) {
                        list($storeId, $deviceId) = $deviceParts;
                        if ($cStoreId == $storeId) {
                            $currentDevice = $deviceId;
                            break;
                        }
                    }
                }
            }

            $this->device_uid = $currentDevice;
        }
        return $this->device_uid;
    }

    public function payplusCheckPaymentGatewayId($order_id)
    {
        $order = wc_get_order($order_id);

        // Get the payment gateway ID
        $payment_gateway_id = $order->get_payment_method();
        $gatewaysToOverride = !empty($this->posOverrideGateways) ? explode(',', $this->posOverrideGateways) : [];
        // Check if the payment gateway ID matches your target ID
        if (is_array($gatewaysToOverride) && in_array($payment_gateway_id, $gatewaysToOverride)) {
            $WC_PayPlus_Admin_Payments = new WC_PayPlus_Admin_Payments();
            $_wpnonce = wp_create_nonce('ajax_payplus_generate_link_payment');
            $emvResponse = $WC_PayPlus_Admin_Payments->ajax_payplus_generate_link_payment($order_id, $_wpnonce);

            if ($emvResponse === "error" || $emvResponse === "חיבור לתוכנה נכשל") {
                $order->update_status('wc-pending', __('Payment pending.', 'payplus-payment-gateway'));
                $order->save();
                wp_die(esc_html($emvResponse));
            }
        }
    }

    public function cancel_pending_giftcard_orders_for_current_user($giftCardData = null)
    {

        $user_id = get_current_user_id();
        if (!$user_id) {
            return;
        }

        $args = array(
            'customer_id' => $user_id,
            'status'      => array('pending', 'failed'),
            'limit'       => -1,
            'orderby'     => 'date',
            'order'       => 'DESC',
            'return'      => 'ids',
        );

        $orders = wc_get_orders($args);

        foreach ($orders as $order_id) {
            $order = wc_get_order($order_id);

            // Check for gift cards in meta
            $pw_gift_cards = $order->get_meta('payplus_pw_gift_cards');
            $gift_cards = $order->get_meta('_ywgc_applied_gift_cards');
            $has_gift_card = false;

            // Check PayPlus gift cards
            if ($pw_gift_cards) {
                $pwGiftCardData = json_decode($giftCardData, true);
                $pw_gift_cards_data = json_decode($pw_gift_cards, true);
                if (!empty($pw_gift_cards_data['gift_cards'])) {
                    foreach ($pw_gift_cards_data['gift_cards'] as $key => $amount) {
                        if (isset($pwGiftCardData['gift_cards'][$key])) {
                            if (floatval($amount) > 0) {
                                $has_gift_card = true;
                                break;
                            }
                        }
                    }
                }
            }

            // Check YITH WooCommerce Gift Cards
            if (!$has_gift_card && is_array($gift_cards)) {
                foreach ($gift_cards as $amount) {
                    if (floatval($amount) > 0) {
                        $has_gift_card = true;
                        break;
                    }
                }
            }

            // If order has gift card(s) with amount and is not paid, cancel it
            if (
                $has_gift_card &&
                in_array($order->get_status(), ['pending', 'failed']) &&
                $order->get_total() > 0
            ) {
                $order->update_status('cancelled', __('Order cancelled automatically: pending or failed order with gift card not paid.', 'payplus-payment-gateway'));
                $order->save();
                $isCancelled = true;
            }
        }
        if (isset($isCancelled) && $isCancelled) {
            wc_add_notice(__('Since the last payment attempt was not completed, the gift card balance needed to be refreshed. Please try the payment process again now.', 'payplus-payment-gateway'), 'error');
            return false;
        }
    }

    public function pwGiftCardsOnNoPayment($order_id, $posted_data, $order)
    {
        // Check if the order total is 0
        if ($order->get_total() == 0) {
            $payplus_instance = WC_PayPlus::get_instance();
            $this->pwGiftCardData = $payplus_instance->pwGiftCardData;

            if (isset($this->pwGiftCardData) && $this->pwGiftCardData && is_array($this->pwGiftCardData['gift_cards']) && count($this->pwGiftCardData['gift_cards']) > 0) {
                WC_PayPlus_Meta_Data::update_meta($order, ['payplus_pw_gift_cards' => wp_json_encode($this->pwGiftCardData)]);
            }

            // Add custom meta data
            $order->update_meta_data('_custom_meta_key', 'Custom meta value for zero total orders');
            $order->save();
        }
    }

    /**
     * Determine if the payment gateway is available.
     */
    public function is_available()
    {
        // Ensure only the main gateway is available on the Add Payment Method page
        if (is_add_payment_method_page()) {
            add_action('wp_head', function () {
                if (is_add_payment_method_page()) {
                    echo '<style>
                        .woocommerce-PaymentBox {
                            display: none !important;
                        }
                    </style>';
                }
            });
            return $this->id === 'payplus-payment-gateway';
        }

        if (
            $this->id === 'payplus-payment-gateway'
            && isset($this->settings['hide_main_pp_checkout'])
            && $this->settings['hide_main_pp_checkout'] === 'yes'
            && !is_admin()
        ) {
            return false;
        }

        // Default availability check
        return parent::is_available();
    }

    /**
     * Dynamically set the title for the payment gateway.
     */
    public function get_title()
    {
        // Check if we're on the Add Payment Method page
        if (is_add_payment_method_page()) {
            return __('Credit Card', 'payplus-payment-gateway');
        }

        // Default title
        return $this->title;
    }


    /**
     * Override the payment method description for the Add Payment Method page.
     */
    public function get_description()
    {
        // Check if we're on the Add Payment Method page
        if (is_add_payment_method_page()) {
            return 'This is the description for the Add Payment Method page. Customize this text as needed.';
        }

        // Default description
        return parent::get_description();
    }



    public function process_admin_options()
    {
        // Call parent method to handle saving settings.
        $saved = parent::process_admin_options();


        // Check if settings were saved successfully
        if ($saved) {
            // Set a transient to display the notice on the next page load.
            set_transient('payplus_admin_notice', true, 30);
        }
        return $saved;
    }

    public function payplus_display_admin_notice()
    {
        // Only show the notice if the transient is set.
        if (get_transient('payplus_admin_notice')) {
            if (
                isset($_GET['page'], $_GET['tab'], $_GET['section']) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $_GET['page'] === 'wc-settings' && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $_GET['tab'] === 'checkout' && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $_GET['section'] === 'payplus-payment-gateway' // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            ) {
                if (!empty($this->callback_addr)) {
                    $alert = strpos($this->callback_addr, 'https://') === 0 || strpos($this->callback_addr, 'http://') === 0 ? true : false;

                    !$alert ? $message = __('Make sure that there is either - https:// or http:// or the callback will not be fired.', 'payplus-payment-gateway') : $message = false;

                    if ($message) { ?>
                        <div class="notice notice-error is-dismissible">
                            <p><?php echo esc_html($message); ?></p>
                        </div>
                <?php
                        delete_transient('payplus_admin_notice');
                    }
                }
            }

            // Display the notice.
            if (
                isset($_GET['page'], $_GET['tab'], $_GET['section']) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $_GET['page'] === 'wc-settings' && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $_GET['tab'] === 'checkout' && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $_GET['section'] === 'payplus-payment-gateway-hostedfields' // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            ) {
                ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('It is recommended to change the names and description of the main PayPlus gateway to reflect the current setup.', 'payplus-payment-gateway'); ?>
                    </p>
                </div>
        <?php
                // Delete the transient so the notice only shows once.
                delete_transient('payplus_admin_notice');
            }
        }
    }

    public function payPlusOrdersCheck($nonce, $forceInvoice, $forceAll, $allStatuses, $getInvoice, $reportOnly, $orders, $status, $howManyOrders)
    {
        if (!wp_verify_nonce($nonce, 'payPlusOrderChecker')) {
            wp_die('Sorry this page is not allowed! - payPlusOrdersCheck');
        }

        if (!current_user_can('edit_shop_orders')) {
            wp_die('Sorry this page is not allowed! - payPlusOrdersCheck user privileges.');
        }

        $domain = explode("//", home_url())[1];
        $query = isset($_SERVER['REQUEST_URI']) ? wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_QUERY) : "";
        $fileName = str_replace("=true", "", str_replace("page=runPayPlusOrdersChecker&", "", $query));
        $fileName = str_replace('&', '-', "$domain.$fileName");


        echo "<pre>";
        !$getInvoice ? $ipnMessage = "RUNNING IPN!" : $ipnMessage = "RUNNING Invoice+ call! - Check order notes and status for results!";
        $reportOnly && !$getInvoice ? $ipnMessage = "IPN - Report only mode!" : null;
        $outPut = [];
        if (count($orders)) {
            echo "\nThe following orders will be processed: <br>";
            echo "This will not cancel the scheduled cron event\n\n";
            ob_start(); // Start output buffering
            echo esc_html("Total orders: $howManyOrders\n");
            echo "Orders: ";
            echo esc_html(implode(",", $orders)) . "\n";
            $this->payplus_add_log_all('payplus-orders-verify-log', '~=> payPlusOrdersCheck <=~ process started: ' . wp_json_encode($orders), 'default');
            foreach ($orders as $order_id) {
                $order_id = trim($order_id);
                $outPut[$order_id]['force_all'] = $forceAll;
                $outPut[$order_id]['statuses'] = $status;
                $order = wc_get_order($order_id);
                if ($order && !empty($order->get_meta('payplus_j5_cancelled'))) {
                    echo esc_html("\nOrder #$order_id - J5 authorization was cancelled by admin - SKIPPING\n");
                    $outPut[$order_id]['message'] = "J5 authorization was cancelled by admin - skipped";
                    continue;
                }
                $runIpn = true;
                $pruid_history = WC_PayPlus_Meta_Data::get_pruid_history($order_id);
                $paymentPageUid = !empty($pruid_history);
                echo esc_html("\nOrder #$order_id CURRENT STATUS: " . $order->get_status() . "\n");
                if ($paymentPageUid) {
                    $hasInvoice = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_check_invoice_send');
                    $payPlusResponse = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_response');
                    if ($hasInvoice) {
                        $outPut[$order_id]['has_invoice'] = $hasInvoice;
                    }
                    if (WC_PayPlus_Statics::pp_is_json($payPlusResponse)) {
                        $responseStatus = json_decode($payPlusResponse, true)['status_code'];
                        if ($responseStatus === "000") {
                            $outPut[$order_id]['response_status'] = $responseStatus;
                            $runIpn = false;
                            echo esc_html("Order #$order_id contains payment page uid! and has a payplus_response object with success! [The order status was edited manually] - SKIPPING IPN!\n");
                            $outPut[$order_id]['message_response'] = "Order #$order_id contains payment page uid! and has a payplus_response object with success! [The order status was edited manually] - SKIPPING IPN!";
                            $order_customer = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
                            $order_phone = $order->get_billing_phone();
                            echo esc_html("Order #$order_id Customer: $order_customer\n");
                            echo esc_html("Order #$order_id Phone: $order_phone\n");
                            $outPut[$order_id]['customer'] = $order_customer;
                            $outPut[$order_id]['phone'] = $order_phone;
                            if ($hasInvoice) {
                                echo esc_html("The order has an invoice on PayPlus!\n\n");
                                $outPut[$order_id]['message_invoice'] = "The order has an invoice on PayPlus!";
                            } else {
                                echo esc_html("THE ORDER DOES NOT have an invoice on PayPlus!\n\n");
                                $outPut[$order_id]['message_invoice'] = "THE ORDER DOES NOT have an invoice on PayPlus!";
                                $runIpn = true;
                            }
                        }
                        $forceInvoice ? $runIpn = true : null;
                        if (!$forceInvoice && $hasInvoice) {
                            $runIpn = false;
                            echo esc_html("Order #$order_id contains payment page uid! HAS AN INVOICE! - SKIPPING IPN!\n");
                            $outPut[$order_id]['message_invoice'] = "Order #$order_id contains payment page uid! HAS AN INVOICE! - SKIPPING IPN!";
                        } else {
                            if (!$reportOnly) {
                                echo esc_html("Order #$order_id with forceinvoice ! - RUNNING invoice+ process!\n");
                                if (!$this->invoice_api->payplus_get_create_invoice_manual()) {
                                    $this->invoice_api->payplus_invoice_create_order($order_id);
                                }
                            } else {
                                echo esc_html("Order #$order_id with forceinvoice & report only! - RUNNING invoice+ process ONLY!\n");
                                if (!$this->invoice_api->payplus_get_create_invoice_manual()) {
                                    $this->invoice_api->payplus_invoice_create_order($order_id);
                                }
                            }
                        }
                    }

                    $runIpn = $forceAll ? true : $runIpn;
                    if ($runIpn) {
                        echo esc_html("Order #$order_id - $ipnMessage\n");
                        $order_customer = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
                        $order_phone = $order->get_billing_phone();
                        echo esc_html("Order #$order_id Customer: $order_customer\n");
                        echo esc_html("Order #$order_id Phone: $order_phone\n");
                        $outPut[$order_id]['message'] = $ipnMessage;
                        $this->payplus_add_log_all('payplus-orders-verify-log', "$order_id: Running IPN validation via PRUID history (" . count($pruid_history) . " UIDs).\n");
                        $PayPlusAdminPayments = new WC_PayPlus_Admin_Payments;
                        $_wpnonce = wp_create_nonce('_wp_payplusIpn');
                        $original_status = $order->get_status();

                        echo esc_html("Order #$order_id PRUID history contains " . count($pruid_history) . " UID(s) — iterating newest first.\n");
                        $outPut[$order_id]['pruid_count'] = count($pruid_history);

                        foreach (array_reverse($pruid_history) as $entry) {
                            $uid = $entry['uid'];
                            $source = $entry['source'] ?? 'legacy';
                            echo esc_html("  → Trying PRUID: $uid (source: $source)\n");
                            $outPut[$order_id]['pruid_tried'][] = $uid;

                            $ipnResponse = !$reportOnly
                                ? $PayPlusAdminPayments->payplusIpn($order_id, $_wpnonce, $saveToken = false, $isHostedPayment = false, $allowUpdateStatuses = true, $allowReturn = true, $getInvoice, $moreInfo = false, $returnStatusOnly = false, $isCron = false, $uid)
                                : $PayPlusAdminPayments->payplusIpn($order_id, $_wpnonce, $saveToken = false, $isHostedPayment = false, $allowUpdateStatuses = false, $allowReturn = true, $getInvoice, $moreInfo = false, $returnStatusOnly = false, $isCron = false, $uid);

                            if ($ipnResponse) {
                                if ($getInvoice && is_array($ipnResponse)) {
                                    echo esc_html("Order #$order_id invoices: " . wp_json_encode($ipnResponse) . "\n\n");
                                    $outPut[$order_id]['invoices'] = $ipnResponse;
                                } else {
                                    if ($getInvoice) {
                                        echo esc_html("Order #$order_id doesn't seem to have invoice+ docs...\n\n");
                                        $outPut[$order_id]['message_invoices'] = "Order #$order_id doesn't seem to have invoice+ docs...";
                                    } else {
                                        echo esc_html("Order ipn data was updated, #$order_id status is: $ipnResponse (PRUID: $uid)\n\n");
                                        $outPut[$order_id]['status_change'] = $ipnResponse;
                                        $outPut[$order_id]['resolved_by_pruid'] = $uid;
                                    }
                                }
                            }

                            $refreshed_order = wc_get_order($order_id);
                            $new_status = $refreshed_order ? $refreshed_order->get_status() : $original_status;
                            if ($new_status !== $original_status) {
                                echo esc_html("  ✓ Status changed from $original_status to $new_status — stopping PRUID iteration.\n\n");
                                break;
                            }
                        }

                        if ($reportOnly) {
                            $refreshed_order = wc_get_order($order_id);
                            $final_status = $refreshed_order ? $refreshed_order->get_status() : $original_status;
                            if ($final_status === $original_status) {
                                echo esc_html("Order #$order_id status did not change after all PRUIDs!\n\n");
                                $outPut[$order_id]['status_change'] = "Order #$order_id status did not change!";
                            }
                            echo "Report only mode.\n";
                        }
                    }
                } else {
                    if ($getInvoice) {
                        echo esc_html("Order #$order_id does not contain payment page uid! - SKIPPING Invoice+ Call!\n\n");
                        $outPut[$order_id]['message_invoice'] = "Order #$order_id does not contain payment page uid! - SKIPPING Invoice+ Call!";
                    } else {
                        echo esc_html("Order #$order_id does not contain payment page uid! - SKIPPING IPN!\n");
                        $outPut[$order_id]['message'] = "Order #$order_id does not contain payment page uid! - SKIPPING IPN!";
                    }
                }
            }
        } else {
            echo "<pre>";
            wp_die('No orders matching the criteria were found.');
        }

        $output = ob_get_clean(); // Get the buffered content and clean the buffer
        // Display the output
        echo esc_html($output);

        // Add a button to save the output text
        echo '<button id="saveOutputButton">Save Output</button>';

        // Add JavaScript to handle the button click and save the output text
        echo '<script>
                        document.getElementById("saveOutputButton").addEventListener("click", function() {
                            var outputText = ' . wp_json_encode($output) . ';
                            var blob = new Blob([outputText], { type: "text/plain;charset=utf-8" });
                            var link = document.createElement("a");
                            link.href = URL.createObjectURL(blob);
                            link.download = "' . esc_html($fileName) . '.txt";
                            link.click();
                        });
                    </script>';
        // Add a button to download the $outPut array in Excel format
        echo '<button id="downloadExcelButton">Download Excel</button>';

        // Add JavaScript to handle the button click and download the Excel file
        echo '<script>
            document.getElementById("downloadExcelButton").addEventListener("click", function() {
                var outputData = ' . wp_json_encode($outPut) . ';
                if (Object.keys(outputData).length === 0) {
                    alert("No data available to download.");
                    return;
                }
                var csvContent = "";
                var headers = ["order_id"].concat(Object.keys(outputData[Object.keys(outputData)[0]])); // Add order_id as the first header
                csvContent += headers.join(",") + "\\n"; // Add headers

                Object.keys(outputData).forEach(function(orderId) {
                    var order = outputData[orderId];
                    var row = [orderId].concat(headers.slice(1).map(function(header) {
                        return order[header] || "";
                    })).join(",");
                    csvContent += row + "\\n";
                });
                
                var encodedUri = "data:text/csv;charset=utf-8," + encodeURIComponent(csvContent);
                var link = document.createElement("a");
                link.setAttribute("href", encodedUri);
                link.setAttribute("download", "' . esc_html($fileName) . '.csv");
                document.body.appendChild(link);
                link.click();
            });
            </script>';
    }

    /**
     * The hook function callback that handles the post of update settings from PayPlus crm from endpoint
     * ?wc-api=update_payplus_payment_method
     * @param 
     * @return void
     */
    public function updatePaymentMethodHook()
    {
        $methodsOptions = [
            'bit' => 'woocommerce_payplus-payment-gateway-bit_settings',
            'googlepay' => 'woocommerce_payplus-payment-gateway-googlepay_settings',
            'applepay' => 'woocommerce_payplus-payment-gateway-applepay_settings',
            'multipass' => 'woocommerce_payplus-payment-gateway-multipass_settings',
            'paypal' => 'woocommerce_payplus-payment-gateway-paypal_settings',
            'tavzahav' => 'woocommerce_payplus-payment-gateway-tavzahav_settings',
            'valuecard' => 'woocommerce_payplus-payment-gateway-valuecard_settings',
            'finitone' => 'woocommerce_payplus-payment-gateway-finitione_settings',
            'hostedFields' => 'woocommerce_payplus-payment-gateway-hostedfields_settings',
            'posEmv' => 'woocommerce_payplus-payment-gateway-pos-emv_settings'
        ];

        // Get the raw POST body
        $verified = $this->verify_request();

        $postBody = file_get_contents('php://input');
        $postData = json_decode($postBody, true);
        $methodType = sanitize_text_field($postData['method_type']);

        if (!$verified) {
            $message = "Webhook received for $methodType with action: {$postData['action']} but failed X-Signature verification.";
            wp_send_json_error($message, 403);
            exit;
        }

        // SECURITY FIX: HMAC alone is not enough because the secret was published to the frontend.
        // Require manage_woocommerce capability for browser-originated requests.
        if (!current_user_can('manage_woocommerce')) {
            $message = "Webhook received for $methodType with action: {$postData['action']} but user lacks manage_woocommerce capability.";
            wp_send_json_error($message, 403);
            exit;
        }

        if (json_last_error() === JSON_ERROR_NONE) {
            // Handle the data...
            $methodOptions = get_option(sanitize_text_field($methodsOptions[$methodType]));
            $action = $postData['action'] === 'enable' ? 'yes' : 'no';
            $methodOptions['enabled'] = $action;
            update_option(sanitize_text_field($methodsOptions[$methodType]), $methodOptions);
            $result = 'success';
            $postDataAction = esc_html($postData['action']);
            $methodReceived = esc_html($methodType);
            $message = esc_html("Webhook received for $methodReceived successfully with action: $postDataAction");
            wp_send_json_success($message);
        } else {
            wp_send_json_error('Invalid JSON', 400);
        }
    }

    public function get_current_time()
    {
        return $this->current_time;
    }

    public function verify_request()
    {
        $shared_secret = $this->secret_key;
        // Retrieve the signature from the headers
        $signature = isset($_SERVER['HTTP_X_SIGNATURE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_SIGNATURE'])) : '';
        // Retrieve the request body
        $body = wp_json_encode(json_decode(file_get_contents('php://input')));
        // Generate the expected signature
        $expected_signature = hash_hmac('sha256', $body, $shared_secret);
        // Verify the signature
        return hash_equals($expected_signature, $signature);
    }
    /**
     * @param $clearing_id
     * @return false|mixed|void
     */
    public function payplus_get_clearing_companies($clearing_id = null)
    {
        $clearingCompanies = get_option('payplus_clearing_companies');
        if (empty($clearingCompanies)) {
            $clearingCompanies = [];
            $response = WC_PayPlus_Statics::payPlusRemote($this->clearing_companies_url, array(), 'get');
            $res = json_decode(wp_remote_retrieve_body($response));
            $res = $res->clearing;
            if ($res) {
                foreach ($res as $key => $value) {
                    $clearingCompanies[$value->id] = $value->name;
                }
            }
            update_option('payplus_clearing_companies', $clearingCompanies);
            $clearingCompanies = get_option('payplus_clearing_companies');
        }

        if ($clearing_id) {
            return $clearingCompanies[$clearing_id];
        }

        return $clearingCompanies;
    }

    /**
     * @param $issuer_id
     * @return false|mixed|void
     */
    public function payplus_get_issuers_companies($issuer_id = null)
    {
        $issuersCompanies = get_option('payplus_issuers_companies');

        if (empty($issuersCompanies)) {
            $issuersCompanies = [];
            $response = WC_PayPlus_Statics::payPlusRemote($this->issuers_companies_url, array(), 'get');
            $res = json_decode(wp_remote_retrieve_body($response));
            $res = $res->isuuer;
            if ($res) {
                foreach ($res as $key => $value) {

                    $issuersCompanies[$value->id] = $value->name;
                }
            }
            $res = update_option('payplus_issuers_companies', $issuersCompanies);
            $issuersCompanies = get_option('payplus_issuers_companies');
        }

        if ($issuer_id) {
            return $issuersCompanies[$issuer_id];
        }
        return $issuersCompanies;
    }

    /**
     * @param $brand_id
     * @return false|mixed|void
     */
    public function payplus_get_brands_list($brand_id = null)
    {
        $brands = get_option('payplus_brands');
        if (empty($brands)) {
            $brands = [];
            $response = WC_PayPlus_Statics::payPlusRemote($this->brands_list_url, array(), 'get');
            $res = json_decode(wp_remote_retrieve_body($response));

            $res = $res->transactionsCardsBrands;
            if ($res) {
                foreach ($res as $key => $value) {
                    $brands[$value->id] = $value->name;
                }
            }
            $res = update_option('payplus_brands', $brands);
            $brands = get_option('payplus_brands');
        }
        if ($brand_id) {
            return $brands[$brand_id];
        }
        return $brands;
    }

    /**
     * @param $actions
     * @return mixed
     */
    public function payplus_remove_row_actions_post($actions)
    {
        global $post;
        $post_error_page = get_option('error_page_payplus');

        if ($post_error_page == $post->ID) {
            unset($actions['clone']);
            unset($actions['trash']);
        }
        return $actions;
    }

    /**
     * Adds a notice for customer when they update their billing address.
     *
     * @since 4.1.0
     * @param int    $user_id      The ID of the current user.
     * @param string $load_address The address to load.
     */
    public function show_update_card_notice($user_id, $load_address)
    {

        if (
            is_admin() ||
            !$this->create_pp_token ||
            !WC_PayPlus_Payment_Tokens::customer_has_saved_methods($user_id) ||
            'billing' !== $load_address
        ) {
            return;
        }
        wc_clear_notices();
        /* translators: 1) Opening anchor tag 2) closing anchor tag */
        wc_add_notice(sprintf(__('If your billing address has been changed for saved payment methods, be sure to remove any %1$ssaved payment methods%2$s on file and re-add them.', 'payplus-payment-gateway'), '<a href="' . esc_url(wc_get_endpoint_url('payment-methods')) . '" class="wc-payplus-update-card-notice" style="text-decoration:underline;">', '</a>'), 'notice');
    }

    /**
     * @param $allcaps
     * @param $caps
     * @param $args
     * @return mixed
     */
    public function payplus_disbale_page_delete($allcaps, $caps, $args)
    {
        static $post_id = null;
        if ($post_id === null) {
            $post_id = get_option('error_page_payplus');
        }

        if ($post_id && isset($args[0]) && isset($args[2]) && $args[2] == $post_id && ($args[0] == 'delete_post' || $args[0] == 'edit_pages')) {
            $allcaps[$caps[0]] = false;
        }
        return $allcaps;
    }


    /**
     * @return false|mixed|void
     */
    public function payplus_generate_key_dashboard()
    {
        $dashboardKey = get_option('payplus_generate_key_link_dashboard');

        if (empty($dashboardKey)) {
            $dashboardKey = wp_generate_password(50, false);
            add_option('payplus_generate_key_link_dashboard', $dashboardKey);
        }
        return $dashboardKey;
    }

    /**
     * @return void
     */
    public function load_admin_assets()
    {
        wp_enqueue_script('wc-payplus-gateway-admin', PAYPLUS_PLUGIN_URL . 'assets/js/admin.min.js', ['jquery'], time(), true);
    }

    /**
     * @return void
     */
    public function init_form_fields()
    {
        require_once PAYPLUS_PLUGIN_DIR . '/includes/class-wc-payplus-form-fields.php';
        $payplus_payment_gateway_settings = get_option('woocommerce_payplus-payment-gateway_settings');

        $disabled = (empty($payplus_payment_gateway_settings['transaction_type']) ||
            $payplus_payment_gateway_settings['transaction_type'] !== "2") ? array('disabled' => 'disabled') : array();

        $formFields = WC_PayPlus_Form_Fields::getFormFields();
        $this->form_fields = $formFields;
    }

    /**
     * Generate HTML for the custom device_uid_map field type.
     *
     * WooCommerce auto-discovers generate_{type}_html methods for custom field types.
     * Renders a dynamic admin-user-to-device-UID mapping UI instead of a plain textarea.
     *
     * @param string $key  Field key.
     * @param array  $data Field data.
     * @return string
     */
    public function generate_device_uid_map_html($key, $data)
    {
        $field_key = $this->get_field_key($key);
        $defaults = array(
            'title'       => '',
            'desc_tip'    => false,
            'description' => '',
            'default'     => '',
        );
        $data = wp_parse_args($data, $defaults);

        $current_value = $this->get_option($key);
        $mappings = array();
        $legacy_uids = array();

        // Parse existing value into mappings.
        if (!empty($current_value)) {
            $entries = explode(',', $current_value);
            foreach ($entries as $entry) {
                $entry = trim($entry);
                if (empty($entry)) {
                    continue;
                }
                if (strpos($entry, ':') !== false) {
                    $parts = explode(':', $entry, 2);
                    $mappings[intval($parts[0])] = sanitize_text_field($parts[1]);
                } else {
                    $legacy_uids[] = sanitize_text_field($entry);
                }
            }
        }

        // Get admin and shop_manager users.
        $admin_users = get_users(array(
            'role__in' => array('administrator', 'shop_manager'),
            'orderby'  => 'display_name',
            'order'    => 'ASC',
        ));

        // Build user lookup.
        $all_users = array();
        foreach ($admin_users as $user) {
            $all_users[$user->ID] = array(
                'id'   => $user->ID,
                'name' => $user->display_name,
                'login' => $user->user_login,
            );
        }

        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr($field_key); ?>">
                    <?php echo wp_kses_post($data['title']); ?>
                    <?php echo $this->get_tooltip_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </label>
            </th>
            <td class="forminp">
                <input type="hidden"
                    id="<?php echo esc_attr($field_key); ?>"
                    name="<?php echo esc_attr($field_key); ?>"
                    value="<?php echo esc_attr($current_value); ?>" />

                <div class="payplus-device-uid-map payplus-duid-field-<?php echo esc_attr($key); ?>">
                    <div class="payplus-duid-controls">
                        <select class="payplus-duid-user-select">
                            <option value=""><?php esc_html_e('-- Select admin user --', 'payplus-payment-gateway'); ?></option>
                            <?php foreach ($all_users as $uid => $udata) : ?>
                                <?php if (!isset($mappings[$uid])) : ?>
                                    <option value="<?php echo esc_attr($uid); ?>">
                                        <?php echo esc_html($udata['name'] . ' (' . $udata['login'] . ', ID: ' . $uid . ')'); ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <span class="button payplus-duid-add-btn" role="button" tabindex="0"><?php esc_html_e('+ Add User', 'payplus-payment-gateway'); ?></span>
                    </div>

                    <?php if (!empty($legacy_uids)) : ?>
                        <?php foreach ($legacy_uids as $luid) : ?>
                            <div class="payplus-duid-legacy-notice">
                                <span class="dashicons dashicons-warning"></span>
                                <?php
                                /* translators: %s is the unassigned device UID value */
                                printf(esc_html__('Unassigned device UID: %s — please assign it to an admin user above, then paste the UID in their field.', 'payplus-payment-gateway'), '<code>' . esc_html($luid) . '</code>');
                                ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <div class="payplus-duid-rows">
                        <?php foreach ($mappings as $user_id => $device_uid) : ?>
                            <?php
                            $user_display = isset($all_users[$user_id])
                                ? $all_users[$user_id]['name'] . ' (' . $all_users[$user_id]['login'] . ', ID: ' . $user_id . ')'
                                : sprintf(
                                    /* translators: %d is the user ID that was not found */
                                    __('User not found (ID: %d)', 'payplus-payment-gateway'),
                                    $user_id
                                );
                            $user_name = isset($all_users[$user_id]) ? $all_users[$user_id]['name'] : '';
                            $user_login = isset($all_users[$user_id]) ? $all_users[$user_id]['login'] : '';
                            $not_found = !isset($all_users[$user_id]);
                            ?>
                            <div class="payplus-duid-row payplus-duid-userid-<?php echo esc_attr($user_id); ?><?php echo $not_found ? ' payplus-duid-row-warning' : ''; ?>"
                                data-user-name="<?php echo esc_attr($user_name); ?>"
                                data-user-login="<?php echo esc_attr($user_login); ?>">
                                <div class="payplus-duid-row-header">
                                    <span class="payplus-duid-user-label">
                                        <?php if ($not_found) : ?>
                                            <span class="dashicons dashicons-warning"></span>
                                        <?php else : ?>
                                            <span class="dashicons dashicons-admin-users"></span>
                                        <?php endif; ?>
                                        <?php echo esc_html($user_display); ?>
                                    </span>
                                    <span class="button-link payplus-duid-remove-btn" role="button" tabindex="0" title="<?php esc_attr_e('Remove', 'payplus-payment-gateway'); ?>">
                                        <span class="dashicons dashicons-no-alt"></span>
                                    </span>
                                </div>
                                <div class="payplus-duid-row-body">
                                    <label><?php esc_html_e('Device UID:', 'payplus-payment-gateway'); ?></label>
                                    <input type="text" class="payplus-duid-input regular-text" value="<?php echo esc_attr($device_uid); ?>" placeholder="<?php esc_attr_e('Enter device UID...', 'payplus-payment-gateway'); ?>" />
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (empty($mappings)) : ?>
                        <p class="payplus-duid-empty-hint description"><?php esc_html_e('No admin users assigned. Select an admin user above and click "+ Add User" to map a device UID.', 'payplus-payment-gateway'); ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($data['desc_tip'] && !empty($data['description'])) : ?>
                    <p class="description"><?php echo wp_kses_post($data['description']); ?></p>
                <?php endif; ?>
            </td>
        </tr>
<?php
        // Register inline CSS and JS — only once for both device_uid and dev_device_uid fields.
        static $device_uid_map_assets_rendered = false;
        if (!$device_uid_map_assets_rendered) {
            $device_uid_map_assets_rendered = true;

            // CSS via wp_add_inline_style attached to the already-enqueued admin stylesheet.
            $css = '
                .payplus-device-uid-map { max-width: 600px; }
                .payplus-duid-controls { display: flex; gap: 8px; margin-bottom: 12px; align-items: center; }
                .payplus-duid-controls select { min-width: 280px; }
                .payplus-duid-rows { display: flex; flex-direction: column; gap: 8px; }
                .payplus-duid-row {
                    border: 1px solid #c3c4c7;
                    border-radius: 4px;
                    padding: 10px 12px;
                    background: #f9f9f9;
                }
                .payplus-duid-row-warning { border-color: #dba617; background: #fff8e5; }
                .payplus-duid-row-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    margin-bottom: 6px;
                }
                .payplus-duid-user-label {
                    font-weight: 600;
                    display: flex;
                    align-items: center;
                    gap: 4px;
                }
                .payplus-duid-remove-btn { color: #b32d2e; cursor: pointer; text-decoration: none; }
                .payplus-duid-remove-btn:hover { color: #a00; }
                .payplus-duid-remove-btn .dashicons { font-size: 20px; width: 20px; height: 20px; }
                .payplus-duid-row-body { display: flex; align-items: center; gap: 8px; }
                .payplus-duid-row-body label { font-weight: 500; white-space: nowrap; }
                .payplus-duid-row-body input { flex: 1; }
                .payplus-duid-input.payplus-duid-duplicate { border-color: #d63638; box-shadow: 0 0 0 1px #d63638; }
                .payplus-duid-legacy-notice {
                    background: #fff8e5;
                    border: 1px solid #dba617;
                    border-radius: 4px;
                    padding: 8px 12px;
                    margin-bottom: 12px;
                    display: flex;
                    align-items: center;
                    gap: 6px;
                }
                .payplus-duid-legacy-notice .dashicons { color: #dba617; }
                .payplus-duid-empty-hint { font-style: italic; color: #646970; margin-top: 4px; }
            ';
            wp_add_inline_style('payplus', $css);
            // JS is in admin-payments.js — i18n strings passed via payplus_script_admin.duid_i18n.
        }

        $html = ob_get_clean();

        return $html;
    }

    /**
     * Validate the device_uid_map field.
     *
     * Sanitizes the value and strips duplicate UIDs (keeps the first occurrence).
     *
     * @param string $key   Field key.
     * @param string $value Posted value.
     * @return string Cleaned user_id:uid,... string.
     */
    public function validate_device_uid_map_field($key, $value)
    {
        $value = is_null($value) ? '' : $value;
        $value = wp_unslash($value);
        $entries = explode(',', $value);
        $clean = array();
        $seen_uids = array();

        foreach ($entries as $entry) {
            $entry = trim($entry);
            if (empty($entry)) {
                continue;
            }
            if (strpos($entry, ':') !== false) {
                $parts = explode(':', $entry, 2);
                $user_id = intval($parts[0]);
                $device_uid = sanitize_text_field(trim($parts[1]));

                if ($user_id <= 0 || empty($device_uid)) {
                    continue;
                }
                // Skip duplicate UIDs — keep the first occurrence.
                if (in_array($device_uid, $seen_uids, true)) {
                    continue;
                }
                $seen_uids[] = $device_uid;
                $clean[] = $user_id . ':' . $device_uid;
            } else {
                // Legacy raw UID — pass through.
                $raw = sanitize_text_field($entry);
                if (!empty($raw) && !in_array($raw, $seen_uids, true)) {
                    $seen_uids[] = $raw;
                    $clean[] = $raw;
                }
            }
        }

        return implode(',', $clean);
    }

    /**
     * @param int $order_id
     * @param float|null $amount
     * @param string $reason
     * @return bool|WP_Error
     */
    /**
     * Extract approved, refundable split sub-transactions from an order's payplus_response meta.
     * Returns an empty array unless the order has 2+ approved Charge related_transactions.
     *
     * @param WC_Order|int $order
     * @return array<int, array<string, mixed>>
     */
    public static function get_order_related_transactions($order)
    {
        if (is_numeric($order)) {
            $order = wc_get_order(absint($order));
        }
        if (!$order || !is_a($order, 'WC_Order')) {
            return array();
        }

        $raw_response = WC_PayPlus_Meta_Data::get_meta($order->get_id(), 'payplus_response', true);
        if (empty($raw_response)) {
            return array();
        }

        $decoded = is_string($raw_response) ? json_decode($raw_response, true) : (array) $raw_response;
        if (!is_array($decoded) || empty($decoded['related_transactions']) || !is_array($decoded['related_transactions'])) {
            return array();
        }

        $raw_refunds = WC_PayPlus_Meta_Data::get_meta($order->get_id(), 'payplus_related_refunds', true);
        $refunded_map = is_string($raw_refunds) && $raw_refunds !== '' ? json_decode($raw_refunds, true) : (is_array($raw_refunds) ? $raw_refunds : array());
        if (!is_array($refunded_map)) {
            $refunded_map = array();
        }

        $transactions = array();
        foreach ($decoded['related_transactions'] as $tx) {
            if (!is_array($tx)) {
                $tx = (array) $tx;
            }
            $tx_uid = isset($tx['transaction_uid']) ? sanitize_text_field((string) $tx['transaction_uid']) : '';
            $tx_type = isset($tx['type']) ? strtolower(sanitize_text_field((string) $tx['type'])) : '';
            $tx_status_code = isset($tx['status_code']) ? (string) $tx['status_code'] : '';
            $tx_amount = isset($tx['amount']) ? round((float) $tx['amount'], 2) : 0.0;

            if ($tx_uid === '' || $tx_type !== 'charge' || $tx_status_code !== '000' || $tx_amount <= 0) {
                continue;
            }

            $alt_method = !empty($tx['alternative_method_name']) ? strtolower(sanitize_text_field((string) $tx['alternative_method_name'])) : '';
            $raw_method = !empty($tx['method']) ? strtolower(sanitize_text_field((string) $tx['method'])) : 'credit-card';
            $method = $alt_method !== '' ? $alt_method : $raw_method;

            $already_refunded = isset($refunded_map[$tx_uid]) ? round((float) $refunded_map[$tx_uid], 2) : 0.0;
            $remaining = max(0.0, round($tx_amount - $already_refunded, 2));

            $transactions[] = array(
                'transaction_uid'    => $tx_uid,
                'method'             => $method,
                'brand_name'         => !empty($tx['brand_name']) ? sanitize_text_field((string) $tx['brand_name']) : '',
                'four_digits'        => !empty($tx['four_digits']) ? sanitize_text_field((string) $tx['four_digits']) : '',
                'number'             => !empty($tx['number']) ? sanitize_text_field((string) $tx['number']) : '',
                'approval_num'       => !empty($tx['approval_num']) ? sanitize_text_field((string) $tx['approval_num']) : '',
                'number_of_payments' => !empty($tx['number_of_payments']) ? absint($tx['number_of_payments']) : 1,
                'amount'             => $tx_amount,
                'refunded'           => $already_refunded,
                'remaining'          => $remaining,
            );
        }

        return count($transactions) >= 2 ? $transactions : array();
    }

    /**
     * Process a refund across one or more selected related_transactions for a split-payment order.
     *
     * @param WC_Order $order
     * @param float    $amount
     * @param string   $reason
     * @param array    $requested_allocations
     * @param float    $refunded_amount
     * @param bool     $invoice_manual
     * @param string   $handle
     * @return bool|WP_Error
     */
    protected function process_related_transactions_refund($order, $amount, $reason, $requested_allocations, $refunded_amount, $invoice_manual, $handle)
    {
        $order_id = $order->get_id();
        $allowed_list = self::get_order_related_transactions($order);
        if (empty($allowed_list)) {
            $this->payplus_add_log_all($handle, 'Split refund rejected for order ' . $order_id . ': no related transactions found', 'error');
            return new WP_Error('payplus_invalid_related_refund', __('This order does not have multiple refundable PayPlus transactions.', 'payplus-payment-gateway'));
        }

        $allowed_by_uid = array();
        foreach ($allowed_list as $tx) {
            $allowed_by_uid[$tx['transaction_uid']] = $tx;
        }

        $validated = array();
        $seen_uids = array();
        $sum_selected = 0.0;

        foreach ($requested_allocations as $entry) {
            if (!is_array($entry)) {
                return new WP_Error('payplus_invalid_related_refund', __('Invalid split refund selection.', 'payplus-payment-gateway'));
            }
            $tx_uid = isset($entry['transaction_uid']) ? sanitize_text_field((string) $entry['transaction_uid']) : '';
            $tx_amount = isset($entry['amount']) ? round((float) $entry['amount'], $this->rounding_decimals) : 0.0;

            if ($tx_uid === '' || !isset($allowed_by_uid[$tx_uid])) {
                $this->payplus_add_log_all($handle, 'Split refund rejected for order ' . $order_id . ': unknown transaction_uid ' . $tx_uid, 'error');
                return new WP_Error('payplus_invalid_related_refund', __('Selected PayPlus transaction does not belong to this order.', 'payplus-payment-gateway'));
            }
            if (isset($seen_uids[$tx_uid])) {
                return new WP_Error('payplus_invalid_related_refund', __('Duplicate PayPlus transaction in refund selection.', 'payplus-payment-gateway'));
            }
            $seen_uids[$tx_uid] = true;

            if ($tx_amount <= 0) {
                continue;
            }
            if ($tx_amount > round((float) $allowed_by_uid[$tx_uid]['remaining'], $this->rounding_decimals) + 0.001) {
                $this->payplus_add_log_all($handle, 'Split refund rejected for order ' . $order_id . ': amount ' . $tx_amount . ' exceeds remaining ' . $allowed_by_uid[$tx_uid]['remaining'] . ' for ' . $tx_uid, 'error');
                return new WP_Error('payplus_invalid_related_refund', __('Refund amount exceeds the remaining refundable balance of a selected payment.', 'payplus-payment-gateway'));
            }

            $sum_selected = round($sum_selected + $tx_amount, $this->rounding_decimals);
            $validated[] = array(
                'tx'     => $allowed_by_uid[$tx_uid],
                'amount' => $tx_amount,
            );
        }

        if (empty($validated)) {
            return new WP_Error('payplus_invalid_related_refund', __('Select at least one PayPlus payment and enter an amount to refund.', 'payplus-payment-gateway'));
        }

        $expected_amount = round((float) $amount, $this->rounding_decimals);
        if (abs($sum_selected - $expected_amount) > 0.01) {
            $this->payplus_add_log_all($handle, 'Split refund rejected for order ' . $order_id . ': sum ' . $sum_selected . ' does not match refund amount ' . $expected_amount, 'error');
            return new WP_Error('payplus_invalid_related_refund', __('The sum of selected PayPlus payments must match the refund amount.', 'payplus-payment-gateway'));
        }

        $raw_refunds = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_related_refunds', true);
        $refunded_map = is_string($raw_refunds) && $raw_refunds !== '' ? json_decode($raw_refunds, true) : (is_array($raw_refunds) ? $raw_refunds : array());
        if (!is_array($refunded_map)) {
            $refunded_map = array();
        }

        $has_valid_refund_nonce = isset($_POST['security']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'order-item');

        $refund_vat_type = ($has_valid_refund_nonce && isset($_POST['payplus_refund_vat_type']) && in_array($_POST['payplus_refund_vat_type'], ['vat-type-included', 'vat-type-exempt'], true))
            ? sanitize_text_field(wp_unslash($_POST['payplus_refund_vat_type']))
            : null;

        $cancellationFeeNote = '';
        if ($has_valid_refund_nonce && isset($_POST['payplus_cancellation_fee']) && floatval($_POST['payplus_cancellation_fee']) > 0) {
            $cancellationFee = round(floatval(sanitize_text_field(wp_unslash($_POST['payplus_cancellation_fee']))), 2);
            $originalRefundAmount = isset($_POST['payplus_original_refund_amount'])
                ? round(floatval(sanitize_text_field(wp_unslash($_POST['payplus_original_refund_amount']))), 2)
                : $expected_amount;
            $cancellationFeeNote = sprintf(
                /* translators: %1$s: cancellation fee amount, %2$s: currency code, %3$s: original refund amount */
                '<br />' . __('Cancellation Fee Applied: %1$s %2$s (Original refund request: %3$s %2$s)', 'payplus-payment-gateway'),
                $cancellationFee,
                $order->get_currency(),
                $originalRefundAmount
            );
        }

        $succeeded = array();
        $succeeded_total = 0.0;
        $failed = array();

        foreach ($validated as $item) {
            $tx = $item['tx'];
            $tx_uid = $tx['transaction_uid'];
            $tx_amount = $item['amount'];
            $tx_label = $tx['method'] . ($tx['four_digits'] !== '' ? ' (•••• ' . $tx['four_digits'] . ')' : '');

            $payload = array(
                'transaction_uid' => $tx_uid,
                'amount'          => $tx_amount,
                'more_info'       => __('Refund for Order Number: ', 'payplus-payment-gateway') . $order_id,
            );
            if ($this->invoice_api->payplus_get_invoice_enable()) {
                $payload['initial_invoice'] = false;
            }

            $payload_json = wp_json_encode($payload);
            $this->payplus_add_log_all($handle, 'Split refund [' . $tx_label . '] ' . wp_json_encode($payload_json), 'payload');
            $response = WC_PayPlus_Statics::payPlusRemote($this->refund_url, $payload_json);

            if (is_wp_error($response)) {
                $err_msg = $response->get_error_message();
                $this->payplus_add_log_all($handle, 'Split refund [' . $tx_label . '] ' . wp_json_encode($response), 'error');
                $order->add_order_note(sprintf(
                    'PayPlus Refund is Failed (%1$s)<br />Description: %2$s',
                    $tx_label,
                    $err_msg
                ));
                $failed[] = $tx_label . ': ' . $err_msg;
                continue;
            }

            $res = json_decode(wp_remote_retrieve_body($response));
            if (
                is_object($res)
                && isset($res->results->status, $res->data->transaction->status_code)
                && $res->results->status == "success"
                && $res->data->transaction->status_code == "000"
            ) {
                $refunded_map[$tx_uid] = round((isset($refunded_map[$tx_uid]) ? (float) $refunded_map[$tx_uid] : 0.0) + $tx_amount, 2);
                $refunded_amount = round($refunded_amount + $tx_amount, 2);
                $succeeded_total = round($succeeded_total + $tx_amount, $this->rounding_decimals);

                $insertMeta = array(
                    'payplus_related_refunds'       => wp_json_encode($refunded_map),
                    'payplus_total_refunded_amount' => $refunded_amount,
                );
                $method_meta_key = 'payplus_' . $tx['method'];
                $existing_method_total = WC_PayPlus_Meta_Data::get_meta($order_id, $method_meta_key, true);
                if ($existing_method_total !== '' && is_numeric($existing_method_total)) {
                    $insertMeta[$method_meta_key] = max(0, round(floatval($existing_method_total) - $tx_amount, 2));
                }
                WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);

                $note_fee = empty($succeeded) ? $cancellationFeeNote : '';
                $order->add_order_note(sprintf(
                    'PayPlus Refund is Successful<br />Method: %1$s<br />Refund Transaction Number: %2$s<br />Amount: %3$s %4$s<br />Reason: %5$s',
                    $tx_label,
                    isset($res->data->transaction->number) ? $res->data->transaction->number : '',
                    isset($res->data->transaction->amount) ? $res->data->transaction->amount : $tx_amount,
                    $order->get_currency(),
                    $reason
                ) . $note_fee);

                $this->payplus_add_log_all($handle, 'Split refund [' . $tx_label . '] ' . wp_json_encode($res), 'completed');

                $tx['refund_amount'] = $tx_amount;
                $succeeded[] = $tx;
            } else {
                $res_status = is_object($res) && isset($res->results->status) ? $res->results->status : 'error';
                $res_desc = is_object($res) && isset($res->results->description) ? $res->results->description : __('Unknown PayPlus refund error', 'payplus-payment-gateway');
                $order->add_order_note(sprintf(
                    'PayPlus Refund is Failed (%1$s)<br />Status: %2$s<br />Description: %3$s',
                    $tx_label,
                    $res_status,
                    $res_desc
                ));
                $this->payplus_add_log_all($handle, 'Split refund [' . $tx_label . '] ' . wp_json_encode($res), 'error');
                $failed[] = $tx_label . ': ' . $res_desc;
            }
        }

        if (!empty($succeeded) && $this->invoice_api->payplus_get_invoice_enable() && !$invoice_manual) {
            $resultApps = array();
            foreach ($succeeded as $item) {
                $row = new stdClass();
                $row->method_payment     = $item['method'];
                $row->price              = round($item['refund_amount'], $this->rounding_decimals) * 100;
                $row->four_digits        = $item['four_digits'];
                $row->brand_name         = $item['brand_name'];
                $row->number_of_payments = $item['number_of_payments'];
                $row->transaction_id     = $item['approval_num'];
                $resultApps[] = $row;
            }
            $this->invoice_api->payPlusCreateRefundInvoicePlus(
                $order_id,
                $this->invoice_api->payplus_get_invoice_type_document_refund(),
                $resultApps,
                $succeeded_total,
                'payplus_order_refund_' . $order_id . '_' . wp_rand(1000, 999999),
                $refund_vat_type
            );
        }

        if (empty($failed)) {
            return true;
        }

        if (!empty($succeeded)) {
            wc_create_refund(array(
                'amount'         => $succeeded_total,
                'reason'         => $reason,
                'order_id'       => $order_id,
                'refund_payment' => false,
            ));
            return new WP_Error(
                'payplus_partial_refund_failed',
                sprintf(
                    /* translators: %1$s: succeeded amount, %2$s: currency, %3$s: failure details */
                    __('Partial split refund: %1$s %2$s was refunded in PayPlus and recorded on the order, but another payment failed: %3$s', 'payplus-payment-gateway'),
                    $succeeded_total,
                    $order->get_currency(),
                    implode('; ', $failed)
                )
            );
        }

        return new WP_Error('payplus_refund_failed', implode('; ', $failed));
    }

    public function process_refund($order_id, $amount = null, $reason = '')
    {
        global $wpdb;
        $flag = false;
        $order = wc_get_order($order_id);
        $invoice_manual = $this->invoice_api->payplus_get_create_invoice_manual();
        $indexRow = 0;
        $handle = 'payplus_process_refund';
        $table_name = $wpdb->prefix . 'payplus_order';
        $this->payplus_add_log_all($handle, 'WP Refund (' . $order_id . ')');

        $refunded_amount = round((float) $order->get_meta('payplus_total_refunded_amount'), 2);
        if (!$refunded_amount or $refunded_amount <= 0) {
            $refunded_amount = 0;
        }

        $transaction_uid = $order->get_meta('payplus_transaction_uid');
        if ($order->get_meta('payplus_type') != "Charge") {
            $this->payplus_add_log_all($handle, 'Already Charged or Original Transaction Are Not J5', 'error');
            /* translators: %s is the current transaction type status */
            $order->add_order_note(sprintf(__('PayPlus Refund is Failed<br />You cannot refund transaction that not charged. Current Transaction Type Status: %s', 'payplus-payment-gateway'), $order->get_meta('payplus_type')));
            return false;
        }
        if (round((float) $refunded_amount, ROUNDING_DECIMALS) >= round((float) $order->get_total(), ROUNDING_DECIMALS)) {
            $this->payplus_add_log_all($handle, 'You Cannot charge more then the original transaction amount', 'error');
            /* translators: %1$s is the refunded amount, %2$s is the currency */
            $order->add_order_note(sprintf(__('PayPlus Refund is Failed<br />You cannot refund more then the refunded total amount. Refunded Amount: %1$s %2$s', 'payplus-payment-gateway'), $refunded_amount, $order->get_currency()));
            return false;
        }

        if (
            isset($_POST['security'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'order-item')
            && !empty($_POST['payplus_refund_transactions'])
        ) {
            $raw_allocations = sanitize_text_field(wp_unslash($_POST['payplus_refund_transactions']));
            $requested_allocations = json_decode($raw_allocations, true);
            if (is_array($requested_allocations)) {
                return $this->process_related_transactions_refund($order, $amount, $reason, $requested_allocations, $refunded_amount, $invoice_manual, $handle);
            }
        }
        $payplusRrelatedTransactions = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_related_transactions', true);

        if ($payplusRrelatedTransactions) {
            $transaction_uid = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_transaction_uid_credit-card', true);
        }
        $this->payplus_add_log_all($handle, 'WP Refund (' . $order_id . ')');
        if (floatval($amount)) {
            $payload = array();
            $payload['transaction_uid'] = $transaction_uid;
            $payload['amount'] = round($amount, $this->rounding_decimals);
            $payload['more_info'] = __('Refund for Order Number: ', 'payplus-payment-gateway') . $order_id;

            if ($this->invoice_api->payplus_get_invoice_enable()) {
                $payload['initial_invoice'] = false;
            }

            $payload = wp_json_encode($payload);
            $this->payplus_add_log_all($handle, wp_json_encode($payload), 'payload');
            $response = WC_PayPlus_Statics::payPlusRemote($this->refund_url, $payload);

            if (is_wp_error($response)) {
                $this->payplus_add_log_all($handle, wp_json_encode($response), 'error');
            } else {
                $res = json_decode(wp_remote_retrieve_body($response));

                if ($res->results->status == "success" && $res->data->transaction->status_code == "000") {

                    if ($this->invoice_api->payplus_get_invoice_enable() && !$invoice_manual) {
                        $resultApps = $this->invoice_api->payplus_get_payments($order_id, 'otherClub');
                        if (isset($resultApps[$indexRow]->price) && $resultApps[$indexRow]->price > round($amount, $this->rounding_decimals)) {
                            $resultApps[$indexRow]->price = $amount * 100;
                        }
                        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce before calling process_refund
                        $refund_vat_type = isset($_POST['payplus_refund_vat_type']) && in_array($_POST['payplus_refund_vat_type'], ['vat-type-included', 'vat-type-exempt'], true)
                            ? sanitize_text_field(wp_unslash($_POST['payplus_refund_vat_type']))
                            : null;
                        // phpcs:enable WordPress.Security.NonceVerification.Missing
                        $this->invoice_api->payPlusCreateRefundInvoicePlus(
                            $order_id,
                            $this->invoice_api->payplus_get_invoice_type_document_refund(),
                            $resultApps,
                            round($amount, $this->rounding_decimals),
                            'payplus_order_refund' . $order_id,
                            $refund_vat_type
                        );
                    }
                    $insertMeta = array(
                        'payplus_credit-card' => floatval(WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_credit-card', true)) - $amount,
                        'payplus_total_refunded_amount' => round($refunded_amount + $amount, 2),
                    );
                    WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);

                    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce before calling process_refund
                    $cancellationFeeNote = '';
                    if (isset($_POST['payplus_cancellation_fee']) && floatval($_POST['payplus_cancellation_fee']) > 0) {
                        $cancellationFee = round(floatval(sanitize_text_field(wp_unslash($_POST['payplus_cancellation_fee']))), 2);
                        $originalRefundAmount = isset($_POST['payplus_original_refund_amount'])
                            ? round(floatval(sanitize_text_field(wp_unslash($_POST['payplus_original_refund_amount']))), 2)
                            : $amount;
                        $cancellationFeeNote = sprintf(
                            /* translators: %1$s: cancellation fee amount, %2$s: currency code, %3$s: original refund amount */
                            '<br />' . __('Cancellation Fee Applied: %1$s %2$s (Original refund request: %3$s %2$s)', 'payplus-payment-gateway'),
                            $cancellationFee,
                            $order->get_currency(),
                            $originalRefundAmount
                        );
                    }
                    // phpcs:enable WordPress.Security.NonceVerification.Missing

                    $order->add_order_note(sprintf(
                        'PayPlus Refund is Successful<br />Refund Transaction Number: %1$s<br />Amount: %2$s %3$s<br />Reason: %4$s',
                        $res->data->transaction->number,
                        $res->data->transaction->amount,
                        $order->get_currency(),
                        $reason
                    ) . $cancellationFeeNote);
                    $this->payplus_add_log_all($handle, wp_json_encode($res), 'completed');
                    $flag = true;
                } else {
                    /* translators: %1$s is the status, %2$s is the description */
                    $order->add_order_note(sprintf(
                        'PayPlus Refund is Failed<br />Status: %1$s<br />Description: %2$s',
                        $res->results->status,
                        $res->results->description
                    ));
                    $this->payplus_add_log_all($handle, wp_json_encode($res), 'error');
                    $flag = false;
                }
            }
        }
        return $flag;
    }

    /**
     * @return void
     */
    public function payplus_get_nav_option()
    {
        $currentSection = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : ""; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $adminTabs = WC_PayPlus_Admin_Settings::getAdminTabs();
        if (count($adminTabs)) {
            echo "<nav class='nav-tab-wrapper tab-option-payplus'>";
            foreach ($adminTabs as $key => $arrValue) {
                $selected = ($key == $currentSection) ? "nav-tab-active" : "";
                $name = esc_html($arrValue['name']); // Ensure this is appropriate for the content
                echo "<a href='" . esc_url($arrValue['link']) . "' class='nav-tab  " . esc_html($selected) . "'>
                           " . wp_kses($arrValue['img'], array(
                    'img' => array(
                        'src' => true,
                        'alt' => true,
                    ),
                )) . esc_html($name) . "</a>";
            }
            echo "</nav>";
        }
    }


    /**
     * @return void
     */
    public function admin_options()
    {
        $title = esc_html(__('PayPlus', 'payplus-payment-gateway') . " ( " . PAYPLUS_VERSION . " )");
        $desc = wp_kses(
            __('For more information about PayPlus and Plugin versions <a href="https://www.payplus.co.il/wordpress" target="_blank">www.payplus.co.il/wordpress</a>', 'payplus-payment-gateway'),
            array(
                'a' => array(
                    'href' => array(),
                    'target' => array()
                )
            )
        );
        $credit = __('This plugin was developed by <a href="https://www.payplus.co.il">PayPlus LTD</a>', 'payplus-payment-gateway');
        ob_start();

        $currentSection = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : ""; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->generate_settings_html();
        $settings = ob_get_clean();

        $arrOtherPayment = array(
            "bit" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "bitLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-bit",
                "section" => "payplus-payment-gateway-bit",
                "style" => "max-height: 100%;"
            ),
            "Google Pay" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "google-payLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-googlepay",
                "section" => "payplus-payment-gateway-googlepay",
                "style" => "max-height: 100%;"
            ),
            "Apple Pay" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "apple-payLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-applepay",
                "section" => "payplus-payment-gateway-applepay",
                "style" => "max-height: 100%;"
            ),
            "MULTIPASS" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipassLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-multipass",
                "section" => "payplus-payment-gateway-multipass",
                "style" => "max-height: 100%;"
            ),
            "PayPal" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "paypalLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-paypal",
                "section" => "payplus-payment-gateway-paypal",
                "style" => "max-height: 100%;"
            ),
            "Tav Zahav" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "verifoneLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-tavzahav",
                "section" => "payplus-payment-gateway-tavzahav",
                "style" => "max-height: 100%;"
            ),
            "Valuecard" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "valuecardLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-valuecard",
                "section" => "payplus-payment-gateway-valuecard",
                "style" => "max-height: 100%;"
            ),
            "finitiOne" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "finitioneLogo.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-finitione",
                "section" => "payplus-payment-gateway-finitione",
                "style" => "max-height: 100%;"
            ),
            "hostedFields" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "PayPlusLogo.svg",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-hostedfields",
                "section" => "payplus-payment-gateway-hostedfields",
                "style" => "max-height: 100%;"
            ),
            "posEmv" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "PayPlusLogo.svg",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-pos-emv",
                "section" => "payplus-payment-gateway-pos-emv",
                "style" => "max-height: 100%;"
            ),
            "wire-transfers" => array(
                "icon" => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "wire-transfers.png",
                "link" => "?page=wc-settings&tab=checkout&section=payplus-payment-gateway-wire-transfers",
                "section" => "payplus-payment-gateway-wire-transfers",
                "style" => "max-height: 100%;"
            ),
        );

        echo "<div id='payplus-options'>";
        $this->payplus_get_nav_option();
        if (count($arrOtherPayment)) {
            echo "<nav  id='sub-option-paylus' class='nav-tab-wrapper tab-option-payplus'>";
            foreach ($arrOtherPayment as $key => $value) {
                $iconStyle = isset($value['style']) ? $value['style'] : '';
                $selected = ($currentSection == $value['section']) ? "nav-tab-active" : "";
                $translatedKey = "";
                switch ($key) {
                    case 'bit':
                        $translatedKey = esc_html__('bit', 'payplus-payment-gateway');
                        break;
                    case 'Google Pay':
                        $translatedKey = esc_html__('Google Pay', 'payplus-payment-gateway');
                        break;
                    case 'Apple Pay':
                        $translatedKey = esc_html__('Apple Pay', 'payplus-payment-gateway');
                        break;
                    case 'MULTIPASS':
                        $translatedKey = esc_html__('MULTIPASS', 'payplus-payment-gateway');
                        break;
                    case 'PayPal':
                        $translatedKey = esc_html__('PayPal', 'payplus-payment-gateway');
                        break;
                    case 'Tav Zahav':
                        $translatedKey = esc_html__('Tav Zahav', 'payplus-payment-gateway');
                        break;
                    case 'Valuecard':
                        $translatedKey = esc_html__('Valuecard', 'payplus-payment-gateway');
                        break;
                    case 'finitiOne':
                        $translatedKey = esc_html__('finitiOne', 'payplus-payment-gateway');
                        break;
                    case 'hostedFields':
                        $translatedKey = esc_html__('Embedded', 'payplus-payment-gateway');
                        break;
                    case 'posEmv':
                        $translatedKey = esc_html__('POS EMV', 'payplus-payment-gateway');
                        break;
                    case 'wire-transfers':
                        $translatedKey = esc_html__('Wire Transfer', 'payplus-payment-gateway');
                        break;
                }
                if ($currentSection === $value['section']) {
                    $title = $translatedKey;
                }
                $allowed_html = array(
                    'img' => array(
                        'src' => true,
                        'alt' => true,
                        'style' => true,
                    ),
                );

                echo "<a data-tab='payplus-blank' href='" . esc_url($value['link']) . "' class='nav-tab " . esc_attr($selected) . "'>" .
                    wp_kses(
                        "<img style='" . esc_attr($iconStyle) . "' src='" . esc_url($value['icon']) . "' alt='" . esc_attr($translatedKey) . "'>",
                        $allowed_html
                    ) .
                    esc_html($translatedKey) .
                    "</a>";
            }
            echo "</nav>";
        }

        echo "<h3 id='payplus-title-section'>" . esc_html($title) . "</h3>
                    <p>" . wp_kses_post($desc) . "</p>";

        $hideClass = $currentSection === 'payplus-payment-gateway' ? 'hideIt' : '';

        $allowed_tags = array(
            'div' => array(
                'style' => array(),
                'class' => array(),
                'id' => array(),
            ),
            'table' => array(
                'class' => array(),
                'style' => array(),
            ),
            'tr' => array(),
            'td' => array(
                'style' => array(),
                'class' => array(),
                'colspan' => array(),
                'rowspan' => array(),
                'align' => array(),
                'valign' => array(),
            ),
            'a' => array(
                'href' => array(),
                'target' => array(),
                'style' => array(),
                'class' => array(),
            ),
            'span' => array(
                'style' => array(),
                'class' => array(),
            ),
            'label' => array(
                'for' => array(),
                'style' => array(),
                'class' => array(),
            ),
            'input' => array(
                'type' => array(),
                'name' => array(),
                'value' => array(),
                'class' => array(),
                'style' => array(),
                'placeholder' => array(),
                'checked' => array(),
                'id' => array(),
            ),
            'textarea' => array(
                'name' => array(),
                'class' => array(),
                'style' => array(),
                'id' => array(),
                'rows' => array(),
                'cols' => array(),
                'placeholder' => array(),
            ),
            'select' => array(
                'name' => array(),
                'class' => array(),
                'style' => array(),
                'id' => array(),
            ),
            'option' => array(
                'value' => array(),
                'selected' => array(),
            ),
            'fieldset' => array(),
            'legend' => array(),
            'br' => array(),
            'ul' => array(
                'style' => array(),
                'class' => array(),
            ),
            'li' => array(
                'style' => array(),
                'class' => array(),
            ),
            'p' => array(
                'style' => array(),
                'class' => array(),
            ),
            'strong' => array(),
            'em' => array(),
            'blockquote' => array(),
            'hr' => array(),
            'h1' => array(),
            'h2' => array(),
            'h3' => array(),
            'h4' => array(),
            'h5' => array(),
            'h6' => array(),
            'img' => array(
                'src' => array(),
                'alt' => array(),
                'class' => array(),
                'style' => array(),
            ),
            'abbr' => array(
                'title' => array(),
            ),
            'code' => array(),
            'pre' => array(),
            'iframe' => array(
                'src' => array(),
                'width' => array(),
                'height' => array(),
                'frameborder' => array(),
                'allowfullscreen' => array(),
                'style' => array(),
                'class' => array(),
            ),
            'a' => array(
                'href' => true,
                'target' => true,
                'class' => true,
                'id' => true,
                'style' => true,
                'title' => true,
            ),
            'abbr' => array(
                'title' => true,
            ),
            'b' => array(),
            'blockquote' => array(
                'cite' => true,
            ),
            'cite' => array(),
            'code' => array(),
            'del' => array(
                'datetime' => true,
            ),
            'dd' => array(),
            'div' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'dl' => array(),
            'dt' => array(),
            'em' => array(),
            'h1' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'h2' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'h3' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'h4' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'h5' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'h6' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'hr' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'i' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'img' => array(
                'alt' => true,
                'class' => true,
                'height' => true,
                'src' => true,
                'style' => true,
                'width' => true,
            ),
            'input' => array(
                'class' => true,
                'id' => true,
                'name' => true,
                'style' => true,
                'type' => true,
                'value' => true,
                'checked' => true,
            ),
            'label' => array(
                'for' => true,
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'legend' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'li' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'ol' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'p' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'pre' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'span' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'strong' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'table' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'tbody' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'td' => array(
                'class' => true,
                'colspan' => true,
                'id' => true,
                'rowspan' => true,
                'style' => true,
            ),
            'textarea' => array(
                'class' => true,
                'cols' => true,
                'id' => true,
                'name' => true,
                'rows' => true,
                'style' => true,
            ),
            'tfoot' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'th' => array(
                'class' => true,
                'colspan' => true,
                'id' => true,
                'rowspan' => true,
                'scope' => true,
                'style' => true,
            ),
            'thead' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
            'tr' => array(
                'class' => true,
                'id' => true,
                'style' => true,
                'valign' => true,
            ),
            'ul' => array(
                'class' => true,
                'id' => true,
                'style' => true,
            ),
        );

        // Allow data attributes for tooltips
        $allowed_tags = array_merge_recursive($allowed_tags, array(
            'div' => array(
                'data-tip' => array(),
            ),
            'span' => array(
                'data-tip' => array(),
            ),
            'label' => array(
                'data-tip' => array(),
            ),
        ));

        echo "<div id='settingsContainer'><div class='tab-section-payplus' id='tab-payplus-gateway' >
                        <table class='form-table " . esc_attr($hideClass) . " fullWidth'>" . wp_kses($settings, $allowed_tags) . "</table>
                    </div><div class='right-tab-section-payplus fullHeight hideIt'></div></div>
                    <div class='payplus-credit' style='left:20px;position: absolute; bottom: 0;'>" . wp_kses(
            $credit,
            array(
                'a' => array(
                    'href' => array()
                )
            )
        ) . "</div>
                </div>";
    }

    /**
     * @return void
     */
    public function payment_fields()
    {
        if ($this->supports('tokenization') && is_checkout()) {
            // Check if hosted fields is the main payment method; if Hosted Fields is not enabled, hosted_fields_is_main is false
            $hostedFieldsSettings = get_option('woocommerce_payplus-payment-gateway-hostedfields_settings', []);
            $hostedfields_enabled = isset($hostedFieldsSettings['enabled']) && $hostedFieldsSettings['enabled'] === 'yes';
            $hosted_fields_is_main = $hostedfields_enabled && isset($hostedFieldsSettings['hosted_fields_is_main']) && $hostedFieldsSettings['hosted_fields_is_main'] === 'yes';
            $this->tokenization_script();
            // Only show saved payment methods here if hosted fields is NOT the main method
            // When hosted_fields_is_main is enabled, saved payment methods are shown in the hosted fields section
            if ($this->create_pp_token && !$hosted_fields_is_main) {
                $this->saved_payment_methods();
            }
            $this->save_payment_method_checkbox();
        }
    }

    /**
     * @return void
     */
    public function save_payment_method_checkbox()
    {
        $html = '<div class="payplus-option-description-area">';
        if ($this->description) {
            $html .= '<p class="form-row payment-method-description">' . esc_html($this->description) . '</p>';
        }
        if ($this->create_pp_token && $this->id) {
            $html .= sprintf(
                '<p class="form-row woocommerce-SavedPaymentMethods-saveNew">
                            <input id="wc-%1$s-new-payment-method" name="wc-%1$s-new-payment-method" type="checkbox" value="true" style="width:auto;" />
                            <label for="wc-%1$s-new-payment-method" style="display:inline;">%2$s</label>
                        </p>',
                esc_attr($this->id),
                esc_html__('Save credit card in my account', 'payplus-payment-gateway')
            );
        }
        $html .= '</div>';

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce core filter; HTML is escaped in $html variable
        echo apply_filters('woocommerce_payment_gateway_save_new_payment_method_option_html', $html, $this);
    }

    public function get_payment_ips()
    {
        $ips = get_transient('payment_ips');
        return $ips === false ? array() : $ips; // Return an empty array if the transient does not exist
    }

    public function store_payment_ip()
    {
        $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : "";

        // Retrieve the current IPs from the transient
        $ips = get_transient('payment_ips');
        if ($ips === false) {
            $ips = array();
        }

        // Add the new IP to the beginning of the array
        array_unshift($ips, $client_ip);

        // Keep only the last 10 IPs
        $ips = array_slice($ips, 0, 200);

        // Store the updated array in the transient with a 30-minute expiration
        set_transient('payment_ips', $ips, 1800); // 1800 seconds = 30 minutes
    }


    /**
     * @param int $order_id
     * @return array|void
     */
    public function process_payment($order_id)
    {
        if ($this->block_ip_transactions) {
            $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : "";
            if (filter_var($client_ip, FILTER_VALIDATE_IP) === false) {
                $client_ip = ""; // Handle invalid IP scenario if necessary
            }
            $counts = array_count_values($this->get_payment_ips());
            $howMany = isset($counts[$client_ip]) ? $counts[$client_ip] : 0;
            if (in_array($client_ip, $this->get_payment_ips()) && $howMany >= $this->block_ip_transactions_hour) {
                wp_die(
                    esc_html__('Something went wrong with the payment page - This Ip is blocked', 'payplus-payment-gateway')
                );
            }
        }
        $handle = 'payplus_payment_using_token';
        $order = wc_get_order($order_id);

        // WooCommerce Subscriptions "Change payment method" passes the subscription itself: save a card, never charge.
        if ($this->id === 'payplus-payment-gateway' && $order && function_exists('wcs_is_subscription') && wcs_is_subscription($order)) {
            return $this->process_subscription_payment_method_change($order);
        }

        $payplus_instance = WC_PayPlus::get_instance();
        $this->pwGiftCardData = $payplus_instance->pwGiftCardData;

        if (isset($this->pwGiftCardData) && $this->pwGiftCardData && is_array($this->pwGiftCardData['gift_cards']) && count($this->pwGiftCardData['gift_cards']) > 0) {
            if ($this->pw_gift_card_auto_cancel_unpaid_order) {
                $cancelledResponse = $this->cancel_pending_giftcard_orders_for_current_user(wp_json_encode($this->pwGiftCardData));
                if ($cancelledResponse === false) {
                    $gc_refresh_msg = __('Gift Card refreshed - Please try the payment process again now.', 'payplus-payment-gateway');
                    // Classic checkout: show as a notice.
                    wc_add_notice($gc_refresh_msg, 'error');
                    // Blocks checkout: surface the message via the action that
                    // add_payment_request_order_meta() listens for and forwards
                    // to the JS as payment_details['errorMessage'].
                    do_action('wc_gateway_payplus_process_payment_error', $gc_refresh_msg); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Plugin hook with existing prefix
                    return [
                        'result' => 'fail',
                        'redirect' => '',
                    ];
                }
            }
            WC_PayPlus_Meta_Data::update_meta($order, ['payplus_pw_gift_cards' => wp_json_encode($this->pwGiftCardData)]);
        }

        $objectLogging = new stdClass();
        $objectLogging->keyHandle = 'payplus_payment_using_token';
        $objectLogging->msg = array();
        $is_token = (isset($_POST['wc-' . $this->id . '-payment-token']) && $_POST['wc-' . $this->id . '-payment-token'] !== 'new') ? true : false;  // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $saveToken = isset($_POST['wc-' . $this->id . '-new-payment-method']) ? sanitize_text_field(wp_unslash($_POST['wc-' . $this->id . '-new-payment-method'])) : false;  // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ($saveToken) {
            WC_PayPlus_Meta_Data::update_meta($order, array('save_payment_method' => true));
        }
        $order->save_meta_data();

        // Build redirect URL using original format (query args) for compatibility with redirect/iframe modes
        $redirect_to = add_query_arg('order-pay', $order_id, add_query_arg('key', $order->get_order_key(), get_permalink(wc_get_page_id('checkout'))));

        if ($this->enableDoubleCheckIfPruidExists) {
            $pruid_history = WC_PayPlus_Meta_Data::get_pruid_history($order_id);

            if (!empty($pruid_history)) {
                $PayPlusAdminPayments = new WC_PayPlus_Admin_Payments;
                $_wpnonce = wp_create_nonce('_wp_payplusIpn');

                foreach (array_reverse($pruid_history) as $entry) {
                    $uid = $entry['uid'];
                    $this->payplus_add_log_all('payplus_double_check', 'Double check IPN for Order ID: ' . $order_id . ' | PRUID: ' . $uid . ' | Source: ' . ($entry['source'] ?? ''));
                    $status = $PayPlusAdminPayments->payplusIpn(
                        $order_id,
                        $_wpnonce,
                        false,
                        false,
                        true,
                        false,
                        false,
                        false,
                        true,
                        false,
                        $uid
                    );
                    $this->payplus_add_log_all('payplus_double_check', 'Order ID: ' . $order_id . ' | PRUID: ' . $uid . ' | Response Status: ' . ($status ? $status : 'null/empty'));
                    if ($status === "processing" || $status === "on-hold" || $status === "approved") {
                        $this->payplus_add_log_all('payplus_double_check', 'Order ID: ' . $order_id . ' | PRUID: ' . $uid . ' | Status approved - Redirecting');
                        return [
                            'result' => 'success',
                            'redirect' => $order->get_checkout_order_received_url()
                        ];
                    }
                }
                $this->payplus_add_log_all('payplus_double_check', 'Order ID: ' . $order_id . ' | No approved PRUID found - Continuing with payment page creation');
            } else {
                $this->payplus_add_log_all('payplus_double_check', 'Order ID: ' . $order_id . ' | No PRUID history found - Skipping double check');
            }
        }


        if ($is_token) {

            $token_id = wc_clean(sanitize_text_field(wp_unslash($_POST['wc-' . $this->id . '-payment-token'])));  // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $token = WC_Payment_Tokens::get($token_id);

            if (!$this->checkValidateCard($token)) {
                $this->payplus_add_log_all($handle, 'Token Expired: ' . $token, 'error');
                wc_add_notice(__('Error: user or other, please contact PayPlus support', 'payplus-payment-gateway'), 'error');
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Plugin hook with existing prefix
                do_action('wc_gateway_payplus_process_payment_error', __('Error: user or other, please contact PayPlus support', 'payplus-payment-gateway'), $order);
                $order->update_status('failed');

                return [
                    'result'   => 'fail',
                    'redirect' => '',
                ];
            }

            $response = $this->receipt_page($order_id, $token);

            if (property_exists($response, 'results') && $response->results->status === "error" && $response->results->code === 1) {
                $this->payplus_add_log_all('payload_token_log', '[TOKEN PAYMENT FAILED] Order #' . $order_id . ' | Response: ' . wp_json_encode($response, JSON_UNESCAPED_UNICODE));
                $error_message = 'This credit card token was saved with different billing information. It cannot be used for this order. Please enter the credit card information manually.';
                // Translators: %s will be replaced with the error message received from the payment gateway.
                wc_add_notice(sprintf(__('Error: Credit card declined. %s', 'payplus-payment-gateway'), $error_message), 'error');
                // Translators: %s will be replaced with the error message received from the payment gateway.
                do_action('wc_gateway_payplus_process_payment_error', sprintf(__('Error: Credit card declined. %s', 'payplus-payment-gateway'), $error_message), $order); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Plugin hook with existing prefix
                $order->update_status('failed');
                $this->store_payment_ip();
                return [
                    'result'   => 'fail',
                    'redirect' => '',
                ];
            }

            $this->payplus_add_log_all($handle, wp_json_encode($response), 'completed');

            if ($response->data->status == "approved" && $response->data->status_code == "000" && $response->data->transaction_uid) {
                // Use WooCommerce method to get order received URL instead of string replacement
                $redirect_to = $order->get_checkout_order_received_url();
                $transactionUid = $response->data->transaction_uid;

                $this->updateMetaData($order_id, (array) $response->data);
                if ($response->data->type == "Charge") {
                    if ($this->fire_completed && $this->successful_order_status === 'default-woo') {
                        // WC_PayPlus_Meta_Data::sendMoreInfo($order, 'process_payment->firePaymentComplete', $transactionUid);
                        $this->payplusPaymentComplete($order, 'saved card (token) checkout payment');
                    }

                    if ($this->successful_order_status !== 'default-woo') {
                        // WC_PayPlus_Meta_Data::sendMoreInfo($order,  'process_payment->' . $this->successful_order_status, $transactionUid);
                        $statusBefore = $order->get_status();
                        $order->update_status($this->successful_order_status);
                        $this->payplusEnsurePaymentCompleteHook($order, 'saved card (token) checkout payment', $statusBefore);
                    }
                } else {
                    // WC_PayPlus_Meta_Data::sendMoreInfo($order,  'process_payment->wc-on-hold', $transactionUid);
                    $order->update_status('wc-on-hold');
                }
                $order->save(); // Ensure the order is saved after payment completion
                // Translators: %s will be replaced with the transaction number received from the payment gateway.
                $order->add_order_note(sprintf(__('PayPlus Token Payment Successful<br/>Transaction Number: %s', 'payplus-payment-gateway'), $response->data->number));
                // Add payments data to the DB
                $inData = json_decode(wp_json_encode($response->data), true);
                $this->payplus_add_order($order_id, $inData);
            } else {
                if ($this->display_mode !== 'iframe') {
                    // Translators: %s will be replaced with the transaction number received from the payment gateway.
                    $order->add_order_note(sprintf(__('PayPlus Token Payment Failed<br/>Transaction Number: %s', 'payplus-payment-gateway'), $response->data->number));
                    if ($this->failure_order_status !== 'default-woo') {
                        $order->update_status($this->failure_order_status);
                    }
                    // Translators: %s will be replaced with the status description of the error received from the payment gateway.
                    wc_add_notice(sprintf(__('Error: credit card declined: %s', 'payplus-payment-gateway'), esc_html($response->data->status_description)), 'error');

                    return;
                }
            }
        }

        $result = [
            'result' => 'success',
            'redirect' => $redirect_to,
            'viewMode' => $this->display_mode,
        ];
        if (in_array($this->display_mode, ['samePageIframe', 'popupIframe']) && !$is_token || $this->id === "payplus-payment-gateway-hostedfields") {
            $result['payplus_iframe'] = $this->receipt_page($order_id, null, false, '', 0, true);
        }
        // For all iframe modes (samePageIframe, popupIframe, iframe), return order details
        // so the parent checkout JS can start the polling fallback immediately.
        if (in_array($this->display_mode, ['samePageIframe', 'popupIframe', 'iframe']) && !$is_token || $this->id === "payplus-payment-gateway-hostedfields") {
            $order = wc_get_order($order_id);
            if ($order) {
                $result['order_id']           = $order_id;
                $result['order_received_url'] = $order->get_checkout_order_received_url();
            }
        }
        return $result;
    }

    /**
     * Custom function to run 2 minutes after process_payment() finishes
     *
     * @param int $order_id
     */
    public function payplus_after_process_payment_function($order_id)
    {
        if ($this->id === "payplus-payment-gateway") {
            $order = wc_get_order($order_id);
            $this->payplus_add_log_all('payplus_after_process_payment_event', 'Running for order #' . $order_id . ' Checking order status: ' . $order->get_status());
            $payPlusResponse = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_response');
            if (empty($payPlusResponse) || $order->get_status() === 'pending') {
                $this->payplus_add_log_all('payplus_after_process_payment_event', 'Order #' . $order_id . ' Running IPN!');
                $PayPlusAdminPayments = new WC_PayPlus_Admin_Payments;
                $_wpnonce = wp_create_nonce('_wp_payplusIpn');
                $PayPlusAdminPayments->payplusIpn($order_id, $_wpnonce);
            } else {
                $this->payplus_add_log_all('payplus_after_process_payment_event', 'No need to run for order #' . $order_id . ' already contains payplus_response and status is ' . $order->get_status());
            }
        }
    }

    /**
     * @param $token
     * @return bool|void
     */
    public function checkValidateCard($token = null)
    {
        if (!$token->get_token()) {
            return false;
        }

        if ($token->get_expiry_year() > gmdate("Y")) {
            return true;
        }

        if ($token->get_expiry_year() < gmdate("Y")) {
            return false;
        }

        if ($token->get_expiry_month() >= gmdate("m")) {
            return true;
        }
    }

    /**
     * @param array $products
     * @param int $order_id
     * @return string
     */
    public function payplus_generate_products_link($products, $order_id)
    {
        $mainPluginOptions = get_option('woocommerce_payplus-payment-gateway_settings');
        $displayNode = ($mainPluginOptions['display_mode'] ?: 'redirect');
        $generate_products_link = "payplus#" . $order_id . "|";
        if ($products) {
            foreach ($products as $key => $product) {

                $product = json_decode($product);
                $barcode = "";
                if (!empty($product->barcode)) {
                    $barcode = $product->barcode;
                }
                $generate_products_link .= $barcode . "-" . $product->quantity . "-" . $product->price . "|";
            }
            $generate_products_link .= "-" . $this->default_charge_method . "-" . $displayNode;
            // Invoice details the customer can change between attempts; a change needs a new payment page.
            $invoiceDetails = WC_PayPlus_Meta_Data::get_meta($order_id, '_billing_customer_other_id') . '|' . WC_PayPlus_Meta_Data::get_meta($order_id, '_billing_customer_invoice_name');
            if ($invoiceDetails !== '|') {
                $generate_products_link .= "|" . substr(md5($invoiceDetails), 0, 12);
            }
            return $generate_products_link;
        }
    }

    /**
     * @param $order
     * @param $checkChargemMethod
     * @return bool
     */
    public function payplus_check_all_product($order, $checkChargemMethod)
    {
        $items = $order->get_items(['line_item', 'fee', 'coupon']);
        if (count($items)) {
            foreach ($items as $item => $item_data) {
                if ($item_data->get_type() === 'coupon') {
                    continue;
                }
                $transactionTypeValue = get_post_meta($item_data['product_id'], 'payplus_transaction_type', true);
                if ($transactionTypeValue == $checkChargemMethod) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param $post_id
     * @param $fields
     * @return array|object|stdClass[]|null
     */
    public function payplus_get_posts_id($post_id = "", $fields = array())
    {
        global $wpdb;
        $post_id = !empty($post_id) ? intval($post_id) : null;
        $sql = "SELECT * FROM {$wpdb->posts}";

        $where = "";

        if ($post_id || !empty($fields)) {
            if ($post_id) {
                $where .= $wpdb->prepare(" ID = %d", $post_id);
            }
            if (!empty($fields)) {
                foreach ($fields as $key => $value) {
                    $where .= $where ? $wpdb->prepare(" AND %s = %s", sanitize_key($key), sanitize_text_field($value)) : $wpdb->prepare(" %s = %s ", $key, $value);
                }
            }
        }

        if ($where) {
            $sql .= " WHERE" . $where;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- SQL is built with prepared statements
        $posts = $wpdb->get_results($sql);

        return $posts;
    }

    /**
     * @param $external_recurring_id
     * @param $order_id
     * @return false|string
     */
    public function getRecurring($external_recurring_id, $order_id)
    {

        $billing_interval = WC_PayPlus_Meta_Data::get_meta($external_recurring_id, '_billing_interval', true);
        $billing_period = WC_PayPlus_Meta_Data::get_meta($external_recurring_id, '_billing_period', true);
        $external_recurring_payment['external_recurring_id'] = $external_recurring_id;
        $external_recurring_payment['external_recurring_charge_id'] = $order_id;

        if ($billing_period === "day") {
            $external_recurring_payment['external_recurring_type'] = 0;
            $external_recurring_payment['external_recurring_range'] = $billing_interval;
        } elseif ($billing_period === "week") {
            $external_recurring_payment['external_recurring_type'] = 1;
            $external_recurring_payment['external_recurring_range'] = $billing_interval;
        } elseif ($billing_period === "month") {
            $external_recurring_payment['external_recurring_type'] = 2;
            $external_recurring_payment['external_recurring_range'] = $billing_interval;
        } elseif ($billing_period === "year") {
            $external_recurring_payment['external_recurring_type'] = 2;
            $external_recurring_payment['external_recurring_range'] = $billing_interval * 12;
        }

        return wp_json_encode($external_recurring_payment);
    }

    /**
     * @param $order
     * @return false
     */
    public function getShippingMethod($order)
    {
        $shipping_method_data = false;
        $shipping_methods = $order->get_shipping_methods();
        if ($shipping_methods) {
            foreach ($shipping_methods as $shipping_method) {
                $shipping_method_data = $shipping_method->get_data();
                return $shipping_method_data;
            }
        }
        return $shipping_method_data;
    }

    /**
     * @param $count
     * @return string
     */
    public function payplus_get_space($count = 150)
    {
        return str_repeat("=", $count);
    }

    /**
     * @param $order_id
     * @return string
     */
    public function getDiscrptionUpPickup($order_id)
    {
        $jsondata = str_replace('\\"', '"', WC_PayPlus_Meta_Data::get_meta($order_id, 'pkps_json', true));
        $jsondata = preg_replace('/\\\"/', "\"", $jsondata);
        $jsondata = preg_replace('/\\\'/', "\'", $jsondata);
        $jsondata = json_decode($jsondata);
        $title = str_replace(["'", '"', "\n", "\\", '”'], '', $jsondata->title);
        $street = str_replace(["'", '"', "\n", "\\", '”'], '', $jsondata->street);
        $city = str_replace(["'", '"', "\n", "\\", '”'], '', $jsondata->city);
        $description = $title . " (" . $street . " ,$city )";
        return $description;
    }

    /**
     * @param $order_id
     * @return array
     */
    public function payplus_get_client_by_order_id($order_id)
    {
        $customer = [];
        $customerName = "";
        $order = wc_get_order($order_id);
        $cell_phone = str_replace(["'", '"', "\\"], '', $order->get_billing_phone());
        $address = trim(str_replace(["'", '"', "\\"], '', $order->get_billing_address_1() . ' ' . $order->get_billing_address_2()));
        $city = str_replace(["'", '"', "\\"], '', $order->get_billing_city());
        $postal_code = str_replace(["'", '"', "\\"], '', $order->get_billing_postcode());
        $customer_country_iso = $order->get_billing_country();
        $company = $order->get_billing_company();
        if (!empty($order->get_billing_email())) {
            $customer['email'] = $order->get_billing_email();
        }

        if ($this->exist_company && !empty($company)) {
            $customerName = $company;
        } else {
            if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                $customerName = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
            }
            if (!$customerName) {
                $customerName = $order->get_billing_company();
            } elseif ($order->get_billing_company()) {
                $customerName .= " (" . $order->get_billing_company() . ")";
            }
        }
        if (!empty($customerName)) {
            $customer['customer_name'] = $customerName;
        }

        // Add customer_name_invoice if it exists
        $customer_invoice_name = WC_PayPlus_Meta_Data::get_meta($order_id, '_billing_customer_invoice_name');
        if (!empty($customer_invoice_name)) {
            $customer['customer_name_invoice'] = $customer_invoice_name;
        }

        if ($cell_phone) {
            $customer['phone'] = $cell_phone;
        }
        if ($address) {
            $customer['address'] = $address;
        }
        if ($city) {
            $customer['city'] = $city;
        }
        if ($postal_code) {
            $customer['postal_code'] = $postal_code;
        }

        if ($customer_country_iso) {
            $customer['country_iso'] = $customer_country_iso;
        }

        // VAT Number Priority Logic for Payment Page:
        // 1. Customer "Other ID" field - HIGHEST PRIORITY (if customer filled this, always use it)
        // 2. Custom vat_number_field setting (if configured in gateway settings)
        // 3. Default _billing_vat_number - FALLBACK
        $customer_other_id = WC_PayPlus_Meta_Data::get_meta($order_id, '_billing_customer_other_id');
        if (!empty($customer_other_id)) {
            // Customer specified an alternative ID - use it (overrides all other settings)
            $customer['vat_number'] = $customer_other_id;
        } elseif ($this->vat_number_field && $order->get_meta($this->vat_number_field)) {
            // Use custom vat_number field if configured
            $customer['vat_number'] = $order->get_meta($this->vat_number_field);
        }

        if (intval($order->get_customer_id())) {
            $customer['customer_external_number'] = $order->get_customer_id();
        }
        return $customer;
    }

    /**
     * @param $order_id
     * @param $json
     * @return object
     */
    public function payplus_get_products_by_order_id($order_id, $json = true)
    {

        $order = wc_get_order($order_id);
        $allProductSku = "";
        $productsItems = array();
        $totalCartAmount = 0;
        $items = $order->get_items(['line_item', 'fee', 'coupon']);
        $wc_tax_enabled = (wc_tax_enabled());
        $isTaxIncluded = wc_prices_include_tax();
        $temptax = payplus_woocommerce_get_tax_rates($order);
        $tax = 1;
        $isAdmin = is_admin();
        if (is_numeric($temptax)) {
            $tax = 1 + ($temptax / 100);
        }

        foreach ($items as $item => $item_data) {
            if ($item_data->get_type() === 'coupon') {
                $couponName = str_replace(["'", '"', "\n", "\\", '”'], '', wp_strip_all_tags($item_data->get_name()));
                $allProductSku .= (empty($allProductSku)) ? " ( " . $couponName : ' , ' . $couponName;
                continue;
            }

            $discount = 0;
            $tempTaxValue = 0;
            $product = new WC_Product($item_data['product_id']);
            $dataArr = $item_data->get_data();
            $name = str_replace(["'", '"', "\n", "\\", '”'], '', wp_strip_all_tags($item_data['name']));
            $metaAll = wc_display_item_meta($item_data, array(
                'before' => '',
                'after' => '',
                'separator' => ' | ',
                'echo' => false,
                'autop' => false
            ));
            $quantity = ($item_data['quantity'] ? round($item_data['quantity'], $this->rounding_decimals) : '1');

            if ($item_data['type'] == "fee") {
                $productPrice = $item_data['line_total'];
                if ($this->rounding_decimals != 0 && $wc_tax_enabled) {
                    $productPrice += $item_data['total_tax'];
                }
                $productPrice = round($productPrice, $this->rounding_decimals);
                $totalCartAmount += ($productPrice);
            } else {
                if ($this->single_quantity_per_line == 'yes') {
                    $productPrice = $order->get_item_subtotal($item_data, $wc_tax_enabled, !$this->prevent_double_coupon_discount) * $quantity;
                    $productPrice = round($productPrice, $this->rounding_decimals);
                    $totalCartAmount += $productPrice;
                    $name .= ' ×  ' . $quantity;
                    $quantity = 1;
                } else {
                    if ($this->rounding_decimals == 0 && $wc_tax_enabled) {
                        $productPrice = $order->get_item_subtotal($item_data);
                    } else {
                        $productPrice = $order->get_item_subtotal($item_data, $wc_tax_enabled);
                    }
                    $productPrice = round($productPrice, $this->rounding_decimals);
                    if ($isAdmin && $item_data->get_subtotal() !== $item_data->get_total()) {
                        $discount = ($item_data->get_subtotal() - $item_data->get_total()) * $tax;
                        $discount = round($discount, $this->rounding_decimals);
                    }
                    $totalCartAmount += $productPrice * $quantity - $discount;
                }
            }
            //LearnPress
            if (get_class($item_data) === "WC_Order_Item_LP_Course") {
                $product = new WC_Product_LP_Course($item_data['product_id']);
                $productImageData = wp_get_attachment_image_src(WC_PayPlus_Meta_Data::get_meta($item_data['product_id'], '_thumbnail_id', true), 'full');
            } else {
                $product = new WC_Product($item_data['product_id']);
                $productImageData = wp_get_attachment_image_src($product->get_image_id(), 'full');
            }
            $productSKU = ($product->get_sku()) ? $product->get_sku() : $item_data['product_id'];

            if (!empty($dataArr['variation_id'])) {

                $product1 = new WC_Product_Variable($dataArr['product_id']);
                $variationsProduct = $product1->get_available_variations();
                if (count($variationsProduct)) {
                    $productSKU = ($variationsProduct[0]['sku']) ? $variationsProduct[0]['sku'] :
                        $variationsProduct[0]['variation_id'];
                }
            }

            $itemDetails = [
                'name' => $name,
                'barcode' => (string) $productSKU,
                'quantity' => ($quantity ? $quantity : '1'),
                'price' => round($productPrice, $this->rounding_decimals),
            ];

            if ($discount) {
                $itemDetails['discount_type'] = 'amount';
                $itemDetails['discount_value'] = $discount;
            }
            if ($productImageData && isset($productImageData[0])) {
                $itemDetails['image_url'] = $productImageData[0];
            }

            if (!empty($metaAll) && $this->send_variations) {
                $itemDetails['product_invoice_extra_details'] = str_replace(["'", '"', "\n", "\\"], '', wp_strip_all_tags($metaAll));
            }

            $itemDetails['vat_type'] = 0;

            if ($wc_tax_enabled) {
                $itemDetails['vat_type'] = $isTaxIncluded && $product->get_tax_status() === 'taxable' ? 0 : 1;
                $itemDetails['vat_type'] = $product->get_tax_status() === 'none' ? 2 : $itemDetails['vat_type'];
            }

            if ($this->change_vat_in_eilat) {
                $itemDetails['vat_type'] = $this->payplus_check_is_vat_eilat($order_id) ? 2 : 0;
            }

            if ($productPrice) {
                $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
            }
        }

        if ($this->rounding_decimals == 0 && $order->get_total_tax()) {
            $productPrice = round($order->get_total_tax(), $this->rounding_decimals);

            $itemDetails = [
                'name' => __("Round", "payplus-payment-gateway"),
                'quantity' => 1,
                'price' => $productPrice,
                'is_summary_item' => true,

            ];
            $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : (object) $itemDetails;
            $totalCartAmount += $productPrice;
        }

        // YourMoment Split Shipping
        if ($this->enableDevMode && (WC()->session && WC()->session->has_session())) {
            $shipping_splitted = WC()->session->get('shipping_splitted');
            // Handle the case where 'shipping_splitted' is null
            if (is_null($shipping_splitted)) {
                $shipping_splitted = false; // Or any default value you want to use
            }
        } else {
            $shipping_splitted = false; // No session or session not active
        }
        // YourMoment Split Shipping

        $shipping_methods = $order->get_shipping_methods();

        if ($shipping_methods && !$shipping_splitted) {
            foreach ($shipping_methods as $shipping_method) {
                $shipping_tax = 0;
                $shipping_method_data = $shipping_method->get_data();
                $shipping_total = $order->get_shipping_total();
                if ($this->rounding_decimals != 0 && $wc_tax_enabled) {
                    $shipping_tax = $order->get_shipping_tax();
                }
                $productPrice = $shipping_total + $shipping_tax;
                $productPrice = round($productPrice, $this->rounding_decimals);

                $description = "";
                if ($shipping_method_data['method_id'] === "woo-ups-pickups") {
                    $description = $this->getDiscrptionUpPickup($order_id);
                }

                $name = __('Shipping', 'payplus-payment-gateway') . ' - ' . str_replace(["'", '"', "\\"], '', $shipping_method_data['name']) . ' ' . $description;
                $itemDetails = [
                    'name' => $name,
                    'quantity' => 1,
                    'price' => $productPrice,
                ];
                $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
                $totalCartAmount += $productPrice;
            }
        }

        if ($this->enableDevMode) {
            // YourMoment Split Shipping
            if ($shipping_splitted) {
                $orderTotal = $order->get_total();
                if ($order->get_total_discount()) {
                    /* 
                    This condition runs when the shipping is splitted and the order has the discount applied.
                    -- What we did was to get the total shipping cost from the order total.
                        - We performed a calculation to get the total shipping cost from the order total
                        - Then we pushed the shipping price to the items array. 
                        - Once we got the total shipping cost, we added just the shipping cost to the total cart amount. 
                          The discount will be calculated by the payplus plugin itself.
                    */
                    $productCouponPrice = ($order->get_total_discount());
                    if ($this->rounding_decimals != 0 && $wc_tax_enabled) {
                        $productCouponPrice += $order->get_discount_tax();
                    }
                    $productCouponPrice = round($productCouponPrice, $this->rounding_decimals);
                    $shippingTC = number_format(($orderTotal + $productCouponPrice) - $totalCartAmount, 2, '.', '');

                    $itemDetails = [
                        'name' => __('Shipping', 'payplus-payment-gateway'),
                        'quantity' => 1,
                        'price' => round($shippingTC, $this->rounding_decimals),
                    ];
                    $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
                    $totalCartAmount += $shippingTC;
                }
                if ($totalCartAmount < $orderTotal) {
                    if (!$order->get_total_discount()) {
                        $productPrice = number_format($orderTotal - $totalCartAmount, 2, '.', '');
                        $itemDetails = [
                            'name' => __('Shipping', 'payplus-payment-gateway'),
                            'quantity' => 1,
                            'price' => $productPrice,
                        ];
                        $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
                        $totalCartAmount += $productPrice;
                    }
                }
            }
            // YourMoment Split Shipping
        }
        // coupons

        if (!$isAdmin && $order->get_total_discount()) {
            $productCouponPrice = ($order->get_total_discount());
            if ($this->rounding_decimals != 0 && $wc_tax_enabled) {
                $productCouponPrice += $order->get_discount_tax();
            }
            $productCouponPrice *= -1;
            $productCouponPrice = round($productCouponPrice, $this->rounding_decimals);

            $skipDuplicateCoupon = false;
            if ($this->prevent_double_coupon_discount) {
                $pendingGiftCardsTotal = 0.0;
                if (isset($this->pwGiftCardData) && isset($this->pwGiftCardData['gift_cards']) && is_array($this->pwGiftCardData['gift_cards'])) {
                    foreach ($this->pwGiftCardData['gift_cards'] as $giftCardAmt) {
                        $pendingGiftCardsTotal += round((float) $giftCardAmt, $this->rounding_decimals);
                    }
                }
                $yithGiftCards = $order->get_meta('_ywgc_applied_gift_cards');
                $yithAsFee = $order->get_meta('ywgc_gift_card_updated_as_fee');
                if ($yithGiftCards && $yithAsFee == false && is_array($yithGiftCards)) {
                    foreach ($yithGiftCards as $giftCardAmt) {
                        $pendingGiftCardsTotal += round((float) $giftCardAmt, $this->rounding_decimals);
                    }
                }

                $expectedBeforeGiftCards = round((float) $order->get_total() + $pendingGiftCardsTotal, $this->rounding_decimals);
                $diffWithoutCoupon = abs(round($totalCartAmount - $expectedBeforeGiftCards, $this->rounding_decimals));
                $diffWithCoupon = abs(round(($totalCartAmount + $productCouponPrice) - $expectedBeforeGiftCards, $this->rounding_decimals));
                $skipDuplicateCoupon = ($diffWithoutCoupon < $diffWithCoupon && $diffWithoutCoupon <= 1);
            }

            if ($skipDuplicateCoupon) {
                $this->payplus_add_log_all(
                    'payplus_process_payment',
                    sprintf(
                        'Order #%d: skipped duplicate coupon line (%s) because items sum (%s) already matches order total (%s).',
                        $order_id,
                        $productCouponPrice,
                        $totalCartAmount,
                        $expectedBeforeGiftCards
                    )
                );
            } else {
                $totalCartAmount += $productCouponPrice;

                $itemDetails = [
                    'name' => ($allProductSku) ? $allProductSku . " ) " : __('Discount coupons', 'payplus-payment-gateway'),
                    'barcode' => __('Discount coupons', 'payplus-payment-gateway'),
                    'quantity' => 1,
                    'price' => round($productCouponPrice, $this->rounding_decimals),
                ];
                $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
            }
        }

        if (isset($this->pwGiftCardData) && isset($this->pwGiftCardData['gift_cards']) && is_array($this->pwGiftCardData['gift_cards'])) {
            foreach ($this->pwGiftCardData['gift_cards'] as $giftCardId => $giftCard) {
                $priceGift = 0;
                $productPrice = -1 * ($giftCard);
                $allProductSku .= (empty($allProductSku)) ? " ( " . $giftCardId . ")" : ' , ' . $giftCardId;
                $priceGift += round($productPrice, $this->rounding_decimals);

                $itemDetails = [
                    'name' => __('PW Gift Card', 'payplus-payment-gateway'),
                    'barcode' => $giftCardId,
                    'quantity' => 1,
                    'price' => $priceGift,
                ];

                $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
                $totalCartAmount += $priceGift;
            }
        }

        $gift_cards = $order->get_meta('_ywgc_applied_gift_cards');
        $updated_as_fee = $order->get_meta('ywgc_gift_card_updated_as_fee');
        $priceGift = 0;
        $allProductSku = "";
        if ($gift_cards && $updated_as_fee == false) {

            foreach ($gift_cards as $key => $gift) {
                $productPrice = -1 * ($gift);
                $allProductSku .= (empty($allProductSku)) ? " ( " . $key : ' , ' . $key;
                $priceGift += round($productPrice, $this->rounding_decimals);
            }

            $itemDetails = [
                'name' => ($allProductSku) ? $allProductSku . " ) " : __('Discount coupons', 'payplus-payment-gateway'),
                'barcode' => __('Discount coupons', 'payplus-payment-gateway'),
                'quantity' => 1,
                'price' => $priceGift,
            ];
            $productsItems[] = ($json) ? wp_json_encode($itemDetails, JSON_UNESCAPED_UNICODE) : $itemDetails;
            $totalCartAmount += $priceGift;
        }

        $totalCartAmount = round($totalCartAmount, $this->rounding_decimals);

        $return = (object) ["productsItems" => $productsItems, 'amount' => $totalCartAmount];
        return $return;
    }

    /**
     * @param int $order_id
     * @return bool
     */
    public function payplus_check_is_vat_eilat($order_id)
    {
        $order = wc_get_order($order_id);
        $shippingMethod = $this->getShippingMethod($order);
        $cityShipping = trim($order->get_shipping_city());
        $isEilat = (is_array($this->keywords_eilat) && in_array($cityShipping, $this->keywords_eilat)) ? true : false;

        $isLocalPickup = isset($shippingMethod['method_id']) && $shippingMethod['method_id'] === 'local_pickup';

        // If Eilat customer with local pickup AND eilat_local_pickup_with_vat is enabled, do NOT exempt
        if ($isEilat && $isLocalPickup && $this->eilat_local_pickup_with_vat && !$this->is_local_pickup) {
            return false;  // Has VAT (not exempt)
        }

        if ($isEilat) {
            return true;  // VAT exempt
        }
        if ($this->is_local_pickup && $isLocalPickup) {
            return true;  // VAT exempt
        }
        return false;  // Has VAT
    }

    /**
     * @param int $order_id
     * @param bool $isAdmin
     * @param $token
     * @param $subscription
     * @param $custom_more_info
     * @return string
     */
    /**
     * Language code for PayPlus payment pages (e.g. he, en, ru).
     * Checkbox off: same as before — first segment of get_locale().
     * Checkbox on: displayed storefront language (Polylang / WPML / locale).
     *
     * @return string
     */
    public function get_payment_page_language_code()
    {
        // Unchecked: exact previous behavior.
        if (empty($this->send_payment_page_language)) {
            $langCode = explode('_', get_locale());
            return trim(strtolower($langCode[0]));
        }

        $code = null;

        // Prefer the displayed front language from multilingual plugins.
        if (function_exists('pll_current_language')) {
            $pll = pll_current_language('slug');
            if (is_string($pll) && $pll !== '') {
                $code = $pll;
            }
        }

        if (empty($code)) {
            $wpml = apply_filters('wpml_current_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML third-party filter.
            if (is_string($wpml) && $wpml !== '' && $wpml !== 'all') {
                $code = $wpml;
            }
        }

        if (empty($code)) {
            $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
            $parts = explode('_', str_replace('-', '_', (string) $locale));
            $code = $parts[0] ?? '';
        }

        $code = strtolower(trim((string) $code));
        if ($code === 'iw') {
            $code = 'he';
        }

        return $code !== '' ? $code : 'he';
    }

    public function generatePaymentLink($order_id, $isAdmin = false, $token = null, $subscription = false, $custom_more_info = '', $move_token = false, $options = [])
    {
        $order = wc_get_order($order_id);
        $language_code = $this->get_payment_page_language_code();
        $customer_country_iso = $order->get_billing_country();
        $totallCart = round($order->get_total(), $this->rounding_decimals);

        $shippingMethod = $this->getShippingMethod($order);
        $customer = $this->payplus_get_client_by_order_id($order_id);
        if (!$this->send_products) {
            $objectProducts = $this->payplus_get_products_by_order_id($order_id);
        }

        $Customer = (count($customer)) ? '"customer":' . wp_json_encode($customer, JSON_UNESCAPED_UNICODE) . "," : "";
        $payloadCustomer = count($customer) ? $customer : "";
        $returnUrl = add_query_arg('wc-api', 'payplus_gateway', $this->get_return_url($order));
        $redirectSuccess = ($isAdmin) ? $this->response_url . "&paymentPayPlusDashboard=" . $this->payplus_generate_key_dashboard . "&_wpnonce=" . wp_create_nonce('payload_link') : $this->response_url . "&success_order_id=$order_id&pp_rt=" . WC_PayPlus_Statics::return_token($order) . "&_wpnonce=" . wp_create_nonce('payload_link');
        $setInvoice = '';
        $payingVat = '';
        $invoiceLanguage = '';
        $addChargeLine = '';
        if ($subscription) {
            $addChargeLine = '"charge_method": 1,';
            $chargeMethod = 1;
        } else if ($this->settings['transaction_type'] != "0") {
            $addChargeLine = '"charge_method": ' . $this->settings['transaction_type'] . ',';
            $chargeMethod = intval($this->settings['transaction_type']);
        }
        if (!$subscription && $this->add_product_field_transaction_type) {
            if ($this->payplus_check_all_product($order, "2")) {
                $addChargeLine = '"charge_method": 2,';
                $chargeMethod = 2;
            } elseif ($this->payplus_check_all_product($order, "1")) {
                $addChargeLine = '"charge_method": 1,';
                $chargeMethod = 1;
            }
        }

        if ($this->invoice_api->payplus_get_invoice_enable()) {
            $flagInvoice = 'false';
            $setInvoice = '"initial_invoice": ' . $flagInvoice . ',';
            $initialInvoice = false;
        } elseif ($this->initial_invoice == "1") {
            $flagInvoice = 'true';
            $setInvoice = '"initial_invoice": ' . $flagInvoice . ',';
            $initialInvoice = true;
        } elseif ($this->initial_invoice == "2") {
            $flagInvoice = 'false';
            $setInvoice = '"initial_invoice": ' . $flagInvoice . ',';
            $initialInvoice = false;
        }
        if ($this->paying_vat_all_order == "yes") {
            $payingVat = '"paying_vat": true,';
            $paying_vat = true;
        }
        // Paying Vat & Invoices
        if ($this->paying_vat == "0") {
            $payingVat = '"paying_vat": true,';
            $paying_vat = true;
        } else if ($this->paying_vat == "1") {
            $payingVat = '"paying_vat": false,';
            $paying_vat = false;
        } else if ($this->paying_vat == "2") {
            if (trim(strtolower($customer_country_iso)) != trim(strtolower($this->paying_vat_iso_code))) {
                $payingVat = '"paying_vat": false,';
                $paying_vat = false;
                if (!empty($this->foreign_invoices_lang)) {
                    $invoiceLanguage = '"invoice_language": "' . strtolower($this->foreign_invoices_lang) . '",';
                    $invoiceLang = strtolower($this->foreign_invoices_lang);
                }
            } else {
                $payingVat = '"paying_vat": true,';
                $paying_vat = true;
            }
        }
        if ($this->change_vat_in_eilat) {
            if ($this->payplus_check_is_vat_eilat($order_id)) {
                $payingVat = '"paying_vat": false,';
                $paying_vat = false;
            }
        }

        $this->default_charge_method = ($this->default_charge_method) ?: 'credit-card';
        $this->default_charge_method = isset($options['chargeDefault']) ? $options['chargeDefault'] : $this->default_charge_method;

        $bSaveToken = true;

        $hideOtherChargeMethods = (isset($this->hide_other_charge_methods) && $this->hide_other_charge_methods === '1') ? 'true' : 'false';

        if (in_array($this->default_charge_method, CLUB_CARD)) {
            $hideOtherChargeMethods = 'false';
        }

        $hideOtherChargeMethods = isset($options['hideOtherPayments']) ? $options['hideOtherPayments'] : $hideOtherChargeMethods;
        $hideOtherChargeMethods = $this->default_charge_method === 'multipass' ? 'false' : $hideOtherChargeMethods;

        if (isset($options['isSubscriptionOrder']) && $options['isSubscriptionOrder']) {
            $hideOtherChargeMethods = 'true';
            $this->default_charge_method = 'credit-card';
        }

        $callback = get_site_url(null, '/?wc-api=callback_response&_wpnonce=' . $this->_wpnonce);

        $post = $this->payplus_get_posts_id("", array("post_parent" => $order_id));
        $external_recurring_payment = "";
        if ($post && $post[0]->post_type === "shop_subscription") {
            $external_recurring_id = $post[0]->ID;
            $external_recurring_payment = '"external_recurring_payment":' . $this->getRecurring($external_recurring_id, $order_id) . ",";
        } elseif ($subscription) {

            $external_recurring_id = WC_PayPlus_Meta_Data::get_meta($order_id, '_subscription_renewal', true);
            $external_recurring_payment = '"external_recurring_payment":' . $this->getRecurring($external_recurring_id, $order_id) . ",";
        }
        $json_move_token = "";
        if ($move_token) {
            $json_move_token = ',"move_token": true';
            $moveToken = true;
        }

        $totalCartAmount = $objectProducts->amount;
        $secure3d = (isset($token) && $token !== null) ? '"secure3d": {"activate":false},' : "";
        $secure3D = isset($token) && $token !== null ? ["activate" => false] : "";
        $tokenPayload = $token ? (is_object($token) ? $token->get_token() : $token) : "";
        $hidePaymentFields = $this->hide_payments_field > 0 ? ($this->hide_payments_field == 1 ? true : false) : "";
        $addData = $this->send_add_data ? $order_id : "";

        if ((isset($this->settings['non_voucher_minimum_amount']) && $this->settings['non_voucher_minimum_amount'] === "yes")) {
            $shipping_total = $order->get_shipping_total();
            $shipping_tax = $order->get_shipping_tax();
            $delivery_price = $shipping_total + $shipping_tax;
            $payload['non_voucher_minimum_amount'] = $delivery_price;
        }

        $payload['payment_page_uid'] = $this->payment_page_id;
        $payload['charge_method'] = $chargeMethod;
        $payload['expiry_datetime'] = "30";
        $payload['hide_other_charge_methods'] = $hideOtherChargeMethods === 'true' ? true : false;
        $payload['language_code'] = $language_code;
        $payload['refURL_success'] = $redirectSuccess . '&charge_method=' . $this->default_charge_method;
        $payload['refURL_failure'] = $this->response_error_url;
        $payload['refURL_callback'] = $callback;
        $payload['charge_default'] = $this->default_charge_method;
        isset($paying_vat) ? $payload['paying_vat'] = $paying_vat : $payload['paying_vat'] = true;
        $payload['customer'] = $payloadCustomer;
        !$this->send_products ? $payload['items'] = array_map('json_decode', $objectProducts->productsItems) : null;
        !empty($tokenPayload) ? $payload['token'] = $tokenPayload : null;
        !empty($secure3D) ? $payload['secure3d'] = $secure3D : null;
        !$this->send_products ? $payload['amount'] = $totalCartAmount : $payload['amount'] = $totallCart;
        $payload['currency_code'] = $order->get_currency();
        $payload['sendEmailApproval'] = $this->sendEmailApproval == 1 ? true : false;
        $payload['sendEmailFailure'] = $this->sendEmailFailure == 1 ? true : false;
        $payload['create_token'] = $bSaveToken ? true : false;
        isset($initialInvoice) ? $payload['initial_invoice'] = $initialInvoice : null;
        isset($invoiceLang) ? $payload['invoice_language'] = $invoiceLang : null;
        !empty($external_recurring_payment) ? $payload['external_recurring_payment'] = json_decode($this->getRecurring($external_recurring_id, $order_id), true) : null;
        !empty($addData) ? $payload['add_data'] = (string) $addData : null;
        $this->hide_payments_field > 0 ? $payload['hide_payments_field'] = $hidePaymentFields : null;
        $this->hide_identification_id > 0 ? $payload['hide_identification_id'] = ($this->hide_identification_id == 1 ? true : false) : null;
        $payload['more_info'] = $custom_more_info ? (string)$custom_more_info : (string)$order_id;
        $move_token ? $payload['move_token'] = true : null;
        $payload['more_info_4'] = PAYPLUS_VERSION;

        $legacyPayload = '{
            "payment_page_uid": "' . $this->payment_page_id . '",
            ' . $addChargeLine . '
            "expiry_datetime": "30",
            "hide_other_charge_methods": ' . $hideOtherChargeMethods . ',
            "language_code": "' . $language_code . '",
            "refURL_success": "' . $redirectSuccess . '&charge_method=' . $this->default_charge_method . '",
            "refURL_failure": "' . $this->response_error_url . '",
            "refURL_callback": "' . $callback . '",
            "charge_default":"' . $this->default_charge_method . '",
            ' . $payingVat . $Customer
            . (!$this->send_products ? '
            "items": [
                ' . implode(",", $objectProducts->productsItems) . '
            ],' : '') . '
            ' . ($token ? '"token" : "' . (is_object($token) ? $token->get_token() : $token) . '",' : '') . '
            ' . $secure3d . '
            "amount": ' . ($this->send_products ? $totallCart : $totalCartAmount) . ',
            "currency_code": "' . $order->get_currency() . '",
            "sendEmailApproval": ' . ($this->sendEmailApproval == 1 ? 'true' : 'false') . ',
            "sendEmailFailure": ' . ($this->sendEmailFailure == 1 ? 'true' : 'false') . ',
            "create_token": ' . ($bSaveToken ? 'true' : 'false') . ',
            ' . $setInvoice . '
            ' . $invoiceLanguage
            . $external_recurring_payment
            . ($this->send_add_data ? '"add_data": "' . $order_id . '",' : '') . '
            ' . ($this->hide_payments_field > 0 ? '"hide_payments_field": ' . ($this->hide_payments_field == 1 ? 'true' : 'false') . ',' : '') . '
            ' . ($this->hide_identification_id > 0 ? '"hide_identification_id": ' . ($this->hide_identification_id == 1 ? 'true' : 'false') . ',' : '') . '
            "more_info": "' . ($custom_more_info ? $custom_more_info : $order_id) . '"' .
            $json_move_token . '}';
        $payloadArray = json_decode($legacyPayload, true);
        $payloadArray['more_info_4'] = PAYPLUS_VERSION;

        // $this->payplus_add_log_all("generate_payment_link_refactor_log", "New payload: \n" . wp_json_encode($payload) . "\n");
        // $this->payplus_add_log_all("generate_payment_link_refactor_log", "Legacy payload: \n" . wp_json_encode($payloadArray) . "\n");

        $this->useLegacyPayload ? $payload = wp_json_encode($payloadArray, JSON_UNESCAPED_UNICODE) : $payload = wp_json_encode($payload, JSON_UNESCAPED_UNICODE);
        return $payload;
    }


    /**
     * @param $order_id
     * @param $check_payplus_generate_products_link
     * @return bool
     * @throws Exception
     */
    public function checkPayemntPageTime($order_id, $check_payplus_generate_products_link)
    {
        $date = new DateTime();
        $payplus_generate_products_link = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_generate_products_link', true);
        $dateLink = new DateTime(WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_time_link', true));
        $interval = $dateLink->diff($date);

        if ($interval->i < 30 && $interval->h == 0) {
            if ($payplus_generate_products_link === $check_payplus_generate_products_link) {
                return true;
            }
        }
        return false;
    }

    // receipt page - iframe or redirect

    /**
     * @param $order_id
     * @param $token
     * @param $subscription
     * @param $custom_more_info
     * @param $subscription_amount
     * @param $inline
     * @return false|mixed|void
     * @throws Exception
     */
    public function receipt_page($order_id, $token = null, $subscription = false, $custom_more_info = '', $subscription_amount = 0, $inline = false, $move_token = false)
    {
        $order = wc_get_order($order_id);
        $handle = 'payplus_process_payment_receipt_page';
        $handle .= ($subscription) ? '_subscription' : '';
        $date = new DateTime();
        $dateNow = $date->format('Y-m-d H:i');

        if ($token) {
            $this->payplus_add_log_all($handle, 'Token has been used order (' . $order_id . ')');
        }
        if ($subscription && !$token) {
            $this->payplus_add_log_all($handle, '--- Token is empty or invalid - exit ---', 'error');
            $this->payplus_add_log_all($handle, '', 'space');
            return false;
        }

        $payplus_payment_page_link = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_payment_page_link', true);
        $objectProducts = $this->payplus_get_products_by_order_id($order_id);
        $check_payplus_generate_products_link = $this->payplus_generate_products_link($objectProducts->productsItems, $order_id);

        if ($payplus_payment_page_link) {
            if ($this->checkPayemntPageTime($order_id, $check_payplus_generate_products_link)) {
                if ($token || $inline) {
                    return (object) ['data' => (object) ['payment_page_link' => $payplus_payment_page_link]];
                }
                $this->get_payment_page($payplus_payment_page_link);
                return;
            }
        }
        $this->payplus_add_log_all($handle, 'New Payment Process Fired (' . $order_id . ')');

        $isSubscriptionOrder = false;
        if (is_checkout()) {
            foreach (WC()->cart->get_cart() as $cart_item) {
                if (get_class($cart_item['data']) === "WC_Product_Subscription" || get_class($cart_item['data']) === "WC_Product_Subscription_Variation") {
                    $isSubscriptionOrder = true;
                    break;
                }
            }
        }


        // In redirect / iframe-next-page mode, receipt_page() runs in a new HTTP request
        // where the pwgc_redeeming_session_data filter never fires, so $this->pwGiftCardData
        // is null. Restore it from the order meta that was saved during process_payment().
        if (empty($this->pwGiftCardData)) {
            $saved_gift_cards = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_pw_gift_cards');
            if (!empty($saved_gift_cards)) {
                $this->pwGiftCardData = json_decode($saved_gift_cards, true);
            }
        }

        $options = $isSubscriptionOrder ? ['isSubscriptionOrder' => true] : [];
        $payload = $this->generatePaymentLink($order_id, false, $token, $subscription, $custom_more_info, $move_token, $options);
        WC_PayPlus_Meta_Data::update_meta($order, ['payplus_payload' => $payload]);
        $this->payplus_add_log_all($handle, 'Payload data before Sending to PayPlus');
        $this->payplus_add_log_all($handle, wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $response = WC_PayPlus_Statics::payPlusRemote($this->payment_url, $payload);

        if (is_wp_error($response)) {
            $this->payplus_add_log_all($handle, wp_json_encode($response));
        } else {
            $res = json_decode(wp_remote_retrieve_body($response));

            if (isset($res->data)) {
                try {
                    if (property_exists($res->data, 'page_request_uid')) {
                        $metaToSave = ['payplus_page_request_uid' => $res->data->page_request_uid];

                        // Save the metadata that checkPayemntPageTime() needs to detect
                        // an already-created page on subsequent calls (within 30 min, same products).
                        // Without these, the guard at line 3056 is dead code and every call
                        // creates a duplicate page request.
                        if (property_exists($res->data, 'payment_page_link') && $this->validateUrl($res->data->payment_page_link)) {
                            $metaToSave['payplus_payment_page_link']        = $res->data->payment_page_link;
                            $metaToSave['payplus_time_link']                = $dateNow;
                            $metaToSave['payplus_generate_products_link']   = $check_payplus_generate_products_link;
                        }

                        WC_PayPlus_Meta_Data::update_meta($order, $metaToSave);
                        WC_PayPlus_Meta_Data::append_pruid_history($order, $res->data->page_request_uid, 'main_gateway');
                    }
                } catch (Exception $e) {
                    // Translators: %s is the error message retrieved from the exception.
                    $error_message = sprintf(__('An error occurred: %s', 'payplus-payment-gateway'), $e->getMessage());
                    $wp_error = new WP_Error('payplus_update_meta_error', $error_message);
                    // Display or log the error as needed
                    wp_die(esc_html($wp_error));
                }
            } else {
                // Log the full response for debugging
                $this->payplus_add_log_all($handle, 'ERROR: Payment page failed to load - $res->data not found');
                $this->payplus_add_log_all($handle, 'Full response object: ' . wp_json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                $this->payplus_add_log_all($handle, 'Response body: ' . wp_remote_retrieve_body($response));
                $this->payplus_add_log_all($handle, 'Response code: ' . wp_remote_retrieve_response_code($response));

                $response_code = wp_remote_retrieve_response_code($response);
                $response_body = wp_remote_retrieve_body($response);

                $error_message = __('Error: The payment page failed to load – please check your page uid and domain settings.', 'payplus-payment-gateway');
                $error_message .= '<br/><br/><strong>Response Details:</strong><br/>';
                $error_message .= 'Response Code: ' . $response_code . '<br/>';

                if (isset($res->results)) {
                    $error_message .= 'Status: ' . (isset($res->results->status) ? $res->results->status : 'N/A') . '<br/>';
                    $error_message .= 'Message: ' . (isset($res->results->description) ? $res->results->description : 'N/A') . '<br/>';
                }

                $error_message .= '<br/><strong>Full Response:</strong><br/>';
                if ($res !== null) {
                    $error_message .= '<pre>' . esc_html(wp_json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) . '</pre>';
                } elseif (!empty($response_body)) {
                    $error_message .= '<pre>' . esc_html($response_body) . '</pre>';
                } else {
                    $error_message .= '<pre>' . esc_html__('Empty response from PayPlus API', 'payplus-payment-gateway') . '</pre>';
                }

                wc_add_notice($error_message, 'error');

                return;
            }

            // this is when display mode is iframe on the same page,popup iframe or token //
            if ($token || $inline) {
                return $res;
            }

            // this is when display mode is redirect or next page iframe //
            if (isset($res->data->payment_page_link) && $this->validateUrl($res->data->payment_page_link)) {
                $this->payplus_add_log_all($handle, wp_json_encode($res), "\n Response: completed");
                $this->payplus_add_log_all($handle, 'WS Redirecting to Page: ' . $res->data->payment_page_link . "\n" . $this->payplus_get_space());
                $this->get_payment_page($res->data->payment_page_link);
            } else {
                $this->payplus_add_log_all($handle, wp_json_encode($response), 'error');
                echo esc_html__('Something went wrong with the payment page', 'payplus-payment-gateway') . '<hr /><b>Error:</b> ' . esc_html(is_array($response) ? $response['body'] : $response->body);
            }
        }
    }

    // get payment page - iframe or redirect

    /**
     * @param $res
     * @return void
     */
    public function get_payment_page($res)
    {
        $settings = get_option('woocommerce_payplus-payment-gateway_settings', []);
        if (!empty($settings['prevent_double_render']) && $settings['prevent_double_render'] === 'yes') {
            static $already_rendered = false;
            if ($already_rendered) {
                return;
            }
            $already_rendered = true;
        }

        if (!$this->display_mode || $this->display_mode == 'default') {
            $mainPluginOptions = get_option('woocommerce_payplus-payment-gateway_settings');
            $this->display_mode = ($mainPluginOptions['display_mode'] ?: 'redirect');
            $this->iframe_height = ($this->iframe_height ?: 600);
        }
        if ($this->display_mode == 'iframe') {
            $this->iframe_height !== "600" ? $iframeHeight = $this->iframe_height . 'px' : $iframeHeight = '75vh';
            echo "<form name='pp_iframe' target='payplus-iframe' method='GET' action='" . esc_url($res) . "'></form>";
            // Use viewport units on desktop, but revert to old settings on mobile
            if (wp_is_mobile()) {
                echo "<iframe  allowpaymentrequest id='pp_iframe' name='payplus-iframe' style='width: 100%; height: " . esc_attr($iframeHeight) . "; border: 0;'></iframe>";
            } else {
                echo "<iframe  allowpaymentrequest id='pp_iframe' name='payplus-iframe' style='width: 70vw; height: " . esc_attr($iframeHeight) . "; border: 0;'></iframe>";
            }
        } else {
            echo "<form id='pp_iframe' name='pp_iframe' method='GET' action='" . esc_url($res) . "'></form>";
        }
        echo '<script type="text/javascript">(function() { var iframe = document.getElementById("pp_iframe"); if (iframe) { iframe.style.display = "block"; if (document.pp_iframe) { document.pp_iframe.submit(); } } })();</script>';
    }


    /**
     * @param $url
     * @return bool
     */
    public function validateUrl($url = null)
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        } else {
            return true;
        }
    }

    /**
     * @param $response
     * @return array
     */
    public function set_arrangement_callback($response)
    {

        $data['transaction_uid'] = $response['transaction']['uid'] ?? null;
        $data['voucher_id'] = $response['transaction']['voucher_number'] ?? null;
        $data['token_uid'] = $response['data']['card_information']['token'] ?? null;
        $data['type'] = $response['transaction_type'] ?? null;
        $data['order_id'] = $response['transaction']['more_info'] ?? null;
        $data['status_code'] = $response['transaction']['status_code'] ?? null;
        $data['number'] = $response['transaction']['number'] ?? null;
        $data['expiry_year'] = $response['data']['card_information']['expiry_year'] ?? null;
        $data['expiry_month'] = $response['data']['card_information']['expiry_month'] ?? null;
        $data['four_digits'] = $response['data']['card_information']['four_digits'] ?? null;
        // $data['clearing_name'] = $response['data']['card_information']['clearing_id'] ?
        //     $this->payplus_get_clearing_companies($response['data']['card_information']['clearing_id']) : null;
        $issuer_id = $response['data']['card_information']['issuer_id'];
        $data['issuer_id'] = $issuer_id ? $issuer_id : null;
        // $data['issuer_name'] = $issuer_id ? $this->payplus_get_issuers_companies($issuer_id) : null;
        $brand_id = $response['data']['card_information']['brand_id'];
        $data['brand_id'] = $brand_id ?? null;
        // $data['brand_name'] = $brand_id ? $this->payplus_get_brands_list($brand_id) : null;
        $data['approval_num'] = $response['transaction']['approval_number'] ?? null;
        $data['credit_terms'] = $response['transaction']['credit_terms'] ?? null;
        $data['currency'] = $response['transaction']['currency'] ?? null;
        $data['number_of_payments'] = $response['transaction']['payments']['number_of_payments'] ?? null;
        $data['secure3D_tracking'] = $response['transaction']['secure3D']['tracking'] ?? null;
        $data['status'] = $response['transaction']['secure3D']['status'] ?? null;
        $data['voucher_num'] = $response['transaction']['voucher_number'] ?? null;
        $data['more_info'] = $response['transaction']['more_info'] ?? null;
        $data['alternative_method_name'] = $response['transaction']['alternative_method_name'] ?? null;
        $data['amount'] = $response['transaction']['amount'] ?? null;
        // Callback has no top-level `method`. Club/alternative payments only send
        // alternative_method_name (e.g. multipass). Without this, updateMetaData
        // defaults method to credit-card and Invoice+ prints "Other".
        if (!empty($data['alternative_method_name'])) {
            $data['method'] = $data['alternative_method_name'];
        }
        return $data;
    }

    /**
     * @param $userAgent
     * @return bool
     */
    public function get_check_user_agent($userAgent = 'PayPlus')
    {
        $handle = 'payplus_callback';
        if (isset($_SERVER['HTTP_USER_AGENT']) && sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) != $userAgent) {
            $this->payplus_add_log_all($handle, sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 'error');
            return true;
        }
        return false;
    }
    // check ipn response
    /**
     * @return false|void
     */
    public function callback_response_hash()
    {
        // SECURITY FIX: this is a signing oracle - require manage_woocommerce capability
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Forbidden', '', array('response' => 403));
        }
        $json = file_get_contents('php://input');
        $payplusGenHash = base64_encode(hash_hmac('sha256', $json, $this->secret_key, true));
        die(esc_html($payplusGenHash));
    }
    /**
     * @return false|void
     */
    public function legacy_callback_response($order_id, $json = false)
    {

        global $wpdb;
        $order = wc_get_order($order_id);
        if (!$json) {
            $json = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_callback_response');
        }
        $payPlusResponse = WC_PayPlus_Meta_Data::get_meta($this->skipRepeatedPaymentChecks ? $this->getFreshOrder($order_id) : $order_id, 'payplus_response');
        $response = json_decode($json, true);
        $indexRow = 0;
        $tblname = $wpdb->prefix . 'payplus_payment_process';
        $tblname = esc_sql($tblname);
        $datetime = current_datetime();
        $LocalTime = $datetime->format('Y-m-d H:i:s');
        if ($order) {
            $orderStatus = $order->get_status();
            $orderStatusNote = $orderStatus === 'processing' ? 'Order is on processing status!' : $orderStatus;
            $this->payplus_add_log_all(
                'payplus_callback_secured',
                "Order # $order_id
                Time: $this->current_time
                IsraelTime: $LocalTime
                Order: $order_id
                Order Status note: $orderStatusNote 
                Order Status: $orderStatus
                Transaction Type: {$response['transaction_type']}
                Find the PayPlus Transaction Callback inside the order itself."
            );

            $transactionUid = sanitize_text_field($response['transaction']['uid']);
            $status_code = sanitize_text_field($response['transaction']['status_code']);

            if ($this->skipRepeatedPaymentChecks) {
                $this->payplusLogSkipRepeatedChecks(
                    $order_id,
                    'callback',
                    "first PayPlus check (payplusIpn) - payment data in database: " . (empty($payPlusResponse) ? 'none' : 'saved')
                        . " | callback transaction: $transactionUid, status_code: $status_code => "
                        . (empty($payPlusResponse) ? ($status_code === '000' ? 'checking with PayPlus' : 'not needed (status_code is not 000)') : 'skipped (already saved by another process)')
                );
            }

            if (empty($payPlusResponse)) {
                if ($status_code === "000") {
                    $this->payplus_add_log_all(
                        'payplus_callback_secured',
                        'Running standard payPlusIpn function to retrieve the payment details.'
                    );
                    $PayPlusAdminPayments = new WC_PayPlus_Admin_Payments;
                    $_wpnonce = wp_create_nonce('_wp_payplusIpn');
                    $PayPlusAdminPayments->payplusIpn($order_id, $_wpnonce, false, false, false);
                }
            }

            $this->payplus_add_log_all(
                'payplus_callback_secured',
                "$order_id - Doing database query now, status_code: $status_code"
            );

            $result = $wpdb->get_results($wpdb->prepare(
                "SELECT id as rowId, count(*) as rowCount, count_process, function_begin FROM {$wpdb->prefix}payplus_payment_process WHERE order_id = %d AND status_code = %s",
                $order_id,
                $status_code
            ));
            $result = $result[$indexRow];
            if (!$result->rowCount) {
                $wpdb->insert(
                    $tblname,
                    array(
                        'order_id' => $order_id,
                        'function_begin' => 'callback_response',
                        'status_code' => $status_code,
                        'count_process' => 1,
                    ),
                    array(
                        '%d', // order_id
                        '%s', // function_begin
                        '%s', // status_code
                        '%d', // count_process
                    )
                );

                if ($order->get_status() === "pending" || $order->get_status() === "failed") {
                    $this->payplus_add_log_all('payplus_callback_secured', "$order_id - Order status is {$order->get_status()} - we are in legacy callback response - updating order status");
                    $dataInsert = array(
                        'order_id' => $order_id,
                        'status' => sanitize_text_field($order->get_status()),
                        'create_at_refURL_callback' => current_time('Y-m-d H:i:s'),
                    );
                    $handle = 'payplus_callback';
                    $data = $this->set_arrangement_callback($response);
                    $this->payplus_add_log_all($handle, 'Fired  (' . $order_id . ')');
                    $this->payplus_add_log_all($handle, 'more_info: ' . sanitize_text_field($data['order_id']));
                    $this->payplus_add_log_all($handle, wp_json_encode($response), 'before-payload');

                    $response = $response ?: [];
                    $data = $data ?: [];

                    $inData = array_merge($data, $response);
                    $this->payplus_add_log_all($handle, wp_json_encode($inData), 'completed');
                    $this->payplus_add_log_all($handle, 'more_info' . sanitize_text_field($inData['order_id']));
                    $page_request_uid = sanitize_text_field($inData['transaction']['payment_page_request_uid']);
                    $transaction_uid = sanitize_text_field($inData['transaction']['uid']);

                    if (!empty($page_request_uid)) {
                        $payload['payment_request_uid'] = $page_request_uid;
                    } elseif (!empty($transaction_uid)) {
                        $payload['transaction_uid'] = $transaction_uid;
                    } else {
                        $payload['more_info'] = $order_id;
                    }
                    $payload['related_transaction'] = true;
                    $payload = wp_json_encode($payload);
                    $this->payplus_add_log_all($handle, wp_json_encode($payload), 'payload');
                    $alreadyProcessed = false;
                    if ($this->skipRepeatedPaymentChecks && $transaction_uid !== '') {
                        $savedOrder = $this->getFreshOrder($order_id);
                        $savedProcessed = $savedOrder && !empty($savedOrder->get_meta('payplus_print_log', true));
                        $savedTransactionUid = $savedOrder ? (string) $savedOrder->get_meta('payplus_transaction_uid', true) : '';
                        $alreadyProcessed = $savedProcessed && $savedTransactionUid === $transaction_uid;
                        $this->payplusLogSkipRepeatedChecks(
                            $order_id,
                            'callback',
                            'second PayPlus check (requestPayPlusIpn) - order in database: status ' . ($savedOrder ? $savedOrder->get_status() : '-')
                                . ', fully processed: ' . ($savedProcessed ? 'yes' : 'no')
                                . ", saved transaction: " . ($savedTransactionUid !== '' ? $savedTransactionUid : '-')
                                . " | callback transaction: $transaction_uid => "
                                . ($alreadyProcessed ? 'skipped (same transaction already verified and processed)' : ($savedProcessed ? 'checking with PayPlus (different transaction)' : 'checking with PayPlus (not processed yet)'))
                        );
                    } elseif ($this->skipRepeatedPaymentChecks) {
                        $this->payplusLogSkipRepeatedChecks($order_id, 'callback', 'second PayPlus check - callback has no transaction uid => checking with PayPlus');
                    }
                    if (!$alreadyProcessed) {
                        $this->requestPayPlusIpn($payload, $inData, 1, $handle);
                    }
                } elseif ($this->skipRepeatedPaymentChecks) {
                    $this->payplusLogSkipRepeatedChecks($order_id, 'callback', "second PayPlus check not needed - order status is '{$order->get_status()}' (not pending/failed), same as before this option");
                }
            } else {
                if ($this->skipRepeatedPaymentChecks) {
                    $this->payplusLogSkipRepeatedChecks($order_id, 'callback', "second PayPlus check not needed - repeat callback for status_code $status_code (count " . (intval($result->count_process) + 1) . '), same as before this option');
                }
                $countProcess = intval($result->count_process);
                $rowId = intval($result->rowId);
                $wpdb->update(
                    $tblname,
                    array(
                        'count_process' => $countProcess + 1,
                    ),
                    array(
                        'id' => $rowId,
                    ),
                    array('%d'),
                    array('%d')
                );
            }

            if ($this->callback_addr && $this->allowSendCallBack) {
                $url = $this->callback_addr;
                // Set up the request arguments
                $args = array(
                    'body'        => $json,
                    'headers'     => array('Content-Type' => 'application/json'),
                    'method'      => 'POST',
                    'blocking'    => false, // Allows asynchronous (non-blocking) request
                );

                // Send the request
                wp_remote_post($url, $args);
            }
        }
    }


    /**
     * @param $order_id
     * @param $order
     * @param $layout
     * @return void
     */
    public function logOrderBegin($order_id, $layout = 'ipn')
    {
        $handle = 'payplus_callback_begin';
        $order = wc_get_order($order_id);
        $textLog = "";
        if ($order) {
            $textLog = "status: " . $order->get_status() . " , ";
            $this->payplus_add_log_all($handle, 'New ' . $layout . ' Fired (' . $order_id . ')');
            $textLog .= "order_validated : " . WC_PayPlus_Meta_Data::get_meta($order_id, 'order_validated', true) . " , ";
            $textLog .= "status_code : " . WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_status_code', true) . " , ";
            $textLog .= "payplus_transaction_uid : " . WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_transaction_uid', true);
            $this->payplus_add_log_all($handle, $textLog);
            $this->payplus_add_log_all($handle, '', 'space');
        }
    }

    /**
     * @param $order_id
     * @param $order
     * @return bool
     */
    public function checkOrderBegin($order_id, $order)
    {
        if (($order && $order->get_status() != "pending")
            || WC_PayPlus_Meta_Data::get_meta($order_id, 'order_validated', true) == '1'
            || !empty(WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_transaction_uid', true))
        ) {
            return true;
        }
        return false;
    }

    /**
     * @param $order
     * @param $data
     * @return bool
     */
    public function checkOrderBeginData($order, $data)
    {
        $handle = 'payplus_process_payment';
        if (!isset($data['transaction_uid']) && !isset($data['order_id']) || $order === false) {
            $this->payplus_add_log_all($handle, 'IPN Error: missing Order ID, missing Voucher Number / Transaction UID or order not exists', 'error');
            return true;
        }
        return false;
    }

    /**
     * @param $data
     * @return bool|WC_Order|WC_Order_Refund|null
     */
    public function validateOrder($data)
    {

        $handle = 'payplus_process_payment_validate_order';
        $order_id = trim($data['order_id']);
        $status_code = trim($data['status_code']);
        $order = wc_get_order($order_id);
        $rowOrder = $this->invoice_api->payplus_get_payments($order_id);
        if (count($rowOrder) && $rowOrder[0]->status_code == $status_code) {
            $this->payplus_add_log_all($handle, 'payplus_end_proces-' . $order_id);
            $this->payplus_add_log_all($handle, '', 'space');
            return false;
        }
        $dataInsert = array(
            'order_id' => $order_id,
            'status' => $order->get_status(),
            'create_at_refURL_success' => current_time('Y-m-d H:i:s'),
        );
        $this->logOrderBegin($order_id);
        if ($this->checkOrderBeginData($order_id, $data)) {
            return $order;
        }
        $transaction_uid = $data['transaction_uid'];
        $page_request_uid = $data['page_request_uid'];

        $titleMethod = $order->get_payment_method_title();
        $titleMethod = str_replace(array('<span>', "</span>"), '', $titleMethod);
        $order->set_payment_method_title($titleMethod);

        // Normalize status_code: redirect/callback data sometimes yields 0 instead of "000".
        if (isset($data['status_code'])) {
            $data['status_code'] = $this->normalizePayPlusStatusCode($data['status_code']);
        }

        $this->payplus_add_log_all($handle, 'New  ipn  Fired (' . $order_id . ')');
        $this->payplus_add_log_all($handle, 'Result: ' . wp_json_encode($data));

        // Return-URL fields (type, status_code, uids) are user-controlled and are never trusted:
        // the status is set only by requestPayPlusIpn() -> updateOrderStatus() after PayPlus confirms
        // the transaction server-side, and only a payment page this order created may be checked.
        $orderPageRequestUids = array_column(WC_PayPlus_Meta_Data::get_pruid_history($order_id), 'uid');
        if (empty($page_request_uid) || !in_array($page_request_uid, $orderPageRequestUids, true)) {
            $this->payplus_add_log_all($handle, "Order #{$order_id} return URL ignored: page_request_uid " . sanitize_text_field((string) $page_request_uid) . ' was not created for this order. Left to the PayPlus callback / IPN check.', 'error');
            return $order;
        }

        $payload = [];
        $payload['payment_request_uid'] = $page_request_uid;
        $payload['related_transaction'] = true;

        $payload = wp_json_encode($payload);
        $this->payplus_add_log_all($handle, wp_json_encode($payload), 'payload');

        $flag = $this->requestPayPlusIpn($payload, $data);
        if (!$flag) {
            $payplus_transaction_uid = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_transaction_uid', true);
            if (!$payplus_transaction_uid) {
                $flag = $this->requestPayPlusIpn($payload, $data, COUNT_PAY_PLUS);
            }
        }

        return $order;
    }

    /**
     * Normalize PayPlus status codes so "000", 0 and "0" all compare as success.
     *
     * @param mixed $status_code
     * @return string
     */
    public function normalizePayPlusStatusCode($status_code)
    {
        if ($status_code === null || $status_code === '') {
            return '';
        }
        $digits = preg_replace('/\D/', '', (string) $status_code);
        if ($digits === '') {
            return (string) $status_code;
        }
        return str_pad($digits, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param mixed $status_code
     * @return bool
     */
    public function isApprovedStatusCode($status_code)
    {
        return $this->normalizePayPlusStatusCode($status_code) === '000';
    }

    /**
     * Express Google Pay is on only when the checkbox is yes AND Active page UID Google Pay is set.
     *
     * @param array|object|null $settings Gateway settings.
     * @return bool
     */
    public static function is_google_pay_express_enabled($settings = null)
    {
        if ($settings === null) {
            $settings = get_option('woocommerce_payplus-payment-gateway_settings', []);
        }
        if (is_object($settings)) {
            $settings = (array) $settings;
        }
        if (!is_array($settings) || ($settings['enable_google_pay'] ?? '') !== 'yes') {
            return false;
        }
        $uid = trim((string) ($settings['google_pay_page_uid'] ?? ''));
        if ($uid === '') {
            $uid = trim((string) ($settings['google_apple_pay_page_uid'] ?? ''));
        }
        return $uid !== '';
    }

    /**
     * Serialize paid-status updates for one order (MySQL GET_LOCK).
     * Used only when prevent_duplicate_payment_complete is enabled.
     *
     * @param int|string $order_id
     * @return bool True if this request may apply the status change.
     */
    protected function acquireOrderStatusLock($order_id)
    {
        global $wpdb;
        $got = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', 'payplus_os_' . (int) $order_id, 15));
        if ($got === null) {
            $this->payplusLogPaymentComplete($order_id, 'order lock', 'WARNING: database did not return a lock result (GET_LOCK unsupported or failed: ' . sanitize_text_field((string) $wpdb->last_error) . ') - continuing without lock');
            return true;
        }
        return (string) $got === '1';
    }

    /**
     * @param int|string $order_id
     * @return void
     */
    protected function releaseOrderStatusLock($order_id)
    {
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'payplus_os_' . (int) $order_id));
    }

    /**
     * @param WC_Order $order
     * @return bool
     */
    protected function orderAlreadyPaidOrComplete($order)
    {
        return $order && ($order->is_paid() || $order->has_status(['processing', 'completed']));
    }

    /**
     * Load the order as saved now, not the copy this request cached earlier: another request
     * (return URL / callback) may have completed it while this one waited for the status lock.
     * Clears the same caches as WooCommerce's order data store clear_caches().
     *
     * @param int|string $order_id
     * @return WC_Order|false
     */
    public function getFreshOrder($order_id)
    {
        $order_id = (int) $order_id;
        clean_post_cache($order_id);
        if (
            class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')
            && class_exists('\Automattic\WooCommerce\Caches\OrderCache')
            && \Automattic\WooCommerce\Utilities\OrderUtil::orders_cache_usage_is_enabled()
        ) {
            wc_get_container()->get(\Automattic\WooCommerce\Caches\OrderCache::class)->remove($order_id);
        }
        // HPOS data caching keeps order rows in the "orders_data" group; only the data store clears it.
        $dataStore = WC_Data_Store::load('order');
        if (method_exists($dataStore, 'has_callable') && $dataStore->has_callable('clear_cached_data')) {
            $dataStore->clear_cached_data([$order_id]);
        }
        return wc_get_order($order_id);
    }

    /**
     * Where the current request came from (callback, return URL, cron, admin ajax...), for the payment-complete log.
     *
     * @return string
     */
    protected function payplusRequestContext()
    {
        if (wp_doing_cron()) {
            return 'cron';
        }
        $parts = [isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'CLI'];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, used for logging
        if (isset($_GET['wc-api'])) {
            $parts[] = 'wc-api=' . sanitize_text_field(wp_unslash($_GET['wc-api'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, used for logging
        if (isset($_REQUEST['action'])) {
            $parts[] = 'action=' . sanitize_text_field(wp_unslash($_REQUEST['action'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        return implode(' ', $parts);
    }

    /**
     * @param int $order_id
     * @param string $source
     * @param string $result
     * @return void
     */
    protected function payplusLogPaymentComplete($order_id, $source, $result)
    {
        $this->payplus_add_log_all(
            'payplus_payment_complete',
            "Order #$order_id | process: $source | request: " . $this->payplusRequestContext() . " | $result"
        );
    }

    /**
     * "Skip repeated payment checks" decisions: written to the log of the flow they belong to
     * and to payplus_skip_repeated_checks, which collects all of them in one place.
     *
     * @param int $order_id
     * @param string $source
     * @param string $result
     * @param string $flowHandle
     * @return void
     */
    public function payplusLogSkipRepeatedChecks($order_id, $source, $result, $flowHandle = 'payplus_payment_complete')
    {
        $line = "Order #$order_id | process: $source | request: " . $this->payplusRequestContext() . " | skip repeated checks: $result";
        $this->payplus_add_log_all($flowHandle, $line);
        $this->payplus_add_log_all('payplus_skip_repeated_checks', "[$flowHandle] $line");
    }

    /**
     * Marks the order once woocommerce_payment_complete was sent for it (by any code path),
     * so payplusEnsurePaymentCompleteHook() never sends it a second time.
     *
     * @param int $order_id
     * @return void
     */
    public static function payplusMarkPaymentCompleteSent($order_id)
    {
        $order = wc_get_order($order_id);
        if ($order && strpos((string) $order->get_payment_method(), 'payplus-payment-gateway') === 0 && !$order->get_meta('_payplus_payment_complete_sent')) {
            $order->update_meta_data('_payplus_payment_complete_sent', time());
            $order->save_meta_data();
        }
    }

    /**
     * $order->payment_complete() exactly as before, plus a "payplus_payment_complete" log entry.
     *
     * @param WC_Order $order
     * @param string $source
     * @return bool
     */
    public function payplusPaymentComplete($order, $source)
    {
        $statusBefore = $order->get_status();
        $sentBefore = did_action('woocommerce_payment_complete');
        $result = $order->payment_complete();
        $sent = did_action('woocommerce_payment_complete') > $sentBefore;
        $this->payplusLogPaymentComplete(
            $order->get_id(),
            $source,
            'woocommerce_payment_complete: ' . ($sent ? 'SENT (payment_complete)' : "NOT SENT (order was already '$statusBefore')")
                . " | status: $statusBefore => " . $order->get_status()
        );
        return $result;
    }

    /**
     * Paths that set the successful status directly (without payment_complete()) never sent
     * woocommerce_payment_complete. Send only the hook - status and emails are untouched - when
     * "Payment Completed" is on, this request moved the order from unpaid to paid, and the hook
     * was not already sent for this order.
     *
     * @param WC_Order $order
     * @param string $source
     * @param string $statusBefore Order status before this request changed it.
     * @return void
     */
    public function payplusEnsurePaymentCompleteHook($order, $source, $statusBefore)
    {
        $order_id = $order->get_id();
        $statusNow = $order->get_status();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter
        $unpaid = apply_filters('woocommerce_valid_order_statuses_for_payment_complete', ['on-hold', 'pending', 'failed', 'cancelled'], $order);
        if (!in_array($statusBefore, $unpaid, true) || in_array($statusNow, $unpaid, true)) {
            return;
        }
        if (!$this->fire_completed) {
            $this->payplusLogPaymentComplete($order_id, $source, "woocommerce_payment_complete: NOT SENT ('Payment Completed' setting is off) | status: $statusBefore => $statusNow");
            return;
        }
        $order->read_meta_data(true);
        if ($order->get_meta('_payplus_payment_complete_sent')) {
            $this->payplusLogPaymentComplete($order_id, $source, "woocommerce_payment_complete: NOT SENT (already sent for this order) | status: $statusBefore => $statusNow");
            return;
        }
        do_action('woocommerce_payment_complete', $order_id, $order->get_transaction_id()); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook
        $this->payplusLogPaymentComplete($order_id, $source, "woocommerce_payment_complete: SENT (status was set directly) | status: $statusBefore => $statusNow");
    }

    /**
     * Log a paid-status update that was skipped because another process already paid the order.
     *
     * @param WC_Order $order
     * @param string $source
     * @return void
     */
    protected function payplusLogPaymentCompleteSkipped($order, $source)
    {
        $this->payplusLogPaymentComplete($order->get_id(), $source, "skipped: order already '" . $order->get_status() . "' (another process marked it paid)");
    }

    /**
     * Apply paid/auth order status from callback/IPN.
     * Same transitions as before, plus WooCommerce guards so a second concurrent
     * path does not fire payment_complete()/status hooks again.
     *
     * @param int|string $order_id
     * @param string $type
     * @param object|null $res
     * @param string $source Process name for the payment-complete log.
     * @return WC_Order|bool|null
     */
    public function updateOrderStatus($order_id, $type, $res = null, $source = 'updateOrderStatus')
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return null;
        }

        if ($this->updateStatusesIpn) {
            $this->payplus_add_log_all('payplus_callback_secured', "NOT UPDATING STATUS IN CALLBACK BECAUSE: updateStatusesIpn is true. \n");
            $this->payplusLogPaymentComplete($order_id, $source, "skipped: 'Update statuses in ipn response' is on - the IPN check sets the status");
            return $order;
        }

        if (empty($type) && $res && isset($res->data->type)) {
            $type = $res->data->type;
        }

        // The return URL and the PayPlus callback both reach here for the same payment: only one may mark it paid.
        $cachedStatus = $order->get_status();
        $lockStart = microtime(true);
        $statusLocked = $this->acquireOrderStatusLock($order_id);
        $lockWait = number_format(microtime(true) - $lockStart, 2);
        if (!$statusLocked) {
            $this->payplus_add_log_all(
                'payplus_callback_secured',
                "$order_id - status update skipped (duplicate-payment lock not acquired)\n"
            );
            $this->payplusLogPaymentComplete($order_id, $source, "skipped: another process is completing this order (lock not acquired after {$lockWait}s)");
            return wc_get_order($order_id);
        }

        try {
            // Re-load: success redirect / callback / cron may already have completed this order.
            $order = $this->getFreshOrder($order_id);
            if (!$order) {
                return null;
            }
            $this->payplusLogPaymentComplete(
                $order_id,
                $source,
                "lock acquired after {$lockWait}s | status in this request's copy: '$cachedStatus' | status re-read now: '" . $order->get_status() . "'"
            );

            if ($order->is_paid() || $order->has_status(['processing', 'completed'])) {
                $this->payplus_add_log_all(
                    'payplus_callback_secured',
                    "$order_id - status update skipped (already paid / status={$order->get_status()})\n"
                );
                $this->payplusLogPaymentCompleteSkipped($order, $source);
                return $order;
            }

            if (isset($res->data->recurring_type)) {
                if ($this->recurring_order_set_to_paid == 'yes') {
                    $this->payplusPaymentComplete($order, "$source (recurring)");
                }
                $order->update_status('wc-recsubc');
                $order->save();
                return false;
            }

            if ($type == "Charge") {
                if ($this->fire_completed) {
                    // WC payment_complete() no-ops when status is no longer valid for it.
                    $this->payplusPaymentComplete($order, $source);
                    $this->payplus_add_log_all('payplus_callback_secured', "payplus_update_order_status_request_ipn->Update status to->firePaymentComplete\n");
                }
                $order = wc_get_order($order_id);
                if ($this->successful_order_status !== 'default-woo' && $order->get_status() != $this->successful_order_status) {
                    $order->update_status($this->successful_order_status);
                    $this->payplus_add_log_all('payplus_callback_secured', "payplus_update_order_status_request_ipn->Update status to->$this->successful_order_status\n");
                }
            } else {
                $order->update_status('wc-on-hold');
                $this->payplus_add_log_all('payplus_callback_secured', "payplus_update_order_status_request_ipn->Update status to->wc-on-hold\n");
            }
            $order->save();

            return $order;
        } finally {
            if ($statusLocked) {
                $this->releaseOrderStatusLock($order_id);
            }
        }
    }
    public function getOrderPayplus($order_id)
    {
        global $wpdb;
        $tblname = $wpdb->prefix . PAYPLUS_TABLE_PROCESS;
        $tblname = esc_sql($tblname);
        if (payplus_check_table_exist_db($tblname)) {

            $order_id = intval($order_id);

            $result = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}payplus_payment_process WHERE order_id = %d", $order_id));

            if ($wpdb->last_error) {
                payplus_Add_log_payplus($wpdb->last_error);
            }

            if ($result) {
                return $result[0];
            }
        }
    }

    public function updateOrderPayplus($order_id, $functionCurrent)
    {
        global $wpdb;
        $order_id = intval($order_id);
        $tblname = esc_sql($wpdb->prefix . PAYPLUS_TABLE_PROCESS);
        if (payplus_check_table_exist_db($tblname)) {
            $result = $wpdb->update(
                $tblname,
                array(
                    'function_end' => sanitize_text_field($functionCurrent),
                ),
                array('order_id' => $order_id)
            );
            if ($wpdb->last_error) {
                payplus_Add_log_payplus($wpdb->last_error);
            }
        }
    }

    /**
     * @param $payload
     * @param $data
     * @param $countLoop
     * @return bool
     */
    public function requestPayPlusIpn($payload, $data, $countLoop = 1, $handle = 'payplus_process_payment', $inline = false)
    {
        $order_id = isset($data['order_id']) ? trim($data['order_id']) : '';
        $flagPayplus = true;
        $flagProcess = true;
        $handleLog = ($handle == "payplus_process_payment") ? 'Payment' : 'Callback';
        $transaction_uid = isset($data['transaction_uid']) ? $data['transaction_uid'] : '';
        $token_uid = isset($data['token_uid']) ? $data['token_uid'] : '';
        $type = isset($data['type']) ? $data['type'] : '';
        $userID = 0;
        $order = wc_get_order($order_id);

        $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' requestPayPlusIpn start (via ' . $handleLog . ')');

        WC_PayPlus_Meta_Data::update_meta($order, array('payplus_function_end' => $handleLog));
        $this->updateOrderPayplus($order_id, $handleLog);

        $createToken = false;
        if ($order) {
            if ($order->get_user_id()) {
                $createToken = WC_PayPlus_Meta_Data::get_meta($order_id, 'save_payment_method');
                $userID = $order->get_user_id();
            }
            $insertMeta = array();
            $maxRetries = 3; // Retry up to 3 times for network errors
            $retryDelay = 1; // Start with 1 second delay

            for ($i = 0; $i < $countLoop; $i++) {
                $networkErrorRetry = 0;
                $response = null;

                // Retry loop for network errors
                while ($networkErrorRetry <= $maxRetries) {
                    $response = WC_PayPlus_Statics::payPlusRemote($this->ipn_url, $payload);

                    if (is_wp_error($response)) {
                        $networkErrorRetry++;
                        $error = $response->get_error_message();

                        if ($networkErrorRetry <= $maxRetries) {
                            // Log retry attempt
                            $this->payplus_add_log_all(
                                $handle,
                                "Order #{$order_id} Network error (attempt $networkErrorRetry/$maxRetries): " . wp_json_encode($error) . " - Retrying in {$retryDelay}s...",
                                'warning'
                            );

                            // Wait before retry (exponential backoff)
                            sleep($retryDelay);
                            $retryDelay *= 2; // Double the delay for next retry
                        } else {
                            // Max retries reached - log final error
                            $this->payplus_add_log_all($handle, "Order #{$order_id} Network error after $maxRetries retries: " . wp_json_encode($error), 'error');

                            // Add order note with retry information
                            $html = '<div style="font-weight:600;border-bottom: 1px solid #000;padding: 5px 0px; color: #d63638;">
                            PayPlus IPN Network Error (Failed after ' . $maxRetries . ' retries)<br>' . esc_html($error) . '<br>
                            <em>Order marked for manual review. This order may need to be checked manually in PayPlus dashboard.</em></div>';
                            $order->add_order_note($html);

                            // Mark order for manual review
                            WC_PayPlus_Meta_Data::update_meta($order, [
                                'payplus_ipn_network_error' => current_time('mysql'),
                                'payplus_needs_manual_review' => '1',
                                'payplus_last_error' => $error
                            ]);

                            // Update order status to on-hold for manual review
                            $order->update_status('on-hold', __('PayPlus IPN network error - requires manual verification', 'payplus-payment-gateway'));

                            // IMPORTANT: Set flagPayplus to false to prevent it being marked as "failed"
                            // Network error doesn't mean payment failed - it means we couldn't verify
                            $flagPayplus = false;
                            $flagProcess = false;
                        }
                    } else {
                        // Success - break out of retry loop
                        if ($networkErrorRetry > 0) {
                            $this->payplus_add_log_all($handle, "Order #{$order_id} IPN request succeeded after $networkErrorRetry retry attempts", 'info');
                        }
                        break;
                    }
                }

                // Only proceed if we have a valid response
                if (!is_wp_error($response)) {
                    $response_body = wp_remote_retrieve_body($response);
                    $this->payplus_add_log_all('payplus_callback_secured', $order_id . ' requestPayPlusIpn->Response: ' . $response_body . "\n");
                    $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' requestPayPlusIpn->Response: ' . $response_body);
                    $res = json_decode($response_body);
                    $orderPayplus = $this->getOrderPayplus($order_id);
                    $payplus_function_end = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_function_end', true);
                    $orderPayplusEnd = ($orderPayplus && isset($orderPayplus->function_end)) ? $orderPayplus->function_end : '';
                    // Race between Callback and Payment paths: do NOT abort status update.
                    // The loser skips duplicate notes/meta work; updateOrderStatus uses WC guards.
                    $lostRace = (
                        ($payplus_function_end && $payplus_function_end != $handleLog)
                        || ($orderPayplusEnd && $orderPayplusEnd != $handleLog)
                    );
                    if ($lostRace) {
                        $this->payplus_add_log_all(
                            'payplus_callback_secured',
                            "$order_id - requestPayPlusIpn lost race (meta_end={$payplus_function_end}, db_end={$orderPayplusEnd}, this={$handleLog}) - will still ensure status once\n"
                        );
                        $this->payplus_add_log_all(
                            $handle,
                            'Order #' . $order_id . " requestPayPlusIpn lost race (meta_end={$payplus_function_end}, db_end={$orderPayplusEnd}, this={$handleLog}) - will still ensure status once"
                        );
                    }
                    if ($inline) {
                        return $res;
                    }

                    if ($res->results->status == "error" || $res->results->status == "rejected") {

                        $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' Error IPN Error: ' . wp_json_encode($res), 'error');
                        $this->store_payment_ip();
                        // Only change to failed status if the setting allows it
                        if (!$this->prevent_failed_on_ipn_error) {
                            if ($this->failure_order_status !== 'default-woo') {
                                $order->update_status($this->failure_order_status);
                            }
                        } else {
                            // If prevented, log that we're not changing status
                            $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' IPN Error detected but status change to failed prevented by setting');
                        }
                        // Translators: %s will be replaced with the transaction UID received from the payment gateway.
                        $order->add_order_note(sprintf(__('PayPlus IPN Failed<br/>Transaction UID: %s', 'payplus-payment-gateway'), $transaction_uid));
                        break;
                    } else {
                        $resMoreInfo = isset($res->data->more_info) ? $res->data->more_info : '';
                        if ($resMoreInfo !== '' && !WC_PayPlus_Statics::more_info_matches_order($resMoreInfo, $order_id)) {
                            $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' REJECTED: PayPlus transaction belongs to more_info ' . sanitize_text_field((string) $resMoreInfo) . ', not this order. Nothing changed.', 'error');
                            $order->add_order_note(__('PayPlus: a payment check returned a transaction that belongs to a different order. The order was not changed.', 'payplus-payment-gateway'));
                            $flagPayplus = false;
                            $flagProcess = false;
                            break;
                        }
                        $inData = array_merge($data, (array) $res->data);
                        if (!empty($res->data->type)) {
                            $type = $res->data->type;
                        }
                        if (property_exists($res->data, 'related_transactions')) {
                            $insertMeta['payplus_related_transactions'] = 1;
                            WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
                        }
                        $paymentRowLocked = $this->preventDuplicateSideEffects && $this->acquireOrderStatusLock($order_id);
                        try {
                            $rowOrder = $this->invoice_api->payplus_get_payments($order_id);

                            if (!count($rowOrder)) {
                                $this->payplus_add_order($order_id, $inData);
                            } elseif ($this->preventDuplicateSideEffects) {
                                $this->payplusLogPaymentComplete($order_id, "payment row ($handleLog)", 'skipped: PayPlus payment row already saved');
                            }
                        } finally {
                            if ($paymentRowLocked) {
                                $this->releaseOrderStatusLock($order_id);
                            }
                        }
                        $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' status:' . $res->data->status_code);
                        if ($this->isApprovedStatusCode($res->data->status_code)) {

                            if (!$lostRace || !WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_transaction_uid', true)) {
                                $this->logOrderBegin($order_id, __FUNCTION__ . ':start');
                                $this->updateMetaData($order_id, $inData);
                            }
                            $this->payplus_add_log_all('payplus_callback_secured', $order_id . " requestPayPlusIpn->updating statuses now: \n");
                            $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' requestPayPlusIpn->updating statuses now');
                            $returnStatus = $this->updateOrderStatus($order_id, $type, $res, "requestPayPlusIpn via $handleLog ($handle)");
                            $this->logOrderBegin($order_id, __FUNCTION__ . ':end');

                            $this->payplus_add_log_all($handle, 'Order #' . $order_id . ' ' . wp_json_encode($res), 'completed');

                            // Skip duplicate side-effects when the other concurrent path owns the race.
                            if ($lostRace) {
                                $flagPayplus = false;
                                break;
                            }

                            if ($this->add_product_field_transaction_type) {
                                if ($this->payplus_check_all_product($order, "2")) {
                                    $insertMeta['payplus_transaction_type'] = "2";
                                } elseif ($this->payplus_check_all_product($order, "1")) {
                                    $insertMeta['payplus_transaction_type'] = "1";
                                }
                            }
                            $sideEffectsLocked = $this->preventDuplicateSideEffects && $this->acquireOrderStatusLock($order_id);
                            try {
                            if ($this->create_pp_token && $token_uid && $userID && $createToken) {
                                $this->save_token($data, $userID);
                            }
                            if ($userID > 0) {
                                update_user_meta($userID, 'cc_token', $data['token_uid']);
                            }

                            if ($this->preventDuplicateSideEffects) {
                                $order->read_meta_data(true);
                                $successNoteDone = $order->get_meta('payplus_print_log', true);
                                if (!empty($successNoteDone)) {
                                    $this->payplusLogPaymentComplete($order_id, "success note ($handleLog)", 'skipped: "PayPlus ... Successful" note already added by another process');
                                }
                            } else {
                                $successNoteDone = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_print_log', true);
                            }
                            if (empty($successNoteDone)) {
                                WC_PayPlus_Meta_Data::update_meta($order, array('payplus_print_log' => 1));
                                if (property_exists($res->data, 'related_transactions')) {

                                    $html = '<div style="font-weight:600;">PayPlus Related Transaction';
                                    $relatedTransactions = $res->data->related_transactions;
                                    for ($i = 0; $i < count($relatedTransactions); $i++) {
                                        $relatedTransaction = $relatedTransactions[$i];
                                        if (property_exists($relatedTransaction, 'alternative_method_name')) {
                                            if (
                                                $relatedTransaction->alternative_method_name == "multipass"
                                                || $relatedTransaction->alternative_method_name == "valuecard"
                                                || $relatedTransaction->alternative_method_name == "finitione"
                                                || $relatedTransaction->alternative_method_name == "tav-zahav"
                                            ) {
                                                $method = $relatedTransaction->alternative_method_name;
                                                $alternative_method_name = $relatedTransaction->alternative_method_name;
                                            } else {
                                                $method = "credit-card";
                                                $alternative_method_name = $method;
                                            }
                                        } else {
                                            $method = "credit-card";
                                            $alternative_method_name = $method;
                                        }

                                        $transactionUid = WC_PayPlus_Meta_Data::get_meta($order_id, "payplus_transaction_uid_" . $method, true);
                                        if (!empty($transactionUid)) {
                                            $transactionUid = $transactionUid . "|" . $relatedTransaction->transaction_uid;
                                            $insertMeta["payplus_transaction_uid_" . $method] = $transactionUid;
                                        } else {
                                            $transactionUid = $relatedTransaction->transaction_uid;
                                            $insertMeta["payplus_transaction_uid_" . $method] = $transactionUid;
                                        }
                                        if ($alternative_method_name == "credit-card") {

                                            $html .= sprintf(
                                                '<div style="font-weight:600;border-bottom: 1px solid #000;padding: 5px 0px">PayPlus ' . (($type == "Approval" || $type == "Check") ? 'Pre-Authorization' : $handleLog) . ' Successful
                                                    <table style="border-collapse:collapse">
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Transaction#</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Last digits</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Expiry date</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Voucher ID</td><td  style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                    <tr><td style="vertical-align:top;">Token</td><td style="vertical-align:top;"><a style="font-weight: bold;color:#000" class="copytoken" href="#"> %s</a></td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Total</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                    </table></div>
                                                ',
                                                $relatedTransaction->number,
                                                $relatedTransaction->four_digits,
                                                $relatedTransaction->expiry_month . $relatedTransaction->expiry_year,
                                                $relatedTransaction->voucher_id,
                                                $relatedTransaction->token_uid,
                                                $relatedTransaction->amount

                                            );
                                        } else {
                                            $html .= sprintf(
                                                '<div class="row" style="font-weight:600;border-bottom: 1px solid #000;padding: 5px 0px">PayPlus  Successful ' . $alternative_method_name . '
                                                    <table style="border-collapse:collapse">
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Transaction#</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Total</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                    </table></div>
                                                ',
                                                $relatedTransaction->number,
                                                $relatedTransaction->amount
                                            );
                                        }
                                    }
                                    $html .= "</div>";
                                    if ($this->saveOrderNote) {
                                        $order->add_order_note($html);
                                    }
                                } else {
                                    if ($res->data->method !== "credit-card") {
                                        if (!empty($res->data->alternative_method_name)) {
                                            $alternative_method_name = $res->data->alternative_method_name;
                                            if ($res->data->alternative_method_name === "multipass") {
                                                $method = $res->data->alternative_method_name;
                                            } else {
                                                $method = "credit-card";
                                            }
                                            $transactionUid = $res->data->transaction_uid;
                                            $insertMeta["payplus_transaction_uid_" . $method] = $transactionUid;
                                        }
                                        if ($this->saveOrderNote) {
                                            $order->add_order_note(sprintf(
                                                '<div class="row" style="font-weight:600;border-bottom: 1px solid #000;padding: 5px 0px">PayPlus  Successful ' . $alternative_method_name . '
                                                    <table style="border-collapse:collapse">
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Transaction#</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Total</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                    </table></div>
                                                ',
                                                $res->data->number,
                                                $res->data->amount
                                            ));
                                        }
                                    } else {
                                        if ($this->saveOrderNote) {
                                            $order->add_order_note(sprintf(
                                                '<div style="font-weight:600;">PayPlus ' . (($type == "Approval" || $type == "Check") ? 'Pre-Authorization' : $handleLog) . ' Successful</div>
                                                    <table style="border-collapse:collapse">
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Transaction#</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Last digits</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Expiry date</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="border-bottom:1px solid #000;vertical-align:top;">Voucher ID</td><td  style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                                                        <tr><td style="vertical-align:top;">Token</td><td style="vertical-align:top;"><a style="font-weight: bold;color:#000" class="copytoken" href="#"> %s</a></td></tr>
                                                        <tr><td style="vertical-align:top;">Total</td><td style="vertical-align:top;">%s</td></tr>
                                                    </table>
                                                ',
                                                $res->data->number,
                                                $res->data->four_digits,
                                                $res->data->expiry_month . $res->data->expiry_year,
                                                $res->data->voucher_num,
                                                $res->data->token_uid,
                                                $res->data->amount
                                            ));
                                        }
                                    }
                                }
                            }
                            } finally {
                                if ($sideEffectsLocked) {
                                    $this->releaseOrderStatusLock($order_id);
                                }
                            }

                            $flagPayplus = false;
                            break;
                        }
                    }
                } // End of: Only proceed if we have a valid response
                sleep(1);
            }
            WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
        }
        if ($flagPayplus) {
            // Only change to failed status if the setting allows it
            if (!$this->prevent_failed_on_ipn_error) {
                if ($this->failure_order_status !== 'default-woo') {
                    $order->update_status($this->failure_order_status);
                }
            } else {
                // If prevented, log that we're not changing status
                $this->payplus_add_log_all($handle, 'Payment validation failed but status change to failed prevented by setting', 'info');
            }
            $order->add_order_note(__('PayPlus payment failed', 'payplus-payment-gateway'));
            $insertMeta = array('order_validated_error' => '1');
            WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
        } else {
            if ($flagProcess) {
                $insertMeta = array('order_validated' => '1');
                WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
                delete_post_meta($order_id, 'order_validated_error');
            }
        }
        return !$flagPayplus;
    }

    /**
     * @param $relatedTransactions
     * @return array
     */
    public function arrangementRelatedTransactions($order, $relatedTransactions)
    {

        $tempArrrelatedTransactions = array();
        $insertMeta = array();
        for ($i = 0; $i < count($relatedTransactions); $i++) {
            $relatedTransactionsOther = $relatedTransactions[$i];
            if (property_exists($relatedTransactionsOther, 'alternative_method_name')) {
                $alternative_method_name = $relatedTransactionsOther->alternative_method_name;
                if (
                    $alternative_method_name == "multipass"
                    || $alternative_method_name == "bit"
                    || $alternative_method_name == "tav-zahav"
                    || $alternative_method_name == "valuecard"
                    || $alternative_method_name == "finitione"
                ) {
                    if (!array_key_exists($relatedTransactionsOther->alternative_method_name, $tempArrrelatedTransactions)) {
                        $tempArrrelatedTransactions[$alternative_method_name] = floatval($relatedTransactionsOther->amount);
                    } else {
                        $tempArrrelatedTransactions[$alternative_method_name] .= "|" . floatval($relatedTransactionsOther->amount);
                    }
                    if ($alternative_method_name == 'valuecard' || $alternative_method_name == 'finitione') {
                        $insertMeta['payplus_four_digits_' . $alternative_method_name] = $relatedTransactionsOther->four_digits;
                    }
                } elseif (
                    $alternative_method_name == "wire-transfers"
                    || (!empty($relatedTransactionsOther->alternative_method) && isset($relatedTransactionsOther->method) && $relatedTransactionsOther->method == "bank")
                ) {
                    if (!isset($tempArrrelatedTransactions['wire-transfers'])) {
                        $tempArrrelatedTransactions['wire-transfers'] = floatval($relatedTransactionsOther->amount);
                    } else {
                        $tempArrrelatedTransactions['wire-transfers'] += floatval($relatedTransactionsOther->amount);
                    }
                } else {
                    $tempArrrelatedTransactions['credit-card'] = floatval($relatedTransactionsOther->amount);
                    $insertMeta['payplus_four_digits'] = $relatedTransactionsOther->four_digits;
                }
            } else {
                $tempArrrelatedTransactions['credit-card'] = floatval($relatedTransactionsOther->amount);
                $insertMeta['payplus_four_digits'] = $relatedTransactionsOther->four_digits;
            }
        }
        WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
        return $tempArrrelatedTransactions;
    }

    /**
     * @param int $order_id
     * @param $response
     * @return void
     */
    public function updateMetaData($order_id, $response)
    {

        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $incomingUid = '';
        if (is_array($response) && !empty($response['transaction_uid'])) {
            $incomingUid = (string) $response['transaction_uid'];
        } elseif (is_object($response) && !empty($response->transaction_uid)) {
            $incomingUid = (string) $response->transaction_uid;
        }
        $existingUid = (string) $order->get_meta('payplus_transaction_uid');
        if ($existingUid !== '' && ($incomingUid === '' || $existingUid === $incomingUid)) {
            if ($this->invoice_api && $this->invoice_api->payplus_get_invoice_enable() && !$this->invoice_api->payplus_get_create_invoice_manual()) {
                $this->invoice_api->payplus_invoice_create_order_if_status_matches($order_id, "updateMetaData");
            }
            return;
        }

        $writeKey = 'payplus_update_meta_' . (int) $order_id;
        if (!WC_PayPlus_Meta_Data::claim_single_write($writeKey)) {
            $this->payplusLogPaymentComplete($order_id, 'updateMetaData', 'payment data: skipped (another process is saving it right now)');
            if ($this->invoice_api && $this->invoice_api->payplus_get_invoice_enable() && !$this->invoice_api->payplus_get_create_invoice_manual()) {
                $this->invoice_api->payplus_invoice_create_order_if_status_matches($order_id, "updateMetaData");
            }
            return;
        }

        try {
            // The other path may have saved this payment while this request waited.
            $order = $this->getFreshOrder($order_id);
            $existingUid = $order ? (string) $order->get_meta('payplus_transaction_uid') : '';
            if (!$order || ($existingUid !== '' && ($incomingUid === '' || $existingUid === $incomingUid))) {
                $this->payplusLogPaymentComplete($order_id, 'updateMetaData', 'payment data: skipped (re-read shows another process already saved it)');
                if ($order && $this->invoice_api && $this->invoice_api->payplus_get_invoice_enable() && !$this->invoice_api->payplus_get_create_invoice_manual()) {
                    $this->invoice_api->payplus_invoice_create_order_if_status_matches($order_id, "updateMetaData");
                }
                return;
            }
            $this->payplusLogPaymentComplete($order_id, 'updateMetaData', 'payment data: saving (first process for this payment)');

            $insertMeta = array();
            $appVars = array(
                'type',
                'method',
                'number',
                'status',
                'status_code',
                'status_description',
                'currency',
                'four_digits',
                'expiry_month',
                'expiry_year',
                'number_of_payments',
                'first_payment_amount',
                'rest_payments_amount',
                'voucher_id',
                'voucher_num',
                'approval_num',
                'transaction_uid',
                'token_uid',
                'more_info',
                'alternative_method_id',
                'add_data',
                'customer_name',
                'identification_number',
                'brand_name',
                'clearing_name',
                'alternative_method_name',
                'credit_terms',
                'secure3D_tracking',
                'issuer_id',
                'issuer_name'
            );

            if (!empty($response['related_transactions'])) {
                $relatedTransactions = $response['related_transactions'];

                $relatedTransactions = $this->arrangementRelatedTransactions($order, $relatedTransactions);
                if (count($relatedTransactions)) {
                    foreach ($relatedTransactions as $key => $value) {
                        $insertMeta['payplus_' . $key] = wc_clean($value);
                    }
                }
            } else {

                $flagMethod = true;
                $method = (isset($response['method'])) ? $response['method'] : 'credit-card';
                if (!empty($response['alternative_method_name'])) {
                    if (
                        $response['alternative_method_name'] == "wire-transfers"
                        || (!empty($response['alternative_method']) && isset($response['method']) && $response['method'] == "bank")
                    ) {
                        $method = "wire-transfers";
                    } elseif (
                        $response['alternative_method_name'] == "bit"
                        || $response['alternative_method_name'] == "multipass" ||
                        $response['alternative_method_name'] == "paypal" ||
                        $response['alternative_method_name'] == "tav-zahav" ||
                        $response['alternative_method_name'] == "valuecard" ||
                        $response['alternative_method_name'] == "finitione"

                    ) {
                        $method = $response['alternative_method_name'];
                    } else {
                        if ((isset($response['alternative_method_name'])) && ($response['alternative_method_name'] == "google-pay"
                                || $response['alternative_method_name'] == "apple-pay") &&

                            $this->invoice_api->payplus_get_invoice_enable()
                        ) {
                            $flagMethod = false;
                        }
                        $method = "credit-card";
                    }
                    $insertMeta['payplus_' . $response['alternative_method_name']] = wc_clean($response['amount']);
                }
                if ($flagMethod) {
                    $insertMeta['payplus_' . $method] = wc_clean($response['amount']);
                }
            }
            for ($i = 0; $i < count($appVars); $i++) {
                unset($value);
                if (is_object($response)) {
                    if (isset($response->data->{$appVars[$i]})) {
                        $value = $response->data->{$appVars[$i]};
                    } else {
                        continue;
                    }
                } else {
                    if (isset($response[$appVars[$i]])) {
                        $value = $response[$appVars[$i]];
                    } else {
                        continue;
                    }
                }
                $insertMeta['payplus_' . $appVars[$i]] = wc_clean($value);
            }
            $insertMeta['payplus_refunded'] = $order->get_total();
            $insertMeta['payplus_response'] = wp_json_encode($response, true);

            if (isset($method)) {
                $this->payplus_sync_order_payment_method($order, $response, $method);
            }

            // Store all meta first (update_meta already saves). A second $order->save()
            // here duplicates HPOS custom-field rows.
            WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);

            // Status may already be processing from an earlier redirect, so the status
            // hook will not fire again. Create the invoice now that the real method exists.
            if ($this->invoice_api && $this->invoice_api->payplus_get_invoice_enable() && !$this->invoice_api->payplus_get_create_invoice_manual()) {
                $this->invoice_api->payplus_invoice_create_order_if_status_matches($order_id, "updateMetaData");
            }
        } finally {
            WC_PayPlus_Meta_Data::release_single_write($writeKey);
        }
    }

    /**
     * Update the WooCommerce payment method if it differs from what was actually used.
     * Only for single payment methods (not multiple/split payments).
     * Sets on the object but does NOT save — the caller's meta update saves it, so hooks
     * (e.g. automatic invoice creation) do not run before payment data exists.
     *
     * @param WC_Order $order
     * @param array $response
     * @param string $method
     * @return void
     */
    public function payplus_sync_order_payment_method($order, $response, $method)
    {
        if (!$order || !empty($response['related_transactions'])) {
            return;
        }
        $current_payment_method = $order->get_payment_method();

        // Priority: alternative_method_name > method
        $actual_method = $method;
        if (!empty($response['alternative_method_name'])) {
            $actual_method = $response['alternative_method_name'];
        }

        $payplus_method_map = [
            'credit-card' => 'payplus-payment-gateway',
            'bit' => 'payplus-payment-gateway-bit',
            'multipass' => 'payplus-payment-gateway-multipass',
            'paypal' => 'payplus-payment-gateway-paypal',
            'tav-zahav' => 'payplus-payment-gateway-tavzahav',
            'valuecard' => 'payplus-payment-gateway-valuecard',
            'google-pay' => 'payplus-payment-gateway-googlepay',
            'apple-pay' => 'payplus-payment-gateway-applepay',
            'wire-transfers' => 'payplus-payment-gateway-wire-transfers',
        ];

        $expected_payment_method = isset($payplus_method_map[$actual_method]) ? $payplus_method_map[$actual_method] : 'payplus-payment-gateway';
        $expected_title = $this->get_payment_method_title($expected_payment_method);

        // Same gateway ID but the title of another PayPlus gateway (checkout re-submitted with a different method).
        $staleTitle = false;
        if ($current_payment_method === $expected_payment_method) {
            foreach ($payplus_method_map as $gatewayId) {
                if ($gatewayId !== $expected_payment_method && $order->get_payment_method_title() === $this->get_payment_method_title($gatewayId)) {
                    $staleTitle = true;
                    break;
                }
            }
        }

        if ($current_payment_method !== $expected_payment_method || $staleTitle) {
            // The return and the callback both sync the method: the second one finds it already saved.
            $saved = $this->getFreshOrder($order->get_id());
            if ($saved && $saved->get_payment_method() === $expected_payment_method && $saved->get_payment_method_title() === $expected_title) {
                $this->payplusLogPaymentComplete($order->get_id(), 'payment method sync', "skipped: already '$expected_payment_method' (synced by another process)");
                return;
            }
            $old_title = $order->get_payment_method_title() ?: $this->get_payment_method_title($current_payment_method);
            $order->set_payment_method($expected_payment_method);
            $order->set_payment_method_title($expected_title);
            // Translators: %1$s is the old payment method title, %2$s is the new payment method title.
            $order->add_order_note(sprintf(__('Payment method changed from %1$s to %2$s', 'payplus-payment-gateway'), $old_title, $expected_title));
            $this->payplusLogPaymentComplete($order->get_id(), 'payment method sync', "payment method: '$current_payment_method' => '$expected_payment_method' ($actual_method)");
        }
    }

    /**
     * Get payment method title for a given payment method ID
     * @param string $payment_method_id
     * @return string
     */
    private function get_payment_method_title($payment_method_id)
    {
        // Try to get the actual gateway instance and its title
        $gateways = WC()->payment_gateways->payment_gateways();

        if (isset($gateways[$payment_method_id])) {
            $gateway = $gateways[$payment_method_id];
            // Return the actual title from gateway settings
            return $gateway->get_title();
        }

        // Fallback titles if gateway not found
        $titles = [
            'payplus-payment-gateway' => __('PayPlus', 'payplus-payment-gateway'),
            'payplus-payment-gateway-bit' => __('Bit', 'payplus-payment-gateway'),
            'payplus-payment-gateway-multipass' => __('MultiPass', 'payplus-payment-gateway'),
            'payplus-payment-gateway-paypal' => __('PayPal', 'payplus-payment-gateway'),
            'payplus-payment-gateway-tavzahav' => __('Tav Zahav', 'payplus-payment-gateway'),
            'payplus-payment-gateway-valuecard' => __('ValueCard', 'payplus-payment-gateway'),
            'payplus-payment-gateway-googlepay' => __('Google Pay', 'payplus-payment-gateway'),
            'payplus-payment-gateway-applepay' => __('Apple Pay', 'payplus-payment-gateway'),
        ];

        return isset($titles[$payment_method_id]) ? $titles[$payment_method_id] : $payment_method_id;
    }

    // save token to user

    /**
     * @param $res
     * @param $user_id
     * @return void
     */
    public function save_token($res, $user_id = false)
    {

        $customerTokens = WC_Payment_Tokens::get_customer_tokens($user_id);
        $theTokens = [];

        foreach ($customerTokens as $customerToken) {
            $theTokens[] = $customerToken->get_token();
        };

        if (!in_array($res['token_uid'], $theTokens)) {
            $this->payplus_add_log_all('payplus_save_tokens', 'Saving Token');

            $token_num = wc_clean($res['token_uid']);
            $brand = $this->payplus_get_brands_list($res['brand_id']);
            $card_type = trim(wc_clean($brand));
            $last_four = wc_clean($res['four_digits']);
            $exp_month = wc_clean($res['expiry_month']);
            $exp_year = '20' . wc_clean($res['expiry_year']);

            $token = new WC_Payment_Token_CC();
            $token->set_token($token_num);
            $token->set_gateway_id($this->id);
            $token->set_card_type($card_type);
            $token->set_last4($last_four);
            $token->set_expiry_month($exp_month);
            $token->set_expiry_year($exp_year);
            $token->set_default(true);
            $token->set_user_id($user_id ?: get_current_user_id());
            $token->save();

            // $this->payplus_add_log_all('payplus_save_tokens', 'Saved And Finished: ' . sanitize_text_field($token));
        }
    }

    // add credit card to my account

    /**
     * @return array|void
     */
    public function add_payment_method()
    {
        $handle = 'payplus_add_payment_method';
        $success_url = $this->add_payment_res_url; // Your base success URL
        $nonce_action = 'payplus_add_payment_method_response';
        $nonce_name = '_wpnonce_add_pm'; // Choose a name for the nonce query parameter
        $success_url_with_nonce = add_query_arg($nonce_name, wp_create_nonce($nonce_action), $success_url);
        $this->payplus_add_log_all($handle, 'New Add Payment Method Fired');

        $current_user = wp_get_current_user();

        $customer = new WC_Customer($current_user->ID);

        if ($this->exist_company && !empty($customer->get_billing_company())) {
            $customerBilling['customer_name'] = $customer->get_billing_company();
        } else {
            if (!empty($customer->get_billing_first_name()) || !empty($customer->get_billing_last_name())) {
                $customerBilling['customer_name'] = $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name();
            }
            if (!$customerBilling['customer_name']) {
                $customerBilling['customer_name'] = $customer->get_billing_company();
            } elseif ($customer->get_billing_company()) {
                $customerBilling['customer_name'] .= " (" . $customer->get_billing_company() . ")";
            }
        }

        $customerBilling['email'] = $customer->get_billing_email();
        $customerBilling['phone'] = str_replace(["'", '"', "\\"], '', $customer->get_billing_phone());
        $customerBilling['address'] = trim(str_replace(["'", '"', "\\"], '', $customer->get_billing_address_1() . ' ' . $customer->get_billing_address_2()));
        $customerBilling['city'] = str_replace(["'", '"', "\\"], '', $customer->get_billing_city());
        $customerBilling['postal_code'] = str_replace(["'", '"', "\\"], '', $customer->get_billing_postcode());
        $customerBilling['country_iso'] = $customer->get_billing_country();
        $customerBilling['customer_external_number'] = $current_user->ID;

        $customerData = wp_json_encode($customerBilling);

        $language_code = $this->get_payment_page_language_code();
        $payload = '{
            "payment_page_uid": "' . $this->payment_page_id . '",
            "charge_method": 5,
            "language_code": "' . $language_code . '",
            "expiry_datetime": "30",
            "refURL_success": "' . $success_url_with_nonce . '",
            "refURL_failure": "' . wc_get_endpoint_url('add-payment-method') . '",
            "refURL_callback": null,
            "customer": ' . $customerData . ',
            "amount": ' . wp_rand(1, 9) . ',
            "currency_code": "' . get_woocommerce_currency() . '",
            "sendEmailApproval": false,
            "sendEmailFailure": false,
            "create_token": true,
            "more_info": "wp_token_' . get_current_user_id() . '"

        }';

        $this->payplus_add_log_all($handle, 'All data collected before Sending to PayPlus');
        $this->payplus_add_log_all($handle, wp_json_encode($payload), 'payload');

        $response = WC_PayPlus_Statics::payPlusRemote($this->payment_url, $payload);

        if (is_wp_error($response)) {
            $this->payplus_add_log_all($handle, wp_json_encode($response), 'error');
            echo esc_html__('Something went wrong with the payment page', 'payplus-payment-gateway') . '<hr /><b>Error:</b> ' . esc_html($response->get_error_message());
        } else {
            $res = json_decode(wp_remote_retrieve_body($response));
            if (isset($res->data->payment_page_link) && $this->validateUrl($res->data->payment_page_link)) {
                $this->payplus_add_log_all($handle, wp_json_encode($res), 'completed');
                $this->get_payment_page($res->data->payment_page_link);
            } else {
                $this->payplus_add_log_all($handle, wp_json_encode($res), 'error');
                echo esc_html__('Something went wrong with the payment page', 'payplus-payment-gateway') . '<hr /><b>Error:</b> ' . esc_html(is_array($response) ? $response['body'] : $response->body);
            }
        }
    }
    // check add payment ipn response

    /**
     * @return void
     */
    public function add_payment_ipn_response()
    {
        $nonce_action = 'payplus_add_payment_method_response';
        $nonce_name = '_wpnonce_add_pm'; // Must match the name used in add_query_arg

        // Verify the nonce passed in the URL query parameters
        if (!isset($_GET[$nonce_name]) || !wp_verify_nonce(sanitize_key($_GET[$nonce_name]), $nonce_action)) {
            wp_die('Security check failed!'); // Or handle the error appropriately
        }

        $handle = 'payplus_add_payment_ipn';
        $this->payplus_add_log_all($handle, 'New Token Has Been Generated');

        if (isset($_REQUEST['type']) && sanitize_text_field(wp_unslash($_REQUEST['type'])) != "token" || isset($_REQUEST['method']) && sanitize_text_field(wp_unslash($_REQUEST['method'])) != "credit-card") {
            $this->payplus_add_log_all($handle, 'WS Error, No Token Type or Credit Card Method In Response', 'error');
            return;
        }

        if (isset($_REQUEST['status']) && sanitize_text_field(wp_unslash(($_REQUEST['status']))) == "approved" && isset($_REQUEST['status_code']) && sanitize_text_field(wp_unslash($_REQUEST['status_code'])) == "000" && isset($_REQUEST['token_uid']) && sanitize_text_field(wp_unslash($_REQUEST['token_uid']))) {
            $this->payplus_add_log_all($handle, wp_json_encode(wc_clean($_REQUEST)), 'completed');
            // The return URL is customer controlled: the card goes to the logged-in user only, after PayPlus confirms the token.
            $user_id = get_current_user_id();
            $more_info_parts = isset($_REQUEST['more_info']) ? explode("_", sanitize_text_field(wp_unslash($_REQUEST['more_info']))) : [];
            $more_info_user_id = isset($more_info_parts[2]) ? absint($more_info_parts[2]) : 0;
            $card = ($user_id && (!$more_info_user_id || $more_info_user_id === $user_id)) ? $this->payplus_check_token(sanitize_text_field(wp_unslash($_REQUEST['token_uid']))) : false;
            if ($card) {
                wc_add_notice(__('Your new payment method has been added', 'payplus-payment-gateway'));
                update_user_meta($user_id, 'cc_token', $card['token_uid']);
                $this->save_token($card, $user_id);
            } else {
                wc_add_notice(__('There was a problem adding this card', 'payplus-payment-gateway'), 'error');
                $this->payplus_add_log_all($handle, 'Card not saved: user ' . $user_id . ', more_info user ' . $more_info_user_id . ' - not the logged-in user or token not confirmed by PayPlus', 'error');
            }
        } else {
            wc_add_notice(__('There was a problem adding this card', 'payplus-payment-gateway'), 'error');
            $this->payplus_add_log_all($handle, 'IPN Error: There was a problem adding this card', 'error');
        }
        wp_safe_redirect(wc_get_endpoint_url('payment-methods', '', wc_get_page_permalink('myaccount')));
        exit;
    }

    /**
     * Ask PayPlus whether a card token exists on this terminal.
     *
     * @param string $token_uid
     * @return array|false Token data from PayPlus (token_uid, four_digits, expiry_month, expiry_year, brand_id...) or false.
     */
    public function payplus_check_token($token_uid)
    {
        $handle = 'payplus_check_token';
        $token_uid = sanitize_text_field((string) $token_uid);
        if (!preg_match('/^[A-Za-z0-9-]{8,80}$/', $token_uid)) {
            $this->payplus_add_log_all($handle, 'Invalid token format: ' . $token_uid, 'error');
            return false;
        }

        $response = WC_PayPlus_Statics::payPlusRemote($this->api_url . 'Token/Check/' . rawurlencode($token_uid), [], 'get');
        if (is_wp_error($response)) {
            $this->payplus_add_log_all($handle, 'Token ' . $token_uid . ' - request error: ' . $response->get_error_message(), 'error');
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || ($body['results']['status'] ?? '') !== 'success' || empty($body['data']['token_uid']) || !hash_equals((string) $body['data']['token_uid'], $token_uid)) {
            $this->payplus_add_log_all($handle, 'Token ' . $token_uid . ' - not confirmed by PayPlus: ' . wp_remote_retrieve_body($response), 'error');
            return false;
        }

        return $body['data'];
    }

    /**
     * WooCommerce Subscriptions "Change payment method": a saved card is set right away,
     * a new card goes through a PayPlus token page (no charge) and is set on return.
     *
     * @param WC_Subscription $subscription
     * @return array
     */
    public function process_subscription_payment_method_change($subscription)
    {
        $handle = 'payplus_subscription_payment_method';
        $subscription_id = $subscription->get_id();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce Subscriptions verifies its own nonce before calling process_payment().
        $token_id = isset($_POST['wc-' . $this->id . '-payment-token']) ? sanitize_text_field(wp_unslash($_POST['wc-' . $this->id . '-payment-token'])) : '';
        $update_all = !empty($_POST['update_all_subscriptions_payment_method']);
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ($token_id !== '' && $token_id !== 'new') {
            $token = WC_Payment_Tokens::get(absint($token_id));
            if (!$token || $token->get_gateway_id() !== $this->id || (int) $token->get_user_id() !== (int) $subscription->get_user_id() || !$this->checkValidateCard($token)) {
                $this->payplus_add_log_all($handle, "Subscription #{$subscription_id}: saved card {$token_id} rejected (not found, not this customer's card, or expired).", 'error');
                wc_add_notice(__('This saved card cannot be used for this subscription. Please choose another card.', 'payplus-payment-gateway'), 'error');
                return ['result' => 'fail', 'redirect' => ''];
            }
            // translators: %s: last 4 digits of the card.
            $this->payplus_set_subscription_token($subscription_id, $token->get_token(), sprintf(__('saved card ending in %s', 'payplus-payment-gateway'), $token->get_last4()));
            return ['result' => 'success', 'redirect' => $subscription->get_view_order_url()];
        }

        $secret = wp_generate_password(32, false);
        WC_PayPlus_Meta_Data::update_meta($subscription_id, [
            '_payplus_pm_change' => [
                'secret_hash' => wp_hash_password($secret),
                'time' => time(),
                'update_all' => $update_all,
            ],
        ]);

        $success_url = add_query_arg([
            'wc-api' => 'payplus_subscription_pm',
            'subscription_id' => $subscription_id,
            'pm_key' => $secret,
        ], home_url('/'));

        $customer_name = trim($subscription->get_billing_first_name() . ' ' . $subscription->get_billing_last_name());
        if ($this->exist_company && $subscription->get_billing_company()) {
            $customer_name = $subscription->get_billing_company();
        }
        $payload = [
            'payment_page_uid' => $this->payment_page_id,
            'charge_method' => 5,
            'language_code' => $this->get_payment_page_language_code(),
            'expiry_datetime' => '30',
            'refURL_success' => $success_url,
            'refURL_failure' => $subscription->get_view_order_url(),
            'refURL_callback' => null,
            'customer' => [
                'customer_name' => $customer_name ?: $subscription->get_billing_email(),
                'email' => $subscription->get_billing_email(),
                'phone' => $subscription->get_billing_phone(),
                'customer_external_number' => $subscription->get_user_id(),
            ],
            'amount' => 1,
            'currency_code' => $subscription->get_currency(),
            'sendEmailApproval' => false,
            'sendEmailFailure' => false,
            'create_token' => true,
            'more_info' => 'wp_subpm_' . $subscription_id,
        ];

        $this->payplus_add_log_all($handle, "Subscription #{$subscription_id}: creating PayPlus token page for a new card.");
        $response = WC_PayPlus_Statics::payPlusRemote($this->payment_url, $payload);
        $res = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (empty($res['data']['payment_page_link']) || !$this->validateUrl($res['data']['payment_page_link'])) {
            $this->payplus_add_log_all($handle, "Subscription #{$subscription_id}: token page failed: " . (is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response)), 'error');
            wc_add_notice(__('Something went wrong with the payment page', 'payplus-payment-gateway'), 'error');
            return ['result' => 'fail', 'redirect' => ''];
        }

        // WooCommerce Subscriptions redirects with wp_safe_redirect(), which falls back to the admin dashboard for external hosts.
        $payment_host = wp_parse_url($res['data']['payment_page_link'], PHP_URL_HOST);
        add_filter('allowed_redirect_hosts', function ($hosts) use ($payment_host) {
            $hosts[] = $payment_host;
            return $hosts;
        });
        $this->payplus_add_log_all($handle, "Subscription #{$subscription_id}: redirecting the customer to the PayPlus token page ({$payment_host}).");

        return ['result' => 'success', 'redirect' => $res['data']['payment_page_link']];
    }

    /**
     * Return from the PayPlus token page opened by process_subscription_payment_method_change().
     * Login cookies are often missing on a POST return, so the subscription is bound by a one-time key instead.
     *
     * @return void
     */
    public function subscription_payment_method_response()
    {
        $handle = 'payplus_subscription_payment_method';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Bound by the one-time pm_key stored on the subscription; the token is confirmed with PayPlus.
        $subscription_id = isset($_GET['subscription_id']) ? absint($_GET['subscription_id']) : 0;
        $pm_key = isset($_GET['pm_key']) ? sanitize_text_field(wp_unslash($_GET['pm_key'])) : '';
        $token_uid = isset($_REQUEST['token_uid']) ? sanitize_text_field(wp_unslash($_REQUEST['token_uid'])) : '';
        $status = isset($_REQUEST['status']) ? sanitize_text_field(wp_unslash($_REQUEST['status'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $subscription = ($subscription_id && function_exists('wcs_get_subscription')) ? wcs_get_subscription($subscription_id) : false;
        $redirect = $subscription ? $subscription->get_view_order_url() : wc_get_page_permalink('myaccount');
        $pending = $subscription ? WC_PayPlus_Meta_Data::get_meta($subscription_id, '_payplus_pm_change', true) : null;

        if (!$subscription || !is_array($pending) || empty($pending['secret_hash']) || $pm_key === '' || !wp_check_password($pm_key, $pending['secret_hash']) || (time() - (int) $pending['time']) > HOUR_IN_SECONDS) {
            $this->payplus_add_log_all($handle, "Subscription #{$subscription_id}: return rejected (unknown subscription, wrong or expired key).", 'error');
            wc_add_notice(__('There was a problem adding this card', 'payplus-payment-gateway'), 'error');
            wp_safe_redirect($redirect);
            exit;
        }

        WC_PayPlus_Meta_Data::delete_meta($subscription, '_payplus_pm_change');

        $card = ($status === '' || $status === 'approved') ? $this->payplus_check_token($token_uid) : false;
        if (!$card) {
            $this->payplus_add_log_all($handle, "Subscription #{$subscription_id}: new card not saved (status: {$status}, token: {$token_uid}). The previous card is kept.", 'error');
            wc_add_notice(__('There was a problem adding this card', 'payplus-payment-gateway'), 'error');
            wp_safe_redirect($redirect);
            exit;
        }

        // translators: %s: last 4 digits of the card.
        $source = sprintf(__('new card ending in %s', 'payplus-payment-gateway'), sanitize_text_field($card['four_digits'] ?? ''));
        $this->payplus_set_subscription_token($subscription_id, $card['token_uid'], $source);

        if (!empty($pending['update_all']) && function_exists('wcs_get_users_subscriptions')) {
            foreach (wcs_get_users_subscriptions($subscription->get_user_id()) as $other) {
                if ($other->get_id() !== $subscription_id && $other->get_payment_method() === $this->id && $other->has_status(['active', 'on-hold', 'pending'])) {
                    $this->payplus_set_subscription_token($other->get_id(), $card['token_uid'], $source);
                }
            }
        }

        if ($this->create_pp_token && $subscription->get_user_id()) {
            $this->save_token($card, $subscription->get_user_id());
        }

        wc_add_notice(__('Your card for this subscription was updated.', 'payplus-payment-gateway'));
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * @param int $subscription_id
     * @param string $token_uid
     * @param string $source
     * @return void
     */
    private function payplus_set_subscription_token($subscription_id, $token_uid, $source, $changed_by = 'customer')
    {
        $subscription = wc_get_order($subscription_id);
        if (!$subscription) {
            return;
        }
        $before = $this->payplus_describe_renewal_token($subscription);
        WC_PayPlus_Meta_Data::update_meta($subscription, ['payplus_token_uid' => sanitize_text_field($token_uid)]);
        // translators: %s: where the card came from, e.g. "new card ending in 1234".
        $subscription->add_order_note(sprintf(__('PayPlus: the card used for renewals was changed (%s).', 'payplus-payment-gateway'), $source));
        $this->payplus_log_subscription_token_change($subscription, $before, $changed_by . ' - ' . $source);
    }

    /**
     * Which token the next renewal would charge, using the same order as scheduled_subscription_payment():
     * subscription payplus_token_uid, then the parent order, then the user's cc_token.
     *
     * @param WC_Order $subscription
     * @return string
     */
    private function payplus_describe_renewal_token($subscription)
    {
        $subscription_id = $subscription->get_id();
        $user_id = (int) $subscription->get_user_id();
        $token = (string) WC_PayPlus_Meta_Data::get_meta($subscription_id, 'payplus_token_uid', true);
        $from = 'on the subscription';
        if ($token === '' && $subscription->get_parent_id()) {
            $token = (string) WC_PayPlus_Meta_Data::get_meta($subscription->get_parent_id(), 'payplus_token_uid', true);
            $from = 'from parent order #' . $subscription->get_parent_id();
        }
        if ($token === '' && $user_id) {
            $token = (string) get_user_meta($user_id, 'cc_token', true);
            $from = "from the customer's cc_token (fallback)";
        }
        if ($token === '') {
            return 'none';
        }
        $last4 = '';
        foreach ($user_id ? WC_Payment_Tokens::get_customer_tokens($user_id, $this->id) : [] as $saved) {
            if ($saved->get_token() === $token) {
                $last4 = ' card ending ' . $saved->get_last4();
                break;
            }
        }
        return $token . $last4 . ' (' . $from . ')';
    }

    /**
     * @param WC_Order $subscription
     * @param string $before Output of payplus_describe_renewal_token() before the change.
     * @param string $changed_by
     * @return void
     */
    private function payplus_log_subscription_token_change($subscription, $before, $changed_by)
    {
        $after = $this->payplus_describe_renewal_token(wc_get_order($subscription->get_id()));
        $this->payplus_add_log_all(
            'payplus_subscription_payment_method',
            "TOKEN CHANGED - Subscription #" . $subscription->get_id() . " (customer #" . $subscription->get_user_id() . ")\n"
                . "  Changed by: {$changed_by}\n"
                . "  Before:     {$before}\n"
                . "  After:      {$after}\n"
                . "  The next renewal charges the 'After' token; its log shows 'Token found on subscription #" . $subscription->get_id() . "'."
        );
    }

    /**
     * Shows the PayPlus token on the admin edit subscription screen, and lets
     * WooCommerce Subscriptions copy it when a customer updates all subscriptions.
     *
     * @param array $payment_meta
     * @param WC_Subscription $subscription
     * @return array
     */
    public function subscription_payment_meta($payment_meta, $subscription)
    {
        $payment_meta[$this->id] = [
            'post_meta' => [
                'payplus_token_uid' => [
                    'value' => (string) WC_PayPlus_Meta_Data::get_meta($subscription->get_id(), 'payplus_token_uid', true),
                    'label' => __('PayPlus card token (empty = the card of the original order)', 'payplus-payment-gateway'),
                ],
            ],
        ];
        return $payment_meta;
    }

    /**
     * @param array $payment_meta
     * @param WC_Subscription|null $subscription
     * @return void
     * @throws Exception When PayPlus does not know the token.
     */
    public function validate_subscription_payment_meta($payment_meta, $subscription = null)
    {
        $token_uid = isset($payment_meta['post_meta']['payplus_token_uid']['value']) ? trim((string) $payment_meta['post_meta']['payplus_token_uid']['value']) : '';
        $current = $subscription ? (string) WC_PayPlus_Meta_Data::get_meta($subscription->get_id(), 'payplus_token_uid', true) : '';
        if ($token_uid !== '' && $token_uid !== $current && !$this->payplus_check_token($token_uid)) {
            $this->payplus_add_log_all('payplus_subscription_payment_method', 'Subscription #' . ($subscription ? $subscription->get_id() : 0) . ": admin token '{$token_uid}' rejected - PayPlus does not know it. Nothing was changed.", 'error');
            throw new Exception(esc_html__('PayPlus could not find this card token. Check the token and try again.', 'payplus-payment-gateway'));
        }
        if ($subscription && $token_uid !== $current) {
            $before = $this->payplus_describe_renewal_token($subscription);
            $admin = wp_get_current_user();
            $changed_by = 'admin (' . ($admin && $admin->exists() ? $admin->user_login : 'unknown') . ') - edit subscription screen';
            add_action('woocommerce_process_shop_subscription_meta', function ($post_id) use ($subscription, $before, $changed_by) {
                if ((int) $post_id === (int) $subscription->get_id()) {
                    $this->payplus_log_subscription_token_change($subscription, $before, $changed_by);
                }
            }, 1000);
        }
    }

    //subscription

    /**
     * @param $amount_to_charge
     * @param $order
     * @return array|void
     * @throws Exception
     */
    public function scheduled_subscription_payment($amount_to_charge, $order, $move_token = false)
    {

        $handle = 'payplus_process_payment_subscription';
        if ($order) {
            $insertMeta = array();
            $payplus_status_active = WC_PayPlus_Meta_Data::get_meta($order->get_id(), 'payplus_status_active', true);

            if (empty($payplus_status_active)) {
                $token = '';
                $token_source = '';

                $subscription_id = WC_PayPlus_Meta_Data::get_meta($order->get_id(), '_subscription_renewal', true);
                $cc_token_user_meta = get_user_meta($order->get_user_id(), 'cc_token', true);
                $this->payplus_add_log_all($handle, 'Token resolution for renewal order #' . $order->get_id() . ' | subscription_id: ' . ($subscription_id ?: 'none') . ' | user cc_token: ' . ($cc_token_user_meta ?: 'empty'));

                if ($subscription_id) {
                    $token = WC_PayPlus_Meta_Data::get_meta($subscription_id, 'payplus_token_uid', true);
                    if ($token) {
                        $token_source = 'subscription #' . $subscription_id;
                        $this->payplus_add_log_all($handle, 'Token found on subscription #' . $subscription_id . ': ' . $token);
                    }

                    if (empty($token)) {
                        $this->payplus_add_log_all($handle, 'No token on subscription #' . $subscription_id . ', checking parent order');
                        $subscription_post = $this->payplus_get_posts_id($subscription_id);
                        if ($subscription_post && $subscription_post[0]->post_parent) {
                            $parent_order_id = $subscription_post[0]->post_parent;
                            $token = WC_PayPlus_Meta_Data::get_meta($parent_order_id, 'payplus_token_uid', true);
                            if ($token) {
                                $token_source = 'parent order #' . $parent_order_id;
                                $this->payplus_add_log_all($handle, 'Token found on parent order #' . $parent_order_id . ': ' . $token);
                            } else {
                                $this->payplus_add_log_all($handle, 'No token on parent order #' . $parent_order_id . ' either', 'warning');
                            }
                        }
                    }

                    if (!empty($token) && $token !== $cc_token_user_meta) {
                        $this->payplus_add_log_all($handle, 'TOKEN MISMATCH PREVENTED: order/subscription token (' . $token . ') differs from user cc_token (' . ($cc_token_user_meta ?: 'empty') . ') - using order token', 'warning');
                    }
                }

                if (empty($token)) {
                    $token = $cc_token_user_meta;
                    $token_source = 'user meta (cc_token) fallback';
                    $this->payplus_add_log_all($handle, 'Falling back to user meta cc_token: ' . ($token ?: 'empty'), 'warning');
                }

                $this->payplus_add_log_all($handle, 'Subscription Started. Order ID:( ' . $order->get_id() . ' ) - Token: ' . $token . ' - Source: ' . $token_source);

                $result = $this->receipt_page($order->get_id(), $token, true, 'WP_SUB_' . $order->get_id(), $amount_to_charge, false, $move_token);

                if ($result && isset($result->data) && isset($result->data->status) && $result->data->status == "approved" && isset($result->data->status_code) && $result->data->status_code == "000" && isset($result->data->transaction_uid) && $result->data->transaction_uid) {
                    $this->payplus_add_log_all($handle, wp_json_encode($result), 'completed');
                    $external_recurring_id = WC_PayPlus_Meta_Data::get_meta($order->get_id(), '_subscription_renewal', true);
                    $post = $this->payplus_get_posts_id($external_recurring_id);
                    if ($post && $post[0]->post_parent) {
                        $post_parent = $post[0]->post_parent;

                        $payplusFourDigits = WC_PayPlus_Meta_Data::get_meta($post_parent, "payplus_four_digits", true);
                        $payplusBrandName = WC_PayPlus_Meta_Data::get_meta($post_parent, "payplus_brand_name", true);
                        $payplusNumberOfPayments = WC_PayPlus_Meta_Data::get_meta($post_parent, "payplus_number_of_payments", true);
                        $insertMeta['payplus_credit-card'] = $amount_to_charge;
                        $insertMeta['payplus_four_digits'] = $payplusFourDigits;
                        $insertMeta['payplus_brand_name'] = $payplusBrandName;
                        $insertMeta['payplus_number_of_payments'] = $payplusNumberOfPayments;
                    }
                    $transaction_number = isset($result->data->number) ? $result->data->number : '';
                    // Translators: %s will be replaced with the transaction number received from the payment gateway.
                    $order->add_order_note(sprintf(__('PayPlus Subscription Payment Successful<br/>Transaction Number: %s', 'payplus-payment-gateway'), $transaction_number));
                    $insertMeta['payplus_type'] = isset($result->data->type) ? $result->data->type : '';
                    $insertMeta['payplus_response'] = wp_json_encode($result->data);
                    $insertMeta['payplus_method'] = "credit-card";
                    $insertMeta['payplus_transaction_uid'] = $result->data->transaction_uid;
                    $insertMeta['payplus_status_active'] = 1;
                    WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
                    delete_post_meta($order->get_id(), 'payplus_error_sub');
                    if ($this->recurring_order_set_to_paid === "yes") {
                        $this->payplusPaymentComplete($order, 'scheduled subscription payment');
                        $order->update_status('completed');
                    } else if ($this->successful_order_status !== 'default-woo') {
                        $order->update_status($this->successful_order_status);
                    } else {
                        $order->update_status('wc-processing');
                    }
                    return ["success" => true, "msg" => ""];
                } else {
                    $this->payplus_add_log_all($handle, wp_json_encode($result), 'error');
                    if (
                        property_exists($result, 'results')
                        && property_exists($result->results, 'status')
                        && $result->results->status === "error"
                    ) {
                        $payplus_error_sub = WC_PayPlus_Meta_Data::get_meta($order->get_id(), 'payplus_error_sub', true);
                        if ($result->results->description == 'can-not-find-card' && empty($payplus_error_sub)) {
                            $insertMeta['payplus_error_sub'] = 1;
                            WC_PayPlus_Meta_Data::update_meta($order, $insertMeta);
                            $this->scheduled_subscription_payment($amount_to_charge, $order, true);
                        } else {
                            // Translators: %s will be replaced with the error description received from the payment gateway.
                            $order->add_order_note(sprintf(__('PayPlus Subscription Payment Failure<br/>error : %s', 'payplus-payment-gateway'), $result->results->description));
                            delete_post_meta($order->get_id(), 'payplus_error_sub');
                        }
                        return ["success" => false, "msg" => "Authorization error: " . $result->results->code];
                    } else {
                        // Translators: %s will be replaced with the error description received from the payment gateway.
                        $order->add_order_note(sprintf(__('PayPlus Subscription Payment Failure<br/>error : %s', 'payplus-payment-gateway'), $result->data->status_description));
                    }
                    return ["success" => false, "msg" => "Authorization error: "];
                }
            }
        }
    }

    /**
     * @param $req
     * @return array|array[]|string[]
     */
    public function arr_clean($req = [])
    {
        $REQUEST = array_map(function ($v) {
            return wc_clean($v);
        }, $req);
        return $REQUEST;
    }

    /**
     * @param $handle
     * @param $msg
     * @param $keyLog
     * @return void
     */
    public function payplus_add_log_all($handle, $msg, $keyLog = 'default')
    {
        $beforeMsg = 'Plugin Version: ' . PAYPLUS_VERSION . ' - ';
        switch ($keyLog) {
            case 'default':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $beforeMsg . $msg, array('source' => $handle));
                break;
            case 'payload':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $beforeMsg . 'WP Remote Post payload ' . $msg, array('source' => $handle));
                break;
            case 'before-payload':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $beforeMsg . 'WP Remote Post  Before payload   ' . $msg, array('source' => $handle));
                break;

            case 'error':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $beforeMsg . 'WP Remote Post Error ' . $msg . "\n" . $this->payplus_get_space(), array('source' => $handle));
                break;
            case 'completed':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $beforeMsg . 'WP Remote Post Completed ' . $msg . "\n" . $this->payplus_get_space(), array('source' => $handle));
                break;
            case 'warning':
            case 'info':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $beforeMsg . $msg, array('source' => $handle));
                break;
            case 'space':
                $this->logging->log(PAYPLUS_LOG_INFO_LEVEL, $this->payplus_get_space(), array('source' => $handle));
                break;
        }
    }

    /**
     * @param $order_id
     * @param $dataRow
     * @return void
     */
    public function payplus_add_order_express_checkout($order_id, $dataRow)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'payplus_order';

        $order_id = absint($order_id);
        $transaction_uid = sanitize_text_field($dataRow['transaction']->uid);
        $four_digits = (!empty($dataRow['data']->card_information->four_digits)) ? sanitize_text_field($dataRow['data']->card_information->four_digits) : '';
        $number_of_payments = (!empty($dataRow['transaction']->payments->number_of_payments)) ? absint($dataRow['transaction']->payments->number_of_payments) : 0;
        $alternative_method_name = (!empty($dataRow['transaction']->alternative_method_name)) ? sanitize_text_field($dataRow['transaction']->alternative_method_name) : '';
        $type_payment = sanitize_text_field($dataRow['transaction']->type);
        $token_uid = (!empty($dataRow['data']->card_information->token)) ? sanitize_text_field($dataRow['data']->card_information->token) : '';
        $price = floatval($dataRow['transaction']->amount) * 100;
        $payplus_response = wp_json_encode($dataRow);
        $status_code = sanitize_text_field($dataRow['transaction']->status_code);

        $data = array(
            'order_id' => $order_id,
            'parent_id' => 0,
            'transaction_uid' => $transaction_uid,
            'method_payment' => 'credit-card',
            'page_request_uid' => '',
            'four_digits' => $four_digits,
            'number_of_payments' => $number_of_payments,
            'brand_name' => '',
            'approval_num' => '',
            'alternative_method_name' => $alternative_method_name,
            'type_payment' => $type_payment,
            'token_uid' => $token_uid,
            'price' => $price,
            'payplus_response' => $payplus_response,
            'related_transactions' => 0,
            'status_code' => $status_code,
            'delete_at' => 0,
        );

        $format = array(
            '%d',   // order_id
            '%d',   // parent_id
            '%s',   // transaction_uid
            '%s',   // method_payment
            '%s',   // page_request_uid
            '%s',   // four_digits
            '%d',   // number_of_payments
            '%s',   // brand_name
            '%s',   // approval_num
            '%s',   // alternative_method_name
            '%s',   // type_payment
            '%s',   // token_uid
            '%f',   // price
            '%s',   // payplus_response
            '%d',   // related_transactions
            '%s',   // status_code
            '%d',   // delete_at
        );

        $wpdb->insert(
            $table,
            $data,
            $format
        );
    }




    /**
     * @param $order_id
     * @param $dataRow
     * @return void
     */
    public function payplus_add_order($order_id, $dataRow)
    {
        global $wpdb;
        if (!WC_PayPlus::payplus_check_exists_table($this->_wpnonce)) {
            $is_multiple_transaction = $dataRow['is_multiple_transaction'];
            $parent_id = 0;
            $table = $wpdb->prefix . 'payplus_order';
            $rowOrder = $this->invoice_api->payplus_get_payments($order_id);

            if (count($rowOrder)) {
                $wpdb->update($table, array('delete_at' => 1), array('order_id' => $order_id));
            }

            if (!empty($dataRow['alternative_method_name']) && in_array($dataRow['alternative_method_name'], array('google-pay', 'apple-pay', 'bit', 'multipass', 'paypal', 'tav-zahav', 'valuecard', 'finitione'), true)) {
                $dataRow['method'] = $dataRow['alternative_method_name'];
            }
            /* parent payment */
            $data = array(
                'order_id' => intval($order_id),
                'parent_id' => intval($parent_id),
                'transaction_uid' => sanitize_text_field($dataRow['transaction_uid']),
                'method_payment' => ($is_multiple_transaction) ? "" : sanitize_text_field(strtolower($dataRow['method'])),
                'page_request_uid' => sanitize_text_field(strtolower($dataRow['page_request_uid'])),
                'four_digits' => (!empty($dataRow['four_digits'])) ? sanitize_text_field(strtolower($dataRow['four_digits'])) : '',
                'number_of_payments' => (!empty($dataRow['number_of_payments'])) ? intval($dataRow['number_of_payments']) : 0,
                'brand_name' => (!empty($dataRow['brand_name'])) ? sanitize_text_field($dataRow['brand_name']) : '',
                'approval_num' => (!empty($dataRow['approval_num'])) ? sanitize_text_field($dataRow['approval_num']) : '',
                'alternative_method_name' => (!empty($dataRow['alternative_method_name'])) ? sanitize_text_field($dataRow['alternative_method_name']) : '',
                'type_payment' => sanitize_text_field($dataRow['type']),
                'token_uid' => (!empty($dataRow['token_uid'])) ? sanitize_text_field($dataRow['token_uid']) : '',
                'price' => floatval($dataRow['amount']) * 100,
                'payplus_response' => wp_json_encode($dataRow),
                'related_transactions' => ($is_multiple_transaction) ? 1 : 0,
                'status_code' => sanitize_text_field($dataRow['status_code']),
                'delete_at' => 0,
            );

            $format = [
                '%d',
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%f',
                '%s',
                '%d',
                '%s',
                '%d',
            ];

            $wpdb->insert($table, $data, $format);

            $parent_id = $wpdb->insert_id;
            /* end parent payment */

            /*related transactions*/
            if ($is_multiple_transaction) {

                $dataMultiples = $dataRow['related_transactions'];
                for ($i = 0; $i < count($dataMultiples); $i++) {
                    $dataRow = (array) $dataMultiples[$i];
                    if (isset($dataRow['alternative_method_name']) && in_array($dataRow['alternative_method_name'], array('google-pay', 'apple-pay', 'bit', 'multipass', 'paypal', 'tav-zahav', 'valuecard', 'finitione'), true)) {
                        $dataRow['method'] = $dataRow['alternative_method_name'];
                    }
                    $data = array(
                        'order_id' => intval($order_id),
                        'parent_id' => intval($parent_id),
                        'transaction_uid' => sanitize_text_field($dataRow['transaction_uid']),
                        'method_payment' => (!$is_multiple_transaction) ? "" : sanitize_text_field(strtolower($dataRow['method'])),
                        'page_request_uid' => sanitize_text_field($dataRow['page_request_uid']),
                        'four_digits' => sanitize_text_field($dataRow['four_digits']),
                        'number_of_payments' => (!empty($dataRow['number_of_payments'])) ? intval($dataRow['number_of_payments']) : 0,
                        'brand_name' => (!empty($dataRow['brand_name'])) ? sanitize_text_field($dataRow['brand_name']) : '',
                        'approval_num' => (!empty($dataRow['approval_num'])) ? sanitize_text_field($dataRow['approval_num']) : '',
                        'alternative_method_name' => (!empty($dataRow['alternative_method_name'])) ? sanitize_text_field($dataRow['alternative_method_name']) : '',
                        'type_payment' => sanitize_text_field($dataRow['type']),
                        'token_uid' => (!empty($dataRow['token_uid'])) ? sanitize_text_field($dataRow['token_uid']) : '',
                        'price' => floatval($dataRow['amount']) * 100,
                        'payplus_response' => wp_json_encode($dataRow),
                        'delete_at' => 0,
                    );

                    $format = [
                        '%d',
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                        '%s',
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                        '%s',
                        '%s',
                        '%f',
                        '%s',
                        '%d',
                    ];

                    $wpdb->insert($table, $data, $format);
                }
            }
        }
    }


    /**
     * @param $metas
     * @return void
     */
    public function get_meta_data($metas)
    {
        $name = "";
        $index = 0;
        if (count($metas)) {
            foreach ($metas as $key => $meta) {
                if ($index) {
                    $name .= "," . $meta->display_key . " : " . $meta->value;
                } else {
                    $name .= $meta->display_key . " : " . $meta->value;
                }
                $index++;
            }
        }
        return $name;
    }

    public function pauplus_get_current_date()
    {

        $dateNow = new DateTime();
        $dateNow = $dateNow->format('Y-m-d H:i:s');
        return $dateNow;
    }

    /**
     * Handle order status changes to delete payplus_page_request_uid when order is cancelled
     *
     * @param int $order_id Order ID
     * @param string $old_status Old order status
     * @param string $new_status New order status
     * @param WC_Order $order Order object
     */
    public function handle_order_status_change($order_id, $old_status, $new_status, $order)
    {
        // Only proceed if the status was changed by a logged-in user who can edit orders
        // (admin, shop manager, etc.) — this covers admin screen, AJAX, and REST saves.
        // Automated changes (cron, IPN callbacks) have no logged-in user with this capability.
        if (!current_user_can('edit_shop_orders')) {
            return;
        }

        // Check if the new status is cancelled and the setting is enabled
        if ($new_status === 'cancelled' && $this->delete_page_request_uid_on_cancel) {

            // Only proceed if this order was processed by PayPlus gateway
            $payment_method = $order->get_payment_method();
            if (strpos($payment_method, 'payplus') !== false) {

                // Only flag once — avoid duplicate notes if hook fires multiple times
                $already_flagged = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_admin_cancelled', true);
                if (empty($already_flagged)) {
                    WC_PayPlus_Meta_Data::update_meta($order, ['payplus_admin_cancelled' => '1']);
                    $order->save();

                    $order->add_order_note(
                        __('PayPlus: Order marked as manually cancelled by admin — excluded from cron processing.', 'payplus-payment-gateway')
                    );

                    if ($this->logging) {
                        $this->payplus_add_log_all(
                            'payplus_admin_cancel',
                            sprintf(
                                'Order %d manually cancelled by admin — flagged payplus_admin_cancelled for cron exclusion.',
                                $order_id
                            )
                        );
                    }
                }
            }
        }

        // If the order is being un-cancelled (moved back from cancelled), remove the flag
        if ($old_status === 'cancelled' && $new_status !== 'cancelled') {
            $admin_cancelled = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_admin_cancelled', true);
            if (!empty($admin_cancelled)) {
                $order->delete_meta_data('payplus_admin_cancelled');
                $order->save();
            }
        }
    }
}
