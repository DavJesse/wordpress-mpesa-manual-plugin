<?php
/**
 * Plugin Name: WooCommerce Manual M-PESA Gateway
 * Description: Adds a manual M-PESA payment option with a "Lipa na M-PESA" button on the cart.
 * Author: David Odhiambo, WP & WooCommerce Expert
 * Version: 1.2
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// 1. Register M-PESA Gateway
add_action( 'plugins_loaded', 'wc_mpesa_manual_init', 11 );
function wc_mpesa_manual_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) return;

	class WC_Gateway_Mpesa_Manual extends WC_Payment_Gateway {

		public function __construct() {
			$this->id                 = 'mpesa_manual';
			$this->method_title       = 'Lipa na M-PESA (Manual)';
			$this->method_description = 'Manual payment via M-PESA Till number.';
			$this->title              = 'Lipa na M-PESA';
			$this->has_fields         = true;
			$this->order_button_text  = 'Place Order';
			$this->supports           = array( 'products' );

			$this->init_form_fields();
			$this->init_settings();

			$this->title = $this->get_option( 'title', $this->title );
			$this->description = $this->get_option( 'description', $this->method_description );

			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
			add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		}

		public function init_form_fields() {
			$this->form_fields = array(
				'enabled' => array(
					'title'   => 'Enable/Disable',
					'type'    => 'checkbox',
					'label'   => 'Enable Lipa na M-PESA manual payment',
					'default' => 'yes',
				),
				'title' => array(
					'title' => 'Title',
					'type'  => 'text',
					'default' => 'Lipa na M-PESA',
				),
				'description' => array(
					'title'       => 'Instructions',
					'type'        => 'textarea',
					'default'     => "Follow these steps:\n1. Go to M-PESA on your phone.\n2. Select Lipa na M-PESA → Buy Goods and Services.\n3. Enter Till Number: 8225732.\n4. Enter the total amount shown in your cart.\n5. Complete payment and enter your transaction code below.",
				),
			);
		}

    public function payment_fields() {
	    echo '<p><strong>How to pay:</strong></p>';
	    echo '<p>Follow these steps:<br>
		    1. Go to <strong>M-PESA</strong> on your phone.<br>
		    2. Select <strong>Lipa na M-PESA → Buy Goods and Services</strong>.<br>
		    3. Enter Till Number: <strong>******</strong>.<br>
		    4. Enter the total amount shown in your cart.<br>
		    5. Complete payment and enter your transaction code below.</p>';

	    echo '<div class="mpesa-input-wrap">';
	    echo '<p class="form-row form-row-first">
		    <label for="mpesa_email">Email (used to receive book)</label>
		    <input id="mpesa_email" name="mpesa_email" type="email" required style    ="width:100%;padding:8px;">
	      </p>';
	    echo '<p class="form-row form-row-last">
		    <label for="mpesa_code">M-PESA Transaction Code</label>
		    <input id="mpesa_code" name="mpesa_code" type="text" required style    ="width:100%;padding:8px;">
	      </p>';
	    echo '</div>';

	    // Responsive CSS
	    echo '<style>
		    .mpesa-input-wrap {
			    display: flex;
			    flex-wrap: wrap;
			    gap: 12px;
		    }
		    .mpesa-input-wrap .form-row {
			    flex: 1;
		    }
		    @media (max-width: 600px) {
			    .mpesa-input-wrap {
				    flex-direction: column;
			    }
			    .mpesa-input-wrap .form-row {
				width: 100% !important;
				flex: none;
		    	}
	    	}
    	</style>';
    }

		public function validate_fields() {
			if ( empty( $_POST['mpesa_email'] ) || empty( $_POST['mpesa_code'] ) ) {
				wc_add_notice( 'Please enter your email and M-PESA transaction code.', 'error' );
				return false;
			}
			return true;
		}

		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			$email = isset($_POST['mpesa_email']) ? sanitize_email( wp_unslash( $_POST['mpesa_email'] ) ) : '';
			$code  = isset($_POST['mpesa_code'])  ? sanitize_text_field( wp_unslash( $_POST['mpesa_code'] ) ) : '';

			$order->update_meta_data( '_mpesa_email', $email );
			$order->update_meta_data( '_mpesa_code', $code );
			$order->save();

			// Set order status
			$order->update_status( 'on-hold', 'Awaiting manual M-PESA verification.' );
			wc_reduce_stock_levels( $order_id );
			WC()->cart->empty_cart();

			// Get product names
			$items = $order->get_items();
			$product_names = array();
			foreach ( $items as $item ) {
				$product_names[] = $item->get_name();
			}
			$book_list = implode(', ', $product_names);

			// Notify admin
			$message = "New M-PESA Payment Received:\n\n"
				. "Order ID: #" . $order->get_id() . "\n"
				. "Name: " . $order->get_formatted_billing_full_name() . "\n"
				. "Email (for delivery): $email\n"
				. "M-PESA Code: $code\n"
				. "Book(s): $book_list\n";
			wp_mail( get_option('admin_email'), 'New M-PESA Payment', $message );

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}

		public function thankyou_page() {
			echo '<p>Thank you for your order. We will verify your M-PESA payment and send your ebook to your email shortly.</p>';
		}
	}

	add_filter( 'woocommerce_payment_gateways', function( $methods ) {
		$methods[] = 'WC_Gateway_Mpesa_Manual';
		return $methods;
	} );
}

// 2. Add “Lipa na M-PESA” button to Cart + auto-select on Checkout
add_action('wp_footer', function() {

	// Auto-select M-PESA when coming from ?payment_method=mpesa_manual
	if ( is_checkout() ) : ?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const urlParams = new URLSearchParams(window.location.search);
		if (urlParams.get('payment_method') === 'mpesa_manual') {
			const radio = document.querySelector('#payment_method_mpesa_manual');
			if (radio) {
				radio.checked = true;
				document.body.dispatchEvent(new Event('update_checkout'));
			}
		}
	});
	</script>
	<?php endif;

	// Add button on cart page
	if ( is_cart() ) : ?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		let attempts = 0, maxAttempts = 20;
		const interval = setInterval(() => {
			attempts++;
			const container = document.querySelector('.wc-block-cart__submit.wp-block-woocommerce-proceed-to-checkout-block');
			if (!container || document.querySelector('.mpesa-button-wrapper') || attempts >= maxAttempts) {
				if (attempts >= maxAttempts) clearInterval(interval);
				return;
			}
			clearInterval(interval);

			const wrapper = document.createElement('div');
			wrapper.className = 'mpesa-button-wrapper';
			wrapper.style.marginTop = '12px';

			const mpesaBtn = document.createElement('a');
			mpesaBtn.textContent = 'Lipa na M-PESA';
			mpesaBtn.href = '<?php echo esc_js( wc_get_checkout_url() ); ?>?payment_method=mpesa_manual';
			mpesaBtn.className = 'mpesa-button';
			mpesaBtn.style.cssText = `
				display:block;width:100%;background-color:#34B233;color:#fff;
				border:none;border-radius:9999px;padding:14px 36px;font-weight:bold;
				font-size:16px;text-align:center;text-decoration:none;cursor:pointer;
				transition:background-color .3s ease;`;
			mpesaBtn.addEventListener('mouseover',()=>mpesaBtn.style.backgroundColor='#2EA02A');
			mpesaBtn.addEventListener('mouseout',()=>mpesaBtn.style.backgroundColor='#34B233');

			wrapper.appendChild(mpesaBtn);
			container.appendChild(wrapper);
		}, 500);
	});
	</script>
	<?php endif;
});

// 3. Fix required field visibility on checkout
add_action('wp_footer', function() {
    if ( is_checkout() ) : ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const mpesaRadio = document.querySelector('#payment_method_mpesa_manual');
  const mpesaBox = document.querySelector('.payment_box.payment_method_mpesa_manual');

  function toggleMpesaBox() {
    if (!mpesaRadio || !mpesaBox) return;
    mpesaBox.style.display = mpesaRadio.checked ? 'block' : 'none';
  }

  document.body.addEventListener('change', e => {
    if (e.target.name === 'payment_method') toggleMpesaBox();
  });

  toggleMpesaBox();
});
</script>
<?php endif;
});
