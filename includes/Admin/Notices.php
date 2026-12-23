<?php
/**
 * Promotional admin notice.
 *
 * @package SOKKET
 */

namespace SOKKET\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the seasonal sale notice on the Plugins screen and Sokket's own pages.
 *
 * Hiding is remembered per user. The buttons are plain links, so they work
 * without JavaScript, and nothing is requested from beautifulplugins.com until
 * someone clicks through.
 *
 * @since 1.6.2
 */
class Notices {

	const ACTION = 'sokket_hide_notice';

	/**
	 * User meta: notice ID => 0 when hidden for good, or the time it may show again.
	 */
	const META = '_sokket_notices';

	const SALE = 'christmas_new_year_sale_2026';

	/**
	 * End of the sale, UTC.
	 */
	const SALE_END = '2027-01-03 23:59:59';

	/**
	 * How many days "Remind me later" hides the notice for.
	 */
	const REMIND_DAYS = 2;

	const SALE_URL = 'https://beautifulplugins.com/plugins/';

	/**
	 * Register hooks.
	 *
	 * @since 1.6.2
	 * @return void
	 */
	public function init() {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_hide' ) );
	}

	/**
	 * Whether the sale is still running.
	 *
	 * @since 1.6.2
	 *
	 * @param int $now Timestamp.
	 * @return bool
	 */
	public static function is_sale_running( $now ) {
		return $now <= (int) strtotime( self::SALE_END . ' UTC' );
	}

	/**
	 * Whether the current user has hidden the sale notice.
	 *
	 * @since 1.6.2
	 * @return bool
	 */
	public static function is_hidden() {
		$hidden = get_user_meta( get_current_user_id(), self::META, true );

		if ( ! is_array( $hidden ) || ! isset( $hidden[ self::SALE ] ) ) {
			return false;
		}

		return 0 === (int) $hidden[ self::SALE ] || (int) $hidden[ self::SALE ] > time();
	}

	/**
	 * Whether the notice belongs on the current screen.
	 *
	 * @since 1.6.2
	 * @return bool
	 */
	private function is_allowed_screen() {
		$screen = get_current_screen();

		return $screen && ( 'plugins' === $screen->id || in_array( $screen->id, Admin::get_screen_ids(), true ) );
	}

	/**
	 * Render the sale notice.
	 *
	 * @since 1.6.2
	 * @return void
	 */
	public function render() {
		if ( ! self::is_sale_running( time() ) || ! current_user_can( 'manage_options' ) || ! $this->is_allowed_screen() || self::is_hidden() ) {
			return;
		}

		$url = add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => 'notice',
				'utm_campaign' => 'christmas-new-year-sale',
				'utm_id'       => 'sokket-site-connector-for-mcp',
				'discount'     => 'XMAS60',
			),
			self::SALE_URL
		);
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( '🎄 Christmas & New Year Sale: 60% OFF every Pro plugin with code XMAS60, until January 3', 'sokket-site-connector-for-mcp' ); ?></strong></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See the Pro plugins', 'sokket-site-connector-for-mcp' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'sokket-site-connector-for-mcp' ); ?></span></a>
				<a class="button" href="<?php echo esc_url( self::hide_url( true ) ); ?>"><?php esc_html_e( 'Remind me later', 'sokket-site-connector-for-mcp' ); ?></a>
				<a class="button-link" style="margin-inline-start:8px;line-height:2.4" href="<?php echo esc_url( self::hide_url() ); ?>"><?php esc_html_e( 'Don\'t show this again', 'sokket-site-connector-for-mcp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Link that hides the notice.
	 *
	 * @since 1.6.2
	 *
	 * @param bool $later True to show it again later, false to hide it for good.
	 * @return string
	 */
	public static function hide_url( $later = false ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'later'  => $later ? '1' : '0',
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * Hide the notice for the current user and go back.
	 *
	 * @since 1.6.2
	 * @return void
	 */
	public function handle_hide() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'sokket-site-connector-for-mcp' ) );
		}

		$later = isset( $_GET['later'] ) && '1' === $_GET['later'];
		self::hide( $later ? time() + self::REMIND_DAYS * DAY_IN_SECONDS : 0 );

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Remember that the current user hid the notice.
	 *
	 * @since 1.6.2
	 *
	 * @param int $until Time it may show again, 0 for never.
	 * @return void
	 */
	public static function hide( $until ) {
		update_user_meta( get_current_user_id(), self::META, array( self::SALE => (int) $until ) );
	}
}
