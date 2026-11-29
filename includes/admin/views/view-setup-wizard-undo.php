<?php
/**
 * ARN Utilities → Setup: what Undo setup brings back and what it moves to the Trash,
 * in the undo window and on the undo screen (without JavaScript). Each part it can
 * still undo has its lines; a finished setup with both parts left has a box for
 * each (both ticked), which the undo form sends (form attribute).
 *
 * @var array $arnsmesu_undo_lines ARNSMESU_Setup_Wizard::undo_lines(): intro, parts, choose and outro.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $arnsmesu_undo_lines ) {
	return;
}
?>
<p><?php echo esc_html( $arnsmesu_undo_lines['intro'] ); ?></p>
<?php if ( $arnsmesu_undo_lines['choose'] ) : ?>
	<fieldset class="arnsmesu-setup__undo-parts">
		<legend class="screen-reader-text"><?php esc_html_e( 'What to undo', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
		<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Setup_Wizard::UNDO_FIELD . '_choice' ); ?>" value="1" form="arnsmesu-setup-undo-form">
		<?php foreach ( $arnsmesu_undo_lines['parts'] as $arnsmesu_undo_part => $arnsmesu_undo_group ) : ?>
			<label class="arnsmesu-setup__check">
				<input class="screen-reader-text" type="checkbox" name="<?php echo esc_attr( ARNSMESU_Setup_Wizard::UNDO_FIELD ); ?>[]" value="<?php echo esc_attr( $arnsmesu_undo_part ); ?>" form="arnsmesu-setup-undo-form" checked>
				<span class="arnsmesu-setup__box" aria-hidden="true"></span>
				<strong><?php echo esc_html( $arnsmesu_undo_group['title'] ); ?></strong>
			</label>
			<ul class="arnsmesu-setup__undo-list">
				<?php foreach ( $arnsmesu_undo_group['lines'] as $arnsmesu_undo_line ) : ?>
					<li><?php echo esc_html( $arnsmesu_undo_line ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>
	</fieldset>
<?php else : ?>
	<ul class="arnsmesu-setup__undo-list">
		<?php foreach ( $arnsmesu_undo_lines['parts'] as $arnsmesu_undo_group ) : ?>
			<?php foreach ( $arnsmesu_undo_group['lines'] as $arnsmesu_undo_line ) : ?>
				<li><?php echo esc_html( $arnsmesu_undo_line ); ?></li>
			<?php endforeach; ?>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
<p><?php echo esc_html( $arnsmesu_undo_lines['outro'] ); ?></p>
