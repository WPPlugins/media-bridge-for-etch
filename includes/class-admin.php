<?php
namespace UplinkPress\MediaBridgeForEtch;

final class Admin {
	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_uplink_mbe_reconcile', array( $this, 'reconcile' ) );
		add_action( 'admin_post_uplink_mbe_clear_log', array( $this, 'clear_log' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		add_media_page(
			__( 'Uplink Media Bridge for Etch', 'media-bridge-for-etch' ),
			__( 'Uplink Media Bridge', 'media-bridge-for-etch' ),
			'manage_options',
			'media-bridge-for-etch',
			array( $this, 'render' )
		);
	}

	public function register_settings(): void {
		register_setting(
			'uplink_mbe_settings_group',
			'uplink_mbe_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Plugin::defaults(),
			)
		);
	}

	public function sanitize_settings( mixed $input ): array {
		$input     = is_array( $input ) ? $input : array();
		$providers = array_keys( $this->plugin->providers() );
		$provider  = sanitize_key( $input['provider'] ?? 'native' );
		if ( 'native' !== $provider && ( 'etch' === $provider || ! in_array( $provider, $providers, true ) ) ) {
			$provider = 'native';
		}
		$mode = sanitize_key( $input['conflict_mode'] ?? 'latest' );
		if ( ! in_array( $mode, array( 'latest', 'etch', 'external' ), true ) ) {
			$mode = 'latest';
		}
		$appearance = sanitize_key( $input['appearance'] ?? 'auto' );
		if ( ! in_array( $appearance, array( 'auto', 'light', 'dark' ), true ) ) {
			$appearance = 'auto';
		}
		$parent_count_display = sanitize_key( $input['parent_count_display'] ?? 'direct' );
		if ( ! in_array( $parent_count_display, array( 'direct', 'cumulative', 'direct_total' ), true ) ) {
			$parent_count_display = 'direct';
		}
		$manager_label = sanitize_text_field( $input['manager_label'] ?? '' );
		if ( '' === trim( $manager_label ) ) {
			$manager_label = 'Etch Collections';
		}
		$defaults        = Plugin::defaults();
		$dark_background = $this->accessible_color( $input['dark_background'] ?? '', '#f0f0f1', $defaults['dark_background'] );
		$dark_surface    = $this->accessible_color( $input['dark_surface'] ?? '', '#f0f0f1', $defaults['dark_surface'] );
		$light_accent    = $this->accessible_color( $input['light_accent'] ?? '', '#ffffff', $defaults['light_accent'] );
		$dark_accent     = $this->accessible_color( $input['dark_accent'] ?? '', $dark_surface, $defaults['dark_accent'] );
		$light_accent_icon = $this->accessible_color( $input['light_accent_icon'] ?? '', $light_accent, $defaults['light_accent_icon'], 3.0 );
		$dark_accent_icon  = $this->accessible_color( $input['dark_accent_icon'] ?? '', $dark_accent, $defaults['dark_accent_icon'], 3.0 );
		return array(
			'enabled'          => empty( $input['enabled'] ) ? 0 : 1,
			'provider'         => $provider,
			'conflict_mode'    => $mode,
			'sync_deletions'   => empty( $input['sync_deletions'] ) ? 0 : 1,
			'native_pagination' => empty( $input['native_pagination'] ) ? 0 : 1,
			'parent_count_display' => $parent_count_display,
			'appearance'       => $appearance,
			'light_accent'     => $light_accent,
			'light_accent_icon' => $light_accent_icon,
			'dark_accent'      => $dark_accent,
			'dark_accent_icon' => $dark_accent_icon,
			'dark_background'  => $dark_background,
			'dark_surface'     => $dark_surface,
			'manager_label'    => $manager_label,
			'default_media_screen' => empty( $input['default_media_screen'] ) ? 0 : 1,
			'collection_gallery' => empty( $input['collection_gallery'] ) ? 0 : 1,
			'exif_dynamic_data' => empty( $input['exif_dynamic_data'] ) ? 0 : 1,
			'exif_gps'         => empty( $input['exif_gps'] ) ? 0 : 1,
			'delete_data_on_deactivation' => empty( $input['delete_data_on_deactivation'] ) ? 0 : 1,
			'delete_data_on_uninstall' => empty( $input['delete_data_on_uninstall'] ) ? 0 : 1,
			'deep_folder_mode' => 'nearest_parent',
		);
	}

	public function assets( string $hook ): void {
		if ( 'media_page_media-bridge-for-etch' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'uplink-mbe-admin', UPLINK_MBE_URL . 'assets/admin.css', array(), UPLINK_MBE_ASSET_VERSION );
		wp_enqueue_script( 'uplink-mbe-admin', UPLINK_MBE_URL . 'assets/admin.js', array(), UPLINK_MBE_ASSET_VERSION, true );
		wp_localize_script(
			'uplink-mbe-admin',
			'uplinkMbeAdmin',
			array(
				'passesContrast' => __( 'Passes contrast', 'media-bridge-for-etch' ),
				'failsContrast'  => __( 'Needs more contrast', 'media-bridge-for-etch' ),
			)
		);
	}

	public function reconcile(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this bridge.', 'media-bridge-for-etch' ) );
		}
		check_admin_referer( 'uplink_mbe_reconcile' );
		$engine = $this->plugin->engine();
		if ( ! $engine ) {
			$redirect = add_query_arg( 'uplink_mbe_error', 'provider', $this->page_url() );
		} else {
			$stats    = $engine->reconcile();
			$redirect = add_query_arg( array( 'uplink_mbe_reconciled' => 1, 'created' => $stats['created'], 'mapped' => $stats['mapped'], 'attachments' => $stats['attachments'], 'errors' => $stats['errors'] ), $this->page_url() );
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	public function clear_log(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this bridge.', 'media-bridge-for-etch' ) );
		}
		check_admin_referer( 'uplink_mbe_clear_log' );
		Logger::clear();
		wp_safe_redirect( add_query_arg( 'uplink_mbe_log_cleared', 1, $this->page_url() ) );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = Plugin::settings();
		$providers = $this->plugin->providers();
		$native    = 'native' === $settings['provider'];
		$external  = $native ? null : ( $providers[ $settings['provider'] ] ?? $providers['wicked'] );
		$etch_ok   = $providers['etch']->is_available();
		$ext_ok    = $native || $external->is_available();
		$connected = $etch_ok && ( $native || ( $settings['enabled'] && $ext_ok ) );
		$logs      = Logger::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects display-only admin content.
		$active_tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		$gallery_enabled = ! empty( $settings['collection_gallery'] );
		$network_cleanup = is_multisite() ? Data_Cleanup::network_settings() : Data_Cleanup::network_defaults();
		$allowed_tabs = $gallery_enabled ? array( 'settings', 'exif', 'gallery' ) : array( 'settings', 'exif' );
		if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
			$active_tab = 'settings';
		}
		?>
		<div class="wrap uplink-mbe-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Uplink Media Bridge for Etch', 'media-bridge-for-etch' ); ?></h1>
			<header class="uplink-mbe-hero">
				<div class="uplink-mbe-hero-brand">
					<span class="uplink-mbe-hero-mark" aria-hidden="true"><img src="<?php echo esc_url( UPLINK_MBE_URL . 'wordpress-org-assets/media-bridge-for-etch-icon.svg' ); ?>" alt="" width="88" height="88"></span>
					<div>
						<div class="uplink-mbe-hero-meta"><span class="uplink-mbe-hero-eyebrow"><?php esc_html_e( 'By Stephen Walker', 'media-bridge-for-etch' ); ?></span><span class="uplink-mbe-hero-version"><?php
							/* translators: %s is the installed plugin version. */
							printf( esc_html__( 'Version %s', 'media-bridge-for-etch' ), esc_html( UPLINK_MBE_VERSION ) );
						?></span></div>
						<div class="uplink-mbe-hero-title" aria-hidden="true"><?php esc_html_e( 'Uplink Media Bridge for Etch', 'media-bridge-for-etch' ); ?></div>
						<p><?php esc_html_e( 'Organize Etch media collections in WordPress or keep them synchronized with a supported folder plugin.', 'media-bridge-for-etch' ); ?></p>
					</div>
				</div>
			</header>

			<?php $this->notices(); ?>
			<nav class="nav-tab-wrapper uplink-mbe-tabs" aria-label="<?php esc_attr_e( 'Media Bridge sections', 'media-bridge-for-etch' ); ?>">
				<a class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $this->page_url() ) ); ?>" <?php echo 'settings' === $active_tab ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Settings', 'media-bridge-for-etch' ); ?></a>
				<a class="nav-tab <?php echo 'exif' === $active_tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'exif', $this->page_url() ) ); ?>" <?php echo 'exif' === $active_tab ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Etch EXIF', 'media-bridge-for-etch' ); ?></a>
				<?php if ( $gallery_enabled ) : ?>
					<a class="nav-tab <?php echo 'gallery' === $active_tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'gallery', $this->page_url() ) ); ?>" <?php echo 'gallery' === $active_tab ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Gallery & shortcode', 'media-bridge-for-etch' ); ?></a>
				<?php endif; ?>
			</nav>

			<?php if ( 'settings' === $active_tab ) : ?>
			<form action="options.php" method="post">
				<?php settings_fields( 'uplink_mbe_settings_group' ); ?>
			<div class="uplink-mbe-grid">
				<section class="uplink-mbe-card">
					<h2><?php esc_html_e( 'Media organization mode', 'media-bridge-for-etch' ); ?></h2>
						<label for="uplink-mbe-provider"><?php esc_html_e( 'Mode', 'media-bridge-for-etch' ); ?></label>
						<select id="uplink-mbe-provider" name="uplink_mbe_settings[provider]">
							<option value="native" <?php selected( $settings['provider'], 'native' ); ?>><?php esc_html_e( 'Etch Collections — no third-party plugin', 'media-bridge-for-etch' ); ?></option>
							<?php foreach ( $providers as $id => $provider ) : if ( 'etch' === $id ) { continue; } ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $settings['provider'], $id ); ?>><?php echo esc_html( $provider->label() . ( $provider->is_available() ? '' : ' — not detected' ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[native_pagination]" value="1" <?php checked( $settings['native_pagination'] ); ?>><span><?php
							/* translators: %s is the administrator-defined media manager label. */
							printf( esc_html__( 'Use numbered pagination in %s', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
						?></span></label>
						<p class="description"><?php esc_html_e( 'Disabled by default. When disabled, more media loads automatically while scrolling.', 'media-bridge-for-etch' ); ?></p>
						<label for="uplink-mbe-parent-count-display"><?php esc_html_e( 'Parent collection counts', 'media-bridge-for-etch' ); ?></label>
						<select id="uplink-mbe-parent-count-display" name="uplink_mbe_settings[parent_count_display]">
							<option value="direct" <?php selected( $settings['parent_count_display'], 'direct' ); ?>><?php esc_html_e( 'Direct assignments only', 'media-bridge-for-etch' ); ?></option>
							<option value="cumulative" <?php selected( $settings['parent_count_display'], 'cumulative' ); ?>><?php esc_html_e( 'Including sub-collections', 'media-bridge-for-etch' ); ?></option>
							<option value="direct_total" <?php selected( $settings['parent_count_display'], 'direct_total' ); ?>><?php esc_html_e( 'Direct / including sub-collections', 'media-bridge-for-etch' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Controls the number shown beside parent collections. For example, 17/23 means 17 items are assigned directly and 23 appear when the parent and its sub-collections are viewed together.', 'media-bridge-for-etch' ); ?></p>
						<label for="uplink-mbe-appearance"><?php esc_html_e( 'Appearance', 'media-bridge-for-etch' ); ?></label>
						<select id="uplink-mbe-appearance" name="uplink_mbe_settings[appearance]">
							<option value="auto" <?php selected( $settings['appearance'], 'auto' ); ?>><?php esc_html_e( 'Auto — match device', 'media-bridge-for-etch' ); ?></option>
							<option value="light" <?php selected( $settings['appearance'], 'light' ); ?>><?php esc_html_e( 'Light', 'media-bridge-for-etch' ); ?></option>
							<option value="dark" <?php selected( $settings['appearance'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'media-bridge-for-etch' ); ?></option>
						</select>
						<p class="description"><?php
							/* translators: %s is the administrator-defined media manager label. */
							printf( esc_html__( 'Controls the %s library and its WordPress media-selection tab.', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
						?></p>
						<section class="uplink-mbe-color-settings" aria-labelledby="uplink-mbe-color-settings-title">
							<h3 id="uplink-mbe-color-settings-title"><?php esc_html_e( 'Customize interface colors', 'media-bridge-for-etch' ); ?></h3>
							<div class="uplink-mbe-color-grid">
								<label for="uplink-mbe-light-accent"><?php esc_html_e( 'Light-mode accent', 'media-bridge-for-etch' ); ?></label>
								<input type="color" id="uplink-mbe-light-accent" name="uplink_mbe_settings[light_accent]" value="<?php echo esc_attr( $settings['light_accent'] ); ?>">
								<output class="uplink-mbe-contrast-result" data-contrast-for="uplink-mbe-light-accent"></output>
								<label for="uplink-mbe-light-accent-icon"><?php esc_html_e( 'Light-mode icon on accent', 'media-bridge-for-etch' ); ?></label>
								<input type="color" id="uplink-mbe-light-accent-icon" name="uplink_mbe_settings[light_accent_icon]" value="<?php echo esc_attr( $settings['light_accent_icon'] ); ?>">
								<output class="uplink-mbe-contrast-result" data-contrast-for="uplink-mbe-light-accent-icon"></output>
								<label for="uplink-mbe-dark-accent"><?php esc_html_e( 'Dark-mode accent', 'media-bridge-for-etch' ); ?></label>
								<input type="color" id="uplink-mbe-dark-accent" name="uplink_mbe_settings[dark_accent]" value="<?php echo esc_attr( $settings['dark_accent'] ); ?>">
								<output class="uplink-mbe-contrast-result" data-contrast-for="uplink-mbe-dark-accent"></output>
								<label for="uplink-mbe-dark-accent-icon"><?php esc_html_e( 'Dark-mode icon on accent', 'media-bridge-for-etch' ); ?></label>
								<input type="color" id="uplink-mbe-dark-accent-icon" name="uplink_mbe_settings[dark_accent_icon]" value="<?php echo esc_attr( $settings['dark_accent_icon'] ); ?>">
								<output class="uplink-mbe-contrast-result" data-contrast-for="uplink-mbe-dark-accent-icon"></output>
								<label for="uplink-mbe-dark-background"><?php esc_html_e( 'Dark-mode background', 'media-bridge-for-etch' ); ?></label>
								<input type="color" id="uplink-mbe-dark-background" name="uplink_mbe_settings[dark_background]" value="<?php echo esc_attr( $settings['dark_background'] ); ?>">
								<output class="uplink-mbe-contrast-result" data-contrast-for="uplink-mbe-dark-background"></output>
								<label for="uplink-mbe-dark-surface"><?php esc_html_e( 'Dark-mode cards and panels', 'media-bridge-for-etch' ); ?></label>
								<input type="color" id="uplink-mbe-dark-surface" name="uplink_mbe_settings[dark_surface]" value="<?php echo esc_attr( $settings['dark_surface'] ); ?>">
								<output class="uplink-mbe-contrast-result" data-contrast-for="uplink-mbe-dark-surface"></output>
							</div>
							<p class="description"><?php esc_html_e( 'Colors that do not meet the interface contrast requirement are restored to the accessible default when saved. Icon colors are checked against their matching accent.', 'media-bridge-for-etch' ); ?></p>
						</section>
						<label for="uplink-mbe-manager-label"><?php esc_html_e( 'Media manager label', 'media-bridge-for-etch' ); ?></label>
						<input type="text" class="regular-text" id="uplink-mbe-manager-label" name="uplink_mbe_settings[manager_label]" value="<?php echo esc_attr( $settings['manager_label'] ); ?>" maxlength="80">
						<p class="description"><?php esc_html_e( 'Changes the client-facing Media menu, page title, information popup, and media-selection tab. The default is Etch Collections.', 'media-bridge-for-etch' ); ?></p>
						<section class="uplink-mbe-color-settings" aria-labelledby="uplink-mbe-exif-settings-title">
							<h3 id="uplink-mbe-exif-settings-title"><?php esc_html_e( 'Image metadata for Etch', 'media-bridge-for-etch' ); ?></h3>
							<input type="hidden" name="uplink_mbe_settings[exif_dynamic_data]" value="0">
							<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[exif_dynamic_data]" value="1" <?php checked( $settings['exif_dynamic_data'] ); ?>><span><?php esc_html_e( 'Expose EXIF on Etch image objects', 'media-bridge-for-etch' ); ?></span></label>
							<p class="description"><?php esc_html_e( 'Adds an exif object to contextual Etch image data and a global attachment-ID lookup under options.upm.img. No legacy featured-image alias is registered.', 'media-bridge-for-etch' ); ?></p>
							<input type="hidden" name="uplink_mbe_settings[exif_gps]" value="0">
							<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[exif_gps]" value="1" <?php checked( $settings['exif_gps'] ); ?>><span><?php esc_html_e( 'Include embedded GPS coordinates in Etch data and the attachment editor', 'media-bridge-for-etch' ); ?></span></label>
							<p class="description uplink-mbe-warning"><?php esc_html_e( 'Disabled by default. Location metadata can reveal where a photograph was taken.', 'media-bridge-for-etch' ); ?></p>
						</section>
						<input type="hidden" name="uplink_mbe_settings[collection_gallery]" value="0">
						<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[collection_gallery]" value="1" <?php checked( $gallery_enabled ); ?>><span><?php esc_html_e( 'Enable Collection Gallery', 'media-bridge-for-etch' ); ?></span></label>
						<p class="description"><?php esc_html_e( 'Enables the Collection Gallery block, shortcode, visual generator, frontend assets, and gallery documentation.', 'media-bridge-for-etch' ); ?></p>
						<?php if ( $native ) : ?>
							<input type="hidden" name="uplink_mbe_settings[default_media_screen]" value="0">
							<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[default_media_screen]" value="1" <?php checked( $settings['default_media_screen'] ); ?>><span><?php
								/* translators: %s is the administrator-defined media manager label. */
								printf( esc_html__( 'Make %s the default Media screen', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
							?></span></label>
							<p class="description"><?php esc_html_e( 'Changes the Media menu destination, hides its Library submenu link, and opens the media selector on the collections tab without showing its legacy Media Library tab. WordPress native media functionality remains available through direct links and is not disabled.', 'media-bridge-for-etch' ); ?></p>
							<input type="hidden" name="uplink_mbe_settings[enabled]" value="1">
							<input type="hidden" name="uplink_mbe_settings[conflict_mode]" value="<?php echo esc_attr( $settings['conflict_mode'] ); ?>">
							<input type="hidden" name="uplink_mbe_settings[sync_deletions]" value="<?php echo esc_attr( $settings['sync_deletions'] ); ?>">
							<p class="description"><?php
								/* translators: %s is the administrator-defined media manager label. */
								printf( esc_html__( 'Use Media > %s to organize attachments without Wicked Folders or HappyFiles.', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
							?></p>
						<?php else : ?>
						<input type="hidden" name="uplink_mbe_settings[default_media_screen]" value="<?php echo empty( $settings['default_media_screen'] ) ? '0' : '1'; ?>">
						<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>><span><?php esc_html_e( 'Enable automatic synchronization', 'media-bridge-for-etch' ); ?></span></label>

						<label for="uplink-mbe-conflict"><?php esc_html_e( 'Conflict resolution', 'media-bridge-for-etch' ); ?></label>
						<select id="uplink-mbe-conflict" name="uplink_mbe_settings[conflict_mode]">
							<option value="latest" <?php selected( $settings['conflict_mode'], 'latest' ); ?>><?php esc_html_e( 'Most recent change wins', 'media-bridge-for-etch' ); ?></option>
							<option value="etch" <?php selected( $settings['conflict_mode'], 'etch' ); ?>><?php esc_html_e( 'Etch always wins', 'media-bridge-for-etch' ); ?></option>
							<option value="external" <?php selected( $settings['conflict_mode'], 'external' ); ?>><?php
								/* translators: %s is the name of the selected media folder provider. */
								printf( esc_html__( '%s always wins', 'media-bridge-for-etch' ), esc_html( $external->label() ) );
							?></option>
						</select>
						<p class="description"><?php esc_html_e( 'The default uses the latest folder or assignment action as the authoritative change.', 'media-bridge-for-etch' ); ?></p>

						<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[sync_deletions]" value="1" <?php checked( $settings['sync_deletions'] ); ?>><span><?php esc_html_e( 'Synchronize folder deletions', 'media-bridge-for-etch' ); ?></span></label>
						<p class="description uplink-mbe-warning"><?php esc_html_e( 'Disabled by default. When enabled, deleting a mapped folder deletes its counterpart.', 'media-bridge-for-etch' ); ?></p>
						<?php endif; ?>
						<?php submit_button(); ?>
				</section>

				<div class="uplink-mbe-sidebar">
					<section class="uplink-mbe-card uplink-mbe-status-card">
						<div>
							<span class="uplink-mbe-eyebrow"><?php esc_html_e( 'Bridge status', 'media-bridge-for-etch' ); ?></span>
							<h2><?php echo $connected ? ( $native ? esc_html__( 'Ready', 'media-bridge-for-etch' ) : esc_html__( 'Connected', 'media-bridge-for-etch' ) ) : esc_html__( 'Needs attention', 'media-bridge-for-etch' ); ?></h2>
						</div>
						<span class="uplink-mbe-status <?php echo $connected ? 'is-connected' : 'is-disconnected'; ?>" role="status" aria-live="polite"><?php echo $connected ? esc_html__( 'Active', 'media-bridge-for-etch' ) : esc_html__( 'Inactive', 'media-bridge-for-etch' ); ?></span>
						<dl class="uplink-mbe-stats">
							<div><dt><?php esc_html_e( 'Version', 'media-bridge-for-etch' ); ?></dt><dd><?php echo esc_html( UPLINK_MBE_VERSION ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Etch', 'media-bridge-for-etch' ); ?></dt><dd><?php echo $etch_ok ? esc_html__( 'Available', 'media-bridge-for-etch' ) : esc_html__( 'Not detected', 'media-bridge-for-etch' ); ?></dd></div>
							<?php if ( $native ) : ?>
								<div><dt><?php esc_html_e( 'Mode', 'media-bridge-for-etch' ); ?></dt><dd><?php esc_html_e( 'Native Etch Collections', 'media-bridge-for-etch' ); ?></dd></div>
								<div><dt><?php esc_html_e( 'Third-party folders', 'media-bridge-for-etch' ); ?></dt><dd><?php esc_html_e( 'Not required', 'media-bridge-for-etch' ); ?></dd></div>
							<?php else : ?>
								<div><dt><?php echo esc_html( $external->label() ); ?></dt><dd><?php echo $ext_ok ? esc_html__( 'Available', 'media-bridge-for-etch' ) : esc_html__( 'Not detected', 'media-bridge-for-etch' ); ?></dd></div>
								<div><dt><?php esc_html_e( 'Conflict policy', 'media-bridge-for-etch' ); ?></dt><dd><?php echo esc_html( $this->conflict_label( $settings['conflict_mode'], $external->label() ) ); ?></dd></div>
							<?php endif; ?>
						</dl>
					</section>

					<section class="uplink-mbe-card uplink-mbe-cleanup-card" aria-labelledby="uplink-mbe-cleanup-title">
						<h2 id="uplink-mbe-cleanup-title"><?php esc_html_e( 'Data cleanup', 'media-bridge-for-etch' ); ?></h2>
						<?php if ( ! empty( $network_cleanup['delete_data_on_network_deactivation'] ) || ! empty( $network_cleanup['delete_data_on_network_uninstall'] ) ) : ?>
							<div class="uplink-mbe-uninstall-impact" role="note" aria-labelledby="uplink-mbe-network-override-title">
								<h3 id="uplink-mbe-network-override-title"><?php esc_html_e( 'Network cleanup override active', 'media-bridge-for-etch' ); ?></h3>
								<p><?php esc_html_e( 'A network administrator has enabled cleanup for one or more network-wide actions. Those actions may clean this site regardless of the local choices below. Site-level deactivation still follows this site’s setting.', 'media-bridge-for-etch' ); ?></p>
							</div>
						<?php endif; ?>
						<input type="hidden" name="uplink_mbe_settings[delete_data_on_deactivation]" value="0">
						<label class="uplink-mbe-toggle"><input type="checkbox" id="uplink-mbe-delete-data-on-deactivation" name="uplink_mbe_settings[delete_data_on_deactivation]" value="1" aria-describedby="uplink-mbe-delete-data-on-deactivation-description" <?php checked( $settings['delete_data_on_deactivation'] ); ?>><span><?php esc_html_e( 'Delete Media Bridge data when the plugin is deactivated', 'media-bridge-for-etch' ); ?></span></label>
						<p class="description uplink-mbe-warning" id="uplink-mbe-delete-data-on-deactivation-description"><?php esc_html_e( 'Disabled by default. When enabled, WordPress deactivation removes Media Bridge settings, synchronization history, and bridge mapping metadata. Collections, folder assignments, media records, and files are always preserved. Removing plugin files without first running the WordPress deactivation hook cannot trigger cleanup.', 'media-bridge-for-etch' ); ?></p>
						<input type="hidden" name="uplink_mbe_settings[delete_data_on_uninstall]" value="0">
						<label class="uplink-mbe-toggle"><input type="checkbox" id="uplink-mbe-delete-data-on-uninstall" name="uplink_mbe_settings[delete_data_on_uninstall]" value="1" aria-describedby="uplink-mbe-delete-data-on-uninstall-description" <?php checked( $settings['delete_data_on_uninstall'] ); ?>><span><?php esc_html_e( 'Delete Media Bridge data when the plugin is deleted', 'media-bridge-for-etch' ); ?></span></label>
						<p class="description uplink-mbe-warning" id="uplink-mbe-delete-data-on-uninstall-description"><?php esc_html_e( 'Disabled by default. When enabled, deleting Media Bridge through WordPress removes its settings, synchronization history, and bridge mapping metadata. Collections, folder assignments, media records, and files are always preserved.', 'media-bridge-for-etch' ); ?></p>
						<div class="uplink-mbe-uninstall-impact" role="note" aria-labelledby="uplink-mbe-uninstall-impact-title">
							<h3 id="uplink-mbe-uninstall-impact-title"><?php esc_html_e( 'Before deactivating or deleting Media Bridge', 'media-bridge-for-etch' ); ?></h3>
							<p><?php esc_html_e( 'Collection Gallery blocks, gallery shortcodes, and their Etch builder passthrough stop rendering while the plugin is inactive or deleted. Their saved block and shortcode content is preserved and will render again after Media Bridge is reactivated or reinstalled.', 'media-bridge-for-etch' ); ?></p>
						</div>
						<p class="submit"><button type="submit" class="button button-secondary"><?php esc_html_e( 'Save cleanup settings', 'media-bridge-for-etch' ); ?></button></p>
					</section>
				</div>
			</div>
			</form>

			<?php if ( $native ) : ?>
			<section class="uplink-mbe-card uplink-mbe-tools">
				<div><h2><?php esc_html_e( 'Organize the media library', 'media-bridge-for-etch' ); ?></h2><p><?php
					/* translators: %s is the administrator-defined media manager label. */
					printf( esc_html__( 'Create two-level collections in %s, upload media, and assign attachments from one dedicated screen.', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
				?></p></div>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'upload.php?page=etch-collections' ) ); ?>"><?php
					/* translators: %s is the administrator-defined media manager label. */
					printf( esc_html__( 'Open %s', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
				?></a>
			</section>
			<?php else : ?>
			<section class="uplink-mbe-card uplink-mbe-tools">
				<div><h2><?php esc_html_e( 'Reconcile the bridge', 'media-bridge-for-etch' ); ?></h2><p><?php esc_html_e( 'Match existing folders by hierarchical path, create missing counterparts, and synchronize attachment assignments. Client-side folders deeper than two levels remain intact and use their nearest two-level ancestor in Etch.', 'media-bridge-for-etch' ); ?></p></div>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="uplink_mbe_reconcile">
					<?php wp_nonce_field( 'uplink_mbe_reconcile' ); ?>
					<?php submit_button( __( 'Run reconciliation', 'media-bridge-for-etch' ), 'secondary', 'submit', false, $connected ? array() : array( 'disabled' => 'disabled' ) ); ?>
				</form>
			</section>
			<?php endif; ?>

			<?php if ( ! $native ) : ?>
			<section class="uplink-mbe-card">
				<div class="uplink-mbe-log-header"><div><h2><?php esc_html_e( 'Sync history', 'media-bridge-for-etch' ); ?></h2><p><?php esc_html_e( 'The latest 200 bridge events are retained.', 'media-bridge-for-etch' ); ?></p></div>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><input type="hidden" name="action" value="uplink_mbe_clear_log"><?php wp_nonce_field( 'uplink_mbe_clear_log' ); ?><?php submit_button( __( 'Clear history', 'media-bridge-for-etch' ), 'link-delete', 'submit', false ); ?></form></div>
				<?php if ( ! $logs ) : ?><p><?php esc_html_e( 'No synchronization events have been recorded yet.', 'media-bridge-for-etch' ); ?></p><?php else : ?>
				<table class="widefat striped uplink-mbe-log">
					<caption class="screen-reader-text"><?php esc_html_e( 'Media Bridge synchronization history', 'media-bridge-for-etch' ); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e( 'Time', 'media-bridge-for-etch' ); ?></th><th scope="col"><?php esc_html_e( 'Event', 'media-bridge-for-etch' ); ?></th><th scope="col"><?php esc_html_e( 'Details', 'media-bridge-for-etch' ); ?></th></tr></thead><tbody>
				<?php foreach ( $logs as $entry ) : ?><tr><td><?php echo esc_html( get_date_from_gmt( $entry['time'], 'M j, Y g:i:s a' ) ); ?></td><td><span class="uplink-mbe-event"><?php echo esc_html( ucfirst( $entry['type'] ) ); ?></span></td><td><?php echo esc_html( $entry['message'] ); ?><?php if ( ! empty( $entry['context'] ) ) : ?><small><?php echo esc_html( implode( ' · ', array_map( fn( $k, $v ) => "$k: $v", array_keys( $entry['context'] ), $entry['context'] ) ) ); ?></small><?php endif; ?></td></tr><?php endforeach; ?>
				</tbody></table><?php endif; ?>
			</section>
			<?php endif; ?>
			<?php elseif ( 'exif' === $active_tab ) : ?>
				<?php $this->render_exif_docs(); ?>
			<?php else : ?>
				<?php $this->render_gallery_docs( $native ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_exif_docs(): void {
		$fields = array(
			array( 'attachment_id', __( 'WordPress media attachment ID.', 'media-bridge-for-etch' ) ),
			array( 'file_format', __( 'Uppercase file extension.', 'media-bridge-for-etch' ) ),
			array( 'file_size / file_size_bytes', __( 'Readable size and raw byte count.', 'media-bridge-for-etch' ) ),
			array( 'width / height / dimensions', __( 'Pixel dimensions.', 'media-bridge-for-etch' ) ),
			array( 'camera_model / lens / iso', __( 'Camera, lens, and ISO values when embedded.', 'media-bridge-for-etch' ) ),
			array( 'exposure / exposure_display', __( 'Exposure time as seconds and a readable shutter-speed value.', 'media-bridge-for-etch' ) ),
			array( 'aperture / aperture_display', __( 'Numeric aperture and a readable f-stop.', 'media-bridge-for-etch' ) ),
			array( 'focal_mm / focal_display', __( 'Numeric focal length and a readable millimeter value.', 'media-bridge-for-etch' ) ),
			array( 'date_taken / date_taken_iso', __( 'Capture date in readable and ISO 8601 formats.', 'media-bridge-for-etch' ) ),
			array( 'credit / copyright', __( 'Embedded creator and rights information when available.', 'media-bridge-for-etch' ) ),
			array( 'alt_text / caption', __( 'Current WordPress accessibility and caption fields.', 'media-bridge-for-etch' ) ),
			array( 'gps.latitude / gps.longitude / gps.altitude_ft', __( 'Location values when GPS exposure is enabled and the source file contains them.', 'media-bridge-for-etch' ) ),
		);
		?>
		<section class="uplink-mbe-card uplink-mbe-docs">
			<h2><?php esc_html_e( 'EXIF dynamic data in Etch', 'media-bridge-for-etch' ); ?></h2>
			<p><?php esc_html_e( 'Media Bridge adds normalized image metadata to Etch. Missing fields resolve to null. WordPress may omit metadata that was removed before upload; Media Bridge reads the retained original image when WordPress generated a scaled derivative.', 'media-bridge-for-etch' ); ?></p>
			<div class="uplink-mbe-docs-callout">
				<h3><?php esc_html_e( 'Context-free attachment lookup', 'media-bridge-for-etch' ); ?></h3>
				<p><?php esc_html_e( 'Use the WordPress attachment ID when an image is selected directly on a page and no template or loop object is available.', 'media-bridge-for-etch' ); ?></p>
				<p><code>{options.upm.img[123].exif.camera_model}</code></p>
				<p><code>{options.upm.img[123].exif.aperture_display}</code></p>
				<p><code>{options.upm.img[123].exif.gps.latitude}</code></p>
				<p><?php esc_html_e( 'Replace 123 with the attachment ID shown in the WordPress media URL or attachment details.', 'media-bridge-for-etch' ); ?></p>
			</div>
			<h3><?php esc_html_e( 'Contextual image objects', 'media-bridge-for-etch' ); ?></h3>
			<p><?php esc_html_e( 'When an Etch post field or loop item already returns an image object, keep that object’s prefix and append exif plus the field name. In a component, this applies only to an Object prop receiving that enriched image object; a basic scalar prop does not gain EXIF fields.', 'media-bridge-for-etch' ); ?></p>
			<p><code>{this.acf.photo.exif.camera_model}</code></p>
			<p><code>{item.acf.photo.exif.focal_display}</code></p>
			<p><code>{props.photo.exif.date_taken}</code> — <?php esc_html_e( 'Object prop', 'media-bridge-for-etch' ); ?></p>
			<h3><?php esc_html_e( 'Available EXIF fields', 'media-bridge-for-etch' ); ?></h3>
			<div class="uplink-mbe-docs-table-wrap">
				<table class="widefat striped uplink-mbe-docs-table">
					<thead><tr><th scope="col"><?php esc_html_e( 'Field', 'media-bridge-for-etch' ); ?></th><th scope="col"><?php esc_html_e( 'Value', 'media-bridge-for-etch' ); ?></th></tr></thead>
					<tbody><?php foreach ( $fields as $field ) : ?><tr><th scope="row"><code><?php echo esc_html( $field[0] ); ?></code></th><td><?php echo esc_html( $field[1] ); ?></td></tr><?php endforeach; ?></tbody>
				</table>
			</div>
			<div class="uplink-mbe-docs-callout">
				<h3><?php esc_html_e( 'GPS privacy', 'media-bridge-for-etch' ); ?></h3>
				<p><?php esc_html_e( 'GPS fields are null unless “Expose GPS coordinates” is enabled in Settings. Enable this only when publishing the image location is intentional.', 'media-bridge-for-etch' ); ?></p>
			</div>
		</section>
		<?php
	}

	private function render_gallery_docs( bool $show_generator = false ): void {
		$basic_attributes = array(
			array( 'collection', __( 'Required', 'media-bridge-for-etch' ), __( 'Collection ID or slug used as the gallery source.', 'media-bridge-for-etch' ) ),
			array( 'include_children', 'false', __( 'Include images assigned to child collections.', 'media-bridge-for-etch' ) ),
			array( 'layout', 'grid', __( 'grid, tiled, circles, square, or columns.', 'media-bridge-for-etch' ) ),
			array( 'columns', '3', __( 'Number of gallery columns from 1 through 8.', 'media-bridge-for-etch' ) ),
			array( 'size', 'large', __( 'Registered WordPress image size used for thumbnails.', 'media-bridge-for-etch' ) ),
			array( 'crop', 'true', __( 'Crop thumbnails to the selected aspect ratio.', 'media-bridge-for-etch' ) ),
			array( 'aspect_ratio', '1/1', __( 'auto, 1/1, 4/3, 3/2, 16/9, or 3/4.', 'media-bridge-for-etch' ) ),
			array( 'random', 'false', __( 'Randomize the displayed image order.', 'media-bridge-for-etch' ) ),
			array( 'show_title', 'false', __( 'Show attachment titles on gallery thumbnails.', 'media-bridge-for-etch' ) ),
			array( 'captions', 'false', __( 'Show attachment captions on gallery thumbnails.', 'media-bridge-for-etch' ) ),
			array( 'lightbox', 'custom', __( 'custom, native, or none. Images are never linked directly.', 'media-bridge-for-etch' ) ),
			array( 'limit', '24', __( 'Maximum number of images to display, up to 100.', 'media-bridge-for-etch' ) ),
			array( 'gap', '8', __( 'Space between thumbnails in pixels.', 'media-bridge-for-etch' ) ),
		);
		$lightbox_attributes = array(
			array( 'lightbox_title', 'true', __( 'Show the attachment title in the custom lightbox.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_caption', 'true', __( 'Show the attachment caption in the custom lightbox.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_thumbnails', 'true', __( 'Show the lightbox thumbnail strip.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_thumbnail_position', 'horizontal', __( 'horizontal or vertical.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_info_position', 'bottom', __( 'Place the title and caption above or below the image.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_fullscreen', 'true', __( 'Show the fullscreen control.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_zoom', 'true', __( 'Show the zoom controls.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_size', 'full', __( 'Registered WordPress image size used in the lightbox.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_background', '#111315', __( 'Lightbox backdrop color.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_panel', '#1d2125', __( 'Title and caption panel color.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_title_color', '#ffffff', __( 'Lightbox title color.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_caption_color', '#d9dde1', __( 'Lightbox caption color.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_font', 'inherit', __( 'inherit, system, serif, or mono.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_title_size', '20', __( 'Lightbox title size in pixels.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_caption_size', '15', __( 'Lightbox caption size in pixels.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_title_weight', '700', __( 'Title weight from 300 through 900.', 'media-bridge-for-etch' ) ),
			array( 'lightbox_caption_weight', '400', __( 'Caption weight from 300 through 900.', 'media-bridge-for-etch' ) ),
		);
		?>
		<section class="uplink-mbe-card uplink-mbe-docs">
			<h2><?php esc_html_e( 'Collection Gallery', 'media-bridge-for-etch' ); ?></h2>
			<p><?php esc_html_e( 'Build a gallery from a collection folder. New images added to the collection are reflected automatically.', 'media-bridge-for-etch' ); ?></p>
			<?php if ( $show_generator ) : ?>
				<div class="uplink-mbe-docs-generator">
					<div><h3><?php esc_html_e( 'Shortcode generator', 'media-bridge-for-etch' ); ?></h3><p><?php esc_html_e( 'Build and preview a gallery in the media manager, then copy its ready-to-use shortcode.', 'media-bridge-for-etch' ); ?></p></div>
					<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'mbe_gallery_generator', '1', admin_url( 'upload.php?page=etch-collections' ) ) ); ?>"><?php esc_html_e( 'Open shortcode generator', 'media-bridge-for-etch' ); ?></a>
				</div>
			<?php endif; ?>
			<h3><?php esc_html_e( 'Block editor', 'media-bridge-for-etch' ); ?></h3>
			<p><?php esc_html_e( 'Add the Collection Gallery block, choose a collection, and use the block sidebar to control the grid, titles, captions, and accessible custom lightbox.', 'media-bridge-for-etch' ); ?></p>
			<h3><?php esc_html_e( 'Shortcode', 'media-bridge-for-etch' ); ?></h3>
			<p><?php esc_html_e( 'Use the shortcode when a block is unavailable or when the gallery must be inserted by a template or page builder.', 'media-bridge-for-etch' ); ?></p>
			<div class="uplink-mbe-docs-callout">
				<h3><?php esc_html_e( 'Quick start', 'media-bridge-for-etch' ); ?></h3>
				<p><code>[etch_collection_gallery collection="your-collection-slug"]</code></p>
				<p><?php esc_html_e( 'Replace the example slug with a collection slug or numeric collection ID.', 'media-bridge-for-etch' ); ?></p>
			</div>
			<h3><?php esc_html_e( 'Gallery attributes', 'media-bridge-for-etch' ); ?></h3>
			<?php $this->shortcode_table( $basic_attributes ); ?>
			<h3><?php esc_html_e( 'Custom lightbox attributes', 'media-bridge-for-etch' ); ?></h3>
			<p><?php esc_html_e( 'These attributes apply when lightbox="custom".', 'media-bridge-for-etch' ); ?></p>
			<?php $this->shortcode_table( $lightbox_attributes ); ?>
			<div class="uplink-mbe-docs-callout">
				<h3><?php esc_html_e( 'Complete example', 'media-bridge-for-etch' ); ?></h3>
				<code>[etch_collection_gallery collection="portfolio" layout="tiled" columns="4" crop="true" lightbox="custom" lightbox_thumbnails="true" lightbox_thumbnail_position="horizontal" lightbox_info_position="bottom"]</code>
			</div>
		</section>
		<?php
	}

	private function shortcode_table( array $rows ): void {
		?>
		<div class="uplink-mbe-docs-table-wrap">
			<table class="widefat striped uplink-mbe-docs-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Attribute', 'media-bridge-for-etch' ); ?></th><th scope="col"><?php esc_html_e( 'Default', 'media-bridge-for-etch' ); ?></th><th scope="col"><?php esc_html_e( 'Description', 'media-bridge-for-etch' ); ?></th></tr></thead>
				<tbody><?php foreach ( $rows as $row ) : ?><tr><th scope="row"><code><?php echo esc_html( $row[0] ); ?></code></th><td><code><?php echo esc_html( $row[1] ); ?></code></td><td><?php echo esc_html( $row[2] ); ?></td></tr><?php endforeach; ?></tbody>
			</table>
		</div>
		<?php
	}

	private function notices(): void {
		if ( filter_input( INPUT_GET, 'uplink_mbe_reconciled', FILTER_VALIDATE_BOOLEAN ) ) {
			$created     = absint( filter_input( INPUT_GET, 'created', FILTER_SANITIZE_NUMBER_INT ) );
			$mapped      = absint( filter_input( INPUT_GET, 'mapped', FILTER_SANITIZE_NUMBER_INT ) );
			$attachments = absint( filter_input( INPUT_GET, 'attachments', FILTER_SANITIZE_NUMBER_INT ) );
			$errors      = absint( filter_input( INPUT_GET, 'errors', FILTER_SANITIZE_NUMBER_INT ) );

			/* translators: 1: folders created, 2: folders mapped, 3: attachments processed, 4: errors. */
			$message = sprintf( __( 'Reconciliation complete: %1$d created, %2$d mapped, %3$d attachments processed, %4$d errors.', 'media-bridge-for-etch' ), $created, $mapped, $attachments, $errors );
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
		}
		if ( filter_input( INPUT_GET, 'uplink_mbe_error', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The selected providers are not both available.', 'media-bridge-for-etch' ) . '</p></div>';
		}
		if ( filter_input( INPUT_GET, 'uplink_mbe_log_cleared', FILTER_VALIDATE_BOOLEAN ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Synchronization history cleared.', 'media-bridge-for-etch' ) . '</p></div>';
		}
	}

	private function conflict_label( string $mode, string $external ): string {
		return match ( $mode ) {
			'etch'     => __( 'Etch always wins', 'media-bridge-for-etch' ),
			'external' => sprintf(
				/* translators: %s is the name of the selected media folder provider. */
				__( '%s always wins', 'media-bridge-for-etch' ),
				$external
			),
			default    => __( 'Most recent change wins', 'media-bridge-for-etch' ),
		};
	}

	private function page_url(): string {
		return admin_url( 'upload.php?page=media-bridge-for-etch' );
	}

	private function accessible_color( mixed $value, string $against, string $fallback, float $minimum_ratio = 4.5 ): string {
		$color      = sanitize_hex_color( (string) $value );
		$background = sanitize_hex_color( $against );
		if ( ! $color || ! $background || $this->contrast_ratio( $color, $background ) < $minimum_ratio ) {
			return $fallback;
		}
		return $color;
	}

	private function contrast_ratio( string $first, string $second ): float {
		$first_luminance  = $this->relative_luminance( $first );
		$second_luminance = $this->relative_luminance( $second );
		$light            = max( $first_luminance, $second_luminance );
		$dark             = min( $first_luminance, $second_luminance );
		return ( $light + 0.05 ) / ( $dark + 0.05 );
	}

	private function relative_luminance( string $color ): float {
		$channels = array(
			hexdec( substr( $color, 1, 2 ) ) / 255,
			hexdec( substr( $color, 3, 2 ) ) / 255,
			hexdec( substr( $color, 5, 2 ) ) / 255,
		);
		$channels = array_map(
			static fn( float $channel ): float => $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4,
			$channels
		);
		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}
}
