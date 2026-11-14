<?php
/**
 * Protected files on pages that more people may read.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Files;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Admin\EditorNotices;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Handbook\Readership;
use WP_Post;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds protected files shown where not everyone may have them.
 *
 * A file of a handbook that is not public lives in the protected folder and
 * goes out only to whoever may read its page (FileDelivery::may_read()). Shown
 * on a public page, it appears there as a missing image or a broken link to
 * every reader who may not read its handbook. Nothing is leaked, but the page
 * looks broken, so the author hears of it:
 *
 * - in the editor, after every save (EditorNotices);
 * - on the Access tab of the settings, in a check over the most recently
 *   changed published pages, run on demand.
 *
 * Not when a file moves: one move would have to search every public page.
 *
 * A file counts as used when its address is in the content (also an old one,
 * as ProtectedFiles::rewrite_moved() corrects it on output) or when an image
 * or file block names it by id.
 *
 * @since 0.84.0
 */
final class ProtectedFileUse {

	/**
	 * Name of the REST field carrying the warning text.
	 */
	public const FIELD = 'living_handbook_file_notice';

	/**
	 * The admin-post action of the check.
	 */
	public const ACTION_SCAN = 'living_handbook_file_use_scan';

	/**
	 * Where the last check is kept.
	 */
	public const OPTION_REPORT = 'living_handbook_file_use_report';

	/**
	 * How many pages one check reads, newest change first.
	 */
	public const SCAN_LIMIT = 200;

	/**
	 * How many files the editor warning names.
	 */
	private const NAMED = 5;

	/**
	 * Registers the warning and the check.
	 *
	 * @return void
	 */
	public function register(): void {
		EditorNotices::add(
			self::FIELD,
			array(),
			array( __CLASS__, 'message' ),
			static fn(): string => __( 'Warning when the page shows files that fewer people may read than the page.', 'living-handbook' )
		);
		add_action( 'admin_post_' . self::ACTION_SCAN, array( $this, 'handle_scan' ) );
	}

	/**
	 * The protected attachments a piece of content uses.
	 *
	 * @param string $content Post content.
	 * @return int[] Attachment ids.
	 */
	public static function attachments_in( string $content ): array {
		$ids = array();

		$content = (string) ProtectedFiles::rewrite_moved( $content );
		$folder  = ProtectedFiles::folder();
		$base    = (string) wp_parse_url( $folder['url'], PHP_URL_PATH );
		if ( '' !== $base && preg_match_all( '#' . preg_quote( $base, '#' ) . '/([^"\'\s<>?\#)]+)#', $content, $found ) ) {
			foreach ( array_unique( $found[1] ) as $relative ) {
				$relative = FileDelivery::normalise( rawurldecode( html_entity_decode( (string) $relative ) ) );
				if ( null !== $relative ) {
					$ids[] = FileDelivery::attachment_for( $relative );
				}
			}
		}

		if ( preg_match_all( '#\bwp-image-(\d+)\b#', $content, $found ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $found[1] ) );
		}
		if ( preg_match_all( '#<!--\s+wp:(?:image|file|video|audio|cover|media-text)\s+\{[^}]*"(?:id|mediaId)":(\d+)#', $content, $found ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $found[1] ) );
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( array() !== $ids ) {
			update_meta_cache( 'post', $ids );
		}

		return array_values( array_filter( $ids, array( ProtectedFiles::class, 'is_protected' ) ) );
	}

	/**
	 * The protected files of a post that fewer people may read than the post.
	 *
	 * @param int $post_id Post id.
	 * @return int[] Attachment ids.
	 */
	public static function conflicts( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'attachment' === $post->post_type ) {
			return array();
		}

		$guarded = in_array( $post->post_type, AccessController::guarded_post_types(), true );
		$own     = $guarded ? Handbooks::for_post( $post_id ) : 0;
		$page    = Readership::of_post( $post_id );
		// A handbook page in no handbook is not out yet, and a private post is
		// read by those who read everything.
		if ( ( $guarded && $own <= 0 ) || ( ! $guarded && Readership::FEWER === $page ) ) {
			return array();
		}

		$found = array();
		foreach ( self::attachments_in( $post->post_content ) as $attachment_id ) {
			$parent = (int) wp_get_post_parent_id( $attachment_id );
			// A file whose page needs no protection is on its way out of the folder.
			if ( $parent === $post_id || ! ProtectedFiles::protects( $parent ) ) {
				continue;
			}
			$theirs = Handbooks::for_post( $parent );
			if ( $guarded && $theirs === $own ) {
				continue;
			}
			if ( Readership::stricter( Readership::of_handbook( $theirs ), $page ) ) {
				$found[] = $attachment_id;
			}
		}

		return $found;
	}

	/**
	 * The editor warning for a post, or an empty string.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function message( int $post_id ): string {
		$conflicts = self::conflicts( $post_id );
		if ( array() === $conflicts ) {
			return '';
		}

		$names = array_map( array( __CLASS__, 'describe' ), array_slice( $conflicts, 0, self::NAMED ) );
		$more  = count( $conflicts ) - count( $names );
		$list  = implode( ', ', $names );
		if ( $more > 0 ) {
			/* translators: 1: list of files, 2: number of further files. */
			$list = sprintf( _n( '%1$s and %2$d more', '%1$s and %2$d more', $more, 'living-handbook' ), $list, $more );
		}

		return sprintf(
			/* translators: %s: list of files with their handbooks. */
			__( 'This page shows files from handbooks that fewer people may read: %s. Readers who may not read those handbooks see a missing image or a broken link. Upload the file to this page instead, if it may be seen here.', 'living-handbook' ),
			$list
		);
	}

	/**
	 * A file and its handbook, for the warning and the report.
	 *
	 * @param int $attachment_id Attachment.
	 * @return string
	 */
	public static function describe( int $attachment_id ): string {
		$name    = get_the_title( $attachment_id );
		$name    = '' !== $name ? $name : wp_basename( (string) get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$term_id = Handbooks::for_post( (int) wp_get_post_parent_id( $attachment_id ) );
		$term    = $term_id > 0 ? get_term( $term_id, Handbooks::TAXONOMY ) : null;
		$where   = $term instanceof WP_Term ? $term->name : __( 'no handbook', 'living-handbook' );

		/* translators: 1: file title, 2: handbook name. */
		return sprintf( __( '"%1$s" (%2$s)', 'living-handbook' ), $name, $where );
	}

	/**
	 * Checks the most recently changed published pages.
	 *
	 * @param int $limit How many pages to read.
	 * @return array{time:int, scanned:int, pages:array<int, int[]>}
	 */
	public static function scan( int $limit = self::SCAN_LIMIT ): array {
		global $wpdb;

		$types = EditorNotices::types( array() );
		$pages = array();
		$ids   = array();
		if ( array() !== $types ) {
			$in = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a check run on demand; the placeholders are built above.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ( $in ) AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_modified_gmt DESC LIMIT %d",
					array_merge(
						$types,
						array(
							'%' . $wpdb->esc_like( 'wp-image-' ) . '%',
							'%' . $wpdb->esc_like( '/uploads/' ) . '%',
							'%' . $wpdb->esc_like( '<!-- wp:' ) . '%"id":%',
							$limit,
						)
					)
				)
			);
			// phpcs:enable
			$ids = array_map( 'intval', (array) $ids );
			if ( array() !== $ids ) {
				_prime_post_caches( $ids, false, false );
			}
			foreach ( $ids as $post_id ) {
				$conflicts = self::conflicts( $post_id );
				if ( array() !== $conflicts ) {
					$pages[ $post_id ] = $conflicts;
				}
			}
		}

		return array(
			'time'    => time(),
			'scanned' => count( $ids ),
			'pages'   => $pages,
		);
	}

	/**
	 * Runs the check, keeps the result and returns to the Access tab.
	 *
	 * @return void
	 */
	public function handle_scan(): void {
		check_admin_referer( self::ACTION_SCAN );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'living-handbook' ) );
		}
		update_option( self::OPTION_REPORT, self::scan(), false );
		ProtectionAdmin::back_to_tab();
	}

	/**
	 * The check on the Access tab: the button and the last result.
	 *
	 * @return void
	 */
	public static function render_report(): void {
		echo '<h3>' . esc_html__( 'Protected files on public pages', 'living-handbook' ) . '</h3>';
		/* translators: %d: number of pages the check reads. */
		echo '<p>' . esc_html( sprintf( __( 'Finds protected files shown on pages that more people may read, where some readers see a missing image or a broken link. The check reads the %d most recently changed published pages; the editor warns on every save.', 'living-handbook' ), self::SCAN_LIMIT ) ) . '</p>';

		echo '<p>' . ProtectionAdmin::button( self::ACTION_SCAN, __( 'Check public pages', 'living-handbook' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().

		$report = get_option( self::OPTION_REPORT );
		if ( ! is_array( $report ) || ! isset( $report['time'], $report['scanned'], $report['pages'] ) || ! is_array( $report['pages'] ) ) {
			return;
		}

		$when = wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $report['time'] );
		if ( array() === $report['pages'] ) {
			/* translators: 1: number of pages read, 2: date and time of the check. */
			echo '<div class="notice inline notice-success"><p>' . esc_html( sprintf( _n( 'No problems in %1$d page, checked %2$s.', 'No problems in %1$d pages, checked %2$s.', (int) $report['scanned'], 'living-handbook' ), (int) $report['scanned'], $when ) ) . '</p></div>';
			return;
		}

		/* translators: 1: number of pages with problems, 2: date and time of the check. */
		echo '<div class="notice inline notice-warning"><p>' . esc_html( sprintf( _n( '%1$d page shows protected files to readers who may not have them, checked %2$s:', '%1$d pages show protected files to readers who may not have them, checked %2$s:', count( $report['pages'] ), 'living-handbook' ), count( $report['pages'] ), $when ) ) . '</p></div>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'living-handbook' ) . '</th><th scope="col">' . esc_html__( 'Files', 'living-handbook' ) . '</th></tr></thead><tbody>';
		foreach ( $report['pages'] as $post_id => $files ) {
			$post_id = (int) $post_id;
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$link  = get_edit_post_link( $post_id );
			$title = get_the_title( $post_id );
			$title = '' !== $title ? $title : __( '(no title)', 'living-handbook' );
			echo '<tr><td>' . ( null !== $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</td>';
			echo '<td>' . esc_html( implode( ', ', array_map( array( __CLASS__, 'describe' ), array_map( 'intval', (array) $files ) ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
