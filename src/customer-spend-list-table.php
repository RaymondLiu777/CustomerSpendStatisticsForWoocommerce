<?php

namespace CustomerSpendStatistics;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// Loading WP_List_Table class file
// We need to load it as it's not automatically loaded by WordPress
if (!class_exists('WP_List_Table')) {
	require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class CustomerSpendListTable extends \WP_List_Table
{

    function __construct() {
        parent::__construct();
    }

    function get_columns()
    {
        $columns = array(
            'customer_id'         => __('Customer', 'inventory-tracker-for-woocommerce'),
            'order_ids'       => __('Orders', 'inventory-tracker-for-woocommerce'),
            'total_spend'        => __('Total Spend', 'inventory-tracker-for-woocommerce'),
        );
        return $columns;
    }

    function get_sortable_columns() {
        $sortable_columns = array(
            'total_spend'    => array('total_spend', 'asc'),
        );
        return $sortable_columns;
    }

    function column_default($item, $column_name)
    {
        if(!isset($item[$column_name])) {
            return '-';
        }
        switch($column_name){
            case 'customer_id':
                $user_id = $item[$column_name];
                $user = get_user($user_id);
                if( !$user ) {
                    return "<span>". esc_html( $user_id ). " (Unknown/Deleted User)</span>";
                }
                return '<a href=' . esc_url( admin_url( 'user-edit.php?user_id=' . $user_id ) ). '>' . esc_html( $user->user_login ) . '</a> (' . esc_html($user->user_email) . ")";
            case 'order_ids':
                $order_ids = explode(",",$item[$column_name]);
                $order_column = [];
                foreach( $order_ids as $order_id ) {
                    $order = wc_get_order( $order_id );
                    if($order) {
                        $order_info = '<a href=' . esc_url( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id ) ) . '>' . esc_html( $order_id ) . '</a>';
                        $invoice_number = $order->get_meta('_wcpdf_invoice_number');
                        if( !empty($invoice_number) ) {
                            $order_info .= ' (' . $invoice_number . ')';
                        }
                        $order_column[] =  $order_info;
                    }
                }
                return implode(', ', $order_column);
            case 'total_spend':
                return wc_price($item[$column_name]);
        }
        return esc_html( $item[$column_name] );
    }

    function prepare_items()
    {
        // Set up Columns
        $columns = $this->get_columns();
        $hidden = array();
        $sortable = $this->get_sortable_columns();
        $this->_column_headers = array($columns, $hidden, $sortable);

        $search_args = array();
        
        // Pagination
        $per_page = 20;
        $search_args['limit'] = $per_page;
        $current_page = $this->get_pagenum();
        $search_args['offset'] = ($current_page - 1) * $search_args['limit'];
    
        // Filter params
        if( !empty($_REQUEST['start_date']) ) {
            $search_args['start_date'] = sanitize_text_field($_REQUEST['start_date']);
        }
        if( !empty($_REQUEST['end_date']) ) {
            $search_args['end_date'] = sanitize_text_field($_REQUEST['end_date']);
        }
        if ( !empty($_REQUEST['orderby']) && !empty($_REQUEST['order']) ) {
            if($_REQUEST['orderby'] === 'total_spend') {
                $search_args['order'] = $_REQUEST['order'];
            }
        }
        // Search params
        if(!empty($_REQUEST['s'])) {
            $search_value = sanitize_text_field( wp_unslash($_REQUEST['s']) );
            if($_REQUEST['search-filter'] == "customer_id") {
                $search_args['customer_id'] = $search_value;
            }
            if($_REQUEST['search-filter'] == "customer_username") {
                $user = get_user_by('login', $search_value);
                $search_args['customer_id'] = $user ? $user->ID : 0;
            }
            if($_REQUEST['search-filter'] == "customer_email") {
                $user = get_user_by('email', $search_value);
                $search_args['customer_id'] = $user ? $user->ID : 0;
            }
        }

        $data = CustomerSpendDBManager::get_customer_spend( $search_args);
        
        $total_items = $data['count'];
        $this->items = $data['data'];

        // Set Pagination Args
        $this->set_pagination_args(array(
            'total_items' => $total_items, // total number of items
            'per_page'    => $per_page, // items to show on a page
            'total_pages' => ceil( $total_items / $per_page ) // use ceil to round up
        ));
    }

    function search_box( $text, $input_id ) {
		$input_id = $input_id . '-search-input';
		?>
		<p class="search-box">
			<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $text ); ?>:</label>
			<input type="search" id="<?php echo esc_attr( $input_id ); ?>" name="s" value="<?php _admin_search_query(); ?>" />
			<?php $this->search_filter(); ?>
			<?php submit_button( $text, '', '', false, array( 'id' => 'search-submit' ) ); ?>
		</p>
		<?php
	}

    function search_filter()
    {
        $selected = sanitize_text_field( wp_unslash( $_REQUEST['search-filter'] ?? "" ) );
        ?>
        <select name="search-filter" id="order-search-filter">
            <option value="customer_id" <?php selected( 'customer_id', $selected) ?>>Customer ID</option>
            <option value="customer_username" <?php selected( 'customer_username', $selected) ?>>Customer Username</option>
            <option value="customer_email" <?php selected( 'customer_email', $selected) ?>>Customer Email</option>
        </select>
        <?php
    }

    protected function display_filters() {
        $start_date = isset( $_GET['start_date'] ) ? esc_attr( $_GET['start_date'] ) : '';
        $end_date = isset( $_GET['end_date'] ) ? esc_attr( $_GET['end_date'] ) : '';
        ?>
        <div class="alignleft actions">
            <label for="start_date">Start Date</label>
            <input type="text" name="start_date" id="start_date" placeholder="Start Date" value="<?php echo esc_attr( $start_date ) ?>" />
            <label for="end_date">End Date</label>
            <input type="text" name="end_date" id="end_date" placeholder="End Date" value="<?php echo esc_attr( $end_date ) ?>" />
            <?php submit_button('Filter', 'button', 'filter_action', false); ?>
        </div>
        <?php
    }

    protected function display_tablenav( $which ) {
		?>
        <div class="tablenav <?php echo esc_attr( $which ); ?>">
            <?php
            $this->extra_tablenav( $which );
            $this->pagination( $which );
            ?>
            <br class="clear" />
        </div>
		<?php
	}

    public function extra_tablenav($which) {
        if ($which === 'top') {
            $this->display_filters();
        }
    }

    // Override display to hide table when no search is done yet
    public function display() {
		$singular = $this->_args['singular'];
		$this->display_tablenav( 'top' );
		$this->screen->render_screen_reader_content( 'heading_list' );
        if( (empty( $_REQUEST['start_date'] ) || empty( $_REQUEST['end_date'] )) && empty( $_REQUEST['s'] ) ) {
            ?>
            <div>
                <p>Warning, searching across large periods can take a while to process</p>
            </div>
            <?php
        }
        else {
            ?>
            <table class="wp-list-table <?php echo implode( ' ', $this->get_table_classes() ); ?>">
                <?php $this->print_table_description(); ?>
                <thead>
                <tr>
                    <?php $this->print_column_headers(); ?>
                </tr>
                </thead>

                <tbody id="the-list"
                    <?php
                    if ( $singular ) {
                        echo " data-wp-lists='list:$singular'";
                    }
                    ?>
                    >
                    <?php $this->display_rows_or_placeholder(); ?>
                </tbody>

                <tfoot>
                <tr>
                    <?php $this->print_column_headers( false ); ?>
                </tr>
                </tfoot>

            </table>
            <?php
        }
		$this->display_tablenav( 'bottom' );
	}
}