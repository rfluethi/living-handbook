<?php
/**
 * Warnings in the block editor, computed on the server.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Admin;

use WP_Post_Type;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries server-side checks to the block editor.
 *
 * Each check is a read-only REST field in the edit context; one script reads
 * the fields of the open page when the editor opens and after every save, and
 * shows a warning notice for each one that has something to say. The checks
 * run on the saved page, so the notice always describes what readers get.
 *
 * @since 0.84.0
 */
final class EditorNotices {

	/**
	 * Script handle.
	 */
	public const HANDLE = 'living-handbook-editor-notices';

	/**
	 * The checks: field name to post types (empty for every post type with
	 * readers in the REST API), callback and description.
	 *
	 * @var array<string, array{types: string[], callback: callable(int): string, description: callable(): string}>
	 */
	private static array $checks = array();

	/**
	 * Adds a check.
	 *
	 * @param string                $field       REST field name.
	 * @param string[]              $types       Post types, empty for all with readers.
	 * @param callable(int): string $callback    Returns the warning for a post id, or ''.
	 * @param callable(): string    $description Schema description; called late, as it is translated.
	 * @return void
	 */
	public static function add( string $field, array $types, callable $callback, callable $description ): void {
		self::$checks[ $field ] = array(
			'types'       => $types,
			'callback'    => $callback,
			'description' => $description,
		);
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_fields' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Registers one read-only field per check.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		foreach ( self::$checks as $field => $check ) {
			$callback = $check['callback'];
			register_rest_field(
				self::types( $check['types'] ),
				$field,
				array(
					'get_callback' => static function ( array $data ) use ( $callback ): string {
						$post_id = isset( $data['id'] ) ? (int) $data['id'] : 0;
						if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
							return '';
						}
						return (string) $callback( $post_id );
					},
					'schema'       => array(
						'description' => (string) ( $check['description'] )(),
						'type'        => 'string',
						'context'     => array( 'edit' ),
						'readonly'    => true,
					),
				)
			);
		}
	}

	/**
	 * Loads the script with the fields that apply to the open post type.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || '' === (string) $screen->post_type ) {
			return;
		}
		$fields = self::fields_for( (string) $screen->post_type );
		if ( array() === $fields ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			LIVING_HANDBOOK_URL . 'assets/js/editor-notices.js',
			array( 'wp-data', 'wp-editor', 'wp-notices' ),
			LIVING_HANDBOOK_VERSION,
			true
		);
		wp_add_inline_script( self::HANDLE, 'window.livingHandbookEditorNotices = ' . wp_json_encode( array( 'fields' => $fields ) ) . ';', 'before' );
	}

	/**
	 * The fields that apply to a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	public static function fields_for( string $post_type ): array {
		$fields = array();
		foreach ( self::$checks as $field => $check ) {
			if ( in_array( $post_type, self::types( $check['types'] ), true ) ) {
				$fields[] = $field;
			}
		}
		return $fields;
	}

	/**
	 * The post types of a check: as given, or every one with readers in the
	 * REST API.
	 *
	 * @param string[] $types As given.
	 * @return string[]
	 */
	public static function types( array $types ): array {
		if ( array() !== $types ) {
			return $types;
		}
		$all = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			// Pages are public but not publicly queryable, handbook pages the
			// other way round (PostType\Handbook): either has readers.
			if ( $type instanceof WP_Post_Type && ( $type->public || $type->publicly_queryable ) && $type->show_in_rest && 'attachment' !== $type->name ) {
				$all[] = $type->name;
			}
		}
		return $all;
	}
}
