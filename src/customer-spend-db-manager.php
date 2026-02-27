<?php

namespace CustomerSpendStatistics;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class CustomerSpendDBManager {

    private static function single_customer($params) {
        global $wpdb;
        $customer_id  = $params['customer_id'];

        $sql = "
            SELECT 
                customer_id,
                GROUP_CONCAT(id ORDER BY date_created_gmt DESC) AS order_ids,
                SUM(total_amount) AS total_spend
            FROM {$wpdb->prefix}wc_orders
            WHERE 
                type = 'shop_order'
                AND status IN ('wc-pending', 'wc-completed', 'wc-processing', 'wc-failed', 'wc-on-hold')
                AND customer_id > 0
                AND customer_id = %d
        ";

        $query_args = [$customer_id];

        if (!empty($params['start_date']) || !empty($params['end_date'])) {
            $start_gmt = !empty($params['start_date'])
                ? get_gmt_from_date($params['start_date'] . ' 00:00:00')
                : '1970-01-01 00:00:00'; // fallback to Unix epoch
            $end_gmt = !empty($params['end_date'])
                ? get_gmt_from_date($params['end_date'] . ' 23:59:59')
                : gmdate('Y-m-d H:i:s'); // fallback to now

            $sql .= " AND date_created_gmt BETWEEN %s AND %s";
            $query_args[] = $start_gmt;
            $query_args[] = $end_gmt;
        }

        $sql .= " GROUP BY customer_id";

        $results = $wpdb->get_results(
            $wpdb->prepare($sql, ...$query_args),
            ARRAY_A
        );

        return array(
            "count" => count($results),
            "data" => $results
        );
    }

    private static function multiple_customers($params) {
        if( empty($params["start_date"]) || empty($params["end_date"])) {
            return [
                "count" => 0,
                "data" => []
            ];
        }

        global $wpdb;
        $start_date = $params["start_date"];
        $end_date = $params["end_date"];
        $start_gmt = get_gmt_from_date( $start_date . ' 00:00:00' );
        $end_gmt   = get_gmt_from_date( $end_date . ' 23:59:59' );
        $order_by = isset($params['order']) && $params['order'] == 'asc' ? "ASC" : "DESC";

        $limit  = isset($params['limit']) ? (int) $params['limit'] : 20;
        $offset = isset($params['offset']) ? (int) $params['offset'] : 0;

        $count_sql = "
            SELECT 
                COUNT(DISTINCT customer_id)
            FROM {$wpdb->prefix}wc_orders
            WHERE 
                type = 'shop_order'
                AND status IN ('wc-pending', 'wc-completed', 'wc-processing', 'wc-failed', 'wc-on-hold')
                AND date_created_gmt BETWEEN %s AND %s
                AND customer_id > 0
        ";

        $count = $wpdb->get_var( $wpdb->prepare($count_sql, $start_gmt, $end_gmt) );

        // COUNT(id) AS order_count,
        $sql = "
            SELECT 
                customer_id,
                GROUP_CONCAT(id ORDER BY date_created_gmt DESC) AS order_ids,
                SUM(total_amount) AS total_spend
            FROM {$wpdb->prefix}wc_orders
            WHERE 
                type = 'shop_order'
                AND status IN ('wc-pending', 'wc-completed', 'wc-processing', 'wc-failed', 'wc-on-hold')
                AND date_created_gmt BETWEEN %s AND %s
                AND customer_id > 0
            GROUP BY customer_id
            ORDER BY total_spend $order_by
            LIMIT %d OFFSET %d
        ";

        $results = $wpdb->get_results(
            $wpdb->prepare($sql, $start_gmt, $end_gmt, $limit, $offset),
            ARRAY_A
        );

        $data = array(
            "count" => $count,
            "data" => $results
        );

        return $data;
    }

    // Aggregate orders that were created between start and end date, that are processing/completed
    public static function get_customer_spend($params = array()) {
        if(isset($params['customer_id'])) {
            return self::single_customer($params);
        }
        else {
            return self::multiple_customers($params);
        }
    }

}