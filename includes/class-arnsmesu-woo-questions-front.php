<?php
/**
 * Product Questions on the store front: the "Questions (N)" tab of product
 * pages, the "Ask a question" form and its requests.
 *
 * The tab joins WooCommerce's product tabs (woocommerce_product_tabs) after
 * Reviews. It lists the answered questions of the product, newest answer
 * first, PER_PAGE at a time ("Older questions" opens the next page), each with
 * "Q: …", the answer and "Asked by … · Answered by <store> · … ago"; waiting,
 * spam and trashed questions never show. N counts the answered questions.
 *
 * The form asks for the question, a name and an e-mail address (never
 * published; the answer is e-mailed to it), filled in for logged-in customers.
 * A hidden field catches bots, a form sent sooner than MIN_SECONDS after it was
 * shown is refused (its signed time field), and each network address may send
 * RATE_LIMIT questions in RATE_WINDOW seconds. A question with a link or with
 * a word of WordPress's Disallowed Comment Keys is stored as spam while the
 * asker sees the usual thanks. The form works without JavaScript (a POST back
 * to the product page with a notice); woo-questions.js sends it through
 * wc-ajax, fetches a new nonce once when the page came from a page cache and
 * opens the tab when the address points to it.
 *
 * Loaded while the module's switch is on and its table exists.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Questions_Front {

	const HANDLE = 'arnsmesu-woo-questions';
	const NONCE  = 'arnsmesu_question';

	/** Key of the product tab; WooCommerce prints it as #tab-arnsmesu_questions. */
	const TAB = 'arnsmesu_questions';

	/** Query argument of the tab's page. */
	const PAGE_ARG = 'arnsmesu-questions-page';

	const PER_PAGE = 10;

	/** Characters of a question, at least and at most; characters of a name at most. */
	const MIN_LENGTH = 10;
	const MAX_LENGTH = 1000;
	const MAX_NAME   = 60;

	/** A form sent sooner than this many seconds after it was shown comes from a bot. */
	const MIN_SECONDS = 3;

	/** Questions per network address in RATE_WINDOW seconds. */
	const RATE_LIMIT  = 5;
	const RATE_WINDOW = 600;

	/** @var int Forms printed on this page, for unique field IDs. */
	private static $forms = 0;

	/** @var array<int,object[]> Questions shown on this page, by product. */
	private static $shown = array();

	public static function init() {
		if ( ! ARNSMESU_Woo_Questions_Store::ready() ) {
			return;
		}

		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'tabs' ), 20 );
		add_action( 'wc_ajax_arnsmesu_question', array( __CLASS__, 'ajax_ask' ) );
		add_action( 'wc_ajax_arnsmesu_question_nonce', array( __CLASS__, 'ajax_nonce' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'form_post' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 15 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_page_assets' ), 25 );
	}

	/* Assets ------------------------------------------------------------- */

	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/woo-questions.css', array(), ARNSMESU_VERSION );
		wp_register_script(
			self::HANDLE,
			ARNSMESU_URL . 'assets/js/woo-questions.js',
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// On a multilingual site the questions carry the page's language (ajax_ask()).
		$endpoint = WC_AJAX::get_endpoint( 'arnsmesu_question' );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuQuestions',
			array(
				'endpoint'      => class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::request_url( $endpoint ) : $endpoint,
				'nonceEndpoint' => WC_AJAX::get_endpoint( 'arnsmesu_question_nonce' ),
				'tab'           => '#tab-' . self::TAB,
				'minLength'     => self::MIN_LENGTH,
				'i18n'          => array(
					/* translators: %d: Smallest number of characters of a question. */
					'question' => sprintf( __( 'Please write a question of at least %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_LENGTH ),
					'name'     => __( 'Please enter your name.', 'arn-smart-site-utilities-for-elementor' ),
					'email'    => __( 'Enter a valid email address.', 'arn-smart-site-utilities-for-elementor' ),
					'sending'  => __( 'Sending…', 'arn-smart-site-utilities-for-elementor' ),
					'error'    => __( 'Your question could not be sent. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/** Product pages get the tab's stylesheet and script; a tab printed elsewhere enqueues them itself. */
	public static function enqueue_page_assets() {
		if ( is_product() ) {
			self::enqueue();
		}
	}

	private static function enqueue() {
		if ( wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_enqueue_style( self::HANDLE );
		}
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_enqueue_script( self::HANDLE );
		}
	}

	/* Tab ----------------------------------------------------------------------- */

	/**
	 * Whether a product takes and shows questions: a published product that is
	 * not password protected (not a variation).
	 *
	 * @param mixed $product Product.
	 * @return bool
	 */
	public static function takes_questions( $product ) {
		return $product instanceof WC_Product
			&& ! $product->is_type( 'variation' )
			&& 'publish' === $product->get_status()
			&& ! post_password_required( $product->get_id() );
	}

	/**
	 * woocommerce_product_tabs: "Questions (N)" after Reviews.
	 *
	 * @param array $tabs WooCommerce's product tabs.
	 * @return array
	 */
	public static function tabs( $tabs ) {
		global $product;

		if ( ! self::takes_questions( $product ) ) {
			return $tabs;
		}

		$tabs[ self::TAB ] = array(
			/* translators: %s: Number of answered questions. */
			'title'    => sprintf( __( 'Questions (%s)', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( ARNSMESU_Woo_Questions_Store::count_answered( $product->get_id() ) ) ),
			'priority' => 40,
			'callback' => array( __CLASS__, 'panel' ),
		);

		return $tabs;
	}

	/** The tab's content. */
	public static function panel() {
		global $product;

		if ( self::takes_questions( $product ) ) {
			echo self::html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
		}
	}

	/** @return int Page of the tab asked for, 1 by default. */
	private static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page of a public list.
		return isset( $_GET[ self::PAGE_ARG ] ) ? max( 1, absint( $_GET[ self::PAGE_ARG ] ) ) : 1;
	}

	/**
	 * The answered questions of a product on the page asked for.
	 *
	 * @param WC_Product $product Product.
	 * @return object[]
	 */
	public static function shown( $product ) {
		$product_id = $product->get_id();
		if ( ! isset( self::$shown[ $product_id ] ) ) {
			self::$shown[ $product_id ] = ARNSMESU_Woo_Questions_Store::answered( $product_id, self::PER_PAGE, ( self::page() - 1 ) * self::PER_PAGE );
		}
		return self::$shown[ $product_id ];
	}

	/** @return string The store's name, as the answers are signed. */
	private static function store_name() {
		return wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}

	/**
	 * The tab of a product: its answered questions, the pages and the form.
	 *
	 * @param WC_Product $product Product.
	 * @return string HTML.
	 */
	public static function html( $product ) {
		self::enqueue();

		$total = ARNSMESU_Woo_Questions_Store::count_answered( $product->get_id() );
		$page  = self::page();
		$rows  = self::shown( $product );
		$pages = (int) ceil( $total / self::PER_PAGE );
		$link  = static function ( $number ) use ( $product ) {
			$url = 1 === $number ? remove_query_arg( self::PAGE_ARG, $product->get_permalink() ) : add_query_arg( self::PAGE_ARG, $number, $product->get_permalink() );
			return $url . '#tab-' . self::TAB;
		};

		ob_start();
		?>
		<div class="arnsmesu-questions" data-arnsmesu-questions>
			<h2 class="arnsmesu-questions__heading">
				<?php
				/* translators: %s: Number of answered questions. */
				echo esc_html( sprintf( __( 'Questions (%s)', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $total ) ) );
				?>
			</h2>
			<?php if ( $rows ) : ?>
				<ol class="arnsmesu-questions__list">
					<?php foreach ( $rows as $row ) : ?>
						<li class="arnsmesu-questions__item" id="arnsmesu-question-<?php echo esc_attr( $row->id ); ?>">
							<p class="arnsmesu-questions__q">
								<?php
								/* translators: %s: The customer's question. */
								echo esc_html( sprintf( __( 'Q: %s', 'arn-smart-site-utilities-for-elementor' ), $row->question ) );
								?>
							</p>
							<div class="arnsmesu-questions__a"><?php echo wp_kses_post( wpautop( make_clickable( esc_html( $row->answer ) ) ) ); ?></div>
							<p class="arnsmesu-questions__meta"><?php echo self::meta_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in meta_html(). ?></p>
						</li>
					<?php endforeach; ?>
				</ol>
				<?php if ( $pages > 1 ) : ?>
					<nav class="arnsmesu-questions__pager" aria-label="<?php esc_attr_e( 'Pages of the questions', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<?php if ( $page > 1 ) : ?>
							<a class="arnsmesu-questions__newer" href="<?php echo esc_url( $link( $page - 1 ) ); ?>"><?php esc_html_e( 'Newer questions', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						<?php endif; ?>
						<?php if ( $page < $pages ) : ?>
							<a class="arnsmesu-questions__older" href="<?php echo esc_url( $link( $page + 1 ) ); ?>"><?php esc_html_e( 'Older questions', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						<?php endif; ?>
					</nav>
				<?php endif; ?>
			<?php else : ?>
				<p class="arnsmesu-questions__empty"><?php esc_html_e( 'No questions yet. Ask the first one below.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php echo self::form_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in form_html(). ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * "Asked by … · Answered by <store> · … ago" of an answered question.
	 *
	 * @param object $row The question.
	 * @return string HTML.
	 */
	private static function meta_html( $row ) {
		$answered = strtotime( $row->answered_gmt . ' UTC' );
		$time     = '<time datetime="' . esc_attr( gmdate( 'c', $answered ) ) . '">'
			/* translators: %s: Time since the answer, such as "2 days". */
			. esc_html( sprintf( __( '%s ago', 'arn-smart-site-utilities-for-elementor' ), human_time_diff( $answered, time() ) ) )
			. '</time>';

		if ( '' === (string) $row->author_name ) {
			/* translators: 1: Store name, 2: Time since the answer, such as "2 days ago". */
			return sprintf( esc_html__( 'Asked by a customer · Answered by %1$s · %2$s', 'arn-smart-site-utilities-for-elementor' ), esc_html( self::store_name() ), $time );
		}

		/* translators: 1: Name of the customer who asked, 2: Store name, 3: Time since the answer, such as "2 days ago". */
		return sprintf( esc_html__( 'Asked by %1$s · Answered by %2$s · %3$s', 'arn-smart-site-utilities-for-elementor' ), esc_html( $row->author_name ), esc_html( self::store_name() ), $time );
	}

	/**
	 * "Ask a question": the question, the name and the e-mail address (filled in
	 * for a logged-in customer), the bot field and the signed time the form was shown.
	 *
	 * @param WC_Product $product Product.
	 * @return string HTML.
	 */
	public static function form_html( $product ) {
		$id    = 'arnsmesu-questions-' . ( ++self::$forms );
		$user  = wp_get_current_user();
		$name  = $user instanceof WP_User && $user->exists() ? $user->display_name : '';
		$email = $user instanceof WP_User && $user->exists() ? $user->user_email : '';

		ob_start();
		?>
		<div class="arnsmesu-questions__ask">
			<p class="arnsmesu-questions__ask-title" id="<?php echo esc_attr( $id ); ?>-title"><?php esc_html_e( 'Ask a question', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<form class="arnsmesu-questions__form" method="post" action="<?php echo esc_url( $product->get_permalink() ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>-title" novalidate>
				<input type="hidden" name="arnsmesu_question" value="1">
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
				<input type="hidden" name="started" value="<?php echo esc_attr( self::started_token( time() ) ); ?>">
				<p class="arnsmesu-questions__field">
					<label for="<?php echo esc_attr( $id ); ?>-question"><?php esc_html_e( 'Your question', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<textarea id="<?php echo esc_attr( $id ); ?>-question" name="question" rows="3" maxlength="<?php echo esc_attr( self::MAX_LENGTH ); ?>" placeholder="<?php esc_attr_e( 'What would you like to know?', 'arn-smart-site-utilities-for-elementor' ); ?>" required></textarea>
				</p>
				<p class="arnsmesu-questions__field">
					<label for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Name (shown with your question)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-name" name="author_name" value="<?php echo esc_attr( $name ); ?>" maxlength="<?php echo esc_attr( self::MAX_NAME ); ?>" autocomplete="name" required>
				</p>
				<p class="arnsmesu-questions__field">
					<label for="<?php echo esc_attr( $id ); ?>-email"><?php esc_html_e( 'Email (not published; we email you the answer)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="email" id="<?php echo esc_attr( $id ); ?>-email" name="email" value="<?php echo esc_attr( $email ); ?>" maxlength="100" autocomplete="email" required>
				</p>
				<p class="arnsmesu-questions__trap" aria-hidden="true">
					<label for="<?php echo esc_attr( $id ); ?>-website"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-website" name="website" value="" tabindex="-1" autocomplete="off">
				</p>
				<p class="arnsmesu-questions__actions">
					<button type="submit" class="button arnsmesu-questions__button"><?php esc_html_e( 'Send question', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</p>
				<p class="arnsmesu-questions__message" role="status" aria-live="polite" data-arnsmesu-questions-message></p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* Requests ---------------------------------------------------------------------- */

	/**
	 * Signed value of the time field: the Unix time the form was shown and a key
	 * that only this site can make, so a bot cannot send an older time.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function started_token( $time ) {
		$time = (int) $time;
		return $time . '-' . substr( hash_hmac( 'sha256', 'arnsmesu-question-started|' . $time, wp_salt( 'nonce' ) ), 0, 16 );
	}

	/**
	 * Seconds since a form was shown; null when the field is missing or not
	 * signed by this site.
	 *
	 * @param string $token Value of the time field.
	 * @return int|null
	 */
	private static function seconds_shown( $token ) {
		if ( ! preg_match( '/^(\d{1,12})-[a-f0-9]{16}$/', $token, $parts ) || ! hash_equals( self::started_token( (int) $parts[1] ), $token ) ) {
			return null;
		}
		return time() - (int) $parts[1];
	}

	/**
	 * Checks and stores a question (wc-ajax and the plain form share it).
	 *
	 * @param array $input Unslashed request fields.
	 * @return array{ok:bool,code:string,message:string,status:int}
	 */
	public static function process( array $input ) {
		$field = static function ( $name ) use ( $input ) {
			return isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? (string) $input[ $name ] : '';
		};

		if ( ! wp_verify_nonce( $field( 'nonce' ), self::NONCE ) ) {
			return self::answer( 'nonce', 403 );
		}
		if ( '' !== trim( $field( 'website' ) ) ) {
			return self::answer( 'spam', 400 );
		}
		$shown = self::seconds_shown( $field( 'started' ) );
		if ( null === $shown ) {
			return self::answer( 'spam', 400 );
		}
		if ( $shown < self::MIN_SECONDS ) {
			return self::answer( 'fast', 400 );
		}

		$question = trim( ARNSMESU_Admin::clean_text( wp_strip_all_tags( $field( 'question' ) ), true ) );
		$length   = mb_strlen( $question );
		if ( $length < self::MIN_LENGTH || $length > self::MAX_LENGTH ) {
			return self::answer( 'question', 400 );
		}
		$name = mb_substr( ARNSMESU_Admin::clean_text( $field( 'author_name' ) ), 0, self::MAX_NAME );
		if ( '' === $name ) {
			return self::answer( 'name', 400 );
		}
		$email = sanitize_email( $field( 'email' ) );
		if ( '' === $email || strlen( $email ) > 100 || ! is_email( $email ) ) {
			return self::answer( 'email', 400 );
		}

		$product = wc_get_product( absint( $field( 'product_id' ) ) );
		if ( ! self::takes_questions( $product ) ) {
			return self::answer( 'product', 400 );
		}

		if ( ! self::rate_ok() ) {
			return self::answer( 'rate', 429 );
		}

		$status = self::looks_like_spam( $question, $name, $email ) ? ARNSMESU_Woo_Questions_Store::SPAM : ARNSMESU_Woo_Questions_Store::WAITING;
		$saved  = ARNSMESU_Woo_Questions_Store::add( $product->get_id(), $question, $name, $email, get_current_user_id(), $status );

		// A question that waits for an answer is e-mailed to the store once; spam is not.
		if ( 'added' === $saved['code'] && ARNSMESU_Woo_Questions_Store::WAITING === $status ) {
			self::email_store( $saved['id'], $product );
		}

		return self::answer( $saved['code'], in_array( $saved['code'], array( 'added', 'exists' ), true ) ? 200 : ( 'limit' === $saved['code'] ? 429 : 500 ) );
	}

	/**
	 * The "New product question" e-mail of a stored question, while it is on in
	 * WooCommerce; the asker's answer does not depend on it.
	 *
	 * @param int        $id      Question ID.
	 * @param WC_Product $product Its product.
	 */
	private static function email_store( $id, $product ) {
		$email = ARNSMESU_Woo_Questions::new_question_email();
		$row   = ARNSMESU_Woo_Questions_Store::get( $id );
		if ( $email && $row ) {
			$email->trigger( $row, $product );
		}
	}

	/**
	 * Whether a question goes to spam: it has a link, or a word of WordPress's
	 * Disallowed Comment Keys (Settings → Discussion) is in it, its name or address.
	 *
	 * @param string $question Question.
	 * @param string $name     Asker's name.
	 * @param string $email    Asker's e-mail address.
	 * @return bool
	 */
	private static function looks_like_spam( $question, $name, $email ) {
		if ( preg_match( '#https?://|www\.#i', $question ) ) {
			return true;
		}
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return wp_check_comment_disallowed_list( $name, $email, '', $question, $address, $agent );
	}

	/**
	 * Questions per network (an IPv6 address counts as its /64,
	 * ARNSMESU_Forms::rate_network()): a few in a short time. The address is kept
	 * only as a keyed hash in a transient that expires with the window; the count
	 * is read and written under a short lock that a request waits for, so questions
	 * sent at the same moment do not all pass and none fails for the lock alone.
	 *
	 * @return bool
	 */
	private static function rate_ok() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$hash    = substr( hash_hmac( 'sha256', ARNSMESU_Forms::rate_network( $address ), wp_salt( 'nonce' ) ), 0, 32 );
		$key     = 'arnsmesu_qa_rate_' . $hash;
		$lock    = 'arnsmesu_qa_rate_lock_' . $hash;
		if ( ! ARNSMESU_Admin::wait_row_lock( $lock, 30 ) ) {
			return false;
		}
		$count = (int) get_transient( $key );
		$ok    = $count < self::RATE_LIMIT;
		if ( $ok ) {
			set_transient( $key, $count + 1, self::RATE_WINDOW );
		}
		ARNSMESU_Admin::release_row_lock( $lock );
		return $ok;
	}

	/**
	 * @param string $code   Result code.
	 * @param int    $status HTTP status.
	 * @return array{ok:bool,code:string,message:string,status:int}
	 */
	private static function answer( $code, $status ) {
		$messages = array(
			'added'    => __( 'Thanks. Your question will appear once the store answers it.', 'arn-smart-site-utilities-for-elementor' ),
			'exists'   => __( 'You have sent this question already. It will appear once the store answers it.', 'arn-smart-site-utilities-for-elementor' ),
			'nonce'    => __( 'This page is out of date. Please reload it and try again.', 'arn-smart-site-utilities-for-elementor' ),
			'spam'     => __( 'Your question could not be sent. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
			'fast'     => __( 'That was very quick. Please wait a moment and send the question again.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %d: Smallest number of characters of a question. */
			'question' => sprintf( __( 'Please write a question of at least %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_LENGTH ),
			'name'     => __( 'Please enter your name.', 'arn-smart-site-utilities-for-elementor' ),
			'email'    => __( 'Enter a valid email address.', 'arn-smart-site-utilities-for-elementor' ),
			'product'  => __( 'Questions cannot be asked about this product.', 'arn-smart-site-utilities-for-elementor' ),
			'rate'     => __( 'Too many questions in a short time. Please try again in a few minutes.', 'arn-smart-site-utilities-for-elementor' ),
			'limit'    => __( 'This email address has many questions waiting for an answer already.', 'arn-smart-site-utilities-for-elementor' ),
			'error'    => __( 'Your question could not be sent. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
		);

		return array(
			'ok'      => in_array( $code, array( 'added', 'exists' ), true ),
			'code'    => $code,
			'message' => isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['error'],
			'status'  => (int) $status,
		);
	}

	/**
	 * wc-ajax=arnsmesu_question (POST). On a multilingual site in the language of
	 * the page the form is on: the answer and the question's language.
	 */
	public static function ajax_ask() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			wp_send_json_error( array( 'code' => 'method' ), 405 );
		}
		if ( class_exists( 'ARNSMESU_Multilingual' ) ) {
			ARNSMESU_Multilingual::use_request_language();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process() verifies the nonce; every field is sanitized there.
		$answer = self::process( wp_unslash( $_POST ) );

		if ( $answer['ok'] ) {
			wp_send_json_success( $answer );
		}
		wp_send_json_error( $answer, $answer['status'] );
	}

	/** wc-ajax=arnsmesu_question_nonce: a fresh nonce for a form whose page came from a page cache. */
	public static function ajax_nonce() {
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
	}

	/** The form sent without JavaScript: stored, then back to the product's tab with a notice. */
	public static function form_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Routing only; process() verifies the nonce.
		if ( empty( $_POST['arnsmesu_question'] ) || isset( $_GET['wc-ajax'] ) || is_admin() ) {
			return;
		}

		$answer  = self::process( wp_unslash( $_POST ) );
		$product = wc_get_product( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended

		// A visitor without a cart has no WooCommerce session yet; the notice needs one.
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		wc_add_notice( $answer['message'], $answer['ok'] ? 'success' : 'error' );

		wp_safe_redirect( $product instanceof WC_Product ? $product->get_permalink() . '#tab-' . self::TAB : wc_get_page_permalink( 'shop' ) );
		exit;
	}
}
