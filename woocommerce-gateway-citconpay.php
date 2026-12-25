<?php
/**
 * Plugin Name: CitconPay Gateway for WooCommerce
 * Plugin Name:
 * Description: Allows you to use AliPay, WechatPay and UnionPay through CitconPay Gateway
 * Version: 1.6.1
 * Author: citcon
 * Author URI: http://www.citcon.com
 *
 * @package CitconPay Gateway for WooCommerce
 * @author citcon
 */



add_action('before_woocommerce_init', 'rudr_cart_checkout_blocks_compatibility' );
add_action('plugins_loaded', 'init_woocommerce_citconpay', 0);

define("WC_GATEWAY_CITCON_VERSION", "1.6.1");
define("WC_GATEWAY_CITCON_LOG" , "[wc-citcon]");

define( 'WC_GATEWAY_CITCON_URL', untrailingslashit( plugins_url( basename( plugin_dir_path( __FILE__ ) ), basename( __FILE__ ) ) ) );
define( 'WC_GATEWAY_CITCON_PATH', untrailingslashit( plugin_dir_path( __FILE__ ) ) );


function rudr_cart_checkout_blocks_compatibility() {
    if( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'cart_checkout_blocks',
                __FILE__,
                true // true (compatible, default) or false (not compatible)
            );
        // Orders are only read and written through the WooCommerce order API, so HPOS is supported.
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
}



require_once dirname( __FILE__ ) . '/vendor-config.php';

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;


function init_woocommerce_citconpay() {

	if (!class_exists('WC_Payment_Gateway')) {
		return;
	}

	class WC_Gateway_Citconpay extends WC_Payment_Gateway {

        const ID = 'citconpay';

        public $token;
        public $mode;
        public $notify_url;
        public $gateway_url_payment;
        public $gateway_url_refund;


		public function __construct() {

			global $woocommerce;
			$this->id = 'citconpay';
            
            // $this->icon = apply_filters('woocommerce_citconpay_icon', WC_GATEWAY_CITCON_URL . 'citconpay_methods.png');
            $this->icon = apply_filters('woocommerce_citconpay_icon', WC_GATEWAY_CITCON_URL . '/images/citcon-pay-logo.svg');

            $this->method_title       = __( 'CitconPay', 'woocommerce' );
            $this->method_description = sprintf(
                /* translators: 1: html starting code 2: html end code */
                    __(
                        '%1$sCitconPay%2$s Gateway supports AliPay, WeChatPay, Union Pay and Paypal.',
                        'woocommerce'
                    ),
                    '<a href="http://citcon.com/">',
                    '</a>'
                );

			$this->has_fields = true;
			$this->init_form_fields();
			$this->init_settings();

			// A token pasted with spaces or line breaks would fail every request; saved values may predate the cleanup.
			$this->token = isset($this->settings['token']) ? self::clean_token($this->settings['token']) : '';
			$this->mode = $this->settings['mode'];
           
            // variables
            $this->title = $this->settings['title'];
			$this->supports = array(
				'products',
				'refunds',
			);
			if (isset($this->settings['currency'])) {
				$this->currency = $this->settings['currency'];
			}
			$this->notify_url = add_query_arg('wc-api', 'wc_citconpay', home_url('/'));
            $this->gateway_url_payment = get_api_url($this->mode, "chop");
            $this->gateway_url_refund = get_api_url($this->mode, "refund");
            

			if (!$this->is_valid_for_use()) {
				$this->enabled = "no";
			}


			// actions
			add_action('woocommerce_update_options_payment_gateways', array($this, 'process_admin_options'));
			add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
			add_action('woocommerce_api_wc_citconpay', array($this, 'check_ipn_response'));

            add_action( 'wp_enqueue_scripts', array( $this, 'init_website_assets' ) );
            add_action( 'enqueue_block_assets', array( $this, 'init_website_assets' ) );


            add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( $this, 'checkout_process_payment_with_context' ) );


		}


        /**
         * Process payment with context
         * Note: This function is used for the REST API to process payment with context.
         * It is not used in the web checkout process.
         * @param array $context The context for the payment process.
         */
        function checkout_process_payment_with_context($context) {
           
           // check payment
        }
        

		/**
		 * Check if this gateway is enabled and available in the user's country
		 */
		public function is_valid_for_use() {
            return has_support_currency(get_payment_currency());
		}

		/**
		 * Save the token without any whitespace.
		 */
		public function validate_token_field($key, $value) {
			return self::clean_token($this->validate_password_field($key, $value));
		}

		/**
		 * The token without whitespace, including the invisible kinds a copy from a PDF, web page or chat app
		 * brings along: no-break, full-width and other Unicode spaces, zero-width characters, BOM.
		 */
		private static function clean_token($value) {
			$value = (string) $value;
			$clean = preg_replace('/[\s\p{Z}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $value);
			// Not valid UTF-8: the /u pattern fails (null), so at least strip ASCII whitespace.
			return $clean === null ? preg_replace('/\s+/', '', $value) : $clean;
		}

		/**
		 * Admin Panel Options
		 **/
		public function admin_options() {
			?>
			<h3><?php echo esc_html__('CitconPay', 'woocommerce'); ?></h3>
			<p><?php echo esc_html__('CitconPay Gateway supports AliPay, WeChatPay, Union Pay and Paypal.', 'woocommerce'); ?></p>
			<table class="form-table">
				<?php
				if ($this->is_valid_for_use()) :
					// Generate the HTML For the settings form.
					$this->generate_settings_html();
				else :
					?>
					<div class="inline error">
						<p>
							<strong><?php echo esc_html__('Gateway Disabled', 'woothemes'); ?></strong>:
							<?php echo esc_html__('CitconPay does not support your store currency.', 'woothemes'); ?>
						</p>
					</div>
					<?php
				endif;
				?>
			</table><!--/.form-table-->
			<?php
			// Show/Hide button for the token, so a wrongly pasted token can be spotted. The value is already in the page.
			?>
			<script>
			(function () {
				var input = document.getElementById('woocommerce_citconpay_token');
				if (!input) { return; }
				var show = <?php echo wp_json_encode(__('Show', 'woocommerce')); ?>;
				var hide = <?php echo wp_json_encode(__('Hide', 'woocommerce')); ?>;
				var button = document.createElement('button');
				button.type = 'button';
				button.className = 'button';
				button.style.marginLeft = '6px';
				button.textContent = show;
				button.addEventListener('click', function () {
					var masked = input.type === 'password';
					input.type = masked ? 'text' : 'password';
					button.textContent = masked ? hide : show;
				});
				input.insertAdjacentElement('afterend', button);
			})();
			</script>
			<?php
		}

		/**
		 * Initialise CitconPay Settings Form Fields
		 */
		public function init_form_fields() {

			//  array to generate admin form
			$this->form_fields = array(
				'enabled' => array(
					'title' => __('Enable/Disable', 'woocommerce'),
					'type' => 'checkbox',
					'label' => __('Enable CitconPay', 'woocommerce'),
					'default' => 'yes'
				),
				'title' => array(
					'title' => __('Title', 'woocommerce'),
					'type' => 'text',
					'description' => __('This is the title displayed to the user during checkout.', 'woocommerce'),
					'default' => __('CitconPay', 'patsatech-woo-citconpay-server')
				),
				'token' => array(
					'title' => __('API Token', 'woocommerce'),
					'type' => 'password',
					'description' => __('API Token', 'woocommerce'),
					'default' => ''
				),
				'mode' => array(
					'title' => __('Mode', 'woocommerce'),
					'type' => 'select',
					'options' => array(
						'test' => 'Test',
						'live' => 'Live'
					),
					'default' => 'live',
					'description' => __('Test or Live', 'woocommerce')
				),
            );

            $title_list = get_title_list();
            $this->form_fields['selectedMethod'] = [
                'title' => __('Default Payment Method', 'woocommerce'),
                'type' => 'select',
                'options' => $title_list,
                'default' => array_keys($title_list)[0],
                'description' => __('Select a default payment method', 'woocommerce')
            ];

            $vendor_list = get_form_fields();
            foreach ($vendor_list as $key => $value) {
                $this->form_fields[$key] = $value;
            }


            


		}


        function get_posted_vendor() {
            $vendor = null;
            if (isset($_POST['vendor'])) {
                $vendor = sanitize_key($_POST['vendor']);
            } elseif (isset($_REQUEST['vendor'])) {
                $vendor = sanitize_key($_REQUEST['vendor']);
            } elseif (isset($_POST['payment_data'])) {
                $data = json_decode(stripslashes($_POST['payment_data']), true);
                if (isset($data['vendor'])) {
                    $vendor = sanitize_key($data['vendor']);
                }
            }
            return $vendor;
        }

        /**
         * The vendor for $method if the merchant enabled it and it supports $currency, else null.
         */
        function get_enabled_vendor($method, $currency) {
            if (empty($method)) {
                return null;
            }
            $vendor = get_vendor_by($method);
            if (!$vendor
                || !isset($this->settings[$vendor->method]) || $this->settings[$vendor->method] !== 'yes'
                || !in_array($currency, $vendor->currency, true)) {
                return null;
            }
            return $vendor;
        }

        /**
         * The gateway returns its own landing page (citconpay.com) as the payment URL;
         * only a well-formed https URL on citconpay.com is followed.
         */
        function is_allowed_redirect_url($url) {
            // Only allow well-formed https URLs on citconpay.com or its subdomains.
            if (!is_string($url) || preg_match('/[\\\\\s\x00-\x1f\x7f]/', $url)) {
                return false;
            }
            $parts = wp_parse_url($url);
            if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || strtolower($parts['scheme']) !== 'https'
                || isset($parts['user']) || isset($parts['pass'])) {
                return false;
            }
            $host = strtolower($parts['host']);
            if (!preg_match('/^[a-z0-9.-]+$/', $host)) {
                return false;
            }
            $allowed = $host === 'citconpay.com' || substr($host, -strlen('.citconpay.com')) === '.citconpay.com';
            if (!$allowed) {
                $this->wc_citcon_log('[pay response] redirect host not allowed: ' . $host);
            }
            return $allowed;
        }

		/**
		 *
		 * Process payment
		 *
		 */
		public function process_payment( $order_id) {
			global $woocommerce;

			// Without a token the gateway can only reject the request: keep the buyer on checkout instead.
			if ($this->token === '') {
				$this->wc_citcon_log('[pay error] API token is not configured');
				wc_add_notice(__('CitconPay is not configured.', 'woocommerce'), 'error');
				return array('result' => 'failure');
			}

            $vendor = $this->get_posted_vendor();


			$order = new WC_Order($order_id);
            $paymentData = $order->get_data();

            $time_stamp = gmdate('YmdHis');
			$orderid = $time_stamp . '-' . $order_id;
			// Charge in the currency the order total is in, which may differ from the store default.
			$currency = $order->get_currency();
            $factor = get_currency_unit_conversion_factor($currency);

			$nhp_arg = [];
			$nhp_arg['currency'] = $currency;

            $oder_total = $order->get_total();

            // Whole minor units, as the goods list and the IPN check use.
            $nhp_arg['amount'] = (int) round(((float) $oder_total) * $factor);

			$nhp_arg['ipn_url'] = urlencode($this->notify_url);
            $result_url = urlencode($order->get_checkout_order_received_url());
			$nhp_arg['callback_url_success'] = $nhp_arg['callback_url_fail'] = $nhp_arg['mobile_result_url'] = $result_url;
            
            // cancel to cart
            $nhp_arg['callback_url_cancel'] = urlencode($order->get_cancel_order_url());

            // cancel to checkout
            // $nhp_arg['callback_url_cancel'] = urlencode($order->get_checkout_payment_url());

			//$nhp_arg['show_url']=$order->get_cancel_order_url();
			$nhp_arg['reference'] = $orderid;

			// Only a method the merchant enabled for this currency may be sent to the gateway.
			$vendor = $this->get_enabled_vendor($vendor, $currency);
			if (!$vendor) {
				wc_add_notice(__('Please select a valid payment method.', 'woocommerce'), 'error');
				return array('result' => 'failure');
			}
			$nhp_arg['payment_method'] = $vendor->method;
			//$nhp_arg['terminal']=$this->terminal;
			$nhp_arg['note'] = $order_id;
			$nhp_arg['allow_duplicates'] = 'yes';
            $nhp_arg['source'] = 'woocommerce';

            $ext_arg = [
				"app_version" => WC_GATEWAY_CITCON_VERSION,
				"woocommerce" => WC_VERSION,
				"wordpress" => $GLOBALS["wp_version"]
			];
			$nhp_arg['ext'] = urlencode(json_encode($ext_arg));

            if (isset($vendor->processPaymentBody)) {
                $handleParams = $vendor->processPaymentBody;
                $nhp_arg = $handleParams($nhp_arg, $order, $this->settings);
            }

			$post_values = '';
			foreach ($nhp_arg as $key => $value) {
				$post_values .= "$key=" . $value . '&';
			}
			$post_values = rtrim($post_values, '& ');

			// The request body carries the buyer's billing address, email and phone: log only the summary.
			$this->wc_citcon_log(sprintf('[pay request] reference=%s amount=%s currency=%s payment_method=%s',
				$orderid, $nhp_arg['amount'], $currency, $nhp_arg['payment_method']));


			$response = wp_remote_post($this->gateway_url_payment, array(
				'body' => $post_values,
				'method' => 'POST',
				'timeout' => 60, // the WordPress default of 5s is shorter than the gateway can take
				'headers' => array('Content-Type' => 'application/x-www-form-urlencoded', 'Authorization' => 'Bearer ' . $this->token),
			));

            if (!is_wp_error($response)) {
				$resp = $response['body'];
				$result = json_decode($resp);
				$this->wc_citcon_log('[pay response] '.json_encode($resp));
				$successResult = 'success';
				if (is_object($result) && isset($result->result) && $result->result === $successResult
					&& isset($result->url) && $this->is_allowed_redirect_url($result->url)) {
					return array(
						'result' => 'success',
						'redirect' => $result->url
					);
				}
				// 'failure' keeps the buyer on the checkout page with the error; the Blocks checkout shows nothing otherwise.
				wc_add_notice(__('Error has occurred', 'woocommerce'), 'error');
				return array('result' => 'failure');
            } else {
                $this->wc_citcon_log('[pay error] '. $response->get_error_message());
                wc_add_notice(__('Gateway Error.', 'woocommerce'), 'error');
                return array('result' => 'failure');
			}
		}

        /**
         * Check If The Gateway Is Available For Use.
         *
         * @return bool
         */
        public function is_available() {
            // Hide the gateway when no enabled method supports the current currency, rather than show an empty choice.
            return $this->enabled === "yes" && !empty(get_selected_vendor_list($this->settings));
        }

		/**
		 * Payment form on checkout page, front page
		 */
		public function payment_fields() {
			global $woocommerce;
			if ($this->description) :
				?>
				<p><?php esc_html_e($this->description); ?></p>
				<?php
			endif;
			?>
			<fieldset>
				<legend>
                    <label>
                        <?php esc_html_e('Method of payment'); ?>
                        <span class="required">*</span>
                    </label>
                    </legend>
                        <ul class="wc_payment_methods payment_methods methods">
                            <?php 
                            foreach (get_vendor_list() as $key => $value) {
                                $method = $value -> method;
                                $title = $value -> title;
                                $currency = get_payment_currency();
                                $icon = $value -> icon;
                                $icons = $value -> icons;
                                $icon_height = $value -> icon_height;

                                // Raw settings, as get_enabled_vendor() checks: get_option() would fall back to the field default 'yes'.
                                if (isset($this->settings[$method]) && $this->settings[$method] === 'yes' && in_array($currency, $value -> currency)) { ?>
                                    <li class="wc_payment_method">
                                        <div style="display: flex; align-items: center;">
                                            <input id="citconpay_pay_method_<?php echo $method; ?>" 
                                                    class="input-radio" 
                                                    name="vendor" 
                                                    value="<?php echo $method; ?>"
                                                    data-order_button_text="" 
                                                    type="radio" required 
                                                <?php if ($this->get_option('selectedMethod') === $method) { ?>
                                                    checked="checked"
                                                <?php } ?>
                                                >

                                            <label for="citconpay_pay_method_<?php echo $method; ?>">
                                                <?php if (isset($icons) && is_array($icons)) { ?>
                                                    <div class="citconpay-icons" style="display: flex; align-items: center; "
                                                    title="<?php esc_html_e($title); ?>"
                                                    >
                                                        <?php foreach ($icons as $ico) { ?>
                                                            <img src="<?php echo $ico; ?>"
                                                                style="height: <?php echo $icon_height; ?>; margin-left: -2px; margin-right: 6px;"
                                                            />
                                                        <?php } ?>
                                                    </div>
                                                <?php } else { ?>

                                                    <img src="<?php echo $icon; ?>" 
                                                    style="height: <?php echo $icon_height; ?>; margin-left: -2px;" alt="Citcon Pay"
                                                    title="<?php esc_html_e($title); ?>"
                                                    />
                                                    <!-- <?php esc_html_e($title); ?>  -->

                                                <?php } ?>

                                            </label>
                                            
                                        </div>
                                    </li>
                                <?php } ?>
                            <?php } ?>
                        </ul>
                    <div class="clear">
                </div>
			</fieldset>
			<?php
		}

		private function force_ssl( $url) {
			if ( 'yes' == get_option('woocommerce_force_ssl_checkout') ) {
				$url = str_replace('http:', 'https:', $url);
			}
			return $url;
		}

        function check_ipn_response() {
			@ob_clean();
            if ( !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] != 'POST' ) {
                wp_die('Invalid request method.');
            }

            // The gateway posts form fields; a JSON body is still accepted as 1.6.0 did.
            $json_data = json_decode(file_get_contents('php://input'), true);
            $request_data = (is_array($json_data) && !empty($json_data)) ? $json_data : wp_unslash($_POST);

            // The notification is read only after its signature is verified.
            $data = $this->get_verified_ipn_data($request_data);
            if ($data === false) {
                $this->wc_citcon_log('[ipn] rejected: invalid signature');
                wp_die('Invalid signature.');
            }

            $transaction_id = $data['id'];
            $status = $data['notify_status'];
            $amount = $data['amount'];
            $currency = strtoupper($data['currency']);

            $this->wc_citcon_log(sprintf('[ipn] reference=%s id=%s status=%s amount=%s currency=%s',
                $data['reference'], $transaction_id, $status, $amount, $currency));

            // reference = gmdate('YmdHis') . '-' . order id, see process_payment().
            $wc_order = null;
            if (preg_match('/^\d{14}-(\d+)$/', $data['reference'], $matches)) {
                $wc_order = wc_get_order(absint($matches[1]));
            }
            if (!$wc_order) {
                $this->wc_citcon_log('[ipn] ignored: no matching order');
                exit;
            }

            if ($status !== 'success') {
                wp_die('Payment failed. Please try again.');
            }

            // A duplicate notification for a transaction already on the order is ignored first, so it never adds a second note.
            if ($this->is_known_transaction($wc_order, $transaction_id)) {
                $this->wc_citcon_log('[ipn] ignored: transaction already recorded on order ' . $wc_order->get_id());
                exit;
            }

            // Signed, for an existing order, but the order is not waiting for this money: keep it on record for the
            // merchant to review or refund, never drop it. Cancelled (stock released), or switched to another gateway
            // and still unpaid: on hold. Already paid, by us or the other gateway, or refunded: note only, the status
            // stays as it is.
            $unexpected = $this->get_unexpected_payment_reason($wc_order);
            if ($unexpected !== '') {
                $hold = $wc_order->has_status('cancelled')
                    || ($wc_order->get_payment_method() !== $this->id && $wc_order->needs_payment());
                $this->record_payment($wc_order, $transaction_id, sprintf(
                    __('CitconPay payment of %1$s %2$s received %3$s. Transaction ID: %4$s. Please check whether the order was already paid and check stock before fulfilling, or refund.', 'woocommerce'),
                    $this->format_note_amount($amount, $currency), $currency, $unexpected, $transaction_id
                ), $hold);
                $this->wc_citcon_log('[ipn] unexpected payment, order ' . $wc_order->get_id() . ($hold ? ' put on hold' : ' noted'));
                exit;
            }

            $factor = get_currency_unit_conversion_factor($wc_order->get_currency());
            $expected_amount = (int) round(((float) $wc_order->get_total()) * $factor);
            if (!ctype_digit($amount) || (int) $amount !== $expected_amount
                || $currency !== strtoupper($wc_order->get_currency())) {
                $this->record_payment($wc_order, $transaction_id, sprintf(
                    __('CitconPay notification does not match the order total: received %1$s %2$s, expected %3$s %4$s. Transaction ID: %5$s. Please check the payment before fulfilling.', 'woocommerce'),
                    $this->format_note_amount($amount, $currency), $currency,
                    $this->format_note_amount((string) $expected_amount, strtoupper($wc_order->get_currency())), strtoupper($wc_order->get_currency()), $transaction_id
                ), true);
                $this->wc_citcon_log('[ipn] amount/currency mismatch, order ' . $wc_order->get_id() . ' put on hold');
                exit;
            }

            $wc_order->payment_complete($transaction_id); // This will ensure stock reductions are made, and the status is changed to the correct value.
            $wc_order->add_order_note(
                sprintf( __( 'A payment of %1$s %2$s was processed on CitconPay.', 'woocommerce' )
                 , $this->format_note_amount($amount, $currency)
                 , $currency )
                );

            exit;
        }

        /**
         * An amount in minor units (as sent to and from the gateway) for an order note, with the currency's
         * decimals: 94002 JPY -> 94002, 1234 USD -> 12.34. Anything else is shown as it was received.
         */
        private function format_note_amount($minor, $currency) {
            if (!ctype_digit((string) $minor)) {
                return (string) $minor;
            }
            $factor = get_currency_unit_conversion_factor($currency);
            return number_format((int) $minor / $factor, (int) round(log10($factor)), '.', '');
        }

        /** Every CitconPay transaction ID the order has seen, besides its current one (see record_payment()). */
        const TRANSACTION_META_KEY = '_citconpay_transaction_id';

        private function has_transaction_meta($wc_order, $transaction_id) {
            foreach ($wc_order->get_meta(self::TRANSACTION_META_KEY, false) as $meta) {
                if ($meta->value === $transaction_id) {
                    return true;
                }
            }
            return false;
        }

        /** True if this transaction ID is already on the order, as its current one or one recorded earlier. */
        private function is_known_transaction($wc_order, $transaction_id) {
            if ($transaction_id === '') {
                return false;
            }
            return $transaction_id === (string) $wc_order->get_transaction_id() || $this->has_transaction_meta($wc_order, $transaction_id);
        }

        /** Why the order is not expecting a payment now, for the order note; '' when it is. */
        private function get_unexpected_payment_reason($wc_order) {
            if ($wc_order->has_status('cancelled')) {
                return __('after the order was cancelled', 'woocommerce');
            }
            if ($wc_order->get_payment_method() !== $this->id) {
                return sprintf(__('after the order was switched to another payment method (%s)', 'woocommerce'),
                    $wc_order->get_payment_method_title() ? $wc_order->get_payment_method_title() : $wc_order->get_payment_method());
            }
            // On hold with no payment recorded: still waiting for its payment.
            $unpaid_on_hold = $wc_order->has_status('on-hold') && (string) $wc_order->get_transaction_id() === ''
                && !$wc_order->get_meta(self::TRANSACTION_META_KEY, false);
            if (!$wc_order->needs_payment() && !$unpaid_on_hold) {
                return sprintf(__('while the order was already %1$s (transaction ID on the order: %2$s)', 'woocommerce'),
                    wc_get_order_status_name($wc_order->get_status()),
                    $wc_order->get_transaction_id() ? $wc_order->get_transaction_id() : '-');
            }
            return '';
        }

        /**
         * Keep $transaction_id in the order meta, so a duplicate notification is recognised, and add $note; with $hold the order
         * also goes on hold. It becomes the order's transaction only on a CitconPay order that has none yet: an
         * existing one (our first payment, or another gateway's) stays, so a WooCommerce refund goes where it did.
         */
        private function record_payment($wc_order, $transaction_id, $note, $hold) {
            $wc_order->add_meta_data(self::TRANSACTION_META_KEY, $transaction_id);
            if ($wc_order->get_payment_method() === $this->id && (string) $wc_order->get_transaction_id() === '') {
                $wc_order->set_transaction_id($transaction_id);
            }
            $wc_order->save();
            // Always its own note: update_status() drops the note when the status does not change (e.g. a BACS
            // order that is already on hold).
            $wc_order->add_order_note($note);
            if ($hold && !$wc_order->has_status('on-hold')) {
                $wc_order->update_status('on-hold');
            }
        }

        /**
         * Signed IPN fields that the handler acts on. The gateway sends
         * fields=id,amount,notify_status,currency,time,reference,notify_id.
         */
        const IPN_REQUIRED_FIELDS = array('id', 'amount', 'currency', 'notify_status', 'reference');

        /**
         * Check the IPN signature. Returns the signed fields as strings, or false.
         */
        protected function get_verified_ipn_data($request_data) {
            if (empty($this->token) || !is_array($request_data)) {
                return false;
            }
            $fields = isset($request_data['fields']) ? $request_data['fields'] : null;
            $sign = isset($request_data['sign']) ? $request_data['sign'] : null;
            // Reject malformed requests.
            if (!is_string($fields) || $fields === '' || !is_string($sign) || $sign === '') {
                return false;
            }

            $names = array_values(array_filter(explode(',', $fields), 'strlen'));
            foreach (self::IPN_REQUIRED_FIELDS as $required) {
                if (!in_array($required, $names, true)) {
                    return false;
                }
            }

            $data = array('fields' => $fields);
            foreach ($names as $name) {
                if (!isset($request_data[$name]) || !(is_string($request_data[$name]) || is_int($request_data[$name]))) {
                    return false;
                }
                $data[$name] = (string) $request_data[$name];
            }
            ksort($data);
            $flat_reply = '';
            foreach ($data as $key => $value) {
                $flat_reply = $flat_reply . "$key=$value&";
            }
            $flat_reply = $flat_reply . "token={$this->token}";

            if (!hash_equals(md5($flat_reply), strtolower($sign))) {
                return false;
            }
            unset($data['fields']);
            return $data;
        }

		/**
		 * Can the order be refunded
		 *
		 * @param WC_Order $order Order object.
		 * @return bool
		 */
		public function can_refund_order( $order) {
			$has_api_creds = !empty($this->token);
			return $order && $order->get_transaction_id() && $has_api_creds;
		}
        

		/**
		 * Process a refund if supported.
		 *
		 * @param int $order_id Order ID.
		 * @param float $amount Refund amount.
		 * @param string $reason Refund reason.
		 * @return bool|WP_Error
		 */
		public function process_refund( $order_id, $amount = null, $reason = '') {
			$order = wc_get_order($order_id);

			if (!$this->can_refund_order($order)) {
				return new WP_Error('error', __('Refund failed.', 'woocommerce'));
			}

            $currency = $order->get_currency();
            $factor = get_currency_unit_conversion_factor($currency);

			$request = array(
				'amount' => (int) round(((float) $amount) * $factor),
				'currency' => $order->get_currency(),
				'transaction_id' => $order->get_transaction_id(),
				'reason' => isset($reason) ? $reason: 'No reason was given.', // ppcp will not success if empty reason
			);

			$post_values = http_build_query($request);

			$this->wc_citcon_log('[refund request] '.$post_values);
			$result = wp_remote_post($this->gateway_url_refund, array(
				'body' => $post_values,
				'method' => 'POST',
				// A card refund can take longer than the WordPress default of 5s; timing out would leave a
				// completed refund unrecorded in WooCommerce and invite a second refund.
				'timeout' => 60,
				'headers' => array('Content-Type' => 'application/x-www-form-urlencoded', 'Authorization' => 'Bearer ' . $this->token),
			));

			if (is_wp_error($result)) {
				return new \WP_Error('error', $result->get_error_message());
			}
			$this->wc_citcon_log('[refund response] '.wp_remote_retrieve_body($result));
			$result = json_decode($result['body']);
			switch (is_object($result) && isset($result->status) ? strtolower($result->status) : '') {
				case 'success':
					$order->add_order_note(
					/* translators: 1: Refund amount, 2: Refund ID */
						sprintf(__('Refunded %1$s - Refund ID: %2$s', 'woocommerce'), $amount, $result->id)
					);
					return true;
			}

			return false;
		}

		private function wc_citcon_log($message) {
			error_log(WC_GATEWAY_CITCON_LOG . " $message");
		}


        /**
		 * Note: Hooked onto the "wp_enqueue_scripts" Action to avoid the WordPress Notice warnings
		 *
		 * @since   1.6.0
		 * @see     self::__construct()     For hook attachment.
		 */
		public function init_website_assets() {

			if ( is_checkout() && $this->enabled === 'yes' && $this->is_available() ) {
                wp_enqueue_style(
                    'citconpay-css',
                    WC_GATEWAY_CITCON_URL . '/assets/css/citconpay.css',
                    [],
                    WC_GATEWAY_CITCON_VERSION
                );
			}
		}
	}

	/**
	 * Add the gateway to WooCommerce
	 **/
	function add_citconpay_gateway( $methods) {
		$methods[] = 'WC_Gateway_Citconpay';
		return $methods;
	}

	add_filter('woocommerce_payment_gateways', 'add_citconpay_gateway');



    
    function add_woocommerce_blocks_support() {
        if ( class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
            require_once __DIR__ . '/class-wc-gateway-citcon-blocks-support.php';
            add_action(
                'woocommerce_blocks_payment_method_type_registration',
                function ( PaymentMethodRegistry $payment_method_registry ) {
                    $payment_method_registry->register( new WC_Gateway_Citcon_Blocks_Support() );
                }
            );
        }
    }

	add_action( 'woocommerce_blocks_loaded', 'add_woocommerce_blocks_support' );


    

}
