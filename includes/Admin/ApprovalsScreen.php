<?php
/**
 * Approvals screen.
 *
 * @package SOKKET
 */

namespace SOKKET\Admin;

use SOKKET\Approvals\Approvals;
use SOKKET\Approvals\PendingStore;
use SOKKET\Mcp\Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lets an administrator approve or reject waiting calls, and tells them that
 * there are some.
 *
 * @since 1.9.0
 */
final class ApprovalsScreen {

	/**
	 * Calls listed at once.
	 */
	const PER_PAGE = 50;

	/**
	 * Longest note kept, in characters.
	 */
	const MAX_NOTE = 500;

	/**
	 * Number of waiting calls, counted once per request.
	 *
	 * @var int|null
	 */
	private static $waiting = null;

	/**
	 * Storage.
	 *
	 * @var PendingStore
	 */
	private $store;

	/**
	 * Approvals.
	 *
	 * @var Approvals
	 */
	private $approvals;

	/**
	 * Server that runs approved calls.
	 *
	 * @var Server
	 */
	private $server;

	/**
	 * Constructor.
	 *
	 * @param PendingStore $store     Storage.
	 * @param Approvals    $approvals Approvals.
	 * @param Server       $server    Server.
	 */
	public function __construct( PendingStore $store, Approvals $approvals, Server $server ) {
		$this->store     = $store;
		$this->approvals = $approvals;
		$this->server    = $server;
	}

	/**
	 * Register hooks.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function init() {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_post_sokket_decide', array( $this, 'handle_decide' ) );
		add_action( 'sokket_render_approvals', array( $this, 'render' ) );
	}

	/**
	 * Number of waiting calls.
	 *
	 * @since 1.9.0
	 * @return int
	 */
	public static function waiting() {
		if ( null === self::$waiting ) {
			self::$waiting = current_user_can( 'manage_options' ) ? ( new PendingStore() )->count() : 0;
		}

		return self::$waiting;
	}

	/**
	 * Tell administrators that calls are waiting.
	 *
	 * Shown on the WordPress dashboard and on the plugin's screens. It goes away
	 * by itself once every call is decided.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function render_notice() {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, array_merge( array( 'dashboard' ), Admin::get_screen_ids() ), true ) || ! self::waiting() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the screen lists the calls itself.
		if ( isset( $_GET['page'] ) && Admin::APPROVALS_SLUG === $_GET['page'] ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Sokket:', 'sokket-site-connector-for-mcp' ); ?></strong>
				<?php
				/* translators: %d: number of calls. */
				echo esc_html( sprintf( _n( '%d change by an AI client waits for your approval.', '%d changes by AI clients wait for your approval.', self::waiting(), 'sokket-site-connector-for-mcp' ), self::waiting() ) );
				?>
				<a href="<?php echo esc_url( Approvals::url() ); ?>"><?php esc_html_e( 'Review', 'sokket-site-connector-for-mcp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the list, or one call.
	 *
	 * @since 1.9.0
	 *
	 * @param array $connection_labels Connection key => name.
	 * @return void
	 */
	public function render( $connection_labels ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Used by the views.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection of the call to show.
		$id = isset( $_GET['pending'] ) ? absint( wp_unslash( $_GET['pending'] ) ) : 0;

		if ( $id ) {
			$call = $this->store->get( $id );

			if ( $call ) {
				$tool    = $this->approvals->tool( $call );
				$preview = $this->approvals->preview( $call );
				$refusal = $this->approvals->refusal( $call );
			}

			require SOKKET_PLUGIN_DIR . 'includes/Admin/views/partials/approval-detail.php';
			return;
		}

		$calls = $this->store->all( self::PER_PAGE );
		$total = $this->store->count();

		require SOKKET_PLUGIN_DIR . 'includes/Admin/views/partials/approval-list.php';
	}

	/**
	 * Approve or reject a call.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function handle_decide() {
		$id = isset( $_POST['sokket_pending'] ) ? absint( wp_unslash( $_POST['sokket_pending'] ) ) : 0;
		check_admin_referer( 'sokket_decide_' . $id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'sokket-site-connector-for-mcp' ) );
		}

		$decision = isset( $_POST['sokket_decision'] ) ? sanitize_key( wp_unslash( $_POST['sokket_decision'] ) ) : '';
		$seen     = isset( $_POST['sokket_seen'] ) ? sanitize_key( wp_unslash( $_POST['sokket_seen'] ) ) : '';
		$note     = isset( $_POST['sokket_note'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['sokket_note'] ) ), 0, self::MAX_NOTE ) : '';
		$back     = Approvals::url();

		if ( 'approve' === $decision ) {
			$done = $this->approvals->approve( $id, $seen, $note, $this->server );

			if ( is_wp_error( $done ) ) {
				Admin::hold_message( $done->get_error_message(), 'error' );
				$back = 'sokket_pending_gone' === $done->get_error_code() ? $back : Approvals::url( $id );
			} elseif ( 'failed' === $done['status'] ) {
				/* translators: %s: error message. */
				Admin::hold_message( sprintf( __( 'You approved the call, but it failed: %s', 'sokket-site-connector-for-mcp' ), $done['error'] ), 'error' );
			} else {
				Admin::hold_message(
					$done['change_id']
						/* translators: %d: change id. */
						? sprintf( __( 'Approved and done. It is change #%d under Logs → Changes, where you can revert it.', 'sokket-site-connector-for-mcp' ), $done['change_id'] )
						: __( 'Approved and done.', 'sokket-site-connector-for-mcp' ),
					'success'
				);
			}
		} elseif ( 'reject' === $decision ) {
			$done = $this->approvals->reject( $id, $note );

			Admin::hold_message( is_wp_error( $done ) ? $done->get_error_message() : __( 'Rejected. Nothing was changed.', 'sokket-site-connector-for-mcp' ), is_wp_error( $done ) ? 'error' : 'success' );
		}

		wp_safe_redirect( add_query_arg( 'notice', 'held', $back ) );
		exit;
	}
}
