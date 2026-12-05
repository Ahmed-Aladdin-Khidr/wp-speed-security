<?php
/**
 * Uninstall: remove enquiries (posts + meta), enquiry options and the cleanup cron.
 * Demo pages are left in place.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$bloom_ids = get_posts(
	array(
		'post_type'      => 'bloom_enquiry',
		'post_status'    => 'any',
		'fields'         => 'ids',
		'posts_per_page' => -1,
	)
);
global $wpdb;
$bloom_ids = array_unique( array_merge( $bloom_ids, $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'bloom_enquiry'" ) ) );
foreach ( $bloom_ids as $bloom_id ) {
	wp_delete_post( (int) $bloom_id, true );
}
foreach ( array( 'bloom_enq_notify', 'bloom_enq_recipient' ) as $bloom_opt ) {
	delete_option( $bloom_opt );
}
delete_transient( 'bloom_enq_unseen' );
wp_clear_scheduled_hook( 'bloom_enquiry_cleanup' );
