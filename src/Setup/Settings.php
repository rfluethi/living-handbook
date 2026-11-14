<?php
/**
 * The plugin settings page, one tab each for the GitHub sync, classification,
 * learning paths, appearance, feedback, access and uninstall.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Setup;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Files\ProtectionAdmin;
use LivingHandbook\Frontend\Appearance;
use LivingHandbook\Frontend\Sitemap;
use LivingHandbook\Git\GitSync;
use LivingHandbook\Git\SyncSchedule;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Search\SearchLog;
use LivingHandbook\Taxonomy\Taxonomies;
use LivingHandbook\Training\Training;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the plugin's single settings page with the Settings API, so the form
 * posts to options.php: a browser reload does not resubmit, the options are
 * validated by their sanitize callbacks, and settings_errors works. Most
 * options belong to the module they configure (GitSync, Taxonomies, Training,
 * Appearance) and are only registered here. This class owns the page, the
 * fields and three options of its own (custom CSS, public feedback and the
 * no-access page), and re-applies the cron schedule when the frequency
 * changes.
 */
final class Settings {

	/**
	 * The settings group prefix. Every tab registers into a group of its own,
	 * and that is not cosmetic: options.php walks the group of the submitted
	 * form and calls update_option() for every option in it, with null for the
	 * ones the form did not send (wp-admin/options.php, the loop over
	 * $allowed_options). One group across all tabs would therefore empty the
	 * options of every tab that was not on screen, on every save.
	 */
	private const OPTION_GROUP = 'living_handbook_settings';

	/**
	 * Returns the tabs in the order they are shown, as slug => translated label.
	 * The first one is the default.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		return array(
			'sync'       => __( 'GitHub sync', 'living-handbook' ),
			'taxonomies' => __( 'Classification', 'living-handbook' ),
			'training'   => __( 'Learning paths', 'living-handbook' ),
			'appearance' => __( 'Appearance', 'living-handbook' ),
			'feedback'   => __( 'Feedback', 'living-handbook' ),
			'access'     => __( 'Access', 'living-handbook' ),
			'uninstall'  => __( 'Uninstall', 'living-handbook' ),
		);
	}

	/**
	 * Returns the settings group of one tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function group( string $tab ): string {
		return self::OPTION_GROUP . '_' . $tab;
	}

	/**
	 * Returns the section and field page of one tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	private static function tab_page( string $tab ): string {
		return self::PAGE_SLUG . '_' . $tab;
	}

	/**
	 * Returns the tab currently being shown, defaulting to the first one.
	 *
	 * @return string
	 */
	public static function current_tab(): string {
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which tab to display, not acting on it; the value is checked against the known tabs.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
	}

	/**
	 * The settings page slug (kept equal to the previous page so the submenu
	 * order and the sync-error notice still target it).
	 */
	public const PAGE_SLUG = 'living-handbook-sync';

	/**
	 * Option holding the site's custom CSS for the handbook frontend, so a site
	 * can style the handbook from the plugin instead of the theme; it is removed
	 * when the plugin is uninstalled.
	 */
	public const OPTION_CUSTOM_CSS = 'living_handbook_custom_css';

	/**
	 * Option that lets logged-out visitors vote on public pages. Off by default:
	 * anonymous voting has no per-person limit (see Feedback), so a site opts in
	 * deliberately. No cookie, no IP and nothing else personal is stored either
	 * way.
	 */
	public const OPTION_PUBLIC_FEEDBACK = 'living_handbook_public_feedback';

	/**
	 * Page shown to a logged-in user who may not read a handbook.
	 *
	 * 0 means the built-in message. Setting a page lets a site explain access in
	 * its own words and design, for example with a contact form or the name of
	 * the team that grants access.
	 */
	public const OPTION_DENIED_PAGE = 'living_handbook_denied_page';

	/**
	 * The screen the colour picker assets belong on, so they load there and
	 * nowhere else.
	 *
	 * @var string
	 */
	private string $color_picker_hook = '';

	/**
	 * Script handle that carries the colour picker set-up of the settings screen.
	 */
	public const COLOR_PICKER_HANDLE = 'living-handbook-settings-colors';

	/**
	 * Determines whether anonymous voting on public pages is switched on.
	 *
	 * @return bool
	 */
	public static function public_feedback_enabled(): bool {
		return (bool) get_option( self::OPTION_PUBLIC_FEEDBACK, false );
	}

	/**
	 * Registers the hooks with WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// Re-apply the cron schedule whenever the frequency option changes or is
		// first written.
		add_action( 'update_option_' . SyncSchedule::OPTION_SCHEDULE, array( $this, 'reschedule' ) );
		add_action( 'add_option_' . SyncSchedule::OPTION_SCHEDULE, array( $this, 'reschedule' ) );
	}

	/**
	 * Adds the settings submenu under the handbook menu.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Handbook::POST_TYPE,
			__( 'Settings', 'living-handbook' ),
			__( 'Settings', 'living-handbook' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'register_help' ) );
			$this->color_picker_hook = $hook;
		}
	}

	/**
	 * Loads the colour picker WordPress already ships on the settings screen, and
	 * the line that turns the colour fields into pickers, with the theme's own
	 * palette as the swatches underneath.
	 *
	 * The line used to be printed by hand into the admin footer, a <script> tag
	 * of its own. It now rides on a registered handle with wp_add_inline_script(),
	 * which is what puts it under WordPress's control: it is printed only when
	 * the handle is, after the picker it needs, and a Content Security Policy
	 * plugin or a script optimiser sees it as part of that handle instead of as
	 * an anonymous tag. The handle has no file, it exists to carry the line and
	 * its dependency on wp-color-picker.
	 *
	 * Without JavaScript the fields stay plain text inputs that accept a hex
	 * colour, which is why they are text inputs in the markup: a type="color"
	 * input has no empty state, and empty is what "the theme decides" looks like.
	 *
	 * @param string $hook Current admin screen.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->color_picker_hook || $hook !== $this->color_picker_hook ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_register_script( self::COLOR_PICKER_HANDLE, false, array( 'jquery', 'wp-color-picker' ), LIVING_HANDBOOK_VERSION, true );
		wp_enqueue_script( self::COLOR_PICKER_HANDLE );

		$palette = array_keys( Appearance::theme_palette() );
		wp_add_inline_script(
			self::COLOR_PICKER_HANDLE,
			// Every entry passed sanitize_hex_color(), and wp_json_encode() escapes
			// the result for a script context.
			'jQuery(function($){$(".living-handbook-color").wpColorPicker({palettes:' . wp_json_encode( $palette ) . '});});'
		);
	}

	/**
	 * Adds a contextual Help tab explaining the Custom CSS field, with two
	 * examples and a link to the customization documentation.
	 *
	 * @return void
	 */
	public function register_help(): void {
		$screen = get_current_screen();
		if ( null === $screen ) {
			return;
		}
		$doc     = 'https://github.com/rfluethi/living-handbook/blob/main/docs/technical/en/living-handbook-technical/customization.md';
		$content = '<p>' . esc_html__( 'Add CSS that loads on the handbook pages only. It is stored with the plugin and removed when you delete the plugin, unlike CSS kept in the theme.', 'living-handbook' ) . '</p>'
			. '<p>' . esc_html__( 'Target the plugin classes and the --lh-* custom properties. For example:', 'living-handbook' ) . '</p>'
			. '<pre>.living-handbook-entry, .living-handbook-nav { --lh-accent: #b30000; }' . "\n" . '.living-handbook-card__dot { display: none; }</pre>'
			. '<p>' . sprintf(
				/* translators: %s: link to the customization documentation. */
				esc_html__( 'The full reference of variables and class names is in the %s.', 'living-handbook' ),
				'<a href="' . esc_url( $doc ) . '" target="_blank" rel="noreferrer noopener">' . esc_html__( 'customization documentation', 'living-handbook' ) . '</a>'
			) . '</p>';
		$screen->add_help_tab(
			array(
				'id'      => 'living_handbook_css_help',
				'title'   => __( 'Custom CSS', 'living-handbook' ),
				'content' => $content,
			)
		);
	}

	/**
	 * Registers the settings, sections and fields.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::group( 'sync' ),
			SyncSchedule::OPTION_SCHEDULE,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_schedule' ),
				'default'           => 'weekly',
			)
		);
		register_setting(
			self::group( 'uninstall' ),
			GitSync::OPTION_UNINSTALL,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_uninstall' ),
				'default'           => 0,
			)
		);
		register_setting(
			self::group( 'appearance' ),
			self::OPTION_CUSTOM_CSS,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_css' ),
				'default'           => '',
			)
		);
		register_setting(
			self::group( 'taxonomies' ),
			Taxonomies::OPTION_ENABLED,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Taxonomies::class, 'sanitize_enabled' ),
				'default'           => array(),
			)
		);
		register_setting(
			self::group( 'training' ),
			Training::OPTION_ENABLED,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( Training::class, 'sanitize_enabled' ),
				'default'           => 0,
			)
		);
		register_setting(
			self::group( 'feedback' ),
			self::OPTION_PUBLIC_FEEDBACK,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_public_feedback' ),
				'default'           => 0,
			)
		);
		register_setting(
			self::group( 'feedback' ),
			SearchLog::OPTION_ENABLED,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( SearchLog::class, 'sanitize_enabled' ),
				'default'           => 1,
			)
		);
		register_setting(
			self::group( 'access' ),
			self::OPTION_DENIED_PAGE,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_denied_page' ),
				'default'           => 0,
			)
		);
		register_setting(
			self::group( 'access' ),
			Sitemap::OPTION_ENABLED,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( Sitemap::class, 'sanitize_enabled' ),
				'default'           => 0,
			)
		);
		register_setting(
			self::group( 'appearance' ),
			Appearance::OPTION_COLORS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Appearance::class, 'sanitize_colors' ),
				'default'           => array(),
			)
		);
		register_setting(
			self::group( 'appearance' ),
			Appearance::OPTION_BASE_SIZE,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( Appearance::class, 'sanitize_size' ),
				'default'           => 100,
			)
		);

		add_settings_section( 'living_handbook_sync_section', '', '__return_null', self::tab_page( 'sync' ) );
		add_settings_field(
			SyncSchedule::OPTION_SCHEDULE,
			__( 'Automatic sync', 'living-handbook' ),
			array( $this, 'render_schedule_field' ),
			self::tab_page( 'sync' ),
			'living_handbook_sync_section',
			array( 'label_for' => SyncSchedule::OPTION_SCHEDULE )
		);

		add_settings_section( 'living_handbook_appearance_section', '', array( $this, 'render_appearance_intro' ), self::tab_page( 'appearance' ) );

		add_settings_field(
			Appearance::OPTION_BASE_SIZE,
			__( 'Text size', 'living-handbook' ),
			array( $this, 'render_base_size_field' ),
			self::tab_page( 'appearance' ),
			'living_handbook_appearance_section',
			array( 'label_for' => Appearance::OPTION_BASE_SIZE )
		);

		foreach ( Appearance::fields() as $key => $field ) {
			add_settings_field(
				Appearance::OPTION_COLORS . '_' . $key,
				$field['label'],
				array( $this, 'render_color_field' ),
				self::tab_page( 'appearance' ),
				'living_handbook_appearance_section',
				array(
					'label_for'   => Appearance::OPTION_COLORS . '_' . $key,
					'key'         => $key,
					'description' => $field['description'],
				)
			);
		}

		add_settings_field(
			self::OPTION_CUSTOM_CSS,
			__( 'Custom CSS', 'living-handbook' ),
			array( $this, 'render_css_field' ),
			self::tab_page( 'appearance' ),
			'living_handbook_appearance_section',
			array( 'label_for' => self::OPTION_CUSTOM_CSS )
		);

		add_settings_section( 'living_handbook_taxonomies_section', '', '__return_null', self::tab_page( 'taxonomies' ) );
		add_settings_field(
			Taxonomies::OPTION_ENABLED,
			__( 'What pages are classified by', 'living-handbook' ),
			array( $this, 'render_taxonomies_field' ),
			self::tab_page( 'taxonomies' ),
			'living_handbook_taxonomies_section'
		);

		add_settings_section( 'living_handbook_training_section', '', '__return_null', self::tab_page( 'training' ) );
		add_settings_field(
			Training::OPTION_ENABLED,
			__( 'Learning paths', 'living-handbook' ),
			array( $this, 'render_training_field' ),
			self::tab_page( 'training' ),
			'living_handbook_training_section'
		);

		add_settings_section( 'living_handbook_feedback_section', '', '__return_null', self::tab_page( 'feedback' ) );
		add_settings_field(
			self::OPTION_PUBLIC_FEEDBACK,
			__( 'Public feedback', 'living-handbook' ),
			array( $this, 'render_public_feedback_field' ),
			self::tab_page( 'feedback' ),
			'living_handbook_feedback_section'
		);
		add_settings_field(
			SearchLog::OPTION_ENABLED,
			__( 'Failed searches', 'living-handbook' ),
			array( $this, 'render_search_log_field' ),
			self::tab_page( 'feedback' ),
			'living_handbook_feedback_section'
		);

		add_settings_section( 'living_handbook_access_section', '', '__return_null', self::tab_page( 'access' ) );
		add_settings_field(
			self::OPTION_DENIED_PAGE,
			__( 'No-access page', 'living-handbook' ),
			array( $this, 'render_denied_page_field' ),
			self::tab_page( 'access' ),
			'living_handbook_access_section',
			array( 'label_for' => self::OPTION_DENIED_PAGE )
		);
		add_settings_field(
			Sitemap::OPTION_ENABLED,
			__( 'Search engines', 'living-handbook' ),
			array( $this, 'render_sitemap_field' ),
			self::tab_page( 'access' ),
			'living_handbook_access_section'
		);
		add_settings_field(
			'living_handbook_protected_files',
			__( 'Protected files', 'living-handbook' ),
			array( ProtectionAdmin::class, 'render_field' ),
			self::tab_page( 'access' ),
			'living_handbook_access_section'
		);

		add_settings_section( 'living_handbook_uninstall_section', '', '__return_null', self::tab_page( 'uninstall' ) );
		add_settings_field(
			GitSync::OPTION_UNINSTALL,
			__( 'When the plugin is deleted', 'living-handbook' ),
			array( $this, 'render_uninstall_field' ),
			self::tab_page( 'uninstall' ),
			'living_handbook_uninstall_section'
		);
	}

	/**
	 * Keeps the no-access page a published page of this site, or 0 for the
	 * built-in message.
	 *
	 * A handbook page or a learning path is refused. Their access is decided per
	 * handbook, so the page meant to explain a refusal could itself be refused,
	 * and a visitor sent to it would be sent to it again, in a redirect loop. The
	 * selector offers ordinary pages only, but the option takes any id from a
	 * crafted form or from update_option(), which runs through this as well.
	 * AccessController::deny() checks again at the moment of the redirect, for
	 * a value stored before this check existed.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public function sanitize_denied_page( $value ): int {
		$page_id = absint( $value );
		if ( 0 === $page_id ) {
			return 0;
		}
		if ( self::is_usable_denied_page( $page_id ) ) {
			return $page_id;
		}

		// Up to 0.75.1 the fallback to the built-in message was silent and left
		// whoever saved the form wondering why their choice did not stick. The
		// settings API shows this above the form after the save.
		add_settings_error(
			self::OPTION_DENIED_PAGE,
			'living_handbook_denied_page',
			__( 'The page for visitors without access was not saved. It has to be a published ordinary page, not a handbook page or a learning path, so the built-in message is used instead.', 'living-handbook' )
		);
		return 0;
	}

	/**
	 * Whether a post can serve as the page for visitors without access: a
	 * published post that is not one of the guarded types.
	 *
	 * @param int $page_id Post id.
	 * @return bool
	 */
	private static function is_usable_denied_page( int $page_id ): bool {
		if ( in_array( get_post_type( $page_id ), AccessController::guarded_post_types(), true ) ) {
			return false;
		}
		return 'publish' === get_post_status( $page_id );
	}

	/**
	 * Renders the no-access page selector.
	 *
	 * @return void
	 */
	public function render_denied_page_field(): void {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The sniff treats wp_dropdown_pages() as a printing function and flags its arguments. With echo => false it returns the markup instead, and it is escaped with wp_kses() below.
		$dropdown = wp_dropdown_pages(
			array(
				'name'              => self::OPTION_DENIED_PAGE,
				'id'                => self::OPTION_DENIED_PAGE,
				'selected'          => (int) get_option( self::OPTION_DENIED_PAGE, 0 ),
				'show_option_none'  => __( 'Use the built-in message', 'living-handbook' ),
				'option_none_value' => '0',
				'echo'              => false,
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo wp_kses(
			(string) $dropdown,
			array(
				'select' => array(
					'name'  => array(),
					'id'    => array(),
					'class' => array(),
				),
				'option' => array(
					'value'    => array(),
					'selected' => array(),
					'class'    => array(),
				),
			)
		);
		echo '<p class="description">'
			. esc_html__( 'Where a signed-in visitor lands when they open a handbook they may not read. Leave this on the built-in message unless you want to explain in your own words who grants access.', 'living-handbook' )
			. '</p>';

		// A page that was fine when it was chosen can stop being usable later:
		// unpublished, or moved into a handbook. The dropdown then shows the
		// built-in message as selected, and the stored choice is skipped at the
		// moment of the redirect. Say so here, where it can be fixed.
		$stored = (int) get_option( self::OPTION_DENIED_PAGE, 0 );
		if ( $stored > 0 && ! self::is_usable_denied_page( $stored ) ) {
			echo '<p class="description living-handbook-warning">'
				. esc_html__( 'The page chosen earlier is no longer a published ordinary page, so visitors see the built-in message. Choose another page and save.', 'living-handbook' )
				. '</p>';
		}
	}

	/**
	 * Validates the sync frequency against the known choices.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_schedule( $value ): string {
		$value   = is_string( $value ) ? $value : '';
		$choices = array_keys( SyncSchedule::schedule_choices() );
		return in_array( $value, $choices, true ) ? $value : 'weekly';
	}

	/**
	 * Normalises the uninstall checkbox to 0 or 1. An unchecked box is submitted
	 * as null, which becomes 0.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public function sanitize_uninstall( $value ): int {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Normalises the public-feedback checkbox to 0 or 1.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public function sanitize_public_feedback( $value ): int {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Sanitizes the custom CSS.
	 *
	 * Every "<" is removed, because CSS never needs one: the value cannot close
	 * the style tag it is printed in or start a script. @import and url()
	 * references to other hosts are dropped, so the readers of a handbook are
	 * not announced to a third party; local references stay.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_css( $value ): string {
		$value = is_string( $value ) ? $value : '';

		$value = str_replace( '<', '', $value );

		// @import pulls a whole stylesheet from wherever it points, and every
		// visitor of every handbook page then contacts that host. Same for
		// url(https://...): a background image is a request with a referrer. Only
		// an administrator can write in this field, so this is not a hole someone
		// else can use, but a handbook is exactly the kind of page whose readers
		// should not be announced to a third party, and a pasted snippet is how
		// that happens by accident. Local references (relative paths, data: and
		// the site's own host) are left alone.
		$value = (string) preg_replace( '/@import\b[^;]*;?/i', '', $value );
		$value = (string) preg_replace_callback(
			'/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i',
			static function ( array $matches ): string {
				$target = trim( $matches[2] );
				if ( '' === $target ) {
					return '';
				}
				if ( 0 === stripos( $target, 'data:' ) ) {
					return $matches[0];
				}
				$host = wp_parse_url( $target, PHP_URL_HOST );
				if ( ! is_string( $host ) || '' === $host ) {
					return $matches[0];
				}
				$own = wp_parse_url( home_url(), PHP_URL_HOST );

				return is_string( $own ) && strtolower( $host ) === strtolower( $own ) ? $matches[0] : '';
			},
			$value
		);

		return trim( $value );
	}

	/**
	 * Prints what the appearance fields are for, before the fields.
	 *
	 * @return void
	 */
	public function render_appearance_intro(): void {
		echo '<p class="description" style="max-width:46em">'
			. esc_html__( 'Leave the colour fields empty and the handbook follows your theme, which is what it is built to do. Fill one in only where the theme gets it wrong. The swatches under each picker are your theme\'s own palette.', 'living-handbook' )
			. '</p>';
	}

	/**
	 * Renders the text size field.
	 *
	 * A number in percent rather than a slider: it works without JavaScript, it
	 * says what it does, and the same value can be typed again on the next site.
	 *
	 * @return void
	 */
	public function render_base_size_field(): void {
		printf(
			'<input type="number" id="%1$s" name="%1$s" value="%2$d" min="%3$d" max="%4$d" step="5" class="small-text"> %5$s',
			esc_attr( Appearance::OPTION_BASE_SIZE ),
			(int) Appearance::base_size(),
			(int) Appearance::SIZE_MIN,
			(int) Appearance::SIZE_MAX,
			esc_html__( 'percent', 'living-handbook' )
		);
		echo '<p class="description">'
			. esc_html__( 'The size of the handbook\'s own text: navigation, table of contents, badges, cards and the page details. It does not touch the text of a page itself, which belongs to your theme. 100 percent is 16 pixels, the size the plugin was designed at. Raise it if your theme sets larger text than that and the handbook looks small beside it.', 'living-handbook' )
			. '</p>';
	}

	/**
	 * Renders one colour field.
	 *
	 * @param array<string, mixed> $args Field arguments, carrying the colour key.
	 * @return void
	 */
	public function render_color_field( array $args ): void {
		$key = isset( $args['key'] ) && is_string( $args['key'] ) ? $args['key'] : '';
		if ( '' === $key ) {
			return;
		}

		$colors = Appearance::colors();
		$value  = isset( $colors[ $key ] ) ? $colors[ $key ] : '';

		printf(
			'<input type="text" id="%1$s" name="%2$s[%3$s]" value="%4$s" class="living-handbook-color regular-text" placeholder="%5$s" data-default-color="">',
			esc_attr( Appearance::OPTION_COLORS . '_' . $key ),
			esc_attr( Appearance::OPTION_COLORS ),
			esc_attr( $key ),
			esc_attr( $value ),
			esc_attr__( 'Empty: the theme decides', 'living-handbook' )
		);

		if ( isset( $args['description'] ) && is_string( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Renders the custom CSS field.
	 *
	 * @return void
	 */
	public function render_css_field(): void {
		$css = (string) get_option( self::OPTION_CUSTOM_CSS, '' );
		printf(
			'<textarea id="%1$s" name="%1$s" rows="10" class="large-text code" spellcheck="false">%2$s</textarea>',
			esc_attr( self::OPTION_CUSTOM_CSS ),
			esc_textarea( $css )
		);
		echo '<p class="description">' . esc_html__( 'CSS added on the handbook pages only, stored with the plugin. See the Help tab (top right) for examples.', 'living-handbook' ) . '</p>';
	}

	/**
	 * Renders the four classification switches.
	 *
	 * @return void
	 */
	public function render_taxonomies_field(): void {
		$enabled = Taxonomies::enabled();

		// What each one is for, in one sentence with real examples. Somebody about
		// to switch one off needs to know what they are switching off, and "page
		// type" alone does not say that.
		$purpose = array(
			Taxonomies::PAGE_TYPE => __( 'What kind of page this is, which tells a reader how to read it: guide, process description, background, FAQ, area overview. One per page.', 'living-handbook' ),
			Taxonomies::TOPIC     => __( 'What the page is about, in your own words: onboarding, invoicing, security. This is the one you fill yourself, and the one people filter by most.', 'living-handbook' ),
			Taxonomies::ROLE      => __( 'Which role keeps the page current: handbook editors, GitHub specialist. A function, not a person, so it survives someone leaving.', 'living-handbook' ),
			Taxonomies::AUDIENCE  => __( 'Who the page is written for: all members, content creators, coordination, tech. It says who should read it, not who may: that is the handbook\'s access rule.', 'living-handbook' ),
		);

		echo '<fieldset>';
		foreach ( Taxonomies::all() as $taxonomy => $label ) {
			$count = wp_count_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);
			$count = is_wp_error( $count ) ? 0 : (int) $count;

			printf(
				'<p style="margin:0 0 0.75rem;"><label><input type="checkbox" name="%1$s[%2$s]" value="1"%3$s> <strong>%4$s</strong> <span class="description">%5$s</span></label><br><span class="description" style="display:block;box-sizing:border-box;max-width:100%%;padding-inline-start:1.7rem;">%6$s</span></p>',
				esc_attr( Taxonomies::OPTION_ENABLED ),
				esc_attr( $taxonomy ),
				checked( in_array( $taxonomy, $enabled, true ), true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a safe attribute string.
				esc_html( $label ),
				esc_html(
					sprintf(
						/* translators: %d: number of terms in this group. */
						_n( '(%d term)', '(%d terms)', $count, 'living-handbook' ),
						$count
					)
				),
				esc_html( $purpose[ $taxonomy ] ?? '' )
			);
		}
		echo '</fieldset>';

		echo '<p class="description">' . esc_html__( 'All four are on by default. Switching one off hides it: the column and the filter in the page list, the facet on a handbook\'s entry page, the badge on a page and on a card, and the field in the editor sidebar. An import stops reading its line as well.', 'living-handbook' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Nothing is deleted. The terms stay, the pages keep them, and switching one back on brings every assignment back exactly as it was. A bundle export carries all four either way, so moving a handbook to another site never loses what this site happens to hide.', 'living-handbook' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'The handbook itself is not in this list and cannot be switched off: access hangs on it, and a page that belongs to no handbook is invisible on the front end.', 'living-handbook' ) . '</p>';
	}

	/**
	 * Renders the learning paths switch.
	 *
	 * @return void
	 */
	public function render_training_field(): void {
		$on = Training::is_enabled();

		echo '<label><input type="checkbox" name="' . esc_attr( Training::OPTION_ENABLED ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'Use learning paths in this handbook installation', 'living-handbook' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a safe attribute string; the surrounding text is escaped.
		echo '<p class="description">' . esc_html__( 'Off by default. A learning path is an ordered selection of pages that already exist in a handbook, for onboarding or for a piece of required reading. The pages stay where they are: a path only says which of them to read in which order.', 'living-handbook' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'This first stage keeps no progress on the server. How far somebody has read is remembered in their browser and nowhere else, so nothing personal is stored, and the record is gone when they clear their browser data or change device. It is a guided path, not a record of attendance.', 'living-handbook' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Switching it off hides the learning paths and their menu entry. Nothing is deleted: the paths, their texts and their lesson lists stay, and switching it back on brings them back unchanged.', 'living-handbook' ) . '</p>';
	}

	/**
	 * Renders the public-feedback field.
	 *
	 * @return void
	 */
	public function render_public_feedback_field(): void {
		$on = self::public_feedback_enabled();
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPTION_PUBLIC_FEEDBACK ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'Show "Was this helpful?" to logged-out visitors on public pages', 'living-handbook' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a safe attribute string; the surrounding text is escaped.
		echo '<p class="description">' . esc_html__( 'Off by default. When on, anyone can vote on a public page. To keep it privacy-friendly, votes are not tied to a person: no cookie, no IP and nothing else personal is stored, so the same visitor can vote again after reloading. On internal pages only logged-in users vote, one vote each, regardless of this setting.', 'living-handbook' ) . '</p>';
	}

	/**
	 * Renders the switch for public handbooks in the XML sitemap.
	 *
	 * @since 0.83.0
	 *
	 * @return void
	 */
	public function render_sitemap_field(): void {
		$on = Sitemap::enabled();
		echo '<label><input type="checkbox" name="' . esc_attr( Sitemap::OPTION_ENABLED ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'List public handbooks in the XML sitemap', 'living-handbook' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a safe attribute string; the surrounding text is escaped.
		echo '<p class="description">' . esc_html__( 'Off by default. When on, wp-sitemap.xml lists the pages, learning paths and entry pages of handbooks whose access is set to "Public", so search engines find them. Handbooks for members or for selected people stay out. An SEO plugin with its own sitemap follows its own settings.', 'living-handbook' ) . '</p>';
	}

	/**
	 * Renders the switch for counting failed searches.
	 *
	 * A cleared checkbox sends nothing; options.php then stores what the
	 * sanitizer makes of a missing value, which is 0.
	 *
	 * @return void
	 */
	public function render_search_log_field(): void {
		$on   = SearchLog::enabled();
		$name = SearchLog::OPTION_ENABLED;
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'Count searches that find nothing', 'living-handbook' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a safe attribute string; the surrounding text is escaped.
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %d: number of days failed searches are kept. */
				__( 'On by default. Counts each search term that found no page, per handbook and calendar week, so editors see what readers look for and do not find. No user account, IP address, time of day or cookie is stored. Searches with filters selected are not counted. Counts are deleted after %d days, and when the plugin is deleted.', 'living-handbook' ),
				SearchLog::retention_days()
			)
		) . '</p>';
	}

	/**
	 * Re-applies the cron schedule after the frequency option changes.
	 *
	 * @return void
	 */
	public function reschedule(): void {
		SyncSchedule::reschedule();
	}

	/**
	 * Renders the sync frequency field.
	 *
	 * @return void
	 */
	public function render_schedule_field(): void {
		$current = (string) get_option( SyncSchedule::OPTION_SCHEDULE, 'weekly' );
		echo '<select id="' . esc_attr( SyncSchedule::OPTION_SCHEDULE ) . '" name="' . esc_attr( SyncSchedule::OPTION_SCHEDULE ) . '">';
		foreach ( SyncSchedule::schedule_choices() as $key => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $key ),
				selected( $key, $current, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- selected() returns a safe attribute string.
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'How often WordPress pulls GitHub pages in the background, in batches. GitHub pages are always synced when saved and via Sync now, regardless of this setting. The background sync runs on WordPress cron, which fires on site visits.', 'living-handbook' ) . '</p>';

		$next = SyncSchedule::next_scheduled();
		if ( $next > 0 ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: date and time of the next background sync, in the site's formats. */
					__( 'Next scheduled sync: %s', 'living-handbook' ),
					(string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next )
				)
			) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'No background sync scheduled.', 'living-handbook' ) . '</p>';
		}
	}

	/**
	 * Renders the uninstall behaviour field.
	 *
	 * @return void
	 */
	public function render_uninstall_field(): void {
		$remove = (bool) get_option( GitSync::OPTION_UNINSTALL, false );
		echo '<label><input type="checkbox" name="' . esc_attr( GitSync::OPTION_UNINSTALL ) . '" value="1" ' . checked( $remove, true, false ) . '> ' . esc_html__( 'Also delete all handbook pages, handbooks and their data', 'living-handbook' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a safe attribute string; the surrounding text is escaped.
		echo '<p class="description">' . esc_html__( 'Off by default: your content is kept when the plugin is deleted, only the plugin settings and caches are removed. Turn this on to remove everything the plugin created.', 'living-handbook' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'This also removes templates you edited in the Site Editor.', 'living-handbook' ) . '</p>';
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$current = self::current_tab();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings', 'living-handbook' ); ?></h1>
			<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( 'Settings sections', 'living-handbook' ); ?>">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::tab_url( $slug ) ); ?>" class="nav-tab<?php echo $slug === $current ? ' nav-tab-active' : ''; ?>"<?php echo $slug === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php
				// The group is this tab's own. One group across the tabs would
				// empty every option that is not on screen, because options.php
				// writes null for the ones the form did not send.
				settings_fields( self::group( $current ) );
				do_settings_sections( self::tab_page( $current ) );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Returns the address of one tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function tab_url( string $tab ): string {
		return add_query_arg(
			array(
				'post_type' => Handbook::POST_TYPE,
				'page'      => self::PAGE_SLUG,
				'tab'       => $tab,
			),
			admin_url( 'edit.php' )
		);
	}
}
