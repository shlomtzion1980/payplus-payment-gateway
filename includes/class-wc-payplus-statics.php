<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles and process WC PayPlus Orders Data.
 *
 */
class WC_PayPlus_Statics
{

    /**
     * @return string
     */
    public static function translateInvoiceType($invDocType)
    {
        switch ($invDocType) {
            case 'inv_tax':
                $docType = __('Tax Invoice', 'payplus-payment-gateway');
                break;
            case 'inv_tax_receipt':
                $docType = __('Tax Invoice Receipt ', 'payplus-payment-gateway');
                break;
            case 'inv_receipt':
                $docType = __('Receipt', 'payplus-payment-gateway');
                break;
            case 'inv_don_receipt':
                $docType = __('Donation Reciept', 'payplus-payment-gateway');
                break;
            case 'Refund Invoice':
                $docType = __('Refund Invoice', 'payplus-payment-gateway');
                break;
            case 'Refund Receipt':
                $docType = __('Refund Receipt', 'payplus-payment-gateway');
                break;
            default:
                $docType = __('Invoice', 'payplus-payment-gateway');
        }
        return $docType;
    }

    public static function pp_is_json($string)
    {
        json_decode($string);
        return (json_last_error() === JSON_ERROR_NONE);
    }

    public static function returnInvDocs($invoicesArray)
    {
        if (is_array($invoicesArray)) {
            foreach ($invoicesArray as $invDocType => $doc) {
                $invDcoNum = array_key_first($doc);
                $invDoc = $doc[$invDcoNum];
                $docType = WC_PayPlus_Statics::translateInvoiceType($invDocType); ?>
                <a class="invoicePlusButton" style="text-decoration: none;" target="_blank"
                    href="<?php echo esc_url($invDoc); ?>"><?php echo esc_html($docType); ?>
                    (<?php echo esc_html($invDcoNum); ?>)</a>
        <?php
            }
        }
    }

    /**
     * @return string HTML content as a string.
     */
    public static function invoicePlusDocsSelect($order_id, $options = [])
    {
        $refundsJson = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_refunds', true);
        $invoicesJson = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_plus_docs', true);
        $refundsArray = !empty($refundsJson) ? json_decode($refundsJson, true) : $refundsJson;
        $invoicesArray = !empty($invoicesJson) ? json_decode($invoicesJson, true) : $invoicesJson;
        $errorInvoice = WC_PayPlus_Meta_Data::get_meta($order_id, "payplus_error_invoice", true);

        $invDoc = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_originalDocAddress', true);
        $invDocType = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_type', true);
        $invDocNumber = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_numberD', true);
        $chargeText = __('Charge', 'payplus-payment-gateway');
        $refundsText = __('Refunds', 'payplus-payment-gateway');
        $docType = WC_PayPlus_Statics::translateInvoiceType($invDocType);


        ?>
        <div class="invoicePlusButtonContainer">
            <?php
            if (strlen($invDoc) > 0 && !is_array($refundsArray)) {
                if (!is_array($invoicesArray) || count($invoicesArray) === 1) {
            ?>
                    <a class="invoicePlusButton" style="text-decoration: none;" target="_blank" href="<?php echo esc_url($invDoc); ?>">
                        <?php echo esc_html($docType); ?> (<?php echo esc_html($invDocNumber); ?>)
                    </a>
                <?php
                } else {
                ?>
                    <button class="toggle-button invoicePlusButtonShow"></button>
                    <div class="hidden-buttons invoicePlusButtonHidden">
                        <?php
                        WC_PayPlus_Statics::returnInvDocs($invoicesArray); ?>
                    </div>
                <?php
                }
            } elseif (strlen($invDoc) > 0 && is_array($refundsArray)) { ?>
                <button class="toggle-button invoicePlusButtonShow"></button>
                <div class="hidden-buttons invoicePlusButtonHidden">

                    <?php if (!is_array($invoicesArray)) {
                        if (isset($options['no-headlines']) && $options['no-headlines'] !== true) { ?><h4>
                                <?php echo esc_html($chargeText); ?></h4><?php } ?>
                        <a class="invoicePlusButton" style="text-decoration: none;" target="_blank"
                            href="<?php echo esc_url($invDoc); ?>"><?php echo esc_html($docType); ?>
                            (<?php echo esc_html($invDocNumber); ?>)</a>
                    <?php
                    } else {
                        WC_PayPlus_Statics::returnInvDocs($invoicesArray);
                    }
                    if (isset($options['no-headlines']) && $options['no-headlines'] !== true) { ?><h4>
                            <?php echo esc_html($refundsText); ?></h4><?php } ?>
                    <?php
                    if (is_array($refundsArray)) {
                        foreach ($refundsArray as $docNumber => $doc) {
                            $docLink = $doc['link'];
                            $docText = WC_PayPlus_Statics::translateInvoiceType($doc['type']);
                    ?><a class="invoicePlusButton" style="text-decoration: none;" target="_blank"
                                href="<?php echo esc_url($docLink); ?>"><?php echo esc_html("$docText ($docNumber)"); ?></a>
                    <?php
                        }
                    }
                    ?>
                </div>
        </div>
        <?php   } elseif (is_array($refundsArray)) {
                if (count($refundsArray) > 1) { ?>
            <button class="toggle-button invoicePlusButtonShow"></button>
            <div class="hidden-buttons invoicePlusButtonHidden">
            <?php
                }
                foreach ($refundsArray as $docNumber => $doc) {
                    $docLink = $doc['link'];
                    $docText = WC_PayPlus_Statics::translateInvoiceType($doc['type']);
            ?><a class="invoicePlusButton" style="text-decoration: none;" target="_blank"
                    href="<?php echo esc_url($docLink); ?>"><?php echo esc_html("$docText ($docNumber)"); ?></a>
            <?php
                }
                if (count($refundsArray) > 1) { ?>
            </div>
        <?php
                }
            } elseif ($errorInvoice) { ?>
        <p class='link-invoice-error'>
            <?php echo is_array($errorInvoice) ? esc_html((json_decode($errorInvoice['body'] ?? '', true) ?: [])['error'] ?? '') : esc_html($errorInvoice); ?>
        </p><?php
            }
        }

        public static function getId($nonce)
        {
            if (!wp_verify_nonce($nonce, 'getIdNonce')) {
                return null;
            }
            $order_id = isset($_GET['id']) ? intval($_GET['id']) : (isset($_GET['post']) ? intval($_GET['post']) : null);
            return intval($order_id);
        }

        public static function addInlineScript($inLineScript)
        {
            $script = 'document.addEventListener("DOMContentLoaded", function() { 
                ' . $inLineScript . ' 
            });';
            wp_add_inline_script('jquery', $script);
        }

        /**
         *
         * Choose which metabox we are using and call || display the correct function.
         *
         * @param object $post
         * @param string $metabox
         * 
         * @return string
         */
        public static function payPlusOrderMetaBox($post, $metaBox)
        {
            $nonce = wp_create_nonce('getIdNonce');
            $boxType = $metaBox['args']['metaBoxType'];
            $order_id = property_exists($post, 'id') === true ? $post->get_id() : WC_PayPlus_Statics::getId($nonce);
            if (!empty($order_id)) {
                if ($boxType === 'payplusInvoice') {
                    $refundsJson = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_refunds', true);
                    $refundsArray = !empty($refundsJson) ? json_decode($refundsJson, true) : $refundsJson;
                    $invDoc = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_originalDocAddress', true);
                    $invDocType = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_type', true);
                    $invDocNumber = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_numberD', true);
                    $payPlusInvoiceDocs = json_decode(WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_plus_docs', true), true);

                    $chargeText = __('Charge', 'payplus-payment-gateway');
                    $refundsText = __('Refunds', 'payplus-payment-gateway');

                    if (is_array($payPlusInvoiceDocs)) { ?>
                <div>
                    <h4><?php echo esc_html($chargeText); ?></h4>
                    <?php
                        foreach ($payPlusInvoiceDocs as $invDocType => $inv) {
                            $docType = WC_PayPlus_Statics::translateInvoiceType($invDocType);
                            $invDocNumber = array_key_first($inv);
                            $invDocUrl = reset($inv);
                            if (strlen($invDocUrl) > 0) { ?>

                            <a class="link-invoice" style="text-decoration: none;" target="_blank"
                                href="<?php echo esc_url($invDocUrl); ?>"><?php echo esc_html($docType); ?>
                                (<?php echo esc_html($invDocNumber); ?>)</a>

                    <?php
                            }
                        }
                    ?>
                </div>
                <?php
                    } else {
                        if (strlen($invDoc) > 0) {
                            $docType = WC_PayPlus_Statics::translateInvoiceType($invDocType);
                ?>
                    <div>
                        <h4><?php echo esc_html($chargeText); ?></h4>
                        <a class="link-invoice" style="text-decoration: none;" target="_blank"
                            href="<?php echo esc_url($invDoc); ?>"><?php echo esc_html($docType); ?>
                            (<?php echo esc_html($invDocNumber); ?>)</a>
                    </div>
                <?php
                        }
                    }

                    if (is_array($refundsArray)) {
                ?>
                <div>
                    <h4><?php echo esc_html($refundsText); ?></h4>
                    <?php
                        foreach ($refundsArray as $docNumber => $doc) {
                            $docLink = $doc['link'];
                            $docText = WC_PayPlus_Statics::translateInvoiceType($doc['type']);
                    ?>
                        <a class="link-invoice" style="text-decoration: none;" target="_blank"
                            href="<?php echo esc_url($docLink); ?>"><?php echo esc_html("$docText ($docNumber)"); ?></a>
                    <?php
                        }
                    ?>
                </div>
<?php
                    }
                }
                if ($boxType === 'payplus') {
                    $responsePayPlus = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_response', true);
                    $manualOrderPayments = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_order_payments', true) ? json_decode(WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_order_payments', true), true) : false;
                    $responseArray = json_decode($responsePayPlus, true);
                    if (!empty($responsePayPlus) && json_last_error() !== JSON_ERROR_NONE) {
                        $error_message = json_last_error_msg();
                        $fixedJson = WC_PayPlus_Statics::fixMalformedJson($responsePayPlus);
                        $payPlusFixedJson = ['payplus_responses' => $fixedJson];
                        $order = wc_get_order($order_id);
                        WC_PayPlus_Meta_Data::update_meta($order, $payPlusFixedJson);
                        $responseArray = json_decode($fixedJson, true);
                    }
                    if (isset($responseArray) && is_array($responseArray)) {
                        $payPlusType = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_type', true);
                        $totalAmount = $responseArray['amount'] ?? $responseArray['data']['transaction']['amount'];
                        if (!is_null($totalAmount)) {
                            if (!isset($responseArray['related_transactions'])) {
                                $emvMethod = isset($responseArray['data']['data']['card_information']) ? "credit-card" : null;
                                $amount = $responseArray['amount'] ?? $responseArray['data']['transaction']['amount'] ?? null;
                                $method = $responseArray['method'] ?? $responseArray['data']['transaction']['alternative_method_name'] ?? $emvMethod;
                                $brand = $responseArray['brand_name'] ?? $responseArray['data']['data']['card_information']['brand_id'] ?? null;
                                $issuer = $responseArray['issuer_name'] ?? $responseArray['data']['data']['card_information']['clearing_id'] ?? null;
                                $type = $payPlusType ? $payPlusType : $responseArray['type'] ?? $responseArray['data']['transaction']['type'] ?? null;
                                $date = $responseArray['date'] ?? $responseArray['data']['transaction']['date'] ?? null;
                                $number = $responseArray['number'] ?? $responseArray['data']['transaction']['number'] ?? null;
                                $fourDigits = $responseArray['four_digits'] ?? $responseArray['data']['data']['card_information']['four_digits'] ?? null;
                                $expMonth = $responseArray['expiry_month'] ?? $responseArray['data']['data']['card_information']['expiry_month'] ?? null;
                                $expYear = $responseArray['expiry_year'] ?? $responseArray['data']['data']['card_information']['expiry_year'] ?? null;
                                $numOfPayments = $responseArray['number_of_payments'] ?? $responseArray['data']['transaction']['payments']['number_of_payments'] ?? null;
                                $voucherNum = $responseArray['voucher_num'] ?? $responseArray['data']['transaction']['voucher_number'] ?? null;
                                $approvalNum = $responseArray['approval_num'] ?? $responseArray['data']['transaction']['approval_num'] ?? null;
                                $statusCode = $responseArray['status_code'] ?? $responseArray['data']['transaction']['status_code'] ?? null;
                                $status = $responseArray['status'] ?? $responseArray['data']['transaction']['status'] ?? null;
                                $status = $status === "rejected" ? "<span style='color: red;'>Rejected</span>" : $status;
                                $status = $status === "approved" ? "Approved" : $status;
                                $status = isset($responseArray['data']['transaction']['approval_number']) ? "Approved" : $status;
                                if (!empty(WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_j5_cancelled', true))) {
                                    $status = "<span style='color: red;'>" . esc_html__('J5 Cancelled by admin', 'payplus-payment-gateway') . "</span>";
                                }
                                $tokeUid = $responseArray['token_uid'] ?? $responseArray['data']['data']['card_information']['token_number'] ?? null;
                                $j5Charge = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_charged_j5_amount') ?? null;
                                $identificationNumber = $responseArray['identification_number'] ?? $responseArray['data']['transaction']['identification_number'] ?? null;
                                echo wp_kses_post(WC_PayPlus_Statics::createPayPlusDataBox($statusCode, $status, $amount, $method, $brand, $issuer, $type, $number, $fourDigits, $expMonth, $expYear, $numOfPayments, $voucherNum, $approvalNum, $tokeUid, $j5Charge, $date, false, $identificationNumber));
                            } else {
                                foreach ($responseArray['related_transactions'] as $transaction) {
                                    $amount = $transaction['amount'];
                                    $method = $transaction['method'];
                                    $brand = $transaction['brand_name'];
                                    $issuer = $transaction['issuer_name'] ?? $transaction['clearing_name'];
                                    $type = $transaction['type'];
                                    $number = $transaction['number'];
                                    $date = $transaction['date'];
                                    $fourDigits = $transaction['four_digits'];
                                    $expMonth = $transaction['expiry_month'];
                                    $expYear = $transaction['expiry_year'];
                                    $numOfPayments = $transaction['number_of_payments'] ?? null;
                                    $voucherNum = $transaction['voucher_num'] ?? null;
                                    $approvalNum = $transaction['approval_num'] ?? null;
                                    $tokeUid = $transaction['token_uid'];
                                    $j5Charge = null;
                                    $statusCode = $transaction['status_code'] ?? null;
                                    $status = $transaction['status'] ?? null;
                                    $status = $status === "rejected" ? "<span style='color: red;'>Rejected</span>" : $status;
                                    $status = $status === "approved" ? "Approved" : $status;
                                    $identificationNumber = $transaction['identification_number'] ?? null;
                                    echo wp_kses_post(WC_PayPlus_Statics::createPayPlusDataBox($statusCode, $status, $amount, $method, $brand, $issuer, $type, $number, $fourDigits, $expMonth, $expYear, $numOfPayments, $voucherNum, $approvalNum, $tokeUid, $j5Charge, $date, false, $identificationNumber));
                                    echo '<br><span style="border: 1px solid #000;display: block;width: 100%;"></span></br>';
                                }
                                echo esc_html(__('Total of payments: ', 'payplus-payment-gateway')) . esc_html($totalAmount);
                            }
                        }
                    }
                    if ($manualOrderPayments && is_array($manualOrderPayments)) {
                        foreach ($manualOrderPayments as $manualPayment) {
                            $amount = $manualPayment['price'] ?? null;
                            $method = $manualPayment['method_payment'] ?? null;
                            $brand = $manualPayment['brand_name'] ?? null;
                            $issuer = $manualPayment['issuer_name'] ?? null;
                            $type = $manualPayment['type'] ?? null;
                            $number = $manualPayment['order_id'] ?? null;
                            $fourDigits = $manualPayment['create_at'] ?? null;
                            $expMonth = $manualPayment['expiry_month'] ?? null;
                            $expYear = $manualPayment['expiry_year'] ?? null;
                            $numOfPayments = $manualPayment['number_of_payments'] ?? null;
                            $voucherNum = $manualPayment['order_id'] ?? null;
                            $approvalNum = $manualPayment['approval_num'] ?? null;
                            $tokeUid = $manualPayment['token_uid'] ?? null;
                            $j5Charge = null;
                            $status = WC_PayPlus_Meta_Data::get_meta($order_id, 'payplus_invoice_numberD') ? "Successful" : null;
                            $statusCode = $manualPayment['status_code'] ?? null;
                            $identificationNumber = $manualPayment['identification_number'] ?? null;
                            echo wp_kses_post(WC_PayPlus_Statics::createPayPlusDataBox($statusCode, $status, $amount, $method, $brand, $issuer, $type, $number, $fourDigits, $expMonth, $expYear, $numOfPayments, $voucherNum, $approvalNum, $tokeUid, $j5Charge, "", true, $identificationNumber));
                            echo '<br><span style="border: 1px solid #000;display: block;width: 100%;"></span></br>';
                        }
                    }
                }
            }
        }

        /**
         *
         * Fix malformed json that contains " (Double Geresh) in the string data.
         *
         * @param string $json
         * 
         * @return string
         */
        public static function fixMalformedJson($json)
        {
            $replacedJson = str_replace('{"', '{#', $json);
            $replacedJson = str_replace('"}', '#}', $replacedJson);
            $replacedJson = str_replace('":"', '#:#', $replacedJson);
            $replacedJson = str_replace('","', '#,#', $replacedJson);
            $replacedJson = str_replace('":', '#:', $replacedJson);
            $replacedJson = str_replace(',"', ',#', $replacedJson);
            $replacedJson = str_replace('"', 'U+2033', $replacedJson);
            $replacedJson = str_replace('#', '"', $replacedJson);
            return $replacedJson;
        }

        /**
         *
         * Create metabox data of PayPlus charges || authorizations and display it.
         *
         * @param string $statusCode
         * @param float $amount
         * @param string $type
         * @param int $number
         * @param int $fourDigits
         * @param int $expMonth
         * @param int $expYear
         * @param int $numOfPayments
         * @param string $voucherNum
         * @param string $approvalNum
         * @param string $tokeUid
         * @param int $j5Charge
         * @param string $identificationNumber
         * 
         * @return string
         */
        public static function createPayPlusDataBox($statusCode, $status, $amount, $method, $brand, $issuer, $type, $number, $fourDigits, $expMonth, $expYear, $numOfPayments, $voucherNum, $approvalNum, $tokeUid, $j5Charge, $date, $paymentType = false, $identificationNumber = null)
        {
            $type_text = ($type == "Approval" || $type == "Check") ? __('Pre-Authorization', 'payplus-payment-gateway') : __('Payment', 'payplus-payment-gateway');
            $type_text = $paymentType ? __('Manual Payment', 'payplus-payment-gateway') : $type_text;
            $expMonthYear = "$expMonth/$expYear";
            $digitsLabel = ($method === 'bank' || $method === 'wire-transfers' || $method === 'bank-transfer')
                ? __('Account', 'payplus-payment-gateway')
                : __('Last Digits', 'payplus-payment-gateway');

            // Build identification number row if exists
            $identificationRow = '';
            if (!empty($identificationNumber)) {
                $identificationRow = '<tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('ID #', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">' . $identificationNumber . '</td></tr>';
            }

            $box = sprintf(
                '<div style="font-weight:600;">PayPlus %s %s</div>
                        <table class="payPlusMetaBox" style="border-collapse:collapse">
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Transaction#', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('DateTime', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Method', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Brand', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Issuer', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Type', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . $digitsLabel . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Expiry Date', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Payments', 'payplus-payment-gateway') . '</td><td style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            %s
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Voucher #', 'payplus-payment-gateway') . '</td><td  style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="border-bottom:1px solid #000;vertical-align:top;">' . __('Approval #', 'payplus-payment-gateway') . '</td><td  style="border-bottom:1px solid #000;vertical-align:top;">%s</td></tr>
                            <tr><td style="vertical-align:top;">' . __('Token', 'payplus-payment-gateway') . '</td><td style="vertical-align:top;font-size:10px;">%s</td></tr>
                            <tr><td style="vertical-align:top;">' . __('Total:', 'payplus-payment-gateway') . '</td><td style="vertical-align:top;">%s</td></tr>
                            <tr><td style="vertical-align:top;">' . __('Status:', 'payplus-payment-gateway') . '</td><td style="vertical-align:top;">%s</td></tr>
                        </table>
                    ',
                $type_text,
                $status,
                $number,
                $date,
                $method,
                $brand,
                $issuer,
                $type,
                $fourDigits,
                $expMonthYear,
                $numOfPayments,
                $identificationRow,
                $voucherNum,
                $approvalNum,
                $tokeUid,
                $j5Charge ? $j5Charge : $amount,
                $status,
            );
            return $box;
        }

        public static function sanitize_postal_code($postal_code)
        {
            // Allow only alphanumeric characters and spaces (common in postal codes)
            return preg_replace('/[^A-Za-z0-9 ]/', '', sanitize_text_field($postal_code));
        }

        public static function sanitize_object($object)
        {
            if (is_object($object)) {
                foreach ($object as $property => $value) {
                    if ($property === 'postal_code') {
                        $object->$property = WC_PayPlus_Statics::sanitize_postal_code($value);
                    } elseif (is_string($value)) {
                        $object->$property = sanitize_text_field($value);
                    } elseif (is_array($value)) {
                        $object->$property = array_map(function ($item) {
                            return is_object($item) ? WC_PayPlus_Statics::sanitize_object($item) : sanitize_text_field($item);
                        }, wp_unslash($value));
                    } elseif (is_object($value)) {
                        $object->$property = WC_PayPlus_Statics::sanitize_object($value);
                    }
                }
            }
            return $object;
        }


        public static function sanitize_recursive($value)
        {
            if (is_array($value)) {
                return array_map([self::class, 'sanitize_recursive'], $value);
            } else {
                return sanitize_text_field($value);
            }
        }

        /**
         * Check if a variable (or array element) is set and equals a specific value.
         *
         * @param mixed $var The variable or array to check.
         * @param mixed $val The value to compare against.
         * @param string|false $string Optional key to access a specific array element.
         * @return bool True if the condition is met, false otherwise.
         */
        public static function ppIsSetAnd($var, $val, $string = false)
        {
            $var = is_string($string) ? $var[$string] : $var;
            return isset($var) && $var === $val;
        }


        /**
         * @param $url
         * @param $payload
         * @param $method
         * @return array|WP_Error
         */
        public static function payplusPost($payload = [], $method = "post", $blocking = true)
        {
            $options = get_option('woocommerce_payplus-payment-gateway_settings');
            $testMode = boolval($options['api_test_mode'] === 'yes');
            $url = $testMode === true ? PAYPLUS_PAYMENT_URL_DEV . 'Transactions/updateMoreInfos' : PAYPLUS_PAYMENT_URL_PRODUCTION . 'Transactions/updateMoreInfos';
            $apiKey = $testMode === true ? $options['dev_api_key'] : $options['api_key'];
            $secretKey = $testMode === true ? $options['dev_secret_key'] : $options['secret_key'];

            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : "";
            $args = array(
                'body' => $payload,
                'timeout' => $blocking ? '60' : '5',
                'redirection' => '5',
                'httpversion' => '1.0',
                'blocking' => (bool) $blocking,
                'headers' => array(
                    'domain' => home_url(),
                    'User-Agent' => "WordPress $userAgent",
                    'Content-Type' => 'application/json',
                    'Authorization' => '{"api_key":"' . $apiKey . '","secret_key":"' . $secretKey . '"}',
                    'X-versionpayplus' => PAYPLUS_VERSION,
                )
            );
            if ($method == "post") {
                $response = wp_remote_post($url, $args);
            } else {
                $response = wp_remote_get($url, $args);
            }

            return $response;
        }

        /**
         * Records the plugin version on a PayPlus transaction (more_info_4), once per transaction.
         * PayPlus does not keep more_info_4 from the payment page request, so it is set on the transaction itself.
         *
         * @param int    $order_id
         * @param string $transaction_uid
         * @return void
         */
        public static function sendPluginVersion($order_id, $transaction_uid)
        {
            $payload = wp_json_encode(array(
                'transaction_uid' => (string) $transaction_uid,
                'more_info_4'     => PAYPLUS_VERSION,
            ));
            self::payplusPost($payload, 'post', false);
            wc_get_logger()->info(
                'Plugin Version: ' . PAYPLUS_VERSION . ' - Order #' . (int) $order_id . ' | more_info_4 (plugin version) sent for transaction ' . $transaction_uid,
                array('source' => 'payplus_payment_complete')
            );
        }

        /**
         * Adds the plugin version (more_info_4) to payment page requests that do not set it yet.
         *
         * @param string $url
         * @param mixed  $payload
         * @return mixed
         */
        private static function withPluginVersion($url, $payload)
        {
            if (!preg_match('#/PaymentPages/(generateLink|Update/)#', (string) $url)) {
                return $payload;
            }
            $data = is_string($payload) ? json_decode($payload, true) : $payload;
            if (!is_array($data) || isset($data['more_info_4'])) {
                return $payload;
            }
            $data['more_info_4'] = PAYPLUS_VERSION;
            return is_string($payload) ? wp_json_encode($data, JSON_UNESCAPED_UNICODE) : $data;
        }

        public static function getCardsLogos()
        {
            $iconsArray = [
                'visa' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "visa.png",
                'discover' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "discover.png",
                'amex' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "amex.png",
                'max' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "max.png",
                'isracard' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "isracard.png",
                'diners' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "diners.png",
                'maestro' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "maestro.png",
                'mastercard' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "mastercard.png",
                'jcb' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "jcb.png",
            ];

            $options = get_option('woocommerce_payplus-payment-gateway_settings', []);
            $iconsReturn = [];
            if (isset($options['cards'])) {
                foreach ($options['cards'] as $cards) {
                    if (array_key_exists($cards, $iconsArray)) {
                        $iconsReturn[$cards] = $iconsArray[$cards];
                    }
                }
            }
            return $iconsReturn;
        }

        public static function getMultiPassIcons()
        {
            $iconsArray = [
                'buyme' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/buyme.png",
                'rami-levy' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/rami-levy.png",
                'yenot-bitan' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/yenot-bitan.png",
                'hitech-zone' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/hitech-zone.png",
                'jd-club' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/jd-club.png",
                'club-911' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/club-911.png",
                'forever-21' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/forever-21.png",
                'dolce-vita' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/dolce-vita.png",
                'dolce-vita-moadon-shelra' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/dolce-vita-moadon-shelra.png",
                'payis-plus-moadon-mifal-hapayis' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/payis-plus-moadon-mifal-hapayis.png",
                'gold-tsafon' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/gold-tsafon.png",
                'dolce-vita-i-student' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/dolce-vita-i-student.png",
                'yerushalmi' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/yerushalmi.png",
                'dolce-vita-cal' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/dolce-vita-cal.png",
                'extra-bonus-tapuznet' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/extra-bonus-tapuznet.png",
                'bituah-yashir' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/bituah-yashir.png",
                'nofshonit' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/nofshonit.png",
                'ksharim-plus' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/ksharim-plus.png",
                'swagg' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/swagg.png",
                'raayonit' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/raayonit.png",
                'share-spa' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/share-spa.png",
                'gifta' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/gifta.png",
                'mega-lean' => PAYPLUS_PLUGIN_URL_ASSETS_IMAGES . "multipass-fading-icons/mega-lean.png",
            ];

            $options = get_option('payplus-payment-gateway-multipass', []);
            $iconsReturn = [];
            if (isset($options['clubs'])) {
                foreach ($options['clubs'] as $club) {
                    if (array_key_exists($club, $iconsArray)) {
                        $iconsReturn[$club] = $iconsArray[$club];
                    }
                }
            }
            return $iconsReturn;
        }

        /**
         * @param $url
         * @param array|string $payload
         * @param $method
         * @return array|WP_Error
         */
        public static function payPlusRemote($url, $payload, $method = "post")
        {
            $payload = self::withPluginVersion($url, $payload);

            // If initial payload is an array, convert to JSON string.
            if (is_array($payload)) {
                $payload = wp_json_encode($payload, JSON_UNESCAPED_UNICODE);
            }
            // Now $payload is a string (if original was array) or original type (if not array e.g. already a string).

            $options   = get_option('woocommerce_payplus-payment-gateway_settings');
            $testMode  = boolval($options['api_test_mode'] === 'yes');
            $apiKey    = $testMode === true ? $options['dev_api_key'] : $options['api_key'];
            $secretKey = $testMode === true ? $options['dev_secret_key'] : $options['secret_key'];

            // Apply filter if dev mode is enabled. $payload might change type here.
            if (isset($options['enable_dev_mode']) && $options['enable_dev_mode'] === "yes") {
                $payload = apply_filters('payplus_remote_payload', $payload);
            }

            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : "";

            $request_body_for_args = [];
            if (strtolower($method) !== 'post') { // For GET or other non-POST methods
                if (is_string($payload)) {
                    // If $payload is a string, try to decode it as JSON.
                    $decoded = json_decode($payload, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $request_body_for_args = $decoded; // Use the decoded array for GET's query params
                    } else {
                        // If it's a string but not valid JSON, or json_decode doesn't return an array,
                        // default to empty array to prevent http_build_query error with wp_remote_get.
                        $request_body_for_args = [];
                    }
                } elseif (is_array($payload)) {
                    // If $payload is already an array (e.g., filter returned an array), use it directly.
                    $request_body_for_args = $payload;
                } else {
                    // If $payload is neither string nor array (e.g. int, bool, null),
                    // default to empty array for GET's body.
                    $request_body_for_args = [];
                }
            } else {
                // For POST method, $request_body_for_args is $payload (expected to be a string, typically JSON).
                $request_body_for_args = $payload;
            }

            $args = array(
                'body' => $request_body_for_args,
                'timeout' => '60',
                'redirection' => '5',
                'httpversion' => '1.0',
                'blocking' => true,
                'headers' => array(
                    'domain' => home_url(),
                    'User-Agent' => "WordPress $userAgent",
                    'Content-Type' => 'application/json',
                    'Authorization' => '{"api_key":"' . $apiKey . '","secret_key":"' . $secretKey . '"}',
                    'X-creationsource' => 'WordPress Source',
                    'X-versionpayplus' => PAYPLUS_VERSION,
                )
            );

            if (strtolower($method) == "post") {
                $response = wp_remote_post($url, $args);
            } else {
                $response = wp_remote_get($url, $args);
            }

            return $response;
        }

        /**
         * PayPlus more_info must be digits-only to be a WooCommerce order id.
         * intval('8c9955fd…') is 8 and would wrongly attach a setup-page charge to order 8.
         *
         * @param mixed $more_info
         * @return int Order id or 0.
         */
        public static function order_id_from_more_info($more_info)
        {
            if (is_int($more_info) || is_float($more_info)) {
                $more_info = (string) (int) $more_info;
            } else {
                $more_info = trim((string) $more_info);
            }
            if ($more_info === '' || !preg_match('/^\d+$/', $more_info)) {
                return 0;
            }
            $order_id = (int) $more_info;
            return $order_id > 0 ? $order_id : 0;
        }

        /**
         * True only when more_info is a real order id and it is THIS order.
         *
         * @param mixed $more_info
         * @param mixed $order_id
         * @return bool
         */
        public static function more_info_matches_order($more_info, $order_id)
        {
            $from_more = self::order_id_from_more_info($more_info);
            $from_order = self::order_id_from_more_info($order_id);
            return $from_more > 0 && $from_order > 0 && $from_more === $from_order;
        }

        /**
         * Per-order token carried on our own refURL_success so the customer return
         * proves it belongs to this order even when it arrives without session cookies.
         *
         * @param WC_Order $order
         * @return string
         */
        public static function return_token($order)
        {
            return substr(hash_hmac('sha256', 'payplus_return|' . $order->get_id() . '|' . $order->get_order_key(), wp_salt('nonce')), 0, 32);
        }

        /**
         * True when the customer return request proves it belongs to this order:
         * our return token or order key, the checkout session, the logged-in owner,
         * or a page_request_uid we created for this order.
         *
         * @param WC_Order $order
         * @param array    $request Return fields (more_info, page_request_uid, ...).
         * @return bool
         */
        public static function return_owns_order($order, $request = [])
        {
            if (!$order instanceof WC_Order) {
                return false;
            }
            $order_id = $order->get_id();

            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- ownership proof for a customer return URL
            $token = isset($_GET['pp_rt']) ? sanitize_text_field(wp_unslash($_GET['pp_rt'])) : '';
            $key   = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            if ($token !== '' && hash_equals(self::return_token($order), $token)) {
                return true;
            }
            if ($key !== '' && hash_equals((string) $order->get_order_key(), $key)) {
                return true;
            }

            $customer_id = (int) $order->get_customer_id();
            if ($customer_id && get_current_user_id() === $customer_id) {
                return true;
            }

            if (function_exists('WC') && WC()->session) {
                foreach (['order_awaiting_payment', 'page_order_awaiting_payment', 'payplus_verified_order'] as $session_key) {
                    if (absint(WC()->session->get($session_key)) === $order_id) {
                        return true;
                    }
                }
            }

            $pruid = isset($request['page_request_uid']) && is_scalar($request['page_request_uid']) ? sanitize_text_field((string) $request['page_request_uid']) : '';
            if ($pruid !== '' && in_array($pruid, array_column(WC_PayPlus_Meta_Data::get_pruid_history($order_id), 'uid'), true)) {
                return true;
            }

            return false;
        }

        /**
         * Setup pages are built from the cart (e.g. 153.25). The Woo order can be
         * higher (shipping/tax). Do not charge unless the PayPlus page amount matches.
         *
         * @param mixed    $payload_amount
         * @param WC_Order $order
         * @return bool
         */
        public static function hosted_amount_matches_order($payload_amount, $order)
        {
            if (!$order instanceof WC_Order) {
                return false;
            }
            if ($payload_amount === null || $payload_amount === '') {
                return false;
            }
            $page_amount = round((float) $payload_amount, 2);
            $order_total = round((float) $order->get_total('edit'), 2);
            if ($page_amount <= 0 && $order_total <= 0) {
                return true;
            }
            return abs($page_amount - $order_total) < 0.02;
        }

        /**
         * Create or Update a Hosted Fields payment page on PayPlus.
         *
         * @param string $payload       JSON payload for PayPlus.
         * @param bool   $isPlaceOrder  True when this call must UPDATE the existing page
         *                              (i.e. the one the browser's hosted fields are bound to).
         * @param bool   $strictUpdate  When true and $isPlaceOrder is true, if the session
         *                              is missing the bound page_request_uid/hostedFieldsUUID
         *                              we refuse to silently fall back to generateLink
         *                              (which would create a new page the browser can't reach
         *                              and would leave the initial setup page open to being
         *                              charged with placeholder customer data and a random-hash
         *                              more_info instead of the real order id).
         */
        public static function createUpdateHostedPaymentPageLink($payload, $isPlaceOrder = false, $strictUpdate = false)
        {
            $options = get_option('woocommerce_payplus-payment-gateway_settings');
            $testMode = boolval($options['api_test_mode'] === 'yes');
            $apiUrl = $testMode ? 'https://restapidev.payplus.co.il/api/v1.0/PaymentPages/generateLink' : 'https://restapi.payplus.co.il/api/v1.0/PaymentPages/generateLink';

            $pageRequestUid = WC()->session->get('page_request_uid');
            $hostedFieldsUUID = WC()->session->get('hostedFieldsUUID');
            $lockOrder = class_exists('WC_PayPlus_HostedFields') ? WC_PayPlus_HostedFields::hosted_charge_lock_order_id() : 0;

            $refuseNewPage = static function ($reason) {
                $existing = WC()->session ? WC()->session->get('hostedResponse') : '';
                if (!empty($existing)) {
                    return $existing;
                }
                return wp_json_encode([
                    'results' => [
                        'status'  => 'error',
                        'message' => $reason,
                    ],
                    'data' => new stdClass(),
                ]);
            };

            // Never open a second PayPlus page after Place Order started (slow Blocks re-render).
            if (!$isPlaceOrder && $lockOrder) {
                return $refuseNewPage('hosted-charge-locked: refuse generateLink');
            }

            if ($pageRequestUid && $hostedFieldsUUID) {
                // Same bound page only — Update, never generateLink.
                $apiUrl = str_replace("/generateLink", "/Update/$pageRequestUid", $apiUrl);
            } elseif ($isPlaceOrder && $strictUpdate) {
                // Requested a strict Update but session lost the binding — refuse.
                // The caller MUST NOT create a new page here.
                return wp_json_encode([
                    'results' => [
                        'status'  => 'error',
                        'message' => 'strict-update-unavailable: missing bound page_request_uid/hostedFieldsUUID',
                    ],
                    'data' => new stdClass(),
                ]);
            } elseif ($lockOrder) {
                return $refuseNewPage('hosted-charge-locked: refuse generateLink without bound page');
            }

            $hostedResponse = WC_PayPlus_Statics::payPlusRemote($apiUrl, $payload, "post");
            $hostedResponseArray = json_decode(wp_remote_retrieve_body($hostedResponse), true);

            if (isset($hostedResponseArray['data']['page_request_uid'])) {
                $pageRequestUid = $hostedResponseArray['data']['page_request_uid'];
                WC()->session->set('page_request_uid', $pageRequestUid);
            }

            $body = wp_remote_retrieve_body($hostedResponse);
            $bodyArray = json_decode($body, true);

            if (isset($bodyArray['data']['hosted_fields_uuid']) && $bodyArray['data']['hosted_fields_uuid'] !== null) {
                $hostedFieldsUUID = $bodyArray['data']['hosted_fields_uuid'];
                WC()->session->set('hostedFieldsUUID', $hostedFieldsUUID);
            } else {
                $bodyArray['data']['hosted_fields_uuid'] = $hostedFieldsUUID;
            }
            $hostedResponse = wp_json_encode($bodyArray);
            WC()->session->set('hostedResponse', $hostedResponse);

            return $hostedResponse;
        }
    }
