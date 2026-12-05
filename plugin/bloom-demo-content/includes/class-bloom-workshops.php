<?php
/**
 * Workshop data, defined once: used by the cards, the booking form, server validation and Event JSON-LD.
 */

defined( 'ABSPATH' ) || exit;

final class Bloom_Workshops {
	/** Max seats per booking request (no seat inventory: a booking is a request the studio confirms). */
	const MAX_SEATS = 4;

	public static function all(): array {
		return array(
			'repotting-basics'  => array(
				'slug'         => 'repotting-basics',
				'title'        => 'Repotting basics',
				'weekday'      => 6, // ISO-8601: 1 = Monday ... 7 = Sunday.
				'time'         => '10:00',
				'duration_min' => 90,
				'seats_max'    => 8,
				'price_eur'    => 35,
				'image'        => 'grid-flower-2.webp',
				'alt'          => 'Black and white botanical photo of a thistle-like flower',
				'summary'      => 'Pick a pot, learn roots, drainage and soil mixes. You take your repotted plant home.',
			),
			'balcony-meadow'    => array(
				'slug'         => 'balcony-meadow',
				'title'        => 'Balcony meadow',
				'weekday'      => 7,
				'time'         => '11:00',
				'duration_min' => 120,
				'seats_max'    => 10,
				'price_eur'    => 40,
				'image'        => 'flower-meadow-square.webp',
				'alt'          => 'Meadow of red and yellow wildflowers with a tree',
				'summary'      => 'Plan a bee-friendly balcony for your light and space, then sow a starter tray.',
			),
			'plant-doctor-hour' => array(
				'slug'         => 'plant-doctor-hour',
				'title'        => 'Plant doctor hour',
				'weekday'      => 4,
				'time'         => '17:00',
				'duration_min' => 60,
				'seats_max'    => 6,
				'price_eur'    => 0,
				'image'        => 'botany-flowers-closeup.webp',
				'alt'          => 'White peace lily flowers among green leaves',
				'summary'      => 'Bring a struggling plant. We look at roots, light and watering and find the cause together.',
			),
		);
	}

	public static function get( string $slug ): ?array {
		return self::all()[ $slug ] ?? null;
	}

	/** Next $n dates (Y-m-d) on the workshop's weekday, starting tomorrow, in the site timezone. */
	public static function dates( string $slug, int $n = 6 ): array {
		$w = self::get( $slug );
		if ( ! $w ) {
			return array();
		}
		$day = new DateTimeImmutable( 'tomorrow', wp_timezone() );
		$out = array();
		for ( $i = 0; $i < 14 && count( $out ) < $n; $i++ ) {
			if ( (int) $day->format( 'N' ) === $w['weekday'] ) {
				break;
			}
			$day = $day->modify( '+1 day' );
		}
		while ( count( $out ) < $n ) {
			$out[] = $day->format( 'Y-m-d' );
			$day   = $day->modify( '+7 days' );
		}
		return $out;
	}

	/** Start DateTimeImmutable of a workshop on a date. */
	public static function start( string $slug, string $date ): ?DateTimeImmutable {
		$w = self::get( $slug );
		$d = $w ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $w['time'], wp_timezone() ) : false;
		return $d ?: null;
	}

	public static function price( int $eur ): string {
		return $eur > 0 ? '€' . $eur : __( 'Free', 'bloom-demo' );
	}

	/** "Sat 12 Dec 2026" (+ ", 10:00" when $with_time). */
	public static function date_label( string $slug, string $date, bool $with_time = true ): string {
		$d = self::start( $slug, $date );
		if ( ! $d ) {
			return $date;
		}
		return $d->format( 'D j M Y' ) . ( $with_time ? ', ' . $d->format( 'H:i' ) : '' );
	}

	public static function duration( int $min ): string {
		return $min % 60 === 0 ? ( $min / 60 ) . ' h' : $min . ' min';
	}

	public static function weekday_name( int $iso ): string {
		return array( 1 => 'Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays', 'Saturdays', 'Sundays' )[ $iso ];
	}

	public static function booking_url( string $slug ): string {
		return home_url( '/contact/?type=booking&workshop=' . rawurlencode( $slug ) . '#enquiry' );
	}
}
