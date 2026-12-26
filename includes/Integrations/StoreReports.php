<?php
/**
 * WooCommerce reports: sales and stock.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only store reports, registered through the WooCommerce integration.
 *
 * Sales figures come from the tables behind WooCommerce > Analytics, so they
 * match what the owner sees there. Stores with Analytics switched off get the
 * same report from their orders, capped at MAX_ORDERS. Neither report returns
 * anything about a customer. Customers and coupons are not here on purpose:
 * WooCommerce publishes its own abilities for them, which AbilityProvider
 * bridges.
 *
 * @since 1.8.0
 */
final class StoreReports {

	/**
	 * Most intervals (days, weeks or months) in one sales report.
	 */
	const MAX_INTERVALS = 100;

	/**
	 * Most orders read when WooCommerce Analytics is off.
	 */
	const MAX_ORDERS = 1000;

	/**
	 * Tool definitions.
	 *
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'get_sales_report',
				'description'  => 'Get store sales for a period: orders, items sold, gross, total and net sales, refunds, discounts, taxes, shipping and average order value, per day, week or month, with the best-selling products and categories. Dates are in the site\'s timezone and both are included. Defaults to the last 30 days. compare adds the totals of the period just before it. Matches WooCommerce > Analytics: orders count on the date in date_basis, so with "paid" unpaid orders are left out. Contains no customer data.',
				'capability'   => 'view_woocommerce_reports',
				'is_write'     => false,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'get_sales_report' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'after'    => array(
							'type'        => 'string',
							'description' => 'First day, YYYY-MM-DD.',
						),
						'before'   => array(
							'type'        => 'string',
							'description' => 'Last day, YYYY-MM-DD. Default today.',
						),
						'interval' => array(
							'type'        => 'string',
							'enum'        => array( 'day', 'week', 'month' ),
							'description' => 'Default: day up to 31 days, week up to 26 weeks, then month.',
						),
						'compare'  => array( 'type' => 'boolean' ),
						'top'      => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'maximum'     => 25,
							'description' => 'How many best-selling products and categories to return. Default 5.',
						),
					),
				),
			),
			array(
				'name'         => 'get_stock_report',
				'description'  => 'List published products and variations that are low in stock, out of stock or on backorder, with their quantity and low stock threshold, and how many there are of each. Lowest quantity first. Use update_stock with the ids to change stock.',
				'capability'   => 'edit_products',
				'is_write'     => false,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'get_stock_report' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'status'   => array(
							'type'        => 'string',
							'enum'        => array( 'low', 'outofstock', 'onbackorder' ),
							'description' => 'Default low: still in stock, at or below the threshold.',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'description' => 'Default 25.',
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: get_sales_report.
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_sales_report( array $args ) {
		$period = self::period( $args );

		if ( is_wp_error( $period ) ) {
			return $period;
		}

		list( $after, $before, $interval ) = $period;

		$top       = isset( $args['top'] ) ? max( 0, min( 25, (int) $args['top'] ) ) : 5;
		$analytics = self::analytics_available();
		$report    = $analytics ? self::from_analytics( $after, $before, $interval, $top ) : self::from_orders( $after, $before, $interval, $top );

		if ( is_wp_error( $report ) ) {
			return $report;
		}

		$result = array(
			'after'      => $after->format( 'Y-m-d' ),
			'before'     => $before->format( 'Y-m-d' ),
			'interval'   => $interval,
			'currency'   => get_woocommerce_currency(),
			'source'     => $analytics ? 'analytics' : 'orders',
			// Which date puts an order in the period: paid, created or completed.
			'date_basis' => substr( self::date_type(), 5 ),
		) + $report;

		if ( ! empty( $args['compare'] ) ) {
			$days          = (int) $after->diff( $before )->days + 1;
			$prior_after   = $after->modify( "-{$days} days" );
			$prior_before  = $after->modify( '-1 day' );
			$prior         = $analytics ? self::from_analytics( $prior_after, $prior_before, 'month', 0 ) : self::from_orders( $prior_after, $prior_before, 'month', 0 );
			$is_comparable = ! is_wp_error( $prior );

			$result['previous_period'] = $is_comparable ? array(
				'after'  => $prior_after->format( 'Y-m-d' ),
				'before' => $prior_before->format( 'Y-m-d' ),
				'totals' => $prior['totals'],
			) + ( empty( $prior['truncated'] ) ? array() : array( 'truncated' => true ) ) : null;
		}

		return $result;
	}

	/**
	 * Read and check the period and interval.
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error First day, last day, interval.
	 */
	private static function period( array $args ) {
		$dates = array();

		foreach ( array( 'after', 'before' ) as $key ) {
			$dates[ $key ] = null;

			if ( isset( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$value = is_string( $args[ $key ] ) ? $args[ $key ] : '';
				$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );

				if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
					/* translators: %s: argument name. */
					return new \WP_Error( 'sokket_invalid_date', sprintf( __( '%s must be a date like 2026-12-31.', 'sokket-site-connector-for-mcp' ), $key ) );
				}

				$dates[ $key ] = $date;
			}
		}

		$before = $dates['before'] ? $dates['before'] : current_datetime()->setTime( 0, 0 );
		$after  = $dates['after'] ? $dates['after'] : $before->modify( '-29 days' );

		if ( $after > $before ) {
			return new \WP_Error( 'sokket_invalid_period', __( 'after must not be later than before.', 'sokket-site-connector-for-mcp' ) );
		}

		$days     = (int) $after->diff( $before )->days + 1;
		$interval = isset( $args['interval'] ) ? (string) $args['interval'] : '';

		if ( ! in_array( $interval, array( 'day', 'week', 'month' ), true ) ) {
			$interval = 'month';
			if ( $days <= 31 ) {
				$interval = 'day';
			} elseif ( $days <= 182 ) {
				$interval = 'week';
			}
		}

		// Weeks and months can start before and end after the period, hence the extra one.
		$length = array(
			'day'   => 1,
			'week'  => 7,
			'month' => 30,
		);

		if ( ceil( $days / $length[ $interval ] ) + ( 'day' === $interval ? 0 : 1 ) > self::MAX_INTERVALS ) {
			return new \WP_Error( 'sokket_period_too_long', __( 'That period has more than 100 intervals. Use a longer interval or a shorter period.', 'sokket-site-connector-for-mcp' ) );
		}

		return array( $after, $before, $interval );
	}

	/**
	 * Whether WooCommerce Analytics is on.
	 *
	 * @return bool
	 */
	private static function analytics_available() {
		return 'yes' === get_option( 'woocommerce_analytics_enabled', 'yes' ) && class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\DataStore' );
	}

	/**
	 * The order date that Analytics goes by, chosen in Analytics > Settings.
	 *
	 * @return string date_paid, date_created or date_completed.
	 */
	private static function date_type() {
		$type = get_option( 'woocommerce_date_type' );

		return in_array( $type, array( 'date_created', 'date_completed' ), true ) ? $type : 'date_paid';
	}

	/**
	 * Build the report with the data stores of WooCommerce Analytics.
	 *
	 * @param \DateTimeImmutable $after    First day.
	 * @param \DateTimeImmutable $before   Last day.
	 * @param string             $interval day, week or month.
	 * @param int                $top      Number of products and categories.
	 * @return array|\WP_Error
	 */
	private static function from_analytics( $after, $before, $interval, $top ) {
		$range = array(
			'after'  => $after->format( 'Y-m-d\T00:00:00' ),
			'before' => $before->format( 'Y-m-d\T23:59:59' ),
		);

		try {
			$stats = NoOutbound::run(
				function () use ( $range, $interval ) {
					return \WC_Data_Store::load( 'report-orders-stats' )->get_data(
						$range + array(
							'interval' => $interval,
							'per_page' => self::MAX_INTERVALS,
							'page'     => 1,
							'order'    => 'asc',
							'orderby'  => 'date',
							'fields'   => array( 'orders_count', 'num_items_sold', 'gross_sales', 'total_sales', 'coupons', 'refunds', 'taxes', 'shipping', 'net_revenue', 'avg_order_value' ),
						)
					);
				}
			);

			if ( is_wp_error( $stats ) ) {
				return $stats;
			}

			$report = array(
				'totals'    => self::totals( (array) $stats->totals ),
				'intervals' => array(),
			);

			foreach ( $stats->intervals as $row ) {
				$row       = (array) $row;
				$subtotals = self::totals( (array) $row['subtotals'] );

				$report['intervals'][] = array( 'start' => substr( (string) $row['date_start'], 0, 10 ) ) + array_intersect_key( $subtotals, array_flip( array( 'orders', 'items_sold', 'total_sales', 'net_sales' ) ) );
			}

			if ( $top > 0 ) {
				$report['top_products']   = self::top_products( $range, $top );
				$report['top_categories'] = self::top_categories( $range, $top );
			}
		} catch ( \Exception $e ) {
			return new \WP_Error( 'sokket_report_failed', __( 'WooCommerce Analytics could not create the report.', 'sokket-site-connector-for-mcp' ) );
		}

		return $report;
	}

	/**
	 * Name and round the figures of one row.
	 *
	 * @param array $row Row from WooCommerce Analytics.
	 * @return array
	 */
	private static function totals( array $row ) {
		$money = function ( $key ) use ( $row ) {
			return round( isset( $row[ $key ] ) ? (float) $row[ $key ] : 0, wc_get_price_decimals() );
		};

		return array(
			'orders'              => isset( $row['orders_count'] ) ? (int) $row['orders_count'] : 0,
			'items_sold'          => isset( $row['num_items_sold'] ) ? (int) $row['num_items_sold'] : 0,
			'gross_sales'         => $money( 'gross_sales' ),
			'discounts'           => $money( 'coupons' ),
			'refunds'             => abs( $money( 'refunds' ) ),
			'net_sales'           => $money( 'net_revenue' ),
			'taxes'               => $money( 'taxes' ),
			'shipping'            => $money( 'shipping' ),
			'total_sales'         => $money( 'total_sales' ),
			'average_order_value' => $money( 'avg_order_value' ),
		);
	}

	/**
	 * Best-selling products from WooCommerce Analytics.
	 *
	 * @param array $range After and before.
	 * @param int   $top   Number of products.
	 * @return array[]
	 */
	private static function top_products( array $range, $top ) {
		$data = NoOutbound::run(
			function () use ( $range, $top ) {
				return \WC_Data_Store::load( 'report-products' )->get_data(
					$range + array(
						'per_page'      => $top,
						'page'          => 1,
						'order'         => 'desc',
						'orderby'       => 'items_sold',
						'extended_info' => false,
						'fields'        => array( 'product_id', 'items_sold', 'net_revenue', 'orders_count' ),
					)
				);
			}
		);

		return array_map(
			function ( $row ) {
				$row  = (array) $row;
				$id   = (int) $row['product_id'];
				$post = get_post( $id );

				return array(
					'id'         => $id,
					'name'       => $post ? $post->post_title : __( '(deleted product)', 'sokket-site-connector-for-mcp' ),
					'items_sold' => (int) $row['items_sold'],
					'net_sales'  => round( (float) $row['net_revenue'], wc_get_price_decimals() ),
					'orders'     => (int) $row['orders_count'],
				);
			},
			is_wp_error( $data ) ? array() : (array) $data->data
		);
	}

	/**
	 * Best-selling categories from WooCommerce Analytics.
	 *
	 * @param array $range After and before.
	 * @param int   $top   Number of categories.
	 * @return array[]
	 */
	private static function top_categories( array $range, $top ) {
		$data = NoOutbound::run(
			function () use ( $range, $top ) {
				return \WC_Data_Store::load( 'report-categories' )->get_data(
					$range + array(
						'per_page' => $top,
						'page'     => 1,
						'order'    => 'desc',
						'orderby'  => 'items_sold',
						'fields'   => array( 'category_id', 'items_sold', 'net_revenue', 'orders_count' ),
					)
				);
			}
		);

		return array_map(
			function ( $row ) {
				$row  = (array) $row;
				$id   = (int) $row['category_id'];
				$term = get_term( $id, 'product_cat' );

				return array(
					'id'         => $id,
					'name'       => $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : __( '(deleted category)', 'sokket-site-connector-for-mcp' ),
					'items_sold' => (int) $row['items_sold'],
					'net_sales'  => round( (float) $row['net_revenue'], wc_get_price_decimals() ),
					'orders'     => (int) $row['orders_count'],
				);
			},
			is_wp_error( $data ) ? array() : (array) $data->data
		);
	}

	/**
	 * Build the report from the orders themselves, newest first up to MAX_ORDERS.
	 *
	 * Refunds count on the day of the order here, and on the day of the refund in Analytics.
	 *
	 * @param \DateTimeImmutable $after    First day.
	 * @param \DateTimeImmutable $before   Last day.
	 * @param string             $interval day, week or month.
	 * @param int                $top      Number of products.
	 * @return array|\WP_Error
	 */
	private static function from_orders( $after, $before, $interval, $top ) {
		$excluded = array_map( 'strval', (array) get_option( 'woocommerce_excluded_report_order_statuses', array( 'pending', 'failed', 'cancelled' ) ) );
		$statuses = array();

		foreach ( array_keys( wc_get_order_statuses() ) as $status ) {
			if ( ! in_array( substr( $status, 3 ), $excluded, true ) && 'wc-checkout-draft' !== $status ) {
				$statuses[] = $status;
			}
		}

		$date_type = self::date_type();
		$orders    = NoOutbound::run(
			function () use ( $after, $before, $statuses, $date_type ) {
				return wc_get_orders(
					array(
						'type'     => 'shop_order',
						'status'   => $statuses,
						$date_type => $after->getTimestamp() . '...' . ( $before->modify( '+1 day' )->getTimestamp() - 1 ),
						'limit'    => self::MAX_ORDERS + 1,
						'orderby'  => 'date',
						'order'    => 'DESC',
					)
				);
			}
		);

		if ( is_wp_error( $orders ) ) {
			return $orders;
		}

		$truncated = count( $orders ) > self::MAX_ORDERS;
		$rows      = self::empty_intervals( $after, $before, $interval );
		$total     = array();
		$products  = array();

		foreach ( array_slice( $orders, 0, self::MAX_ORDERS ) as $order ) {
			$date    = $order->{"get_{$date_type}"}();
			$day     = $date ? ( new \DateTimeImmutable( '@' . $date->getTimestamp() ) )->setTimezone( wp_timezone() ) : $after;
			$refunds = (float) $order->get_total_refunded();
			$net     = (float) $order->get_total() - (float) $order->get_total_tax() - (float) $order->get_shipping_total();
			$coupons = array_sum(
				array_map(
					function ( $coupon ) {
						return (float) $coupon->get_discount();
					},
					$order->get_items( 'coupon' )
				)
			);
			$figures = array(
				'orders_count'   => 1,
				'num_items_sold' => (int) $order->get_item_count() - abs( (int) $order->get_item_count_refunded() ),
				'gross_sales'    => $net + $coupons,
				'coupons'        => $coupons,
				'refunds'        => $refunds,
				'net_revenue'    => $net - $refunds,
				'taxes'          => (float) $order->get_total_tax(),
				'shipping'       => (float) $order->get_shipping_total(),
				'total_sales'    => (float) $order->get_total() - $refunds,
				'order_value'    => $net,
			);
			$start   = self::interval_start( $day, $interval );

			foreach ( $figures as $key => $value ) {
				$total[ $key ] = ( isset( $total[ $key ] ) ? $total[ $key ] : 0 ) + $value;

				if ( isset( $rows[ $start ] ) ) {
					$rows[ $start ][ $key ] = ( isset( $rows[ $start ][ $key ] ) ? $rows[ $start ][ $key ] : 0 ) + $value;
				}
			}

			foreach ( $top > 0 ? $order->get_items() : array() as $item ) {
				$id = (int) $item->get_product_id();

				if ( ! isset( $products[ $id ] ) ) {
					$products[ $id ] = array(
						'id'         => $id,
						'name'       => $item->get_name(),
						'items_sold' => 0,
						'net_sales'  => 0.0,
						'orders'     => array(),
					);
				}

				$products[ $id ]['items_sold']                += (int) $item->get_quantity();
				$products[ $id ]['net_sales']                 += (float) $item->get_total();
				$products[ $id ]['orders'][ $order->get_id() ] = true;
			}
		}

		$total['avg_order_value'] = empty( $total['orders_count'] ) ? 0 : $total['order_value'] / $total['orders_count'];

		$report = array(
			'totals'    => self::totals( $total ),
			'intervals' => array(),
			'truncated' => $truncated,
		);

		foreach ( $rows as $start => $row ) {
			$report['intervals'][] = array( 'start' => (string) $start ) + array_intersect_key( self::totals( $row ), array_flip( array( 'orders', 'items_sold', 'total_sales', 'net_sales' ) ) );
		}

		if ( $top > 0 ) {
			$products = wp_list_sort( array_values( $products ), 'items_sold', 'DESC' );

			$report['top_products'] = array_map(
				function ( $row ) {
					$row['net_sales'] = round( $row['net_sales'], wc_get_price_decimals() );
					$row['orders']    = count( $row['orders'] );

					return $row;
				},
				array_slice( $products, 0, $top )
			);
		}

		return $report;
	}

	/**
	 * The intervals of a period, without figures.
	 *
	 * @param \DateTimeImmutable $after    First day.
	 * @param \DateTimeImmutable $before   Last day.
	 * @param string             $interval day, week or month.
	 * @return array
	 */
	private static function empty_intervals( $after, $before, $interval ) {
		$rows = array();

		for ( $day = $after; $day <= $before; $day = $day->modify( '+1 day' ) ) {
			$rows[ self::interval_start( $day, $interval ) ] = array();
		}

		return $rows;
	}

	/**
	 * First day of the interval a day is in.
	 *
	 * @param \DateTimeImmutable $day      Day.
	 * @param string             $interval day, week or month.
	 * @return string
	 */
	private static function interval_start( $day, $interval ) {
		if ( 'month' === $interval ) {
			return $day->format( 'Y-m-01' );
		}

		if ( 'week' === $interval ) {
			$back = ( (int) $day->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7;

			return $day->modify( "-{$back} days" )->format( 'Y-m-d' );
		}

		return $day->format( 'Y-m-d' );
	}

	/**
	 * Tool: get_stock_report.
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_stock_report( array $args ) {
		global $wpdb;

		$status   = isset( $args['status'] ) && in_array( $args['status'], array( 'low', 'outofstock', 'onbackorder' ), true ) ? $args['status'] : 'low';
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 100, (int) $args['per_page'] ) ) : 25;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$low      = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		$none     = (int) get_option( 'woocommerce_notify_no_stock_amount', 0 );

		// A variation without a threshold of its own uses its parent's, then the store's, as in wc_get_low_stock_amount().
		// Variable products only count when they keep the stock themselves; their variations are listed instead.
		$sql = "FROM %i AS lookup
			INNER JOIN {$wpdb->posts} AS p ON p.ID = lookup.product_id AND p.post_status = 'publish'
			LEFT JOIN {$wpdb->posts} AS parent ON p.post_type = 'product_variation' AND parent.ID = p.post_parent
			LEFT JOIN {$wpdb->postmeta} AS own ON own.post_id = p.ID AND own.meta_key = '_low_stock_amount' AND own.meta_value <> ''
			LEFT JOIN {$wpdb->postmeta} AS inherited ON inherited.post_id = parent.ID AND inherited.meta_key = '_low_stock_amount' AND inherited.meta_value <> ''
			WHERE ( ( p.post_type = 'product' AND ( lookup.stock_quantity IS NOT NULL OR NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} AS child WHERE child.post_parent = p.ID AND child.post_type = 'product_variation' ) ) )
				OR ( p.post_type = 'product_variation' AND parent.post_status = 'publish' ) )";

		$where = array(
			'low'         => "lookup.stock_status = 'instock' AND lookup.stock_quantity > %d AND lookup.stock_quantity <= COALESCE( own.meta_value + 0, inherited.meta_value + 0, %d )",
			'outofstock'  => "lookup.stock_status = 'outofstock'",
			'onbackorder' => "lookup.stock_status = 'onbackorder'",
		);

		$table  = $wpdb->prefix . 'wc_product_meta_lookup';
		$counts = array();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery -- Built from the fixed strings above; every value is a placeholder.
		foreach ( $where as $key => $condition ) {
			$values         = 'low' === $key ? array( $table, $none, $low ) : array( $table );
			$counts[ $key ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT p.ID ) {$sql} AND {$condition}", $values ) );
		}

		$values = 'low' === $status ? array( $table, $none, $low ) : array( $table );
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID {$sql} AND {$where[ $status ]} GROUP BY p.ID, lookup.stock_quantity ORDER BY lookup.stock_quantity ASC, p.ID ASC LIMIT %d OFFSET %d",
				array_merge( $values, array( $per_page, ( $page - 1 ) * $per_page ) )
			)
		);
		// phpcs:enable

		$items = array();

		foreach ( array_map( 'intval', $ids ) as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product ) {
				continue;
			}

			$items[] = array(
				'id'                  => $id,
				'name'                => html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ),
				'sku'                 => $product->get_sku(),
				'type'                => $product->get_type(),
				'parent_id'           => $product->get_parent_id(),
				'stock_status'        => $product->get_stock_status(),
				'stock_quantity'      => $product->get_stock_quantity(),
				'low_stock_threshold' => $product->managing_stock() ? wc_get_low_stock_amount( $product ) : null,
				'backorders'          => $product->get_backorders(),
			);
		}

		return array(
			'status'   => $status,
			'counts'   => $counts,
			'items'    => $items,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => (int) ceil( $counts[ $status ] / $per_page ),
		);
	}
}
