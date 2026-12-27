<?php
/**
 * One waiting call: what it would change, with approve and reject.
 *
 * @package SOKKET
 *
 * @var array|null $call              Waiting call.
 * @var array|null $tool              Tool definition, null when it is not registered any more.
 * @var array      $preview           What it would do, see Preview::build().
 * @var string     $refusal           Why it can't be approved, or empty.
 * @var array      $connection_labels Connection key => name.
 */

use SOKKET\Admin\ApprovalsScreen;
use SOKKET\Admin\ChangeView;
use SOKKET\Approvals\Approvals;

defined( 'ABSPATH' ) || exit;
?>
<div class="sokket-section">
	<p><a href="<?php echo esc_url( Approvals::url() ); ?>">&larr; <?php esc_html_e( 'All waiting calls', 'sokket-site-connector-for-mcp' ); ?></a></p>

	<?php if ( ! $call ) : ?>
		<h2><?php esc_html_e( 'Not waiting any more', 'sokket-site-connector-for-mcp' ); ?></h2>
		<p><?php esc_html_e( 'Somebody decided on this call already, or it expired. An approved call is listed under Logs.', 'sokket-site-connector-for-mcp' ); ?></p>
</div>
		<?php
		return;
	endif;

	$sokket_user = get_userdata( $call['user_id'] );
	?>
	<h2>
		<code><?php echo esc_html( $call['tool'] ); ?></code>
		<?php if ( ! empty( $tool['is_destructive'] ) ) : ?>
			<span class="sokket-badge sokket-badge-destructive"><?php esc_html_e( 'overwrites or deletes', 'sokket-site-connector-for-mcp' ); ?></span>
		<?php endif; ?>
		<?php if ( ! empty( $tool['sensitive'] ) ) : ?>
			<span class="sokket-badge sokket-badge-sensitive"><?php esc_html_e( 'personal data', 'sokket-site-connector-for-mcp' ); ?></span>
		<?php endif; ?>
	</h2>
	<?php if ( '' !== $preview['subject'] ) : ?>
		<p class="sokket-approval__subject">
			<?php if ( '' !== $preview['link'] ) : ?>
				<a href="<?php echo esc_url( $preview['link'] ); ?>"><?php echo esc_html( $preview['subject'] ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $preview['subject'] ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<p class="description">
		<?php
		printf(
			/* translators: 1: connection name, 2: user name, 3: date and time, 4: date and time. */
			esc_html__( 'Asked by %1$s on %3$s UTC. It would run as %2$s. Expires on %4$s UTC.', 'sokket-site-connector-for-mcp' ),
			esc_html( ChangeView::connection( $call['connection'], $connection_labels ) ),
			esc_html( $sokket_user ? $sokket_user->user_login : '—' ),
			esc_html( $call['created_at'] ),
			esc_html( $call['expires_at'] )
		);
		?>
	</p>
</div>

<?php foreach ( $preview['fields'] as $sokket_field ) : ?>
	<div class="sokket-section sokket-change">
		<h3><?php echo esc_html( $sokket_field['label'] ); ?></h3>
		<?php if ( isset( $sokket_field['image'] ) ) : ?>
			<img class="sokket-approval__image" src="<?php echo esc_url( $sokket_field['image'], array( 'data' ) ); ?>" alt="<?php esc_attr_e( 'The picture to upload', 'sokket-site-connector-for-mcp' ); ?>" />
		<?php elseif ( ! isset( $sokket_field['old'] ) ) : ?>
			<pre class="sokket-approval__value"><?php echo '' === $sokket_field['new'] ? esc_html__( '(empty)', 'sokket-site-connector-for-mcp' ) : esc_html( $sokket_field['new'] ); ?></pre>
		<?php elseif ( $sokket_field['old'] === $sokket_field['new'] ) : ?>
			<p><?php esc_html_e( 'Stays as it is:', 'sokket-site-connector-for-mcp' ); ?></p>
			<pre class="sokket-approval__value"><?php echo esc_html( $sokket_field['new'] ); ?></pre>
		<?php elseif ( max( strlen( $sokket_field['old'] ), strlen( $sokket_field['new'] ) ) > ChangeView::MAX_LENGTH ) : ?>
			<p><?php esc_html_e( 'Too long to compare here. This is the new value:', 'sokket-site-connector-for-mcp' ); ?></p>
			<pre class="sokket-approval__value"><?php echo esc_html( $sokket_field['new'] ); ?></pre>
		<?php else : ?>
			<div class="sokket-diff">
				<?php echo wp_kses( ChangeView::diff( '', $sokket_field['old'], $sokket_field['new'] ), ChangeView::diff_tags() ); ?>
			</div>
		<?php endif; ?>
	</div>
<?php endforeach; ?>

<div class="sokket-section">
	<h2><?php esc_html_e( 'Your decision', 'sokket-site-connector-for-mcp' ); ?></h2>

	<?php if ( '' !== $refusal ) : ?>
		<div class="sokket-conflict">
			<p><strong><?php esc_html_e( 'This call can’t run any more:', 'sokket-site-connector-for-mcp' ); ?></strong> <?php echo esc_html( $refusal ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'sokket_decide_' . $call['id'] ); ?>
		<input type="hidden" name="action" value="sokket_decide" />
		<input type="hidden" name="sokket_pending" value="<?php echo esc_attr( (string) $call['id'] ); ?>" />
		<input type="hidden" name="sokket_seen" value="<?php echo esc_attr( $preview['fingerprint'] ); ?>" />

		<p>
			<label for="sokket_note"><?php esc_html_e( 'Note for the agent (optional)', 'sokket-site-connector-for-mcp' ); ?></label><br />
			<textarea id="sokket_note" name="sokket_note" rows="2" class="large-text" maxlength="<?php echo esc_attr( (string) ApprovalsScreen::MAX_NOTE ); ?>"></textarea>
		</p>
		<p>
			<button type="submit" name="sokket_decision" value="approve" class="button button-primary" <?php disabled( '' !== $refusal ); ?>><?php esc_html_e( 'Approve and run', 'sokket-site-connector-for-mcp' ); ?></button>
			<button type="submit" name="sokket_decision" value="reject" class="button"><?php esc_html_e( 'Reject', 'sokket-site-connector-for-mcp' ); ?></button>
		</p>
	</form>
</div>
