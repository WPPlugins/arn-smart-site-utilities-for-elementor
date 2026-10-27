<?php
/**
 * ARN Utilities → Setup: what Undo setup brings back and what it moves to the
 * Trash, in the undo window and on the undo screen (without JavaScript).
 *
 * @var string[] $arnsmesu_undo_lines ARNSMESU_Setup_Wizard::undo_lines(): "intro" and the list.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_undo_intro = isset( $arnsmesu_undo_lines['intro'] ) ? $arnsmesu_undo_lines['intro'] : '';
unset( $arnsmesu_undo_lines['intro'] );
?>
<?php if ( '' !== $arnsmesu_undo_intro ) : ?>
	<p><?php echo esc_html( $arnsmesu_undo_intro ); ?></p>
<?php endif; ?>
<?php if ( $arnsmesu_undo_lines ) : ?>
	<ul class="arnsmesu-setup__undo-list">
		<?php foreach ( $arnsmesu_undo_lines as $arnsmesu_undo_line ) : ?>
			<li><?php echo esc_html( $arnsmesu_undo_line ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
