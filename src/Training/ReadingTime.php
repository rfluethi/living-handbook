<?php
/**
 * How long a lesson takes to read.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Training;

use LivingHandbook\PostType\Handbook;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts the words of a handbook page and turns them into minutes.
 *
 * A learning path said how many lessons it has, not how long it takes. For
 * someone planning an afternoon of onboarding the second number is the one
 * that matters. The count is kept as post meta when the page is saved, so the
 * entry page can add up the paths of a whole handbook without loading the
 * text of every lesson; a page saved before 0.83.0 is counted the first time
 * it is asked for.
 *
 * 200 words a minute is the common estimate for reading to learn rather than
 * to skim. Images, diagrams and code are not counted, so the figure is the
 * lower bound, and the page says "about".
 *
 * @since 0.83.0
 */
final class ReadingTime {

	/**
	 * Post meta holding the word count of a page.
	 */
	public const META_WORDS = '_living_handbook_words';

	/**
	 * Reading speed, words per minute.
	 */
	public const WORDS_PER_MINUTE = 200;

	/**
	 * Registers the hook that keeps the count current.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'save_post_' . Handbook::POST_TYPE, array( $this, 'store' ), 10, 2 );
	}

	/**
	 * Counts a page again when it is saved.
	 *
	 * @param int     $post_id Page id.
	 * @param WP_Post $post    The page.
	 * @return void
	 */
	public function store( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, self::META_WORDS, self::count( $post ) );
	}

	/**
	 * The word count of a page, from its meta or counted now.
	 *
	 * @param int $post_id Page id.
	 * @return int
	 */
	public static function words( int $post_id ): int {
		$stored = get_post_meta( $post_id, self::META_WORDS, true );
		if ( '' !== $stored && false !== $stored ) {
			return (int) $stored;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return 0;
		}
		$words = self::count( $post );
		update_post_meta( $post_id, self::META_WORDS, $words );

		return $words;
	}

	/**
	 * Minutes for a set of pages: their words added up, then divided, so ten
	 * short lessons do not count as ten minutes each.
	 *
	 * @param array<int, int> $post_ids Page ids.
	 * @return int Minutes, at least 1 when there is any text; 0 when there is none.
	 */
	public static function minutes( array $post_ids ): int {
		if ( array() === $post_ids ) {
			return 0;
		}
		update_meta_cache( 'post', $post_ids );
		$words = 0;
		foreach ( $post_ids as $post_id ) {
			$words += self::words( (int) $post_id );
		}

		return 0 === $words ? 0 : max( 1, (int) ceil( $words / self::WORDS_PER_MINUTE ) );
	}

	/**
	 * The label of a reading time.
	 *
	 * @param int $minutes Minutes.
	 * @return string Empty for 0.
	 */
	public static function label( int $minutes ): string {
		if ( $minutes <= 0 ) {
			return '';
		}

		/* translators: %d: reading time in minutes. */
		return sprintf( _n( 'about %d minute', 'about %d minutes', $minutes, 'living-handbook' ), $minutes );
	}

	/**
	 * Counts the words of a page's text. A page behind a password counts as
	 * empty: its length is part of what the password keeps.
	 *
	 * @param WP_Post $post The page.
	 * @return int
	 */
	public static function count( WP_Post $post ): int {
		if ( '' !== $post->post_password ) {
			return 0;
		}
		// Only blocks that carry prose (excerpt_remove_blocks() keeps those).
		// Code is read differently, and a diagram source is not read at all, so
		// preformatted text left by an imported page goes too.
		$html = excerpt_remove_blocks( $post->post_content );
		$html = (string) preg_replace( '#<pre\b.*?</pre>#is', ' ', $html );
		$text = wp_strip_all_tags( strip_shortcodes( $html ) );

		return (int) preg_match_all( '/[\p{L}\p{N}]+(?:[\'’.\-][\p{L}\p{N}]+)*/u', $text );
	}
}
