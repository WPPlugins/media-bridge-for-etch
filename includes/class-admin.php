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
			__( 'Media Bridge for Etch', 'media-bridge-for-etch' ),
			__( 'Media Bridge', 'media-bridge-for-etch' ),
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
		$manager_label = sanitize_text_field( $input['manager_label'] ?? '' );
		if ( '' === trim( $manager_label ) ) {
			$manager_label = 'Etch Collections';
		}
		return array(
			'enabled'          => empty( $input['enabled'] ) ? 0 : 1,
			'provider'         => $provider,
			'conflict_mode'    => $mode,
			'sync_deletions'   => empty( $input['sync_deletions'] ) ? 0 : 1,
			'native_pagination' => empty( $input['native_pagination'] ) ? 0 : 1,
			'appearance'       => $appearance,
			'manager_label'    => $manager_label,
			'default_media_screen' => empty( $input['default_media_screen'] ) ? 0 : 1,
			'deep_folder_mode' => 'nearest_parent',
		);
	}

	public function assets( string $hook ): void {
		if ( 'media_page_media-bridge-for-etch' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'uplink-mbe-admin', UPLINK_MBE_URL . 'assets/admin.css', array(), UPLINK_MBE_VERSION );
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
		?>
		<div class="wrap uplink-mbe-wrap">
			<h1><?php esc_html_e( 'Media Bridge for Etch', 'media-bridge-for-etch' ); ?></h1>
			<p class="uplink-mbe-intro"><?php esc_html_e( 'Manage Etch Collections directly in WordPress, or synchronize them with a supported media folder plugin.', 'media-bridge-for-etch' ); ?></p>

			<?php $this->notices(); ?>

			<div class="uplink-mbe-grid">
				<section class="uplink-mbe-card uplink-mbe-status-card">
					<div>
						<span class="uplink-mbe-eyebrow"><?php esc_html_e( 'Bridge status', 'media-bridge-for-etch' ); ?></span>
						<h2><?php echo $connected ? ( $native ? esc_html__( 'Ready', 'media-bridge-for-etch' ) : esc_html__( 'Connected', 'media-bridge-for-etch' ) ) : esc_html__( 'Needs attention', 'media-bridge-for-etch' ); ?></h2>
					</div>
					<span class="uplink-mbe-status <?php echo $connected ? 'is-connected' : 'is-disconnected'; ?>" role="status" aria-live="polite"><?php echo $connected ? esc_html__( 'Active', 'media-bridge-for-etch' ) : esc_html__( 'Inactive', 'media-bridge-for-etch' ); ?></span>
					<dl class="uplink-mbe-stats">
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

				<section class="uplink-mbe-card">
					<h2><?php esc_html_e( 'Media organization mode', 'media-bridge-for-etch' ); ?></h2>
					<form action="options.php" method="post">
						<?php settings_fields( 'uplink_mbe_settings_group' ); ?>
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
						<label for="uplink-mbe-manager-label"><?php esc_html_e( 'Media manager label', 'media-bridge-for-etch' ); ?></label>
						<input type="text" class="regular-text" id="uplink-mbe-manager-label" name="uplink_mbe_settings[manager_label]" value="<?php echo esc_attr( $settings['manager_label'] ); ?>" maxlength="80">
						<p class="description"><?php esc_html_e( 'Changes the client-facing Media menu, page title, information popup, and media-selection tab. The default is Etch Collections.', 'media-bridge-for-etch' ); ?></p>
						<?php if ( $native ) : ?>
							<input type="hidden" name="uplink_mbe_settings[default_media_screen]" value="0">
							<label class="uplink-mbe-toggle"><input type="checkbox" name="uplink_mbe_settings[default_media_screen]" value="1" <?php checked( $settings['default_media_screen'] ); ?>><span><?php
								/* translators: %s is the administrator-defined media manager label. */
								printf( esc_html__( 'Make %s the default Media screen', 'media-bridge-for-etch' ), esc_html( $settings['manager_label'] ) );
							?></span></label>
							<p class="description"><?php esc_html_e( 'Changes the Media menu destination and hides its Library submenu link. The legacy WordPress media library remains available through direct links and is not disabled.', 'media-bridge-for-etch' ); ?></p>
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
					</form>
				</section>
			</div>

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
}
