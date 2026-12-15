<?php
/**
 * Fired when Technician Job & Workflow Tracker is deleted from WordPress Dashboard -> Plugins.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$tjwt_settings = get_option( 'tjwt_settings', array() );

if ( ! empty( $tjwt_settings['delete_data_uninstall'] ) ) {
	global $wpdb;

	$tjwt_post_ids = get_posts(
		array(
			'post_type'      => array( 'tjwt_workflow', 'tjwt_job' ),
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	if ( ! empty( $tjwt_post_ids ) ) {
		foreach ( $tjwt_post_ids as $tjwt_pid ) {
			$tjwt_photos = get_post_meta( $tjwt_pid, '_tjwt_job_photos', true );
			if ( is_array( $tjwt_photos ) ) {
				foreach ( $tjwt_photos as $tjwt_att_id ) {
					wp_delete_attachment( absint( $tjwt_att_id ), true );
				}
			}
			wp_delete_post( absint( $tjwt_pid ), true );
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_tjwt_' ) . '%'
		)
	);

	$tjwt_tech_users = get_users(
		array(
			'role'   => 'tjwt_technician',
			'fields' => 'ID',
		)
	);
	if ( ! empty( $tjwt_tech_users ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $tjwt_tech_users as $tjwt_uid ) {
			$tjwt_uid = absint( $tjwt_uid );
			if ( ! user_can( $tjwt_uid, 'manage_options' ) ) {
				wp_delete_user( $tjwt_uid );
			}
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_tjwt_' ) . '%'
		)
	);

	delete_option( 'tjwt_settings' );
	delete_option( 'tjwt_job_sequence' );
	delete_transient( 'tjwt_demo_pack_credentials' );
	remove_role( 'tjwt_technician' );
}
