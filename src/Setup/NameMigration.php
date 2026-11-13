<?php
/**
 * Moves the content of an installation from before 0.83.0 to the current names.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Setup;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Taxonomy\Taxonomies;
use LivingHandbook\Training\Training;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renames what the plugin stores under names of 0.82.0 and earlier.
 *
 * Up to 0.82.0 the post types were "handbook" and "lh_training", the
 * taxonomies "handbook_set", "handbook_type", "handbook_topic",
 * "handbook_role" and "handbook_audience", and the bookkeeping fields of a
 * page started with "_lh_". The plugin directory asks for a unique prefix of
 * at least four characters on everything a plugin puts into the shared
 * namespace, post types, taxonomies and post meta among them; "handbook" has
 * none, and "lh_" is two letters. Since 0.83.0 every one of these names starts
 * with "living_handbook_".
 *
 * What a name is stored in, and so what this moves:
 *
 * - the type of every post, and the taxonomy of every term;
 * - meta keys of posts, terms and users;
 * - templates a site edited in the Site Editor, whose slug carries the type
 *   ("single-handbook"), and the block attributes in templates, patterns,
 *   navigation menus and posts that name a type or a taxonomy;
 * - classic menu items, which store the type or taxonomy they link to;
 * - the screen options of each person (hidden columns, items per page);
 * - the switches of the four classifying taxonomies, which are keyed by name;
 * - the hierarchy cache WordPress keeps per taxonomy.
 *
 * Each step changes only rows that still carry an old name, so a second run
 * finds nothing to do. Transients under the old prefixes are caches and
 * deadlines: they are deleted rather than renamed and rebuild on demand.
 *
 * Request parameters are not stored, but they are in links people have sent:
 * LegacyArgs keeps reading the old ones.
 *
 * @since 0.83.0
 */
final class NameMigration {

	/**
	 * Old post type name to current one.
	 */
	public const POST_TYPES = array(
		'handbook'    => Handbook::POST_TYPE,
		'lh_training' => Training::POST_TYPE,
	);

	/**
	 * Old taxonomy name to current one.
	 */
	public const TAXONOMIES = array(
		'handbook_set'      => Handbooks::TAXONOMY,
		'handbook_type'     => Taxonomies::PAGE_TYPE,
		'handbook_topic'    => Taxonomies::TOPIC,
		'handbook_role'     => Taxonomies::ROLE,
		'handbook_audience' => Taxonomies::AUDIENCE,
	);

	/**
	 * Old meta key to current one, for every name a key ever had.
	 *
	 * The first six lines are older renames (0.16.0 and 0.56.0), pointed
	 * straight at today's key, so an installation from any version arrives in
	 * one step and no key is renamed twice in one run.
	 */
	public const META_KEYS = array(
		'living_handbook_feedback_yes'    => '_living_handbook_feedback_yes',
		'living_handbook_feedback_no'     => '_living_handbook_feedback_no',
		'living_handbook_feedback_voters' => '_living_handbook_feedback_voters',
		'living_handbook_source'          => '_living_handbook_source',
		'living_handbook_markdown_source' => '_living_handbook_source_url',
		'_lh_feedback_yes'                => '_living_handbook_feedback_yes',
		'_lh_feedback_no'                 => '_living_handbook_feedback_no',
		'_lh_feedback_voters'             => '_living_handbook_feedback_voters',
		'_lh_source'                      => '_living_handbook_source',
		'_lh_source_url'                  => '_living_handbook_source_url',
		'_lh_source_path'                 => '_living_handbook_source_path',
		'_lh_app_handbook'                => '_living_handbook_app_handbook',
		'_lh_bundle_key'                  => '_living_handbook_bundle_key',
		'_lh_github_folder'               => '_living_handbook_github_folder',
		'_lh_import_file'                 => '_living_handbook_import_file',
		'_lh_import_hash'                 => '_living_handbook_import_hash',
		'_lh_import_parent_title'         => '_living_handbook_import_parent_title',
		'_lh_import_protected'            => '_living_handbook_import_protected',
		'_lh_moved_from'                  => '_living_handbook_moved_from',
		'_lh_origin_id'                   => '_living_handbook_origin_id',
		'_lh_sync_error'                  => '_living_handbook_sync_error',
		'_lh_sync_status'                 => '_living_handbook_sync_status',
		'_lh_training_lessons'            => '_living_handbook_training_lessons',
		'_lh_transport_set'               => '_living_handbook_transport_set',
	);

	/**
	 * Old column keys of the page list to current ones, as they are stored in
	 * the hidden columns of a person's screen options.
	 */
	private const COLUMNS = array(
		'lh_access'  => 'living_handbook_access_level',
		'lh_source'  => 'living_handbook_source_filter',
		'lh_version' => 'living_handbook_handbook_version',
	);

	/**
	 * Transient prefixes of 0.82.0 and earlier.
	 */
	public const OLD_TRANSIENT_PREFIXES = array( 'lh_areas_', 'lh_fb_', 'lh_preview_' );

	/**
	 * The post types whose content can carry block attributes that name a
	 * type or a taxonomy. Revisions are left as they are: they are history.
	 */
	private const BLOCK_CONTENT_TYPES = array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation', 'page', 'post' );

	/**
	 * Runs every step. Safe to run again.
	 *
	 * @return void
	 */
	public static function run(): void {
		self::rename_post_types();
		self::rename_taxonomies();
		self::rename_meta_keys();
		self::rename_templates();
		self::rewrite_block_attributes();
		self::rename_menu_items();
		self::rename_screen_options();
		self::rename_taxonomy_switches();
		self::delete_old_transients();
	}

	/**
	 * Gives every post of an old type the current one.
	 *
	 * @return void
	 */
	private static function rename_post_types(): void {
		global $wpdb;

		$touched = array();
		foreach ( self::POST_TYPES as $old => $new ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration; no API changes the type of a post without saving it again.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $old ) );
			if ( ! $ids ) {
				continue;
			}
			$wpdb->update( $wpdb->posts, array( 'post_type' => $new ), array( 'post_type' => $old ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$touched = array_merge( $touched, array_map( 'intval', $ids ) );
		}

		if ( $touched ) {
			// The rows changed underneath WordPress: a persistent object cache would
			// keep answering with the old type.
			wp_cache_delete_multiple( $touched, 'posts' );
			wp_cache_set_posts_last_changed();
		}
	}

	/**
	 * Moves every term of an old taxonomy into the current one.
	 *
	 * The relationships between posts and terms go by term_taxonomy_id and stay
	 * as they are. WordPress keeps the hierarchy of a hierarchical taxonomy in
	 * an option named after it; the old one is deleted, the new one is built on
	 * the next request that needs it.
	 *
	 * @return void
	 */
	private static function rename_taxonomies(): void {
		global $wpdb;

		$touched = array();
		foreach ( self::TAXONOMIES as $old => $new ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration; no API moves a term to another taxonomy.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $old ) );
			if ( $ids ) {
				$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => $new ), array( 'taxonomy' => $old ) );
				$touched = array_merge( $touched, array_map( 'intval', $ids ) );
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			delete_option( $old . '_children' );
			delete_option( $new . '_children' );
		}

		if ( $touched ) {
			wp_cache_delete_multiple( $touched, 'terms' );
			wp_cache_set_terms_last_changed();
		}
	}

	/**
	 * Renames the meta keys of posts, terms and users.
	 *
	 * Where a row with the new key already exists for the same object, the old
	 * row is the stale one and is removed instead, so no object ends up with
	 * two values under one key.
	 *
	 * @return void
	 */
	private static function rename_meta_keys(): void {
		global $wpdb;

		$tables = array(
			'post_meta' => array( $wpdb->postmeta, 'post_id' ),
			'term_meta' => array( $wpdb->termmeta, 'term_id' ),
			'user_meta' => array( $wpdb->usermeta, 'user_id' ),
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time migration renaming meta keys; no API renames a key.
		foreach ( $tables as $group => $table ) {
			list( $name, $column ) = $table;
			$touched               = array();
			foreach ( self::META_KEYS as $old => $new ) {
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE meta_key = %s', $column, $name, $old ) );
				if ( ! $ids ) {
					continue;
				}
				$wpdb->query(
					$wpdb->prepare(
						'DELETE old FROM %i AS old INNER JOIN %i AS current ON old.%i = current.%i AND current.meta_key = %s WHERE old.meta_key = %s',
						$name,
						$name,
						$column,
						$column,
						$new,
						$old
					)
				);
				$wpdb->update( $name, array( 'meta_key' => $new ), array( 'meta_key' => $old ) );
				$touched = array_merge( $touched, array_map( 'intval', $ids ) );
			}
			if ( $touched ) {
				wp_cache_delete_multiple( array_values( array_unique( $touched ) ), $group );
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Renames the templates a site has edited.
	 *
	 * The Site Editor saves an edited template as a post whose name is the
	 * template's slug, and the slug carries the type or taxonomy it is for:
	 * "single-handbook", "taxonomy-handbook_set", also one a site added itself,
	 * such as "single-handbook-welcome". Without the rename the edited version
	 * stays in the database and the shipped one takes its place.
	 *
	 * @return void
	 */
	private static function rename_templates(): void {
		global $wpdb;

		$names = array_merge( self::POST_TYPES, self::TAXONOMIES );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration; templates are looked up by slug, which is what changes.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type IN ( 'wp_template', 'wp_template_part' ) AND ( post_name LIKE %s OR post_name LIKE %s )", '%handbook%', '%lh\_training%' ) );

		foreach ( (array) $rows as $row ) {
			$renamed = (string) $row->post_name;
			foreach ( $names as $old => $new ) {
				$renamed = (string) preg_replace( '/^((?:single|taxonomy|archive)-)' . preg_quote( $old, '/' ) . '(?=-|$)/', '$1' . $new, $renamed );
			}
			if ( $renamed === $row->post_name ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above; the cache of the row is cleared right after.
			$wpdb->update( $wpdb->posts, array( 'post_name' => $renamed ), array( 'ID' => (int) $row->ID ) );
			clean_post_cache( (int) $row->ID );
		}
	}

	/**
	 * Rewrites the block attributes that name an old type or taxonomy.
	 *
	 * Only the JSON in block comments is touched, never text. A taxonomy name
	 * such as "handbook_set" is specific enough to replace wherever it stands
	 * as a JSON string. "handbook" is an ordinary word, so a post type is only
	 * replaced where an attribute says it is one: "postType" of a query or a
	 * post-type link, "type" of a navigation link whose "kind" is "post-type".
	 *
	 * @return void
	 */
	private static function rewrite_block_attributes(): void {
		global $wpdb;

		$types = implode( ',', array_fill( 0, count( self::BLOCK_CONTENT_TYPES ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One-time migration; the statement holds placeholders only, one per type, and the replacements come as one array.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type IN ( {$types} ) AND post_content LIKE %s AND ( post_content LIKE %s OR post_content LIKE %s )", array_merge( self::BLOCK_CONTENT_TYPES, array( '%<!-- wp:%', '%"handbook%', '%"lh\_training"%' ) ) ) );

		foreach ( (array) $rows as $row ) {
			$content = self::rewrite_block_comments( (string) $row->post_content );
			if ( $content === $row->post_content ) {
				continue;
			}
			// Straight to the row: saving through wp_update_post() would write a
			// revision and run every save hook for what is a change of names.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above; the cache of the row is cleared right after.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => (int) $row->ID ) );
			clean_post_cache( (int) $row->ID );
		}
	}

	/**
	 * Applies the renames to the attributes of every block comment in a text.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function rewrite_block_comments( string $content ): string {
		return (string) preg_replace_callback(
			'/<!--\s+wp:[a-z0-9\/-]+\s+(\{.*?\})\s+\/?-->/s',
			static function ( array $found ): string {
				$json = $found[1];
				foreach ( self::TAXONOMIES as $old => $new ) {
					$json = str_replace( '"' . $old . '"', '"' . $new . '"', $json );
				}
				foreach ( self::POST_TYPES as $old => $new ) {
					$json = str_replace( '"postType":"' . $old . '"', '"postType":"' . $new . '"', $json );
					if ( str_contains( $json, '"kind":"post-type"' ) ) {
						$json = str_replace( '"type":"' . $old . '"', '"type":"' . $new . '"', $json );
					}
					if ( 'handbook' !== $old ) {
						$json = str_replace( '"' . $old . '"', '"' . $new . '"', $json );
					}
				}
				return str_replace( $found[1], $json, $found[0] );
			},
			$content
		);
	}

	/**
	 * Points classic menu items at the new names.
	 *
	 * @return void
	 */
	private static function rename_menu_items(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One-time migration of menu item meta.
		$touched = array();
		foreach ( array_merge( self::POST_TYPES, self::TAXONOMIES ) as $old => $new ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object' AND meta_value = %s", $old ) );
			if ( ! $ids ) {
				continue;
			}
			$wpdb->update(
				$wpdb->postmeta,
				array( 'meta_value' => $new ),
				array(
					'meta_key'   => '_menu_item_object',
					'meta_value' => $old,
				)
			);
			$touched = array_merge( $touched, array_map( 'intval', $ids ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

		if ( $touched ) {
			wp_cache_delete_multiple( $touched, 'post_meta' );
		}
	}

	/**
	 * Moves each person's screen options to the new screen names.
	 *
	 * WordPress stores them per screen, and a screen is named after the type or
	 * taxonomy it lists ("edit_handbook_per_page", "manageedit-handbookcolumnshidden").
	 * The hidden columns also name columns: a taxonomy column carries the
	 * taxonomy name, and three columns of the page list had an "lh_" key.
	 *
	 * @return void
	 */
	private static function rename_screen_options(): void {
		global $wpdb;

		$keys = array();
		foreach ( array_merge( self::POST_TYPES, self::TAXONOMIES ) as $old => $new ) {
			foreach ( array( 'manageedit-%scolumnshidden', 'edit_%s_per_page', 'metaboxhidden_%s', 'closedpostboxes_%s', 'meta-box-order_%s', 'screen_layout_%s' ) as $pattern ) {
				$keys[ sprintf( $pattern, $old ) ] = sprintf( $pattern, $new );
			}
		}

		$columns = self::COLUMNS;
		foreach ( self::TAXONOMIES as $old => $new ) {
			$columns[ 'taxonomy-' . $old ] = 'taxonomy-' . $new;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time migration of screen options.
		foreach ( $keys as $old => $new ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", $old ) );
			foreach ( (array) $rows as $row ) {
				$user_id = (int) $row->user_id;
				$value   = maybe_unserialize( $row->meta_value );
				if ( is_array( $value ) && str_ends_with( $old, 'columnshidden' ) ) {
					$value = array_values(
						array_map(
							static function ( $column ) use ( $columns ) {
								return is_string( $column ) && isset( $columns[ $column ] ) ? $columns[ $column ] : $column;
							},
							$value
						)
					);
				}
				// A setting under the new name wins; it was made later.
				if ( '' === (string) get_user_meta( $user_id, $new, true ) ) {
					update_user_meta( $user_id, $new, $value );
				}
				$wpdb->delete( $wpdb->usermeta, array( 'umeta_id' => (int) $row->umeta_id ) );
				wp_cache_delete( $user_id, 'user_meta' );
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Keys the stored taxonomy switches by the new names.
	 *
	 * @return void
	 */
	private static function rename_taxonomy_switches(): void {
		$stored = get_option( Taxonomies::OPTION_ENABLED, null );
		if ( ! is_array( $stored ) ) {
			return;
		}

		$changed = false;
		foreach ( self::TAXONOMIES as $old => $new ) {
			if ( array_key_exists( $old, $stored ) ) {
				if ( ! array_key_exists( $new, $stored ) ) {
					$stored[ $new ] = $stored[ $old ];
				}
				unset( $stored[ $old ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			update_option( Taxonomies::OPTION_ENABLED, $stored );
		}
	}

	/**
	 * Deletes the transients written under the old prefixes.
	 *
	 * @return void
	 */
	public static function delete_old_transients(): void {
		global $wpdb;

		foreach ( self::OLD_TRANSIENT_PREFIXES as $prefix ) {
			// The names first, then delete_transient() for each, so the copy in the
			// options cache goes with the row. On a persistent object cache the old
			// transients never reached the table; nothing reads them any more, and
			// they expire there on their own.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No API lists transients by prefix.
			$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . $prefix ) . '%' ) );
			foreach ( $names as $name ) {
				delete_transient( substr( (string) $name, strlen( '_transient_' ) ) );
			}
		}
	}
}
