<?php
/**
 * Admin screen of the Markdown import.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin screen for importing Markdown into handbook pages. Pasted drafts
 * and ZIPs become editable block pages; a ZIP that carries a mkdocs.yml is
 * imported along its nav so the folder structure, titles, and order are kept. A
 * GitHub file URL creates one locked, synced page; a GitHub folder (tree) URL
 * creates one per Markdown file. Postprocessor applies the transport metadata and
 * resolves parents and internal links.
 *
 * The page offers each source (paste, ZIP, GitHub) its own button, so a pasted
 * draft is never silently ignored because a URL is still in the field. Pages
 * that fail to import are listed with their reason, not just counted out.
 *
 * The work behind the screen lives in ImportRoutes (the REST routes), ZipReader
 * (the bounded reading of a ZIP) and MediaSideload (images and documents in
 * the media library); up to 0.83.0 it was all in this class.
 */
final class MarkdownImportPage {

	/**
	 * Slug of the import screen, which the bundle import's notice looks for too.
	 */
	public const MENU_SLUG = 'living-handbook-import';

	/**
	 * Registers the import screen and its script. The REST routes are ImportRoutes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the import screen under the handbook menu.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Handbook::POST_TYPE,
			__( 'Markdown import', 'living-handbook' ),
			__( 'Import', 'living-handbook' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'register_help' ) );
		}
	}

	/**
	 * Adds the explanation as a contextual Help tab (top right of the screen),
	 * the standard WordPress place for it, instead of an inline block.
	 *
	 * @return void
	 */
	public function register_help(): void {
		$screen = get_current_screen();
		if ( null === $screen ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'living_handbook_import_help',
				'title'   => __( 'How the import works', 'living-handbook' ),
				'content' => '<p>' . esc_html__( 'Import Markdown into handbook pages. Paste a single draft or upload a ZIP of .md files: these become editable pages. If the ZIP contains a mkdocs.yml, its navigation defines the page structure, titles, and order (the ZIP must also hold the referenced files). Or give a GitHub URL: a file URL becomes one locked page, a folder (tree) URL imports every .md file in the folder as locked pages pulled from the repository. Front matter is dropped, transport metadata and the parent and order are applied, Mermaid diagrams and collapsible details become blocks, images in the ZIP are added to the media library, and internal .md links are pointed at the imported pages.', 'living-handbook' ) . '</p>',
			)
		);
	}

	/**
	 * Returns whether the user may import: the shared permission callback, edit_posts.
	 *
	 * @return bool
	 */
	public static function can_import(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Enqueues the import app on this admin page only, and loads its JavaScript
	 * translations with wp_set_script_translations().
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, self::MENU_SLUG ) ) {
			return;
		}

		wp_register_script(
			'living-handbook-markdown-import',
			LIVING_HANDBOOK_URL . 'assets/js/markdown-import.js',
			array( 'wp-blocks', 'wp-block-library', 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
			LIVING_HANDBOOK_VERSION,
			true
		);
		wp_enqueue_script( 'living-handbook-markdown-import' );
		// Configuration, not translations: printed as data before the script.
		// wp_localize_script() is meant for strings and casts every value to one.
		wp_add_inline_script(
			'living-handbook-markdown-import',
			'var lhImport = ' . wp_json_encode(
				array(
					'convertPath'  => '/living-handbook/v1/convert',
					'zipPath'      => '/living-handbook/v1/import-zip',
					'githubPath'   => '/living-handbook/v1/import-github',
					'createPath'   => '/living-handbook/v1/create',
					'finalizePath' => '/living-handbook/v1/finalize',
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( 'living-handbook-markdown-import', 'living-handbook', LIVING_HANDBOOK_DIR . 'languages' );
	}

	/**
	 * Render the options the three Markdown sources share, inside the panel of one
	 * of them. Each panel carries its own copy with its own ids; the script reads
	 * them from the panel that is open, so a source always shows the options that
	 * belong to it and nothing else.
	 *
	 * @param array<int, mixed> $handbooks  The handbook terms.
	 * @param string            $suffix     Panel suffix, to keep the ids unique.
	 * @param bool              $with_title Whether the page title field applies.
	 * @return void
	 */
	private function render_markdown_options( array $handbooks, string $suffix, bool $with_title ): void {
		$handbook_id = 'lh-import-handbook-' . $suffix;
		$title_id    = 'lh-import-title-' . $suffix;
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $handbook_id ); ?>"><?php esc_html_e( 'Target handbook', 'living-handbook' ); ?></label></th>
				<td>
					<select id="<?php echo esc_attr( $handbook_id ); ?>" class="lh-import-handbook">
						<option value="0"><?php esc_html_e( '— select a handbook —', 'living-handbook' ); ?></option>
						<?php foreach ( $handbooks as $term ) : ?>
							<?php if ( $term instanceof WP_Term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Applied to the imported page(s). A "Handbook" line in the transport block overrides it.', 'living-handbook' ); ?></p>
					<?php if ( empty( $handbooks ) ) : ?>
						<p class="description"><?php esc_html_e( 'No handbooks yet. Create one first under Handbook, Handbooks.', 'living-handbook' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( $with_title ) : ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $title_id ); ?>"><?php esc_html_e( 'Page title (optional)', 'living-handbook' ); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr( $title_id ); ?>" class="regular-text lh-import-title">
						<p class="description"><?php esc_html_e( 'If empty, the first heading of the document is used.', 'living-handbook' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Renders the import page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! MarkdownConverter::available() ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Import', 'living-handbook' ) . '</h1>';
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The Markdown library is missing. Run in the plugin folder: composer require league/commonmark', 'living-handbook' ) . '</p></div></div>';
			return;
		}
		$handbooks = get_terms(
			array(
				'taxonomy'   => Handbooks::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$handbooks = AccessController::usable_handbooks( is_array( $handbooks ) ? $handbooks : array() );
		$bundle    = HandbookImport::can_import();
		$app       = AppHandbook::can_load();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import', 'living-handbook' ); ?></h1>
			<style>
				.living-handbook-import__step{margin:1.5rem 0 .25rem}
				.living-handbook-import__tablist{display:flex;flex-wrap:wrap;gap:.25rem;border-bottom:1px solid #c3c4c7;margin:.5rem 0 0}
				.living-handbook-import__tab{appearance:none;background:transparent;border:1px solid transparent;border-bottom:none;padding:.5rem .9rem;margin-bottom:-1px;cursor:pointer;font-size:13px;line-height:1.6;border-radius:4px 4px 0 0;color:#1d2327}
				.living-handbook-import__tab .dashicons{font-size:16px;width:16px;height:16px;vertical-align:text-bottom;margin-inline-end:.25rem}
				.living-handbook-import__tab[aria-selected="true"]{background:#fff;border-color:#c3c4c7;font-weight:600}
				.living-handbook-import__tab:focus-visible{outline:2px solid #2271b1;outline-offset:-2px}
				.living-handbook-import__panel{max-width:820px;border:1px solid #c3c4c7;border-top:none;padding:1rem;background:#fff}
			</style>
			<p class="description"><?php esc_html_e( 'Pick a source. Everything that source needs sits in its own tab.', 'living-handbook' ); ?></p>
			<div class="living-handbook-import__tabs">
				<div class="living-handbook-import__tablist" role="tablist" aria-label="<?php esc_attr_e( 'Import source', 'living-handbook' ); ?>">
					<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-paste" aria-controls="lh-panel-paste" aria-selected="true"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e( 'Paste text', 'living-handbook' ); ?></button>
					<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-zip" aria-controls="lh-panel-zip" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-media-archive" aria-hidden="true"></span><?php esc_html_e( 'ZIP file', 'living-handbook' ); ?></button>
					<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-github" aria-controls="lh-panel-github" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><?php esc_html_e( 'GitHub', 'living-handbook' ); ?></button>
					<?php if ( $bundle ) : ?>
						<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-bundle" aria-controls="lh-panel-bundle" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-database-import" aria-hidden="true"></span><?php esc_html_e( 'Bundle', 'living-handbook' ); ?></button>
					<?php endif; ?>
					<?php if ( $app ) : ?>
						<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-app" aria-controls="lh-panel-app" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><?php esc_html_e( 'App handbook', 'living-handbook' ); ?></button>
					<?php endif; ?>
				</div>

				<div class="living-handbook-import__panel" id="lh-panel-paste" role="tabpanel" aria-labelledby="lh-tab-paste">
					<label class="screen-reader-text" for="lh-import-md"><?php esc_html_e( 'Paste Markdown', 'living-handbook' ); ?></label>
					<textarea id="lh-import-md" rows="14" class="large-text code" placeholder="<?php esc_attr_e( 'Paste a Markdown draft here', 'living-handbook' ); ?>"></textarea>
					<?php $this->render_markdown_options( $handbooks, 'paste', true ); ?>
					<p><button type="button" class="button button-primary lh-import-run" id="lh-import-run-paste"><?php esc_html_e( 'Import Markdown', 'living-handbook' ); ?></button></p>
				</div>

				<div class="living-handbook-import__panel" id="lh-panel-zip" role="tabpanel" aria-labelledby="lh-tab-zip" hidden>
					<label class="screen-reader-text" for="lh-import-zip"><?php esc_html_e( 'ZIP file', 'living-handbook' ); ?></label>
					<input type="file" id="lh-import-zip" accept=".zip">
					<p class="description"><?php esc_html_e( 'Flat set of .md files, or a repository export with a mkdocs.yml for a structured import.', 'living-handbook' ); ?></p>
					<?php $this->render_markdown_options( $handbooks, 'zip', false ); ?>
					<p><button type="button" class="button button-primary lh-import-run" id="lh-import-run-zip"><?php esc_html_e( 'Import ZIP', 'living-handbook' ); ?></button></p>
				</div>

				<div class="living-handbook-import__panel" id="lh-panel-github" role="tabpanel" aria-labelledby="lh-tab-github" hidden>
					<label class="screen-reader-text" for="lh-import-github"><?php esc_html_e( 'GitHub URL', 'living-handbook' ); ?></label>
					<input type="url" id="lh-import-github" class="large-text code" placeholder="https://github.com/.../file.md or .../tree/main/folder">
					<p class="description"><?php esc_html_e( 'Creates locked pages pulled from a public GitHub repository.', 'living-handbook' ); ?></p>
					<?php $this->render_markdown_options( $handbooks, 'github', true ); ?>
					<p><button type="button" class="button button-primary lh-import-run" id="lh-import-run-github"><?php esc_html_e( 'Import from GitHub', 'living-handbook' ); ?></button></p>
				</div>

				<?php if ( $bundle ) : ?>
					<div class="living-handbook-import__panel" id="lh-panel-bundle" role="tabpanel" aria-labelledby="lh-tab-bundle" hidden>
						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( HandbookImport::ACTION ); ?>">
							<?php wp_nonce_field( HandbookImport::ACTION ); ?>
							<label class="screen-reader-text" for="lh-bundle-file"><?php esc_html_e( 'Bundle file', 'living-handbook' ); ?></label>
							<input type="file" id="lh-bundle-file" name="bundle" accept=".zip">
							<p class="description"><?php esc_html_e( 'A bundle exported from another site running the plugin. Nothing is ever deleted, and a page marked as protected is never overwritten.', 'living-handbook' ); ?></p>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="lh-bundle-handbook"><?php esc_html_e( 'Import into', 'living-handbook' ); ?></label></th>
									<td>
										<select id="lh-bundle-handbook" name="handbook">
											<option value="0"><?php esc_html_e( '— the handbook named in the bundle —', 'living-handbook' ); ?></option>
											<?php foreach ( $handbooks as $term ) : ?>
												<?php if ( $term instanceof WP_Term ) : ?>
													<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
												<?php endif; ?>
											<?php endforeach; ?>
										</select>
										<p class="description"><?php esc_html_e( 'By default the bundle goes into its own handbook, which is created here if it does not exist yet. Pick an existing handbook to put the pages there instead; its access configuration stays as it is.', 'living-handbook' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'If a page already exists', 'living-handbook' ); ?></th>
									<td>
										<fieldset>
											<legend class="screen-reader-text"><?php esc_html_e( 'If a page already exists', 'living-handbook' ); ?></legend>
											<?php $first = true; ?>
											<?php foreach ( HandbookImport::rules() as $value => $label ) : ?>
												<label style="display:block;margin-bottom:.25rem">
													<input type="radio" name="rule" value="<?php echo esc_attr( $value ); ?>" <?php checked( $first ); ?>>
													<?php echo esc_html( $label ); ?>
												</label>
												<?php $first = false; ?>
											<?php endforeach; ?>
										</fieldset>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'What to create', 'living-handbook' ); ?></th>
									<td>
										<label>
											<input type="checkbox" name="as_pages" value="1">
											<?php esc_html_e( 'Ordinary WordPress pages instead of handbook pages', 'living-handbook' ); ?>
										</label>
										<p class="description"><?php esc_html_e( 'The text, the images, the diagrams and the page structure come along. Everything the handbook adds around a page does not: no handbook, and therefore no access rule, no navigation, no table of contents, no badges and no review data. The pages are created as drafts, whatever the bundle says, so nothing from an internal handbook is published by importing it.', 'living-handbook' ); ?></p>
									</td>
								</tr>
							</table>
							<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Import bundle', 'living-handbook' ); ?></button></p>
						</form>
					</div>
				<?php endif; ?>
				<?php if ( $app ) : ?>
					<div class="living-handbook-import__panel" id="lh-panel-app" role="tabpanel" aria-labelledby="lh-tab-app" hidden>
						<p><?php esc_html_e( 'The plugin brings its own handbooks: the documentation of the app, written as a Living Handbook. They ship with the plugin, so this loads them from the installed version, with their pages, structure and images.', 'living-handbook' ); ?></p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="lh-app-entry"><?php esc_html_e( 'Which handbook', 'living-handbook' ); ?></label></th>
								<td>
									<select id="lh-app-entry" class="lh-app-entry" name="app_entry">
										<?php foreach ( AppHandbook::entries() as $key => $entry ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $key, AppHandbook::default_key() ); ?>><?php echo esc_html( $entry['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'The user handbook is for the people who write and read the handbook. The technical documentation is for whoever installs, styles or extends the plugin. Load one, or load several into handbooks of their own.', 'living-handbook' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="lh-app-handbook"><?php esc_html_e( 'Load into', 'living-handbook' ); ?></label></th>
								<td>
									<select id="lh-app-handbook" class="lh-import-handbook" name="handbook">
										<option value="0"><?php esc_html_e( '— no handbook (assign later) —', 'living-handbook' ); ?></option>
										<?php foreach ( $handbooks as $term ) : ?>
											<?php if ( $term instanceof WP_Term ) : ?>
												<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Pick the handbook the pages should belong to. Create one first (for example "App handbook") if you want them in their own, and set who may read it there. The pages are published into it; whether anyone sees them is that handbook\'s access rule, not this button.', 'living-handbook' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Connection to the source', 'living-handbook' ); ?></th>
								<td>
									<label>
										<input type="checkbox" id="lh-app-keep" checked>
										<?php esc_html_e( 'Keep the pages tied to the shipped copy', 'living-handbook' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Tied, the pages are locked in the editor and a later load refreshes them, so they follow the plugin. Untied, they arrive as ordinary handbook pages you can edit freely, which is what you want when you use them as a template for your own; the price is that they stay as they are, a plugin update does not touch them again.', 'living-handbook' ); ?></p>
								</td>
							</tr>
						</table>
						<p><button type="button" id="lh-app-btn" class="button button-primary"><?php esc_html_e( 'Load handbook', 'living-handbook' ); ?></button></p>
					</div>
				<?php endif; ?>
			</div>
			<p><span id="lh-import-status" aria-live="polite"></span></p>
			<div id="lh-import-notes"></div>
			<ul id="lh-import-results" style="list-style:disc;margin-left:1.5em;"></ul>

		</div>
		<?php
	}
}
