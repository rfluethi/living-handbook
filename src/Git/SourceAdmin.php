<?php
/**
 * The source of a handbook page in the editor and in the page list.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

use LivingHandbook\Admin\ListScreen;
use LivingHandbook\Import\Postprocessor;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Settings;
use LivingHandbook\Support\PostIds;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets an editor choose where a page is kept, WordPress or GitHub, and shows
 * the result: the source box in the editor, the lock on synced pages, the
 * notices about failed syncs, the source column and filter of the page list,
 * and the "sync now" action.
 *
 * GitSync wires these hooks and does the pulling. Split out of GitSync in
 * 0.83.0, unchanged in behaviour.
 *
 * @since 0.83.0
 */
final class SourceAdmin {

	/**
	 * The sync the pages are created and pulled through.
	 *
	 * @var GitSync
	 */
	private GitSync $sync;

	/**
	 * Takes the sync the pages are created and pulled through.
	 *
	 * @param GitSync|null $sync The sync; a new one when none is given.
	 */
	public function __construct( ?GitSync $sync = null ) {
		$this->sync = $sync ?? new GitSync();
	}

	/**
	 * How many failed pages the sync notice names before it counts the rest.
	 */
	private const MAX_NOTICE_PAGES = 10;

	/**
	 * Registers the source and Markdown URL meta.
	 *
	 * Neither key is in the REST API. Nothing in the editor reads them there:
	 * the source box is a classic meta box that posts with the form. Up to
	 * 0.75.1 both were writable over REST for anybody with edit_post, which
	 * let a contributor set a GitHub source the source box refuses them, and
	 * the scheduled sync then stored that page's images in the media library.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		// The same rule as the source box: edit this post, and upload files,
		// because every pull sideloads the images the Markdown references.
		// WordPress passes the object id as the third argument.
		$auth = static function ( $allowed, $meta_key, $object_id ): bool {
			unset( $allowed, $meta_key );
			return current_user_can( 'edit_post', (int) $object_id ) && self::may_pull();
		};
		register_post_meta(
			Handbook::POST_TYPE,
			GitSync::META_SOURCE,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => GitSync::SOURCE_WORDPRESS,
				'show_in_rest'      => false,
				// Only the two known values; anything else would leave a page in a
				// state neither the editor lock nor the sync knows how to read.
				'sanitize_callback' => static function ( $value ): string {
					return GitSync::SOURCE_GITHUB === $value ? GitSync::SOURCE_GITHUB : GitSync::SOURCE_WORDPRESS;
				},
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			Handbook::POST_TYPE,
			GitSync::META_URL,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => false,
				// The host allowlist is checked again before every fetch; this only
				// keeps the stored value a URL.
				'sanitize_callback' => static function ( $value ): string {
					return esc_url_raw( trim( (string) $value ) );
				},
				'auth_callback'     => $auth,
			)
		);
	}

	/**
	 * Registers the source meta box.
	 *
	 * @return void
	 */
	public function add_meta_box(): void {
		add_meta_box(
			'living_handbook_git',
			__( 'Source', 'living-handbook' ),
			array( $this, 'render_meta_box' ),
			Handbook::POST_TYPE,
			'side'
		);
	}

	/**
	 * Renders the source meta box.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'living_handbook_git', 'living_handbook_git_nonce' );
		$source = (string) get_post_meta( $post->ID, GitSync::META_SOURCE, true );
		if ( '' === $source ) {
			$source = GitSync::SOURCE_WORDPRESS;
		}
		$url      = (string) get_post_meta( $post->ID, GitSync::META_URL, true );
		$status   = (string) get_post_meta( $post->ID, GitSync::META_STATUS, true );
		$may_pull = self::may_pull();
		?>
		<p><label><input type="radio" name="living_handbook_source" value="wordpress" <?php checked( GitSync::SOURCE_WORDPRESS, $source ); ?>> <?php esc_html_e( 'Maintained in WordPress', 'living-handbook' ); ?></label></p>
		<p><label><input type="radio" name="living_handbook_source" value="github" <?php checked( GitSync::SOURCE_GITHUB, $source ); ?> <?php disabled( ! $may_pull && GitSync::SOURCE_GITHUB !== $source ); ?>> <?php esc_html_e( 'Synced from GitHub', 'living-handbook' ); ?></label></p>
		<?php if ( ! $may_pull ) : ?>
			<p class="description"><?php esc_html_e( 'Only someone who may upload files can set GitHub as the source or change it, because a sync stores the page\'s images in the media library.', 'living-handbook' ); ?></p>
		<?php endif; ?>
		<p>
			<label for="living_handbook_markdown_source"><?php esc_html_e( 'Markdown source (raw or blob URL)', 'living-handbook' ); ?></label>
			<input type="url" id="living_handbook_markdown_source" name="living_handbook_markdown_source" value="<?php echo esc_attr( $url ); ?>" class="widefat" placeholder="https://github.com/owner/repo/blob/main/page.md" <?php wp_readonly( ! $may_pull && GitSync::SOURCE_GITHUB === $source ); ?>>
		</p>
		<?php if ( $may_pull && GitSync::SOURCE_GITHUB === $source && '' !== $url ) : ?>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=living_handbook_git_sync_now&post=' . $post->ID ), 'living_handbook_git_sync_now_' . $post->ID ) ); ?>"><?php esc_html_e( 'Sync now', 'living-handbook' ); ?></a>
			</p>
		<?php endif; ?>
		<?php if ( '' !== $status ) : ?>
			<p class="description"><?php esc_html_e( 'Last sync:', 'living-handbook' ); ?> <?php echo esc_html( $status ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'A GitHub page is pulled when you save it, and its content editor is locked. Change the source here.', 'living-handbook' ); ?></p>
		<?php
	}

	/**
	 * Saves the source box fields, then pulls the page if it is GitHub-sourced.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public function save_meta( int $post_id ): void {
		if ( GitSync::is_syncing() || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['living_handbook_git_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['living_handbook_git_nonce'] ) ), 'living_handbook_git' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw    = isset( $_POST['living_handbook_source'] ) ? sanitize_text_field( wp_unslash( $_POST['living_handbook_source'] ) ) : '';
		$source = GitSync::SOURCE_GITHUB === $raw ? GitSync::SOURCE_GITHUB : GitSync::SOURCE_WORDPRESS;
		if ( GitSync::SOURCE_GITHUB === $source && ! self::may_pull() ) {
			// Source and address stay as they are. Saving a GitHub source pulls
			// the page now and on every scheduled run, and every pull stores the
			// images it references in the media library; edit_post alone let a
			// contributor, who may not upload a file, have the sync do it for
			// them from any repository.
			return;
		}
		update_post_meta( $post_id, GitSync::META_SOURCE, $source );

		// Sanitize on the way in, then normalize the blob URL and validate it as
		// a URL.
		$raw_url = isset( $_POST['living_handbook_markdown_source'] )
			? sanitize_text_field( wp_unslash( $_POST['living_handbook_markdown_source'] ) )
			: '';
		$url     = esc_url_raw( GitSync::normalize_url( $raw_url ) );
		update_post_meta( $post_id, GitSync::META_URL, $url );

		if ( GitSync::SOURCE_GITHUB === $source && '' !== $url ) {
			$this->sync->sync_page( $post_id );
			// The finalize pass writes the post again; guard against re-entering
			// this save handler (the nonce is still present in this request).
			GitSync::set_syncing( true );
			try {
				Postprocessor::finalize( array( $post_id ) );
			} finally {
				GitSync::set_syncing( false );
			}
		}
	}

	/**
	 * Whether the current user may have a page pulled from GitHub: set GitHub
	 * as its source, change that source, or sync it now.
	 *
	 * A pull sideloads the images the Markdown references, so it is an upload
	 * on the user's behalf, and needs the right to upload files on top of the
	 * right to edit the page.
	 *
	 * @return bool
	 */
	private static function may_pull(): bool {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Removes the content editor for a page whose content is managed, so it cannot
	 * be edited by hand: a GitHub-synced page, or a page from the bundled app
	 * handbook (which a re-load replaces).
	 *
	 * @return void
	 */
	public function maybe_lock_editor(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the post id to decide the edit screen; no state change.
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( 0 === $post_id || Handbook::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		if ( self::is_managed_page( $post_id ) ) {
			remove_post_type_support( Handbook::POST_TYPE, 'editor' );
		}
	}

	/**
	 * Whether a page's content is managed elsewhere, so its editor is locked: a
	 * GitHub-synced page, or a page from the bundled app handbook.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function is_managed_page( int $post_id ): bool {
		if ( GitSync::SOURCE_GITHUB === get_post_meta( $post_id, GitSync::META_SOURCE, true ) ) {
			return true;
		}
		return '1' === (string) get_post_meta( $post_id, GitSync::META_APP, true );
	}

	/**
	 * Shows a notice on the edit screen of a page whose content is managed.
	 *
	 * @return void
	 */
	public function locked_notice(): void {
		$screen = get_current_screen();
		if ( null === $screen || Handbook::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post || ! self::is_managed_page( $post->ID ) ) {
			return;
		}
		if ( '1' === (string) get_post_meta( $post->ID, GitSync::META_APP, true ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'This page is part of the app handbook that ships with the plugin. Its content is managed there and a re-load replaces it, so it cannot be edited here.', 'living-handbook' ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'This page is synced from GitHub. Its content is managed in the repository and cannot be edited here.', 'living-handbook' ) . '</p></div>';
	}

	/**
	 * Shows an admin notice listing GitHub pages whose last sync failed.
	 *
	 * @return void
	 */
	public function sync_error_notice(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( null === $screen ) {
			return;
		}
		$relevant = Handbook::POST_TYPE === $screen->post_type || false !== strpos( (string) $screen->id, Settings::PAGE_SLUG );
		if ( ! $relevant ) {
			return;
		}

		// Only the pages that are named are loaded; the count comes from the
		// database. Up to 0.75.1 the query stopped at fifty and the notice
		// reported fifty however many had failed.
		$query = new WP_Query(
			array(
				'post_type'      => Handbook::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => self::MAX_NOTICE_PAGES,
				'fields'         => 'ids',
				'meta_key'       => GitSync::META_ERROR, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a flag set on few pages, read on the handbook screens only.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see meta_key.
			)
		);
		$ids   = PostIds::of( $query->posts );
		$count = (int) $query->found_posts;
		if ( 0 === $count ) {
			return;
		}

		$message = sprintf(
			/* translators: %d: number of GitHub pages that failed to sync. */
			_n(
				'Living Handbook: %d GitHub page could not be synced. Open it to see the error.',
				'Living Handbook: %d GitHub pages could not be synced. Open them to see the error.',
				$count,
				'living-handbook'
			),
			$count
		);

		$items = '';
		foreach ( $ids as $id ) {
			$edit = (string) get_edit_post_link( $id );
			if ( '' === $edit ) {
				continue;
			}
			$title  = get_the_title( $id );
			$items .= sprintf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url( $edit ),
				esc_html( '' !== $title ? $title : __( '(no title)', 'living-handbook' ) )
			);
		}
		$more = '';
		$rest = $count - count( $ids );
		if ( $rest > 0 ) {
			$more = sprintf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %d: number of further failed pages not listed. */
						_n( '… and %d more.', '… and %d more.', $rest, 'living-handbook' ),
						$rest
					)
				)
			);
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s</p><ul>%2$s</ul>%3$s</div>',
			esc_html( $message ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url and esc_html above.
			$items,
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_html above.
			$more
		);
	}

	/**
	 * Handles the "Sync now" action.
	 *
	 * @return void
	 */
	public function sync_now(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is verified by check_admin_referer below, which needs the post id from the URL first.
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		// upload_files as well as edit_post: a pull stores the page's images in
		// the media library (see save_meta()).
		if ( 0 === $post_id || ! current_user_can( 'edit_post', $post_id ) || ! self::may_pull() || ! check_admin_referer( 'living_handbook_git_sync_now_' . $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'living-handbook' ) );
		}
		$this->sync->sync_page( $post_id );
		Postprocessor::finalize( array( $post_id ) );
		$link = get_edit_post_link( $post_id, 'url' );
		wp_safe_redirect( is_string( $link ) ? $link : admin_url() );
		exit;
	}

	/**
	 * Adds a source column to the handbook list table.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$columns['living_handbook_source_filter'] = __( 'Source', 'living-handbook' );
		return $columns;
	}

	/**
	 * Renders the source column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public function render_column( string $column, int $post_id ): void {
		if ( 'living_handbook_source_filter' !== $column ) {
			return;
		}
		$is_github = GitSync::SOURCE_GITHUB === get_post_meta( $post_id, GitSync::META_SOURCE, true );
		echo esc_html( $is_github ? __( 'GitHub', 'living-handbook' ) : __( 'WordPress', 'living-handbook' ) );

		// Flag a failed sync right in the column, not only in the admin notice.
		if ( $is_github && '1' === (string) get_post_meta( $post_id, GitSync::META_ERROR, true ) ) {
			echo ' <span class="living-handbook-sync-failed" style="color:#b32d2e;font-weight:600;">' . esc_html__( '(sync failed)', 'living-handbook' ) . '</span>';
		}
	}

	/**
	 * Adds a "Source" filter dropdown above the handbook list (all, GitHub,
	 * WordPress), matching the Source column.
	 *
	 * @param string $post_type The post type of the list being shown.
	 * @return void
	 */
	public function source_filter_dropdown( string $post_type ): void {
		if ( Handbook::POST_TYPE !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading a list filter from the URL; nothing is changed.
		$current = isset( $_GET['living_handbook_source_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['living_handbook_source_filter'] ) ) : '';

		$options = array(
			''                        => __( 'All sources', 'living-handbook' ),
			GitSync::SOURCE_GITHUB    => __( 'GitHub', 'living-handbook' ),
			GitSync::SOURCE_WORDPRESS => __( 'WordPress', 'living-handbook' ),
		);

		$select = '<select name="living_handbook_source_filter" id="living-handbook-filter-source">';
		foreach ( $options as $value => $label ) {
			$select .= sprintf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $current, $value, false ),
				esc_html( $label )
			);
		}
		$select .= '</select>';

		// Follows its column, like the other filters, through the same wrapper:
		// switched off in Screen Options it goes too, unless it is currently
		// narrowing the list, which has to stay undoable.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from escaped values.
		echo ListScreen::wrap( 'living_handbook_source_filter', $select, '' !== $current, __( 'Filter by source', 'living-handbook' ), 'living-handbook-filter-source' );
	}

	/**
	 * Translates the source filter into a meta query on the handbook list.
	 * "WordPress" matches every page that is not GitHub, including pages that never
	 * stored a source row (the registered default is WordPress but writes no row),
	 * so the filter never drops manually created pages. Merges with any existing
	 * meta_query (from another list filter) under AND instead of replacing it.
	 *
	 * @param WP_Query $query The current query.
	 * @return void
	 */
	public function filter_by_source( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( Handbook::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading a list filter from the URL; nothing is changed.
		$source = isset( $_GET['living_handbook_source_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['living_handbook_source_filter'] ) ) : '';
		if ( GitSync::SOURCE_GITHUB !== $source && GitSync::SOURCE_WORDPRESS !== $source ) {
			return;
		}

		if ( GitSync::SOURCE_GITHUB === $source ) {
			$clause = array(
				'key'   => GitSync::META_SOURCE,
				'value' => GitSync::SOURCE_GITHUB,
			);
		} else {
			$clause = array(
				'relation' => 'OR',
				array(
					'key'     => GitSync::META_SOURCE,
					'value'   => GitSync::SOURCE_GITHUB,
					'compare' => '!=',
				),
				array(
					'key'     => GitSync::META_SOURCE,
					'compare' => 'NOT EXISTS',
				),
			);
		}

		$existing = $query->get( 'meta_query' );
		if ( empty( $existing ) || ! is_array( $existing ) ) {
			$query->set( 'meta_query', array( $clause ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the filter the user chose on the page list.
			return;
		}
		$query->set( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the filter the user chose on the page list.
			'meta_query',
			array(
				'relation' => 'AND',
				$existing,
				$clause,
			)
		);
	}
}
