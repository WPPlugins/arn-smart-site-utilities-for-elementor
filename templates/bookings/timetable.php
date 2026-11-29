<?php
/**
 * Bookings: the class timetable (ARNSMESU_Bookings_Timetable::output()).
 *
 * The week view draws this week and next week; next week is hidden until its button
 * is pressed. Where the timetable is narrow, the stylesheet shows the day tabs and the
 * chosen day only; where it is wide, seven day columns. The week buttons, the filter
 * and the tabs work with assets/js/bookings-timetable.js; without JavaScript the
 * stylesheet (its "scripting: none" rules) lists both weeks, every day under the other.
 * The today view lists today's next sessions and the link to the full timetable.
 *
 * Every session is a button that opens the dialog (filled by the script from the
 * session's data attributes). Its accessible name is the screen-reader text of the
 * row; the visible parts are hidden from assistive technology.
 *
 * @var array $arnsmesu_timetable id, view, texts, today, weeks (title, days, selected, count),
 *                                sessions (today view), classes, link, notice.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id    = $arnsmesu_timetable['id'];
$arnsmesu_texts = $arnsmesu_timetable['texts'];

// The texts the script needs to redraw a session and fill the dialog.
$arnsmesu_script_texts = array(
	'spaces'    => $arnsmesu_texts['spaces'],
	'spacesOne' => $arnsmesu_texts['spaces_one'],
	'full'      => $arnsmesu_texts['full_text'],
	'past'      => $arnsmesu_texts['past_text'],
	'empty'     => 'today' === $arnsmesu_timetable['view'] ? $arnsmesu_texts['empty_today'] : $arnsmesu_texts['empty'],
);

// The link of the today view opens as the widget's link control says.
$arnsmesu_link = $arnsmesu_timetable['link'];
$arnsmesu_rel  = trim( ( $arnsmesu_link['external'] ? 'noopener ' : '' ) . ( $arnsmesu_link['nofollow'] ? 'nofollow' : '' ) );

/**
 * Prints one session: a list item with its data and the button that opens the dialog.
 *
 * @param array $session Session of ARNSMESU_Bookings_Timetable::display().
 */
$arnsmesu_session_item = static function ( array $session ) use ( $arnsmesu_id, $arnsmesu_texts ) {
	?>
	<li class="arnsmesu-timetable__item<?php echo 'past' === $session['state'] ? ' is-past' : ''; ?>"
		data-session="<?php echo esc_attr( (string) $session['id'] ); ?>"
		data-class="<?php echo esc_attr( (string) $session['service'] ); ?>"
		data-state="<?php echo esc_attr( $session['state'] ); ?>"
		data-seats="<?php echo esc_attr( (string) $session['seats'] ); ?>"
		data-book="<?php echo $session['book'] ? '1' : ''; ?>"
		data-url="<?php echo esc_url( $session['url'] ); ?>"
		data-pay="<?php echo $session['pay'] ? '1' : ''; ?>"
		data-title="<?php echo esc_attr( $session['class'] ); ?>"
		data-when="<?php echo esc_attr( $session['when'] ); ?>"
		data-sr-text="<?php echo esc_attr( $session['sr'] ); ?>">
		<button type="button" class="arnsmesu-timetable__session" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $arnsmesu_id . '-dialog' ); ?>">
			<span class="arnsmesu-timetable__sr" data-sr><?php echo esc_html( ARNSMESU_Bookings_Timetable::screen_reader_text( $session, $arnsmesu_texts ) ); ?></span>
			<span class="arnsmesu-timetable__time" aria-hidden="true"><?php echo esc_html( $session['time'] ); ?></span>
			<span class="arnsmesu-timetable__class" aria-hidden="true"><?php echo esc_html( $session['class'] ); ?></span>
			<span class="arnsmesu-timetable__tags" aria-hidden="true">
				<span class="arnsmesu-timetable__chip is-<?php echo esc_attr( $session['state'] ); ?>" data-chip><?php echo esc_html( ARNSMESU_Bookings_Timetable::state_text( $session, $arnsmesu_texts ) ); ?></span>
			</span>
		</button>
	</li>
	<?php
};
?>
<div class="arnsmesu-timetable arnsmesu-timetable--<?php echo esc_attr( $arnsmesu_timetable['view'] ); ?>" id="<?php echo esc_attr( $arnsmesu_id ); ?>" data-view="<?php echo esc_attr( $arnsmesu_timetable['view'] ); ?>" data-texts="<?php echo esc_attr( (string) wp_json_encode( $arnsmesu_script_texts ) ); ?>">
	<?php if ( '' !== $arnsmesu_timetable['notice'] ) : ?>
		<p class="arnsmesu-timetable__notice"><?php echo esc_html( $arnsmesu_timetable['notice'] ); ?></p>
	<?php endif; ?>

	<div class="arnsmesu-timetable__frame">
		<?php if ( 'today' === $arnsmesu_timetable['view'] ) : ?>
			<ul class="arnsmesu-timetable__list arnsmesu-timetable__list--today">
				<?php foreach ( $arnsmesu_timetable['sessions'] as $arnsmesu_session ) : ?>
					<?php $arnsmesu_session_item( $arnsmesu_session ); ?>
				<?php endforeach; ?>
			</ul>
			<p class="arnsmesu-timetable__empty" role="status" data-empty><?php echo $arnsmesu_timetable['sessions'] ? '' : esc_html( $arnsmesu_texts['empty_today'] ); ?></p>
			<?php if ( '' !== $arnsmesu_link['url'] ) : ?>
				<p class="arnsmesu-timetable__more">
					<a class="arnsmesu-timetable__more-link" href="<?php echo esc_url( $arnsmesu_link['url'] ); ?>"<?php echo $arnsmesu_link['external'] ? ' target="_blank"' : ''; ?><?php echo '' !== $arnsmesu_rel ? ' rel="' . esc_attr( $arnsmesu_rel ) . '"' : ''; ?>><?php echo esc_html( $arnsmesu_link['text'] ); ?></a>
				</p>
			<?php endif; ?>
		<?php else : ?>
			<div class="arnsmesu-timetable__bar" data-bar>
				<div class="arnsmesu-timetable__weeks">
					<?php foreach ( $arnsmesu_timetable['weeks'] as $arnsmesu_index => $arnsmesu_week ) : ?>
						<button type="button" class="arnsmesu-timetable__week-button" aria-pressed="<?php echo 0 === $arnsmesu_index ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $arnsmesu_id . '-week-' . $arnsmesu_index ); ?>" data-week-button="<?php echo esc_attr( (string) $arnsmesu_index ); ?>"><?php echo esc_html( $arnsmesu_week['title'] ); ?></button>
					<?php endforeach; ?>
				</div>
				<?php if ( count( $arnsmesu_timetable['classes'] ) > 1 ) : ?>
					<div class="arnsmesu-timetable__filters">
						<div class="arnsmesu-timetable__filter">
							<label class="arnsmesu-timetable__label" for="<?php echo esc_attr( $arnsmesu_id . '-class' ); ?>"><?php echo esc_html( $arnsmesu_texts['class_filter_label'] ); ?></label>
							<select class="arnsmesu-timetable__select" id="<?php echo esc_attr( $arnsmesu_id . '-class' ); ?>" data-filter="class">
								<option value=""><?php echo esc_html( $arnsmesu_texts['all_classes'] ); ?></option>
								<?php foreach ( $arnsmesu_timetable['classes'] as $arnsmesu_value => $arnsmesu_name ) : ?>
									<option value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>"><?php echo esc_html( $arnsmesu_name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<?php foreach ( $arnsmesu_timetable['weeks'] as $arnsmesu_index => $arnsmesu_week ) : ?>
				<?php $arnsmesu_week_id = $arnsmesu_id . '-week-' . $arnsmesu_index; ?>
				<section class="arnsmesu-timetable__week" id="<?php echo esc_attr( $arnsmesu_week_id ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_week_id . '-title' ); ?>" data-week="<?php echo esc_attr( (string) $arnsmesu_index ); ?>"<?php echo 0 === $arnsmesu_index ? '' : ' hidden'; ?>>
					<h3 class="arnsmesu-timetable__week-title" id="<?php echo esc_attr( $arnsmesu_week_id . '-title' ); ?>"><?php echo esc_html( $arnsmesu_week['title'] ); ?></h3>

					<div class="arnsmesu-timetable__tabs" role="tablist" aria-labelledby="<?php echo esc_attr( $arnsmesu_week_id . '-title' ); ?>" data-tabs>
						<?php foreach ( $arnsmesu_week['days'] as $arnsmesu_number => $arnsmesu_day ) : ?>
							<?php $arnsmesu_selected = $arnsmesu_week['selected'] === $arnsmesu_day['date']; ?>
							<button type="button" role="tab" class="arnsmesu-timetable__tab<?php echo $arnsmesu_timetable['today'] === $arnsmesu_day['date'] ? ' is-today' : ''; ?>" id="<?php echo esc_attr( $arnsmesu_week_id . '-tab-' . $arnsmesu_number ); ?>" aria-controls="<?php echo esc_attr( $arnsmesu_week_id . '-day-' . $arnsmesu_number ); ?>" aria-selected="<?php echo $arnsmesu_selected ? 'true' : 'false'; ?>" tabindex="<?php echo $arnsmesu_selected ? '0' : '-1'; ?>" data-tab="<?php echo esc_attr( $arnsmesu_day['date'] ); ?>">
								<span class="arnsmesu-timetable__tab-day"><?php echo esc_html( $arnsmesu_day['short'] ); ?></span>
								<span class="arnsmesu-timetable__tab-date"><?php echo esc_html( $arnsmesu_day['number'] ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>

					<div class="arnsmesu-timetable__days">
						<?php foreach ( $arnsmesu_week['days'] as $arnsmesu_number => $arnsmesu_day ) : ?>
							<?php
							$arnsmesu_classes = 'arnsmesu-timetable__day';
							if ( $arnsmesu_week['selected'] === $arnsmesu_day['date'] ) {
								$arnsmesu_classes .= ' is-selected';
							}
							if ( $arnsmesu_timetable['today'] === $arnsmesu_day['date'] ) {
								$arnsmesu_classes .= ' is-today';
							}
							?>
							<section class="<?php echo esc_attr( $arnsmesu_classes ); ?>" id="<?php echo esc_attr( $arnsmesu_week_id . '-day-' . $arnsmesu_number ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_week_id . '-head-' . $arnsmesu_number ); ?>" data-day="<?php echo esc_attr( $arnsmesu_day['date'] ); ?>">
								<h4 class="arnsmesu-timetable__day-title" id="<?php echo esc_attr( $arnsmesu_week_id . '-head-' . $arnsmesu_number ); ?>">
									<?php echo esc_html( $arnsmesu_day['title'] ); ?>
									<span class="arnsmesu-timetable__day-date"><?php echo esc_html( $arnsmesu_day['label'] ); ?></span>
								</h4>
								<ul class="arnsmesu-timetable__list">
									<?php foreach ( $arnsmesu_day['sessions'] as $arnsmesu_session ) : ?>
										<?php $arnsmesu_session_item( $arnsmesu_session ); ?>
									<?php endforeach; ?>
								</ul>
								<p class="arnsmesu-timetable__none" data-none<?php echo $arnsmesu_day['sessions'] ? ' hidden' : ''; ?>><?php echo esc_html( $arnsmesu_texts['empty_day'] ); ?></p>
							</section>
						<?php endforeach; ?>
					</div>

					<p class="arnsmesu-timetable__empty" role="status" data-empty><?php echo $arnsmesu_week['count'] ? '' : esc_html( $arnsmesu_texts['empty'] ); ?></p>
				</section>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<dialog class="arnsmesu-timetable__dialog" id="<?php echo esc_attr( $arnsmesu_id . '-dialog' ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_id . '-dialog-title' ); ?>" data-dialog>
		<div class="arnsmesu-timetable__dialog-body">
			<h2 class="arnsmesu-timetable__dialog-title" id="<?php echo esc_attr( $arnsmesu_id . '-dialog-title' ); ?>" data-dialog-title></h2>
			<p class="arnsmesu-timetable__dialog-when" data-dialog-when></p>
			<p class="arnsmesu-timetable__dialog-tags">
				<span class="arnsmesu-timetable__chip" data-dialog-chip></span>
			</p>
			<p class="arnsmesu-timetable__dialog-note" data-dialog-pay hidden><?php echo esc_html( $arnsmesu_texts['dialog_payment'] ); ?></p>
			<p class="arnsmesu-timetable__dialog-note" data-dialog-closed hidden><?php echo esc_html( $arnsmesu_texts['closed_text'] ); ?></p>
			<div class="arnsmesu-timetable__dialog-actions">
				<a class="arnsmesu-timetable__book" href="#" data-dialog-book hidden><?php echo esc_html( $arnsmesu_texts['dialog_button'] ); ?></a>
				<button type="button" class="arnsmesu-timetable__close" data-dialog-close><?php echo esc_html( $arnsmesu_texts['close_text'] ); ?></button>
			</div>
		</div>
	</dialog>
</div>
