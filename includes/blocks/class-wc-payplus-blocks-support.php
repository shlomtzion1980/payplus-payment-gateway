<?php
if (! defined('ABSPATH')) exit; // Exit if accessed directly

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentResult;
use Automattic\WooCommerce\Blocks\Payments\PaymentContext;

class WC_Gateway_Payplus_Payment_Block extends AbstractPaymentMethodType
{

    /**
     * The gateway instance.
     *
     * @var WC_PayPlus_Gateway
     */
    protected $gateway;

    /**
     * Payment method name/id/slug.
     *
     * @var string
     */
    protected $name = 'payplus-payment-gateway';

    public $orderId;
    public $displayMode;
    private $secretKey;
    public $iFrameHeight;
    public $iFrameWidth;
    public $hideOtherPayments;
    public $payPlusSettings;
    public $customIcons;
    public $importApplePayScript;
    public $applePaySettings;
    public $isSubscriptionOrder;
    public $isAutoPPCC;
    public $vat4All;
    public $hostedFieldsSettings;
    public $hideMainPayPlusGateway = false;

    /**
     * The main PayPlus gateway instance. Use get_main_payplus_gateway() to access it.
     *
     * @var null|WC_PayPlus_Gateway
     */
    protected $payplus_gateway = null;


    /**
     * Constructor
     *
     */
    public function __construct($payment_request_configuration = null)
    {
        add_action('woocommerce_rest_checkout_process_payment_with_context', [$this, 'add_payment_request_order_meta'], 8, 2);
    }

    /**
     * Initializes the payment method type.
     *
     * WooCommerce Blocks docs: called on every request — settings/options only.
     * Do not call WC()->payment_gateways->payment_gateways() here.
     *
     * @see https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/checkout-payment-methods/payment-method-integration/
     */
    public function initialize()
    {
        $this->settings = get_option("woocommerce_{$this->name}_settings", []);
        $this->payPlusSettings = get_option("woocommerce_payplus-payment-gateway_settings");
        $this->hostedFieldsSettings = get_option("woocommerce_payplus-payment-gateway-hostedfields_settings");
        $this->hideMainPayPlusGateway = isset($this->hostedFieldsSettings['hide_payplus_gateway']) && $this->hostedFieldsSettings['hide_payplus_gateway'] === 'yes' ? true : false;
        $this->displayMode = $this->settings['display_mode'] ?? null;
        $this->iFrameHeight = $this->settings['iframe_height'] ?? null;
        $this->iFrameWidth = $this->settings['iframe_width'] ?? '40%';
        $this->hideOtherPayments = boolval(isset($this->settings['hide_other_charge_methods']) && $this->settings['hide_other_charge_methods']) ?? null;
        $this->applePaySettings = get_option('woocommerce_payplus-payment-gateway-applepay_settings');
        $this->importApplePayScript = boolval(
            (isset($this->payPlusSettings['enable_apple_pay']) && $this->payPlusSettings['enable_apple_pay'] === 'yes')
            || (isset($this->applePaySettings['enabled']) && $this->applePaySettings['enabled'] === 'yes')
            || (isset($this->payPlusSettings['import_applepay_script']) && $this->payPlusSettings['import_applepay_script'] === 'yes')
        );
        $this->isAutoPPCC = boolval(isset($this->settings['auto_load_payplus_cc_method']) && $this->settings['auto_load_payplus_cc_method'] === 'yes');
        $this->customIcons = array_values(WC_PayPlus_Statics::getCardsLogos());
        // SECURITY FIX: respect test_mode (sandbox) and select dev_secret_key when in test mode, not always live secret
        $testMode = isset($this->payPlusSettings['api_test_mode']) && $this->payPlusSettings['api_test_mode'] === 'yes';
        $this->secretKey = $testMode ? ($this->payPlusSettings['dev_secret_key'] ?? null) : ($this->payPlusSettings['secret_key'] ?? null);

        // PayPlus gateway IDs from known list (options-level), not by booting all WC gateways.
        $this->settings['gateways'] = [
            'payplus-payment-gateway',
            'payplus-payment-gateway-bit',
            'payplus-payment-gateway-googlepay',
            'payplus-payment-gateway-applepay',
            'payplus-payment-gateway-multipass',
            'payplus-payment-gateway-paypal',
            'payplus-payment-gateway-tavzahav',
            'payplus-payment-gateway-valuecard',
            'payplus-payment-gateway-finitione',
            'payplus-payment-gateway-hostedfields',
            'payplus-payment-gateway-pos-emv',
            'payplus-payment-gateway-wire-transfers',
        ];

        // Filter out POS EMV gateway if "Show in Blocks Checkout" is not enabled
        $pos_emv_settings = get_option('woocommerce_payplus-payment-gateway-pos-emv_settings', []);
        $show_in_blocks_checkout = isset($pos_emv_settings['show_in_blocks_checkout']) && $pos_emv_settings['show_in_blocks_checkout'] === 'yes';
        if (!$show_in_blocks_checkout) {
            $this->settings['gateways'] = array_values(array_diff($this->settings['gateways'], ['payplus-payment-gateway-pos-emv']));
        }

        if (isset($this->applePaySettings['hide_apple_pay_checkout']) && $this->applePaySettings['hide_apple_pay_checkout'] === 'yes') {
            $this->settings['gateways'] = array_values(array_diff($this->settings['gateways'], ['payplus-payment-gateway-applepay']));
        }
    }

    /**
     * Returns the main PayPlus payment gateway class instance.
     *
     * @return new WC_PayPlus_Gateway
     */
    public function get_main_payplus_gateway()
    {
        if (!is_null($this->payplus_gateway)) {
            return $this->payplus_gateway;
        }
        $this->payplus_gateway = new WC_PayPlus_Gateway();
        return $this->payplus_gateway;
    }

    public function hostedFieldsData($order_id, $isPlaceOrder = false)
    {
        $options = get_option('woocommerce_payplus-payment-gateway_settings');
        $this->vat4All = isset($options['paying_vat_all_order']) ? boolval($options['paying_vat_all_order'] === "yes") : false;
        $testMode = boolval($options['api_test_mode'] === 'yes');
        $apiUrl = $testMode ? 'https://restapidev.payplus.co.il/api/v1.0/PaymentPages/generateLink' : 'https://restapi.payplus.co.il/api/v1.0/PaymentPages/generateLink';
        $apiKey = $testMode ? $options['dev_api_key'] : $options['api_key'];
        $secretKey = $testMode ? $options['dev_secret_key'] : $options['secret_key'];
        $paymentPageUid = $testMode ? $options['dev_payment_page_id'] : $options['payment_page_id'];

        if ($order_id !== "000") {
            WC()->session->set('randomHash', bin2hex(random_bytes(16)));
            $order = wc_get_order($order_id);

            if (! $order) {
                return;
            }
        }

        $WC_PayPlus_Gateway = $this->get_main_payplus_gateway();
        $WC_PayPlus_Gateway->payplus_add_log_all("hosted-fields-data", "HostedFields-Blocks(1): ($order_id) - Payment process started.");
        $discountPrice = 0;
        $products = array();
        $merchantCountryCode = substr(get_option('woocommerce_default_country'), 0, 2);
        WC()->customer->set_shipping_country($merchantCountryCode);
        WC()->cart->calculate_totals();
        $cart = WC()->cart->get_cart();

        $wc_tax_enabled = wc_tax_enabled();
        $isTaxIncluded = wc_prices_include_tax();

        if (isset($order) && $order) {
            // Restore PW Gift Cards data onto the gateway instance so that
            // payplus_get_products_by_order_id() includes gift card negative line items.
            // The filter fires during cart total calculation (before this runs), so the
            // WC_PayPlus singleton already holds the full session gift card data.
            if (empty($WC_PayPlus_Gateway->pwGiftCardData)) {
                $payplus_instance = WC_PayPlus::get_instance();
                if (!empty($payplus_instance->pwGiftCardData)) {
                    $WC_PayPlus_Gateway->pwGiftCardData = $payplus_instance->pwGiftCardData;
                } else {
                    // Fallback: read from order meta (saved by woocommerce_store_api_checkout_order_processed).
                    $saved = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_pw_gift_cards');
                    if (!empty($saved)) {
                        $WC_PayPlus_Gateway->pwGiftCardData = json_decode($saved, true);
                    }
                }
            }
            // Persist to order meta so the invoice generator can find it at IPN time
            // (a separate HTTP request where the session filter never fires).
            // This mirrors exactly what classic checkout's process_payment() does.
            if (!empty($WC_PayPlus_Gateway->pwGiftCardData)) {
                WC_PayPlus_Meta_Data::update_meta($order, ['payplus_pw_gift_cards' => wp_json_encode($WC_PayPlus_Gateway->pwGiftCardData)]);
            }

            $objectProducts = $WC_PayPlus_Gateway->payplus_get_products_by_order_id($order_id);
            foreach ($objectProducts->productsItems as $item) {
                $product = json_decode($item, true);
                $productId = isset($product['barcode']) ? $product['barcode'] : str_replace(' ', '', $product['name']);
                $product_name = $product['name'];
                $product_quantity = $product['quantity'];
                $product_total = $product['price'];
                $productVat = isset($product['vat_type']) ? $product['vat_type'] : 0;

                $products[] = array(
                    'title' => $product_name,
                    'priceProductWithTax' => number_format($product_total, 2, '.', ''),
                    'barcode' => $productId,
                    'quantity' => $product_quantity,
                    'vat_type' => $productVat,
                );
            }
        } elseif (count($cart)) {
            foreach ($cart as $cart_item_key => $cart_item) {
                $productId = $cart_item['product_id'];

                if (isset($cart_item['variation_id']) && !empty($cart_item['variation_id'])) {
                    $product = new WC_Product_Variable($productId);
                    $productData = $product->get_available_variation($cart_item['variation_id']);
                    $tax = (WC()->cart->get_total_tax()) ? WC()->cart->get_total_tax() / $cart_item['quantity'] : 0;
                    $tax = round($tax, $WC_PayPlus_Gateway->rounding_decimals);
                    $priceProductWithTax = round($productData['display_price'] + $tax, ROUNDING_DECIMALS);
                    $priceProductWithoutTax = round($productData['display_price'], ROUNDING_DECIMALS);
                } else {
                    $product = new WC_Product($productId);
                    $priceProductWithTax = round(wc_get_price_including_tax($product), ROUNDING_DECIMALS);
                    $priceProductWithoutTax = round(wc_get_price_excluding_tax($product), ROUNDING_DECIMALS);
                }


                $productVat = 0;

                if ($wc_tax_enabled) {
                    $productVat = $isTaxIncluded && $product->get_tax_status() === 'taxable' ? 0 : 1;
                    $productVat = $product->get_tax_status() === 'none' ? 2 : $productVat;
                    $productVat = $this->vat4All ? 0 : $productVat;
                }

                $products[] = array(
                    'title' => $product->get_title(),
                    'priceProductWithTax' => $priceProductWithTax,
                    'priceProductWithoutTax' => $priceProductWithoutTax,
                    'barcode' => ($product->get_sku()) ? (string) $product->get_sku() : (string) $productId,
                    'quantity' => $cart_item['quantity'],
                    'vat_type' => $productVat,
                    'org_product_tax' => $product->get_tax_status(),
                );
            }

            if (WC()->cart->get_total_discount()) {
                $discountPrice = round(floatval(WC()->cart->get_discount_total()), ROUNDING_DECIMALS);
            }
        }

        // this will be the create initial order data function that calls the curl to create at it's end.
        $checkout = WC()->checkout();

        // Get posted checkout data
        $billing_first_name = !empty($checkout->get_value('billing_first_name')) ? $checkout->get_value('billing_first_name') : "general-first-name";
        $billing_last_name  = !empty($checkout->get_value('billing_last_name')) ? $checkout->get_value('billing_last_name') : "general-last-name";
        $billing_email      = !empty($checkout->get_value('billing_email')) ? $checkout->get_value('billing_email') : "general@payplus.co.il";
        $shipping_address   = !empty($checkout->get_value('shipping_address_1')) ? $checkout->get_value('shipping_address_1') : "general-shipping-address";
        $phone              = !empty($checkout->get_value('billing_phone')) ? $checkout->get_value('billing_phone') : "050-0000000";

        // Building sample request to create a payment page
        $data = new stdClass();
        $data->payment_page_uid = $paymentPageUid;
        $data->refURL_success = site_url() . '?wc-api=payplus_gateway&hostedFields=true';
        $_wpnonce = wp_create_nonce('PayPlusGateWayNonce');
        $data->refURL_callback = get_site_url(null, '/?wc-api=callback_response&_wpnonce=' . $_wpnonce);
        $data->refURL_failure = site_url() . "/error-payment-payplus/";
        $data->refURL_cancel = site_url() . "/cancel-payment-payplus/";
        $data->create_token = true;
        $data->currency_code = get_woocommerce_currency();
        $data->charge_method = intval($WC_PayPlus_Gateway->settings['transaction_type']);

        /**
         * Origin domain is the domain of the page that is requesting the payment page.
         * This is necessary for the hosted fields to be able to communicate with the client website.
         */
        $data->refURL_origin = site_url();
        /**
         * Also notice that we set hosted_fields to true.
         */
        $data->hosted_fields = true;

        if (is_int($order_id)) {
            $payPlusInvoice = new PayplusInvoice;
            $customer = $payPlusInvoice->payplus_get_client_by_order_id($order_id);
            $data->customer = new stdClass();
            // Use real billing name for customer_name (matching main gateway behavior)
            // so tokens are saved with the correct billing identity.
            // $customer['name'] may contain the invoice name override which breaks token reuse.
            $billingName = '';
            if ($WC_PayPlus_Gateway->exist_company && !empty($order->get_billing_company())) {
                $billingName = $order->get_billing_company();
            } else {
                if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                    $billingName = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
                }
                if (!$billingName) {
                    $billingName = $order->get_billing_company();
                } elseif ($order->get_billing_company()) {
                    $billingName .= ' (' . $order->get_billing_company() . ')';
                }
            }
            $data->customer->customer_name = !empty($billingName) ? $billingName : $customer['name'];
            $data->customer->email = $customer['email'];
            $data->customer->phone = $customer['phone'];
            $data->customer->address = $customer['street_name'];
            $data->customer->city = $customer['city'];
            $data->customer->postal_code = $customer['postal_code'];
            $data->customer->country_iso = $customer['country_iso'];
            $data->customer->customer_external_number = $order->get_customer_id();

            $customer_invoice_name = WC_PayPlus_Meta_Data::get_meta($order_id, '_billing_customer_invoice_name');
            if (!empty($customer_invoice_name)) {
                $data->customer->customer_name_invoice = $customer_invoice_name;
            }

            // Pass vat_number matching main gateway logic so tokens are saved with consistent identity
            $customer_other_id = WC_PayPlus_Meta_Data::get_meta($order_id, '_billing_customer_other_id');
            if (!empty($customer_other_id)) {
                $data->customer->vat_number = $customer_other_id;
            } elseif (!empty($options['vat_number_field']) && $order->get_meta($options['vat_number_field'])) {
                $data->customer->vat_number = $order->get_meta($options['vat_number_field']);
            }

            $payingVat = isset($options['paying_vat']) && in_array($options['paying_vat'], [0, 1, 2]) ? $options['paying_vat'] : false;
            if ($payingVat) {
                $payingVat = $payingVat === "0" ? true : false;
                $payingVat = $payingVat === "1" ? false : true;
                $payingVat = $payingVat === "2" ? ($customer['country_iso'] !== trim(strtolower($options['paying_vat_iso_code'])) ? false : true) : $payingVat;
                $data->paying_vat = $payingVat;
            }
        } else {
            $data->customer = new stdClass();
            $data->customer->customer_name = "$billing_first_name $billing_last_name";
            $data->customer->email = $billing_email;
            $data->customer->phone = $phone;
        }

        foreach ($products as $product) {
            $item = new stdClass();
            $item->name = $product['title'];
            $item->quantity = $product['quantity'];
            $item->barcode = $product['barcode'];
            $item->price = $product['priceProductWithTax'];
            $item->vat_type = $product['vat_type'];
            $data->items[] = $item;
        }

        $randomHash = WC()->session->get('randomHash') ? WC()->session->get('randomHash') : bin2hex(random_bytes(16));
        WC()->session->set('randomHash', $randomHash);
        $data->more_info = $order_id === "000" ? $randomHash : $order_id;
        $shippingPrice = 0;
        if ($order_id !== "000" && isset($order) && $order) {
            WC()->session->set('order_awaiting_payment', $order_id);
        }

        $totalAmount = 0;
        foreach ($data->items as $item) {
            $totalAmount += $item->price * $item->quantity;
        }

        $data->amount = number_format($totalAmount, 2, '.', '');

        $payload = wp_json_encode($data, JSON_UNESCAPED_UNICODE);
        is_int($data->more_info) && $data->more_info === $order_id ? WC_PayPlus_Meta_Data::update_meta($order, ['payplus_payload' => $payload]) : null;
        if (WC()->session->get('hostedPayload') === $payload) {
            // WC()->session->set('hostedStarted', false);
            $WC_PayPlus_Gateway->payplus_add_log_all("hosted-fields-data", "HostedFields-Blocks(2): ($order_id)\nPayload is identical no need to run.");
            return WC()->session->get('hostedResponse');
        }

        $WC_PayPlus_Gateway->payplus_add_log_all("hosted-fields-data", "HostedFields-Blocks(3): ($order_id)\n$payload");

        WC()->session->set('hostedPayload', $payload);

        // Capture the exact page_request_uid + hostedFieldsUUID the browser's hosted
        // fields DOM is bound to (set into session by the initial setup-page create at
        // Blocks page load — same session keys as the classic path). When Place Order
        // fires, we MUST update THAT page — silently creating a new page via generateLink
        // would leave the browser bound to the old (placeholder) page, and the subsequent
        // charge would hit that stale page with placeholder customer data + random-hash
        // more_info. This mirrors the strict-Update guarantee applied to the classic
        // Hosted Fields flow in WC_PayPlus_HostedFields::update_hosted_page_for_order().
        $boundPageRequestUid = WC()->session->get('page_request_uid');
        $boundHostedFieldsUUID = WC()->session->get('hostedFieldsUUID');

        if ($isPlaceOrder && (empty($boundPageRequestUid) || empty($boundHostedFieldsUUID))) {
            $WC_PayPlus_Gateway->payplus_add_log_all(
                'hosted-fields-data',
                "Blocks Update ABORTED for Order #$order_id – no bound page_request_uid/hostedFieldsUUID in session. Customer must refresh."
            );
            WC()->session->set('payplus_hosted_update_failed', true);
            WC()->session->set('payplus_hosted_updated_for_order', 0);
            WC()->session->__unset('hostedPayload');
            WC()->session->__unset('hostedResponse');
            return wp_json_encode(['results' => ['status' => 'error'], 'data' => []]);
        }

        if ($isPlaceOrder && is_numeric($order_id) && (int) $order_id > 0) {
            WC_PayPlus_HostedFields::begin_hosted_charge_lock((int) $order_id);
        }

        // Strict Update when this is a real Place Order (isPlaceOrder=true). No fallback
        // to generateLink — that would create a new PayPlus page the browser cannot reach
        // and would let the old placeholder page get charged.
        $hostedResponse = WC_PayPlus_Statics::createUpdateHostedPaymentPageLink($payload, $isPlaceOrder, $isPlaceOrder);
        $hostedResponseArray = json_decode($hostedResponse, true);

        $returnedPageRequestUid = isset($hostedResponseArray['data']['page_request_uid'])
            ? $hostedResponseArray['data']['page_request_uid']
            : null;

        if ($isPlaceOrder) {
            // Must succeed AND must have updated the SAME page the browser is bound to.
            $updateOk = $returnedPageRequestUid === $boundPageRequestUid
                && (!isset($hostedResponseArray['results']['status']) || $hostedResponseArray['results']['status'] !== 'error');
        } else {
            // Non-place-order create: legacy behavior — any successful response is OK.
            $updateOk = !empty($returnedPageRequestUid)
                && (!isset($hostedResponseArray['results']['status']) || $hostedResponseArray['results']['status'] !== 'error');
        }

        if (!$updateOk) {
            $WC_PayPlus_Gateway->payplus_add_log_all(
                'hosted-fields-data',
                "Blocks Update FAILED for Order #$order_id – aborting charge. Bound PRUID: " . ($boundPageRequestUid ?: 'null') . " | Returned PRUID: " . ($returnedPageRequestUid ?: 'null') . " | Response: $hostedResponse"
            );
            // Invalidate the session so the customer is forced to refresh (which will
            // create a fresh setup page with a fresh page_request_uid).
            WC()->session->__unset('page_request_uid');
            WC()->session->__unset('hostedFieldsUUID');
            WC()->session->__unset('hostedPayload');
            WC()->session->__unset('hostedResponse');
            WC()->session->set('payplus_hosted_update_failed', true);
            WC()->session->set('payplus_hosted_updated_for_order', 0);
            WC_PayPlus_HostedFields::release_hosted_charge_lock();
            return wp_json_encode(['results' => ['status' => 'error'], 'data' => []]);
        }

        // Update succeeded on the SAME page the browser is bound to.
        if ($isPlaceOrder) {
            WC()->session->set('payplus_hosted_update_failed', false);
            WC()->session->set('payplus_hosted_updated_for_order', $order_id);
        }

        WC_PayPlus_Meta_Data::update_meta($order, ['payplus_page_request_uid' => $hostedResponseArray['data']['page_request_uid']]);
        WC_PayPlus_Meta_Data::append_pruid_history($order, $hostedResponseArray['data']['page_request_uid'], 'blocks_hosted');
        WC_PayPlus_Meta_Data::update_meta($order, ['payplus_embedded_payload' => $payload]);
        WC_PayPlus_Meta_Data::update_meta($order, ['payplus_embedded_update_page_response' => $hostedResponse]);

        return $hostedResponse;
    }
    /**
     * Add payment request data to the order meta as hooked on the
     * woocommerce_rest_checkout_process_payment_with_context action.
     *
     * @param PaymentContext $context Holds context for the payment.
     * @param PaymentResult  $result  Result object for the payment.
     */
    public function add_payment_request_order_meta(PaymentContext $context, PaymentResult &$result)
    {
        if ($this->name !== $context->payment_method) {
            return;
        }

        $data = $context->payment_data;
        // Use cached gateway instance for better performance
        $main_gateway              = $this->get_main_payplus_gateway();
        $this->orderId = $context->order->get_id();
        $order = $context->order;

        $this->isSubscriptionOrder = false;
        if (is_checkout()) {
            foreach (WC()->cart->get_cart() as $cart_item) {
                if (get_class($cart_item['data']) === "WC_Product_Subscription" || get_class($cart_item['data']) === "WC_Product_Subscription_Variation") {
                    $this->isSubscriptionOrder = true;
                    break;
                }
            }
        }

        $token_id = isset($context->payment_data['token']) ? $context->payment_data['token'] : false;
        $token = $token_id ? WC_Payment_Tokens::get($token_id) : false;

        // Hook into PayPlus error processing so that we can capture the error to payment details.
        // This error would have been registered via wc_add_notice() and thus is not helpful for block checkout processing.
        add_action(
            'wc_gateway_payplus_process_payment_error',
            function ($error) use (&$result) {
                $payment_details = $result->payment_details;
                $payment_details['errorMessage'] = wp_strip_all_tags($error);
                $result->set_payment_details($payment_details);
            }
        );

        $hostedStarted = WC()->session->get('hostedStarted') ? WC()->session->get('hostedStarted') : WC()->session->set('hostedStarted', 0);
        if ($context->payment_method === "payplus-payment-gateway-hostedfields") {
            // Double check IPN if enabled and page request UID exists
            // Use session flag to prevent multiple checks for the same order in the same session
            $session_key = 'payplus_ipn_checked_' . $this->orderId;
            $already_checked = WC()->session && WC()->session->get($session_key);

            $WC_PayPlus_Gateway = $this->get_main_payplus_gateway();
            if ($WC_PayPlus_Gateway && !$already_checked && isset($WC_PayPlus_Gateway->enableDoubleCheckIfPruidExists) && $WC_PayPlus_Gateway->enableDoubleCheckIfPruidExists) {
                $pruid_history = WC_PayPlus_Meta_Data::get_pruid_history($this->orderId);

                if (!empty($pruid_history)) {
                    if (WC()->session) {
                        WC()->session->set($session_key, true);
                    }

                    $PayPlusAdminPayments = new WC_PayPlus_Admin_Payments;
                    $_wpnonce = wp_create_nonce('_wp_payplusIpn');

                    foreach (array_reverse($pruid_history) as $entry) {
                        $uid = $entry['uid'];
                        $WC_PayPlus_Gateway->payplus_add_log_all('payplus_double_check', 'Hosted Fields Blocks Order ID: ' . $this->orderId . ' | PRUID: ' . $uid . ' | Source: ' . ($entry['source'] ?? ''));
                        $status = $PayPlusAdminPayments->payplusIpn(
                            $this->orderId, $_wpnonce,
                            false, true, true, false, false, false, true, false,
                            $uid
                        );
                        $WC_PayPlus_Gateway->payplus_add_log_all('payplus_double_check', 'Hosted Fields Blocks Order ID: ' . $this->orderId . ' | PRUID: ' . $uid . ' | Response Status: ' . ($status ? $status : 'null/empty'));

                        if ($status === "processing" || $status === "on-hold" || $status === "approved") {
                            $WC_PayPlus_Gateway->payplus_add_log_all('payplus_double_check', 'Hosted Fields Blocks Order ID: ' . $this->orderId . ' | PRUID: ' . $uid . ' | Status approved');
                            $result->set_status('success');
                            $payment_details = $result->payment_details;
                            $payment_details['order_id'] = $this->orderId;
                            $payment_details['redirect_url'] = $order->get_checkout_order_received_url();
                            $result->set_payment_details($payment_details);
                            return;
                        }
                    }
                    $WC_PayPlus_Gateway->payplus_add_log_all('payplus_double_check', 'Hosted Fields Blocks Order ID: ' . $this->orderId . ' | No approved PRUID found - Continuing');
                } else {
                    $WC_PayPlus_Gateway->payplus_add_log_all('payplus_double_check', 'Hosted Fields Blocks Order ID: ' . $this->orderId . ' | No PRUID history found - Skipping');
                }
            } elseif ($already_checked && $WC_PayPlus_Gateway) {
                $WC_PayPlus_Gateway->payplus_add_log_all('payplus_double_check', 'Hosted Fields Blocks Order ID: ' . $this->orderId . ' | Already checked - Skipping');
            }

            // Blocks: always run hostedFieldsData on every Place Order attempt.
            // Each Store API request is a separate HTTP call so there is no
            // risk of the hook firing twice in the same request.
            // We do NOT clear hostedPayload here — the cache-match guard
            // inside hostedFieldsData() compares the full JSON payload
            // (which includes the order ID in more_info) and will naturally
            // miss when the order or amounts change.  When the payload IS
            // identical (e.g. immediate retry with same data), skipping the
            // Update API call saves ~5 seconds.
            WC()->session->set('hostedStarted', 1);
            WC_PayPlus_HostedFields::begin_hosted_charge_lock((int) $this->orderId);

            $hostedResp = $this->hostedFieldsData($this->orderId, true);
            $hostedRespArr = !empty($hostedResp) ? json_decode($hostedResp, true) : null;
            if (empty($hostedRespArr) || (isset($hostedRespArr['results']['status']) && $hostedRespArr['results']['status'] === 'error')) {
                $payment_details = $result->payment_details;
                $payment_details['errorMessage'] = __('Payment setup could not be completed. Please refresh the page and try again.', 'payplus-payment-gateway');
                $result->set_payment_details($payment_details);
                $result->set_status('error');
                return;
            }

            // Hard guarantee (mirrors classic HostedFields::process_payment): only allow
            // the charge if the PayPlus payment page was verified as updated with THIS
            // order's real data in the current request. If the flag doesn't match, the
            // browser would otherwise submit the card against the initial "setup" page
            // that still has placeholder customer info (general-first-name/…) and a
            // random hash in more_info instead of the real order id.
            $verifiedOrderId = WC()->session ? WC()->session->get('payplus_hosted_updated_for_order') : 0;
            $hostedPayloadCheck = WC()->session ? WC()->session->get('hostedPayload') : '';
            $hostedPayloadArr = [];
            if (is_string($hostedPayloadCheck) && $hostedPayloadCheck !== '') {
                $decodedPayload = json_decode($hostedPayloadCheck, true);
                $hostedPayloadArr = is_array($decodedPayload) ? $decodedPayload : [];
            }
            $payloadMoreInfo = isset($hostedPayloadArr['more_info']) ? $hostedPayloadArr['more_info'] : '';
            $payloadAmount = isset($hostedPayloadArr['amount']) ? $hostedPayloadArr['amount'] : '';
            if (absint($verifiedOrderId) !== absint($this->orderId) || WC()->session->get('payplus_hosted_update_failed') || !WC_PayPlus_Statics::more_info_matches_order($payloadMoreInfo, $this->orderId) || !WC_PayPlus_Statics::hosted_amount_matches_order($payloadAmount, $order)) {
                if ($WC_PayPlus_Gateway) {
                    $WC_PayPlus_Gateway->payplus_add_log_all(
                        'hosted-fields-data',
                        "Blocks REFUSED to authorize charge for Order #{$this->orderId} – payment page not verified as updated (verifiedOrderId=" . ($verifiedOrderId ?: 'null') . "). Refusing to prevent placeholder-data payment."
                    );
                }
                WC()->session->set('payplus_hosted_update_failed', false);
                WC()->session->set('payplus_hosted_updated_for_order', 0);
                WC()->session->__unset('page_request_uid');
                WC()->session->__unset('hostedFieldsUUID');
                WC()->session->__unset('hostedPayload');
                WC()->session->__unset('hostedResponse');
                $payment_details = $result->payment_details;
                $payment_details['errorMessage'] = __('Payment setup could not be completed. Please refresh the page and try again.', 'payplus-payment-gateway');
                $result->set_payment_details($payment_details);
                $result->set_status('error');
                return;
            }

            $payment_details = $result->payment_details;
            $payment_details['order_id'] = $this->orderId;
            // REMOVED secret_key - SECURITY FIX: never publish the shared HMAC secret to the frontend
            $result->set_payment_details($payment_details);
            $result->set_status('pending');
        } else {
            if (!in_array($context->payment_method, $this->settings['gateways'])) {
                return;
            }

            $gatewaySettings = get_option("woocommerce_{$context->payment_method}_settings");

            if ($token || $context->payment_method === 'payplus-payment-gateway-pos-emv') {
                return;
            }

            if (in_array($gatewaySettings['display_mode'], ['iframe', 'redirect'])) {
                return;
            }

            if (isset($gatewaySettings['sub_hide_other_charge_methods'])) {
                $hideOtherPayments = $gatewaySettings['sub_hide_other_charge_methods'] == 2 ? $this->payPlusSettings['hide_other_charge_methods'] : $gatewaySettings['sub_hide_other_charge_methods'];
                $hideOtherPayments = $hideOtherPayments == 1 ? 'true' : 'false';
            } else {
                $hideOtherPayments = boolval($this->hideOtherPayments) ? 'true' : 'false';
            }

            $names = [
                "payplus-payment-gateway" => 'credit-card',
                "payplus-payment-gateway-bit" => 'bit',
                "payplus-payment-gateway-applepay" => 'apple-pay',
                "payplus-payment-gateway-googlepay" => 'google-pay',
                "payplus-payment-gateway-paypal" => 'paypal',
                "payplus-payment-gateway-multipass" => 'multipass',
                "payplus-payment-gateway-valuecard" => 'valuecard',
                "payplus-payment-gateway-tavzahav" => 'tav-zahav',
                "payplus-payment-gateway-finitione" => 'finitione',
                "payplus-payment-gateway-pos-emv" => 'posEmv',
                "payplus-payment-gateway-wire-transfers" => 'wire-transfers',
                "payplus-payment-gateway-hostedfields" => 'hostedFields'
            ];
            $chargeDefault = $names[$context->payment_method];

            $this->orderId = $context->order->get_id();
            $order = $context->order;
            $isSaveToken = $context->payment_data['wc-payplus-payment-gateway-new-payment-method'];

            if ($main_gateway->block_ip_transactions) {
                $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : "";
                if (filter_var($client_ip, FILTER_VALIDATE_IP) === false) {
                    $client_ip = ""; // Handle invalid IP scenario if necessary
                }
                $counts = array_count_values($main_gateway->get_payment_ips());
                $howMany = isset($counts[$client_ip]) ? $counts[$client_ip] : 0;
                if (in_array($client_ip, $main_gateway->get_payment_ips()) && $howMany >= $main_gateway->block_ip_transactions_hour) {
                    $result->set_payment_details([
                        'errorMessage' => __('Something went wrong with the payment page - This Ip is blocked', 'payplus-payment-gateway'),
                    ]);
                    wp_die(esc_html__('Something went wrong with the payment page - This Ip is blocked', 'payplus-payment-gateway'));
                }
            } else {
                $result->set_payment_details([]);
            }

            // Restore PW Gift Cards data onto the gateway instance before building the payload.
            // In Blocks checkout, the gateway's pwGiftCardData is never populated via process_payment(),
            // so we pull it from the WC_PayPlus singleton (which gets it via the pwgc_redeeming_session_data
            // filter during cart total calculation) — mirroring exactly what classic process_payment() does.
            $payplus_instance = WC_PayPlus::get_instance();
            if (!empty($payplus_instance->pwGiftCardData)) {
                $main_gateway->pwGiftCardData = $payplus_instance->pwGiftCardData;
                // Also persist it to order meta so the receipt_page() fallback and
                // any future requests (e.g. ajax_get_iframe_link) can access it.
                WC_PayPlus_Meta_Data::update_meta($order, ['payplus_pw_gift_cards' => wp_json_encode($main_gateway->pwGiftCardData)]);
            }

            // Build the payment payload locally — this is fast (no HTTP call).
            $payload = $main_gateway->generatePaymentLink($this->orderId, is_admin(), null, $subscription = false, $custom_more_info = '', $move_token = false, ['chargeDefault' => $chargeDefault, 'hideOtherPayments' => $hideOtherPayments, 'isSubscriptionOrder' => $this->isSubscriptionOrder]);

            // Save the payload and everything the async AJAX handler will need later.
            // The slow payPlusRemote() HTTP call is intentionally deferred to that handler.
            WC_PayPlus_Meta_Data::update_meta($order, [
                'payplus_payload'      => $payload,
                'payplus_payment_url'  => $main_gateway->payment_url,
                'payplus_async_method' => $context->payment_method,
            ]);
            if (isset($data['wc-payplus-payment-gateway-new-payment-method'])) {
                WC_PayPlus_Meta_Data::update_meta($order, [
                    'save_payment_method' => $data['wc-payplus-payment-gateway-new-payment-method'],
                ]);
            }

            // Return immediately so the Store API responds in < 1 s instead of 7-10 s.
            // The JS will call payplus_get_iframe_link via AJAX to get the actual link.
            $payment_details = $result->payment_details;
            $payment_details['order_id']            = $this->orderId;
            $payment_details['order_key']           = $order->get_order_key();
            // REMOVED secret_key - SECURITY FIX: never publish the shared HMAC secret to the frontend
            $payment_details['order_received_url']   = $order->get_checkout_order_received_url();
            $payment_details['payplus_iframe_async'] = true;
            $payment_details['front_nonce']          = wp_create_nonce('frontNonce');

            $result->set_payment_details($payment_details);
            $result->set_status('pending');
        }
    }


    /**
     * Returns if this payment method should be active. If false, the scripts will not be enqueued.
     *
     * @return boolean
     */
    /**
     * WooCommerce Blocks docs: decide activity from settings, not by constructing gateways.
     *
     * @return bool
     */
    public function is_active()
    {
        if (empty($this->settings['enabled']) || $this->settings['enabled'] !== 'yes') {
            return false;
        }

        if (
            $this->name === 'payplus-payment-gateway'
            && !is_admin()
            && isset($this->payPlusSettings['hide_main_pp_checkout'])
            && $this->payPlusSettings['hide_main_pp_checkout'] === 'yes'
        ) {
            return false;
        }

        if (
            $this->name === 'payplus-payment-gateway-applepay'
            && !is_admin()
            && isset($this->settings['hide_apple_pay_checkout'])
            && $this->settings['hide_apple_pay_checkout'] === 'yes'
        ) {
            return false;
        }

        return true;
    }

    /**
     * Returns an array of scripts/handles to be registered for this payment method.
     *
     * @return array
     */
    public function get_payment_method_script_handles()
    {
        $script_path = '/block/dist/js/woocommerce-blocks/blocks.min.js';
        $style_path = 'block/dist/css/woocommerce-blocks/style.css'; // Add path to your CSS file

        $script_asset = array(
            'dependencies' => array(),
            'version' => PAYPLUS_VERSION . '.' . filemtime(PAYPLUS_PLUGIN_DIR . $script_path)
        );
        $script_url = PAYPLUS_PLUGIN_URL . $script_path;
        $style_url = PAYPLUS_PLUGIN_URL . $style_path;

        // Register the script
        wp_register_script(
            'wc-payplus-payments-block',
            $script_url,
            $script_asset['dependencies'],
            $script_asset['version'],
            true
        );
        wp_localize_script(
            'wc-payplus-payments-block',
            'payplus_script',
            [
                'ajax_url' => admin_url('admin-ajax.php'),
                'frontNonce' => wp_create_nonce('frontNonce'),
                "hostedPayload" => WC()->session ? WC()->session->get('hostedPayload') : null,
            ]
        );

        // Register the style
        wp_register_style(
            'wc-payplus-payments-block-style',
            $style_url,
            array(), // Add dependencies if needed
            $script_asset['version']
        );

        // Enqueue the style
        wp_enqueue_style('wc-payplus-payments-block-style');

        // Set script translations if available
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('wc-payplus-payments-block', 'payplus-payment-gateway', PAYPLUS_PLUGIN_URL . 'languages/');
        }

        // Also ensure wp.i18n is available for the frontend
        wp_localize_script(
            'wc-payplus-payments-block',
            'payplus_i18n',
            [
                'processing_payment' => __('Processing your payment now', 'payplus-payment-gateway'),
                'generating_page' => __('Generating payment page', 'payplus-payment-gateway'),
                'loading_page' => __('Loading payment page', 'payplus-payment-gateway'),
                'click_to_close' => __('Click this to close.', 'payplus-payment-gateway'),
                'payment_error' => __('An error occurred while processing your payment. Please try again.', 'payplus-payment-gateway'),
                'payment_page_failed' => __('Error: the payment page failed to load.', 'payplus-payment-gateway'),
            ]
        );

        return ['wc-payplus-payments-block'];
    }

    /**
     * Returns an array of key=>value pairs of data made available to the payment methods script.
     *
     * @return array
     */
    public function get_payment_method_data()
    {
        $isSubscriptionOrder = false;
        if (is_page() && is_checkout()) {
            foreach (WC()->cart->get_cart() as $cart_item) {
                if (get_class($cart_item['data']) === "WC_Product_Subscription" || get_class($cart_item['data']) === "WC_Product_Subscription_Variation") {
                    $isSubscriptionOrder = true;
                    break;
                }
            }
        }

        $supports = ['products'];
        if (
            ($this->payPlusSettings['create_pp_token'] ?? '') === 'yes'
            || $this->name === 'payplus-payment-gateway'
            || $this->name === 'payplus-payment-gateway-hostedfields'
        ) {
            $supports[] = 'tokenization';
        }
        // Blocks hides a method from subscription carts unless these match the PHP gateway's supports
        // (WooCommerce Subscriptions with "Accept manual renewals" off).
        if (in_array($this->name, ['payplus-payment-gateway', 'payplus-payment-gateway-hostedfields', 'payplus-payment-gateway-googlepay', 'payplus-payment-gateway-applepay'], true)) {
            $supports = array_merge($supports, [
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
            ]);
        }

        // Per-method icons from known asset paths (same as each subgateway's iconURL).
        // Do not construct gateways here — initialize must stay options-only.
        $hide_icon = $this->get_setting('hide_icon', 'no');
        $icon_paths = [
            'payplus-payment-gateway' => 'assets/images/PayPlusLogo.svg',
            'payplus-payment-gateway-bit' => 'assets/images/bitLogo.png',
            'payplus-payment-gateway-googlepay' => 'assets/images/google-payLogo.png',
            'payplus-payment-gateway-applepay' => 'assets/images/apple-payLogo.png',
            'payplus-payment-gateway-multipass' => 'assets/images/multipassLogo.png',
            'payplus-payment-gateway-paypal' => 'assets/images/paypalLogo.png',
            'payplus-payment-gateway-tavzahav' => 'assets/images/verifoneLogo.png',
            'payplus-payment-gateway-valuecard' => 'assets/images/valuecardLogo.png',
            'payplus-payment-gateway-finitione' => 'assets/images/finitioneLogo.png',
            'payplus-payment-gateway-hostedfields' => 'assets/images/PayPlusLogo.svg',
            'payplus-payment-gateway-pos-emv' => 'assets/images/PayPlusLogo.svg',
            'payplus-payment-gateway-wire-transfers' => 'assets/images/wire-transfers.png',
        ];
        $icon = '';
        if ($hide_icon === 'no' && isset($icon_paths[$this->name])) {
            $icon = PAYPLUS_PLUGIN_URL . $icon_paths[$this->name];
        }

        return [
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'supports' => $supports,
            'showSaveOption' => (($this->settings['create_pp_token'] ?? ($this->payPlusSettings['create_pp_token'] ?? '')) == 'yes') ? true : false,
            'hasSavedTokens' => WC_Payment_Tokens::get_customer_tokens(get_current_user_id()),
            // REMOVED secretKey - SECURITY FIX: never publish the shared HMAC secret to the frontend
            'hideOtherPayments' => $this->hideOtherPayments,
            'hideMainPayPlusGateway' => $this->hideMainPayPlusGateway,
            'hostedFieldsIsMain' => (isset($this->hostedFieldsSettings['enabled']) && $this->hostedFieldsSettings['enabled'] === 'yes' && isset($this->hostedFieldsSettings['hosted_fields_is_main']) && $this->hostedFieldsSettings['hosted_fields_is_main'] === 'yes'),
            'multiPassIcons' => WC_PayPlus_Statics::getMultiPassIcons(),
            'isSubscriptionOrder' => $isSubscriptionOrder,
            'isLoggedIn' => is_user_logged_in(),
            'isAutoPPCC' => $this->isAutoPPCC,
            'importApplePayScript' => $this->importApplePayScript  && !wp_script_is('applePayScript', 'enqueued')  ? PAYPLUS_PLUGIN_URL . 'assets/js/scriptV2.js' . '?ver=' . PAYPLUS_VERSION : false,
            'show_hide_submit_button' => $this->name === 'payplus-payment-gateway-hostedfields' ? $this->settings['show_hide_submit_button'] ?? 'no' : 'no',
            'show_order_total' => isset($this->hostedFieldsSettings['show_order_total']) && $this->hostedFieldsSettings['show_order_total'] === 'yes',
            'enableDoubleCheckIfPruidExists' => isset($this->payPlusSettings['enable_double_check_if_pruid_exists']) && $this->payPlusSettings['enable_double_check_if_pruid_exists'] === 'yes' ? true : false,
            'enableOrderStatusPoll' => !isset($this->payPlusSettings['enable_order_status_poll']) || $this->payPlusSettings['enable_order_status_poll'] !== 'no',
            'showIframeRedirectLoader' => isset($this->payPlusSettings['show_iframe_redirect_loader']) && $this->payPlusSettings['show_iframe_redirect_loader'] === 'yes',
            'redirectingText' => __('Redirecting… Please wait — do not close this page', 'payplus-payment-gateway'),
            'processingPaymentText' => __('Processing payment…', 'payplus-payment-gateway'),
            'viewMode' => $this->displayMode !== 'default' ? $this->displayMode : ($this->payPlusSettings['display_mode'] ?? 'redirect'),
            "{$this->name}-settings" => [
                'displayMode' => $this->displayMode !== 'default' ? $this->displayMode : $this->payPlusSettings['display_mode'],
                'iFrameHeight' => $this->iFrameHeight . 'px',
                'iFrameWidth' => $this->iFrameWidth,
                // REMOVED secretKey - SECURITY FIX: never publish the shared HMAC secret to the frontend
                'hideOtherPayments' => $this->hideOtherPayments,
            ],
            'gateways' => $this->settings['gateways'],
            'customIcons' => $this->customIcons,
            'icon' => $icon,
            'weightEstimateActive' => ($this->payPlusSettings['transaction_type'] ?? '') === '2' && ($this->payPlusSettings['j5_weight_estimate_enabled'] ?? '') === 'yes',
            'weightEstimateFeeName' => !empty($this->payPlusSettings['j5_weight_estimate_name']) ? $this->payPlusSettings['j5_weight_estimate_name'] : __('Weight Estimate', 'payplus-payment-gateway'),
            'weightEstimateFeeMessage' => !empty($this->payPlusSettings['j5_weight_estimate_message']) ? $this->payPlusSettings['j5_weight_estimate_message'] : '',
        ];
    }
}
/**
 * Dummy Payments Blocks integration
 *
 * @since 1.0.3
 */
final class WC_Gateway_Payplus_credit_Card_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway';
}
final class WC_Gateway_Payplus_GooglePay_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-googlepay';
}
final class WC_Gateway_Payplus_ApplePay_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-applepay';
}
final class WC_Gateway_Payplus_Multipas_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-multipass';
}
final class WC_Gateway_Payplus_Bit_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-bit';
}
final class WC_Gateway_Payplus_TavZahav_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-tavzahav';
}
final class WC_Gateway_Payplus_Valuecard_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-valuecard';
}
final class WC_Gateway_Payplus_FinitiOne_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-finitione';
}
final class WC_Gateway_Payplus_Paypal_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-paypal';
}
final class WC_PayPlus_Gateway_HostedFields_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-hostedfields';
}
final class WC_PayPlus_Gateway_POS_EMV_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-pos-emv';
}

final class WC_Gateway_Payplus_WireTransfer_Block extends WC_Gateway_Payplus_Payment_Block
{
    protected $name = 'payplus-payment-gateway-wire-transfers';
}
