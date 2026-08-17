<?php
namespace UplinkPress\MediaBridgeForEtch;

use WP_Query;
use WP_Term;

final class Native_Media_Library {
	private const PAGE_SLUG = 'etch-collections';
	private const NONCE     = 'uplink_mbe_native_media';
	private const PAGE_SIZE = 40;
	private Provider_Interface $etch;

	public function __construct( Provider_Interface $etch ) {
		$this->etch = $etch;

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_enqueue_media', array( $this, 'media_modal_assets' ) );
		add_action( 'wp_ajax_uplink_mbe_native_state', array( $this, 'ajax_state' ) );
		add_action( 'wp_ajax_uplink_mbe_save_collection', array( $this, 'ajax_save_collection' ) );
		add_action( 'wp_ajax_uplink_mbe_delete_collection', array( $this, 'ajax_delete_collection' ) );
		add_action( 'wp_ajax_uplink_mbe_assign_media', array( $this, 'ajax_assign_media' ) );
		add_action( 'wp_ajax_uplink_mbe_update_attachment', array( $this, 'ajax_update_attachment' ) );
		add_action( 'wp_ajax_uplink_mbe_delete_media', array( $this, 'ajax_delete_media' ) );
	}

	public function media_modal_assets(): void {
		if ( ! current_user_can( 'upload_files' ) || ! $this->etch->is_available() || 'native' !== Plugin::settings()['provider'] ) {
			return;
		}
		$manager_label = $this->manager_label();

		wp_enqueue_style( 'uplink-mbe-media-modal', UPLINK_MBE_URL . 'assets/media-modal.css', array( 'media-views' ), UPLINK_MBE_VERSION );
		wp_enqueue_script( 'uplink-mbe-media-modal', UPLINK_MBE_URL . 'assets/media-modal.js', array( 'media-views', 'wp-util' ), UPLINK_MBE_VERSION, true );
		wp_localize_script(
			'uplink-mbe-media-modal',
			'uplinkMbeMediaModal',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'altIconUrl' => UPLINK_MBE_URL . 'assets/universal-access-circle-stroke-sharp.svg',
				'appearance' => Plugin::settings()['appearance'],
				'strings'    => array(
					'allMedia'       => __( 'All media', 'media-bridge-for-etch' ),
					'altTextPresent' => __( 'Alt text provided', 'media-bridge-for-etch' ),
					'empty'          => __( 'No media found in this collection.', 'media-bridge-for-etch' ),
					/* translators: %s is the administrator-defined media manager label. */
					'error'          => sprintf( __( 'The %s library could not be loaded.', 'media-bridge-for-etch' ), $manager_label ),
					/* translators: %s is the administrator-defined media manager label. */
					'heading'        => sprintf( __( 'Browse %s', 'media-bridge-for-etch' ), $manager_label ),
					'instructions'   => __( 'Choose a collection, then select one or more media items for the current field.', 'media-bridge-for-etch' ),
					'loading'        => __( 'Loading media…', 'media-bridge-for-etch' ),
					'search'         => __( 'Search media', 'media-bridge-for-etch' ),
					/* translators: %s is the administrator-defined media manager label. */
					'searchLabel'    => sprintf( __( 'Search %s', 'media-bridge-for-etch' ), $manager_label ),
					/* translators: %s is the media item title. */
					'selectMedia'    => __( 'Select %s', 'media-bridge-for-etch' ),
					'tab'            => $manager_label,
					'uncategorized'  => __( 'Uncategorized', 'media-bridge-for-etch' ),
				),
			)
		);
	}

	public function menu(): void {
		$settings = Plugin::settings();
		if ( 'native' !== $settings['provider'] ) {
			return;
		}

		$manager_label = $this->manager_label();
		add_media_page(
			$manager_label,
			$manager_label,
			'upload_files',
			self::PAGE_SLUG,
			array( $this, 'render' ),
			empty( $settings['default_media_screen'] ) ? null : 0
		);

		if ( ! empty( $settings['default_media_screen'] ) ) {
			remove_submenu_page( 'upload.php', 'upload.php' );
		}
	}

	public function assets( string $hook ): void {
		if ( 'media_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'uplink-mbe-native-media', UPLINK_MBE_URL . 'assets/native-media.css', array(), UPLINK_MBE_VERSION );
		wp_enqueue_script( 'uplink-mbe-native-media', UPLINK_MBE_URL . 'assets/native-media.js', array( 'media-editor' ), UPLINK_MBE_VERSION, true );

		$taxonomy = get_taxonomy( $this->etch->taxonomy() );
		wp_localize_script(
			'uplink-mbe-native-media',
			'uplinkMbeNativeMedia',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE ),
				'altIconUrl'   => UPLINK_MBE_URL . 'assets/universal-access-circle-stroke-sharp.svg',
				'pageSize'     => self::PAGE_SIZE,
				'pagination'   => ! empty( Plugin::settings()['native_pagination'] ),
				'canManage'    => $taxonomy && current_user_can( $taxonomy->cap->manage_terms ),
				'deletionSync' => ! empty( Plugin::settings()['sync_deletions'] ) && 'native' !== Plugin::settings()['provider'],
				'strings'      => array(
					'add'                  => __( 'Add to collection', 'media-bridge-for-etch' ),
					'allMedia'             => __( 'All media', 'media-bridge-for-etch' ),
					'attachmentDetails'    => __( 'Attachment details', 'media-bridge-for-etch' ),
					'altSaved'             => __( 'Alt text saved.', 'media-bridge-for-etch' ),
					'altTextPresent'       => __( 'Alt text provided', 'media-bridge-for-etch' ),
					'attachmentSaved'      => __( 'Attachment changes saved.', 'media-bridge-for-etch' ),
					'clear'                => __( 'Move to Uncategorized', 'media-bridge-for-etch' ),
					'chooseCollection'     => __( 'Choose a collection…', 'media-bridge-for-etch' ),
					'collections'          => __( 'Collections', 'media-bridge-for-etch' ),
					'collectionName'       => __( 'Collection name', 'media-bridge-for-etch' ),
					'copied'               => __( 'File path copied.', 'media-bridge-for-etch' ),
					'confirmDelete'        => __( 'Delete this collection? Media files will remain in the library.', 'media-bridge-for-etch' ),
					'confirmDeleteSynced'  => __( 'Delete this collection? Media files will remain, but the mapped collection may also be deleted by the active bridge.', 'media-bridge-for-etch' ),
					'confirmDeleteMedia'   => __( 'Permanently delete this media item and its files? This cannot be undone.', 'media-bridge-for-etch' ),
					/* translators: %d is the number of selected media items. */
					'confirmDeleteMediaBulk' => __( 'Permanently delete %d selected media items and their files? This cannot be undone.', 'media-bridge-for-etch' ),
					'createCollection'     => __( 'Create collection', 'media-bridge-for-etch' ),
					'deleteCollection'     => __( 'Delete collection', 'media-bridge-for-etch' ),
					'deleteMedia'          => __( 'Delete permanently', 'media-bridge-for-etch' ),
					'deletedMedia'         => __( 'Media deleted permanently.', 'media-bridge-for-etch' ),
					'deletedMediaPartial'  => __( 'Some selected media could not be deleted.', 'media-bridge-for-etch' ),
					'editCollection'       => __( 'Edit collection', 'media-bridge-for-etch' ),
					'editFullDetails'      => __( 'Edit full attachment details', 'media-bridge-for-etch' ),
					'empty'                => __( 'No media found in this view.', 'media-bridge-for-etch' ),
					'error'                => __( 'Something went wrong. Please try again.', 'media-bridge-for-etch' ),
					'loading'              => __( 'Loading media…', 'media-bridge-for-etch' ),
					'loadingMore'          => __( 'Loading more media…', 'media-bridge-for-etch' ),
					'newCollection'        => __( 'New collection', 'media-bridge-for-etch' ),
					'newSubcollection'     => __( 'New sub-collection', 'media-bridge-for-etch' ),
					'nextAttachment'       => __( 'Next attachment', 'media-bridge-for-etch' ),
					'noParent'             => __( 'Top level', 'media-bridge-for-etch' ),
					'parentCollection'     => __( 'Parent collection', 'media-bridge-for-etch' ),
					'previousAttachment'   => __( 'Previous attachment', 'media-bridge-for-etch' ),
					'fileType'             => __( 'File type', 'media-bridge-for-etch' ),
					'finishUpload'         => __( 'Add uploaded media', 'media-bridge-for-etch' ),
					'remove'               => __( 'Remove from collection', 'media-bridge-for-etch' ),
					'saveCollection'       => __( 'Save collection', 'media-bridge-for-etch' ),
					'saveAltText'          => __( 'Save changes', 'media-bridge-for-etch' ),
					'selectMedia'          => __( 'Select', 'media-bridge-for-etch' ),
					'selected'             => __( 'selected', 'media-bridge-for-etch' ),
					'selectHelp'           => __( 'Select this item. Shift-click to select a range.', 'media-bridge-for-etch' ),
					'uncategorized'        => __( 'Uncategorized', 'media-bridge-for-etch' ),
					'upload'               => __( 'Upload media', 'media-bridge-for-etch' ),
				),
			)
		);
	}

	public function render(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$taxonomy     = get_taxonomy( $this->etch->taxonomy() );
		$can_manage   = $taxonomy && current_user_can( $taxonomy->cap->manage_terms );
		$appearance   = Plugin::settings()['appearance'];
		$manager_label = $this->manager_label();
		/* translators: %s is the administrator-defined media manager label. */
		$about_label = sprintf( __( 'About %s', 'media-bridge-for-etch' ), $manager_label );
		/* translators: %s is the administrator-defined media manager label. */
		$info_description = sprintf( __( 'Organize WordPress media directly with %s. An item can belong to more than one collection.', 'media-bridge-for-etch' ), $manager_label );
		?>
		<div class="wrap uplink-mbe-native-wrap uplink-mbe-theme-<?php echo esc_attr( $appearance ); ?>">
			<div class="uplink-mbe-native-heading">
				<div class="uplink-mbe-native-title-group">
					<div class="uplink-mbe-native-title-row">
					<h1><?php echo esc_html( $manager_label ); ?></h1>
					<button type="button" class="uplink-mbe-info-toggle" id="uplink-mbe-info-toggle" aria-expanded="false" aria-controls="uplink-mbe-info-popup" aria-label="<?php echo esc_attr( $about_label ); ?>">
							<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
						</button>
					</div>
					<div class="uplink-mbe-info-popup" id="uplink-mbe-info-popup" role="region" aria-labelledby="uplink-mbe-info-title" hidden>
					<h2 id="uplink-mbe-info-title"><?php echo esc_html( $about_label ); ?></h2>
						<p><?php echo esc_html( $info_description ); ?></p>
						<p><?php esc_html_e( 'Open an image to review its details. Use the footer checkbox, Ctrl/Command-click to select individual images, or Shift-click to select a range for bulk actions.', 'media-bridge-for-etch' ); ?></p>
						<div class="uplink-mbe-alt-legend"><img src="<?php echo esc_url( UPLINK_MBE_URL . 'assets/universal-access-circle-stroke-sharp.svg' ); ?>" alt="" aria-hidden="true"><span><?php esc_html_e( 'Accessibility icon: alt text is present', 'media-bridge-for-etch' ); ?></span></div>
					</div>
				</div>
				<div class="uplink-mbe-grid-size-control">
					<label for="uplink-mbe-grid-size"><?php esc_html_e( 'Thumbnail size', 'media-bridge-for-etch' ); ?></label>
					<input type="range" id="uplink-mbe-grid-size" min="180" max="400" step="10" value="240" aria-describedby="uplink-mbe-grid-size-value">
					<output id="uplink-mbe-grid-size-value" for="uplink-mbe-grid-size">240px</output>
				</div>
				<div class="uplink-mbe-native-heading-actions">
					<?php if ( current_user_can( 'upload_files' ) ) : ?>
						<button type="button" class="button button-primary" id="uplink-mbe-upload-media"><?php esc_html_e( 'Upload media', 'media-bridge-for-etch' ); ?></button>
					<?php endif; ?>
					<?php if ( $can_manage ) : ?>
						<button type="button" class="button" id="uplink-mbe-new-collection"><?php esc_html_e( 'New collection', 'media-bridge-for-etch' ); ?></button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( ! $this->etch->is_available() ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Etch Collections are not available. Activate Etch before using this screen.', 'media-bridge-for-etch' ); ?></p></div>
			<?php else : ?>
				<div id="uplink-mbe-native-notice" class="notice inline" role="status" aria-live="polite" hidden><p></p></div>
				<div class="uplink-mbe-native-shell" id="uplink-mbe-native-library">
					<aside class="uplink-mbe-native-sidebar" aria-label="<?php esc_attr_e( 'Media collections', 'media-bridge-for-etch' ); ?>">
						<h2><?php esc_html_e( 'Collections', 'media-bridge-for-etch' ); ?></h2>
						<nav id="uplink-mbe-collection-tree"></nav>
					</aside>

					<main class="uplink-mbe-native-content">
						<div class="uplink-mbe-native-toolbar">
							<form id="uplink-mbe-media-search" role="search">
								<label class="screen-reader-text" for="uplink-mbe-search-input"><?php esc_html_e( 'Search media', 'media-bridge-for-etch' ); ?></label>
								<input type="search" id="uplink-mbe-search-input" placeholder="<?php esc_attr_e( 'Search media…', 'media-bridge-for-etch' ); ?>">
								<button type="submit" class="button"><?php esc_html_e( 'Search', 'media-bridge-for-etch' ); ?></button>
							</form>
							<div class="uplink-mbe-selection-tools" id="uplink-mbe-selection-tools" hidden>
								<span id="uplink-mbe-selection-count" aria-live="polite"></span>
								<span class="uplink-mbe-selection-help" id="uplink-mbe-selection-help"><?php esc_html_e( 'Choose a collection to enable its Add and Remove actions. Shift-click checkboxes to select a range.', 'media-bridge-for-etch' ); ?></span>
								<label class="screen-reader-text" for="uplink-mbe-bulk-collection"><?php esc_html_e( 'Choose a collection', 'media-bridge-for-etch' ); ?></label>
								<select id="uplink-mbe-bulk-collection" aria-describedby="uplink-mbe-selection-help"></select>
								<button type="button" class="button" id="uplink-mbe-bulk-add" disabled><?php esc_html_e( 'Add to collection', 'media-bridge-for-etch' ); ?></button>
								<button type="button" class="button" id="uplink-mbe-bulk-remove" disabled><?php esc_html_e( 'Remove from collection', 'media-bridge-for-etch' ); ?></button>
								<button type="button" class="button" id="uplink-mbe-bulk-clear"><?php esc_html_e( 'Uncategorize', 'media-bridge-for-etch' ); ?></button>
								<button type="button" class="button" id="uplink-mbe-bulk-deselect"><?php esc_html_e( 'Clear selection', 'media-bridge-for-etch' ); ?></button>
								<button type="button" class="button button-link-delete" id="uplink-mbe-bulk-delete"><?php esc_html_e( 'Delete permanently', 'media-bridge-for-etch' ); ?></button>
							</div>
						</div>
						<div class="uplink-mbe-media-scroll">
							<div id="uplink-mbe-media-grid" class="uplink-mbe-media-grid" aria-live="polite"></div>
							<div id="uplink-mbe-media-pagination" class="uplink-mbe-pagination"></div>
						</div>
					</main>
				</div>

				<div class="uplink-mbe-modal" id="uplink-mbe-collection-modal" hidden>
					<div class="uplink-mbe-modal-backdrop" data-modal-close></div>
					<div class="uplink-mbe-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="uplink-mbe-modal-title">
						<button type="button" class="uplink-mbe-modal-close" data-modal-close aria-label="<?php esc_attr_e( 'Close', 'media-bridge-for-etch' ); ?>">&times;</button>
						<h2 id="uplink-mbe-modal-title"><?php esc_html_e( 'New collection', 'media-bridge-for-etch' ); ?></h2>
						<form id="uplink-mbe-collection-form">
							<input type="hidden" id="uplink-mbe-collection-id" value="0">
							<label for="uplink-mbe-collection-name"><?php esc_html_e( 'Collection name', 'media-bridge-for-etch' ); ?></label>
							<input type="text" id="uplink-mbe-collection-name" required maxlength="200">
							<label for="uplink-mbe-collection-parent"><?php esc_html_e( 'Parent collection', 'media-bridge-for-etch' ); ?></label>
							<select id="uplink-mbe-collection-parent"></select>
							<div class="uplink-mbe-modal-actions">
								<button type="button" class="button" data-modal-close><?php esc_html_e( 'Cancel', 'media-bridge-for-etch' ); ?></button>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Save collection', 'media-bridge-for-etch' ); ?></button>
							</div>
						</form>
					</div>
				</div>

				<div class="uplink-mbe-modal" id="uplink-mbe-attachment-modal" hidden>
					<div class="uplink-mbe-modal-backdrop" data-attachment-close></div>
					<div class="uplink-mbe-modal-dialog uplink-mbe-attachment-dialog" role="dialog" aria-modal="true" aria-labelledby="uplink-mbe-attachment-title">
						<button type="button" class="uplink-mbe-modal-close" data-attachment-close aria-label="<?php esc_attr_e( 'Close', 'media-bridge-for-etch' ); ?>">&times;</button>
						<div class="uplink-mbe-attachment-preview-wrap">
							<div class="uplink-mbe-attachment-preview" id="uplink-mbe-attachment-preview"></div>
							<button type="button" class="uplink-mbe-attachment-nav is-previous" id="uplink-mbe-attachment-previous" aria-label="<?php esc_attr_e( 'Previous attachment', 'media-bridge-for-etch' ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></button>
							<button type="button" class="uplink-mbe-attachment-nav is-next" id="uplink-mbe-attachment-next" aria-label="<?php esc_attr_e( 'Next attachment', 'media-bridge-for-etch' ); ?>"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>
						</div>
						<div class="uplink-mbe-attachment-info">
							<span class="uplink-mbe-attachment-eyebrow"><?php esc_html_e( 'Attachment details', 'media-bridge-for-etch' ); ?></span>
							<h2 id="uplink-mbe-attachment-title"></h2>
							<p class="uplink-mbe-attachment-position" id="uplink-mbe-attachment-position" aria-live="polite"></p>
							<div class="uplink-mbe-attachment-notice" id="uplink-mbe-attachment-notice" role="status" aria-live="polite" aria-atomic="true" hidden><p></p></div>
							<div class="uplink-mbe-attachment-section">
								<strong><?php esc_html_e( 'File', 'media-bridge-for-etch' ); ?></strong>
								<div class="uplink-mbe-attachment-path-row"><code id="uplink-mbe-attachment-path"></code><button type="button" class="button-link dashicons dashicons-admin-page" id="uplink-mbe-attachment-copy" aria-label="<?php esc_attr_e( 'Copy file path', 'media-bridge-for-etch' ); ?>"></button></div>
								<div class="uplink-mbe-attachment-file-badges"><span id="uplink-mbe-attachment-type"></span><span id="uplink-mbe-attachment-size"></span><span id="uplink-mbe-attachment-id"></span></div>
							</div>
							<div class="uplink-mbe-attachment-section">
								<label for="uplink-mbe-attachment-alt"><?php esc_html_e( 'Alt text', 'media-bridge-for-etch' ); ?></label>
								<textarea id="uplink-mbe-attachment-alt" rows="3"></textarea>
							</div>
							<dl class="uplink-mbe-attachment-meta">
								<div><dt><?php esc_html_e( 'Sizes', 'media-bridge-for-etch' ); ?></dt><dd><span class="uplink-mbe-attachment-dimension" id="uplink-mbe-attachment-dimensions"></span></dd></div>
								<div><dt><?php esc_html_e( 'Collections', 'media-bridge-for-etch' ); ?></dt><dd id="uplink-mbe-attachment-collections"></dd></div>
							</dl>
							<div class="uplink-mbe-attachment-actions">
								<button type="button" class="button button-primary" id="uplink-mbe-attachment-save-alt"><?php esc_html_e( 'Save changes', 'media-bridge-for-etch' ); ?></button>
								<a class="button" id="uplink-mbe-attachment-edit" href="#" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit full attachment details', 'media-bridge-for-etch' ); ?></a>
								<button type="button" class="button button-link-delete" id="uplink-mbe-attachment-delete"><?php esc_html_e( 'Delete permanently', 'media-bridge-for-etch' ); ?></button>
							</div>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Return the administrator-defined client-facing media manager label.
	 */
	private function manager_label(): string {
		$label = trim( (string) ( Plugin::settings()['manager_label'] ?? '' ) );
		return '' !== $label ? $label : __( 'Etch Collections', 'media-bridge-for-etch' );
	}


	public function ajax_state(): void {
		$this->verify_request( false, false );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checks are centralized in verify_request().
		$filter     = sanitize_key( wp_unslash( $_POST['filter'] ?? 'all' ) );
		$collection = absint( $_POST['collection'] ?? 0 );
		$search     = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );
		$type       = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$page       = max( 1, absint( $_POST['page'] ?? 1 ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$taxonomy   = $this->etch->taxonomy();

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => self::PAGE_SIZE,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			's'              => $search,
		);
		if ( in_array( $type, array( 'image', 'audio', 'video', 'application' ), true ) ) {
			$args['post_mime_type'] = $type;
		}

		if ( 'collection' === $filter && $collection ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The selected taxonomy term defines this media-library view.
			$args['tax_query'] = array(
				array(
					'taxonomy'         => $taxonomy,
					'field'            => 'term_id',
					'terms'            => array( $collection ),
					'include_children' => false,
				),
			);
		} elseif ( 'uncategorized' === $filter ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- A NOT EXISTS query is required to identify uncategorized attachments.
			$args['tax_query'] = array(
				array(
					'taxonomy' => $taxonomy,
					'operator' => 'NOT EXISTS',
				),
			);
		}

		$query = new WP_Query( $args );
		$media = array();
		foreach ( $query->posts as $attachment ) {
			$media[] = $this->attachment_data( (int) $attachment->ID );
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			wp_send_json_error( array( 'message' => $terms->get_error_message() ), 500 );
		}

		$collections = array_map(
			static fn( WP_Term $term ): array => array(
				'id'     => (int) $term->term_id,
				'name'   => $term->name,
				'parent' => (int) $term->parent,
				'count'  => (int) $term->count,
			),
			$terms
		);

		$count_posts = wp_count_posts( 'attachment' );
		$all_count   = isset( $count_posts->inherit ) ? (int) $count_posts->inherit : 0;
		$uncategorized_query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- A NOT EXISTS query is required for the uncategorized count.
				'tax_query'      => array(
					array(
						'taxonomy' => $taxonomy,
						'operator' => 'NOT EXISTS',
					),
				),
			)
		);

		wp_send_json_success(
			array(
				'collections' => $collections,
				'media'       => $media,
				'counts'      => array(
					'all'           => $all_count,
					'uncategorized' => (int) $uncategorized_query->found_posts,
				),
				'pagination'  => array(
					'page'  => $page,
					'pages' => max( 1, (int) $query->max_num_pages ),
					'total' => (int) $query->found_posts,
				),
			)
		);
	}

	public function ajax_save_collection(): void {
		$this->verify_request( true );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checks are centralized in verify_request().
		$term_id = absint( $_POST['term_id'] ?? 0 );
		$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$parent  = absint( $_POST['parent'] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Enter a collection name.', 'media-bridge-for-etch' ) ), 400 );
		}

		$parent_error = $this->validate_parent( $parent, $term_id );
		if ( $parent_error ) {
			wp_send_json_error( array( 'message' => $parent_error ), 400 );
		}

		if ( $term_id ) {
			$term = $this->etch->get_term( $term_id );
			if ( ! $term ) {
				wp_send_json_error( array( 'message' => __( 'The collection no longer exists.', 'media-bridge-for-etch' ) ), 404 );
			}

			if ( $parent ) {
				$children = get_terms(
					array(
						'taxonomy'   => $this->etch->taxonomy(),
						'hide_empty' => false,
						'parent'     => $term_id,
						'fields'     => 'ids',
					)
				);
				if ( ! is_wp_error( $children ) && $children ) {
					wp_send_json_error( array( 'message' => __( 'A collection with sub-collections cannot be moved below another collection.', 'media-bridge-for-etch' ) ), 400 );
				}
			}

			$result = $this->etch->update_term( $term_id, array( 'name' => $name, 'parent' => $parent ) );
		} else {
			$result = $this->etch->create_term( array( 'name' => $name, 'parent' => $parent ) );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		$this->normalize_positions();

		wp_send_json_success( array( 'term_id' => (int) $result['term_id'] ) );
	}

	public function ajax_delete_collection(): void {
		$this->verify_request( true );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability checks are centralized in verify_request().
		$term_id = absint( $_POST['term_id'] ?? 0 );
		if ( ! $term_id || ! $this->etch->get_term( $term_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The collection no longer exists.', 'media-bridge-for-etch' ) ), 404 );
		}

		$result = $this->etch->delete_term( $term_id );
		if ( is_wp_error( $result ) || ! $result ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'The collection could not be deleted.', 'media-bridge-for-etch' );
			wp_send_json_error( array( 'message' => $message ), 400 );
		}
		$this->normalize_positions();

		wp_send_json_success();
	}

	public function ajax_assign_media(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checks are centralized in verify_request().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every submitted ID is normalized with absint().
		$media_ids  = json_decode( wp_unslash( $_POST['media_ids'] ?? '[]' ), true );
		$media_ids  = is_array( $media_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $media_ids ) ) ) ) : array();
		$collection = absint( $_POST['collection'] ?? 0 );
		$mode       = sanitize_key( wp_unslash( $_POST['mode'] ?? 'add' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! $media_ids || ! in_array( $mode, array( 'add', 'remove', 'clear' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one media item.', 'media-bridge-for-etch' ) ), 400 );
		}
		if ( 'clear' !== $mode && ( ! $collection || ! $this->etch->get_term( $collection ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a valid collection.', 'media-bridge-for-etch' ) ), 400 );
		}

		$errors = array();
		foreach ( $media_ids as $media_id ) {
			if ( 'attachment' !== get_post_type( $media_id ) || ! current_user_can( 'edit_post', $media_id ) ) {
				$errors[] = $media_id;
				continue;
			}

			if ( 'add' === $mode ) {
				$result = wp_set_object_terms( $media_id, array( $collection ), $this->etch->taxonomy(), true );
			} elseif ( 'remove' === $mode ) {
				$result = wp_remove_object_terms( $media_id, array( $collection ), $this->etch->taxonomy() );
			} else {
				$result = wp_set_object_terms( $media_id, array(), $this->etch->taxonomy(), false );
			}

			if ( is_wp_error( $result ) ) {
				$errors[] = $media_id;
			}
		}

		if ( $errors ) {
			wp_send_json_error(
				array(
					'message' => __( 'Some media items could not be updated.', 'media-bridge-for-etch' ),
					'ids'     => $errors,
				),
				400
			);
		}

		wp_send_json_success( array( 'updated' => count( $media_ids ) ) );
	}

	public function ajax_update_attachment(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checks are centralized in verify_request().
		$attachment_id = absint( $_POST['attachment_id'] ?? 0 );
		$alt_text      = sanitize_text_field( wp_unslash( $_POST['alt_text'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( 'attachment' !== get_post_type( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this attachment.', 'media-bridge-for-etch' ) ), 403 );
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
		wp_send_json_success(
			array(
				'alt' => $alt_text,
			)
		);
	}

	public function ajax_delete_media(): void {
		$this->verify_request( false, false );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability checks are centralized in verify_request().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every submitted ID is normalized with absint().
		$media_ids = json_decode( wp_unslash( $_POST['media_ids'] ?? '[]' ), true );
		$media_ids = is_array( $media_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $media_ids ) ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! $media_ids ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one media item.', 'media-bridge-for-etch' ) ), 400 );
		}

		$deleted = array();
		$failed  = array();
		foreach ( $media_ids as $media_id ) {
			if ( 'attachment' !== get_post_type( $media_id ) || ! current_user_can( 'delete_post', $media_id ) || ! wp_delete_attachment( $media_id, true ) ) {
				$failed[] = $media_id;
				continue;
			}
			$deleted[] = $media_id;
		}

		if ( ! $deleted ) {
			wp_send_json_error( array( 'message' => __( 'The selected media could not be deleted.', 'media-bridge-for-etch' ) ), 403 );
		}

		wp_send_json_success(
			array(
				'deleted' => $deleted,
				'failed'  => $failed,
			)
		);
	}

	private function attachment_data( int $attachment_id ): array {
		$url       = wp_get_attachment_url( $attachment_id );
		$thumbnail = wp_get_attachment_image_url( $attachment_id, 'medium' );
		$terms     = wp_get_object_terms( $attachment_id, $this->etch->taxonomy(), array( 'fields' => 'ids' ) );
		$file      = get_attached_file( $attachment_id );
		$filename  = $file ? wp_basename( $file ) : wp_basename( (string) $url );
		$metadata  = wp_get_attachment_metadata( $attachment_id );
		$url_path  = wp_parse_url( (string) $url, PHP_URL_PATH );
		$extension = pathinfo( $filename, PATHINFO_EXTENSION );
		$width     = is_array( $metadata ) ? absint( $metadata['width'] ?? 0 ) : 0;
		$height    = is_array( $metadata ) ? absint( $metadata['height'] ?? 0 ) : 0;

		return array(
			'id'          => $attachment_id,
			'title'       => get_the_title( $attachment_id ) ?: $filename,
			'filename'    => $filename,
			'alt'         => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'mime'        => (string) get_post_mime_type( $attachment_id ),
			'filePath'    => is_string( $url_path ) ? $url_path : '',
			'fileType'    => $extension ? strtoupper( $extension ) : __( 'File', 'media-bridge-for-etch' ),
			'fileSize'    => $file && is_file( $file ) ? size_format( (int) filesize( $file ), 1 ) : '—',
			'dimensions'  => $width && $height ? $width . '×' . $height : '—',
			'url'         => (string) $url,
			'thumbnail'   => (string) ( $thumbnail ?: wp_mime_type_icon( $attachment_id ) ),
			'isImage'     => wp_attachment_is_image( $attachment_id ),
			'collections' => is_wp_error( $terms ) ? array() : array_map( 'intval', $terms ),
			'editUrl'     => (string) get_edit_post_link( $attachment_id, 'raw' ),
			'canDelete'   => current_user_can( 'delete_post', $attachment_id ),
		);
	}

	private function validate_parent( int $parent, int $term_id = 0 ): string {
		if ( ! $parent ) {
			return '';
		}
		if ( $parent === $term_id ) {
			return __( 'A collection cannot be its own parent.', 'media-bridge-for-etch' );
		}

		$parent_term = $this->etch->get_term( $parent );
		if ( ! $parent_term ) {
			return __( 'The selected parent collection no longer exists.', 'media-bridge-for-etch' );
		}
		if ( $parent_term->parent ) {
			return __( 'Etch Collections support a maximum of two levels.', 'media-bridge-for-etch' );
		}

		return '';
	}

	private function normalize_positions(): void {
		$terms = get_terms(
			array(
				'taxonomy'   => $this->etch->taxonomy(),
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return;
		}

		$positions = array();
		foreach ( $terms as $term ) {
			$parent = (int) $term->parent;
			$positions[ $parent ] = $positions[ $parent ] ?? 0;
			$this->etch->set_position( (int) $term->term_id, $positions[ $parent ] );
			++$positions[ $parent ];
		}
	}

	private function verify_request( bool $manage = false, bool $assign = true ): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage media.', 'media-bridge-for-etch' ) ), 403 );
		}

		$taxonomy = get_taxonomy( $this->etch->taxonomy() );
		if ( ! $taxonomy ) {
			wp_send_json_error( array( 'message' => __( 'Etch Collections are not available.', 'media-bridge-for-etch' ) ), 409 );
		}
		if ( $manage && ! current_user_can( $taxonomy->cap->manage_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage collections.', 'media-bridge-for-etch' ) ), 403 );
		}
		if ( ! $manage && $assign && ! current_user_can( $taxonomy->cap->assign_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to assign collections.', 'media-bridge-for-etch' ) ), 403 );
		}
	}
}
