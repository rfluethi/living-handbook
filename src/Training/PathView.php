<?php
/**
 * What a learning path looks like on the frontend.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Training;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_Post;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the lesson list on a learning path, and the path bar on a lesson.
 *
 * How a lesson knows which path it is being read in: the links out of a path
 * carry it in the URL (`?living_handbook_path_id=<id>`). A page can sit in several paths, and
 * nothing on the page itself could say which one the reader came through. The
 * alternative, remembering it in the browser, would make the same URL mean
 * different things for different people and break the moment somebody shares a
 * link. Everything the path bar shows is therefore derived from the URL and
 * checked against the same access rules as the page itself.
 *
 * Progress in this stage lives in the browser and nowhere else: no table, no
 * user meta, no cookie, and so nothing personal to protect, export or delete.
 * The cost is stated plainly in the interface rather than hidden: it is a
 * guided path, not a record of attendance.
 */
final class PathView {

	/**
	 * The query argument that carries the path a lesson is read in.
	 */
	public const QUERY_ARG = 'living_handbook_path_id';

	/**
	 * Returns the learning path the current request is being read in, or 0.
	 *
	 * Reading a query argument, not acting on one: the value is cast to an int
	 * and then has to survive an access check before anything is rendered.
	 *
	 * @return int
	 */
	public static function current_path_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which path is being viewed; nothing is written, and the id is checked against the access rules below.
		$raw = isset( $_GET[ self::QUERY_ARG ] ) ? absint( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : 0;

		return $raw;
	}

	/**
	 * Adds the path argument to a lesson link.
	 *
	 * @param string $url         Lesson permalink.
	 * @param int    $training_id Learning path id.
	 * @return string
	 */
	public static function lesson_url( string $url, int $training_id ): string {
		if ( '' === $url || $training_id <= 0 ) {
			return $url;
		}

		return add_query_arg( self::QUERY_ARG, $training_id, $url );
	}

	/**
	 * Renders the lesson list of the learning path being viewed.
	 *
	 * @return string
	 */
	public static function render_lessons(): string {
		$post = get_post();
		if ( ! $post instanceof WP_Post || Training::POST_TYPE !== $post->post_type || ! Training::is_enabled() ) {
			return '';
		}

		// The lesson list is the content of a path, and a password on the path
		// protects it. Core keeps the path's own text behind the password form,
		// but this block sits beside the content in the template, and up to
		// 0.75.1 it listed every lesson, linked, with a start button, under a
		// form that asked for the password.
		if ( post_password_required( $post ) ) {
			return '';
		}

		$user_id = get_current_user_id();
		$lessons = Lessons::visible( $post->ID, $user_id );
		$total   = count( $lessons );

		if ( 0 === $total ) {
			return '<div class="living-handbook-path"><p class="living-handbook-path__empty">'
				. esc_html__( 'This learning path has no lessons yet.', 'living-handbook' )
				. '</p></div>';
		}

		// Sections (0.83.0): a heading stands before the lesson it was given
		// to. When this reader does not see that lesson, the heading moves on
		// to the next one they do see, so a group never loses its title. The
		// list is split into one numbered list per section, numbered on.
		$stored_ids = Lessons::stored( $post->ID );
		$visible    = array_flip( wp_list_pluck( $lessons, 'ID' ) );
		$sections   = Lessons::sections( $post->ID );
		$headings   = array();
		$pending    = '';
		foreach ( $stored_ids as $stored_id ) {
			$pending = $sections[ $stored_id ] ?? $pending;
			if ( isset( $visible[ $stored_id ] ) && '' !== $pending ) {
				$headings[ $stored_id ] = $pending;
				$pending                = '';
			}
		}

		// The word counts of all lessons in one query, not one per lesson.
		update_meta_cache( 'post', array_keys( $visible ) );

		// Read on the server for a signed-in reader (Progress), in the browser
		// for everybody; the script merges the two.
		$read    = array_flip( Progress::read( $user_id, $post->ID ) );
		$minutes = array();
		$groups  = '';
		$items   = '';
		$open_at = 1;
		foreach ( $lessons as $index => $lesson ) {
			if ( isset( $headings[ $lesson->ID ] ) ) {
				$groups .= self::lesson_group( $items, $open_at );
				$groups .= '<h2 class="living-handbook-path__section">' . esc_html( $headings[ $lesson->ID ] ) . '</h2>';
				$items   = '';
				$open_at = $index + 1;
			}
			$permalink = get_permalink( $lesson->ID );
			$url       = is_string( $permalink ) ? self::lesson_url( $permalink, $post->ID ) : '';
			$time      = ReadingTime::label( ReadingTime::minutes( array( $lesson->ID ) ) );
			$is_read   = isset( $read[ $lesson->ID ] );

			$minutes[] = $lesson->ID;
			$items    .= sprintf(
				'<li class="living-handbook-path__item%6$s" data-lesson="%1$s">'
				. '<span class="living-handbook-path__number" aria-hidden="true">%2$s</span>'
				. '<a class="living-handbook-path__link" href="%3$s">%4$s</a>'
				. '%7$s'
				. '<span class="living-handbook-path__state" data-done-label="%5$s">%8$s</span>'
				. '</li>',
				esc_attr( (string) $lesson->ID ),
				esc_html( (string) ( $index + 1 ) ),
				esc_url( $url ),
				esc_html( get_the_title( $lesson->ID ) ),
				esc_attr__( 'read', 'living-handbook' ),
				$is_read ? ' is-read' : '',
				'' === $time ? '' : ' <span class="living-handbook-path__time">' . esc_html( $time ) . '</span>',
				$is_read ? esc_html__( 'read', 'living-handbook' ) : ''
			);
		}
		$groups .= self::lesson_group( $items, $open_at );

		$first      = $lessons[0];
		$first_link = get_permalink( $first->ID );
		$start      = is_string( $first_link ) ? self::lesson_url( $first_link, $post->ID ) : '';

		/* translators: %d: number of lessons in a learning path. */
		$count_label = sprintf( _n( '%d lesson', '%d lessons', $total, 'living-handbook' ), $total );
		$total_time  = ReadingTime::label( ReadingTime::minutes( $minutes ) );
		if ( '' !== $total_time ) {
			/* translators: 1: number of lessons ("8 lessons"), 2: reading time ("about 35 minutes"). */
			$count_label = sprintf( __( '%1$s, %2$s', 'living-handbook' ), $count_label, $total_time );
		}

		// The progress line ("2 of 8 lessons read") is written by the script,
		// which knows how many have been read, but its plural form follows the
		// number of lessons, which is known here. So the sentence is chosen
		// here with the total already in it, and the script only puts in the
		// read count (%1$d). It used to be one fixed string for every total.
		$progress = str_replace(
			'%2$d',
			(string) $total,
			/* translators: 1: lessons already read, 2: lessons in the learning path. */
			_n( '%1$d of %2$d lesson read', '%1$d of %2$d lessons read', $total, 'living-handbook' )
		);

		$note = $user_id > 0
			? __( 'What you have read is saved with your account and counts once you reach the end of a lesson.', 'living-handbook' )
			: __( 'What you have read is remembered in this browser only, so it is gone when you clear the browser data or switch device.', 'living-handbook' );

		return sprintf(
			'<div class="living-handbook-path" data-path="%1$s" data-total="%2$s" data-progress="%8$s" data-read="%9$s">'
			. '<p class="living-handbook-path__progress" role="status">%3$s</p>'
			. '%4$s'
			. '<p class="living-handbook-path__start"><a class="living-handbook-path__button" href="%5$s">%6$s</a></p>'
			. '<p class="living-handbook-path__note">%7$s</p>'
			. '</div>',
			esc_attr( (string) $post->ID ),
			esc_attr( (string) $total ),
			esc_html( $count_label ),
			$groups,
			esc_url( $start ),
			esc_html__( 'Start', 'living-handbook' ),
			esc_html( $note ),
			esc_attr( $progress ),
			esc_attr( (string) wp_json_encode( array_keys( $read ) ) )
		);
	}

	/**
	 * One numbered list of lessons, numbered from where the section starts.
	 *
	 * @since 0.83.0
	 *
	 * @param string $items Rendered list items.
	 * @param int    $start Number of the first item.
	 * @return string Empty when there are no items.
	 */
	private static function lesson_group( string $items, int $start ): string {
		if ( '' === $items ) {
			return '';
		}

		return '<ol class="living-handbook-path__list"' . ( $start > 1 ? ' start="' . esc_attr( (string) $start ) . '"' : '' ) . '>' . $items . '</ol>';
	}

	/**
	 * Renders the learning paths of the handbook whose entry page is being shown.
	 *
	 * Without this a path could only be reached by somebody sending its link
	 * around, because the type has no archive and appears in no navigation: the
	 * lessons are the handbook's pages, and the path itself would be the one
	 * thing nobody can find. It renders nothing when there are no paths, so an
	 * entry page that has none looks exactly as it did before.
	 *
	 * @return string
	 */
	public static function render_paths(): string {
		if ( ! Training::is_enabled() ) {
			return '';
		}

		$term = get_queried_object();
		if ( ! $term instanceof WP_Term || Handbooks::TAXONOMY !== $term->taxonomy ) {
			return '';
		}

		$user_id = get_current_user_id();
		$paths   = Lessons::paths_of_handbook( (int) $term->term_id, $user_id );
		if ( array() === $paths ) {
			return '';
		}

		// The lessons of all paths at once, rather than path by path.
		$lessons = Lessons::visible_ids_for( wp_list_pluck( $paths, 'ID' ), $user_id );

		$all_lessons = array_merge( array(), ...array_values( $lessons ) );
		if ( array() !== $all_lessons ) {
			update_meta_cache( 'post', $all_lessons );
		}

		$items = '';
		foreach ( $paths as $path ) {
			$permalink = get_permalink( $path->ID );
			if ( ! is_string( $permalink ) ) {
				continue;
			}
			$count = count( $lessons[ $path->ID ] ?? array() );
			/* translators: %d: number of lessons in a learning path. */
			$label = sprintf( _n( '%d lesson', '%d lessons', $count, 'living-handbook' ), $count );
			// The word counts are post meta, read for all lessons in one query.
			$time = ReadingTime::label( ReadingTime::minutes( $lessons[ $path->ID ] ?? array() ) );
			if ( '' !== $time ) {
				/* translators: 1: number of lessons ("8 lessons"), 2: reading time ("about 35 minutes"). */
				$label = sprintf( __( '%1$s, %2$s', 'living-handbook' ), $label, $time );
			}

			$items .= sprintf(
				'<li class="living-handbook-paths__item"><a href="%1$s">%2$s</a> <span class="living-handbook-paths__count">%3$s</span></li>',
				esc_url( $permalink ),
				esc_html( get_the_title( $path->ID ) ),
				esc_html( $label )
			);
		}

		if ( '' === $items ) {
			return '';
		}

		// A unique id per rendering: the block can sit on a page twice (in the
		// template and in the content, or in two columns), and up to 0.75.1 both
		// copies carried the same fixed id, so the second label pointed at the
		// first heading and the page held a duplicate id.
		$title = wp_unique_id( 'living-handbook-paths-title-' );

		return '<nav class="living-handbook-paths" aria-labelledby="' . esc_attr( $title ) . '">'
			. '<h2 class="living-handbook-paths__title" id="' . esc_attr( $title ) . '">'
			. esc_html__( 'Learning paths', 'living-handbook' )
			. '</h2><ul class="living-handbook-paths__list">' . $items . '</ul></nav>';
	}

	/**
	 * Whether a path in this state may put its bar on a lesson.
	 *
	 * A published path does, for everyone who may read it. A path that is not
	 * published yet does only for people who may edit it: up to 0.75.1 it never
	 * did, so whoever built a path could not walk through it before publishing
	 * it, which is the moment it matters most. Readers
	 * cannot reach an unpublished path anyway; the edit right keeps it that way
	 * even for a URL that names one.
	 *
	 * @param WP_Post $training The path.
	 * @return bool
	 */
	private static function shows_bar_for( WP_Post $training ): bool {
		if ( 'publish' === $training->post_status ) {
			return true;
		}
		if ( ! in_array( $training->post_status, array( 'draft', 'pending', 'future', 'private' ), true ) ) {
			return false;
		}
		return current_user_can( 'edit_post', $training->ID );
	}

	/**
	 * Renders the path bar on a handbook page that is being read as a lesson.
	 *
	 * Renders nothing at all unless every condition holds: the module is on, the
	 * URL names a path, that path exists and is published (or the reader may
	 * edit it, see shows_bar_for()), the reader may view it, and this page is
	 * one of its lessons for this reader. A page that is
	 * not in the path renders nothing rather than an error, because the argument
	 * can be stale, guessed or simply wrong, and none of that is worth a message.
	 *
	 * @since 0.83.0 The $at_end parameter.
	 *
	 * @param bool $at_end Whether this is the bar below the text rather than the
	 *                     one above the title.
	 * @return string
	 */
	public static function render_path_nav( bool $at_end = false ): string {
		if ( ! Training::is_enabled() ) {
			return '';
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post || Handbook::POST_TYPE !== $post->post_type ) {
			return '';
		}

		$training_id = self::current_path_id();
		if ( $training_id <= 0 ) {
			return '';
		}

		$training = get_post( $training_id );
		if ( ! $training instanceof WP_Post
			|| Training::POST_TYPE !== $training->post_type
			|| ! self::shows_bar_for( $training ) ) {
			return '';
		}

		$user_id = get_current_user_id();
		if ( ! AccessController::can_view_post( $training_id, $user_id ) ) {
			return '';
		}

		$lessons  = Lessons::visible( $training_id, $user_id );
		$total    = count( $lessons );
		$position = Lessons::position_in( $lessons, $post->ID );
		if ( 0 === $position ) {
			return '';
		}

		$path_link = get_permalink( $training_id );
		$path_url  = is_string( $path_link ) ? $path_link : '';

		$links = '';
		if ( $position > 1 ) {
			$links .= self::step_link( $lessons[ $position - 2 ], $training_id, __( 'Previous', 'living-handbook' ), 'prev' );
		}
		if ( $position < $total ) {
			$links .= self::step_link( $lessons[ $position ], $training_id, __( 'Next', 'living-handbook' ), 'next' );
		}

		// The bar stands twice in the shipped template: above the title, and
		// again below the text, where a reader who has finished the lesson
		// looks for the next one. Two navigation landmarks need two names, or a
		// screen reader lists "Learning path" twice.
		$label = $at_end
			? __( 'Learning path, continue', 'living-handbook' )
			: __( 'Learning path', 'living-handbook' );

		return sprintf(
			'<nav class="living-handbook-pathbar%8$s" data-path="%1$s" data-lesson="%2$s" aria-label="%3$s">'
			. '<p class="living-handbook-pathbar__where"><a href="%4$s">%5$s</a> <span class="living-handbook-pathbar__position">%6$s</span></p>'
			. '<p class="living-handbook-pathbar__steps">%7$s</p>'
			. '</nav>',
			esc_attr( (string) $training_id ),
			esc_attr( (string) $post->ID ),
			esc_attr( $label ),
			esc_url( $path_url ),
			esc_html( get_the_title( $training_id ) ),
			esc_html(
				sprintf(
					/* translators: 1: position of this lesson, 2: number of lessons. */
					__( 'Lesson %1$d of %2$d', 'living-handbook' ),
					$position,
					$total
				)
			),
			$links,
			$at_end ? ' living-handbook-pathbar--end' : ''
		);
	}

	/**
	 * Returns one step link of the path bar.
	 *
	 * @param WP_Post $lesson      The lesson to link to.
	 * @param int     $training_id Learning path id.
	 * @param string  $label       Visible label.
	 * @param string  $direction   'prev' or 'next'.
	 * @return string
	 */
	private static function step_link( WP_Post $lesson, int $training_id, string $label, string $direction ): string {
		$permalink = get_permalink( $lesson->ID );
		if ( ! is_string( $permalink ) ) {
			return '';
		}

		return sprintf(
			'<a class="living-handbook-pathbar__step living-handbook-pathbar__step--%1$s" href="%2$s" rel="%1$s">'
			// The space is for the accessible name, see Frontend\PageNav::render().
			. '<span class="living-handbook-pathbar__direction">%3$s</span> '
			. '<span class="living-handbook-pathbar__title">%4$s</span></a>',
			esc_attr( $direction ),
			esc_url( self::lesson_url( $permalink, $training_id ) ),
			esc_html( $label ),
			esc_html( get_the_title( $lesson->ID ) )
		);
	}
}
