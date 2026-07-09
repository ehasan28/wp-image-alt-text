<?php
/**
 * Activity Log tab view — recent applied changes with the previous value.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

// This template is included from within OIAT_Admin_Page::render(); its
// variables are method-scoped, not global.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$rows = oiat()->logger->all();
?>

<div class="oiat-card">
	<div class="oiat-log-head">
		<div>
			<h2><?php esc_html_e( 'Activity Log', 'onylogy-image-alt-text' ); ?></h2>
			<p class="oiat-muted"><?php esc_html_e( 'The most recent alt-text changes the plugin applied. Revert restores the previous value.', 'onylogy-image-alt-text' ); ?></p>
		</div>
		<?php if ( ! empty( $rows ) ) : ?>
			<button type="button" class="button oiat-clear-log" id="oiat-clear-log"><?php esc_html_e( 'Clear log', 'onylogy-image-alt-text' ); ?></button>
		<?php endif; ?>
	</div>

	<?php if ( empty( $rows ) ) : ?>
		<p><?php esc_html_e( 'No changes recorded yet.', 'onylogy-image-alt-text' ); ?></p>
	<?php else : ?>
		<table class="widefat striped oiat-log-table">
			<thead>
				<tr>
					<th class="oiat-log-thumb-col"></th>
					<th><?php esc_html_e( 'Image', 'onylogy-image-alt-text' ); ?></th>
					<th><?php esc_html_e( 'Field', 'onylogy-image-alt-text' ); ?></th>
					<th><?php esc_html_e( 'New value', 'onylogy-image-alt-text' ); ?></th>
					<th><?php esc_html_e( 'Previous', 'onylogy-image-alt-text' ); ?></th>
					<th><?php esc_html_e( 'When', 'onylogy-image-alt-text' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$thumb   = wp_get_attachment_image_url( (int) $row['id'], 'thumbnail' );
					$fieldnm = isset( $row['field'] ) ? $row['field'] : 'alt';
					?>
					<tr>
						<td class="oiat-log-thumb-col">
							<a href="<?php echo esc_url( (string) get_edit_post_link( $row['id'] ) ); ?>">
								<?php if ( $thumb ) : ?>
									<img class="oiat-thumb" src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" />
								<?php else : ?>
									<span class="oiat-thumb oiat-thumb-missing" aria-hidden="true"></span>
								<?php endif; ?>
							</a>
						</td>
						<td>
							<a href="<?php echo esc_url( (string) get_edit_post_link( $row['id'] ) ); ?>">
								<?php echo esc_html( get_the_title( $row['id'] ) ? get_the_title( $row['id'] ) : '#' . (int) $row['id'] ); ?>
							</a>
						</td>
						<td><span class="oiat-result-field"><?php echo esc_html( ucfirst( $fieldnm ) ); ?></span></td>
						<td class="oiat-log-new"><?php echo esc_html( $row['new'] ); ?></td>
						<td class="oiat-muted"><?php echo $row['old'] ? esc_html( $row['old'] ) : '<em>' . esc_html__( '(empty)', 'onylogy-image-alt-text' ) . '</em>'; ?></td>
						<td class="oiat-muted"><?php echo esc_html( human_time_diff( (int) $row['time'], time() ) ); ?> <?php esc_html_e( 'ago', 'onylogy-image-alt-text' ); ?></td>
						<td>
							<button
								type="button"
								class="button oiat-revert"
								data-id="<?php echo esc_attr( (int) $row['id'] ); ?>"
								data-field="<?php echo esc_attr( $row['field'] ); ?>"
								data-old="<?php echo esc_attr( $row['old'] ); ?>"
							><?php esc_html_e( 'Revert', 'onylogy-image-alt-text' ); ?></button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
