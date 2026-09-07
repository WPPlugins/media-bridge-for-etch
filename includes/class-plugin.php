<?php
namespace UplinkPress\MediaBridgeForEtch;

use UplinkPress\MediaBridgeForEtch\Providers\Etch_Provider;
use UplinkPress\MediaBridgeForEtch\Providers\HappyFiles_Provider;
use UplinkPress\MediaBridgeForEtch\Providers\Wicked_Provider;

final class Plugin {
	private const SETTINGS_OPTION = 'uplink_mbe_settings';
	private const LOG_OPTION      = 'uplink_mbe_sync_log';

	private static ?self $instance = null;
	private array $providers = array();
	private ?Sync_Engine $engine = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function bootstrap(): void {
		if ( ! self::etch_is_active() ) {
			if ( is_admin() ) {
				add_action( 'admin_notices', array( self::class, 'dependency_notice' ) );
			}
			return;
		}
		self::instance();
	}

	public static function activate(): void {
		if ( ! self::etch_is_active() ) {
			wp_die(
				esc_html__( 'Uplink Media Bridge for Etch requires the Etch plugin to be installed and active.', 'media-bridge-for-etch' ),
				esc_html__( 'Etch is required', 'media-bridge-for-etch' ),
				array( 'back_link' => true )
			);
		}
		self::migrate_options();
	}

	public static function dependency_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Uplink Media Bridge for Etch is inactive because the required Etch plugin is not active.', 'media-bridge-for-etch' ); ?></p></div>
		<?php
	}

	private static function etch_is_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'etch/etch.php' );
	}

	private function __construct() {
		self::migrate_options();
		$this->providers = array(
			'etch'       => new Etch_Provider(),
			'wicked'     => new Wicked_Provider(),
			'happyfiles' => new HappyFiles_Provider(),
		);
		if ( ! empty( self::settings()['collection_gallery'] ) ) {
			new Collection_Gallery( $this->providers['etch'] );
		}
		if ( ! empty( self::settings()['exif_dynamic_data'] ) ) {
			new Etch_Dynamic_Data();
		}
		new Native_Media_Library( $this->providers['etch'], is_admin() );
		add_action( 'init', array( $this, 'boot' ), 100 );
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'command_palette_assets' ), 20 );
			new Admin( $this );
			if ( is_multisite() ) {
				new Network_Admin();
			}
		}
	}

	/**
	 * Add searchable shortcuts for the two plugin screens to the wp-admin
	 * Command Palette. The command names intentionally match the commands
	 * WordPress generates from the Media submenu, enriching those entries
	 * instead of displaying duplicates.
	 */
	public function command_palette_assets(): void {
		$settings = self::settings();
		$commands = array();

		if ( 'native' === $settings['provider'] && current_user_can( 'upload_files' ) ) {
			$manager_label = trim( (string) ( $settings['manager_label'] ?? '' ) );
			if ( '' === $manager_label ) {
				$manager_label = __( 'Etch Collections', 'media-bridge-for-etch' );
			}
			$commands[] = array(
				'name'        => 'upload.php-etch-collections',
				/* translators: %s is the administrator-defined media manager label. */
				'label'       => sprintf( __( 'Go to: Media > %s', 'media-bridge-for-etch' ), $manager_label ),
				'searchLabel' => sprintf( '%s Etch Etch Collections media manager', $manager_label ),
				'keywords'    => array( 'Etch', 'Etch Collections', 'media', 'manager', $manager_label ),
				'url'         => admin_url( 'upload.php?page=etch-collections' ),
			);

			if ( ! empty( $settings['default_media_screen'] ) ) {
				$commands[] = array(
					'name'        => 'upload.php',
					'label'       => __( 'Go to: Media', 'media-bridge-for-etch' ),
					'searchLabel' => __( 'Media', 'media-bridge-for-etch' ),
					'keywords'    => array( 'media' ),
					'url'         => admin_url( 'upload.php?page=etch-collections' ),
				);
			}
		}

		if ( current_user_can( 'manage_options' ) ) {
			$commands[] = array(
				'name'        => 'upload.php-media-bridge-for-etch',
				'label'       => __( 'Go to: Media > Media Bridge', 'media-bridge-for-etch' ),
				'searchLabel' => __( 'Uplink Media Bridge for Etch settings', 'media-bridge-for-etch' ),
				'keywords'    => array( 'Etch', 'Media Bridge', 'settings', 'synchronization' ),
				'url'         => admin_url( 'upload.php?page=media-bridge-for-etch' ),
			);
		}

		if ( ! $commands ) {
			return;
		}

		wp_enqueue_script(
			'uplink-mbe-command-palette',
			UPLINK_MBE_URL . 'assets/command-palette.js',
			array( 'wp-core-commands', 'wp-data', 'wp-dom-ready' ),
			UPLINK_MBE_ASSET_VERSION,
			true
		);
		wp_localize_script(
			'uplink-mbe-command-palette',
			'uplinkMbeCommandPalette',
			array( 'commands' => $commands )
		);
	}

	public function boot(): void {
		$settings = self::settings();
		if ( 'native' === $settings['provider'] || empty( $settings['enabled'] ) ) {
			return;
		}
		$external = $this->providers[ $settings['provider'] ] ?? null;
		if ( ! $external || ! $this->providers['etch']->is_available() || ! $external->is_available() ) {
			return;
		}
		$this->engine = new Sync_Engine( $this->providers['etch'], $external );
		$this->engine->register_hooks();
	}

	public function providers(): array {
		return $this->providers;
	}

	public function engine(): ?Sync_Engine {
		if ( ! $this->engine ) {
			$settings = self::settings();
			if ( 'native' === $settings['provider'] ) {
				return null;
			}
			$external = $this->providers[ $settings['provider'] ] ?? null;
			if ( $external && $this->providers['etch']->is_available() && $external->is_available() ) {
				$this->engine = new Sync_Engine( $this->providers['etch'], $external );
			}
		}
		return $this->engine;
	}

	public static function defaults(): array {
		return array(
			'enabled'          => 1,
			'provider'         => 'native',
			'conflict_mode'    => 'latest',
			'sync_deletions'   => 0,
			'native_pagination' => 0,
			'parent_count_display' => 'direct',
			'appearance'       => 'auto',
			'light_accent'     => '#2271b1',
			'light_accent_icon' => '#ffffff',
			'dark_accent'      => '#72aee6',
			'dark_accent_icon' => '#1d2327',
			'dark_background'  => '#171a1d',
			'dark_surface'     => '#23272b',
			'manager_label'    => 'Etch Collections',
			'default_media_screen' => 0,
			'collection_gallery' => 1,
			'exif_dynamic_data' => 1,
			'exif_gps'         => 0,
			'delete_data_on_deactivation' => 0,
			'delete_data_on_uninstall' => 0,
			'deep_folder_mode' => 'nearest_parent',
		);
	}

	public static function settings(): array {
		$saved = get_option( self::SETTINGS_OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	private static function migrate_options(): void {
		$legacy_settings_option = 'mbe' . '_settings';
		$legacy_log_option      = 'mbe' . '_sync_log';

		if ( false === get_option( self::SETTINGS_OPTION, false ) ) {
			$legacy_settings = get_option( $legacy_settings_option, false );
			add_option( self::SETTINGS_OPTION, is_array( $legacy_settings ) ? $legacy_settings : self::defaults(), '', false );
		}

		if ( false === get_option( self::LOG_OPTION, false ) ) {
			$legacy_log = get_option( $legacy_log_option, false );
			if ( is_array( $legacy_log ) ) {
				add_option( self::LOG_OPTION, $legacy_log, '', false );
			}
		}
	}
}
