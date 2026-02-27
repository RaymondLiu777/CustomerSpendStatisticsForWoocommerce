<?php
/**
 * Plugin Name: Customer Spend Statistics
 * Description: See aggregate customer spend
 * Version: 1.0.0
 * Author: Raymond Liu
 * Author URI: https://github.com/RaymondLiu777
 * License: GPL2
 * Requires Plugins: woocommerce
 */

namespace CustomerSpendStatistics;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

require_once __DIR__ . '/src/customer-spend-list-table.php';
require_once __DIR__ . '/src/customer-spend-db-manager.php';

final class CustomerSpendStatistics {
    private static $instance = null;

    /** @var \CustomerSpendStatistics\CustomerSpendListTable */
    private $table;

    public static function get_instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'plugins_loaded', [ $this, 'on_plugins_loaded' ] );
        add_action( 'admin_menu', [ $this, 'register_admin_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
    }

    public function on_plugins_loaded() {
        if ( !class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', [ $this, 'woocommerce_required_notice' ] );
        }
    }

    public function register_admin_menu() {
        $hook_suffix = add_menu_page(
            __( 'Customer Spend Statistics', 'customer-spend-statistics' ),
            __( 'Customer Spend', 'customer-spend-statistics' ),
            'manage_woocommerce',
            'customer_spend_list_table',
            [ $this, 'render_admin_page' ],
            'dashicons-calculator',
            55.8
        );
    }

    public function render_admin_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'customer-spend-statistics' ) );
        }

        if ( empty( $this->table ) ) {
            $this->table = new \CustomerSpendStatistics\CustomerSpendListTable();
        }

        echo '<div class="wrap"><h2>' . esc_html__( 'Customer Spend Statistics', 'customer-spend-statistics' ) . '</h2>';
        echo '<form method="get">';
        echo '<input type="hidden" name="page" value="' . esc_attr( sanitize_key( $_REQUEST['page'] ?? '' ) ) . '" />';
        wp_nonce_field( 'customer_spend_list', 'customer_spend_nounce' );

        $this->table->prepare_items();
        $this->table->search_box( 'search', 'search_id' );
        $this->table->display();

        echo '</form></div>';
    }

    public function enqueue_admin_assets( $hook_suffix ) {
        if ( $hook_suffix !== 'toplevel_page_customer_spend_list_table' ) {
            return;
        }

        // Plugin styling
        wp_enqueue_style(
            'itfw-css',
            plugin_dir_url( __FILE__ ) . 'customer-spend-statistics.css',
            [],
            '1.0.0'
        );

        // Enqueue WordPress-bundled datepicker (for filter options of table)
        wp_enqueue_script( 'jquery-ui-datepicker' );

        // Enqueue jQuery UI theme styles
        wp_enqueue_style(
            'jquery-ui-datepicker-style',
            '//code.jquery.com/ui/1.13.2/themes/smoothness/jquery-ui.css',
            [],
            '1.13.2'
        );

        // Inline init script
        wp_add_inline_script(
            'jquery-ui-datepicker',
            'jQuery(document).ready(function($){ $("#start_date").datepicker({ dateFormat: "yy-mm-dd" }); });jQuery(document).ready(function($){ $("#end_date").datepicker({ dateFormat: "yy-mm-dd" }); })'
        );
    }

    public function woocommerce_required_notice() {
        echo '<div class="notice notice-error"><p>' .
            esc_html__( 'Inventory Tracker requires WooCommerce to be active.', 'inventory-tracker-for-woocommerce' ) .
            '</p></div>';
    }

}

CustomerSpendStatistics::get_instance();