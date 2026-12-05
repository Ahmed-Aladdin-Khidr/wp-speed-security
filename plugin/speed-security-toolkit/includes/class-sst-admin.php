<?php
defined( 'ABSPATH' ) || exit;

final class SST_Admin {
	const SLUG = 'speed-security';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_sst_recommended', array( __CLASS__, 'apply_recommended' ) );
		add_action( 'admin_post_sst_scan', array( __CLASS__, 'do_scan' ) );
		add_action( 'wp_ajax_sst_save_scan', array( __CLASS__, 'save_scan' ) );
		add_action( 'admin_notices', array( __CLASS__, 'welcome' ) );
		add_action( 'update_option_' . SST_Plugin::OPT, array( __CLASS__, 'log_change' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SST_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	public static function menu(): void {
		add_menu_page( 'Speed & Security', 'Speed & Security', 'manage_options', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-shield-alt', 81 );
	}

	public static function assets( string $hook ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sst-admin', SST_URL . 'assets/admin.css', array(), SST_VERSION );
		wp_enqueue_script( 'sst-admin', SST_URL . 'assets/admin.js', array(), SST_VERSION, true );
		wp_localize_script(
			'sst-admin',
			'SST',
			array(
				'home'  => home_url( '/' ),
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'sst_save_scan' ),
			)
		);
	}

	public static function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Dashboard</a>' );
		return $links;
	}

	public static function register(): void {
		register_setting(
			'sst',
			SST_Plugin::OPT,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $in ): array {
		$out = array();
		foreach ( array_keys( SST_Plugin::features() ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		return $out;
	}

	public static function log_change( $old, $new ): void {
		$on = array();
		foreach ( SST_Plugin::features() as $k => $f ) {
			if ( ! empty( $new[ $k ] ) ) {
				$on[] = $k;
			}
		}
		SST_Log::add( 'settings', count( $on ) . ' of ' . count( SST_Plugin::features() ) . ' switches on' );
	}

	public static function apply_recommended(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'sst_recommended' );
		$opts = array();
		foreach ( SST_Plugin::features() as $k => $f ) {
			$opts[ $k ] = (int) $f[2];
		}
		update_option( SST_Plugin::OPT, $opts );
		wp_safe_redirect( self::url( array( 'sst_msg' => 'recommended' ) ) );
		exit;
	}

	public static function do_scan(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'sst_scan' );
		SST_Scan::run();
		wp_safe_redirect( self::url( array( 'sst_msg' => 'scanned' ) ) . '#sst-check' );
		exit;
	}

	public static function save_scan(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'sst_save_scan' );
		wp_send_json_success( SST_Scan::save_from_browser( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	public static function welcome(): void {
		if ( ! get_transient( 'sst_welcome' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( 'sst_welcome' );
		printf(
			'<div class="notice notice-success is-dismissible"><p><strong>Speed &amp; Security is active.</strong> Safe defaults are on. <a href="%s">Open the dashboard</a> to see your scores and run a page check.</p></div>',
			esc_url( self::url() )
		);
	}

	/** Checks the plugin cannot switch on its own, with how to fix each one. */
	public static function audit(): array {
		return array(
			array(
				'label' => 'Site uses HTTPS',
				'ok'    => str_starts_with( home_url(), 'https://' ),
				'fix'   => 'Install an SSL certificate, then change both URLs in Settings → General to https://.',
			),
			array(
				'label' => 'Theme and plugin file editor disabled',
				'ok'    => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
				'fix'   => "Add define( 'DISALLOW_FILE_EDIT', true ); to wp-config.php.",
			),
			array(
				'label' => 'Errors are not shown to visitors',
				'ok'    => ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ),
				'fix'   => "Set WP_DEBUG_DISPLAY to false in wp-config.php and log errors to a file instead.",
			),
			array(
				'label' => 'No account named "admin"',
				'ok'    => ! username_exists( 'admin' ),
				'fix'   => 'Create a new administrator with another name, then delete "admin" and give its posts to the new user.',
			),
			array(
				'label' => 'PHP 8.1 or newer',
				'ok'    => version_compare( PHP_VERSION, '8.1', '>=' ),
				'fix'   => 'Choose a newer PHP version in your hosting control panel.',
			),
			array(
				'label' => 'Everything is up to date',
				'ok'    => self::updates_pending() === 0,
				'fix'   => 'Go to Dashboard → Updates and update WordPress, plugins and themes.',
			),
		);
	}

	private static function updates_pending(): int {
		$n = 0;
		foreach ( array( 'update_plugins', 'update_themes' ) as $t ) {
			$u  = get_site_transient( $t );
			$n += ( is_object( $u ) && ! empty( $u->response ) ) ? count( $u->response ) : 0;
		}
		$core = get_site_transient( 'update_core' );
		if ( is_object( $core ) && ! empty( $core->updates ) && 'upgrade' === ( $core->updates[0]->response ?? '' ) ) {
			++$n;
		}
		return $n;
	}

	private static function ring( int $score, string $label ): string {
		$tone = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
		return sprintf(
			'<div class="sst-ring sst-%1$s" style="--p:%2$d"><div class="sst-ring__in"><strong>%2$d</strong><span>%3$s</span></div></div>',
			esc_attr( $tone ),
			$score,
			esc_html( $label )
		);
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$speed = SST_Plugin::score( 'speed' );
		$sec   = SST_Plugin::score( 'security' );
		$week  = SST_Log::week_counts();
		$msg   = isset( $_GET['sst_msg'] ) ? sanitize_key( $_GET['sst_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap sst">
			<header class="sst-head">
				<div>
					<h1>Speed &amp; Security</h1>
					<p class="sst-sub">Safe switches for a faster, harder-to-attack WordPress site. Every change can be undone.</p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sst_recommended">
					<?php wp_nonce_field( 'sst_recommended' ); ?>
					<button class="button button-primary button-hero">Apply recommended setup</button>
				</form>
			</header>

			<?php if ( 'recommended' === $msg ) : ?>
				<div class="notice notice-success"><p>Recommended setup applied.</p></div>
			<?php elseif ( 'scanned' === $msg ) : ?>
				<div class="notice notice-info"><p>Page check finished. Results are below.</p></div>
			<?php endif; ?>

			<section class="sst-overview">
				<div class="sst-card sst-scores">
					<?php echo self::ring( $speed, 'Speed' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::ring( $sec, 'Security' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
				<div class="sst-card sst-stats">
					<h2>Last 7 days</h2>
					<ul>
						<li><strong><?php echo (int) ( $week['login_failed'] ?? 0 ); ?></strong><span>failed logins</span></li>
						<li><strong><?php echo (int) ( $week['lockout'] ?? 0 ); ?></strong><span>IPs locked out</span></li>
						<li><strong><?php echo (int) ( $week['author_scan'] ?? 0 ); ?></strong><span>username scans blocked</span></li>
						<li><strong><?php echo (int) ( $week['xmlrpc'] ?? 0 ); ?></strong><span>XML-RPC calls refused</span></li>
					</ul>
				</div>
			</section>

			<form method="post" action="options.php" class="sst-switches">
				<?php settings_fields( 'sst' ); ?>
				<?php foreach ( array( 'speed' => 'Speed', 'security' => 'Security' ) as $group => $title ) : ?>
					<div class="sst-card">
						<h2><?php echo esc_html( $title ); ?></h2>
						<?php
						foreach ( SST_Plugin::features() as $k => $f ) :
							if ( $f[1] !== $group ) {
								continue;
							}
							$id = 'sst-' . $k;
							?>
							<div class="sst-switch">
								<div>
									<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $f[0] ); ?></strong>
									<?php if ( $f[2] ) : ?><em class="sst-tag">Recommended</em><?php endif; ?></label>
									<p><?php echo esc_html( $f[3] ); ?></p>
								</div>
								<label class="sst-toggle">
									<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( SST_Plugin::OPT . '[' . $k . ']' ); ?>" value="1" <?php checked( SST_Plugin::on( $k ) ); ?>>
									<span aria-hidden="true"></span>
								</label>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
				<p class="sst-save"><?php submit_button( 'Save changes', 'primary', 'submit', false ); ?></p>
			</form>

			<section class="sst-card" id="sst-check">
				<div class="sst-row">
					<h2>Home page check</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="sst_scan">
						<?php wp_nonce_field( 'sst_scan' ); ?>
						<button class="button" id="sst-run-check">Run check</button>
					</form>
				</div>
				<?php self::scan_panel(); ?>
			</section>

			<section class="sst-card">
				<h2>Hardening checklist</h2>
				<ul class="sst-audit">
					<?php foreach ( self::audit() as $row ) : ?>
						<li class="<?php echo $row['ok'] ? 'is-ok' : 'is-warn'; ?>">
							<span class="sst-dot" aria-hidden="true"></span>
							<div><strong><?php echo esc_html( $row['label'] ); ?></strong>
							<?php if ( ! $row['ok'] ) : ?><p><?php echo esc_html( $row['fix'] ); ?></p><?php endif; ?></div>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>

			<section class="sst-card">
				<h2>Activity</h2>
				<?php self::log_table(); ?>
			</section>
		</div>
		<?php
	}

	private static function scan_panel(): void {
		$s = SST_Scan::last();
		if ( ! $s ) {
			echo '<p class="sst-muted">Not run yet. The check loads your home page from the server and counts what a browser has to download.</p>';
			return;
		}
		$when = human_time_diff( (int) $s['time'] ) . ' ago';
		if ( empty( $s['ok'] ) ) {
			$why = 'Could not load the home page: ' . ( $s['error'] ?? 'HTTP ' . (int) ( $s['code'] ?? 0 ) ) . '. If the site opens fine in your browser, your host may block pages from loading themselves; run the check again with JavaScript on.';
			printf( '<p class="sst-muted">%s (%s)</p>', esc_html( $why ), esc_html( $when ) );
			return;
		}
		$items = array(
			array( 'Response time', $s['ms'] . ' ms', $s['ms'] < 800 ),
			array( 'HTML size', $s['kb'] . ' KB', $s['kb'] < 100 ),
			array( 'Script files', $s['scripts'], $s['scripts'] <= 10 ),
			array( 'Stylesheets', $s['styles'], $s['styles'] <= 8 ),
			array( 'Images without size', $s['no_dims'] . ' of ' . $s['images'], 0 === $s['no_dims'] ),
			array( 'First image lazy-loaded', $s['first_lazy'] ? 'Yes' : 'No', ! $s['first_lazy'] ),
			array( 'Emoji script', $s['emoji'] ? 'Loaded' : 'Removed', ! $s['emoji'] ),
			array( 'Version in source', $s['version'] ? 'Visible' : 'Hidden', ! $s['version'] ),
			array( 'Security headers', $s['miss_hdrs'] ? count( $s['miss_hdrs'] ) . ' missing' : 'All sent', ! $s['miss_hdrs'] ),
		);
		echo '<div class="sst-metrics">';
		foreach ( $items as $i ) {
			printf(
				'<div class="sst-metric %s"><span>%s</span><strong>%s</strong></div>',
				$i[2] ? 'is-ok' : 'is-warn',
				esc_html( $i[0] ),
				esc_html( (string) $i[1] )
			);
		}
		echo '</div>';
		$how = array(
			'browser'         => 'from your browser, as a first-time visitor (no login cookies)',
			'browser_cookies' => 'from your browser with your cookies, because the host shows first-time visitors a bot check (admin bar scripts are counted)',
		)[ $s['source'] ?? '' ] ?? 'from the server';
		printf( '<p class="sst-muted">Checked %s, %s. For full timings such as LCP, run Lighthouse.</p>', esc_html( $when ), esc_html( $how ) );
	}

	private static function log_table(): void {
		$rows = SST_Log::recent( 15 );
		if ( ! $rows ) {
			echo '<p class="sst-muted">Nothing yet. Blocked logins, scans and setting changes will show here.</p>';
			return;
		}
		$labels = SST_Log::labels();
		echo '<table class="widefat striped sst-log"><thead><tr><th>When</th><th>Event</th><th>IP</th><th>Detail</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			printf(
				'<tr><td>%s</td><td><span class="sst-ev sst-ev--%s">%s</span></td><td>%s</td><td>%s</td></tr>',
				esc_html( human_time_diff( strtotime( $r->created . ' UTC' ) ) . ' ago' ),
				esc_attr( $r->type ),
				esc_html( $labels[ $r->type ] ?? $r->type ),
				esc_html( $r->ip ),
				esc_html( $r->detail )
			);
		}
		echo '</tbody></table>';
	}
}
