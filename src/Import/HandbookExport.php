<?php
/**
 * Export of one handbook to a self-contained bundle.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Git\GitSync;
use LivingHandbook\Export\MarkdownExport;
use LivingHandbook\Export\StaticSite;
use LivingHandbook\Handbook\HandbookVersion;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Meta\Metadata;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\TempFiles;
use LivingHandbook\Taxonomy\Taxonomies;
use LivingHandbook\Training\Lessons;
use LivingHandbook\Training\Training;
use WP_Post;
use WP_Term;
use ZipArchive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes a handbook to a bundle: a ZIP with a manifest.json and a media/ folder.
 *
 * The bundle is self-contained, so it can be imported on another site running the
 * plugin without reaching back to this one. It carries the handbook configuration,
 * every page as a block-markup snapshot with a stable hierarchy key, the four
 * taxonomy terms, the freshness metadata, the source per page (a GitHub page
 * keeps its source URL so the target resumes syncing), the handbook's learning
 * paths with their lessons as page keys, and the referenced media.
 * Local operational data (feedback counts, sync status) is deliberately left out.
 *
 * The bundle format is described in the technical documentation
 * (docs/technical/en/living-handbook-technical/import-and-sync.md). This class
 * writes it; HandbookImport reads it.
 */
final class HandbookExport {

	/**
	 * Format name in every manifest, which the import checks first.
	 */
	public const FORMAT = 'living-handbook-bundle';

	/**
	 * Format version. Additions that an older importer can ignore, such as the
	 * learning paths, keep version 1 (see build_manifest()).
	 */
	private const VERSION = 1;

	/**
	 * The admin-post action and nonce action of the download.
	 */
	private const ACTION = 'living_handbook_export';

	/**
	 * Slug of the export screen.
	 */
	private const MENU_SLUG = 'living-handbook-export';

	/**
	 * Most ancestors a walk up a page tree follows. Far beyond any real
	 * handbook; it only ends a parent loop that bad data could contain.
	 */
	private const MAX_DEPTH = 100;

	/**
	 * The four classifying taxonomies carried per page, and the key each one
	 * has in the bundle.
	 *
	 * The keys are part of the bundle format and stay as they were when the
	 * taxonomies were renamed in 0.83.0: a bundle written here loads on an
	 * older installation, and an older bundle loads here. HandbookImport reads
	 * the current taxonomy names as well.
	 *
	 * @since 0.83.0 Keyed by bundle key.
	 */
	public const BUNDLE_TERM_KEYS = array(
		'handbook_type'     => Taxonomies::PAGE_TYPE,
		'handbook_topic'    => Taxonomies::TOPIC,
		'handbook_role'     => Taxonomies::ROLE,
		'handbook_audience' => Taxonomies::AUDIENCE,
	);

	/**
	 * Registers the export screen and its download handler.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
	}

	/**
	 * Adds the export screen under the handbook menu. Export is the opposite
	 * direction of import, so it gets its own page, the way WordPress separates
	 * its own import and export tools.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . Handbook::POST_TYPE,
			__( 'Export handbooks', 'living-handbook' ),
			__( 'Export', 'living-handbook' ),
			'edit_others_posts',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the export screen: pick a handbook, optionally one of its areas.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! self::can_export() ) {
			return;
		}
		$handbooks = get_terms(
			array(
				'taxonomy'   => Handbooks::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$handbooks = AccessController::usable_handbooks( is_array( $handbooks ) ? $handbooks : array() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export', 'living-handbook' ); ?></h1>
			<p class="description" style="max-width:820px"><?php esc_html_e( 'Download a handbook, or a single area within it, as a bundle: one ZIP with its pages, learning paths, configuration and media. Import it on another site running the plugin.', 'living-handbook' ); ?></p>

			<?php if ( empty( $handbooks ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'There are no handbooks yet, so there is nothing to export.', 'living-handbook' ); ?></p></div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="living_handbook_export">
					<?php wp_nonce_field( 'living_handbook_export' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="lh-export-handbook"><?php esc_html_e( 'Handbook', 'living-handbook' ); ?></label></th>
							<td>
								<select id="lh-export-handbook" name="handbook">
									<option value="0"><?php esc_html_e( '— select a handbook —', 'living-handbook' ); ?></option>
									<?php foreach ( $handbooks as $term ) : ?>
										<?php if ( $term instanceof WP_Term ) : ?>
											<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
										<?php endif; ?>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="lh-export-area"><?php esc_html_e( 'What to export', 'living-handbook' ); ?></label></th>
							<td>
								<select id="lh-export-area" name="area" data-whole="<?php esc_attr_e( '— the whole handbook —', 'living-handbook' ); ?>">
									<option value="0"><?php esc_html_e( '— the whole handbook —', 'living-handbook' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Lists the areas of the handbook chosen above. An area is a top-level page; it exports with its subpages.', 'living-handbook' ); ?></p>
							</td>
						</tr>
					</table>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Export bundle', 'living-handbook' ); ?></button></p>
				</form>
			<?php endif; ?>

			<?php
			StaticSite::render_form(
				array_values(
					array_filter(
						$handbooks,
						static function ( $term ) {
							return $term instanceof WP_Term;
						}
					)
				)
			);
			MarkdownExport::render_form(
				array_values(
					array_filter(
						$handbooks,
						static function ( $term ) {
							return $term instanceof WP_Term;
						}
					)
				)
			);
			?>
		</div>
		<?php
		if ( ! empty( $handbooks ) ) {
			// The area lists of both forms on this screen are filled by the
			// screen's script (assets/js/static-export.js), which is printed in
			// the footer, after this. JSON_HEX_TAG matters here: page titles
			// reach this inline script, and an inline script is not escaped, so
			// a title holding a closing script tag would break out of the
			// element.
			$areas = wp_json_encode( $this->export_areas(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
			wp_add_inline_script( StaticSite::SCRIPT_HANDLE, 'var lhExportAreas = ' . ( is_string( $areas ) ? $areas : '{}' ) . ';', 'before' );
		}
	}

	/**
	 * The top-level handbook pages offered as an export area, keyed by handbook
	 * term ID. An area is a top-level page (no parent) that belongs to a handbook;
	 * its subpages travel with it on export.
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private function export_areas(): array {
		$posts = get_posts(
			array(
				'post_type'      => Handbook::POST_TYPE,
				'post_parent'    => 0,
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$groups = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$terms = wp_get_object_terms( $post->ID, Handbooks::TAXONOMY );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}
				if ( ! isset( $groups[ $term->term_id ] ) ) {
					$groups[ $term->term_id ] = array();
				}
				$groups[ $term->term_id ][] = array(
					'id'    => $post->ID,
					'title' => $post->post_title,
				);
			}
		}
		return $groups;
	}

	/**
	 * Returns whether the current user may use the export screen at all.
	 *
	 * Export hands out content, so it needs the content-manager capability, not
	 * just edit_posts. Which handbook may be exported is decided per handbook,
	 * by AccessController::may_use_handbook().
	 *
	 * @return bool
	 */
	public static function can_export(): bool {
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * Handles the export download: validates, builds the ZIP, streams it, and exits.
	 *
	 * @return void
	 */
	public function download(): void {
		if ( ! self::can_export() ) {
			wp_die( esc_html__( 'You are not allowed to export handbooks.', 'living-handbook' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		// The handbook is chosen first; the area field is filled from it and, when
		// set, narrows the export to that page and its descendants.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$handbook_id = isset( $_POST['handbook'] ) ? absint( wp_unslash( $_POST['handbook'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$area_id = isset( $_POST['area'] ) ? absint( wp_unslash( $_POST['area'] ) ) : 0;

		$target    = self::target( $handbook_id, $area_id );
		$term      = $target['term'];
		$root_id   = $target['root_id'];
		$root_slug = $target['root_slug'];

		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'ZipArchive is not available on the server.', 'living-handbook' ), '', array( 'response' => 501 ) );
		}

		// A download that broke off ends the request before the file is deleted
		// below. The export runs in one request, so a bundle older than an hour
		// belongs to nobody; this is the next moment that notices.
		TempFiles::sweep( 'lh-export', HOUR_IN_SECONDS );

		$path = $this->build_zip( $term, $root_id );
		if ( '' === $path ) {
			wp_die( esc_html__( 'The export bundle could not be created.', 'living-handbook' ), '', array( 'response' => 500 ) );
		}

		$base     = '' !== $term->slug ? $term->slug : 'handbook';
		$suffix   = '' !== $root_slug ? '-' . $root_slug : '';
		$filename = 'living-handbook-' . $base . $suffix . '-' . gmdate( 'Y-m-d' ) . '.zip';

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated file to the browser.
		readfile( $path );
		wp_delete_file( $path );
		exit;
	}

	/**
	 * What a download asks to export, checked: the handbook, and the area page
	 * when one is chosen. Ends the request with an error when the choice is
	 * missing or not the current user's to export. Shared by the bundle and
	 * the Markdown export.
	 *
	 * @param int $handbook_id Chosen handbook.
	 * @param int $area_id     Chosen area page, or 0.
	 * @return array{term: WP_Term, root_id: int, root_slug: string}
	 */
	public static function target( int $handbook_id, int $area_id ): array {
		$term      = null;
		$root_id   = 0;
		$root_slug = '';
		if ( $area_id > 0 ) {
			// An area export: the chosen top page and its descendants. The handbook
			// is taken from that page, so its configuration still travels.
			$post = get_post( $area_id );
			if ( $post instanceof WP_Post && Handbook::POST_TYPE === $post->post_type ) {
				$found = get_term( Handbooks::for_post( $area_id ), Handbooks::TAXONOMY );
				if ( ! $found instanceof WP_Term ) {
					wp_die( esc_html__( 'That page is not in a handbook.', 'living-handbook' ), '', array( 'response' => 400 ) );
				}
				$term      = $found;
				$root_id   = $area_id;
				$root_slug = '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
			}
		} elseif ( $handbook_id > 0 ) {
			$found = get_term( $handbook_id, Handbooks::TAXONOMY );
			$term  = $found instanceof WP_Term ? $found : null;
		}

		if ( ! $term instanceof WP_Term ) {
			wp_die( esc_html__( 'Choose what to export.', 'living-handbook' ), '', array( 'response' => 400 ) );
		}
		// A handbook the user may not read is not theirs to hand out.
		if ( ! AccessController::may_use_handbook( (int) $term->term_id ) ) {
			wp_die( esc_html__( 'You are not allowed to export this handbook.', 'living-handbook' ), '', array( 'response' => 403 ) );
		}
		// Nor is an area page the user may not view, or one the export leaves out
		// (a page in the trash). build_manifest() would fall back to the whole
		// handbook, and up to 0.75.1 that went out under a file name that names
		// the area.
		if ( $root_id > 0 && ( ! in_array( get_post_status( $root_id ), HandbookImport::STATUSES, true ) || ! AccessController::can_view_post( $root_id, get_current_user_id() ) ) ) {
			wp_die( esc_html__( 'That area cannot be exported.', 'living-handbook' ), '', array( 'response' => 403 ) );
		}

		return array(
			'term'      => $term,
			'root_id'   => $root_id,
			'root_slug' => $root_slug,
		);
	}

	/**
	 * Builds the export bundle for a handbook and returns the temp ZIP path, or an
	 * empty string on failure.
	 *
	 * @param WP_Term $term    Handbook term.
	 * @param int     $root_id Optional area root page ID; 0 exports the whole handbook.
	 * @return string
	 */
	public function build_zip( WP_Term $term, int $root_id = 0 ): string {
		$media    = array();
		$manifest = $this->build_manifest( $term, $media, $root_id );

		$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return '';
		}

		// The system temp directory first, not wp_tempnam(): that writes into
		// get_temp_dir(), which falls back to wp-content/ when neither WP_TEMP_DIR
		// nor the system directory is writable, and wp-content/ is served over
		// HTTP, so the bundle of a restricted handbook could be fetched by anyone
		// guessing the name while the export runs. wp_tempnam() is only the
		// fallback when the system directory cannot be used.
		$path = tempnam( sys_get_temp_dir(), 'lh-export' );
		if ( ! is_string( $path ) ) {
			$path = wp_tempnam( 'lh-export' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $path );
			return '';
		}
		$zip->addFromString( 'manifest.json', $json );
		// addFile(), not addFromString(): the file is read when the archive is
		// written, one at a time. Up to 0.75.1 every upload of the handbook was
		// read into memory first and held there until the end, which on a
		// handbook with a few hundred screenshots was the memory limit.
		foreach ( $media as $item ) {
			if ( isset( $item['_path'] ) && is_string( $item['_path'] ) ) {
				$zip->addFile( $item['_path'], (string) $item['file'] );
			}
		}
		$zip->close();

		return $path;
	}

	/**
	 * Builds the manifest array for a handbook and collects its media by reference.
	 *
	 * A root id that is not among the pages the user may view is ignored, and
	 * the whole handbook is built; download() refuses such an area before it
	 * gets here.
	 *
	 * @param WP_Term                         $term    Handbook term.
	 * @param array<int|string, array<mixed>> $media   Collected media, keyed by attachment ID, or "ID:file" for an image size (out).
	 * @param int                             $root_id Optional area root page ID; 0 exports the whole handbook.
	 * @return array<string, mixed>
	 */
	public function build_manifest( WP_Term $term, array &$media, int $root_id = 0 ): array {
		$visibility = (string) get_term_meta( $term->term_id, Handbooks::META_VISIBILITY, true );
		if ( '' === $visibility ) {
			$visibility = Handbooks::VISIBILITY_MEMBERS;
		}
		$roles = array_values( array_filter( array_map( 'strval', (array) get_term_meta( $term->term_id, Handbooks::META_ROLES, true ) ) ) );

		$set      = $this->export_set( $term, $root_id );
		$all      = $set['all'];
		$exported = $set['exported'];
		$root_id  = $set['root_id'];

		$pages     = array();
		$id_to_key = array();
		foreach ( $exported as $post ) {
			$page                   = $this->build_page( $post, $exported, $media );
			$id_to_key[ $post->ID ] = (string) $page['key'];
			$pages[]                = $page;
		}

		$paths = $this->build_paths( $term, $id_to_key, $media, $root_id > 0 );

		// A root id that survived the block above is guaranteed to be in the set.
		$area = null;
		if ( $root_id > 0 ) {
			$area = array(
				'root_key' => $this->page_key( $all[ $root_id ], $exported ),
				'title'    => $all[ $root_id ]->post_title,
			);
		}

		return array(
			'format'   => self::FORMAT,
			'version'  => self::VERSION,
			'exported' => array(
				'site'           => home_url(),
				'plugin_version' => LIVING_HANDBOOK_VERSION,
				'date'           => gmdate( 'c' ),
			),
			'scope'    => $root_id > 0 ? 'area' : 'handbook',
			'area'     => $area,
			'handbook' => array(
				'slug'       => $term->slug,
				'name'       => $term->name,
				'visibility' => $visibility,
				'roles'      => $roles,
				// Edition and count. A handbook the import creates starts
				// with them; an existing one keeps counting its own.
				'version'    => HandbookVersion::for_bundle( (int) $term->term_id ),
				// The per-user allowlist is deliberately not exported. It is personal
				// data (e-mail addresses) in a file that gets downloaded and passed
				// around, and it would not apply on the target anyway: a handbook
				// created by an import starts at "members" visibility, and the target
				// has a different set of users. Whoever imports sets the people.
			),
			'pages'    => $pages,
			// Learning paths of the handbook. An optional addition to version 1
			// rather than a version 2: no importer has ever read the version, and
			// one that does not know this key leaves it alone and imports the
			// pages exactly as before. A bump would announce an incompatibility
			// that does not exist and would not stop an older plugin either.
			'paths'    => $paths,
			'media'    => $this->media_manifest( $media ),
		);
	}

	/**
	 * The pages an export of a handbook or an area carries: every page of the
	 * handbook the current user may view, narrowed to the area's subtree when
	 * one is given. Shared by the bundle and the Markdown export.
	 *
	 * A root id that is not among the viewable pages comes back as 0, and the
	 * whole handbook is in the set.
	 *
	 * @param WP_Term $term    Handbook term.
	 * @param int     $root_id Area root page ID, or 0.
	 * @return array{all: array<int, WP_Post>, exported: array<int, WP_Post>, root_id: int}
	 */
	public function export_set( WP_Term $term, int $root_id = 0 ): array {
		$posts = get_posts(
			array(
				'post_type'      => Handbook::POST_TYPE,
				'post_status'    => HandbookImport::STATUSES,
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One query per export; the handbook is what is exported.
					array(
						'taxonomy'         => Handbooks::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => $term->term_id,
						'include_children' => false,
					),
				),
			)
		);

		// Every page is asked, as the website export and the learning paths of
		// this bundle are. get_posts() runs without the result filter, and the
		// query layer narrows by handbook only, so up to 0.75.1 a site that
		// narrowed access through living_handbook_can_view_post found the page it
		// had just hidden in the next bundle.
		$user_id = get_current_user_id();
		$all     = array();
		foreach ( $posts as $post ) {
			if ( $post instanceof WP_Post && AccessController::can_view_post( $post->ID, $user_id ) ) {
				$all[ $post->ID ] = $post;
			}
		}

		// For an area export, keep only the chosen top page and its descendants.
		// Keys and parents are then computed against that reduced set, so the area
		// root becomes top-level in the bundle.
		$exported = $all;
		if ( $root_id > 0 && isset( $all[ $root_id ] ) ) {
			$subtree  = $this->subtree_ids( $root_id, $all );
			$exported = array();
			foreach ( $all as $id => $post ) {
				if ( isset( $subtree[ $id ] ) ) {
					$exported[ $id ] = $post;
				}
			}
		} else {
			$root_id = 0;
		}

		return array(
			'all'      => $all,
			'exported' => $exported,
			'root_id'  => $root_id,
		);
	}

	/**
	 * The learning paths of a handbook, each with its lessons as page keys of
	 * this bundle.
	 *
	 * A path stores its lessons as post IDs, which mean nothing on another site,
	 * so they travel as the keys of the pages they point at, and only those: a
	 * lesson that is not among the exported pages (another handbook, a page
	 * since deleted, or outside the area) has no key to point at and is left
	 * out. For an area export that is most of the point. A path keeps only its
	 * lessons inside the area, and a path with none left there is not part of
	 * the area at all, so it is not exported. The download streams the ZIP
	 * directly and has no screen to say so; this is where that rule lives.
	 *
	 * A whole-handbook export keeps a path even when it has no lessons yet: it
	 * is still a path somebody started in this handbook.
	 *
	 * A path is exported only when the exporting user may view it, the same
	 * check that decides it everywhere else. The handbook itself was already
	 * checked with AccessController::may_use_handbook(); this check is there so
	 * that a site narrowing access through the living_handbook_can_view_post
	 * filter is not bypassed by the export.
	 *
	 * @param WP_Term                         $term      Handbook term.
	 * @param array<int, string>              $id_to_key Exported page ID to its key in this bundle.
	 * @param array<int|string, array<mixed>> $media     Collected media (out).
	 * @param bool                            $is_area   Whether this is an area export.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_paths( WP_Term $term, array $id_to_key, array &$media, bool $is_area ): array {
		$posts = get_posts(
			array(
				'post_type'      => Training::POST_TYPE,
				'post_status'    => HandbookImport::STATUSES,
				'posts_per_page' => -1,
				'orderby'        => array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				),
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One query per export, for the paths of the handbook.
					array(
						'taxonomy'         => Handbooks::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => $term->term_id,
						'include_children' => false,
					),
				),
			)
		);

		$user_id = get_current_user_id();
		$paths   = array();
		$keys    = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post || ! AccessController::can_view_post( $post->ID, $user_id ) ) {
				continue;
			}

			$lessons  = array();
			$sections = array();
			$headings = Lessons::sections( $post->ID );
			foreach ( Lessons::stored( $post->ID ) as $lesson_id ) {
				if ( isset( $id_to_key[ $lesson_id ] ) ) {
					$lessons[] = $id_to_key[ $lesson_id ];
					if ( isset( $headings[ $lesson_id ] ) ) {
						$sections[ $id_to_key[ $lesson_id ] ] = $headings[ $lesson_id ];
					}
				}
			}
			if ( $is_area && array() === $lessons ) {
				continue;
			}

			// Two drafts without a slug and with the same title would share a
			// key, and the importer would then write both into one path.
			$key = 'path:' . $this->post_slug( $post );
			if ( isset( $keys[ $key ] ) ) {
				$key .= '-' . $post->ID;
			}
			$keys[ $key ] = true;

			$paths[] = $this->with_password(
				array(
					'key'       => $key,
					'origin_id' => home_url() . '#' . $post->ID,
					'title'     => $post->post_title,
					'slug'      => $this->post_slug( $post ),
					'status'    => $post->post_status,
					'content'   => $post->post_content,
					'excerpt'   => $post->post_excerpt,
					'lessons'   => $lessons,
					// Since 0.83.0: lesson key => heading of the section it opens.
					// An object, so an empty one stays {} rather than [].
					'sections'  => (object) $sections,
					'media'     => $this->collect_page_media( $post, $media ),
				),
				$post
			);
		}

		return $paths;
	}

	/**
	 * The IDs of a page subtree: the root and every descendant, resolved against
	 * the full handbook set by walking each page's ancestors up to the root.
	 *
	 * @param int                 $root_id Root page ID.
	 * @param array<int, WP_Post> $all     All handbook pages, keyed by ID.
	 * @return array<int, bool> IDs in the subtree, as keys.
	 */
	private function subtree_ids( int $root_id, array $all ): array {
		$ids = array();
		foreach ( $all as $id => $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$current = $post;
			$guard   = 0;
			while ( $current instanceof WP_Post && $guard < self::MAX_DEPTH ) {
				if ( $current->ID === $root_id ) {
					$ids[ $id ] = true;
					break;
				}
				$parent = $current->post_parent;
				if ( $parent <= 0 || ! isset( $all[ $parent ] ) ) {
					break;
				}
				$current = $all[ $parent ];
				++$guard;
			}
		}
		return $ids;
	}

	/**
	 * Build one page entry and collect its media.
	 *
	 * @param WP_Post                         $post   The page.
	 * @param array<int, WP_Post>             $in_set Pages of this handbook, keyed by ID.
	 * @param array<int|string, array<mixed>> $media  Collected media (out).
	 * @return array<string, mixed>
	 */
	private function build_page( WP_Post $post, array $in_set, array &$media ): array {
		$source = (string) get_post_meta( $post->ID, GitSync::META_SOURCE, true );
		if ( '' === $source ) {
			$source = GitSync::SOURCE_WORDPRESS;
		}
		$markdown_url = (string) get_post_meta( $post->ID, GitSync::META_URL, true );
		$reviewer_id  = (int) get_post_meta( $post->ID, Metadata::REVIEWER, true );

		$page_media = $this->collect_page_media( $post, $media );

		$entry = array(
			'key'          => $this->page_key( $post, $in_set ),
			'origin_id'    => home_url() . '#' . $post->ID,
			'parent_key'   => ( $post->post_parent > 0 && isset( $in_set[ $post->post_parent ] ) )
				? $this->page_key( $in_set[ $post->post_parent ], $in_set )
				: null,
			'order'        => (int) $post->menu_order,
			'title'        => $post->post_title,
			'slug'         => $this->post_slug( $post ),
			'status'       => $post->post_status,
			'source'       => $source,
			'markdown_url' => '' !== $markdown_url ? $markdown_url : null,
			'content'      => $post->post_content,
			'terms'        => $this->page_terms( $post->ID ),
			'meta'         => array(
				'last_reviewed'   => (string) get_post_meta( $post->ID, Metadata::REVIEWED, true ),
				'review_interval' => (int) get_post_meta( $post->ID, Metadata::INTERVAL, true ),
				'reviewer'        => $this->user_identifier( $reviewer_id ),
				'toc_depth'       => (int) get_post_meta( $post->ID, Metadata::TOC_DEPTH, true ),
				'ai_exclude'      => (bool) get_post_meta( $post->ID, Metadata::AI_EXCLUDE, true ),
			),
			'media'        => $page_media,
		);

		return $this->with_password( $entry, $post );
	}

	/**
	 * Add the post password to a bundle entry, when the post has one.
	 *
	 * Up to 0.75.1 the bundle left the password out, and the importer created
	 * the page without one: a page protected here stood open on the target.
	 * The protected text travels in the bundle in plain text either way, so the
	 * password does not make the file more sensitive than it already is; it only
	 * keeps the protection on the site the bundle goes to. The key is absent
	 * for an unprotected post, so a bundle without protected pages looks exactly
	 * like one from an older version.
	 *
	 * @param array<string, mixed> $entry Page or path entry.
	 * @param WP_Post              $post  The post.
	 * @return array<string, mixed>
	 */
	private function with_password( array $entry, WP_Post $post ): array {
		if ( '' !== $post->post_password ) {
			$entry['password'] = $post->post_password;
		}
		return $entry;
	}

	/**
	 * The stable hierarchy key of a page: the slugs from the top ancestor down to
	 * the page, joined by "/". Walks only ancestors that are in the exported set,
	 * so a page whose parent lives outside the handbook is treated as top-level.
	 *
	 * @param WP_Post             $post   The page.
	 * @param array<int, WP_Post> $in_set Pages of this handbook, keyed by ID.
	 * @return string
	 */
	private function page_key( WP_Post $post, array $in_set ): string {
		$parts   = array();
		$current = $post;
		$guard   = 0;
		while ( $current instanceof WP_Post && $guard < self::MAX_DEPTH ) {
			array_unshift( $parts, $this->post_slug( $current ) );
			$parent = $current->post_parent;
			if ( $parent <= 0 || ! isset( $in_set[ $parent ] ) ) {
				break;
			}
			$current = $in_set[ $parent ];
			++$guard;
		}
		return implode( '/', $parts );
	}

	/**
	 * A page's slug, falling back to a slug derived from the title.
	 *
	 * @param WP_Post $post The page.
	 * @return string
	 */
	private function post_slug( WP_Post $post ): string {
		return '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
	}

	/**
	 * The four taxonomy terms of a page, each as a list of slug/name pairs, so the
	 * importer can match by slug and create with the name if the term is missing.
	 *
	 * @param int $post_id Page ID.
	 * @return array<string, array<int, array<string, string>>>
	 */
	private function page_terms( int $post_id ): array {
		$out = array();
		foreach ( self::BUNDLE_TERM_KEYS as $key => $taxonomy ) {
			// get_the_terms(), not wp_get_object_terms(): it reads through the
			// object term cache, which the query in build_manifest() has already
			// filled for every page of the handbook. Going around that cache costs
			// four queries per page, one per taxonomy, which on a handbook of two
			// thousand pages was 8011 queries and 3.4 seconds instead of 11 and
			// 0.5, in the request that also has to build the ZIP.
			$terms = get_the_terms( $post_id, $taxonomy );
			$list  = array();
			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( $term instanceof WP_Term ) {
						$list[] = array(
							'slug' => $term->slug,
							'name' => $term->name,
						);
					}
				}
			}
			$out[ $key ] = $list;
		}
		return $out;
	}

	/**
	 * Collect the media a page references (embedded upload URLs and its featured
	 * image) into the shared media map, and return the bundle file names it uses.
	 *
	 * @param WP_Post                         $post  The page.
	 * @param array<int|string, array<mixed>> $media Collected media, keyed by attachment ID, or "ID:file" for an image size (out).
	 * @return array<int, string> Bundle file names referenced by this page.
	 */
	private function collect_page_media( WP_Post $post, array &$media ): array {
		$ids     = array();
		$sizes   = array();
		$uploads = wp_get_upload_dir();
		$baseurl = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';

		if ( '' !== $baseurl && preg_match_all( '#https?://[^\s"\'<>()]+#', $post->post_content, $matches ) ) {
			foreach ( $matches[0] as $url ) {
				$url = html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' );
				if ( 0 !== strpos( $url, $baseurl ) ) {
					continue;
				}
				$attachment_id = attachment_url_to_postid( $url );
				if ( $attachment_id > 0 ) {
					$ids[ $attachment_id ] = $attachment_id;
					continue;
				}
				// An image inserted at a size ("plan-1024x768.png") is not the
				// attachment's own URL, so the lookup above does not know it, and
				// up to 0.75.1 the file did not travel: the imported page went on
				// loading it from the old site. The size is a file of its own, so
				// it is carried as one, under the URL the content uses.
				$size = $this->size_file( $url );
				if ( array() !== $size ) {
					$sizes[ $size['key'] ] = $size;
				}
			}
		}

		$thumb = get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$ids[ (int) $thumb ] = (int) $thumb;
		}

		$files = array();
		foreach ( $ids as $attachment_id ) {
			$file = $this->add_media( (int) $attachment_id, $media );
			if ( '' !== $file ) {
				$files[] = $file;
			}
		}
		foreach ( $sizes as $key => $size ) {
			if ( ! isset( $media[ $key ] ) ) {
				$media[ $key ] = array(
					'file'         => $size['file'],
					'original_url' => $size['url'],
					'alt'          => (string) get_post_meta( $size['id'], '_wp_attachment_image_alt', true ),
					'_path'        => $size['path'],
				);
			}
			$files[] = (string) $media[ $key ]['file'];
		}
		return $files;
	}

	/**
	 * The file behind an upload URL that names an image size, such as
	 * "plan-1024x768.png", when it really is a size of an attachment.
	 *
	 * The name is not trusted on its own: the attachment is found from the name
	 * without the size suffix, and the file has to be listed among that
	 * attachment's own sizes, so only a file WordPress generated for it, in its
	 * folder, is read.
	 *
	 * @param string $url Upload URL from the content.
	 * @return array{key: string, id: int, url: string, file: string, path: string}|array{}
	 */
	private function size_file( string $url ): array {
		$bare = (string) preg_replace( '/[?#].*$/', '', $url );
		if ( 1 !== preg_match( '/^(.+)-\d+x\d+(\.[A-Za-z0-9]+)$/', $bare, $parts ) ) {
			return array();
		}
		$attachment_id = attachment_url_to_postid( $parts[1] . $parts[2] );
		if ( $attachment_id <= 0 ) {
			// A "-scaled" original carries its sizes under the unscaled name.
			$attachment_id = attachment_url_to_postid( $parts[1] . '-scaled' . $parts[2] );
		}
		if ( $attachment_id <= 0 ) {
			return array();
		}

		$name = rawurldecode( basename( $bare ) );
		$meta = wp_get_attachment_metadata( $attachment_id );
		$ok   = false;
		$list = is_array( $meta ) ? $meta : array();
		// A file without sizes (an SVG, a small image) has no 'sizes' entry at all.
		foreach ( (array) ( $list['sizes'] ?? array() ) as $size ) {
			if ( is_array( $size ) && ( $size['file'] ?? '' ) === $name ) {
				$ok = true;
				break;
			}
		}
		$original = get_attached_file( $attachment_id );
		if ( ! $ok || ! is_string( $original ) || '' === $original ) {
			return array();
		}
		$path = dirname( $original ) . '/' . $name;
		if ( ! is_readable( $path ) ) {
			return array();
		}

		return array(
			'key'  => $attachment_id . ':' . $name,
			'id'   => $attachment_id,
			'url'  => $bare,
			'file' => 'media/' . $attachment_id . '-' . sanitize_file_name( $name ),
			'path' => $path,
		);
	}

	/**
	 * Add one attachment to the shared media map (deduplicated by ID) and return its
	 * bundle file name, or an empty string when the file cannot be read.
	 *
	 * @param int                             $attachment_id Attachment ID.
	 * @param array<int|string, array<mixed>> $media     Collected media, keyed by attachment ID (out).
	 * @return string
	 */
	private function add_media( int $attachment_id, array &$media ): string {
		$key = (string) $attachment_id;
		if ( isset( $media[ $key ] ) ) {
			return (string) $media[ $key ]['file'];
		}

		$path = get_attached_file( $attachment_id );
		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		$file = 'media/' . $attachment_id . '-' . sanitize_file_name( basename( $path ) );
		$url  = wp_get_attachment_url( $attachment_id );
		$alt  = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

		$media[ $key ] = array(
			'file'         => $file,
			'original_url' => is_string( $url ) ? $url : '',
			'alt'          => $alt,
			// The path, not the contents: the file is read when the ZIP is written.
			'_path'        => $path,
		);
		return $file;
	}

	/**
	 * The media manifest: the collected media without the binary payload.
	 *
	 * @param array<int|string, array<mixed>> $media Collected media.
	 * @return array<int, array<string, string>>
	 */
	private function media_manifest( array $media ): array {
		$out = array();
		foreach ( $media as $item ) {
			$out[] = array(
				'file'         => (string) $item['file'],
				'original_url' => (string) $item['original_url'],
				'alt'          => (string) $item['alt'],
			);
		}
		return $out;
	}

	/**
	 * A single user's identifier for the bundle: the login.
	 *
	 * The login, not the e-mail address. A bundle is a file that leaves the site,
	 * and of the two identifiers that serve the same purpose, re-attaching the
	 * reviewer on the target site, the e-mail address is the more personal one.
	 * The importer reads both (is_email() decides which lookup it uses), so
	 * bundles written before this still resolve.
	 *
	 * The trade-off, stated rather than hidden: matching by login fails where the
	 * same person carries a different login on the target site and the e-mail
	 * would have matched. A site that would rather have that says so through the
	 * filter below; nothing is lost, only moved out of the default.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function user_identifier( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		$user = get_userdata( $user_id );
		if ( false === $user ) {
			return '';
		}

		/**
		 * Filters how a user is written into an export bundle.
		 *
		 * @since 0.57.0
		 *
		 * @param string $identifier The user login.
		 * @param int    $user_id    The user.
		 */
		return (string) apply_filters( 'living_handbook_export_user_identifier', (string) $user->user_login, $user_id );
	}
}
