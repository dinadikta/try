<?php
// Exit if accessed directly
if ( !defined( 'ABSPATH' ) ) exit;

// BEGIN ENQUEUE PARENT ACTION
// AUTO GENERATED - Do not modify or remove comment markers above or below:

if ( !function_exists( 'chld_thm_cfg_locale_css' ) ):
    function chld_thm_cfg_locale_css( $uri ){
        if ( empty( $uri ) && is_rtl() && file_exists( get_template_directory() . '/rtl.css' ) )
            $uri = get_template_directory_uri() . '/rtl.css';
        return $uri;
    }
endif;
add_filter( 'locale_stylesheet_uri', 'chld_thm_cfg_locale_css' );
         
if ( !function_exists( 'child_theme_configurator_css' ) ):
    function child_theme_configurator_css() {
        wp_enqueue_style( 'chld_thm_cfg_child', trailingslashit( get_stylesheet_directory_uri() ) . 'style.css', array( 'opal-boostrap','medilazar-style','medilazar-style','medilazar-opal-icon','medilazar-carousel','medilazar-woocommerce','medilazar-customfont' ) );
    }
endif;
add_action( 'wp_enqueue_scripts', 'child_theme_configurator_css', 100 );

// Icons below add to cart button
function custom_icons_below_cart_button() {
    echo '<div class="custom-icons">
        <span><i class="fas fa-shield-alt"></i> Secure Checkout</span>
        <span><i class="fas fa-shipping-fast"></i> Fast Shipping</span>
        <span><i class="fas fa-flask"></i> Quality Tested</span>
    </div>';
}
add_action('woocommerce_after_add_to_cart_button', 'custom_icons_below_cart_button');


// Activate the WooCommerce Order Tracker plugin programmatically
function activate_wot_plugin() {
    $plugin = 'woocommerce-order-tracker/woocommerce-order-tracker.php';
    if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin ) && ! is_plugin_active( $plugin ) ) {
        activate_plugin( WP_PLUGIN_DIR . '/' . $plugin );
    }
}
add_action( 'admin_init', 'activate_wot_plugin' );

// Prevent the empty search
add_action('wp_footer', 'bc9_custom_empty_search_script');
function bc9_custom_empty_search_script() {
    ?>
    <script type="text/javascript">
    document.addEventListener("DOMContentLoaded", function() {
        // Find the search form and input field by class
        var searchForm = document.querySelector('form');
        var searchInput = document.querySelector('.bc9-search-input');

        if (searchForm && searchInput) {
            searchForm.addEventListener('submit', function(e) {
                // Get the value of the search input
                var searchValue = searchInput.value.trim();
                
                // If input is empty, prevent form submission
                if (searchValue === '') {
                    e.preventDefault();
                    
                    // Show default browser validation message
                    searchInput.setCustomValidity('Please type something to search.');
                    searchInput.reportValidity();
                    
                    // Optional: Highlight the input field in red
                    searchInput.style.border = "2px solid red";
                    
                    // Reset the validation message when user starts typing
                    searchInput.addEventListener('input', function() {
                        searchInput.setCustomValidity('');
                        searchInput.style.border = "";
                    });
                }
            });
        }
    });
    </script>
    <?php
}

// AUTOMATIC ACCOUNT CREATION FOR GUEST CHECKOUT [Begin]

// Show a notice for guest users during checkout
add_action('woocommerce_before_checkout_form', 'custom_guest_checkout_notice');
function custom_guest_checkout_notice() {
    if (!is_user_logged_in()) {
        echo '<p class="woocommerce-info" style="color: #31708f; background-color: #d9edf7; padding: 10px; border-radius: 5px;">
            After placing your order, an account will be created for you. You will receive an email to set your password. Use your account to track orders and earn reward points.
        </p>';
    }
}

// After checkout, create account if needed, send reset email, and log in the user
add_action('woocommerce_checkout_order_processed', 'custom_create_account_send_reset_and_login', 10, 1);
function custom_create_account_send_reset_and_login($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) {
        error_log("Order not found: $order_id");
        return;
    }

    // Skip if order already linked to a user
    if ($order->get_user_id()) {
        return;
    }

    $email = sanitize_email($order->get_billing_email());
    $first_name = sanitize_text_field($order->get_billing_first_name());
    $last_name = sanitize_text_field($order->get_billing_last_name());
    $full_name = trim($first_name . ' ' . $last_name);

    if (empty($email)) {
        error_log("No billing email for order: $order_id");
        return;
    }

    // Check if a user already exists
    $user = get_user_by('email', $email);
    if ($user) {
        // Link existing user to order
        $order->set_customer_id($user->ID);
        $order->save();
        return;
    }

    // Create new user
    $password = wp_generate_password(12, true);
    $user_id = wp_create_user($email, $password, $email);

    if (is_wp_error($user_id)) {
        error_log("User creation failed for $email: " . $user_id->get_error_message());
        return;
    }

    // Update user meta
    wp_update_user([
        'ID' => $user_id,
        'first_name' => $first_name,
        'last_name' => $last_name,
        'display_name' => $full_name,
    ]);

    // Set role to customer
    $new_user = new WP_User($user_id);
    $new_user->set_role('customer');

    // Link user to order
    $order->set_customer_id($user_id);
    $order->save();

    // Auto login the new user
    custom_login_new_user($user_id);

    // Send password reset link
    custom_send_password_reset_email($email, $user_id, $full_name);
}

// Send password reset email using wp_mail
function custom_send_password_reset_email($email, $user_id, $full_name) {
    $user = get_user_by('id', $user_id);

    if (!$user) {
        error_log("User not found for ID: $user_id");
        return;
    }

    $reset_key = get_password_reset_key($user);
    if (is_wp_error($reset_key)) {
        error_log("Password reset key generation failed for $email: " . $reset_key->get_error_message());
        return;
    }

    // Generate WooCommerce login/reset password page link
    $reset_url = wc_lostpassword_url(); // Points to /my-account/lost-password/
    
    $subject = sprintf(__('Welcome to %s! Set Your Password', 'woocommerce'), get_bloginfo('name'));
    $message = sprintf(
        '<p>Hello %s,</p>
        <p>Thank you for your order! We have created an account for you.</p>
        <p style="text-align: center;">
            <a href="%s" style="
                display: inline-block;
                padding: 12px 20px;
                background-color: #0073aa;
                color: #ffffff;
                text-decoration: none;
                border-radius: 4px;
                font-weight: bold;
                font-family: sans-serif;
            ">Reset Your Password</a>
        </p>
        <p>You can use your account to track orders and earn rewards.</p>
        <p>Thank you for shopping with us!</p>
        <p>%s</p>',
        esc_html($full_name),
        esc_url($reset_url),
        esc_html(get_bloginfo('name'))
    );

    $headers = array('Content-Type: text/html; charset=UTF-8');

    wp_mail($email, $subject, $message, $headers);

    error_log("Password reset email sent to: $email");
}

// Auto login function
function custom_login_new_user($user_id) {
    if (!is_user_logged_in()) {
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id);
        do_action('wp_login', get_userdata($user_id)->user_login, get_userdata($user_id));
    }
}
// AUTOMATIC ACCOUNT CREATION FOR GUEST CHECKOUT [End]


// Show "Sale" badge on-sale products 
add_action('woocommerce_before_shop_loop_item_title', 'display_sale_badge', 10);

function display_sale_badge() {
    global $product;

    if ($product->is_on_sale()) {
        echo '<span style="background-color: #c20d0d; color: white; margin-left: 5px;">Sale!</span>';
    }
}


// Add Bottom Description in the category tab

add_action('product_cat_edit_form_fields', 'add_custom_category_bottom_description', 10, 2);
function add_custom_category_bottom_description($term, $taxonomy) {
    $bottom_desc = get_term_meta($term->term_id, 'bottom_description', true);
    ?>
    <tr class="form-field">
        <th scope="row" valign="top"><label for="bottom_description">Bottom Description</label></th>
        <td>
            <?php
            wp_editor(
                htmlspecialchars_decode($bottom_desc),
                'bottom_description',
                array(
                    'textarea_name' => 'bottom_description',
                    'media_buttons' => true,
                    'textarea_rows' => 8,
                    'tinymce'       => true,
                )
            );
            ?>
            <p class="description">This rich text will appear below the products on the category page.</p>
        </td>
    </tr>
    <?php
}

add_action('edited_product_cat', 'save_custom_category_bottom_description', 10, 2);
function save_custom_category_bottom_description($term_id, $tt_id) {
    if (isset($_POST['bottom_description'])) {
        update_term_meta($term_id, 'bottom_description', wp_kses_post($_POST['bottom_description']));
    }
}



// Shortcode to display WooCommerce category bottom description
function show_category_bottom_description_shortcode() {
    if ( is_product_category() ) {
        $term = get_queried_object();
        $bottom_desc = get_term_meta($term->term_id, 'bottom_description', true);
        if ($bottom_desc) {
            return wp_kses_post(wpautop($bottom_desc));
        }
    }
    return '';
}
add_shortcode('bottom_description', 'show_category_bottom_description_shortcode');



// Age Checker
add_filter( 'age_okay_filter', function(){ return null;} );



// Showing the 410 page when visits to donation pages
add_filter('template_include', 'force_410_for_donation_products', 99);
function force_410_for_donation_products($template) {
    if (is_singular('product')) {
        $product_id = get_queried_object_id();
        $blocked_ids = [29907, 29903, 29899, 29895, 29891, 29884, 29880, 29866, 27173, 27171]; // Replace with your actual donation product IDs

        if (in_array($product_id, $blocked_ids)) {
            status_header(410);
            nocache_headers();
            return get_template_directory() . '/410.php';
        }
    }
    return $template;
}


// Zero price product to free
// Show "Free" on product pages
add_filter( 'woocommerce_get_price_html', 'custom_free_price_label', 100, 2 );
function custom_free_price_label( $price, $product ) {
    if ( $product->get_price() == 0 ) {
        return '<span class="amount">Free</span>';
    }
    return $price;
}

// Show "Free" on cart page
add_filter( 'woocommerce_cart_item_price', 'custom_cart_free_price_label', 10, 3 );
function custom_cart_free_price_label( $price, $cart_item, $cart_item_key ) {
    if ( $cart_item['data']->get_price() == 0 ) {
        return '<span class="amount">Free</span>';
    }
    return $price;
}

// Show "Free" on cart totals and checkout
add_filter( 'woocommerce_cart_item_subtotal', 'custom_cart_free_subtotal_label', 10, 3 );
function custom_cart_free_subtotal_label( $subtotal, $cart_item, $cart_item_key ) {
    if ( $cart_item['data']->get_price() == 0 ) {
        return '<span class="amount">Free</span>';
    }
    return $subtotal;
}


// remove quantity for ebooks on cart page
add_filter('woocommerce_is_sold_individually', 'remove_quantity_for_ebooks', 10, 2);
function remove_quantity_for_ebooks($sold_individually, $product) {
    if (has_term('e-book', 'product_cat', $product->get_id())) {
        return true;
    }
    return $sold_individually;
}


// Auto Downloading Ebook
add_action('template_redirect', 'faiz_show_ebook_popup_download');
function faiz_show_ebook_popup_download() {
    if ( !is_wc_endpoint_url('order-received') || is_admin() ) return;
    $order_id = absint( get_query_var('order-received') );
    if ( !$order_id ) return;
    $order = wc_get_order( $order_id );
    if ( !$order ) return;
    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        if ( $product && $product->is_downloadable() && has_term( 'e-book', 'product_cat', $product->get_id() ) ) {
            $downloads = $product->get_downloads();
            if ( ! empty( $downloads ) ) {
                $download = current( $downloads );
                $download_url = $download['file'];
                add_action('wp_footer', function() use ($download_url) {
                    ?>
                    <style>
                        .ebook-popup-overlay {
                            position: fixed;
                            top: 0; left: 0;
                            width: 100%; height: 100%;
                            background: rgba(0,0,0,0.6);
                            display: flex;
                            justify-content: center;
                            align-items: center;
                            z-index: 9999;
                        }
                        .ebook-popup {
                            background: #fff;
                            padding: 30px 20px;
                            max-width: 400px;
                            width: 90%;
                            border-radius: 10px;
                            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
                            text-align: center;
                            font-size: 16px;
                            position: relative;
                        }
                        .ebook-popup strong {
                            font-size: 18px;
                            color: #003330;
                        }
                    </style>
                    <div class="ebook-popup-overlay" id="ebookPopup">
                        <div class="ebook-popup">
                            <strong>Your eBook is downloading...</strong><br><br>
                            If it doesn't start, <a href="<?php echo esc_url($download_url); ?>" download>click here</a>.
                        </div>
                    </div>
                    <script>
                        document.addEventListener("DOMContentLoaded", function () {
                            setTimeout(function () {
                                const a = document.createElement("a");
                                a.href = "<?php echo esc_url($download_url); ?>";
                                a.download = "";
                                document.body.appendChild(a);
                                a.click();
                                document.body.removeChild(a);
                                // Hide popup after download
                                document.getElementById("ebookPopup").style.display = "none";
                            }, 3000);
                        });
                    </script>
                    <?php
                });
                break;
            }
        }
    }
}



// Add More products btn on cart page
add_action('woocommerce_cart_actions', 'bc9_add_more_products_button', 20);

function bc9_add_more_products_button() {
    $shop_url = get_permalink(wc_get_page_id('shop'));

    echo '<a href="' . esc_url($shop_url) . '" class="bc9-add-more-btn">Add More Products</a>';
}


// Out of Stock Products Reorder with reviews after title + social share
function reorder_outofstock_single_product_summary() {
    if ( ! is_product() ) {
        return;
    }

    global $product;

    if ( $product && ! $product->is_in_stock() ) {

        // Remove all default summary actions (theme + WooCommerce)
        remove_all_actions( 'woocommerce_single_product_summary' );

        // Add back in custom order
        add_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title', 5 );
        add_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_rating', 6 );
        add_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 7 );
        add_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 8 );
        add_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 9 ); 
    }
}
add_action( 'woocommerce_before_single_product', 'reorder_outofstock_single_product_summary' );

// -------------------

add_action('wp_footer', 'crypto_coupon_message_scripts_final_fixed');
function crypto_coupon_message_scripts_final_fixed() {
    if (is_checkout() || is_cart()) {
        ?>
        <script type="text/javascript">
        jQuery(function($) {
            var couponField = $('#coupon_code');

          if (couponField.length) {
                // Create the message with block display
                var message = $('<div id="crypto-message" style="margin-top:2px; font-size:14px;text-transform:uppercase; color:#2DD909; font-weight:bold; display:none; width:100%;text-align:left">Enjoy additional savings when you checkout with crypto!</div>');

                // Place the message *after the coupon field container*
                couponField.parent().append(message);

                // Show/hide when typing
                couponField.on('input', function() {
                    if ($(this).val().trim().length > 0) {
                        $('#crypto-message').fadeIn();
                    } else {
                        $('#crypto-message').fadeOut();
                    }
                });
            }
        });
        </script>
        <?php
    }
}




// code for updating the cart discount price according to the selected payment method 

add_action( 'woocommerce_cart_calculate_fees','ts_add_discount', 20, 1 );
function ts_add_discount( $cart_object ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
    // Mention the payment method e.g. cod, bacs, cheque or paypal
    $payment_method = 'egift-certificate';
    // The percentage to apply
    $percent = 4.5; // 2%
    $cart_total = $cart_object->subtotal_ex_tax;
    
    $chosen_payment_method = WC()->session->get('chosen_payment_method');  //Get the selected payment method
    if( $payment_method == $chosen_payment_method ){
        
                   $label_text = __( "Credit Card Payment Fee" );
        
                   // Calculating percentage
                   $discount = number_format(($cart_total / 100) * $percent, 2);
        
                   // Adding the discount
                   $cart_object->add_fee( $label_text, +$discount, false );
    }
}

add_action( 'woocommerce_cart_calculate_fees','ts_add_seamlesschex_fee', 20, 1 );
function ts_add_seamlesschex_fee( $cart_object ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
    // Mention the payment method e.g. cod, bacs, cheque or paypal
    $payment_method = 'seamless';
    // The percentage to apply
    $percent = 3; // 2%
    $cart_total = $cart_object->subtotal_ex_tax;
    
    $chosen_payment_method = WC()->session->get('chosen_payment_method');  //Get the selected payment method
    if( $payment_method == $chosen_payment_method ){
        
                   $label_text = __( "SeamlessChex Payment Fee" );
        
                   // Calculating percentage
                   $discount = number_format(($cart_total / 100) * $percent, 2);
        
                   // Adding the discount
                   $cart_object->add_fee( $label_text, +$discount, false );
    }
}

add_action( 'woocommerce_cart_calculate_fees','ts_add_discount1', 20, 1 );
function ts_add_discount1( $cart_object ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
    // Mention the payment method e.g. cod, bacs, cheque or paypal
    $payment_method = 'ppal';
    // The percentage to apply
    $percent = 4; // 2%
    $cart_total = $cart_object->subtotal_ex_tax;
    
    $chosen_payment_method = WC()->session->get('chosen_payment_method');  //Get the selected payment method
    if( $payment_method == $chosen_payment_method ){
        
                   $label_text = __( "Paypal Payment Fee" );
        
                   // Calculating percentage
                   $discount = number_format(($cart_total / 100) * $percent, 2);
        
                   // Adding the discount
                   $cart_object->add_fee( $label_text, +$discount, false );
    }
}

// apply 1% venmo fee
// add_action( 'woocommerce_cart_calculate_fees','ts_add_discount2', 20, 1 );
// function ts_add_discount2( $cart_object ) {
//     if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
//     $payment_method = 'ven';
//     $percent = 1;
//     $cart_total = $cart_object->subtotal_ex_tax;
//     $chosen_payment_method = WC()->session->get('chosen_payment_method');
//     if( $payment_method == $chosen_payment_method ){
//                   $label_text = __( "Venmo Payment Fee" );
//                   $fee = round(($cart_total / 100) * $percent, 2);
//                   $cart_object->add_fee( $label_text, $fee, false );
//     }
// }


// // Receive a 10% discount when using this payment method.
// // The payment instructions will be provided to you after you place your order.
// add_action( 'woocommerce_cart_calculate_fees','ts_add_discount3', 20, 1 );
// function ts_add_discount3( $cart_object ) {
//     if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
//     // Mention the payment method e.g. cod, bacs, cheque or paypal
//     $payment_method = 'crypto';
//     // The percentage to apply
//     $percent = 10; // 2%
//     $cart_total = $cart_object->subtotal_ex_tax;
    
//     $chosen_payment_method = WC()->session->get('chosen_payment_method');  //Get the selected payment method
//     if( $payment_method == $chosen_payment_method ){
        
//                   $label_text = __( "Crypto Payment Discount" );
        
//                   // Calculating percentage
//                   $discount = number_format(($cart_total / 100) * $percent, 2);
        
//                   // Adding the discount
//                   $cart_object->add_fee( $label_text, -$discount, false );
//     }
// }


// Apply 1% fee for Zelle payments (BC9 site)
add_action( 'woocommerce_cart_calculate_fees', 'bc9_add_zelle_fee', 20, 1 );
function bc9_add_zelle_fee( $cart_object ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
        return;
    }

    // Gateway ID for Zelle
    $payment_method = 'zel';

    // Fee percentage
    $percent = 1; // 1%

    // Get the chosen payment method
    $chosen_payment_method = WC()->session->get('chosen_payment_method');

    if ( $payment_method === $chosen_payment_method ) {
        $label_text = __( "Zelle Payment Fee", "woocommerce" );

        // Calculate 1% of cart subtotal (excluding tax)
        $cart_total = $cart_object->get_subtotal();
        $fee = round( ( $cart_total * $percent ) / 100, 2 );

        if ( $fee > 0 ) {
            // Add positive fee (not discount)
            $cart_object->add_fee( $label_text, $fee, false );
        }
    }
}


add_action( 'woocommerce_review_order_before_payment', 'ts_refresh_payment_method' );
function ts_refresh_payment_method(){
    // jQuery
    ?><script type="text/javascript">
        (function($){
            $( 'form.checkout' ).on( 'change', 'input[name^="payment_method"]', function() {
                $('body').trigger('update_checkout');
            });
        })(jQuery);
    </script>

<?php
}

// Sticky image + scrollable description for out-of-stock single products (Desktop Only)
/* add_action( 'wp_head', function() {
    if ( is_product() ) {
        $product = wc_get_product( get_queried_object_id() );
        if ($product instanceof WC_Product &&  ! $product->is_in_stock() ) {
            ?>
            <style>
\            @media (min-width: 1024px) {
                .single-product .product {
                    display: flex;
                    gap: 30px;
                    align-items: flex-start;
                }

                .single-product .woocommerce-product-gallery {
                    flex: 1;
                    position: sticky;
                     top: 100px; 
                    align-self: start;
                    height:800px;
                }

                .single-product .summary.entry-summary {
                    flex: 1;
                    max-height: 750px;
                    overflow-y: visible;

                    scrollbar-width: none; 
                    -ms-overflow-style: none;  
                }

                .single-product .summary.entry-summary::-webkit-scrollbar {
                    display: 
                }
            }
            </style>
            <?php
        }
    }
});
*/

// Podcast Inline CSS
add_action('wp_head', function () {
    ?>
    <style>
    @media (min-width:768px) and (max-width:1024px) {
        div#mep_1 {
            width: 130px !important;
        }
    }
    </style>
    <?php
});


/*
=== Peer-to-Peer Crypto Gateway Customization===

Remove original plugin notices 
*
*/

// remove_action('woocommerce_before_main_content', 'peer_to_peer_crypto_custom_top_thankyou_notice', 5);
// remove_action('template_redirect', 'peer_to_peer_crypto_top_notice_render');


// add_action('woocommerce_before_thankyou', function($order_id){
//     if (!$order_id) return;
//     $order = wc_get_order($order_id);
//     if (!$order) return;

//     echo '<div class="" style="font-size: 1.15em; background: #FFF3CD; border-left: 4px solid #4fc3f7; padding: 18px 16px; margin: 20px 0 28px 0; text-align: center;">
//         <strong><h2 style="font-weight: bold;color: #c20d0d;">REVIEW THESE INSTRUCTIONS!</h2></strong>
//         <p style="font-weight: bold;color: #030303;">
//             Thanks for your order! You’ll receive an email from our payment partner with instructions to complete your transaction.<br>
//             Please note: KYC verification is required to prevent fraud. A small conversion fee may also be applied by the processor.<br>
//             Need help? Contact us at <a style="text-transform: lowercase;" href="mailto:support@bc9.co">support@bc9.co</a>
//         </p>
//     </div>';
// }, 10);




// add_filter('woocommerce_gateway_title', function($title, $gateway_id) {
//     if ($gateway_id === 'peer-to-peer-crypto') {
//         $title = 'Secure Payment: Credit/Debit Card, Apple Pay & Google Pay';
//     }
//     return $title;
// }, 10, 2);


// add_filter('woocommerce_gateway_description', function($desc, $gateway_id) {
//     if ($gateway_id === 'peer-to-peer-crypto') {
//         $desc = 'A 7.8% processing fee will be added when choosing this payment option. An email will be sent to you shortly with steps to finalize your payment. The processor will also charge a conversion fee.';
//     }
//     return $desc;
// }, 10, 2);

// add_action('woocommerce_cart_calculate_fees', 'p2p_apply_fee_bc9', 20, 1);
// function p2p_apply_fee_bc9($cart)
// {
//     if (is_admin() && !defined('DOING_AJAX')) return;
//     $m = WC()->session->get('chosen_payment_method');
//     if ($m === 'peer-to-peer-crypto') {
//         $amount = round($cart->subtotal_ex_tax * 7.8 / 100, 2);
//         $cart->add_fee(__('Processing Fee', 'woocommerce'), $amount, false);
//     }
// }



/*
=== END - Peer-to-Peer Crypto Gateway Customization===
*/




/** ===== 0) Config FOR GOOGLE PAGE SPEED ===== */
if ( ! defined('BC9_HERO_IMG_ID') ) define('BC9_HERO_IMG_ID', 30346);
define('BC9_CDN_HOST', 'cdn.bc9.co'); // your image CDN host

/** ===== 1) Preconnect to CDN host (reduces connection setup) ===== */
add_action('wp_head', function () {
	if ( ! is_front_page() ) return;
	printf('<link rel="preconnect" href="%s" crossorigin />' . "\n", esc_url('https://' . BC9_CDN_HOST));
}, 1);

/** ===== 2) Force HTTPS + CDN on hero src/srcset so preload/connection reuse works ===== */
add_filter('wp_get_attachment_image_src', function ($image, $attachment_id, $size, $icon) {
	if ((int)$attachment_id === (int)BC9_HERO_IMG_ID && is_array($image) && !empty($image[0])) {
		$url = set_url_scheme($image[0], 'https');
		$url = preg_replace('#https?://[^/]+/#', 'https://' . BC9_CDN_HOST . '/', $url);
		$image[0] = $url;
	}
	return $image;
}, 9999, 4);

add_filter('wp_calculate_image_srcset', function ($sources, $size_array, $image_src, $image_meta, $attachment_id) {
	if ((int)$attachment_id === (int)BC9_HERO_IMG_ID && is_array($sources)) {
		foreach ($sources as $w => $s) {
			if (!empty($s['url'])) {
				$url = set_url_scheme($s['url'], 'https');
				$url = preg_replace('#https?://[^/]+/#', 'https://' . BC9_CDN_HOST . '/', $url);
				$sources[$w]['url'] = $url;
			}
		}
	}
	return $sources;
}, 9999, 5);

/** ===== 3) Kill Elementor “invisible until JS” to avoid render wait =====
 * Elementor adds .elementor-invisible and reveals via JS (animations), which delays first paint.
 * We force visibility immediately; animations can still run later without blocking first render.
 */
add_action('wp_head', function () {
	if ( ! is_front_page() ) return; ?>
	<style>
		/* Make all Elementor widgets visible immediately (no wait on JS) */
		.elementor-invisible { visibility: visible !important; opacity: 1 !important; transform: none !important; }
		/* Prevent initial fade/slide from blocking paint */
		[class*="elementor-animate"], .elementor-motion-effects-element,
		.elementor-element[data-settings*="animation"], .elementor-element[data-settings*="motion_fx"] {
			transition: none !important; animation: none !important;
		}
		/* Reserve header/hero space to stop residual CLS */
		header.site-header, .elementor-location-header { min-height: 72px; }
		.bc9-hero-img { aspect-ratio: 671/601; width: 100%; height: auto; max-width: 671px; }
	</style>
<?php }, 2);

/** ===== 4) Ensure hero never lazy-loads and is eager/priority (belt & suspenders) ===== */
add_filter('wp_get_attachment_image_attributes', function ($attr, $attachment, $size) {
	if ((int)$attachment->ID === (int)BC9_HERO_IMG_ID) {
		$attr['class'] = trim(($attr['class'] ?? '') . ' litespeed-no-lazy no-lazy skip-lazy bc9-hero-img');
		$attr['data-no-lazy'] = '1';
		$attr['data-skip-lazy'] = '1';
		$attr['loading'] = 'eager';
		$attr['decoding'] = 'async';
		$attr['fetchpriority'] = 'high';
	}
	return $attr;
}, 9999, 3);

/** ===== 5) Defer non-critical JS on the home page (tight allowlist) =====
 * If WP Rocket “Delay JS” is ON, this is optional. If you keep it, exclude essentials from deferral.
 */
add_filter('script_loader_tag', function ($tag, $handle, $src) {
	if ( ! is_front_page() || ! $src ) return $tag;

	$allow = [
		'jquery-core', 'jquery-migrate',            // keep if something depends on immediate jQuery
		// Add any payment sdk / checkout critical scripts here if present on home (unlikely)
	];

	// Already deferred/async or allowlisted → leave
	if ( stripos($tag, ' defer') !== false || stripos($tag, ' async') !== false || in_array($handle, $allow, true) ) {
		return $tag;
	}

	// Force https scheme
	$tag = str_replace(' src="//', ' src="https://', $tag);
	// Add defer (safe for most frontend scripts)
	return str_replace(' src=', ' defer src=', $tag);
}, 30, 3);




add_action('woocommerce_cart_calculate_fees', function($cart) {
    if (is_admin() && !defined('DOING_AJAX')) return;

    $chosen_gateway = WC()->session->get('chosen_payment_method');
    if ($chosen_gateway === 'ven') {
        $discount = $cart->get_subtotal() * 0.02; // 2% discount
        $cart->add_fee(__('Venmo Payment Discount'), -$discount);
    }
}, 20, 1);




add_action('admin_enqueue_scripts', function () {
    wp_add_inline_style(
        'wp-admin',
        '.select2-results__option[aria-selected="true"]{display:block!important;}'
    );
});

add_filter( 'yith_wcwl_add_to_wishlist_url', function( $url ) {
    return remove_query_arg( array( 'add_to_wishlist', '_wpnonce' ), $url );
});

add_action('template_redirect', function () {
    if (is_page('survey')) {
        require ABSPATH . 'survey/index.php';
        exit;
    }
});
