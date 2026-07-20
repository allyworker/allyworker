<?php
/**
 * Block Editor Queue admin page.
 *
 * Lists pending Gutenberg change batches created by AI agents.
 * Batches are finalized automatically once the user opens the Block Editor
 * Queue page — the browser-side JS runtime handles serialization via iframe.
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\Admin;

use WP_Post;
use AllyWorker\Utils\GutenbergStorage;

/**
 * Class BlockEditorPage
 *
 * @since 1.0.0
 */
final class BlockEditorPage {

	/**
	 * Render the Block Editor Queue admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'allyworker' ) );
		}

		$notices = self::handle_actions();
		$batches = self::get_batches();
		?>
		<div class="wrap allyworker-wrap" id="allyworker-block-editor">
			<div class="allyworker-page-header allyworker-flex">
				<h1 class="allyworker-page-title"><?php esc_html_e( 'Block Editor', 'allyworker' ); ?></h1>
			</div>
			<p class="allyworker-page-description">
				<?php
				// phpcs:disable Generic.Files.LineLength -- long translatable string
				esc_html_e( 'AI agents queue Gutenberg block changes here instead of writing directly to post_content. The browser-side JS finalizer processes each batch automatically — keep this page open in a background tab while an active session is running. You can also open the finalization link for any batch to trigger it manually.', 'allyworker' );
				// phpcs:enable Generic.Files.LineLength
				?>
			</p>

			<?php self::render_notices( $notices ); ?>

			<?php if ( empty( $batches ) ) : ?>
				<div class="allyworker-empty-state">
					<p><?php esc_html_e( 'No pending batches. When an AI agent queues Gutenberg changes, they will appear here.', 'allyworker' ); ?></p>
				</div>
			<?php else : ?>
				<div class="allyworker-queue-table-wrap">
					<table class="wp-list-table widefat fixed striped allyworker-queue-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Batch', 'allyworker' ); ?></th>
								<th><?php esc_html_e( 'Items', 'allyworker' ); ?></th>
								<th><?php esc_html_e( 'Status', 'allyworker' ); ?></th>
								<th><?php esc_html_e( 'Created', 'allyworker' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'allyworker' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $batches as $batch ) : ?>
								<?php self::render_batch_row( $batch ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<div class="allyworker-info-box">
				<h3><?php esc_html_e( 'How it works', 'allyworker' ); ?></h3>
				<ol>
					<li><?php esc_html_e( 'The AI agent calls allyworker/gutenberg-write-content — changes are queued here, not written directly to the post.', 'allyworker' ); ?></li>
					<li><?php // phpcs:disable Generic.Files.LineLength -- long translatable string
						esc_html_e( 'The JS finalizer on this page auto-processes ready batches via a hidden iframe. Keep this tab open in the background during active sessions.', 'allyworker' );
					// phpcs:enable Generic.Files.LineLength
					?></li>
					<li><?php esc_html_e( 'Alternatively, the agent calls allyworker/gutenberg-get-finalization-url and gives you a direct link to trigger finalization manually.', 'allyworker' ); ?></li>
					<li><?php esc_html_e( 'Once finalized the batch is removed from the active queue.', 'allyworker' ); ?></li>
				</ol>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle queue form actions and return any notices.
	 *
	 * @since 1.0.0
	 * @return array{type: string, message: string}[]
	 */
	private static function handle_actions(): array {
		if ( ! isset( $_POST['allyworker_queue_nonce'] ) ) {
			return [];
		}

		check_admin_referer( 'allyworker_queue_action', 'allyworker_queue_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			return [];
		}

		$action   = sanitize_key( wp_unslash( $_POST['queue_action'] ?? '' ) );
		$batch_id = absint( wp_unslash( $_POST['batch_id'] ?? 0 ) );

		switch ( $action ) {
			case 'cancel':
				$result = GutenbergStorage::cancel_batch( $batch_id );
				if ( is_wp_error( $result ) ) {
					return [
						[
							'type'    => 'error',
							'message' => $result->get_error_message(),
						],
					];
				}
				return [
					[
						'type'    => 'success',
						'message' => __( 'Batch cancelled.', 'allyworker' ),
					],
				];

			case 'cancel_all':
				$cancelled = 0;
				foreach ( GutenbergStorage::get_batches( GutenbergStorage::NON_TERMINAL_STATUSES ) as $batch ) {
					if ( ! GutenbergStorage::current_user_can_finalize_batch( $batch ) ) {
						continue;
					}
					$r = GutenbergStorage::cancel_batch( $batch->ID );
					if ( ! is_wp_error( $r ) ) {
						++$cancelled;
					}
				}
				return [
					[
						'type'    => 'success',
						'message' => sprintf(
											/* translators: %d: number of batches cancelled */
							__( '%d batch(es) cancelled.', 'allyworker' ),
							$cancelled
						),
					],
				];
		}

		return [];
	}

	// -------------------------------------------------------------------------
	// Data helpers.
	// -------------------------------------------------------------------------

	/**
	 * Return all non-terminal batches the current user can finalize, as shaped arrays.
	 *
	 * @since 1.0.0
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_batches(): array {
		GutenbergStorage::mark_stale_drafts();
		$posts  = GutenbergStorage::get_batches( null, 50 );
		$result = [];
		foreach ( $posts as $post ) {
			if ( ! GutenbergStorage::current_user_can_finalize_batch( $post ) ) {
				continue;
			}
			$post     = GutenbergStorage::refresh_batch_runtime_state( $post );
			$result[] = GutenbergStorage::shape_batch_summary( $post );
		}
		return $result;
	}

	/**
	 * Render a single batch row in the queue table.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $batch Shaped batch summary array.
	 * @return void
	 */
	private static function render_batch_row( array $batch ): void {
		$batch_id     = (int) ( $batch['batch_id'] ?? 0 );
		$label        = (string) ( $batch['label'] ?? '' );
		$agent_label  = (string) ( $batch['agent_label'] ?? '' );
		$item_count   = (int) ( $batch['item_count'] ?? 0 );
		$status       = (string) ( $batch['status'] ?? 'draft' );
		$created_at   = (string) ( $batch['created_at'] ?? '' );
		$finalize_url = (string) ( $batch['finalization_url'] ?? '' );
		$last_error   = (string) ( $batch['last_error'] ?? '' );

		$created_ts = '' !== $created_at ? strtotime( $created_at ) : 0;

		$status_labels = [
			GutenbergStorage::STATUS_DRAFT      => __( 'Draft', 'allyworker' ),
			GutenbergStorage::STATUS_READY      => __( 'Ready', 'allyworker' ),
			GutenbergStorage::STATUS_RUNNING    => __( 'Finalizing…', 'allyworker' ),
			GutenbergStorage::STATUS_PREPARED   => __( 'Prepared', 'allyworker' ),
			GutenbergStorage::STATUS_FINALIZED  => __( 'Finalized', 'allyworker' ),
			GutenbergStorage::STATUS_FAILED     => __( 'Failed', 'allyworker' ),
			GutenbergStorage::STATUS_CONFLICTED => __( 'Conflicted', 'allyworker' ),
			GutenbergStorage::STATUS_CANCELED   => __( 'Cancelled', 'allyworker' ),
			GutenbergStorage::STATUS_STALE      => __( 'Stale', 'allyworker' ),
		];
		?>
		<tr>
			<td>
				<strong><?php echo esc_html( '' !== $label ? $label : sprintf( '#%d', $batch_id ) ); ?></strong>
				<?php if ( '' !== $agent_label && 'the originating agent' !== $agent_label ) : ?>
					<br><span style="color:#777;font-size:.8125rem;"><?php echo esc_html( $agent_label ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $last_error ) : ?>
					<br><span style="color:#d63638;font-size:.8125rem;" title="<?php echo esc_attr( $last_error ); ?>">
						<?php esc_html_e( 'Error (hover for details)', 'allyworker' ); ?>
					</span>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( (string) $item_count ); ?></td>
			<td>
				<span class="allyworker-status allyworker-status--<?php echo esc_attr( $status ); ?>">
					<?php echo esc_html( $status_labels[ $status ] ?? $status ); ?>
				</span>
			</td>
			<td>
				<?php
				echo $created_ts
					? esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $created_ts ) )
					: esc_html( $created_at );
				?>
			</td>
			<td>
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<?php if ( '' !== $finalize_url && ! in_array( $status, GutenbergStorage::TERMINAL_STATUSES, true ) ) : ?>
						<a href="<?php echo esc_url( $finalize_url ); ?>"
							target="_blank"
							class="button button-small button-primary">
							<?php esc_html_e( 'Finalize in editor', 'allyworker' ); ?>
						</a>
					<?php endif; ?>
					<?php if ( ! in_array( $status, GutenbergStorage::TERMINAL_STATUSES, true ) ) : ?>
						<form method="post" action="">
							<?php wp_nonce_field( 'allyworker_queue_action', 'allyworker_queue_nonce' ); ?>
							<input type="hidden" name="queue_action" value="cancel">
							<input type="hidden" name="batch_id"     value="<?php echo esc_attr( (string) $batch_id ); ?>">
							<button type="submit" class="button button-small button-link-delete"
									onclick="return confirm('<?php echo esc_js( __( 'Cancel this batch?', 'allyworker' ) ); ?>')">
								<?php esc_html_e( 'Cancel', 'allyworker' ); ?>
							</button>
						</form>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render admin notice divs from a list of notices.
	 *
	 * @since 1.0.0
	 * @param array{type: string, message: string}[] $notices
	 * @return void
	 */
	private static function render_notices( array $notices ): void {
		foreach ( $notices as $notice ) {
			$type = in_array( $notice['type'], [ 'success', 'error', 'warning', 'info' ], true ) ? $notice['type'] : 'info';
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $type ),
				esc_html( $notice['message'] )
			);
		}
	}
}
