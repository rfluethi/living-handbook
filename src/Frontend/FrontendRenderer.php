<?php
/**
 * Frontend assets for handbook views, plus a navigation fallback shortcode and
 * an optional injection of the handbook list into a core Navigation block.
 *
 * The feedback prompt and metadata footer are rendered by the PageMeta block
 * placed in the single template.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Frontend;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Training\Training;
use LivingHandbook\Setup\Onboarding;
use LivingHandbook\Setup\Settings;
use LivingHandbook\Training\Progress;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the front-end stylesheet and script with their data and inline CSS,
 * enqueues them on handbook views, adds the body class, injects the handbook
 * list into a marked core Navigation block, and offers the navigation shortcode.
 */
final class FrontendRenderer {

	/**
	 * Marker class a site puts on a core Navigation block, a navigation submenu,
	 * or a single navigation link, to have the handbook list injected.
	 *
	 * On a navigation link or submenu the item becomes (or stays) a submenu whose
	 * children are the accessible handbooks, keeping its own label (any text). On
	 * the whole navigation block a "Handbooks" submenu is added as the first item.
	 */
	private const NAV_MARKER_CLASS = 'has-handbook-menu';

	/**
	 * Registers the hooks.
	 *
	 * The block editor needs no hook of its own for the stylesheet: every block
	 * names it as its style in block.json, and in the admin core enqueues the
	 * style handles of every registered block (BlockAssetsTest).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_head', array( $this, 'mark_scripting' ), 1 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_filter( 'render_block', array( $this, 'inject_handbook_menu' ), 10, 2 );
		add_shortcode( 'living_handbook_nav', array( $this, 'nav_shortcode' ) );
	}

	/**
	 * Registers the front-end stylesheet and script, once, with their data.
	 *
	 * Registering is not enqueueing: nothing is loaded here. The handles exist so
	 * that both ways of asking for them lead to the same file. Every block names
	 * them in its block.json, which is what makes WordPress load them exactly
	 * where a block is rendered, template parts included, and enqueue() below
	 * adds them on handbook views, where the templates need them without a block
	 * being involved.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style( 'living-handbook', LIVING_HANDBOOK_URL . 'assets/frontend.css', array(), LIVING_HANDBOOK_VERSION );
		// Deferred, not only in the footer. The script waits for DOMContentLoaded
		// anyway, which a deferred script still sees, so nothing it does changes;
		// what changes is that the browser no longer stops parsing to run it when
		// a theme or a block pulls the handle into the head. Its data comes from
		// wp_localize_script(), which core prints as a separate inline script
		// before the tag; only an inline script added "after" would make core
		// fall back to a blocking load, and this handle has none
		// (BlockAssetsTest::test_the_front_end_script_is_deferred()).
		wp_register_script(
			'living-handbook',
			LIVING_HANDBOOK_URL . 'assets/frontend.js',
			array(),
			LIVING_HANDBOOK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// What a site sets in Settings, then what it wrote by hand, both attached
		// to the handle rather than to one place that enqueues it: a block can
		// pull the stylesheet in from a template part, a header or a footer, and
		// there the handbook would otherwise be styled by the defaults while the
		// same block on a handbook page is not. The order matters and is the
		// order of intent: the settings win over the plugin's defaults, and CSS
		// written by hand wins over the settings, because it names the --lh-
		// variables directly and is printed last.
		$appearance = Appearance::css();
		if ( '' !== $appearance ) {
			wp_add_inline_style( 'living-handbook', $appearance );
		}

		// On paper the address is printed behind a link (frontend.css, print
		// rules), because paper cannot follow one. That is for links that lead
		// elsewhere. A link to another page of this site is navigation, and its
		// address would fill the line without telling the reader anything. The
		// style sheet cannot know the address of the site, so this one rule
		// comes from here. Before the Custom CSS, which may overrule it.
		wp_add_inline_style(
			'living-handbook',
			'@media print{.living-handbook-page a[href^="' . esc_url( home_url( '/' ) ) . '"]::after{content:none !important;}}'
		);

		// The Custom CSS field keeps the customisation with the plugin, so it is
		// removed on uninstall, unlike CSS kept in the theme.
		$custom_css = trim( (string) get_option( Settings::OPTION_CUSTOM_CSS, '' ) );
		if ( '' !== $custom_css ) {
			wp_add_inline_style( 'living-handbook', $custom_css );
		}

		// The data belongs to the handle, not to one place that enqueues it. A
		// block can pull the script in from a template part on a page this class
		// never looks at, and the script is useless without its endpoints and
		// labels.
		wp_localize_script(
			'living-handbook',
			'livingHandbook',
			array(
				'rest'            => esc_url_raw( rest_url( Filters::REST_NAMESPACE . '/feedback' ) ),
				'review'          => esc_url_raw( rest_url( Filters::REST_NAMESPACE . ReviewConfirm::REST_ROUTE ) ),
				'filter'          => esc_url_raw( rest_url( Filters::REST_NAMESPACE . Filters::REST_ROUTE ) ),
				'search'          => esc_url_raw( rest_url( Filters::REST_NAMESPACE . Filters::REST_ROUTE_SEARCH ) ),
				// Only for a signed-in reader. Core checks a nonce that is sent even
				// for a guest, and a page cache serves the guest's nonce long after it
				// expired. Up to 0.75.0, search, filters and feedback on a cached
				// public handbook answered 403 after a day. A guest needs no nonce,
				// the endpoints decide on their own what a guest may see.
				'nonce'           => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'thanks'          => __( 'Thanks for your feedback.', 'living-handbook' ),
				'feedbackError'   => __( 'Your feedback could not be sent. Please try again.', 'living-handbook' ),
				'reviewError'     => __( 'The review could not be recorded. Please try again.', 'living-handbook' ),
				'filterError'     => __( 'The list could not be updated. Please reload the page.', 'living-handbook' ),
				'searchEmpty'     => __( 'No matches.', 'living-handbook' ),
				'searchError'     => __( 'The search failed. Please reload the page.', 'living-handbook' ),
				'lightboxClose'   => __( 'Close', 'living-handbook' ),
				'lightboxOpen'    => __( 'Enlarge', 'living-handbook' ),
				'lightboxDiagram' => __( 'Enlarged diagram', 'living-handbook' ),
				// The two sentences with a number in them come with the markup and
				// the REST answer instead, where _n() can pick the plural form: the
				// search count in Filters::rest_search(), the path progress in
				// PathView::render_lessons().
				'pathContinue'    => __( 'Continue', 'living-handbook' ),
				// Where a signed-in reader's progress is kept (Training\Progress);
				// a guest's stays in the browser.
				'progress'        => is_user_logged_in() ? esc_url_raw( rest_url( Filters::REST_NAMESPACE . Progress::REST_ROUTE ) ) : '',
			)
		);

		// The editor bundle is named by every block's editorScript, so WordPress
		// loads it for the block types rather than on every editor screen.
		wp_register_script(
			'living-handbook-blocks',
			LIVING_HANDBOOK_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n', 'wp-block-editor', 'wp-components' ),
			LIVING_HANDBOOK_VERSION,
			true
		);
		wp_set_script_translations( 'living-handbook-blocks', 'living-handbook', LIVING_HANDBOOK_DIR . 'languages' );
	}

	/**
	 * Enqueues the stylesheet and script on every handbook view.
	 *
	 * The blocks bring the same two handles along themselves, through their
	 * block.json, wherever they are rendered. This covers what is not a block:
	 * the handbook templates of a single page, a learning path and a handbook
	 * entry page (term archive).
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! self::is_handbook_view() ) {
			return;
		}

		wp_enqueue_style( 'living-handbook' );
		wp_enqueue_script( 'living-handbook' );
	}

	/**
	 * Marks the document as scripted before the page is painted.
	 *
	 * The accordion navigation collapses closed branches only once it knows the
	 * script will run, because without the script a closed branch could never be
	 * opened again. The script itself loads deferred at the end of the page, so
	 * a browser painted the whole tree open first and folded it a moment later:
	 * on a handbook of a few hundred pages a jump of the entire layout on every
	 * page view. One line in the head sets the marker before anything is drawn;
	 * the script still marks the navigation itself, for a page where this did
	 * not run (a strict content security policy, a theme without wp_head()).
	 *
	 * In a block theme the template is rendered before the head is printed, so
	 * a block placed anywhere on the page has already asked for the script.
	 *
	 * @return void
	 */
	public function mark_scripting(): void {
		if ( ! self::is_handbook_view() && ! wp_script_is( 'living-handbook', 'enqueued' ) ) {
			return;
		}
		wp_print_inline_script_tag( "document.documentElement.classList.add('living-handbook-js');" );
	}

	/**
	 * Adds a scope class to the body on handbook views, so a site can style the
	 * blocks used inside a handbook without affecting the rest of the site.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function body_class( array $classes ): array {
		if ( is_singular( Handbook::POST_TYPE ) || is_tax( Handbooks::TAXONOMY ) ) {
			$classes[] = 'living-handbook-page';
		}
		// A class of its own for the page of a learning path, so the rules written
		// for handbook pages do not start applying to it. The print rules use it.
		if ( is_singular( Training::POST_TYPE ) ) {
			$classes[] = 'living-handbook-learning-path';
		}
		return $classes;
	}

	/**
	 * Injects the accessible handbooks into a core Navigation block, a navigation
	 * submenu, or a navigation link that carries the marker class, so the
	 * handbooks appear inside the theme's own navigation and its mobile overlay.
	 *
	 * This mirrors the core navigation markup, so it depends on that block's
	 * structure and may need adjusting across WordPress versions.
	 *
	 * @param string               $block_content Rendered block HTML.
	 * @param array<string, mixed> $block         Parsed block.
	 * @return string
	 */
	public function inject_handbook_menu( string $block_content, array $block ): string {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( 'core/navigation' !== $name && 'core/navigation-submenu' !== $name && 'core/navigation-link' !== $name ) {
			return $block_content;
		}
		if ( ! self::has_marker_class( $block ) ) {
			return $block_content;
		}

		$items = self::handbook_items_html();
		if ( '' === $items ) {
			return $block_content;
		}

		if ( 'core/navigation-submenu' === $name ) {
			return self::inject_into_submenu( $block_content, $items );
		}
		if ( 'core/navigation-link' === $name ) {
			return self::convert_link_to_submenu( $block_content, $items );
		}
		return self::inject_top_level_submenu( $block_content, $items );
	}

	/**
	 * Whether a block carries the marker class.
	 *
	 * The class list is compared entry by entry, not searched as a substring, so
	 * a class like `has-handbook-menu-alt` on some unrelated block is not
	 * mistaken for the marker.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return bool
	 */
	private static function has_marker_class( array $block ): bool {
		$class_name = isset( $block['attrs']['className'] ) ? (string) $block['attrs']['className'] : '';
		if ( '' === trim( $class_name ) ) {
			return false;
		}
		$classes = preg_split( '/\s+/', trim( $class_name ) );

		return is_array( $classes ) && in_array( self::NAV_MARKER_CLASS, $classes, true );
	}

	/**
	 * Add the handbook links to a marked navigation submenu, keeping its label.
	 *
	 * Ensures the item has the `has-child` class and a toggle button, because a
	 * submenu left empty in the editor renders without them and the theme then
	 * never reveals the container.
	 *
	 * @param string $content Submenu block HTML.
	 * @param string $items   Handbook list-item HTML.
	 * @return string
	 */
	private static function inject_into_submenu( string $content, string $items ): string {
		$content = self::ensure_has_child( $content );

		if ( false !== strpos( $content, 'wp-block-navigation__submenu-container' ) ) {
			if ( false === strpos( $content, 'wp-block-navigation__submenu-icon' ) ) {
				$content = (string) preg_replace(
					'/(<\/a>)(\s*<ul[^>]*wp-block-navigation__submenu-container)/',
					'$1' . self::submenu_toggle() . '$2',
					$content,
					1
				);
			}
			$pattern = '/(<ul[^>]*wp-block-navigation__submenu-container[^>]*>)/';
			return (string) preg_replace( $pattern, '$1' . self::literal( $items ), $content, 1 );
		}

		// No container at all: add the toggle and container before the item close.
		$container = self::submenu_toggle() . '<ul class="wp-block-navigation__submenu-container wp-block-navigation-submenu">' . $items . '</ul>';
		return (string) preg_replace( '/<\/li>\s*$/', self::literal( $container . '</li>' ), $content, 1 );
	}

	/**
	 * Turn a marked navigation link into a submenu whose children are the
	 * accessible handbooks, keeping the link's own label.
	 *
	 * @param string $content Navigation-link block HTML.
	 * @param string $items   Handbook list-item HTML.
	 * @return string
	 */
	private static function convert_link_to_submenu( string $content, string $items ): string {
		$processor = new WP_HTML_Tag_Processor( $content );
		if ( $processor->next_tag(
			array(
				'tag_name'   => 'li',
				'class_name' => 'wp-block-navigation-item',
			)
		) ) {
			$processor->add_class( 'wp-block-navigation-submenu' );
			$processor->add_class( 'has-child' );
		}
		$content = $processor->get_updated_html();

		// The container is new markup; the HTML API cannot insert child nodes, so
		// it is appended as a string before the item's closing tag.
		$container = self::submenu_toggle() . '<ul class="wp-block-navigation__submenu-container wp-block-navigation-submenu">' . $items . '</ul>';
		return (string) preg_replace( '/<\/li>\s*$/', self::literal( $container . '</li>' ), $content, 1 );
	}

	/**
	 * Add the `has-child` class to the first navigation item if it is missing.
	 *
	 * @param string $content Navigation item HTML.
	 * @return string
	 */
	private static function ensure_has_child( string $content ): string {
		$processor = new WP_HTML_Tag_Processor( $content );
		if ( $processor->next_tag(
			array(
				'tag_name'   => 'li',
				'class_name' => 'wp-block-navigation-item',
			)
		) ) {
			// add_class is idempotent, so it is safe if the class is already there.
			$processor->add_class( 'has-child' );
		}
		return $processor->get_updated_html();
	}

	/**
	 * Add a "Handbooks" submenu as the first item of a marked navigation block.
	 * The label can be changed with the living_handbook_nav_label filter.
	 *
	 * Needs a destination for the parent item. The post type archive is switched
	 * off, so the overview page created on activation is used. Without a usable
	 * overview page nothing is injected: a parent item pointing at "#" would be
	 * worse than no menu entry. Marking a navigation link or a submenu instead
	 * has no such problem, because those keep their own destination.
	 *
	 * @param string $content Navigation block HTML.
	 * @param string $items   Handbook list-item HTML.
	 * @return string
	 */
	private static function inject_top_level_submenu( string $content, string $items ): string {
		$href = self::overview_url();
		if ( '' === $href ) {
			return $content;
		}

		/**
		 * Filters the label of the injected top-level handbook submenu.
		 *
		 * @since 0.12.0
		 *
		 * @param string $label Menu label.
		 */
		$label = (string) apply_filters( 'living_handbook_nav_label', __( 'Handbooks', 'living-handbook' ) );

		$submenu = '<li class="wp-block-navigation-item wp-block-navigation-submenu has-child">'
			. '<a class="wp-block-navigation-item__content" href="' . esc_url( $href ) . '"><span class="wp-block-navigation-item__label">' . esc_html( $label ) . '</span></a>'
			. self::submenu_toggle()
			. '<ul class="wp-block-navigation__submenu-container wp-block-navigation-submenu">' . $items . '</ul>'
			. '</li>';

		$pattern = '/(<ul[^>]*wp-block-navigation__container[^>]*>)/';
		if ( 1 === preg_match( $pattern, $content ) ) {
			return (string) preg_replace( $pattern, '$1' . self::literal( $submenu ), $content, 1 );
		}
		return $content;
	}

	/**
	 * Make markup safe to use as the replacement of preg_replace().
	 *
	 * The handbook links carry the handbook names, and preg_replace() reads a
	 * dollar sign or a backslash followed by a digit in the replacement as a
	 * back reference. A handbook called "Budget $10" came out as "Budget " in
	 * the menu, "$1" in a name repeated the menu's opening tag, and "\\" lost a
	 * backslash. Escaping both turns the markup back into plain text for the
	 * engine, and the '$1' the callers prepend stays a real reference.
	 *
	 * @param string $markup Markup to insert literally.
	 * @return string
	 */
	private static function literal( string $markup ): string {
		return strtr(
			$markup,
			array(
				'\\' => '\\\\',
				'$'  => '\\$',
			)
		);
	}

	/**
	 * The permalink of the overview page created on activation, or an empty
	 * string when there is none to point at.
	 *
	 * @return string
	 */
	private static function overview_url(): string {
		$page_id = (int) get_option( Onboarding::OPTION_OVERVIEW_PAGE, 0 );
		if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		$link = get_permalink( $page_id );

		return is_string( $link ) ? $link : '';
	}

	/**
	 * The submenu open/close toggle button, mirroring the core navigation markup.
	 *
	 * @return string
	 */
	private static function submenu_toggle(): string {
		return '<button class="wp-block-navigation__submenu-icon wp-block-navigation-submenu__toggle" aria-label="' . esc_attr__( 'Handbooks', 'living-handbook' ) . '" aria-expanded="false">'
			. '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M1.5 4L6 8l4.5-4" stroke="currentColor" stroke-width="1.5"></path></svg>'
			. '</button>';
	}

	/**
	 * The handbook links (as navigation list items) the current user may read.
	 *
	 * @return string
	 */
	private static function handbook_items_html(): string {
		$items = '';
		foreach ( AccessController::readable_terms( get_current_user_id() ) as $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$items .= '<li class="wp-block-navigation-item wp-block-navigation-link">'
				. '<a class="wp-block-navigation-item__content" href="' . esc_url( (string) $link ) . '">'
				. '<span class="wp-block-navigation-item__label">' . esc_html( $term->name ) . '</span></a></li>';
		}
		return $items;
	}

	/**
	 * Whether the current request is a handbook view that needs the assets.
	 *
	 * @return bool
	 */
	private static function is_handbook_view(): bool {
		// No post type archive: it is switched off (has_archive => false), the
		// overview is a page holding the overview block.
		return is_singular( Handbook::POST_TYPE )
			|| is_singular( Training::POST_TYPE )
			|| is_tax( Handbooks::TAXONOMY )
			|| has_block( 'living-handbook/overview' )
			|| has_block( 'living-handbook/entry' )
			|| has_block( 'living-handbook/menu' )
			|| has_block( 'living-handbook/navigation' );
	}

	/**
	 * Renders the current handbook's page tree for the fallback shortcode.
	 *
	 * The primary navigation is the living-handbook/navigation block placed in
	 * the single template. This shortcode covers classic templates that cannot
	 * place the block; it renders the same per-handbook tree.
	 *
	 * @return string
	 */
	public function nav_shortcode(): string {
		if ( ! is_singular( Handbook::POST_TYPE ) ) {
			return '';
		}
		$post_id = get_the_ID();
		return false !== $post_id ? Navigation::render_for_post( (int) $post_id ) : '';
	}
}
