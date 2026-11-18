<?php
/**
 * Search & Replace engine: changes text inside one database value without
 * breaking the formats WordPress, themes and page builders store.
 *
 *   plain text          replaced as is (Gutenberg, Divi and WPBakery shortcodes)
 *   JSON                the escaped form is replaced too: "https:\/\/…" and
 *                       "ا…" (Elementor, Breakdance, Divi 5, Oxygen)
 *   URL-encoded         "https%3A%2F%2F…" (WPBakery links, query strings)
 *   PHP serialized      read without creating any object (Beaver Builder's
 *                       stdClass rows, Bricks, Redux and theme options); every
 *                       string is changed on its own and its length rewritten
 *   base64              a whole value that decodes to data holding the search
 *                       (BeTheme Muffin Builder "mfn-page-items")
 *   WPBakery raw blocks [vc_raw_html]base64(rawurlencode(html))[/vc_raw_html]
 *
 * Serialized data that cannot be read safely (custom C: serialization, broken
 * lengths) is left unchanged and reported, never patched as plain text.
 *
 * The class has no WordPress dependency, so it is tested on its own.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Replace_Engine {

	/** Nested formats (serialized inside base64 inside serialized …) followed at most this deep. */
	const MAX_DEPTH = 8;

	/** @var array<int,array{0:string,1:string,2:string}> search, replace, kind */
	private $pairs = array();

	/**
	 * Letters of the Turkish i in a search that ignores case: dotted i pairs with İ, dotless ı
	 * with I, and I and i stay one pair as in other languages. Inside (?-i:…) a class keeps
	 * exactly these letters.
	 */
	const ANY_CASE_I = array(
		'i' => '(?-i:[iIİ])',
		'I' => '(?-i:[Iiı])',
		'İ' => '(?-i:[İi])',
		'ı' => '(?-i:[ıI])',
	);

	/** @var bool */
	private $case_insensitive = false;

	/** @var array<int,string|null> Pattern of each pair while case is ignored (pattern()); null for a search that is not UTF-8. */
	private $patterns = array();

	/** @var int Occurrences replaced in the last value. */
	public $count = 0;

	/** @var array<string,bool> Kinds of data changed in the last value: plain, json, url, serialized, base64, wpbakery. */
	public $kinds = array();

	/** @var bool Whether the last value held serialized data that could not be read safely. */
	public $unsafe = false;

	/**
	 * @param array $replacements List of array( search, replace ), applied in order.
	 * @param bool  $case_insensitive Match letters in any case.
	 */
	public function __construct( array $replacements, $case_insensitive = false ) {
		$this->case_insensitive = (bool) $case_insensitive;
		foreach ( $replacements as $pair ) {
			$search  = isset( $pair[0] ) ? (string) $pair[0] : '';
			$replace = isset( $pair[1] ) ? (string) $pair[1] : '';
			if ( '' === $search || $search === $replace ) {
				continue;
			}
			$this->add( $search, $replace, 'plain' );
			$this->add( self::json_inner( $search, JSON_UNESCAPED_UNICODE ), self::json_inner( $replace, JSON_UNESCAPED_UNICODE ), 'json' );
			$this->add( self::json_inner( $search ), self::json_inner( $replace ), 'json' );
			$this->add( rawurlencode( $search ), rawurlencode( $replace ), 'url' );
		}
	}

	private function add( $search, $replace, $kind ) {
		foreach ( $this->pairs as $pair ) {
			if ( $pair[0] === $search ) {
				return;
			}
		}
		$this->pairs[] = array( $search, $replace, $kind );
	}

	/** The search texts in every form, for a quick "may this row match" check in SQL. */
	public function needles() {
		return array_map(
			static function ( $pair ) {
				return $pair[0];
			},
			$this->pairs
		);
	}

	/** A JSON string without its quotes; by default slashes and non-ASCII letters are escaped like json_encode() does. */
	public static function json_inner( $text, $flags = 0 ) {
		$encoded = json_encode( (string) $text, $flags );
		return is_string( $encoded ) ? substr( $encoded, 1, -1 ) : (string) $text;
	}

	/**
	 * The value with every replacement made, or the same string when nothing matched.
	 * $count, $kinds and $unsafe describe what happened.
	 */
	public function replace( $value ) {
		$this->count  = 0;
		$this->kinds  = array();
		$this->unsafe = false;
		return $this->value( (string) $value, 0 );
	}

	private function value( $text, $depth ) {
		if ( '' === $text || $depth > self::MAX_DEPTH ) {
			return $text;
		}

		if ( self::looks_serialized( $text ) ) {
			$tree = self::parse_serialized( $text );
			if ( null === $tree ) {
				// Patching it as plain text would break the stored lengths.
				if ( $this->contains( $text ) ) {
					$this->unsafe = true;
				}
				return $text;
			}
			$before = $this->count;
			$this->walk( $tree, $depth );
			if ( $this->count === $before ) {
				return $text;
			}
			$this->kinds['serialized'] = true;
			return self::build( $tree );
		}

		$decoded = self::base64_payload( $text );
		if ( null !== $decoded && $this->contains( $decoded ) ) {
			$before = $this->count;
			$new    = $this->value( $decoded, $depth + 1 );
			if ( $this->count > $before ) {
				$this->kinds['base64'] = true;
				return base64_encode( $new );
			}
		}

		return $this->strings( $this->wpbakery_raw( $text, $depth ) );
	}

	/** Change every string of a parsed serialized value; array keys and object property names stay as they are. */
	private function walk( array &$node, $depth ) {
		if ( 's' === $node['t'] ) {
			$node['v'] = $this->value( $node['v'], $depth + 1 );
			return;
		}
		if ( 'a' === $node['t'] || 'O' === $node['t'] ) {
			foreach ( $node['items'] as $index => $item ) {
				$this->walk( $node['items'][ $index ][1], $depth );
			}
		}
	}

	private function strings( $text ) {
		foreach ( $this->pairs as $index => $pair ) {
			$hits = 0;
			if ( $this->case_insensitive ) {
				$text = $this->replace_any_case( $index, $text, $hits );
			} else {
				$text = str_replace( $pair[0], $pair[1], $text, $hits );
			}
			if ( $hits > 0 ) {
				$this->count += $hits;
				$this->kinds[ $pair[2] ] = true;
			}
		}
		return $text;
	}

	private function contains( $text ) {
		foreach ( array_keys( $this->pairs ) as $index ) {
			if ( null !== $this->find( $index, $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The pattern of a pair's search while case is ignored: every letter in any case, also
	 * outside ASCII (Ç, Ş, Ä, Cyrillic, Greek) and the Turkish i (ANY_CASE_I), as the database's
	 * own comparison finds the rows. Null for a search that is not UTF-8.
	 *
	 * @param int $index Pair.
	 * @return string|null
	 */
	private function pattern( $index ) {
		if ( ! array_key_exists( $index, $this->patterns ) ) {
			$search                   = $this->pairs[ $index ][0];
			$this->patterns[ $index ] = 1 === preg_match( '//u', $search ) ? '/' . strtr( preg_quote( $search, '/' ), self::ANY_CASE_I ) . '/iu' : null;
		}
		return $this->patterns[ $index ];
	}

	/**
	 * A pair replaced in any case. A value that is not UTF-8 (the pattern cannot read it) is
	 * compared with str_ireplace(), which folds A-Z only.
	 *
	 * @param int    $index Pair.
	 * @param string $text  Text.
	 * @param int    $hits  Occurrences replaced.
	 * @return string
	 */
	private function replace_any_case( $index, $text, &$hits ) {
		$pattern = $this->pattern( $index );
		$replace = $this->pairs[ $index ][1];
		if ( null !== $pattern ) {
			$result = preg_replace_callback(
				$pattern,
				static function () use ( $replace ) {
					return $replace;
				},
				$text,
				-1,
				$hits
			);
			if ( null !== $result ) {
				return $result;
			}
		}
		$hits = 0;
		return str_ireplace( $this->pairs[ $index ][0], $replace, $text, $hits );
	}

	/**
	 * Where a pair's search is first found in a text: array( byte offset, byte length of the
	 * text found ), null when it is not there. Ignoring case, the text found can be longer or
	 * shorter than the search (İ and i).
	 *
	 * @param int    $index Pair.
	 * @param string $text  Text.
	 * @return array|null
	 */
	private function find( $index, $text ) {
		$search = $this->pairs[ $index ][0];
		if ( ! $this->case_insensitive ) {
			$at = strpos( $text, $search );
			return false === $at ? null : array( $at, strlen( $search ) );
		}
		$pattern = $this->pattern( $index );
		if ( null !== $pattern ) {
			$found = preg_match( $pattern, $text, $match, PREG_OFFSET_CAPTURE );
			if ( false !== $found ) {
				return $found ? array( $match[0][1], strlen( $match[0][0] ) ) : null;
			}
		}
		$at = stripos( $text, $search );
		return false === $at ? null : array( $at, strlen( $search ) );
	}

	/** WPBakery keeps raw HTML and JS blocks as base64 of the URL-encoded code. */
	private function wpbakery_raw( $text, $depth ) {
		if ( false === strpos( $text, '[vc_raw_' ) ) {
			return $text;
		}
		$engine = $this;
		$result = preg_replace_callback(
			'#(\[vc_raw_(html|js)\b[^\]]*\])([A-Za-z0-9+/=\s]+)(\[/vc_raw_\2\])#',
			static function ( $match ) use ( $engine, $depth ) {
				return $engine->wpbakery_block( $match, $depth );
			},
			$text
		);
		return is_string( $result ) ? $result : $text;
	}

	/** One [vc_raw_html] block (public only for the callback above). */
	public function wpbakery_block( array $match, $depth ) {
		$raw = base64_decode( preg_replace( '/\s+/', '', $match[3] ), true );
		if ( ! is_string( $raw ) ) {
			return $match[0];
		}
		$code = rawurldecode( $raw );
		if ( ! $this->contains( $code ) ) {
			return $match[0];
		}
		$before = $this->count;
		$new    = $this->value( $code, $depth + 1 );
		if ( $this->count === $before ) {
			return $match[0];
		}
		$this->kinds['wpbakery'] = true;
		return $match[1] . base64_encode( rawurlencode( $new ) ) . $match[4];
	}

	/** The decoded text when the whole value is base64 (16 characters or more), otherwise null. */
	private static function base64_payload( $text ) {
		$length = strlen( $text );
		if ( $length < 16 || 0 !== $length % 4 || ! preg_match( '#^[A-Za-z0-9+/]+={0,2}$#', $text ) ) {
			return null;
		}
		$decoded = base64_decode( $text, true );
		return is_string( $decoded ) && '' !== $decoded ? $decoded : null;
	}

	/* Serialized data ---------------------------------------------------- */

	/** Starts like PHP serialized data (the same strict check WordPress uses, plus enums). */
	public static function looks_serialized( $text ) {
		if ( 'N;' === $text ) {
			return true;
		}
		if ( strlen( $text ) < 4 ) {
			return false;
		}
		$last = substr( $text, -1 );
		if ( ';' !== $last && '}' !== $last ) {
			return false;
		}
		return (bool) preg_match( '/^(?:[aO]:\d+:|[sCE]:\d+:"|[id]:[-+0-9.E]+;|b:[01];)/', $text );
	}

	/**
	 * Parse serialized data into a tree without calling unserialize(), so no
	 * object is ever created. Returns null when the text is not exactly one
	 * well-formed value.
	 */
	public static function parse_serialized( $text ) {
		$position = 0;
		$node     = self::parse_node( $text, $position, 0 );
		return ( null !== $node && strlen( $text ) === $position ) ? $node : null;
	}

	private static function parse_node( $s, &$position, $depth ) {
		if ( $depth > 512 || ! isset( $s[ $position ] ) ) {
			return null;
		}
		$type = $s[ $position ];
		if ( 'N' === $type ) {
			if ( ';' !== substr( $s, $position + 1, 1 ) ) {
				return null;
			}
			$position += 2;
			return array( 't' => 'N' );
		}
		if ( ':' !== substr( $s, $position + 1, 1 ) ) {
			return null;
		}
		switch ( $type ) {
			case 'b':
			case 'i':
			case 'd':
			case 'r':
			case 'R':
				return self::parse_scalar( $s, $position, $type );
			case 's':
			case 'E':
				$value = self::parse_quoted( $s, $position );
				if ( null === $value || ';' !== substr( $s, $position, 1 ) ) {
					return null;
				}
				++$position;
				return array(
					't' => $type,
					'v' => $value,
				);
			case 'a':
				$position += 2;
				$items = self::parse_items( $s, $position, $depth );
				return null === $items ? null : array(
					't'     => 'a',
					'items' => $items,
				);
			case 'O':
				$class = self::parse_quoted( $s, $position );
				if ( null === $class || ':' !== substr( $s, $position, 1 ) ) {
					return null;
				}
				++$position;
				$items = self::parse_items( $s, $position, $depth );
				return null === $items ? null : array(
					't'     => 'O',
					'class' => $class,
					'items' => $items,
				);
			default:
				// C: (custom serialize()) and anything unknown cannot be changed safely.
				return null;
		}
	}

	private static function parse_scalar( $s, &$position, $type ) {
		$end = strpos( $s, ';', $position + 2 );
		if ( false === $end ) {
			return null;
		}
		$raw   = substr( $s, $position + 2, $end - $position - 2 );
		$rules = array(
			'b' => '/^[01]$/',
			'i' => '/^[-+]?\d+$/',
			'd' => '/^(?:[-+]?(?:\d+\.?\d*|\.\d+)(?:E[-+]?\d+)?|NAN|-?INF)$/i',
			'r' => '/^\d+$/',
			'R' => '/^\d+$/',
		);
		if ( ! preg_match( $rules[ $type ], $raw ) ) {
			return null;
		}
		$position = $end + 1;
		return array(
			't' => $type,
			'v' => $raw,
		);
	}

	/** Reads LENGTH:"TEXT" after the type letter and its colon; leaves the position after the closing quote. */
	private static function parse_quoted( $s, &$position ) {
		$colon = strpos( $s, ':', $position + 2 );
		if ( false === $colon ) {
			return null;
		}
		$length = substr( $s, $position + 2, $colon - $position - 2 );
		if ( ! ctype_digit( $length ) || '"' !== substr( $s, $colon + 1, 1 ) ) {
			return null;
		}
		$length = (int) $length;
		$start  = $colon + 2;
		$value  = (string) substr( $s, $start, $length );
		if ( strlen( $value ) !== $length || '"' !== substr( $s, $start + $length, 1 ) ) {
			return null;
		}
		$position = $start + $length + 1;
		return $value;
	}

	/** Reads COUNT:{key value …} and leaves the position after the closing brace. */
	private static function parse_items( $s, &$position, $depth ) {
		$colon = strpos( $s, ':', $position );
		if ( false === $colon ) {
			return null;
		}
		$count = substr( $s, $position, $colon - $position );
		if ( ! ctype_digit( $count ) || '{' !== substr( $s, $colon + 1, 1 ) ) {
			return null;
		}
		$position = $colon + 2;
		$items    = array();
		for ( $i = 0, $total = (int) $count; $i < $total; $i++ ) {
			$key = self::parse_node( $s, $position, $depth + 1 );
			if ( null === $key || ( 'i' !== $key['t'] && 's' !== $key['t'] ) ) {
				return null;
			}
			$value = self::parse_node( $s, $position, $depth + 1 );
			if ( null === $value ) {
				return null;
			}
			$items[] = array( $key, $value );
		}
		if ( '}' !== substr( $s, $position, 1 ) ) {
			return null;
		}
		++$position;
		return $items;
	}

	/** Serialized text of a parsed tree, with the lengths of changed strings rewritten. */
	public static function build( array $node ) {
		switch ( $node['t'] ) {
			case 'N':
				return 'N;';
			case 's':
			case 'E':
				return $node['t'] . ':' . strlen( $node['v'] ) . ':"' . $node['v'] . '";';
			case 'a':
			case 'O':
				$out = 'a' === $node['t']
					? 'a:'
					: 'O:' . strlen( $node['class'] ) . ':"' . $node['class'] . '":';
				$out .= count( $node['items'] ) . ':{';
				foreach ( $node['items'] as $item ) {
					$out .= self::build( $item[0] ) . self::build( $item[1] );
				}
				return $out . '}';
			default:
				return $node['t'] . ':' . $node['v'] . ';';
		}
	}

	/* Preview ------------------------------------------------------------ */

	/**
	 * Preview of a changed value: the first search text found in it with some
	 * text around it. Data changed only inside an encoding (base64, WPBakery
	 * blocks) has no readable match, so the first changed bytes are shown.
	 */
	public function change_excerpt( $old, $new, $context = 60 ) {
		$first = null;
		foreach ( $this->pairs as $index => $pair ) {
			$found = $this->find( $index, $old );
			if ( null !== $found && ( null === $first || $found[0] < $first[0] ) ) {
				$first = array( $found[0], $found[1], $pair );
			}
		}
		if ( null === $first ) {
			return self::excerpt( $old, $new, $context );
		}
		list( $at, $length, $pair ) = $first;
		$end  = $at + $length;
		$from = max( 0, $at - $context );
		return array(
			'before' => ( $from > 0 ? '…' : '' ) . self::cut( $old, $from, $at - $from ),
			'old'    => substr( $old, $at, $length ),
			'new'    => $pair[1],
			'after'  => self::cut( $old, $end, $context ) . ( $end + $context < strlen( $old ) ? '…' : '' ),
		);
	}

	/**
	 * The first changed spot of a value: some text before it, the old and the new
	 * part, and some text after it. Cut at UTF-8 letter boundaries.
	 */
	public static function excerpt( $old, $new, $context = 60, $limit = 160 ) {
		$old_length = strlen( $old );
		$new_length = strlen( $new );
		$shorter    = min( $old_length, $new_length );
		$start      = 0;
		while ( $start < $shorter && $old[ $start ] === $new[ $start ] ) {
			++$start;
		}
		$tail = 0;
		while ( $tail < $shorter - $start && $old[ $old_length - 1 - $tail ] === $new[ $new_length - 1 - $tail ] ) {
			++$tail;
		}
		// Whole letters only: step back to the first byte of a multibyte letter.
		while ( $start > 0 && ( ord( $old[ $start ] ?? "\0" ) & 0xC0 ) === 0x80 ) {
			--$start;
		}
		$from = max( 0, $start - $context );
		return array(
			'before' => ( $from > 0 ? '…' : '' ) . self::cut( $old, $from, $start - $from ),
			'old'    => self::cut( $old, $start, min( $limit, $old_length - $tail - $start ) ),
			'new'    => self::cut( $new, $start, min( $limit, $new_length - $tail - $start ) ),
			'after'  => self::cut( $old, $old_length - $tail, $context ) . ( $tail > $context ? '…' : '' ),
		);
	}

	private static function cut( $text, $start, $length ) {
		if ( $length <= 0 ) {
			return '';
		}
		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $text, $start, $length, 'UTF-8' );
		}
		return (string) substr( $text, $start, $length );
	}
}
