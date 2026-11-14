<?php
/**
 * The file protection on the Access tab of the settings page.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Files;

use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows whether the protection holds, and lets an administrator test it and
 * move the files that wait.
 */
final class ProtectionAdmin {

	/**
	 * The admin-post action of the self-test.
	 */
	public const ACTION_TEST = 'living_handbook_protect_selftest';

	/**
	 * The admin-post action of "Move now".
	 */
	public const ACTION_MOVE = 'living_handbook_protect_now';

	/**
	 * The actions whose forms the page footer prints.
	 *
	 * @var array<string, true>
	 */
	private static array $forms = array();

	/**
	 * Hooks the two actions.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION_TEST, array( $this, 'handle_test' ) );
		add_action( 'admin_post_' . self::ACTION_MOVE, array( $this, 'handle_move' ) );
	}

	/**
	 * Runs the self-test and returns to the tab.
	 *
	 * @return void
	 */
	public function handle_test(): void {
		check_admin_referer( self::ACTION_TEST );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'living-handbook' ) );
		}
		ServerRules::selftest();
		self::back_to_tab();
	}

	/**
	 * Moves files for one pass and returns to the tab.
	 *
	 * @return void
	 */
	public function handle_move(): void {
		check_admin_referer( self::ACTION_MOVE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'living-handbook' ) );
		}
		if ( ! is_array( get_option( ProtectedFiles::OPTION_QUEUE ) ) && 'all' !== get_option( ProtectedFiles::OPTION_QUEUE ) ) {
			update_option( ProtectedFiles::OPTION_QUEUE, 'all', false );
		}
		ProtectedFiles::run_queue();
		self::back_to_tab();
	}

	/**
	 * Back to the Access tab.
	 *
	 * @return void
	 */
	public static function back_to_tab(): void {
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Handbook::POST_TYPE . '&page=' . Settings::PAGE_SLUG . '&tab=access' ) );
		exit;
	}

	/**
	 * The field on the Access tab.
	 *
	 * The field sits inside the settings form, and a form cannot hold another.
	 * The buttons therefore belong to small forms in the page footer
	 * (button()); sending the settings form elsewhere with formaction would
	 * carry its fields along, among them action=update, and admin-post.php
	 * would answer 400.
	 *
	 * @return void
	 */
	public static function render_field(): void {
		$last      = ServerRules::last();
		$misplaced = count( ProtectedFiles::misplaced() );
		$server    = ServerRules::server();

		switch ( $last['result'] ) {
			case 'protected':
				$class = 'notice-success';
				$text  = __( 'The protection holds: a file in the protected folder was refused to a visitor who is not signed in.', 'living-handbook' );
				break;
			case 'open':
				$class = 'notice-error';
				$text  = __( 'The protection does not hold: the protected folder hands out its files to anyone. Add the rule below to the server, or ask your host to.', 'living-handbook' );
				break;
			case 'locked':
				$class = 'notice-error';
				$text  = __( 'The folder is locked, but the files do not reach anyone: the server refuses them before WordPress sees the request. On Apache this means mod_rewrite is missing or the .htaccess may not use it (AllowOverride).', 'living-handbook' );
				break;
			case 'unknown':
				$class = 'notice-warning';
				/* translators: %s: error message of the request. */
				$text = sprintf( __( 'The test could not reach the site: %s. Until it passes, treat the protection as not set up.', 'living-handbook' ), $last['detail'] );
				break;
			default:
				$class = 'notice-warning';
				$text  = __( 'Not tested yet. Until the test passes, treat the protection as not set up.', 'living-handbook' );
		}

		echo '<div class="notice inline ' . esc_attr( $class ) . '"><p>' . esc_html( $text ) . '</p></div>';
		if ( $last['time'] > 0 ) {
			/* translators: %s: date and time of the last test. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last tested: %s', 'living-handbook' ), wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $last['time'] ) ) ) . '</p>';
		}

		if ( self::offloaded() ) {
			echo '<div class="notice inline notice-warning"><p>' . esc_html__( 'The uploads are served from another address than the site, probably by an offload plugin or a CDN. Their copies are not protected by this folder.', 'living-handbook' ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Files of pages in handbooks that are not public live in a protected folder, and the plugin hands them out only to whoever may read the page. Public files stay where they are.', 'living-handbook' ) . '</p>';

		echo '<p>' . self::button( self::ACTION_TEST, __( 'Test the protection', 'living-handbook' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().

		if ( $misplaced > 0 ) {
			/* translators: %d: number of files that wait to be moved. */
			echo '<p>' . esc_html( sprintf( _n( '%d file waits to be moved. This happens in the background; you can also move now.', '%d files wait to be moved. This happens in the background; you can also move now.', $misplaced, 'living-handbook' ), $misplaced ) ) . '</p>';
			echo '<p>' . self::button( self::ACTION_MOVE, __( 'Move now', 'living-handbook' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
		}

		if ( 'nginx' === $server || 'open' === $last['result'] ) {
			echo '<p>' . esc_html__( 'nginx reads no .htaccess. Add this to the server block of the site:', 'living-handbook' ) . '</p>';
			echo '<textarea class="large-text code" rows="9" readonly>' . esc_textarea( ServerRules::nginx() ) . '</textarea>';
		}
		echo '<p class="description">' . esc_html__( 'Deactivating the plugin keeps these files locked: the rule stays, and without the plugin nothing answers it. Deleting the plugin with "Also delete all handbook pages, handbooks and their data" ticked moves them back first.', 'living-handbook' ) . '</p>';

		ProtectedFileUse::render_report();
	}

	/**
	 * A button that sends its own form to admin-post.php.
	 *
	 * @since 0.84.0
	 *
	 * @param string $action admin-post action, also the nonce action.
	 * @param string $label  Button text.
	 * @return string Escaped HTML.
	 */
	public static function button( string $action, string $label ): string {
		if ( array() === self::$forms ) {
			add_action( 'admin_footer', array( __CLASS__, 'print_forms' ) );
		}
		self::$forms[ $action ] = true;

		return '<button type="submit" class="button" form="' . esc_attr( self::form_id( $action ) ) . '">' . esc_html( $label ) . '</button>';
	}

	/**
	 * Prints the forms of the buttons, outside the settings form.
	 *
	 * @return void
	 */
	public static function print_forms(): void {
		foreach ( array_keys( self::$forms ) as $action ) {
			echo '<form id="' . esc_attr( self::form_id( $action ) ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden>';
			echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
			echo '</form>';
		}
	}

	/**
	 * The id of a button's form.
	 *
	 * @param string $action admin-post action.
	 * @return string
	 */
	private static function form_id( string $action ): string {
		return str_replace( '_', '-', $action ) . '-form';
	}

	/**
	 * Whether the uploads are served from another host than the site.
	 *
	 * @return bool
	 */
	public static function offloaded(): bool {
		$uploads = wp_get_upload_dir();
		$files   = strtolower( (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_HOST ) );
		$site    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return '' !== $files && '' !== $site && $files !== $site;
	}
}
