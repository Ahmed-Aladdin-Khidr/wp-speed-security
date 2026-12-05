<?php
/**
 * wp-admin: Enquiries menu with unseen badge, list columns, filters, search, bulk actions, detail meta boxes, settings.
 */

defined( 'ABSPATH' ) || exit;

final class Bloom_Admin {
	const CPT    = Bloom_Enquiries::CPT;
	const SCREEN = 'edit-bloom_enquiry';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'css' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_' . self::SCREEN . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'type_filter' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'query' ) );
		add_filter( 'posts_search', array( __CLASS__, 'search' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-' . self::SCREEN, array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-' . self::SCREEN, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_bloom_enquiry_status', array( __CLASS__, 'row_status' ) );
		add_action( 'add_meta_boxes_' . self::CPT, array( __CLASS__, 'boxes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'mark_seen' ), 1 ); // Before the menu builds the badge.
		add_filter( 'views_' . self::SCREEN, static function ( array $v ): array {
			unset( $v['mine'] );
			return $v;
		} );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_status' ), 10, 2 );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save_notes' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'no_states' ), 10, 2 );
	}

	public static function flush(): void {
		Bloom_Enquiries::flush_badge();
	}

	public static function menu(): void {
		$n     = Bloom_Enquiries::unseen();
		$badge = $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . number_format_i18n( $n ) . '</span></span>' : '';
		$slug  = 'edit.php?post_type=' . self::CPT;
		add_menu_page( __( 'Enquiries', 'bloom-demo' ), __( 'Enquiries', 'bloom-demo' ) . $badge, 'edit_posts', $slug, '', 'dashicons-email-alt', 26 );
		add_submenu_page( $slug, __( 'All enquiries', 'bloom-demo' ), __( 'All enquiries', 'bloom-demo' ), 'edit_posts', $slug );
		add_submenu_page( $slug, __( 'Enquiry settings', 'bloom-demo' ), __( 'Settings', 'bloom-demo' ), 'manage_options', 'bloom-enquiry-settings', array( __CLASS__, 'settings_page' ) );
	}

	public static function parent_file( $file ) {
		$s = get_current_screen();
		return ( $s && self::CPT === $s->post_type ) ? 'edit.php?post_type=' . self::CPT : $file;
	}

	public static function css( string $hook ): void {
		$s = get_current_screen();
		if ( $s && ( self::CPT === $s->post_type || str_contains( $hook, 'bloom-enquiry-settings' ) ) ) {
			wp_enqueue_style( 'bloom-admin', plugins_url( 'assets/admin.css', BLOOM_DEMO_FILE ), array(), BLOOM_DEMO_VERSION );
		}
	}

	/* ---------- List ---------- */

	public static function columns( array $c ): array {
		return array(
			'cb'       => $c['cb'],
			'br_ref'   => __( 'Ref', 'bloom-demo' ),
			'br_type'  => __( 'Type', 'bloom-demo' ),
			'br_from'  => __( 'From', 'bloom-demo' ),
			'br_sum'   => __( 'Summary', 'bloom-demo' ),
			'br_wdate' => __( 'Workshop date', 'bloom-demo' ),
			'br_stat'  => __( 'Status', 'bloom-demo' ),
			'br_recv'  => __( 'Received', 'bloom-demo' ),
		);
	}

	public static function status_pill( string $status ): string {
		$obj = get_post_status_object( $status );
		$lab = $obj ? $obj->label : $status;
		return '<span class="br-pill br-pill--' . esc_attr( str_replace( 'br_', '', $status ) ) . '">' . esc_html( $lab ) . '</span>';
	}

	public static function column( string $col, int $id ): void {
		$m    = static fn( string $k ) => (string) get_post_meta( $id, $k, true );
		$seen = '1' === $m( '_br_seen' );
		switch ( $col ) {
			case 'br_ref':
				$ref = $m( '_br_ref' ) ?: get_the_title( $id );
				$txt = esc_html( $ref ) . ( $seen ? '' : '<span class="screen-reader-text"> ' . esc_html__( 'Unseen', 'bloom-demo' ) . '</span>' );
				echo '<a class="row-title' . ( $seen ? '' : ' br-unseen' ) . '" href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . $txt . '</a>'; // phpcs:ignore -- escaped.
				break;
			case 'br_type':
				echo esc_html( 'booking' === $m( '_br_type' ) ? __( 'Booking', 'bloom-demo' ) : __( 'Message', 'bloom-demo' ) );
				break;
			case 'br_from':
				echo esc_html( $m( '_br_name' ) ) . '<br><span class="br-muted">' . esc_html( $m( '_br_email' ) ) . '</span>';
				break;
			case 'br_sum':
				if ( 'booking' === $m( '_br_type' ) ) {
					$w = Bloom_Workshops::get( $m( '_br_workshop' ) );
					echo esc_html( ( $w ? $w['title'] : $m( '_br_workshop' ) ) . ', ' . sprintf( _n( '%d seat', '%d seats', (int) $m( '_br_seats' ), 'bloom-demo' ), (int) $m( '_br_seats' ) ) );
				} else {
					echo '&ldquo;' . esc_html( $m( '_br_subject' ) ) . '&rdquo;';
				}
				break;
			case 'br_wdate':
				echo $m( '_br_date' ) ? esc_html( Bloom_Workshops::date_label( $m( '_br_workshop' ), $m( '_br_date' ), false ) ) : '&ndash;';
				break;
			case 'br_stat':
				echo self::status_pill( get_post_status( $id ) ); // phpcs:ignore -- escaped.
				break;
			case 'br_recv':
				$t = get_post_time( 'U', true, $id );
				echo '<time datetime="' . esc_attr( get_post_time( 'c', true, $id ) ) . '" title="' . esc_attr( get_the_date( 'j M Y H:i', $id ) ) . '">' . esc_html( sprintf( __( '%s ago', 'bloom-demo' ), human_time_diff( (int) $t ) ) ) . '</time>';
				break;
		}
	}

	public static function sortable( array $c ): array {
		$c['br_ref']   = 'ID';
		$c['br_recv']  = 'date';
		$c['br_wdate'] = 'br_wdate';
		return $c;
	}

	public static function type_filter( string $post_type ): void {
		if ( self::CPT !== $post_type ) {
			return;
		}
		$cur = isset( $_GET['br_type'] ) ? sanitize_key( wp_unslash( $_GET['br_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<label class="screen-reader-text" for="br-type-filter">' . esc_html__( 'Filter by type', 'bloom-demo' ) . '</label><select name="br_type" id="br-type-filter"><option value="">' . esc_html__( 'Type: All', 'bloom-demo' ) . '</option>';
		foreach ( array( 'booking' => __( 'Bookings', 'bloom-demo' ), 'message' => __( 'Messages', 'bloom-demo' ) ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
	}

	public static function query( WP_Query $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || self::CPT !== $q->get( 'post_type' ) ) {
			return;
		}
		$type = isset( $_GET['br_type'] ) ? sanitize_key( wp_unslash( $_GET['br_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $type, array( 'booking', 'message' ), true ) ) {
			$q->set( 'meta_query', array( array( 'key' => '_br_type', 'value' => $type ) ) );
		}
		if ( 'br_wdate' === $q->get( 'orderby' ) ) {
			$q->set( 'meta_key', '_br_date' );
			$q->set( 'orderby', 'meta_value' );
		}
	}

	/** Search also covers reference, name and email meta. */
	public static function search( string $search, WP_Query $q ): string {
		global $wpdb;
		if ( ! is_admin() || ! $q->is_main_query() || self::CPT !== $q->get( 'post_type' ) || '' === (string) $q->get( 's' ) ) {
			return $search;
		}
		$like = '%' . $wpdb->esc_like( (string) $q->get( 's' ) ) . '%';
		$sub  = $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_br_ref','_br_name','_br_email') AND meta_value LIKE %s", $like );
		$core = $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s", $like, $like );
		return " AND ( {$core} OR {$wpdb->posts}.ID IN ( {$sub} ) ) ";
	}

	public static function row_actions( array $a, WP_Post $p ): array {
		if ( self::CPT !== $p->post_type ) {
			return $a;
		}
		$out = array( 'view' => '<a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html__( 'View', 'bloom-demo' ) . '</a>' );
		if ( 'trash' !== $p->post_status && 'br_done' !== $p->post_status && current_user_can( 'edit_post', $p->ID ) ) {
			$url             = wp_nonce_url( admin_url( 'admin-post.php?action=bloom_enquiry_status&status=br_done&post=' . $p->ID ), 'bloom_status_' . $p->ID );
			$out['br_done']  = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Mark done', 'bloom-demo' ) . '</a>';
		}
		foreach ( array( 'trash', 'untrash', 'delete' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$out[ $k ] = $a[ $k ];
			}
		}
		return $out;
	}

	public static function bulk_actions( array $a ): array {
		unset( $a['edit'] );
		return array( 'br_progress' => __( 'Mark in progress', 'bloom-demo' ), 'br_done' => __( 'Mark done', 'bloom-demo' ) ) + $a;
	}

	private static function set_status( int $id, string $status ): bool {
		if ( ! in_array( $status, Bloom_Enquiries::STATUSES, true ) || self::CPT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		wp_update_post( array( 'ID' => $id, 'post_status' => $status ) );
		return true;
	}

	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		if ( ! in_array( $action, array( 'br_progress', 'br_done' ), true ) ) {
			return $redirect;
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$n += self::set_status( (int) $id, $action ) ? 1 : 0;
		}
		return add_query_arg( 'br_updated', $n, $redirect );
	}

	public static function row_status(): void {
		$id     = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		check_admin_referer( 'bloom_status_' . $id );
		self::set_status( $id, $status );
		wp_safe_redirect( add_query_arg( 'br_updated', 1, admin_url( 'edit.php?post_type=' . self::CPT ) ) );
		exit;
	}

	public static function notices(): void {
		$s = get_current_screen();
		if ( $s && self::SCREEN === $s->id && isset( $_GET['br_updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n = absint( $_GET['br_updated'] ); // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d enquiry updated.', '%d enquiries updated.', $n, 'bloom-demo' ), $n ) ) . '</p></div>';
		}
	}

	public static function no_states( array $states, WP_Post $p ): array {
		return self::CPT === $p->post_type ? array() : $states;
	}

	/* ---------- Detail ---------- */

	public static function mark_seen(): void {
		global $pagenow;
		if ( 'post.php' !== $pagenow || 'edit' !== ( $_GET['action'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id && self::CPT === get_post_type( $id ) && current_user_can( 'edit_post', $id ) && '1' !== (string) get_post_meta( $id, '_br_seen', true ) ) {
			update_post_meta( $id, '_br_seen', 1 );
			Bloom_Enquiries::flush_badge();
		}
	}

	public static function boxes( WP_Post $p ): void {
		remove_meta_box( 'submitdiv', self::CPT, 'side' );
		remove_meta_box( 'slugdiv', self::CPT, 'normal' );
		add_meta_box( 'br_details', __( 'Details', 'bloom-demo' ), array( __CLASS__, 'box_details' ), self::CPT, 'normal', 'high' );
		add_meta_box( 'br_internal', __( 'Internal notes', 'bloom-demo' ), array( __CLASS__, 'box_notes' ), self::CPT, 'normal', 'default' );
		add_meta_box( 'br_status', __( 'Status', 'bloom-demo' ), array( __CLASS__, 'box_status' ), self::CPT, 'side', 'high' );
		add_meta_box( 'br_actions', __( 'Actions', 'bloom-demo' ), array( __CLASS__, 'box_actions' ), self::CPT, 'side', 'default' );
		add_meta_box( 'br_meta', __( 'Meta', 'bloom-demo' ), array( __CLASS__, 'box_meta' ), self::CPT, 'side', 'low' );
	}

	public static function box_details( WP_Post $p ): void {
		$m    = static fn( string $k ) => (string) get_post_meta( $p->ID, $k, true );
		$rows = array(
			__( 'Reference', 'bloom-demo' ) => esc_html( $m( '_br_ref' ) ),
			__( 'Type', 'bloom-demo' )      => esc_html( 'booking' === $m( '_br_type' ) ? __( 'Booking', 'bloom-demo' ) : __( 'Message', 'bloom-demo' ) ),
			__( 'Name', 'bloom-demo' )      => esc_html( $m( '_br_name' ) ),
			__( 'Email', 'bloom-demo' )     => esc_html( $m( '_br_email' ) ),
		);
		if ( 'booking' === $m( '_br_type' ) ) {
			$w = Bloom_Workshops::get( $m( '_br_workshop' ) );
			$rows += array(
				__( 'Phone', 'bloom-demo' )    => esc_html( $m( '_br_phone' ) ?: '–' ),
				__( 'Workshop', 'bloom-demo' ) => esc_html( $w ? $w['title'] : $m( '_br_workshop' ) ),
				__( 'Date', 'bloom-demo' )     => esc_html( Bloom_Workshops::date_label( $m( '_br_workshop' ), $m( '_br_date' ) ) ),
				__( 'Seats', 'bloom-demo' )    => esc_html( $m( '_br_seats' ) . ' (' . Bloom_Workshops::price( (int) $m( '_br_total_eur' ) ) . ')' ),
				__( 'Notes', 'bloom-demo' )    => nl2br( esc_html( $p->post_content ?: '–' ) ),
			);
		} else {
			$rows += array(
				__( 'Subject', 'bloom-demo' ) => esc_html( $m( '_br_subject' ) ),
				__( 'Message', 'bloom-demo' ) => nl2br( esc_html( $p->post_content ) ),
			);
		}
		echo '<table class="br-details"><tbody>';
		foreach ( $rows as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . $v . '</td></tr>'; // phpcs:ignore -- values escaped above.
		}
		echo '</tbody></table>';
		if ( $m( '_br_mail_failed' ) ) {
			echo '<p class="br-muted">' . esc_html__( 'The notification email could not be sent.', 'bloom-demo' ) . '</p>';
		}
	}

	public static function box_notes( WP_Post $p ): void {
		echo '<label class="screen-reader-text" for="br-notes-internal">' . esc_html__( 'Internal notes', 'bloom-demo' ) . '</label><textarea id="br-notes-internal" name="br_notes_internal" rows="4" class="widefat">' . esc_textarea( (string) get_post_meta( $p->ID, '_br_notes_internal', true ) ) . '</textarea>';
	}

	public static function box_status( WP_Post $p ): void {
		wp_nonce_field( 'bloom_enquiry_save', 'br_nonce' );
		echo '<label for="br-status-select" class="screen-reader-text">' . esc_html__( 'Status', 'bloom-demo' ) . '</label><select id="br-status-select" name="br_status">';
		foreach ( Bloom_Enquiries::STATUSES as $s ) {
			echo '<option value="' . esc_attr( $s ) . '"' . selected( $p->post_status, $s, false ) . '>' . esc_html( get_post_status_object( $s )->label ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Update', 'bloom-demo' ), 'primary', 'save', false );
	}

	public static function box_actions( WP_Post $p ): void {
		$email = (string) get_post_meta( $p->ID, '_br_email', true );
		$ref   = (string) get_post_meta( $p->ID, '_br_ref', true );
		echo '<ul class="br-actions">';
		if ( is_email( $email ) ) {
			echo '<li><a href="mailto:' . esc_attr( rawurlencode( $email ) ) . '?subject=' . esc_attr( rawurlencode( 'Re: ' . $ref ) ) . '">' . esc_html__( 'Reply by email', 'bloom-demo' ) . '</a></li>';
		}
		if ( 'br_done' !== $p->post_status ) {
			echo '<li><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bloom_enquiry_status&status=br_done&post=' . $p->ID ), 'bloom_status_' . $p->ID ) ) . '">' . esc_html__( 'Mark done', 'bloom-demo' ) . '</a></li>';
		}
		echo '<li><a class="submitdelete" href="' . esc_url( (string) get_delete_post_link( $p->ID ) ) . '">' . esc_html__( 'Move to Trash', 'bloom-demo' ) . '</a></li></ul>';
	}

	public static function box_meta( WP_Post $p ): void {
		echo '<p>' . esc_html__( 'Received', 'bloom-demo' ) . ': ' . esc_html( get_the_date( 'j M Y, H:i', $p ) ) . '<br>' . esc_html__( 'Source', 'bloom-demo' ) . ': /contact/</p>';
	}

	/** Status from our own select (core's status dropdown ignores custom statuses). */
	public static function save_status( array $data, array $raw ): array {
		if ( self::CPT !== $data['post_type'] || empty( $_POST['br_nonce'] ) || ! isset( $_POST['br_status'] ) ) {
			return $data;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['br_nonce'] ) ), 'bloom_enquiry_save' ) || ! current_user_can( 'edit_post', (int) ( $raw['ID'] ?? 0 ) ) ) {
			return $data;
		}
		$s = sanitize_key( wp_unslash( $_POST['br_status'] ) );
		if ( in_array( $s, Bloom_Enquiries::STATUSES, true ) ) {
			$data['post_status'] = $s;
		}
		return $data;
	}

	public static function save_notes( int $id ): void {
		if ( empty( $_POST['br_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['br_nonce'] ) ), 'bloom_enquiry_save' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		if ( isset( $_POST['br_notes_internal'] ) ) {
			update_post_meta( $id, '_br_notes_internal', sanitize_textarea_field( wp_unslash( $_POST['br_notes_internal'] ) ) );
		}
	}

	/* ---------- Settings ---------- */

	public static function settings(): void {
		register_setting( 'bloom_enquiries', 'bloom_enq_notify', array( 'type' => 'boolean', 'default' => false, 'sanitize_callback' => static fn( $v ) => $v ? 1 : 0 ) );
		register_setting( 'bloom_enquiries', 'bloom_enq_recipient', array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_email' ) );
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$to = (string) get_option( 'bloom_enq_recipient' ) ?: (string) get_option( 'admin_email' );
		?>
<div class="wrap">
	<h1><?php esc_html_e( 'Enquiry settings', 'bloom-demo' ); ?></h1>
	<form method="post" action="options.php">
		<?php settings_fields( 'bloom_enquiries' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Email notification', 'bloom-demo' ); ?></th><td><label><input type="checkbox" name="bloom_enq_notify" value="1"<?php checked( (bool) get_option( 'bloom_enq_notify' ) ); ?>> <?php esc_html_e( 'Email me when a new enquiry arrives', 'bloom-demo' ); ?></label><p class="description"><?php esc_html_e( 'Off by default. The Enquiries screen and its badge are the main way to track enquiries. A failed email never blocks a submission.', 'bloom-demo' ); ?></p></td></tr>
			<tr><th scope="row"><label for="bloom_enq_recipient"><?php esc_html_e( 'Send to', 'bloom-demo' ); ?></label></th><td><input type="email" class="regular-text" id="bloom_enq_recipient" name="bloom_enq_recipient" value="<?php echo esc_attr( $to ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Retention', 'bloom-demo' ); ?></th><td><?php esc_html_e( 'Enquiries are deleted automatically after 90 days.', 'bloom-demo' ); ?></td></tr>
		</table>
		<?php submit_button(); ?>
	</form>
</div>
		<?php
	}
}
