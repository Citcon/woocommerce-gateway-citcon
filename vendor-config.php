<?php


class Vendor {

    /**
     * Payment method title for the frontend.
     * 
     * @var string
     */
    public $title;

    /**
     * Payment gateway method currency
     * 
     * @var string
     */
    public $currency;

     /**
     * Payment gateway method country
     * 
     * @var string
     */
    public $country;

    /**
	 * Yes or no based on whether the method is enabled.
	 *
	 * @var string
	 */
	public $enabled = 'no';

    /**
     * Payment gateway method name
     * 
     * @var array
     */
    public $method;

    public $checked;

    public $icon;

    public $icons;

    public $icon_height = '30px';

    public $hide_form_title = 'yes';

    public $processPaymentBody;

    public function __construct($data) {
        $this->title = $data['title'];
        $this->currency = $data['currency'];
        $this->country = $data['country'];
        $this->enabled = $data['enabled'];
        $this->method = $data['method'];
        $this->checked = $data['checked'];
        $this->icon = $data['icon'] ?? null;
        $this->icons = $data['icons'] ?? null;

        if (isset($data['hide_form_title'])) {
            $this->hide_form_title = $data['hide_form_title'];
        }

        if (isset($data['icon_height'])) {
            $this->icon_height = $data['icon_height'];
        }

        if (isset($data['processPaymentBody'])) {
            $this->processPaymentBody = $data['processPaymentBody'];
        }

    }

    public function get_form_fields () {
        $forms = [ 
            'type' => 'checkbox',
            'label' => __($this -> title, 'woocommerce'),
            'default' => 'yes'
        ];

        if ($this -> hide_form_title ==='no') {
            $forms['title'] = __('Enable/Disable', 'woocommerce');
        }

        return $forms;
    }

}

// WP-CLI includes plugin files from inside a function, so declare it global explicitly;
// otherwise get_vendor_list() sees null there.
global $cc_vendors;
$cc_vendors = [
   new Vendor([
        'title' => 'Alipay',
        'currency' => ['USD', 'CAD'],
        'country' => '',
        'enabled' => 'no',
        'method' => 'alipay',
        'checked' => 'yes',
        'hide_form_title' => 'no',
        'icon_height' => '35px',
        'icon' => 'images/alipay-logo.png',
    ]),
    
    new Vendor([
        'method' => 'wechatpay',
        'title' => 'WeChat Pay',
        'currency' => ['USD', 'CAD'],
        'country' => '',
        'enabled' => 'no',
        'checked' => 'no',
        'icon_height' => '35px',
        'icon' => 'images/wechatpay-logo.png',
    ]),
    
    new Vendor([
        'method' => 'upop',
        'title' => 'Union Pay',
        'currency' => ['USD', 'CAD'],
        'country' => '',
        'enabled' => 'no',
        'checked' => 'no',
        'icon' => 'images/unionpay2-logo.png',
    ]),
        
    new Vendor([
        'method' => 'paypal',
        'title' => 'Paypal',
        'currency' => ['USD'],
        'country' => '',
        'enabled' => 'no',
        'checked' => 'no',
        'icon' => 'images/paypal-logo.png',
        'processPaymentBody' => function ($params, $order, $settings) {
            $params['country'] = 'US';
            $params['auto_capture'] = 'true';
            return process_billing_address($params, $order, $settings);
        }
    ]),

    new Vendor([
        'method' => 'venmo',
        'title' => 'Venmo',
        'currency' => ['USD'],
        'country' => '',
        'enabled' => 'no',
        'checked' => 'no',
        'icon_height' => '25px',
        'icon' => 'images/venmo-logo.png',
        'processPaymentBody' => function ($params, $order, $settings) {
            $params['country'] = 'US';
            $params['auto_capture'] = 'true';
            return process_billing_address($params, $order, $settings);
        },
    ]),

    new Vendor([
        'method' => 'cashapppay',
        'title' => 'Cash App',
        'currency' => ['USD'],
        'country' => '',
        'enabled' => 'no',
        'checked' => 'no',
        'icon' => 'images/cashapp-logo.png',
        'processPaymentBody' => function ($params, $order, $settings) {
            $params['country'] = 'US';
            $params['auto_capture'] = 'true';
            $params['consumer[reference]'] = get_reference_code($order->get_id());
            return $params;
        },
    ]),

    new Vendor([
        'method' => 'card',
        'title' => 'Credit/Debit Card',
        'currency' => [ 'USD', 'CAD',
                        'AUD', 'CZK', 'DKK', 'EUR', 'HKD',
                        'HUF', 'ILS', 'JPY', 'MXN', 'TWD',
                        'NZD', 'NOK', 'PHP', 'PLN', 'GBP',
                        'SGD', 'SEK', 'CHF', 'THB'],
        'country' => '',
        'enabled' => 'no',
        'checked' => 'no',
        'icons' => ['images/visa-logo.png', 'images/master-logo.png', 'images/amex-logo.png', 'images/discover-logo.png'],
        'processPaymentBody' => function ($params, $order, $settings) {
            $params['country'] = 'US';
            $params['auto_capture'] = 'true';
            return process_billing_address($params, $order, $settings);
        },
    ]),

];

function get_country_state_name($country, $state) {
    $countries_obj = new WC_Countries();
    $country_states = $countries_obj->get_states($country);
    // WooCommerce has no state list for some countries (GB, SG...) or the buyer typed the state:
    // send what the buyer entered instead of dropping it.
    if (!is_array($country_states) || !isset($country_states[$state])) {
        return $state;
    }
    $state_name = $country_states[$state];
    $len_index = strpos($state_name, ' / ');
    if ($len_index !== false) {
        return substr($state_name, 0, $len_index);
    } else {
        return $state_name;
    }
}

function process_billing_address($params, $order) {
    $goods = [];
    $data = [];

    $factor = get_currency_unit_conversion_factor($order->get_currency());

    $_billing = $order->get_address('billing');
    if (isset($_billing)) {
        $_billing_country = $order->get_billing_country();
        $_billing_state = get_country_state_name($_billing_country, $order->get_billing_state());

        $params['billing_address[first_name]']  = $order->get_billing_first_name();
        $params['billing_address[last_name]']   = $order->get_billing_last_name();
        $params['billing_address[country]']     = $_billing_country;
        $params['billing_address[state]']       = $_billing_state;
        $params['billing_address[city]']        = $order->get_billing_city();
        $params['billing_address[street]']      = $order->get_billing_address_1();
        $params['billing_address[street2]']     = $order->get_billing_address_2();
        $params['billing_address[zip]']         = $order->get_billing_postcode();
        $params['billing_address[phone]']       = $order->get_billing_phone();
        $params['billing_address[email]']       = $order->get_billing_email();
    }

    $params['consumer[reference]'] = get_reference_code($order->get_id());

    $items = $order -> get_items(); // [WC_Order_Item_Product]

    $sum_total_tax_amount = 0;

    // goods item
    if (isset($items) && count($items) > 0) {
        foreach ($items as $item) { // [WC_Order_Item_Product]
            $name = mb_substr( $item->get_name(), 0, 127 );
            $quantity =  (int) $item -> get_quantity();
            $product = $item -> get_product(); // WC_Product_Simple

            $price_without_tax = (float) $order->get_item_subtotal( $item, false );
		    $unit_amount = $price_without_tax * $factor;
            
            // physical, digital, donation
            $product_type = $product instanceof WC_Product && $product->is_virtual() ? 'digital' : 'physical';

            $sku = $product instanceof WC_Product ? $product->get_sku() : '';
            $total_tax_amount = ((float) ($item -> get_total_tax())) * $factor;
            
            $sum_total_tax_amount += $total_tax_amount;

            $total_discount_amount = ((float) ($item -> get_subtotal()) - (float) ($item -> get_total())) * $factor;

            $data_item = [
                'sku'                   => $sku,
                'name'                  => $name,
                'quantity'              => $quantity,
                'product_type'          => $product_type,
                'unit_amount'           => round($unit_amount),
                'total_discount_amount' => round($total_discount_amount),
            ];
            
            array_push($data, $data_item);
        }
    }

    // fees
    $order_fees = $order->get_fees();
    if (isset($order_fees)) {
        foreach ($order_fees as $fee) { // [WC_Order_Item_Fee]
            $total_tax_amount = round($fee -> get_total_tax() * $factor);
            // get_total(): WooCommerce may cap a negative fee so the order stays >= 0; get_amount() is the uncapped input.
            // A negative fee is a discount, and the gateway rejects a negative unit_amount, so send it as a discount on a zero-priced line.
            $fee_total = round($fee -> get_total() * $factor);
            $data_item = [
                'sku'                   => '',
                'name'                  => $fee -> get_name(),
                'quantity'              => 1,
                'product_type'          => 'physical',
                'unit_amount'           => max(0, $fee_total),
                'total_discount_amount' => max(0, -$fee_total),
            ];
            
            $sum_total_tax_amount += $total_tax_amount;

            
            array_push($data, $data_item);
        }
    }

    $goods['data'] = $data;

    // when there is an item that is not virtual, there is a shipping address
    if (has_physical_goods($order)) {
        $shipping = [];
        $_shipping = $order->get_address('shipping');
        if (isset($_shipping)) {
            $_shipping_country = $order->get_shipping_country();
            $_shipping_state = get_country_state_name($_shipping_country, $order->get_shipping_state());
            $_shipping_amount = ($order->get_shipping_total()) * $factor;

            $shipping = [
                'first_name'    => $order->get_shipping_first_name(),
                'last_name'     => $order->get_shipping_last_name(),
                'phone'         => $order->get_shipping_phone() ?: null,
                'email'         => !empty($_shipping->email) ? $_shipping->email : null,
                'country'       => $_shipping_country,
                'city'          => $order->get_shipping_city(),
                'state'         => $_shipping_state,
                'amount'        => round($_shipping_amount),
                'street'        => $order->get_shipping_address_1(),
                'street2'       => $order->get_shipping_address_2(),
                'zip'           => $order->get_shipping_postcode(),
                'type'          => 'SHIPPING', // shipping, pickup_in_person, default is shipping
            ];

            $_shipping_tax_amount = ($order->get_shipping_tax()) * $factor;
            $sum_total_tax_amount += $_shipping_tax_amount;

            $shipping = array_filter($shipping, function($v) { return !is_null($v); });

            $goods['shipping'] = $shipping;
        }
    }

    // A taxable negative fee bigger than the items gives the order a negative tax total, which the gateway rejects;
    // send 0 and verify_and_smooth_amount() moves the difference into the discount.
    $goods['tax'] = [
        'total' => max(0, round($sum_total_tax_amount))
    ];

    $goods = verify_and_smooth_amount($order, $goods, $factor);

    $params['goods'] = json_encode($goods);

    return $params;
}

function verify_and_smooth_amount($order, $goods, $factor) {
    /*
    case:
    payment's amount should equal with:
    sum(
          goods.data.unit_amount * goods.data.quantity
        + goods.data.unit_tax_amount * goods.data.quantity
        - goods.data.total_discount_amount
    )
    + goods.shipping.amount
     */


    $order_total = round($order->get_total() * $factor);
    // The gateway checks the goods against goods.tax.total, so reconcile against the same number.
    $order_total_tax = isset($goods['tax']['total']) ? $goods['tax']['total'] : 0;
    $shipping_amount = isset($goods['shipping']['amount']) ? $goods['shipping']['amount'] : 0;

    $total_unit_amount = 0;
    $total_discount_amount = 0;
    foreach ($goods['data'] as $item) {
        $total_unit_amount += $item['quantity'] * $item['unit_amount'];
        $total_discount_amount += $item['total_discount_amount'];
    }

    $total_goods = $total_unit_amount + $shipping_amount + $order_total_tax - $total_discount_amount;

    $_diff = $total_goods - $order_total;

    if (abs($_diff) > 0) {
        // $_diff > 0: the goods add up to more than the order, so discount the difference;
        // $_diff < 0: they add up to less, so reduce an existing discount or add the difference as an item.
        foreach ($goods['data'] as $k => $item) {
            if (isset($item['total_discount_amount']) && $item['total_discount_amount'] > abs($_diff)) {
                $goods['data'][$k]['total_discount_amount'] += $_diff;
                return $goods;
            }
        }

        $goods['data'][] = [
            'sku' => '',
            'name' => 'Adjustment',
            'quantity' => 1,
            'product_type' => 'physical',
            'unit_amount' => $_diff > 0 ? 1 : -$_diff,
            'total_discount_amount' => $_diff > 0 ? $_diff + 1 : 0,
        ];
    }

    return $goods;
}

function has_physical_goods($order) {
    $items = $order -> get_items(); // [WC_Order_Item_Product]
    if (isset($items) && count($items) > 0) {
        foreach ($items as $item) { // [WC_Order_Item_Product]
            $product = $item -> get_product(); // WC_Product_Simple
            if ($product instanceof WC_Product && !$product->is_virtual()) {
                return true;
            }
        }
    }
    return false;
}

function get_reference_code($order_id) {
    if ( is_user_logged_in() && get_current_user_id()) {
        return get_current_user_id();
    } else {
        $timestamp = time();
        return $order_id . 'at' . $timestamp;
    }
}

function get_vendor_list() {
    global $cc_vendors;

    foreach ($cc_vendors as $vendor) {
        if ($vendor->icon && strpos($vendor->icon, 'http') !== 0) {
            $vendor->icon = WC_GATEWAY_CITCON_URL . '/' . ltrim($vendor->icon, '/');
        }
        if ($vendor->icons && is_array($vendor->icons)) {
            foreach ($vendor->icons as $k => $icon) {
                if (strpos($icon, 'http') !== 0) {
                    $vendor->icons[$k] = WC_GATEWAY_CITCON_URL . '/' . ltrim($icon, '/');
                }
            }
        }
    }

    return $cc_vendors;
}

function get_selected_vendor_list($settings) {
    // find enabled = true vendors
     $selected = [];
     $all_list = get_vendor_list();
    foreach ( $all_list as $key => $value) {
        $method = $value -> method;
        $currency = get_payment_currency();

        if (isset($settings[$method]) && $settings[$method] === 'yes' && in_array($currency, $value -> currency)) {
            array_push($selected, $value);
        }

    }
    return $selected;
}

function get_form_fields() {
    $list = [];
    foreach (get_vendor_list() as $vendor) {
        $list[$vendor->method] = $vendor->get_form_fields();
    }
    return $list;
}

function get_title_list() {
    $list = [];
    foreach (get_vendor_list() as $vendor) {
        $list[$vendor->method] = $vendor->title;
    }
    return $list;
}

function get_api_url($mode, $method) {
    if ($mode === 'test') {
        return 'https://uat.citconpay.com/chop/'.$method;
    } else {
        return 'https://citconpay.com/chop/'.$method;
    }
}

function get_vendor_by($method) {
    foreach (get_vendor_list() as $vendor) {
        if ($method === $vendor -> method) {
            return $vendor;
        }
    }
    return null;
}

function get_currency_unit_conversion_factor($currency) {
    // reference: https://en.wikipedia.org/wiki/ISO_4217
    if (in_array($currency, ['KRW','JPY'])) {
        return 1;
    }
    return 100;
}

/**
 * The currency the shopper pays in: the order's on the pay-for-order page (an order created in admin can be
 * in another currency), otherwise the cart's (multi-currency plugins filter get_woocommerce_currency()).
 */
function get_payment_currency() {
    if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay')) {
        $order = wc_get_order(absint(get_query_var('order-pay')));
        if ($order) {
            return $order->get_currency();
        }
    }
    return get_woocommerce_currency();
}

function has_support_currency($currency) {
    foreach (get_vendor_list() as $vendor) {
        if (in_array($currency, $vendor -> currency)) {
            return true;
        }
    }
    return false;
}