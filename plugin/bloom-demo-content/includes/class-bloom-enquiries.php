<?php
/**
 * Enquiries: custom post type, token, validation, storage, REST + no-JS endpoints, contact form shortcode, retention cron.
 */

defined( 'ABSPATH' ) || exit;

final class Bloom_Enquiries {
	const CPT       = 'bloom_enquiry';
	const CRON      = 'bloom_enquiry_cleanup';
	const BADGE     = 'bloom_enq_unseen';
	const STATUSES  = array( 'br_new', 'br_progress', 'br_done' );
	const MIN_AGE   = 3;
	const MAX_AGE   = 2 * HOUR_IN_SECONDS;
	const KEEP_DAYS = 90;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( __CLASS__, 'schedule' ), 30 );
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_nopriv_bloom_enquiry', array( __CLASS__, 'admin_post' ) );
		add_action( 'admin_post_bloom_enquiry', array( __CLASS__, 'admin_post' ) );
		add_shortcode( 'bloom_contact', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script' ) );
	}

	public static function register(): void {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Enquiries', 'bloom-demo' ),
					'singular_name' => __( 'Enquiry', 'bloom-demo' ),
					'edit_item'     => __( 'Enquiry', 'bloom-demo' ),
					'search_items'  => __( 'Search enquiries', 'bloom-demo' ),
					'not_found'     => __( 'No enquiries yet.', 'bloom-demo' ),
					'all_items'     => __( 'All enquiries', 'bloom-demo' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
		$labels = array(
			'br_new'      => array( 'New', 'New <span class="count">(%s)</span>' ),
			'br_progress' => array( 'In progress', 'In progress <span class="count">(%s)</span>' ),
			'br_done'     => array( 'Done', 'Done <span class="count">(%s)</span>' ),
		);
		foreach ( $labels as $k => $l ) {
			register_post_status(
				$k,
				array(
					'label'                     => $l[0],
					'label_count'               => array( 'singular' => $l[1], 'plural' => $l[1], 'context' => null, 'domain' => 'bloom-demo' ),
					'public'                    => false,
					'protected'                 => true,
					'exclude_from_search'       => false,
					'show_in_admin_status_list' => true,
					'show_in_admin_all_list'    => true,
				)
			);
		}
	}

	/** Activation hooks never run on FTP deploys, so make sure the daily cleanup is scheduled. */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** Retention: force-delete enquiries older than 90 days, any status including trash. */
	public static function cleanup(): int {
		$ids = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => array_merge( self::STATUSES, array( 'trash', 'publish', 'draft', 'pending', 'private' ) ),
				'date_query'     => array( array( 'before' => self::KEEP_DAYS . ' days ago', 'column' => 'post_date_gmt' ) ),
				'fields'         => 'ids',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		self::flush_badge();
		return count( $ids );
	}

	/* ---------- Token (nonce + time check in one) ---------- */

	public static function token( ?int $issued = null ): string {
		$issued = $issued ?? time();
		return $issued . '.' . hash_hmac( 'sha256', 'bloom_enquiry|' . $issued, wp_salt( 'nonce' ) );
	}

	/** 'ok', 'fast' (under 3 s), or 'bad' (tampered or expired). */
	public static function check_token( string $token ): string {
		$parts = explode( '.', $token, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return 'bad';
		}
		$issued = (int) $parts[0];
		if ( ! hash_equals( self::token( $issued ), $token ) ) {
			return 'bad';
		}
		$age = time() - $issued;
		if ( $age < self::MIN_AGE ) {
			return 'fast';
		}
		return $age > self::MAX_AGE ? 'bad' : 'ok';
	}

	/* ---------- Validation (one function for REST and no-JS) ---------- */

	public static function messages(): array {
		return array(
			'type'     => __( 'Choose booking or message.', 'bloom-demo' ),
			'workshop' => __( 'Choose a workshop.', 'bloom-demo' ),
			'date'     => __( 'Choose one of the listed dates.', 'bloom-demo' ),
			'seats'    => __( 'Choose between 1 and 4 seats.', 'bloom-demo' ),
			'name'     => __( 'Enter your name.', 'bloom-demo' ),
			'email'    => __( 'Enter an email address like name@example.com.', 'bloom-demo' ),
			'phone'    => __( 'Enter a phone number, digits and + only.', 'bloom-demo' ),
			'subject'  => __( 'Add a short subject.', 'bloom-demo' ),
			'message'  => __( 'Your message needs at least 10 characters.', 'bloom-demo' ),
			'message2' => __( 'Keep it under 2000 characters.', 'bloom-demo' ),
			'links'    => __( 'Please include no more than 2 links.', 'bloom-demo' ),
			'notes'    => __( 'Keep notes under 1000 characters.', 'bloom-demo' ),
			'consent'  => __( 'Please tick the box to continue.', 'bloom-demo' ),
		);
	}

	private static function str( array $in, string $k, bool $multiline = false ): string {
		$v = isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : '';
		$v = wp_strip_all_tags( $v );
		return trim( $multiline ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ) );
	}

	/**
	 * Validate raw input (unslashed). Returns [clean values, errors field => message].
	 */
	public static function validate( array $in ): array {
		$m    = self::messages();
		$e    = array();
		$type = self::str( $in, 'type' );
		$v    = array(
			'type'  => $type,
			'name'  => self::str( $in, 'name' ),
			'email' => self::str( $in, 'email' ),
		);
		if ( ! in_array( $type, array( 'booking', 'message' ), true ) ) {
			$e['type'] = $m['type'];
		}
		$len = static fn( string $s ): int => mb_strlen( $s );
		if ( $len( $v['name'] ) < 2 || $len( $v['name'] ) > 80 ) {
			$e['name'] = $m['name'];
		}
		if ( ! is_email( $v['email'] ) || $len( $v['email'] ) > 254 ) {
			$e['email'] = $m['email'];
		}
		if ( 'booking' === $type ) {
			$v['workshop'] = self::str( $in, 'workshop' );
			$v['date']     = self::str( $in, 'date' );
			$seats         = self::str( $in, 'seats' );
			$v['seats']    = ctype_digit( $seats ) ? (int) $seats : 0;
			$v['phone']    = self::str( $in, 'phone' );
			$v['notes']    = self::str( $in, 'notes', true );
			$w             = Bloom_Workshops::get( $v['workshop'] );
			if ( ! $w ) {
				$e['workshop'] = $m['workshop'];
			}
			if ( ! $w || ! in_array( $v['date'], Bloom_Workshops::dates( $v['workshop'] ), true ) ) {
				$e['date'] = $m['date'];
			} else {
				$start = Bloom_Workshops::start( $v['workshop'], $v['date'] );
				$max   = new DateTimeImmutable( '+90 days', wp_timezone() );
				if ( ! $start || $start <= new DateTimeImmutable( 'now', wp_timezone() ) || $start > $max ) {
					$e['date'] = $m['date'];
				}
			}
			if ( $v['seats'] < 1 || $v['seats'] > Bloom_Workshops::MAX_SEATS ) {
				$e['seats'] = $m['seats'];
			}
			if ( '' !== $v['phone'] && ! preg_match( '/^[0-9 +()\-]{7,20}$/', $v['phone'] ) ) {
				$e['phone'] = $m['phone'];
			}
			if ( $len( $v['notes'] ) > 1000 ) {
				$e['notes'] = $m['notes'];
			}
			$v['total'] = $w ? $w['price_eur'] * max( 0, $v['seats'] ) : 0;
		} elseif ( 'message' === $type ) {
			$v['subject'] = self::str( $in, 'subject' );
			$v['message'] = self::str( $in, 'message', true );
			if ( $len( $v['subject'] ) < 3 || $len( $v['subject'] ) > 120 ) {
				$e['subject'] = $m['subject'];
			}
			if ( $len( $v['message'] ) < 10 ) {
				$e['message'] = $m['message'];
			} elseif ( $len( $v['message'] ) > 2000 ) {
				$e['message'] = $m['message2'];
			} elseif ( preg_match_all( '#(https?://|www\.)#i', $v['message'] ) > 2 ) {
				$e['message'] = $m['links'];
			}
		}
		if ( empty( $in['consent'] ) ) {
			$e['consent'] = $m['consent'];
		}
		return array( $v, $e );
	}

	/* ---------- Rate limit ---------- */

	private static function ip_hash(): string {
		return wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}

	/** Counts one submission; false when over 5 per 10 min or 20 per day. */
	private static function rate_ok(): bool {
		$h = substr( self::ip_hash(), 0, 20 );
		foreach ( array( array( 'br_rl_s_', 10 * MINUTE_IN_SECONDS, 5 ), array( 'br_rl_d_', DAY_IN_SECONDS, 20 ) ) as $win ) {
			$t = get_transient( $win[0] . $h );
			if ( is_array( $t ) && (int) $t['n'] >= $win[2] && time() - (int) $t['t'] < $win[1] ) {
				return false;
			}
		}
		foreach ( array( array( 'br_rl_s_', 10 * MINUTE_IN_SECONDS ), array( 'br_rl_d_', DAY_IN_SECONDS ) ) as $win ) {
			$t = get_transient( $win[0] . $h );
			if ( ! is_array( $t ) || time() - (int) $t['t'] >= $win[1] ) {
				$t = array( 'n' => 0, 't' => time() );
			}
			++$t['n'];
			set_transient( $win[0] . $h, $t, max( 60, $win[1] - ( time() - $t['t'] ) ) );
		}
		return true;
	}

	/* ---------- Handling ---------- */

	/**
	 * Full pipeline. Returns [http status, data].
	 * 200 data: ref, type, panel (HTML); 422: errors; 403/429: code + message.
	 */
	public static function handle( array $in ): array {
		if ( '' !== trim( (string) ( $in['br_website'] ?? '' ) ) ) {
			// Honeypot: pretend success, store nothing.
			$fake = 'BR-' . wp_date( 'y' ) . '-' . str_pad( (string) wp_rand( 1000, 9999 ), 4, '0', STR_PAD_LEFT );
			list( $v ) = self::validate( $in );
			return array( 200, array( 'ok' => true, 'ref' => $fake, 'type' => $v['type'], 'panel' => self::panel( $v, $fake ) ) );
		}
		$tok = self::check_token( (string) ( $in['br_token'] ?? '' ) );
		if ( 'ok' !== $tok ) {
			return array( 403, array( 'code' => 'expired', 'message' => __( 'This page was open for a while, so the form expired. We\'ve refreshed it; please press send again.', 'bloom-demo' ), 'token' => self::token() ) );
		}
		list( $v, $errors ) = self::validate( $in );
		if ( $errors ) {
			return array( 422, array( 'code' => 'invalid', 'errors' => $errors ) );
		}
		if ( ! self::rate_ok() ) {
			return array( 429, array( 'code' => 'rate_limited', 'message' => __( 'Too many messages from this connection. Please wait a few minutes and try again.', 'bloom-demo' ) ) );
		}
		$ref = self::store( $v );
		if ( ! $ref ) {
			return array( 500, array( 'code' => 'error' ) );
		}
		return array( 200, array( 'ok' => true, 'ref' => $ref, 'type' => $v['type'], 'panel' => self::panel( $v, $ref ) ) );
	}

	private static function store( array $v ): string {
		$id = wp_insert_post(
			array(
				'post_type'    => self::CPT,
				'post_status'  => 'br_new',
				'post_title'   => 'BR-pending',
				'post_content' => wp_slash( 'booking' === $v['type'] ? $v['notes'] : $v['message'] ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return '';
		}
		$ref   = 'BR-' . wp_date( 'y' ) . '-' . str_pad( (string) $id, 4, '0', STR_PAD_LEFT );
		$w     = 'booking' === $v['type'] ? Bloom_Workshops::get( $v['workshop'] ) : null;
		$title = $ref . ' · ' . ( $w ? 'Booking · ' . $w['title'] : 'Message · ' . $v['subject'] );
		wp_update_post( array( 'ID' => $id, 'post_title' => wp_slash( $title ) ) );
		$meta = array(
			'_br_type'    => $v['type'],
			'_br_ref'     => $ref,
			'_br_name'    => $v['name'],
			'_br_email'   => $v['email'],
			'_br_seen'    => 0,
			'_br_ip_hash' => self::ip_hash(),
		);
		if ( $w ) {
			$meta += array( '_br_phone' => $v['phone'], '_br_workshop' => $v['workshop'], '_br_date' => $v['date'], '_br_seats' => $v['seats'], '_br_total_eur' => $v['total'] );
		} else {
			$meta['_br_subject'] = $v['subject'];
		}
		foreach ( $meta as $k => $val ) {
			update_post_meta( $id, $k, wp_slash( $val ) );
		}
		self::flush_badge();
		self::notify( $id, $v, $ref );
		return $ref;
	}

	/** Optional admin notification (default off). Mail failure never breaks the submission. */
	private static function notify( int $id, array $v, string $ref ): void {
		if ( ! get_option( 'bloom_enq_notify' ) ) {
			return;
		}
		$to = sanitize_email( (string) get_option( 'bloom_enq_recipient', get_option( 'admin_email' ) ) );
		if ( ! $to ) {
			return;
		}
		$kind  = 'booking' === $v['type'] ? 'booking' : 'message';
		$lines = array( 'Reference: ' . $ref, 'Type: ' . $kind, 'Name: ' . $v['name'], 'Email: ' . $v['email'] );
		if ( 'booking' === $kind ) {
			$w       = Bloom_Workshops::get( $v['workshop'] );
			$lines[] = 'Workshop: ' . $w['title'] . ', ' . Bloom_Workshops::date_label( $v['workshop'], $v['date'] );
			$lines[] = 'Seats: ' . $v['seats'] . ' (' . Bloom_Workshops::price( $v['total'] ) . ')';
			$lines[] = 'Phone: ' . ( $v['phone'] ?: '-' );
			$lines[] = 'Notes: ' . ( $v['notes'] ?: '-' );
		} else {
			$lines[] = 'Subject: ' . $v['subject'];
			$lines[] = '';
			$lines[] = $v['message'];
		}
		$lines[] = '';
		$lines[] = admin_url( 'post.php?post=' . $id . '&action=edit' );
		$headers = array();
		if ( is_email( $v['email'] ) && ! preg_match( '/[\r\n]/', $v['email'] ) ) {
			$headers[] = 'Reply-To: ' . $v['email'];
		}
		try {
			$sent = wp_mail( $to, '[Bloom & Root demo] New ' . $kind . ' ' . $ref, implode( "\n", $lines ), $headers );
		} catch ( \Throwable $t ) {
			$sent = false;
		}
		if ( ! $sent ) {
			update_post_meta( $id, '_br_mail_failed', 1 );
		}
	}

	public static function unseen(): int {
		$n = get_transient( self::BADGE );
		if ( false === $n ) {
			$q = new WP_Query(
				array(
					'post_type'      => self::CPT,
					'post_status'    => self::STATUSES,
					'meta_query'     => array( array( 'key' => '_br_seen', 'value' => '0' ) ), // phpcs:ignore
					'fields'         => 'ids',
					'posts_per_page' => 1,
				)
			);
			$n = (int) $q->found_posts;
			set_transient( self::BADGE, $n, HOUR_IN_SECONDS );
		}
		return (int) $n;
	}

	public static function flush_badge(): void {
		delete_transient( self::BADGE );
	}

	/* ---------- Endpoints ---------- */

	public static function routes(): void {
		register_rest_route(
			'bloom/v1',
			'/token',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$r = new WP_REST_Response( array( 'token' => self::token() ), 200 );
					foreach ( wp_get_nocache_headers() as $k => $v ) {
						if ( $v ) {
							$r->header( $k, $v );
						}
					}
					return $r;
				},
			)
		);
		register_rest_route(
			'bloom/v1',
			'/enquiry',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $req ) {
					list( $code, $data ) = self::handle( $req->get_body_params() );
					$r = new WP_REST_Response( $data, $code );
					$r->header( 'Cache-Control', 'no-store' );
					return $r;
				},
			)
		);
	}

	/** No-JS path: POST -> validate -> redirect (PRG). */
	public static function admin_post(): void {
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- token checked in handle().
		$page = get_page_by_path( 'contact' );
		$back = $page ? get_permalink( $page ) : home_url( '/contact/' );
		list( $code, $data ) = self::handle( is_array( $in ) ? $in : array() );
		$key = wp_generate_password( 16, false );
		if ( 200 === $code ) {
			set_transient( 'br_done_' . $key, array( 'panel' => $data['panel'] ), 30 * MINUTE_IN_SECONDS );
			$url = add_query_arg( array( 'enquiry' => 'sent', 'ref' => $data['ref'], 't' => $key ), $back );
		} else {
			$keep = array();
			foreach ( array( 'type', 'workshop', 'date', 'seats', 'name', 'email', 'phone', 'subject', 'message', 'notes', 'consent' ) as $f ) {
				if ( isset( $in[ $f ] ) && is_scalar( $in[ $f ] ) ) {
					$keep[ $f ] = mb_substr( (string) $in[ $f ], 0, 2100 );
				}
			}
			set_transient( 'br_err_' . $key, array( 'code' => $code, 'data' => $data, 'values' => $keep ), 10 * MINUTE_IN_SECONDS );
			$url = add_query_arg( array( 'enquiry' => 'error', 't' => $key ), $back );
		}
		wp_safe_redirect( $url . '#enquiry', 303 );
		exit;
	}

	/* ---------- Front end ---------- */

	public static function script(): void {
		if ( ! is_page() || ! has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'bloom_contact' ) ) {
			return;
		}
		wp_register_script( 'bloom-contact', plugins_url( 'assets/contact.js', BLOOM_DEMO_FILE ), array(), BLOOM_DEMO_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		$dates = array();
		foreach ( Bloom_Workshops::all() as $slug => $w ) {
			foreach ( Bloom_Workshops::dates( $slug ) as $d ) {
				$dates[ $slug ][] = array( $d, Bloom_Workshops::date_label( $slug, $d ) );
			}
		}
		$cfg = array(
			'rest'     => esc_url_raw( rest_url( 'bloom/v1/' ) ),
			'dates'    => $dates,
			'prices'   => array_map( static fn( $w ) => $w['price_eur'], Bloom_Workshops::all() ),
			'messages' => self::messages(),
			'text'     => array(
				'sending'   => __( 'Sending...', 'bloom-demo' ),
				'sendingSr' => __( 'Sending your request', 'bloom-demo' ),
				'booking'   => __( 'Send booking request', 'bloom-demo' ),
				'message'   => __( 'Send message', 'bloom-demo' ),
				'one'       => __( 'There is 1 problem with your form', 'bloom-demo' ),
				'many'      => __( 'There are %d problems with your form', 'bloom-demo' ),
				'total'     => __( 'Total: %s', 'bloom-demo' ),
				'free'      => __( 'Free', 'bloom-demo' ),
				'netTitle'  => __( 'We couldn\'t send your form', 'bloom-demo' ),
				'netBody'   => __( 'Check your connection and try again. Nothing was lost.', 'bloom-demo' ),
				'retry'     => __( 'Try again', 'bloom-demo' ),
			),
		);
		wp_add_inline_script( 'bloom-contact', 'window.bloomContact=' . wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
		wp_enqueue_script( 'bloom-contact' );
	}

	/** Success panel (S3), shared by REST and no-JS. */
	public static function panel( array $v, string $ref ): string {
		$first = esc_html( strtok( (string) ( $v['name'] ?? '' ), ' ' ) ?: __( 'there', 'bloom-demo' ) );
		$demo  = '<p>' . esc_html__( 'This is a demo site, so nobody will call you. In a real studio you\'d get a confirmation email within one working day.', 'bloom-demo' ) . '</p>';
		$out   = '<div class="br-success" role="status">';
		if ( 'booking' === ( $v['type'] ?? '' ) && ( $w = Bloom_Workshops::get( (string) ( $v['workshop'] ?? '' ) ) ) ) {
			$out .= '<h2 tabindex="-1">' . esc_html__( 'Request received', 'bloom-demo' ) . '</h2>'
				. '<p>' . sprintf(
					/* translators: 1 name 2 workshop 3 date 4 seats 5 total */
					esc_html__( 'Thanks, %1$s. We\'ve saved your booking request for %2$s on %3$s, %4$s (total %5$s, pay at the studio).', 'bloom-demo' ),
					$first,
					'<strong>' . esc_html( $w['title'] ) . '</strong>',
					'<strong>' . esc_html( Bloom_Workshops::date_label( $w['slug'], (string) $v['date'] ) ) . '</strong>',
					'<strong>' . esc_html( sprintf( _n( '%d seat', '%d seats', (int) $v['seats'], 'bloom-demo' ), (int) $v['seats'] ) ) . '</strong>',
					esc_html( Bloom_Workshops::price( (int) $v['total'] ) )
				) . '</p>'
				. '<p>' . esc_html__( 'Your reference:', 'bloom-demo' ) . ' <strong class="br-ref">' . esc_html( $ref ) . '</strong></p>' . $demo
				. '<p class="br-actions"><a class="br-btn" href="' . esc_url( home_url( '/contact/?type=booking#enquiry' ) ) . '">' . esc_html__( 'Book another', 'bloom-demo' ) . '</a> <a class="br-btn br-btn--outline" href="' . esc_url( home_url( '/workshops/' ) ) . '">' . esc_html__( 'Back to workshops', 'bloom-demo' ) . '</a></p>';
		} else {
			$out .= '<h2 tabindex="-1">' . esc_html__( 'Message sent', 'bloom-demo' ) . '</h2>'
				. '<p>' . sprintf( esc_html__( 'Thanks, %1$s. Reference %2$s. Subject: %3$s.', 'bloom-demo' ), $first, '<strong class="br-ref">' . esc_html( $ref ) . '</strong>', esc_html( (string) ( $v['subject'] ?? '' ) ) ) . '</p>' . $demo
				. '<p><a class="br-btn" href="' . esc_url( home_url( '/contact/?type=message#enquiry' ) ) . '">' . esc_html__( 'Send another message', 'bloom-demo' ) . '</a></p>';
		}
		return $out . '</div>';
	}

	private static function q( string $k ): string {
		return isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/** [bloom_contact]: the full form (works without JS). */
	public static function shortcode(): string {
		$state = self::q( 'enquiry' );
		$key   = preg_replace( '/[^A-Za-z0-9]/', '', self::q( 't' ) );
		if ( 'sent' === $state ) {
			$done = $key ? get_transient( 'br_done_' . $key ) : false;
			$ref  = preg_match( '/^BR-\d{2}-\d{4,}$/', self::q( 'ref' ) ) ? self::q( 'ref' ) : '';
			$body = is_array( $done ) ? $done['panel'] : '<div class="br-success" role="status"><h2 tabindex="-1">' . esc_html__( 'Request received', 'bloom-demo' ) . '</h2>' . ( $ref ? '<p>' . esc_html__( 'Your reference:', 'bloom-demo' ) . ' <strong>' . esc_html( $ref ) . '</strong></p>' : '' ) . '</div>';
			return '<section id="enquiry" class="br-form-card" aria-label="' . esc_attr__( 'Enquiry', 'bloom-demo' ) . '">' . $body . '</section>';
		}
		$vals   = array();
		$errors = array();
		$alert  = '';
		if ( 'error' === $state && $key ) {
			$err = get_transient( 'br_err_' . $key );
			if ( is_array( $err ) ) {
				$vals = $err['values'];
				if ( 422 === $err['code'] ) {
					$errors = $err['data']['errors'];
				} else {
					$msg   = 500 === $err['code'] ? __( 'We couldn\'t send your form. Please try again.', 'bloom-demo' ) : (string) ( $err['data']['message'] ?? '' );
					$alert = '<div class="br-alert" role="alert"><p>' . esc_html( $msg ) . '</p></div>';
				}
			}
		}
		$type = $vals['type'] ?? self::q( 'type' );
		$type = 'message' === $type ? 'message' : 'booking';
		$ws   = $vals['workshop'] ?? self::q( 'workshop' );
		$ws   = Bloom_Workshops::get( (string) $ws ) ? $ws : 'repotting-basics';
		$val  = static fn( string $k, string $d = '' ): string => (string) ( $vals[ $k ] ?? $d );

		$err = static function ( string $f ) use ( $errors ): string {
			return '<span class="br-error" id="br-' . $f . '-error"' . ( isset( $errors[ $f ] ) ? '' : ' hidden' ) . '>' . ( isset( $errors[ $f ] ) ? esc_html( $errors[ $f ] ) : '' ) . '</span>';
		};
		$aria = static function ( string $f, bool $hint = false ) use ( $errors ): string {
			$d = trim( ( $hint ? 'br-' . $f . '-hint ' : '' ) . 'br-' . $f . '-error' );
			return ' aria-describedby="' . $d . '"' . ( isset( $errors[ $f ] ) ? ' aria-invalid="true"' : '' );
		};
		$req = ' <span class="br-req">' . esc_html__( '(required)', 'bloom-demo' ) . '</span>';
		$opt = ' <span class="br-req">' . esc_html__( '(optional)', 'bloom-demo' ) . '</span>';

		$summary = '';
		if ( $errors ) {
			$n     = count( $errors );
			$items = '';
			foreach ( $errors as $f => $m ) {
				$items .= '<li><a href="#br-' . esc_attr( $f ) . '">' . esc_html( $m ) . '</a></li>';
			}
			/* translators: %d: number of problems */
			$summary = '<h2>' . esc_html( 1 === $n ? __( 'There is 1 problem with your form', 'bloom-demo' ) : sprintf( __( 'There are %d problems with your form', 'bloom-demo' ), $n ) ) . '</h2><ul>' . $items . '</ul>';
		}

		$wopts = '';
		$dopts = '';
		foreach ( Bloom_Workshops::all() as $slug => $w ) {
			$wopts .= '<option value="' . esc_attr( $slug ) . '"' . selected( $ws, $slug, false ) . '>' . esc_html( $w['title'] . ' - ' . substr( Bloom_Workshops::weekday_name( $w['weekday'] ), 0, 3 ) . ' ' . $w['time'] . ' - ' . Bloom_Workshops::price( $w['price_eur'] ) ) . '</option>';
			$dopts .= '<optgroup label="' . esc_attr( $w['title'] ) . '" data-workshop="' . esc_attr( $slug ) . '">';
			foreach ( Bloom_Workshops::dates( $slug ) as $d ) {
				$dopts .= '<option value="' . esc_attr( $d ) . '"' . selected( $val( 'date' ), $d, false ) . '>' . esc_html( $w['title'] . ' - ' . Bloom_Workshops::date_label( $slug, $d, false ) ) . '</option>';
			}
			$dopts .= '</optgroup>';
		}
		$price = Bloom_Workshops::get( $ws )['price_eur'];

		ob_start();
		?>
<section id="enquiry" class="br-form-card" aria-labelledby="enquiry-title">
	<h2 id="enquiry-title" class="screen-reader-text"><?php esc_html_e( 'Send an enquiry', 'bloom-demo' ); ?></h2>
	<div class="br-alerts" aria-live="polite"><?php echo $alert; // phpcs:ignore -- escaped above. ?></div>
	<div class="br-alert br-summary" role="alert" tabindex="-1"<?php echo $summary ? '' : ' hidden'; ?>><?php echo $summary; // phpcs:ignore -- escaped above. ?></div>
	<form class="br-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
		<input type="hidden" name="action" value="bloom_enquiry">
		<input type="hidden" name="br_token" value="<?php echo esc_attr( self::token() ); ?>">
		<fieldset class="br-field" id="br-type">
			<legend><?php esc_html_e( 'What would you like to do?', 'bloom-demo' ); ?></legend>
			<div class="br-seg">
				<label><input type="radio" name="type" value="booking"<?php checked( $type, 'booking' ); ?>><span><?php esc_html_e( 'Book a workshop', 'bloom-demo' ); ?></span></label>
				<label><input type="radio" name="type" value="message"<?php checked( $type, 'message' ); ?>><span><?php esc_html_e( 'Send a message', 'bloom-demo' ); ?></span></label>
			</div>
			<?php echo $err( 'type' ); // phpcs:ignore ?>
		</fieldset>

		<div class="br-group" data-group="booking">
			<h3 class="br-group-title br-nojs"><?php esc_html_e( 'Booking details', 'bloom-demo' ); ?></h3>
			<div class="br-field">
				<label for="br-workshop"><?php esc_html_e( 'Workshop', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
				<select id="br-workshop" name="workshop"<?php echo $aria( 'workshop' ); // phpcs:ignore ?>><?php echo $wopts; // phpcs:ignore ?></select>
				<?php echo $err( 'workshop' ); // phpcs:ignore ?>
			</div>
			<div class="br-field">
				<label for="br-date"><?php esc_html_e( 'Date', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
				<select id="br-date" name="date"<?php echo $aria( 'date' ); // phpcs:ignore ?>><?php echo $dopts; // phpcs:ignore ?></select>
				<?php echo $err( 'date' ); // phpcs:ignore ?>
			</div>
			<div class="br-field">
				<label for="br-seats"><?php esc_html_e( 'Seats', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
				<span class="br-hint" id="br-seats-hint"><?php echo esc_html( sprintf( __( 'Up to 4 per booking. %s per seat, pay at the studio.', 'bloom-demo' ), Bloom_Workshops::price( $price ) ) ); ?></span>
				<input type="number" id="br-seats" name="seats" min="1" max="4" step="1" inputmode="numeric" value="<?php echo esc_attr( $val( 'seats', '1' ) ); ?>"<?php echo $aria( 'seats', true ); // phpcs:ignore ?>>
				<p class="br-total" aria-live="polite" hidden></p>
				<?php echo $err( 'seats' ); // phpcs:ignore ?>
			</div>
		</div>

		<div class="br-field">
			<label for="br-name"><?php esc_html_e( 'Name', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
			<input type="text" id="br-name" name="name" autocomplete="name" maxlength="80" value="<?php echo esc_attr( $val( 'name' ) ); ?>"<?php echo $aria( 'name' ); // phpcs:ignore ?>>
			<?php echo $err( 'name' ); // phpcs:ignore ?>
		</div>
		<div class="br-field">
			<label for="br-email"><?php esc_html_e( 'Email', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
			<input type="email" id="br-email" name="email" autocomplete="email" maxlength="254" value="<?php echo esc_attr( $val( 'email' ) ); ?>"<?php echo $aria( 'email' ); // phpcs:ignore ?>>
			<?php echo $err( 'email' ); // phpcs:ignore ?>
		</div>

		<div class="br-group" data-group="booking">
			<div class="br-field">
				<label for="br-phone"><?php esc_html_e( 'Phone', 'bloom-demo' ); ?><?php echo $opt; // phpcs:ignore ?></label>
				<span class="br-hint" id="br-phone-hint"><?php esc_html_e( 'Only if you want a call about changes', 'bloom-demo' ); ?></span>
				<input type="tel" id="br-phone" name="phone" autocomplete="tel" maxlength="20" value="<?php echo esc_attr( $val( 'phone' ) ); ?>"<?php echo $aria( 'phone', true ); // phpcs:ignore ?>>
				<?php echo $err( 'phone' ); // phpcs:ignore ?>
			</div>
			<div class="br-field">
				<label for="br-notes"><?php esc_html_e( 'Notes', 'bloom-demo' ); ?><?php echo $opt; // phpcs:ignore ?></label>
				<span class="br-hint" id="br-notes-hint"><?php esc_html_e( 'Allergies, access needs, gift booking...', 'bloom-demo' ); ?></span>
				<textarea id="br-notes" name="notes" rows="3" maxlength="1000"<?php echo $aria( 'notes', true ); // phpcs:ignore ?>><?php echo esc_textarea( $val( 'notes' ) ); ?></textarea>
				<?php echo $err( 'notes' ); // phpcs:ignore ?>
			</div>
		</div>

		<div class="br-group" data-group="message">
			<h3 class="br-group-title br-nojs"><?php esc_html_e( 'For messages', 'bloom-demo' ); ?></h3>
			<div class="br-field">
				<label for="br-subject"><?php esc_html_e( 'Subject', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
				<input type="text" id="br-subject" name="subject" maxlength="120" value="<?php echo esc_attr( $val( 'subject' ) ); ?>"<?php echo $aria( 'subject' ); // phpcs:ignore ?>>
				<?php echo $err( 'subject' ); // phpcs:ignore ?>
			</div>
			<div class="br-field">
				<label for="br-message"><?php esc_html_e( 'Message', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?></label>
				<textarea id="br-message" name="message" rows="6" maxlength="2000"<?php echo $aria( 'message', true ); // phpcs:ignore ?>><?php echo esc_textarea( $val( 'message' ) ); ?></textarea>
				<p class="br-counter" id="br-message-hint" aria-live="off"><?php esc_html_e( 'Up to 2000 characters', 'bloom-demo' ); ?></p>
				<?php echo $err( 'message' ); // phpcs:ignore ?>
			</div>
		</div>

		<div class="br-field">
			<div class="br-check">
				<input type="checkbox" id="br-consent" name="consent" value="1"<?php checked( '' !== $val( 'consent' ) ); ?><?php echo $aria( 'consent' ); // phpcs:ignore ?>>
				<label for="br-consent"><?php esc_html_e( 'I understand this is a demo site and my details are stored for the demo.', 'bloom-demo' ); ?><?php echo $req; // phpcs:ignore ?> <a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>"><?php esc_html_e( 'Privacy', 'bloom-demo' ); ?></a></label>
			</div>
			<?php echo $err( 'consent' ); // phpcs:ignore ?>
		</div>
		<div class="br-hp" aria-hidden="true"><label><?php esc_html_e( 'Website', 'bloom-demo' ); ?> <input type="text" name="br_website" tabindex="-1" autocomplete="off"></label></div>
		<p><button type="submit" class="br-btn"><span class="br-btn__label"><?php echo esc_html( 'message' === $type ? __( 'Send message', 'bloom-demo' ) : __( 'Send booking request', 'bloom-demo' ) ); ?></span></button></p>
		<p class="screen-reader-text br-live" aria-live="polite"></p>
	</form>
</section>
		<?php
		return (string) ob_get_clean();
	}
}
