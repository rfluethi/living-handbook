<?php
/**
 * Import of a handbook bundle written by HandbookExport.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Git\GitSync;
use LivingHandbook\Handbook\HandbookVersion;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Meta\Metadata;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\PostIds;
use LivingHandbook\Taxonomy\Taxonomies;
use LivingHandbook\Training\Lessons;
use LivingHandbook\Training\Training;
use WP_Error;
use WP_Term;
use ZipArchive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a bundle ZIP back into handbook pages on this site.
 *
 * Matching: a page is recognised by the origin id it was exported with, then by
 * its bundle key, then by slug within the target handbook (an import as
 * ordinary pages matches by origin id and bundle key only). What happens on a
 * match is the run rule the importer picks: skip (the safe default, never
 * overwrite), update, or always create. A page carrying the protected flag is
 * never overwritten regardless of the rule, nor is a page the importing user
 * may not edit, and nothing is ever deleted.
 *
 * On update the local operational data stays: the feedback counts and the review
 * date, interval and reviewer belong to this site. What the bundle refreshes is
 * the page itself: title, content, parent and order, terms and password, and
 * the source with its sync URL, so a page that syncs from GitHub on the source
 * site syncs here too. On a first import the review fields come from the bundle
 * as well.
 *
 * Trust model: a bundle is a file from another site, so its content is treated as
 * external and sanitised, exactly like the Markdown import and the GitHub sync.
 * The content cannot be pushed through kses in one piece, because that would
 * destroy the block delimiters; HtmlSanitizer::clean_blocks() parses the blocks
 * first and cleans only the HTML inside them. Relying on the capability alone
 * would not do: on a single site, editors and administrators hold unfiltered_html,
 * so the core filter does not run for exactly the people who may import. Media is
 * sanitised on its own way in, through the existing sideload (which cleans SVG).
 */
final class HandbookImport {

	/**
	 * The admin-post action and nonce action of the upload form.
	 */
	public const ACTION = 'living_handbook_import_bundle';

	/**
	 * Transient prefix of the report shown after the redirect, per user.
	 */
	private const NOTICE_TRANSIENT = 'living_handbook_bundle_report_';

	/**
	 * The handbook this import created, 0 when it imported into an existing
	 * one. Set by resolve_handbook().
	 *
	 * @var int
	 */
	private int $created_term = 0;

	/**
	 * Meta that identifies an imported page across sites.
	 */
	public const META_ORIGIN = '_living_handbook_origin_id';

	/**
	 * Meta holding the page's key inside the bundle it came from.
	 */
	public const META_BUNDLE_KEY = '_living_handbook_bundle_key';

	/**
	 * Whether this run creates ordinary WordPress pages instead of handbook
	 * pages.
	 *
	 * A bundle carries finished block markup, a hierarchy and its images, and
	 * none of that is specific to the handbook post type: the same file can just
	 * as well become a tree of ordinary pages. What does not come along is
	 * everything the handbook adds around a page, and it is worth naming rather
	 * than discovering: no handbook, so no access rule and no navigation, no
	 * table of contents, no badges, no feedback and no source note, because those
	 * live in the handbook template and in blocks that check their context. The
	 * text, its images and its diagrams do come along.
	 *
	 * Pages created this way are always drafts, whatever the bundle says. A
	 * bundle from an internal handbook would otherwise be published by the act of
	 * importing it, which is the one mistake in this direction that cannot be
	 * taken back.
	 *
	 * The run rules apply as for handbook pages: a later run finds the pages it
	 * created by their origin id and bundle key (see find_existing()).
	 *
	 * @var bool
	 */
	private bool $as_pages = false;

	/**
	 * Meta that pins a page as never-overwrite, regardless of the run rule.
	 */
	public const META_PROTECTED = '_living_handbook_import_protected';

	/**
	 * Run rule: a page that already exists is left as it is.
	 */
	public const RULE_SKIP = 'skip';

	/**
	 * Run rule: a page that already exists is refreshed from the bundle.
	 */
	public const RULE_UPDATE = 'update';

	/**
	 * Run rule: every page of the bundle becomes a new page.
	 */
	public const RULE_CREATE = 'create';

	/**
	 * Most entries a bundle may have, changeable with the
	 * living_handbook_bundle_max_entries filter.
	 *
	 * A bundle is the manifest plus one entry per media file its pages use, and
	 * the export sets no limit. The Markdown ZIP import's 2000 is sized for
	 * text files; a handbook of a few hundred pages with several images each,
	 * every image at the sizes its pages use, passes that on its own. 20000 is
	 * ten times as many, few enough that going through the entry list stays
	 * quick, and it still keeps out an archive of a million empty entries.
	 */
	public const BUNDLE_MAX_ENTRIES = 20000;

	/**
	 * Most bytes a bundle may unpack to, changeable with the
	 * living_handbook_bundle_max_bytes filter.
	 *
	 * The Markdown ZIP import's 100 MB was meant for text; a bundle carries the
	 * PDFs and videos its pages link to, and a handbook with a few training
	 * videos is past 100 MB. A gigabyte holds that, and as those files
	 * are already compressed, the unpacked size of an honest bundle is close to
	 * the uploaded one, which upload_max_filesize already bounds. What the limit
	 * still stops is the archive that is small on upload and huge on reading.
	 * Each file is read on its own, so the memory a bundle needs is its largest
	 * file, not this total; that one is held to max_file_bytes().
	 */
	public const BUNDLE_MAX_TOTAL_BYTES = GB_IN_BYTES;

	/**
	 * Post statuses a bundle may set, and the ones the export carries.
	 *
	 * Everything a person may still be working on or reading; not the trash,
	 * not an auto-draft, and no status a bundle could invent.
	 */
	public const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Registers the upload handler and the report notice.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'result_notice' ) );
	}

	/**
	 * Returns whether the current user may import a bundle. Importing writes
	 * content and can touch pages of other authors, so it needs the
	 * content-manager capability; the target handbook and every page it would
	 * change are checked on top of that.
	 *
	 * @return bool
	 */
	public static function can_import(): bool {
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * Returns the run rules, as value to label, for the form and for validation.
	 *
	 * @return array<string, string>
	 */
	public static function rules(): array {
		return array(
			self::RULE_SKIP   => __( 'Skip pages that already exist (never overwrite)', 'living-handbook' ),
			self::RULE_UPDATE => __( 'Update pages that already exist', 'living-handbook' ),
			self::RULE_CREATE => __( 'Always create new pages', 'living-handbook' ),
		);
	}

	/**
	 * Handles the upload: validates, imports, stores the report, and goes back.
	 *
	 * @return void
	 */
	public function handle(): void {
		if ( ! self::can_import() ) {
			wp_die( esc_html__( 'You are not allowed to import bundles.', 'living-handbook' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		if ( ! class_exists( 'ZipArchive' ) ) {
			$this->finish( array( 'error' => __( 'ZipArchive is not available on the server.', 'living-handbook' ) ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$rule = isset( $_POST['rule'] ) ? sanitize_key( wp_unslash( $_POST['rule'] ) ) : self::RULE_SKIP;
		if ( ! array_key_exists( $rule, self::rules() ) ) {
			$rule = self::RULE_SKIP;
		}

		// An explicitly chosen target handbook overrides the one named in the
		// bundle, so a bundle can be imported into an existing handbook.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$chosen = isset( $_POST['handbook'] ) ? absint( wp_unslash( $_POST['handbook'] ) ) : 0;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$as_pages = isset( $_POST['as_pages'] ) && '1' === sanitize_key( wp_unslash( $_POST['as_pages'] ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a file upload, validated below.
		$tmp = isset( $_FILES['bundle']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['bundle']['tmp_name'] ) ) : '';
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->finish( array( 'error' => __( 'No bundle file received.', 'living-handbook' ) ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp ) ) {
			$this->finish( array( 'error' => __( 'Could not open the bundle.', 'living-handbook' ) ) );
		}

		$too_large = self::check_bounds( $zip );
		if ( '' !== $too_large ) {
			$zip->close();
			$this->finish( array( 'error' => $too_large ) );
		}

		$raw = $zip->getFromName( 'manifest.json' );
		if ( false === $raw ) {
			$zip->close();
			$this->finish( array( 'error' => __( 'The bundle has no manifest.json.', 'living-handbook' ) ) );
		}

		$manifest = json_decode( (string) $raw, true );
		if ( ! is_array( $manifest ) || ! isset( $manifest['format'] ) || HandbookExport::FORMAT !== $manifest['format'] ) {
			$zip->close();
			$this->finish( array( 'error' => __( 'This file is not a Living Handbook bundle.', 'living-handbook' ) ) );
		}

		$report = $this->import_bundle( $manifest, $zip, $rule, $chosen, $as_pages );
		$zip->close();
		$this->finish( $report );
	}

	/**
	 * Checks a bundle against the bundle limits before anything is read.
	 *
	 * Up to 0.75.1 a bundle was read without any: the manifest and every media
	 * file were unpacked into memory as the archive named them, so a few
	 * kilobytes of prepared ZIP could unpack to gigabytes. The limits are the
	 * bundle's own, entry count and uncompressed total, each with its filter,
	 * and larger than the Markdown ZIP import's, which are sized for text
	 * files. A file too large to read does not refuse the bundle: it is left
	 * out when it is reached, and the report names it (see read_bundle_file()).
	 *
	 * Public and static so the bounds can be tested without an HTTP upload.
	 *
	 * @param ZipArchive $zip The open bundle.
	 * @return string The reason it is refused, or '' when it is within bounds.
	 */
	public static function check_bounds( ZipArchive $zip ): string {
		/**
		 * Filters the most entries a handbook bundle may have.
		 *
		 * @since 0.76.0
		 *
		 * @param int $entries The default limit, BUNDLE_MAX_ENTRIES.
		 */
		$max_entries = (int) apply_filters( 'living_handbook_bundle_max_entries', self::BUNDLE_MAX_ENTRIES );
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive::$numFiles is a PHP core property.
		$count = (int) $zip->numFiles;
		if ( $count > $max_entries ) {
			return sprintf(
				/* translators: 1: maximum number of entries, 2: name of the filter that changes it. */
				__( 'The bundle has too many entries (maximum is %1$d). The limit can be raised with the %2$s filter.', 'living-handbook' ),
				$max_entries,
				'living_handbook_bundle_max_entries'
			);
		}

		/**
		 * Filters the most bytes a handbook bundle may unpack to.
		 *
		 * @since 0.76.0
		 *
		 * @param int $bytes The default limit, BUNDLE_MAX_TOTAL_BYTES.
		 */
		$max_total = (int) apply_filters( 'living_handbook_bundle_max_bytes', self::BUNDLE_MAX_TOTAL_BYTES );
		$total     = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$stat   = $zip->statIndex( $i );
			$total += is_array( $stat ) ? (int) $stat['size'] : 0;
			if ( $total > $max_total ) {
				return sprintf(
					/* translators: 1: maximum uncompressed size in whole megabytes, 2: name of the filter that changes it. */
					__( 'The bundle is too large: the uncompressed contents exceed %1$d MB. The limit can be raised with the %2$s filter.', 'living-handbook' ),
					(int) round( $max_total / MB_IN_BYTES ),
					'living_handbook_bundle_max_bytes'
				);
			}
		}
		return '';
	}

	/**
	 * Store the report and return to the import screen.
	 *
	 * @param array<string, mixed> $report Result report.
	 * @return void
	 */
	private function finish( array $report ): void {
		set_transient( self::NOTICE_TRANSIENT . get_current_user_id(), $report, 120 );
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type' => Handbook::POST_TYPE,
					'page'      => MarkdownImportPage::MENU_SLUG,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Import a decoded manifest with its ZIP, and return the report.
	 *
	 * @param array<string, mixed> $manifest Decoded manifest.
	 * @param ZipArchive           $zip      The open bundle.
	 * @param string               $rule     Run rule.
	 * @param int                  $chosen   Chosen target handbook term ID, or 0 for the bundle's own.
	 * @param bool                 $as_pages Create ordinary WordPress pages instead of handbook pages.
	 * @return array<string, mixed>
	 */
	private function import_bundle( array $manifest, ZipArchive $zip, string $rule, int $chosen = 0, bool $as_pages = false ): array {
		return $this->import_manifest(
			$manifest,
			static function ( string $file ) use ( $zip ) {
				return self::read_bundle_file( $zip, $file );
			},
			$rule,
			$chosen,
			$as_pages
		);
	}

	/**
	 * Read one file of a bundle, unless it is too large to hold in memory.
	 *
	 * ZipArchive::getFromName() unpacks the whole file into a string, and the
	 * sideload after it needs more copies of it. The bundle's total limit does
	 * not stop one large file, a training video, from running into
	 * memory_limit, and that ends the import in a fatal error with half the
	 * pages written. The unpacked size the archive states is checked first; a
	 * file above max_file_bytes() is not read, and the report names it.
	 *
	 * @param ZipArchive $zip  The open bundle.
	 * @param string     $file Path inside the bundle.
	 * @return string|false|WP_Error The contents, false when the file is missing, or a "too_large" error.
	 */
	private static function read_bundle_file( ZipArchive $zip, string $file ) {
		$stat = $zip->statName( $file );
		if ( false === $stat ) {
			return false;
		}
		if ( (int) $stat['size'] > self::max_file_bytes() ) {
			return new WP_Error( 'too_large', $file );
		}
		return $zip->getFromName( $file );
	}

	/**
	 * Returns the largest bundle file this request reads, in bytes.
	 *
	 * The smaller of 128 MB and a quarter of the memory still free. A quarter,
	 * because a file is in memory several times on its way into the media
	 * library: as read from the archive, in the upload's buffer, and for a
	 * document once more in the temporary copy its type is read from. Without
	 * a memory limit (-1) the 128 MB apply. Changeable with the
	 * living_handbook_bundle_max_file_bytes filter.
	 *
	 * @return int
	 */
	public static function max_file_bytes(): int {
		$max   = 128 * MB_IN_BYTES;
		$limit = (string) ini_get( 'memory_limit' );
		if ( '-1' !== trim( $limit ) ) {
			$free = (int) wp_convert_hr_to_bytes( $limit ) - memory_get_usage();
			$max  = min( $max, intdiv( max( 0, $free ), 4 ) );
		}

		/**
		 * Filters the largest file of a handbook bundle that is read on import.
		 *
		 * @since 0.76.0
		 *
		 * @param int $bytes The default, the smaller of 128 MB and a quarter of the free memory.
		 */
		return (int) apply_filters( 'living_handbook_bundle_max_file_bytes', $max );
	}

	/**
	 * Imports a decoded manifest. The media reader hands back the bytes of a file
	 * inside the bundle, false when it is missing, or a WP_Error "too_large" when
	 * it is not read. Keeping that a callable means the import logic does not
	 * depend on ZipArchive and can be exercised directly in tests.
	 *
	 * @param array<string, mixed>                      $manifest     Decoded manifest.
	 * @param callable(string): (string|false|WP_Error) $media_reader Returns the bytes of a bundle file, false, or a "too_large" WP_Error.
	 * @param string                                    $rule         Run rule.
	 * @param int                                       $chosen       Chosen target handbook term ID, or 0 for the bundle's own.
	 * @param bool                                      $as_pages     Create ordinary WordPress pages instead of handbook pages.
	 * @return array<string, mixed> The counts (created, updated, skipped, protected, refused, and the same
	 *                              under "paths") and the notes, or an "error" alone.
	 */
	public function import_manifest( array $manifest, callable $media_reader, string $rule, int $chosen = 0, bool $as_pages = false ): array {
		$this->as_pages = $as_pages;

		// The page counters stay page counters: the summary and the run rules
		// speak of pages, and a "3 created" that quietly included two learning
		// paths would be a wrong number on the one screen that reports it.
		$report = array(
			'created'   => 0,
			'updated'   => 0,
			'skipped'   => 0,
			'protected' => 0,
			'refused'   => 0,
			'paths'     => array(
				'created'   => 0,
				'updated'   => 0,
				'skipped'   => 0,
				'protected' => 0,
				'refused'   => 0,
			),
			'notes'     => array(),
		);

		$term_id = 0;
		if ( $as_pages ) {
			$report['notes'][] = __( 'The bundle was imported as ordinary WordPress pages, as drafts. They carry no handbook, so no access rule, no navigation, no table of contents, no badges and no review data; the text, the images and the diagrams are there.', 'living-handbook' );
		} else {
			$term_id = $this->resolve_handbook( $manifest, $report, $chosen );
			if ( -1 === $term_id ) {
				return array( 'error' => __( 'You are not allowed to import into this handbook.', 'living-handbook' ) );
			}
			if ( 0 === $term_id ) {
				return array( 'error' => __( 'The bundle names no handbook.', 'living-handbook' ) );
			}
		}

		$made_with = isset( $manifest['exported']['plugin_version'] ) && is_string( $manifest['exported']['plugin_version'] ) ? $manifest['exported']['plugin_version'] : '';
		if ( 1 === preg_match( '/^\d+\.\d+\.\d+[0-9A-Za-z.\-]*$/', $made_with ) ) {
			$report['notes'][] = sprintf(
				/* translators: %s: version number of the plugin that made the bundle. */
				__( 'The bundle was made with Living Handbook %s.', 'living-handbook' ),
				$made_with
			);
		}

		$media_map = $this->import_media( $manifest, $media_reader, $report );

		$pages = isset( $manifest['pages'] ) && is_array( $manifest['pages'] ) ? $manifest['pages'] : array();
		// Shallow keys first, so a parent always exists before its children.
		usort(
			$pages,
			static function ( $a, $b ): int {
				$ka = isset( $a['key'] ) ? (string) $a['key'] : '';
				$kb = isset( $b['key'] ) ? (string) $b['key'] : '';
				return substr_count( $ka, '/' ) <=> substr_count( $kb, '/' );
			}
		);

		$key_to_id = array();
		$touched   = array();
		foreach ( $pages as $page ) {
			if ( is_array( $page ) ) {
				$this->import_page( $page, $term_id, $rule, $media_map, $key_to_id, $touched, $report );
			}
		}

		// Rewire internal links between the imported pages, reusing the importer's
		// existing finalize pass.
		if ( ! empty( $touched ) ) {
			Postprocessor::finalize( $touched );
		}

		$paths = isset( $manifest['paths'] ) && is_array( $manifest['paths'] ) ? $manifest['paths'] : array();
		if ( array() !== $paths ) {
			$this->import_paths( $paths, $term_id, $rule, $media_map, $key_to_id, $report );
		}

		if ( $term_id > 0 ) {
			self::attach_media( $media_map, array_values( array_unique( array_map( 'intval', $key_to_id ) ) ) );
		}

		// A handbook this import created takes the bundle's version, after its
		// pages: publishing them counted, and the bundle says what they are.
		if ( $term_id > 0 && $this->created_term === $term_id ) {
			HandbookVersion::adopt( $term_id, $manifest['handbook']['version'] ?? null );
		}

		$refused = (int) $report['refused'];
		if ( $refused > 0 ) {
			$report['notes'][] = sprintf(
				/* translators: %d: number of pages. */
				_n(
					'%d page of the bundle already exists on this site, but you may not edit it, so it was left alone.',
					'%d pages of the bundle already exist on this site, but you may not edit them, so they were left alone.',
					$refused,
					'living-handbook'
				),
				$refused
			);
		}
		$refused_paths = (int) $report['paths']['refused'];
		if ( $refused_paths > 0 ) {
			$report['notes'][] = sprintf(
				/* translators: %d: number of learning paths. */
				_n(
					'%d learning path of the bundle already exists on this site, but you may not edit it, so it was left alone.',
					'%d learning paths of the bundle already exist on this site, but you may not edit them, so they were left alone.',
					$refused_paths,
					'living-handbook'
				),
				$refused_paths
			);
		}

		return $report;
	}

	/**
	 * Attaches each imported file to the first imported page that uses it.
	 *
	 * The files arrive before the pages, unattached. A file of a handbook that
	 * not everyone may read is protected through its page: attached,
	 * it moves into the protected folder and the page follows its new address.
	 * A file attached elsewhere already keeps its page, as in the Markdown
	 * import.
	 *
	 * @param array<string, string> $media_map Original URL to new URL.
	 * @param array<int, int>       $page_ids  Imported pages.
	 * @return void
	 */
	private static function attach_media( array $media_map, array $page_ids ): void {
		foreach ( array_unique( array_values( $media_map ) ) as $url ) {
			$attachment_id = attachment_url_to_postid( $url );
			if ( $attachment_id <= 0 || 0 !== (int) wp_get_post_parent_id( $attachment_id ) ) {
				continue;
			}
			foreach ( $page_ids as $page_id ) {
				if ( $page_id > 0 && false !== strpos( (string) get_post_field( 'post_content', $page_id, 'raw' ), $url ) ) {
					wp_update_post(
						array(
							'ID'          => $attachment_id,
							'post_parent' => $page_id,
						)
					);
					break;
				}
			}
		}
	}

	/**
	 * Whether the current user may write to a post the import matched.
	 *
	 * The match is made over every post of the target handbook, which the user
	 * may use, but that does not make every post in it theirs to change: a site
	 * can keep single posts from a user through map_meta_cap or a role plugin.
	 * Such a post is neither updated nor used as a parent or a lesson; the
	 * import leaves it alone and says so. Without a logged-in user (WP-CLI) the
	 * site itself is importing.
	 *
	 * @param int $post_id Matched post ID.
	 * @return bool
	 */
	private static function may_write( int $post_id ): bool {
		return 0 === get_current_user_id() || current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Import the learning paths of a bundle, after its pages.
	 *
	 * After, because a path is a list of pages: its lessons arrive as page keys
	 * and only become post IDs once the pages exist here, through $key_to_id. A
	 * page that was skipped or protected is in that map too, with the ID of the
	 * page that already exists, so a path still points at it.
	 *
	 * @param array<int|string, mixed> $paths     Path entries of the manifest.
	 * @param int                      $term_id   Target handbook term ID, 0 when importing as pages.
	 * @param string                   $rule      Run rule.
	 * @param array<string, string>    $media_map Original URL to new URL.
	 * @param array<string, int>       $key_to_id Bundle key to new page ID.
	 * @param array<string, mixed>     $report    Report (out).
	 * @return void
	 */
	private function import_paths( array $paths, int $term_id, string $rule, array $media_map, array $key_to_id, array &$report ): void {
		if ( $this->as_pages ) {
			// A learning path is an order over handbook pages and is shown only
			// inside a handbook. Ordinary pages have neither, so there is nothing
			// a path could become.
			$report['notes'][] = __( 'The learning paths in the bundle were not imported: they need handbook pages, and this import created ordinary WordPress pages.', 'living-handbook' );
			return;
		}

		foreach ( $paths as $path ) {
			if ( is_array( $path ) ) {
				$this->import_path( $path, $term_id, $rule, $media_map, $key_to_id, $report );
			}
		}

		$counts  = (array) $report['paths'];
		$written = (int) ( $counts['created'] ?? 0 ) + (int) ( $counts['updated'] ?? 0 );
		if ( $written > 0 && ! Training::is_enabled() ) {
			// The type is registered either way, so the paths are stored and kept;
			// the module switch only decides whether they are shown.
			$report['notes'][] = __( 'Learning paths are switched off on this site. The imported paths are kept and appear once learning paths are switched on in the settings.', 'living-handbook' );
		}
	}

	/**
	 * Import one learning path: the same matching and the same run rules as a
	 * page, then the lessons mapped from bundle keys to this site's page IDs.
	 *
	 * @param array<string, mixed>  $path      Path entry.
	 * @param int                   $term_id   Target handbook term ID.
	 * @param string                $rule      Run rule.
	 * @param array<string, string> $media_map Original URL to new URL.
	 * @param array<string, int>    $key_to_id Bundle key to new page ID.
	 * @param array<string, mixed>  $report    Report (out).
	 * @return void
	 */
	private function import_path( array $path, int $term_id, string $rule, array $media_map, array $key_to_id, array &$report ): void {
		$key = isset( $path['key'] ) ? (string) $path['key'] : '';
		if ( '' === $key ) {
			return;
		}
		$origin = isset( $path['origin_id'] ) ? (string) $path['origin_id'] : '';
		$slug   = isset( $path['slug'] ) ? sanitize_title( (string) $path['slug'] ) : '';
		$title  = isset( $path['title'] ) ? sanitize_text_field( (string) $path['title'] ) : $slug;

		$existing = ( self::RULE_CREATE === $rule ) ? 0 : $this->find_existing( $origin, $key, $slug, $term_id, Training::POST_TYPE );

		if ( $existing > 0 && ! self::may_write( $existing ) ) {
			++$report['paths']['refused'];
			return;
		}
		if ( $existing > 0 && '' !== (string) get_post_meta( $existing, self::META_PROTECTED, true ) ) {
			++$report['paths']['protected'];
			return;
		}
		if ( $existing > 0 && self::RULE_SKIP === $rule ) {
			++$report['paths']['skipped'];
			return;
		}

		$content = isset( $path['content'] ) ? (string) $path['content'] : '';
		foreach ( $media_map as $from => $to ) {
			$content = str_replace( $from, $to, $content );
		}
		// External content, cleaned exactly like a page's.
		$content = HtmlSanitizer::clean_blocks( $content );

		$data = array(
			'post_type'    => Training::POST_TYPE,
			'post_title'   => $title,
			'post_content' => (string) wp_slash( $content ),
			'post_excerpt' => (string) wp_slash( wp_kses_post( isset( $path['excerpt'] ) ? (string) $path['excerpt'] : '' ) ),
		);
		$data = $this->with_password( $data, $path );

		$is_new = ( 0 === $existing );
		if ( $is_new ) {
			$status              = isset( $path['status'] ) ? (string) $path['status'] : 'draft';
			$data['post_status'] = in_array( $status, self::STATUSES, true ) ? $status : 'draft';
			$data['post_name']   = $slug;
			$result              = wp_insert_post( $data, true );
		} else {
			$data['ID'] = $existing;
			$result     = wp_update_post( $data, true );
		}
		if ( is_wp_error( $result ) ) {
			$report['notes'][] = $result->get_error_message();
			return;
		}

		$post_id = (int) $result;
		if ( $is_new ) {
			++$report['paths']['created'];
		} else {
			++$report['paths']['updated'];
		}

		update_post_meta( $post_id, self::META_ORIGIN, $origin );
		update_post_meta( $post_id, self::META_BUNDLE_KEY, $key );
		wp_set_object_terms( $post_id, array( $term_id ), Handbooks::TAXONOMY, false );

		$lessons = array();
		$missing = 0;
		foreach ( ( isset( $path['lessons'] ) && is_array( $path['lessons'] ) ? $path['lessons'] : array() ) as $lesson_key ) {
			$lesson_key = is_scalar( $lesson_key ) ? (string) $lesson_key : '';
			if ( '' !== $lesson_key && isset( $key_to_id[ $lesson_key ] ) ) {
				$lessons[] = $key_to_id[ $lesson_key ];
			} else {
				++$missing;
			}
		}
		Lessons::store( $post_id, $lessons );

		// Section headings (0.83.0), keyed by lesson key like the lessons. A
		// bundle from an older version has none, and the path keeps none.
		$sections = array();
		$given    = $path['sections'] ?? array();
		// An object when the manifest did not pass through JSON (an export
		// handed over in the same request), an array when it did.
		$given = is_object( $given ) ? get_object_vars( $given ) : $given;
		foreach ( ( is_array( $given ) ? $given : array() ) as $lesson_key => $heading ) {
			if ( isset( $key_to_id[ (string) $lesson_key ] ) && is_scalar( $heading ) ) {
				$sections[ $key_to_id[ (string) $lesson_key ] ] = (string) $heading;
			}
		}
		Lessons::store_sections( $post_id, $sections );

		if ( $missing > 0 ) {
			$report['notes'][] = sprintf(
				/* translators: 1: number of lessons, 2: learning path title. */
				_n(
					'Learning path "%2$s": %1$d lesson is not among the pages of the bundle and was left out.',
					'Learning path "%2$s": %1$d lessons are not among the pages of the bundle and were left out.',
					$missing,
					'living-handbook'
				),
				$missing,
				$title
			);
		}
	}

	/**
	 * Find or create the target handbook. An existing handbook keeps its access
	 * configuration; a newly created one starts at "members" even when the bundle
	 * says public, so an import can never silently publish content.
	 *
	 * @param array<string, mixed> $manifest Decoded manifest.
	 * @param array<string, mixed> $report   Report (out).
	 * @param int                  $chosen   Chosen target handbook term ID, or 0 for the bundle's own.
	 * @return int Term ID, 0 when the bundle names none, -1 when the handbook is one the user may not use.
	 */
	private function resolve_handbook( array $manifest, array &$report, int $chosen = 0 ): int {
		if ( $chosen > 0 ) {
			$target = get_term( $chosen, Handbooks::TAXONOMY );
			if ( $target instanceof WP_Term ) {
				// Whoever may not read a handbook may not write into it: an update
				// would overwrite pages they are not allowed to see.
				if ( ! AccessController::may_use_handbook( (int) $target->term_id ) ) {
					return -1;
				}
				$report['notes'][] = __( 'The pages went into the handbook you chose; its access configuration was left unchanged.', 'living-handbook' );
				return (int) $target->term_id;
			}
		}

		$data = isset( $manifest['handbook'] ) && is_array( $manifest['handbook'] ) ? $manifest['handbook'] : array();
		$slug = isset( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : '';
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : $slug;
		if ( '' === $slug ) {
			return 0;
		}

		$existing = get_term_by( 'slug', $slug, Handbooks::TAXONOMY );
		if ( $existing instanceof WP_Term ) {
			if ( ! AccessController::may_use_handbook( (int) $existing->term_id ) ) {
				return -1;
			}
			$report['notes'][] = __( 'An existing handbook was reused; its access configuration was left unchanged.', 'living-handbook' );
			return (int) $existing->term_id;
		}

		$created = wp_insert_term( '' !== $name ? $name : $slug, Handbooks::TAXONOMY, array( 'slug' => $slug ) );
		if ( is_wp_error( $created ) ) {
			return 0;
		}
		$term_id            = (int) $created['term_id'];
		$this->created_term = $term_id;

		update_term_meta( $term_id, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_MEMBERS );
		$report['notes'][] = __( 'The handbook was created with visibility "members". Raise it by hand if the content really should be public.', 'living-handbook' );

		$roles = array();
		foreach ( ( isset( $data['roles'] ) && is_array( $data['roles'] ) ? $data['roles'] : array() ) as $role ) {
			$role = sanitize_key( (string) $role );
			if ( '' !== $role && null !== get_role( $role ) ) {
				$roles[] = $role;
			}
		}
		if ( ! empty( $roles ) ) {
			update_term_meta( $term_id, Handbooks::META_ROLES, $roles );
		}

		// A per-user allowlist is not taken from a bundle. Current exports do not
		// write one, and an older bundle may still carry e-mail addresses from
		// another site's user base; restoring those here would be neither correct
		// nor data-minimal. Whoever imports sets the people by hand.
		if ( ! empty( $data['users'] ) ) {
			$report['notes'][] = __( 'The bundle carried a list of individually allowed users. It was not applied; set the people by hand if the handbook should be restricted.', 'living-handbook' );
		}

		return $term_id;
	}

	/**
	 * Sideload the bundle's media and return a map of the original URL to the new
	 * one, so page content can be pointed at this site's copies.
	 *
	 * A file that does not arrive is named in the report. Up to 0.75.1 it was
	 * dropped without a word, and the page kept pointing at the old site, which
	 * nobody notices until that site is gone.
	 *
	 * @param array<string, mixed>                      $manifest     Decoded manifest.
	 * @param callable(string): (string|false|WP_Error) $media_reader Returns the bytes of a bundle file, false, or a "too_large" WP_Error.
	 * @param array<string, mixed>                      $report       Report (out).
	 * @return array<string, string>
	 */
	private function import_media( array $manifest, callable $media_reader, array &$report ): array {
		$map       = array();
		$missing   = array();
		$refused   = array();
		$too_large = array();
		$items     = isset( $manifest['media'] ) && is_array( $manifest['media'] ) ? $manifest['media'] : array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$file     = isset( $item['file'] ) ? (string) $item['file'] : '';
			$original = isset( $item['original_url'] ) ? (string) $item['original_url'] : '';
			if ( '' === $file || '' === $original ) {
				continue;
			}
			$data = $media_reader( $file );
			if ( $data instanceof WP_Error ) {
				$too_large[] = basename( $file );
				continue;
			}
			if ( ! is_string( $data ) || '' === $data ) {
				$missing[] = basename( $file );
				continue;
			}
			// Not sideload_image(): that takes images only, and a bundle also
			// carries the PDFs and other files its pages link to.
			$url = MediaSideload::sideload_media( basename( $file ), $data );
			if ( '' !== $url ) {
				$map[ $original ] = $url;
			} else {
				$refused[] = basename( $file );
			}
		}

		$refused = array_values( array_unique( $refused ) );
		if ( array() !== $refused ) {
			$report['notes'][] = sprintf(
				/* translators: %s: list of file names. */
				_n(
					'This file from the bundle was not imported, because its type is not accepted, its content does not match its name, or it could not be stored: %s. Pages that use it still point at the old site.',
					'These files from the bundle were not imported, because their type is not accepted, their content does not match their name, or they could not be stored: %s. Pages that use them still point at the old site.',
					count( $refused ),
					'living-handbook'
				),
				wp_sprintf( '%l', $refused )
			);
		}
		$too_large = array_values( array_unique( $too_large ) );
		if ( array() !== $too_large ) {
			$report['notes'][] = sprintf(
				/* translators: %s: list of file names. */
				_n(
					'This file from the bundle was not imported, because it is too large for the import on this website: %s. Pages that use it still point at the old site.',
					'These files from the bundle were not imported, because they are too large for the import on this website: %s. Pages that use them still point at the old site.',
					count( $too_large ),
					'living-handbook'
				),
				wp_sprintf( '%l', $too_large )
			);
		}
		$missing = array_values( array_unique( $missing ) );
		if ( array() !== $missing ) {
			$report['notes'][] = sprintf(
				/* translators: %s: list of file names. */
				_n(
					'This file is listed in the bundle but missing from it: %s. Pages that use it still point at the old site.',
					'These files are listed in the bundle but missing from it: %s. Pages that use them still point at the old site.',
					count( $missing ),
					'living-handbook'
				),
				wp_sprintf( '%l', $missing )
			);
		}
		return $map;
	}

	/**
	 * Import one page from the manifest.
	 *
	 * @param array<string, mixed>  $page      Page entry.
	 * @param int                   $term_id   Target handbook term ID.
	 * @param string                $rule      Run rule.
	 * @param array<string, string> $media_map Original URL to new URL.
	 * @param array<string, int>    $key_to_id Bundle key to new post ID (in/out).
	 * @param array<int, int>       $touched   Post IDs written (out).
	 * @param array<string, mixed>  $report    Report (out).
	 * @return void
	 */
	private function import_page( array $page, int $term_id, string $rule, array $media_map, array &$key_to_id, array &$touched, array &$report ): void {
		$key = isset( $page['key'] ) ? (string) $page['key'] : '';
		if ( '' === $key ) {
			return;
		}
		$origin = isset( $page['origin_id'] ) ? (string) $page['origin_id'] : '';
		$slug   = isset( $page['slug'] ) ? sanitize_title( (string) $page['slug'] ) : '';

		$post_type = $this->as_pages ? 'page' : Handbook::POST_TYPE;
		$existing  = ( self::RULE_CREATE === $rule ) ? 0 : $this->find_existing( $origin, $key, $slug, $term_id, $post_type );

		// Not mapped either: a page the user may not edit does not become the
		// parent of a page they import.
		if ( $existing > 0 && ! self::may_write( $existing ) ) {
			++$report['refused'];
			return;
		}
		if ( $existing > 0 && '' !== (string) get_post_meta( $existing, self::META_PROTECTED, true ) ) {
			++$report['protected'];
			$key_to_id[ $key ] = $existing;
			return;
		}
		if ( $existing > 0 && self::RULE_SKIP === $rule ) {
			++$report['skipped'];
			$key_to_id[ $key ] = $existing;
			return;
		}

		$content = isset( $page['content'] ) ? (string) $page['content'] : '';
		foreach ( $media_map as $from => $to ) {
			$content = str_replace( $from, $to, $content );
		}
		// A bundle is a file from another site, so its content is treated like any
		// other external source: cleaned block by block, which keeps the delimiters.
		$content = HtmlSanitizer::clean_blocks( $content );

		$parent_key = isset( $page['parent_key'] ) ? (string) $page['parent_key'] : '';
		$parent_id  = ( '' !== $parent_key && isset( $key_to_id[ $parent_key ] ) ) ? $key_to_id[ $parent_key ] : 0;

		$data = array(
			'post_type'    => $post_type,
			'post_title'   => isset( $page['title'] ) ? sanitize_text_field( (string) $page['title'] ) : $slug,
			'post_content' => (string) wp_slash( $content ),
			'post_parent'  => $parent_id,
			'menu_order'   => isset( $page['order'] ) ? (int) $page['order'] : 0,
		);
		$data = $this->with_password( $data, $page );

		$is_new = ( 0 === $existing );
		if ( $is_new ) {
			$status              = isset( $page['status'] ) ? (string) $page['status'] : 'draft';
			$data['post_status'] = in_array( $status, self::STATUSES, true ) ? $status : 'draft';
			if ( $this->as_pages ) {
				// Always a draft, whatever the bundle says. See $as_pages.
				$data['post_status'] = 'draft';
			}
			$data['post_name'] = $slug;
			$result            = wp_insert_post( $data, true );
		} else {
			$data['ID'] = $existing;
			$result     = wp_update_post( $data, true );
		}
		if ( is_wp_error( $result ) ) {
			$report['notes'][] = $result->get_error_message();
			return;
		}

		$post_id           = (int) $result;
		$key_to_id[ $key ] = $post_id;
		$touched[]         = $post_id;
		if ( $is_new ) {
			++$report['created'];
		} else {
			++$report['updated'];
		}

		update_post_meta( $post_id, self::META_ORIGIN, $origin );
		update_post_meta( $post_id, self::META_BUNDLE_KEY, $key );

		if ( $this->as_pages ) {
			// An ordinary page carries none of what follows: the taxonomies are
			// registered on the handbook post type, the review fields are read by
			// screens a page never reaches, and a sync source on a page would
			// promise an update path that does not exist for it.
			return;
		}

		wp_set_object_terms( $post_id, array( $term_id ), Handbooks::TAXONOMY, false );
		$this->apply_terms( $post_id, isset( $page['terms'] ) && is_array( $page['terms'] ) ? $page['terms'] : array() );

		$source = isset( $page['source'] ) ? (string) $page['source'] : GitSync::SOURCE_WORDPRESS;
		update_post_meta( $post_id, GitSync::META_SOURCE, GitSync::SOURCE_GITHUB === $source ? GitSync::SOURCE_GITHUB : GitSync::SOURCE_WORDPRESS );
		$markdown_url = isset( $page['markdown_url'] ) ? (string) $page['markdown_url'] : '';
		if ( '' !== $markdown_url ) {
			update_post_meta( $post_id, GitSync::META_URL, esc_url_raw( $markdown_url ) );
		}

		// The freshness fields are local upkeep, so they only come from the bundle
		// when the page is new; an update leaves this site's own values alone.
		if ( $is_new ) {
			$this->apply_review_meta( $post_id, isset( $page['meta'] ) && is_array( $page['meta'] ) ? $page['meta'] : array() );
		}
	}

	/**
	 * Carry the password of a bundle entry over to the post data.
	 *
	 * A page protected on the source site has to stay protected here; up to
	 * 0.75.1 the import dropped the password and the page stood open. It is
	 * set on a new post and on an updated one alike, because an update that
	 * left an old password, or none, would not be the page the bundle holds.
	 * An entry without the key, from an older bundle or an unprotected post,
	 * leaves the post data alone, so an update keeps a password set here.
	 *
	 * @param array<string, mixed> $data  Post data for wp_insert_post() or wp_update_post().
	 * @param array<string, mixed> $entry Page or path entry of the bundle.
	 * @return array<string, mixed>
	 */
	private function with_password( array $data, array $entry ): array {
		$password = isset( $entry['password'] ) && is_scalar( $entry['password'] ) ? (string) $entry['password'] : '';
		if ( '' !== $password ) {
			// wp_insert_post() unslashes its input, and a password may hold a backslash.
			$data['post_password'] = wp_slash( $password );
		}
		return $data;
	}

	/**
	 * Find an existing post for a bundle entry: by origin id, then bundle key,
	 * then slug, within the target handbook.
	 *
	 * The lookup is marked internal, so it sees every post of the handbook
	 * whatever the reader filters would show the importing user; whether the
	 * user may write to what it finds is decided afterwards, on the post itself
	 * (may_write()), not left to the back-end list filter, which would hide
	 * such a post and so make the import create a second one.
	 *
	 * An import as ordinary pages has no handbook to look in. Its pages are
	 * found by origin id and bundle key only, among the site's pages: a slug
	 * alone would match any page of the site. Up to 0.75.1 they were looked for
	 * among handbook pages and never found, so every run created new drafts
	 * whatever the run rule said.
	 *
	 * @param string $origin    Origin id from the bundle.
	 * @param string $key       Bundle key.
	 * @param string $slug      Page slug.
	 * @param int    $term_id   Target handbook term ID, 0 for an import as ordinary pages.
	 * @param string $post_type Post type to look in: handbook pages, ordinary pages, or learning paths.
	 * @return int Post ID, or 0.
	 */
	private function find_existing( string $origin, string $key, string $slug, int $term_id, string $post_type = Handbook::POST_TYPE ): int {
		$base = AccessController::internal(
			array(
				'post_type'      => $post_type,
				'post_status'    => self::STATUSES,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $term_id > 0 ) {
			// Only the target handbook itself, not its child handbooks. With the
			// default include_children an "update" run into a parent handbook
			// matched a child handbook's page or path by origin, key or slug,
			// overwrote it and moved it into the parent.
			$base['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One lookup per imported entry, scoped to the target handbook.
				array(
					'taxonomy'         => Handbooks::TAXONOMY,
					'field'            => 'term_id',
					'terms'            => $term_id,
					'include_children' => false,
				),
			);
		} else {
			$slug = '';
		}

		foreach ( array(
			self::META_ORIGIN     => $origin,
			self::META_BUNDLE_KEY => $key,
		) as $meta_key => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$found = get_posts(
				array_merge(
					$base,
					array(
						'meta_key'   => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The origin and the bundle key live only in post meta.
						'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See the meta key.
					)
				)
			);
			if ( ! empty( $found ) ) {
				return PostIds::first( $found );
			}
		}

		if ( '' !== $slug ) {
			// post_name__in, not name: a "name" query is treated as a singular
			// lookup, and the handbook restriction above would then not apply, so
			// a page of the same slug in another handbook would match.
			$found = get_posts( array_merge( $base, array( 'post_name__in' => array( $slug ) ) ) );
			if ( ! empty( $found ) ) {
				return PostIds::first( $found );
			}
		}

		return 0;
	}

	/**
	 * Apply the four taxonomy terms, creating a term by slug and name when the
	 * target site does not have it yet.
	 *
	 * @param int                  $post_id Page ID.
	 * @param array<string, mixed> $terms   Terms per taxonomy from the bundle.
	 * @return void
	 */
	private function apply_terms( int $post_id, array $terms ): void {
		foreach ( HandbookExport::BUNDLE_TERM_KEYS as $key => $taxonomy ) {
			// The bundle key, and the taxonomy name for a bundle somebody wrote
			// by hand against the names of 0.83.0 and later.
			$list = isset( $terms[ $key ] ) && is_array( $terms[ $key ] ) ? $terms[ $key ] : ( isset( $terms[ $taxonomy ] ) && is_array( $terms[ $taxonomy ] ) ? $terms[ $taxonomy ] : array() );
			$ids  = array();
			foreach ( $list as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$slug = isset( $entry['slug'] ) ? sanitize_title( (string) $entry['slug'] ) : '';
				$name = isset( $entry['name'] ) ? sanitize_text_field( (string) $entry['name'] ) : $slug;
				if ( '' === $slug ) {
					continue;
				}
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term instanceof WP_Term ) {
					$ids[] = (int) $term->term_id;
					continue;
				}
				$created = wp_insert_term( '' !== $name ? $name : $slug, $taxonomy, array( 'slug' => $slug ) );
				if ( ! is_wp_error( $created ) ) {
					$ids[] = (int) $created['term_id'];
				}
			}
			wp_set_object_terms( $post_id, $ids, $taxonomy, false );
		}
	}

	/**
	 * Write the freshness metadata of a newly created page.
	 *
	 * @param int                  $post_id Page ID.
	 * @param array<string, mixed> $meta    Meta from the bundle.
	 * @return void
	 */
	private function apply_review_meta( int $post_id, array $meta ): void {
		$reviewed = isset( $meta['last_reviewed'] ) ? sanitize_text_field( (string) $meta['last_reviewed'] ) : '';
		if ( '' !== $reviewed ) {
			update_post_meta( $post_id, Metadata::REVIEWED, $reviewed );
		}
		$interval = isset( $meta['review_interval'] ) ? absint( $meta['review_interval'] ) : 0;
		if ( $interval > 0 ) {
			update_post_meta( $post_id, Metadata::INTERVAL, $interval );
		}
		$reviewer = isset( $meta['reviewer'] ) ? $this->user_id_from_identifier( (string) $meta['reviewer'] ) : 0;
		if ( $reviewer > 0 ) {
			update_post_meta( $post_id, Metadata::REVIEWER, $reviewer );
		}
		$depth = isset( $meta['toc_depth'] ) ? absint( $meta['toc_depth'] ) : 0;
		if ( $depth > 0 ) {
			update_post_meta( $post_id, Metadata::TOC_DEPTH, $depth );
		}
		if ( ! empty( $meta['ai_exclude'] ) ) {
			update_post_meta( $post_id, Metadata::AI_EXCLUDE, 1 );
		}
	}

	/**
	 * Resolve a bundle user identifier (e-mail, or login) to a local user ID.
	 *
	 * @param string $identifier E-mail or login.
	 * @return int User ID, or 0.
	 */
	private function user_id_from_identifier( string $identifier ): int {
		$identifier = trim( $identifier );
		if ( '' === $identifier ) {
			return 0;
		}
		$user = is_email( $identifier ) ? get_user_by( 'email', $identifier ) : get_user_by( 'login', $identifier );
		return false !== $user ? (int) $user->ID : 0;
	}

	/**
	 * Shows the report of the last import once, on the import screen.
	 *
	 * @return void
	 */
	public function result_notice(): void {
		if ( ! self::can_import() ) {
			return;
		}
		$screen = get_current_screen();
		if ( null === $screen || false === strpos( (string) $screen->id, MarkdownImportPage::MENU_SLUG ) ) {
			return;
		}
		$key    = self::NOTICE_TRANSIENT . get_current_user_id();
		$report = get_transient( $key );
		if ( ! is_array( $report ) ) {
			return;
		}
		delete_transient( $key );

		if ( isset( $report['error'] ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( (string) $report['error'] ) );
			return;
		}

		$summary = sprintf(
			/* translators: %s: list of page counts, such as "3 pages created and 1 page updated". */
			__( 'Bundle imported: %s.', 'living-handbook' ),
			wp_sprintf( '%l', self::page_counts( $report ) )
		);

		$paths = isset( $report['paths'] ) && is_array( $report['paths'] ) ? $report['paths'] : array();
		$total = 0;
		foreach ( array( 'created', 'updated', 'skipped', 'protected' ) as $count ) {
			$total += isset( $paths[ $count ] ) ? (int) $paths[ $count ] : 0;
		}
		if ( $total > 0 ) {
			$summary .= ' ' . sprintf(
				/* translators: %s: list of learning path counts, such as "1 learning path created and 2 learning paths updated". */
				__( 'Learning paths: %s.', 'living-handbook' ),
				wp_sprintf( '%l', self::path_counts( $paths ) )
			);
		}

		$notes = '';
		foreach ( array_unique( (array) $report['notes'] ) as $note ) {
			$notes .= '<li>' . esc_html( (string) $note ) . '</li>';
		}

		printf(
			'<div class="notice notice-success"><p>%1$s</p>%2$s</div>',
			esc_html( $summary ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html() above.
			'' !== $notes ? '<ul style="list-style:disc;margin-left:1.5em;">' . $notes . '</ul>' : ''
		);
	}

	/**
	 * The page counters of a report, each as its own sentence part.
	 *
	 * One part per number rather than one sentence with four of them, so each
	 * number gets its own plural form. Up to 0.75.1 the summary read "2 created,
	 * 0 updated", with no plural form for any of them.
	 *
	 * @param array<string, mixed> $report Import report.
	 * @return array<int, string>
	 */
	private static function page_counts( array $report ): array {
		$created   = (int) ( $report['created'] ?? 0 );
		$updated   = (int) ( $report['updated'] ?? 0 );
		$skipped   = (int) ( $report['skipped'] ?? 0 );
		$protected = (int) ( $report['protected'] ?? 0 );

		$parts = array(
			/* translators: %d: number of pages. */
			sprintf( _n( '%d page created', '%d pages created', $created, 'living-handbook' ), $created ),
			/* translators: %d: number of pages. */
			sprintf( _n( '%d page updated', '%d pages updated', $updated, 'living-handbook' ), $updated ),
			/* translators: %d: number of pages. */
			sprintf( _n( '%d page skipped', '%d pages skipped', $skipped, 'living-handbook' ), $skipped ),
			/* translators: %d: number of pages. */
			sprintf( _n( '%d page protected', '%d pages protected', $protected, 'living-handbook' ), $protected ),
		);

		return self::non_zero( $parts, array( $created, $updated, $skipped, $protected ) );
	}

	/**
	 * The learning path counters of a report, each as its own sentence part.
	 *
	 * @param array<string, mixed> $paths Learning path counters of an import report.
	 * @return array<int, string>
	 */
	private static function path_counts( array $paths ): array {
		$created   = (int) ( $paths['created'] ?? 0 );
		$updated   = (int) ( $paths['updated'] ?? 0 );
		$skipped   = (int) ( $paths['skipped'] ?? 0 );
		$protected = (int) ( $paths['protected'] ?? 0 );

		$parts = array(
			/* translators: %d: number of learning paths. */
			sprintf( _n( '%d learning path created', '%d learning paths created', $created, 'living-handbook' ), $created ),
			/* translators: %d: number of learning paths. */
			sprintf( _n( '%d learning path updated', '%d learning paths updated', $updated, 'living-handbook' ), $updated ),
			/* translators: %d: number of learning paths. */
			sprintf( _n( '%d learning path skipped', '%d learning paths skipped', $skipped, 'living-handbook' ), $skipped ),
			/* translators: %d: number of learning paths. */
			sprintf( _n( '%d learning path protected', '%d learning paths protected', $protected, 'living-handbook' ), $protected ),
		);

		return self::non_zero( $parts, array( $created, $updated, $skipped, $protected ) );
	}

	/**
	 * The parts whose number is not zero, or the first part when all are.
	 *
	 * "2 pages created" reads better than four numbers of which three are
	 * nothing; an import that wrote nothing still says so, with the first part.
	 *
	 * @param array<int, string> $parts   Sentence parts.
	 * @param array<int, int>    $numbers The number in each part, in the same order.
	 * @return array<int, string>
	 */
	private static function non_zero( array $parts, array $numbers ): array {
		$out = array();
		foreach ( $parts as $index => $part ) {
			if ( 0 !== ( $numbers[ $index ] ?? 0 ) ) {
				$out[] = $part;
			}
		}
		return array() !== $out ? $out : array( $parts[0] );
	}
}
