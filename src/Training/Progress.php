<?php
/**
 * What a signed-in reader has read of a learning path.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Training;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Frontend\Filters;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the lessons a signed-in reader has read, with the account.
 *
 * Up to 0.82.0 the progress lived in the browser's local storage only: gone
 * with the browser data, not there on the next device. For a guest that is
 * still the only place, and it stays. A signed-in reader's progress is kept as
 * a user option as well: per path, the lessons read and when. A user option
 * rather than user meta because a network shares its users but not its paths,
 * and path 12 on one site is another path than 12 on the next.
 *
 * What is kept is the least that answers "how far am I": lesson ids and a
 * date. It is listed by the privacy exporter, removed by the eraser, and
 * removed on uninstall. Nobody but the reader sees it; a view for whoever
 * runs the training is a separate question (personal data of others) and
 * not part of this.
 *
 * @since 0.83.0
 */
final class Progress {

	/**
	 * User option (site-prefixed user meta): path id => (lesson id => time).
	 */
	public const OPTION = 'living_handbook_path_progress';

	/**
	 * REST route that records a lesson as read.
	 */
	public const REST_ROUTE = '/path-progress';

	/**
	 * Registers the REST route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
	}

	/**
	 * Registers POST living-handbook/v1/path-progress.
	 *
	 * @return void
	 */
	public function register_rest(): void {
		register_rest_route(
			Filters::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_mark' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'path'   => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'lesson' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Records a lesson as read, when it is a lesson of the path this reader
	 * sees.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_mark( WP_REST_Request $request ): WP_REST_Response {
		$user_id = get_current_user_id();
		$path_id = (int) $request->get_param( 'path' );
		$lesson  = (int) $request->get_param( 'lesson' );

		$path = get_post( $path_id );
		if ( ! Training::is_enabled()
			|| ! $path instanceof WP_Post
			|| Training::POST_TYPE !== $path->post_type
			|| 'publish' !== $path->post_status
			|| ! AccessController::can_view_post( $path_id, $user_id ) ) {
			return new WP_REST_Response( array( 'code' => 'living_handbook_no_path' ), 404 );
		}
		$lessons = Lessons::visible_ids_for( array( $path_id ), $user_id )[ $path_id ] ?? array();
		if ( ! in_array( $lesson, $lessons, true ) ) {
			return new WP_REST_Response( array( 'code' => 'living_handbook_no_lesson' ), 404 );
		}

		self::mark( $user_id, $path_id, $lesson );

		return new WP_REST_Response( array( 'read' => self::read( $user_id, $path_id ) ), 200 );
	}

	/**
	 * Records a lesson as read. The first time counts; reading it again does
	 * not move the date.
	 *
	 * @param int $user_id User id.
	 * @param int $path_id Learning path id.
	 * @param int $lesson  Lesson id.
	 * @return void
	 */
	public static function mark( int $user_id, int $path_id, int $lesson ): void {
		$all = self::all( $user_id );
		if ( isset( $all[ $path_id ][ $lesson ] ) ) {
			return;
		}
		$all[ $path_id ][ $lesson ] = time();
		update_user_option( $user_id, self::OPTION, $all );
	}

	/**
	 * The lessons of a path this reader has read, in the order they were read.
	 *
	 * @param int $user_id User id; 0 reads nothing.
	 * @param int $path_id Learning path id.
	 * @return array<int, int>
	 */
	public static function read( int $user_id, int $path_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}

		return array_map( 'intval', array_keys( self::all( $user_id )[ $path_id ] ?? array() ) );
	}

	/**
	 * Everything kept for a reader on this site, cleaned to its shape.
	 *
	 * @param int $user_id User id.
	 * @return array<int, array<int, int>> Path id => (lesson id => Unix time).
	 */
	public static function all( int $user_id ): array {
		$raw = get_user_option( self::OPTION, $user_id );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $path_id => $lessons ) {
			if ( ! is_array( $lessons ) || (int) $path_id <= 0 ) {
				continue;
			}
			foreach ( $lessons as $lesson => $time ) {
				if ( (int) $lesson > 0 ) {
					$out[ (int) $path_id ][ (int) $lesson ] = (int) $time;
				}
			}
		}

		return $out;
	}

	/**
	 * Forgets everything kept for a reader on this site.
	 *
	 * @param int $user_id User id.
	 * @return bool Whether there was anything.
	 */
	public static function forget( int $user_id ): bool {
		if ( array() === self::all( $user_id ) ) {
			return false;
		}
		delete_user_option( $user_id, self::OPTION );

		return true;
	}
}
