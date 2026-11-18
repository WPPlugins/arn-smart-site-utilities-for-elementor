<?php
/**
 * Corrections and updates of news posts (VDX-F-045): time-stamped notes an
 * editor adds to a post ("Correction" or "Update").
 *
 * - Editor: the "Corrections and updates" box of the post screen adds a note
 *   when the post is saved and removes the ticked ones. The notes are kept in
 *   the post meta that ARN Smart Vendix reads (META, newest first; the time of
 *   the newest note also in TIME_META), so they stay when it takes over.
 * - Post page: the notes in a box after the post content.
 * - Search engines: the time of the newest note is the dateModified of the
 *   post's schema (arnsmesu_schema_graph).
 * - [arnsmesu_corrections]: a page of the latest notes of every post.
 *
 * It runs while the News Widgets switch is on (ARNSMESU_News::init()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_News_Notes {

	/** Post meta shared with ARN Smart Vendix. */
	const META      = '_arnvx_news_notes';
	const TIME_META = '_arnvx_news_note_time';

	const NONCE     = 'arnsmesu_news_notes';
	const SHORTCODE = 'arnsmesu_corrections';

	/** Kinds of notes. */
	const TYPES = array( 'correction', 'update' );

	/** At most this many notes per post, and characters per note. */
	const MAX_NOTES = 50;
	const MAX_TEXT  = 1000;

	/** Post types with notes. */
	const POST_TYPES = array( 'post' );

	/** @var bool Whether the box was printed on this page. */
	private static $printed = false;

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'arnsmesu_schema_graph', array( __CLASS__, 'schema' ), 20, 2 );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
			add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
			return;
		}
		add_action( 'wp', array( __CLASS__, 'route' ) );
	}

	/** Type labels. */
	public static function labels() {
		return array(
			'correction' => __( 'Correction', 'arn-smart-site-utilities-for-elementor' ),
			'update'     => __( 'Update', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The notes of a post, newest first; each: id, type, time (Unix), text.
	 *
	 * @param int $post_id Post.
	 * @return array[]
	 */
	public static function notes( $post_id ) {
		return self::clean( get_post_meta( (int) $post_id, self::META, true ) );
	}

	/** The time of the newest note of a post (Unix), 0 without notes. */
	public static function latest( $post_id ) {
		$notes = self::notes( $post_id );
		return $notes ? (int) $notes[0]['time'] : 0;
	}

	/**
	 * Valid notes, newest first, at most MAX_NOTES.
	 *
	 * @param mixed $raw Stored or built notes.
	 * @return array[]
	 */
	public static function clean( $raw ) {
		$notes = array();
		foreach ( is_array( $raw ) ? $raw : array() as $note ) {
			if ( ! is_array( $note ) || empty( $note['id'] ) || ! isset( $note['type'], $note['time'], $note['text'] ) ) {
				continue;
			}
			$text = trim( (string) $note['text'] );
			if ( '' === $text || ! in_array( $note['type'], self::TYPES, true ) || (int) $note['time'] <= 0 ) {
				continue;
			}
			$notes[] = array(
				'id'   => sanitize_key( $note['id'] ),
				'type' => (string) $note['type'],
				'time' => (int) $note['time'],
				'text' => $text,
				// The key of the box that added it ('' for notes added before 3.1.0).
				'form' => isset( $note['form'] ) && is_string( $note['form'] ) ? substr( sanitize_key( $note['form'] ), 0, 32 ) : '',
			);
		}
		usort(
			$notes,
			static function ( $a, $b ) {
				return $b['time'] - $a['time'];
			}
		);
		return array_slice( $notes, 0, self::MAX_NOTES );
	}

	/**
	 * Stores the notes of a post and the time of its newest note.
	 *
	 * @param int   $post_id Post.
	 * @param array $notes   Notes.
	 */
	public static function store( $post_id, array $notes ) {
		$notes = self::clean( $notes );
		if ( ! $notes ) {
			delete_post_meta( $post_id, self::META );
			delete_post_meta( $post_id, self::TIME_META );
			return;
		}
		// update_post_meta() unslashes the value: without wp_slash() a backslash in a note is lost on every save.
		update_post_meta( $post_id, self::META, wp_slash( $notes ) );
		update_post_meta( $post_id, self::TIME_META, (int) $notes[0]['time'] );
	}

	/** Uninstall: the notes of every post, unless ARN Smart Vendix is installed (it shows the same notes). */
	public static function uninstall() {
		if ( is_file( WP_PLUGIN_DIR . '/arn-vendix/arn-vendix.php' ) ) {
			return;
		}
		delete_post_meta_by_key( self::META );
		delete_post_meta_by_key( self::TIME_META );
	}

	/* Editor ---------------------------------------------------------------- */

	public static function add_box() {
		add_meta_box( 'arnsmesu-news-notes', __( 'Corrections and updates', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_box' ), self::POST_TYPES, 'side', 'default' );
	}

	/** The box of the post screen: a new note and the notes so far. */
	public static function render_box( WP_Post $post ) {
		$labels = self::labels();
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<input type="hidden" name="arnsmesu_news_note[form]" value="<?php echo esc_attr( strtolower( wp_generate_password( 12, false ) ) ); ?>">
		<p>
			<label for="arnsmesu-news-note-type" class="screen-reader-text"><?php esc_html_e( 'Kind of note', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select id="arnsmesu-news-note-type" name="arnsmesu_news_note[type]" class="widefat">
				<?php foreach ( $labels as $type => $label ) : ?>
					<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="arnsmesu-news-note-text"><?php esc_html_e( 'What changed', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<textarea id="arnsmesu-news-note-text" name="arnsmesu_news_note[text]" rows="3" class="widefat" maxlength="<?php echo esc_attr( (string) self::MAX_TEXT ); ?>"></textarea>
		</p>
		<p>
			<label for="arnsmesu-news-note-time"><?php esc_html_e( 'Time (empty: when the post is saved)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="datetime-local" id="arnsmesu-news-note-time" name="arnsmesu_news_note[time]" class="widefat">
		</p>
		<p class="description"><?php esc_html_e( 'The note is added when the post is saved. It shows at the end of the post, and its time becomes the post\'s "last updated" date for search engines.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
		$notes = self::notes( $post->ID );
		if ( ! $notes ) {
			return;
		}
		echo '<ul class="arnsmesu-news-notes-admin">';
		foreach ( $notes as $note ) {
			echo '<li><label><input type="checkbox" name="arnsmesu_news_note_remove[]" value="' . esc_attr( $note['id'] ) . '"> ' . esc_html__( 'Remove', 'arn-smart-site-utilities-for-elementor' ) . '</label> ';
			echo '<strong>' . esc_html( $labels[ $note['type'] ] ) . '</strong> · ' . esc_html( self::format_time( $note['time'] ) ) . '<br>';
			echo esc_html( wp_trim_words( $note['text'], 20 ) ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * save_post: adds the new note and removes the ticked ones.
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::POST_TYPES, true ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$remove = isset( $_POST['arnsmesu_news_note_remove'] ) && is_array( $_POST['arnsmesu_news_note_remove'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['arnsmesu_news_note_remove'] ) ) : array();
		$new    = isset( $_POST['arnsmesu_news_note'] ) && is_array( $_POST['arnsmesu_news_note'] ) ? wp_unslash( $_POST['arnsmesu_news_note'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized in new_note().
		$notes  = array();
		$stored = self::notes( $post_id );
		foreach ( $stored as $note ) {
			if ( ! in_array( $note['id'], $remove, true ) ) {
				$notes[] = $note;
			}
		}
		$note = self::new_note( $new );
		// The block editor sends the box again with every later save and never redraws it. A note
		// already added from this box (the same form) is not added a second time: when its text or
		// kind was corrected in the box meanwhile, that note takes the correction (and keeps its
		// time unless the box gives one), instead of a second note next to the wrong one.
		$index = $note && '' !== $note['form'] ? array_search( $note['form'], wp_list_pluck( $notes, 'form' ), true ) : false;
		if ( false !== $index ) {
			if ( empty( $new['time'] ) ) {
				$note['time'] = $notes[ $index ]['time'];
			}
			$notes[ $index ] = $note;
		} elseif ( $note && ! in_array( $note['id'], wp_list_pluck( $stored, 'id' ), true ) ) {
			$notes[] = $note;
		}
		self::store( $post_id, $notes );
	}

	/**
	 * A note from the box fields, null when its text is empty.
	 *
	 * @param array $fields type, text, time (Y-m-d\TH:i in site time, empty: now) and form
	 *                      (the box's own key: the same form, kind and text give the same note id).
	 * @return array|null
	 */
	public static function new_note( array $fields ) {
		$text = isset( $fields['text'] ) && is_string( $fields['text'] ) ? ARNSMESU_Admin::clean_text( $fields['text'], true ) : '';
		$text = trim( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_TEXT ) : substr( $text, 0, self::MAX_TEXT ) );
		if ( '' === $text ) {
			return null;
		}
		$type = isset( $fields['type'] ) && in_array( $fields['type'], self::TYPES, true ) ? (string) $fields['type'] : 'update';
		$time = time();
		if ( ! empty( $fields['time'] ) && is_string( $fields['time'] ) ) {
			$given = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $fields['time'], wp_timezone() );
			if ( $given ) {
				$time = $given->getTimestamp();
			}
		}
		$form = isset( $fields['form'] ) && is_string( $fields['form'] ) ? substr( sanitize_key( $fields['form'] ), 0, 32 ) : '';
		return array(
			'id'   => '' !== $form ? substr( md5( $form . '|' . $type . '|' . $text ), 0, 8 ) : strtolower( wp_generate_password( 8, false ) ),
			'type' => $type,
			'time' => $time,
			'text' => $text,
			'form' => $form,
		);
	}

	/* Post page --------------------------------------------------------------- */

	/** On a post with notes: the box after the content and its styles. */
	public static function route() {
		if ( ! is_singular( self::POST_TYPES ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		// A password protected post shows its notes only after the password, like its text.
		if ( post_password_required( $post_id ) || ! self::notes( $post_id ) ) {
			return;
		}
		add_filter( 'the_content', array( __CLASS__, 'append_box' ), 25 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	public static function enqueue() {
		wp_enqueue_style( 'arnsmesu-news-notes', ARNSMESU_URL . 'assets/css/news-notes.css', array(), ARNSMESU_VERSION );
	}

	/** The box after the content of the post being read, once per page. */
	public static function append_box( $content ) {
		if ( self::$printed || ! in_the_loop() || ! is_main_query() || (int) get_the_ID() !== (int) get_queried_object_id() || post_password_required( (int) get_queried_object_id() ) ) {
			return $content;
		}
		self::$printed = true;
		return $content . self::box_html( (int) get_queried_object_id() );
	}

	/**
	 * The box of a post's notes, '' without notes.
	 *
	 * @param int $post_id Post.
	 * @return string
	 */
	public static function box_html( $post_id ) {
		$notes = self::notes( $post_id );
		if ( ! $notes ) {
			return '';
		}
		$html = '<aside class="arnsmesu-news-notes" aria-labelledby="arnsmesu-news-notes-' . (int) $post_id . '">';
		$html .= '<h2 class="arnsmesu-news-notes__title" id="arnsmesu-news-notes-' . (int) $post_id . '">' . esc_html__( 'Corrections and updates', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		$html .= self::list_html( $notes );
		return $html . '</aside>';
	}

	/** The list of notes. */
	private static function list_html( array $notes ) {
		$labels = self::labels();
		$html   = '<ol class="arnsmesu-news-notes__list">';
		foreach ( $notes as $note ) {
			$html .= '<li class="arnsmesu-news-notes__item arnsmesu-news-notes__item--' . esc_attr( $note['type'] ) . '">';
			$html .= '<span class="arnsmesu-news-notes__type">' . esc_html( $labels[ $note['type'] ] ) . '</span> ';
			$html .= '<time class="arnsmesu-news-notes__time" datetime="' . esc_attr( wp_date( DATE_W3C, $note['time'] ) ) . '">' . esc_html( self::format_time( $note['time'] ) ) . '</time>';
			$html .= '<p class="arnsmesu-news-notes__text">' . nl2br( esc_html( $note['text'] ) ) . '</p>';
			$html .= '</li>';
		}
		return $html . '</ol>';
	}

	/** Date and time in the site's formats. */
	public static function format_time( $time ) {
		return wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $time );
	}

	/* Corrections page ------------------------------------------------------------- */

	/**
	 * Query arguments that keep a get_posts() list in the current language of a
	 * multilingual site: WPML filters only a query that does not suppress filters,
	 * Polylang reads "lang". Empty without a multilingual plugin.
	 *
	 * @return array
	 */
	private static function language_query() {
		$language = class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::current_language() : '';
		if ( '' === $language ) {
			return array();
		}
		return array(
			'suppress_filters' => false,
			'lang'             => $language,
		);
	}

	/**
	 * [arnsmesu_corrections count="20" type="all|correction|update"]: the posts
	 * with notes, the most recently noted first, each with its notes of that kind.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts  = shortcode_atts(
			array(
				'count' => 20,
				'type'  => 'all',
			),
			$atts,
			self::SHORTCODE
		);
		$type = in_array( $atts['type'], self::TYPES, true ) ? $atts['type'] : 'all';
		// On a multilingual site the posts of the page's language.
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPES,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => max( 1, min( 100, absint( $atts['count'] ) ) ),
				'meta_key'       => self::TIME_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the posts that have notes, ordered by their newest note.
				'orderby'        => 'meta_value_num',
				'order'          => 'DESC',
			) + self::language_query()
		);
		self::enqueue();
		$html = '';
		foreach ( $posts as $post ) {
			$notes = self::notes( $post->ID );
			if ( 'all' !== $type ) {
				$notes = array_values(
					array_filter(
						$notes,
						static function ( $note ) use ( $type ) {
							return $note['type'] === $type;
						}
					)
				);
			}
			if ( ! $notes ) {
				continue;
			}
			$html .= '<section class="arnsmesu-news-notes arnsmesu-news-notes--page">';
			$html .= '<h2 class="arnsmesu-news-notes__title"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h2>';
			$html .= self::list_html( $notes );
			$html .= '</section>';
		}
		return '' !== $html ? '<div class="arnsmesu-news-corrections">' . $html . '</div>' : '<p class="arnsmesu-news-corrections__empty">' . esc_html__( 'No corrections or updates yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
	}

	/* Search engines -------------------------------------------------------------- */

	/**
	 * The time of the newest note (never before the publication) as the
	 * dateModified of the post's page and article nodes.
	 *
	 * @param array $data    Schema graph.
	 * @param int   $post_id Post of the graph, 0 on an archive.
	 * @return array
	 */
	public static function schema( $data, $post_id ) {
		$latest = $post_id ? self::latest( $post_id ) : 0;
		if ( ! $latest || ! is_array( $data ) || empty( $data['@graph'] ) || ! is_array( $data['@graph'] ) ) {
			return $data;
		}
		$modified = wp_date( DATE_W3C, max( $latest, (int) get_post_time( 'U', true, $post_id ) ) );
		foreach ( $data['@graph'] as $index => $node ) {
			if ( is_array( $node ) && array_key_exists( 'dateModified', $node ) ) {
				$data['@graph'][ $index ]['dateModified'] = $modified;
			}
		}
		return $data;
	}
}
