<?php
/**
 * Plugin Name:       Technician Job & Workflow Tracker
 * Description:       A WordPress plugin for managing service jobs, technician assignments, customizable workflows and job progress.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Sujoy Sen
 * Author URI:        https://www.linkedin.com/in/sujoy-sen-dev/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       technician-job-workflow-tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TJWT_VERSION', '1.0.0' );
define( 'TJWT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TJWT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TJWT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Add Dashboard & Settings quick links on Plugins list screen.
 */
function tjwt_plugin_action_links( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=tjwt-settings' ) ) . '">' . esc_html__( 'Settings', 'technician-job-workflow-tracker' ) . '</a>';
	$overview_link = '<a href="' . esc_url( admin_url( 'admin.php?page=tjwt-dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'technician-job-workflow-tracker' ) . '</a>';
	array_unshift( $links, $overview_link, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . TJWT_PLUGIN_BASENAME, 'tjwt_plugin_action_links' );

/**
 * Activation & Deactivation Hooks
 */
function tjwt_activate_plugin() {
	tjwt_register_post_types();
	tjwt_register_technician_role();
	tjwt_ensure_admin_capabilities();

	$defaults = array(
		'job_id_prefix'         => 'JOB-',
		'default_status'        => 'new',
		'min_photos_per_job'    => 1,
		'max_photos_per_job'    => 10,
		'max_photo_size_mb'     => 5,
		'portal_page_id'        => 0,
		'date_format'           => get_option( 'date_format', 'Y-m-d' ),
		'notify_tech_assigned'  => 1,
		'notify_admin_complete' => 1,
		'delete_data_uninstall' => 0,
	);

	if ( false === get_option( 'tjwt_settings' ) ) {
		add_option( 'tjwt_settings', $defaults );
	}
	if ( false === get_option( 'tjwt_job_sequence' ) ) {
		add_option( 'tjwt_job_sequence', 1000 );
	}

	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'tjwt_activate_plugin' );

function tjwt_deactivate_plugin() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'tjwt_deactivate_plugin' );

/**
 * Complete Data Purge Helper (Used by Factory Reset and Uninstall)
 */
function tjwt_purge_all_plugin_data( $remove_technicians = false ) {
	global $wpdb;

	$post_ids = get_posts(
		array(
			'post_type'      => array( 'tjwt_workflow', 'tjwt_job' ),
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	if ( ! empty( $post_ids ) ) {
		foreach ( $post_ids as $pid ) {
			$photos = get_post_meta( $pid, '_tjwt_job_photos', true );
			if ( is_array( $photos ) ) {
				foreach ( $photos as $att_id ) {
					wp_delete_attachment( absint( $att_id ), true );
				}
			}
			wp_delete_post( absint( $pid ), true );
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_tjwt_' ) . '%'
		)
	);

	$tech_users = get_users(
		array(
			'role'   => 'tjwt_technician',
			'fields' => 'ID',
		)
	);

	if ( ! empty( $tech_users ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $tech_users as $uid ) {
			$uid = absint( $uid );
			if ( $remove_technicians && ! user_can( $uid, 'manage_options' ) ) {
				wp_delete_user( $uid );
			} else {
				delete_user_meta( $uid, '_tjwt_tech_phone' );
				delete_user_meta( $uid, '_tjwt_tech_specialty' );
				delete_user_meta( $uid, '_tjwt_tech_status' );
				delete_user_meta( $uid, '_tjwt_allow_wp_admin' );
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
}

/**
 * 1. Register Internal Custom Post Types
 */
function tjwt_register_post_types() {
	register_post_type(
		'tjwt_workflow',
		array(
			'labels'          => array(
				'name'          => __( 'Workflows', 'technician-job-workflow-tracker' ),
				'singular_name' => __( 'Workflow', 'technician-job-workflow-tracker' ),
			),
			'public'          => false,
			'show_ui'         => false,
			'show_in_menu'    => false,
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'supports'        => array( 'title' ),
			'rewrite'         => false,
		)
	);

	register_post_type(
		'tjwt_job',
		array(
			'labels'          => array(
				'name'          => __( 'Service Jobs', 'technician-job-workflow-tracker' ),
				'singular_name' => __( 'Service Job', 'technician-job-workflow-tracker' ),
			),
			'public'          => false,
			'show_ui'         => false,
			'show_in_menu'    => false,
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'supports'        => array( 'title' ),
			'rewrite'         => false,
		)
	);
}
add_action( 'init', 'tjwt_register_post_types' );

/**
 * 2. Technician Role & Admin Capabilities
 */
function tjwt_register_technician_role() {
	$role = get_role( 'tjwt_technician' );
	if ( null === $role ) {
		add_role(
			'tjwt_technician',
			__( 'Service Technician', 'technician-job-workflow-tracker' ),
			array(
				'read'                  => true,
				'tjwt_access_portal'    => true,
				'tjwt_upload_job_files' => true,
			)
		);
	} else {
		if ( ! $role->has_cap( 'read' ) ) {
			$role->add_cap( 'read', true );
		}
		if ( ! $role->has_cap( 'tjwt_access_portal' ) ) {
			$role->add_cap( 'tjwt_access_portal', true );
		}
		if ( ! $role->has_cap( 'tjwt_upload_job_files' ) ) {
			$role->add_cap( 'tjwt_upload_job_files', true );
		}
	}
}
add_action( 'init', 'tjwt_register_technician_role' );

function tjwt_ensure_admin_capabilities() {
	$admin_role = get_role( 'administrator' );
	if ( $admin_role ) {
		$admin_caps = array(
			'tjwt_access_portal',
			'tjwt_upload_job_files',
			'tjwt_manage_workflows',
			'tjwt_manage_jobs',
			'tjwt_manage_technicians',
			'tjwt_manage_settings',
		);
		foreach ( $admin_caps as $cap ) {
			if ( ! $admin_role->has_cap( $cap ) ) {
				$admin_role->add_cap( $cap, true );
			}
		}
	}
}
add_action( 'init', 'tjwt_ensure_admin_capabilities' );

function tjwt_restrict_technician_admin_access() {
	if ( wp_doing_ajax() ) {
		return;
	}
	$user = wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return;
	}
	if ( in_array( 'tjwt_technician', (array) $user->roles, true ) && ! current_user_can( 'manage_options' ) ) {
		if ( '1' !== get_user_meta( $user->ID, '_tjwt_allow_wp_admin', true ) ) {
			$portal_url = tjwt_get_portal_url();
			wp_safe_redirect( $portal_url ? $portal_url : home_url() );
			exit;
		}
	}
}
add_action( 'admin_init', 'tjwt_restrict_technician_admin_access' );

function tjwt_hide_admin_bar_for_technicians( $show ) {
	$user = wp_get_current_user();
	if ( $user && in_array( 'tjwt_technician', (array) $user->roles, true ) && ! current_user_can( 'manage_options' ) ) {
		if ( '1' !== get_user_meta( $user->ID, '_tjwt_allow_wp_admin', true ) ) {
			return false;
		}
	}
	return $show;
}
add_filter( 'show_admin_bar', 'tjwt_hide_admin_bar_for_technicians' );

function tjwt_technician_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
	if ( isset( $user->roles ) && is_array( $user->roles ) && in_array( 'tjwt_technician', $user->roles, true ) ) {
		$portal_url = tjwt_get_portal_url();
		if ( $portal_url ) {
			return $portal_url;
		}
	}
	return $redirect_to;
}
add_filter( 'login_redirect', 'tjwt_technician_login_redirect', 10, 3 );

/**
 * 3. Helper Functions
 */
function tjwt_get_settings() {
	$defaults = array(
		'job_id_prefix'         => 'JOB-',
		'default_status'        => 'new',
		'min_photos_per_job'    => 1,
		'max_photos_per_job'    => 10,
		'max_photo_size_mb'     => 5,
		'portal_page_id'        => 0,
		'date_format'           => get_option( 'date_format', 'Y-m-d' ),
		'notify_tech_assigned'  => 1,
		'notify_admin_complete' => 1,
		'delete_data_uninstall' => 0,
	);
	$saved = get_option( 'tjwt_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

function tjwt_get_portal_url() {
	$settings = tjwt_get_settings();
	$page_id  = absint( $settings['portal_page_id'] );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return get_permalink( $page_id );
	}
	return '';
}

function tjwt_get_job_statuses() {
	return array(
		'new'         => __( 'New', 'technician-job-workflow-tracker' ),
		'assigned'    => __( 'Assigned', 'technician-job-workflow-tracker' ),
		'in_progress' => __( 'In Progress', 'technician-job-workflow-tracker' ),
		'on_hold'     => __( 'On Hold', 'technician-job-workflow-tracker' ),
		'completed'   => __( 'Completed', 'technician-job-workflow-tracker' ),
		'cancelled'   => __( 'Cancelled', 'technician-job-workflow-tracker' ),
	);
}

function tjwt_get_job_priorities() {
	return array(
		'low'    => __( 'Low', 'technician-job-workflow-tracker' ),
		'normal' => __( 'Normal', 'technician-job-workflow-tracker' ),
		'high'   => __( 'High', 'technician-job-workflow-tracker' ),
		'urgent' => __( 'Urgent', 'technician-job-workflow-tracker' ),
	);
}

function tjwt_get_field_types() {
	return array(
		'text'     => __( 'Text', 'technician-job-workflow-tracker' ),
		'textarea' => __( 'Textarea', 'technician-job-workflow-tracker' ),
		'number'   => __( 'Number', 'technician-job-workflow-tracker' ),
		'date'     => __( 'Date', 'technician-job-workflow-tracker' ),
		'email'    => __( 'Email', 'technician-job-workflow-tracker' ),
		'select'   => __( 'Select Dropdown', 'technician-job-workflow-tracker' ),
		'checkbox' => __( 'Checkbox', 'technician-job-workflow-tracker' ),
	);
}

/**
 * Industry Starter Workflow Templates (1-Click Import in Admin & Demo Pack)
 */
function tjwt_get_starter_templates() {
	return array(
		'ac_servicing'    => array(
			'title'       => __( 'AC Servicing & Gas Check', 'technician-job-workflow-tracker' ),
			'description' => __( 'Standard preventive maintenance, filter wash, electrical inspection, and cooling performance check.', 'technician-job-workflow-tracker' ),
			'steps'       => array(
				array(
					'id'       => 'step_ac_1',
					'label'    => __( 'Inspect indoor and outdoor AC units for physical damage or water leakage', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_ac_2',
					'label'    => __( 'Check power supply, earthing, and PCB wiring connections', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_ac_3',
					'label'    => __( 'Wash indoor air filters and clean evaporator cooling coils', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_ac_4',
					'label'    => __( 'Check refrigerant gas pressure and top up if required', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_ac_5',
					'label'    => __( 'Test grille air temperature and cooling performance', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
			),
			'fields'      => array(
				array(
					'key'      => 'ac_brand',
					'label'    => __( 'AC Brand', 'technician-job-workflow-tracker' ),
					'type'     => 'select',
					'options'  => 'Daikin, LG, Voltas, Blue Star, Carrier, Samsung, Other',
					'required' => 1,
				),
				array(
					'key'      => 'ac_units',
					'label'    => __( 'Number of AC Units', 'technician-job-workflow-tracker' ),
					'type'     => 'number',
					'options'  => '',
					'required' => 1,
				),
				array(
					'key'      => 'customer_complaint',
					'label'    => __( 'Reported Issue / Complaint', 'technician-job-workflow-tracker' ),
					'type'     => 'textarea',
					'options'  => '',
					'required' => 0,
				),
			),
		),
		'plumbing_repair' => array(
			'title'       => __( 'Plumbing Inspection & Leak Repair', 'technician-job-workflow-tracker' ),
			'description' => __( 'Diagnostic leak tracing, valve/pipe replacement, and water pressure testing.', 'technician-job-workflow-tracker' ),
			'steps'       => array(
				array(
					'id'       => 'step_plumb_1',
					'label'    => __( 'Shut off main water isolation valve and inspect leak point', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_plumb_2',
					'label'    => __( 'Replace damaged pipe fittings, seals, or valves', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_plumb_3',
					'label'    => __( 'Restore water supply and run 10-minute pressure leak check', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
			),
			'fields'      => array(
				array(
					'key'      => 'pipe_material',
					'label'    => __( 'Pipe Type', 'technician-job-workflow-tracker' ),
					'type'     => 'select',
					'options'  => 'CPVC, UPVC, GI, PPR, Copper',
					'required' => 1,
				),
				array(
					'key'      => 'fixture_location',
					'label'    => __( 'Fixture Location', 'technician-job-workflow-tracker' ),
					'type'     => 'text',
					'options'  => '',
					'required' => 1,
				),
			),
		),
		'cctv_install'    => array(
			'title'       => __( 'CCTV Camera Installation & Setup', 'technician-job-workflow-tracker' ),
			'description' => __( 'Camera mounting, cabling, DVR/NVR configuration, and mobile remote viewing setup.', 'technician-job-workflow-tracker' ),
			'steps'       => array(
				array(
					'id'       => 'step_cctv_1',
					'label'    => __( 'Mount cameras at approved blind-spot angles', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_cctv_2',
					'label'    => __( 'Route cabling and connect power supply + DVR/NVR', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
				array(
					'id'       => 'step_cctv_3',
					'label'    => __( 'Verify live feeds, night vision, and mobile app access', 'technician-job-workflow-tracker' ),
					'required' => 1,
				),
			),
			'fields'      => array(
				array(
					'key'      => 'camera_count',
					'label'    => __( 'Total Cameras', 'technician-job-workflow-tracker' ),
					'type'     => 'number',
					'options'  => '',
					'required' => 1,
				),
				array(
					'key'      => 'system_type',
					'label'    => __( 'System Type', 'technician-job-workflow-tracker' ),
					'type'     => 'select',
					'options'  => 'HD Analog (DVR), IP PoE (NVR), Wi-Fi Wireless',
					'required' => 1,
				),
			),
		),
	);
}

/**
 * Import Full Demo Pack (3 Workflows + 2 Sample Technicians + 3 Assigned Sample Jobs)
 */
function tjwt_import_full_demo_pack() {
	$templates = tjwt_get_starter_templates();
	$wf_ids    = array();

	// 1. Create the 3 Starter Workflows
	foreach ( $templates as $tkey => $tpl ) {
		$wf_id = wp_insert_post(
			array(
				'post_title'   => $tpl['title'],
				'post_content' => $tpl['description'],
				'post_type'    => 'tjwt_workflow',
				'post_status'  => 'publish',
			)
		);
		if ( $wf_id && ! is_wp_error( $wf_id ) ) {
			update_post_meta( $wf_id, '_tjwt_workflow_steps', $tpl['steps'] );
			update_post_meta( $wf_id, '_tjwt_workflow_fields', $tpl['fields'] );
			$wf_ids[ $tkey ] = $wf_id;
		}
	}

	// 2. Create 2 Sample Technicians with secure random passwords
	$sample_tech_defs = array(
		'tech1' => array(
			'base_user' => 'rahul.tech',
			'email'     => 'rahul.tech@example.com',
			'name'      => 'Rahul Verma',
			'phone'     => '+91 98320 11223',
			'specialty' => 'HVAC & Plumbing',
		),
		'tech2' => array(
			'base_user' => 'amit.tech',
			'email'     => 'amit.tech@example.com',
			'name'      => 'Amit Sharma',
			'phone'     => '+91 98320 44110',
			'specialty' => 'CCTV & Electrical',
		),
	);

	$created_techs = array();
	foreach ( $sample_tech_defs as $skey => $tdef ) {
		$username = $tdef['base_user'];
		$email    = $tdef['email'];
		$suffix   = 1;
		while ( username_exists( $username ) ) {
			$username = $tdef['base_user'] . $suffix;
			$suffix++;
		}
		$esuffix = 1;
		while ( email_exists( $email ) ) {
			$email = str_replace( '@', '+' . $esuffix . '@', $tdef['email'] );
			$esuffix++;
		}

		$password = wp_generate_password( 12, true, false );
		$uid      = wp_create_user( $username, $password, $email );
		if ( ! is_wp_error( $uid ) ) {
			wp_update_user(
				array(
					'ID'           => $uid,
					'display_name' => $tdef['name'],
					'first_name'   => $tdef['name'],
					'role'         => 'tjwt_technician',
				)
			);
			update_user_meta( $uid, '_tjwt_tech_phone', $tdef['phone'] );
			update_user_meta( $uid, '_tjwt_tech_specialty', $tdef['specialty'] );
			update_user_meta( $uid, '_tjwt_tech_status', 'active' );

			$created_techs[ $skey ] = array(
				'id'       => $uid,
				'name'     => $tdef['name'],
				'username' => $username,
				'password' => $password,
			);
		}
	}

	// 3. Create 3 Assigned Sample Service Jobs linked to the workflows & technicians
	$tech1_id = isset( $created_techs['tech1']['id'] ) ? $created_techs['tech1']['id'] : 0;
	$tech2_id = isset( $created_techs['tech2']['id'] ) ? $created_techs['tech2']['id'] : 0;

	$sample_jobs = array(
		array(
			'title'        => 'Annual Split AC Service - 2 Units',
			'wf_key'       => 'ac_servicing',
			'priority'     => 'high',
			'customer'     => 'Ananya Chatterjee',
			'phone'        => '+91 98001 44556',
			'email'        => 'ananya.c@example.com',
			'address'      => 'Flat 4B, Greenview Residency, Sevoke Road',
			'date'         => current_time( 'Y-m-d' ),
			'tech_id'      => $tech1_id,
			'notes'        => 'Customer prefers morning visit before 12 PM. Carry R32 refrigerant cylinder.',
			'custom_vals'  => array(
				'ac_brand'           => 'Daikin',
				'ac_units'           => '2',
				'customer_complaint' => 'Low cooling in bedroom unit and minor water dripping.',
			),
		),
		array(
			'title'        => 'Kitchen & Main Bathroom Pipe Leak Repair',
			'wf_key'       => 'plumbing_repair',
			'priority'     => 'urgent',
			'customer'     => 'Debashis Roy',
			'phone'        => '+91 98301 77889',
			'email'        => 'debashis.r@example.com',
			'address'      => '18/2 Hill Cart Road, Near City Centre',
			'date'         => current_time( 'Y-m-d' ),
			'tech_id'      => $tech1_id,
			'notes'        => 'Concealed joint seepage behind sink cabinet. Bring 1-inch CPVC couplers.',
			'custom_vals'  => array(
				'pipe_material'    => 'CPVC',
				'fixture_location' => 'Ground Floor Kitchen Sink',
			),
		),
		array(
			'title'        => 'Shop Perimeter 4-Cam IP CCTV Setup',
			'wf_key'       => 'cctv_install',
			'priority'     => 'normal',
			'customer'     => 'Vikram Sen',
			'phone'        => '+91 97330 88990',
			'email'        => 'vikram.sen@example.com',
			'address'      => 'Shop 12, Bidhan Market Main Lane',
			'date'         => gmdate( 'Y-m-d', strtotime( '+1 day', current_time( 'timestamp' ) ) ),
			'tech_id'      => $tech2_id,
			'notes'        => 'Configure remote mobile app viewing on owner phone after NVR setup.',
			'custom_vals'  => array(
				'camera_count' => '4',
				'system_type'  => 'IP PoE (NVR)',
			),
		),
	);

	foreach ( $sample_jobs as $sjob ) {
		$wf_id = isset( $wf_ids[ $sjob['wf_key'] ] ) ? $wf_ids[ $sjob['wf_key'] ] : 0;
		if ( ! $wf_id ) {
			continue;
		}

		$jid = wp_insert_post(
			array(
				'post_title'  => $sjob['title'],
				'post_type'   => 'tjwt_job',
				'post_status' => 'publish',
			)
		);

		if ( $jid && ! is_wp_error( $jid ) ) {
			$status = $sjob['tech_id'] > 0 ? 'assigned' : 'new';
			update_post_meta( $jid, '_tjwt_job_code', tjwt_generate_job_code() );
			update_post_meta( $jid, '_tjwt_workflow_id', $wf_id );
			update_post_meta( $jid, '_tjwt_job_priority', $sjob['priority'] );
			update_post_meta( $jid, '_tjwt_customer_name', $sjob['customer'] );
			update_post_meta( $jid, '_tjwt_customer_phone', $sjob['phone'] );
			update_post_meta( $jid, '_tjwt_customer_email', $sjob['email'] );
			update_post_meta( $jid, '_tjwt_service_address', $sjob['address'] );
			update_post_meta( $jid, '_tjwt_scheduled_date', $sjob['date'] );
			update_post_meta( $jid, '_tjwt_assigned_tech', $sjob['tech_id'] );
			update_post_meta( $jid, '_tjwt_job_notes', $sjob['notes'] );
			update_post_meta( $jid, '_tjwt_job_status', $status );

			$wf_steps = get_post_meta( $wf_id, '_tjwt_workflow_steps', true );
			update_post_meta( $jid, '_tjwt_job_steps', is_array( $wf_steps ) ? $wf_steps : array() );
			update_post_meta( $jid, '_tjwt_completed_steps', array() );
			update_post_meta( $jid, '_tjwt_custom_field_values', $sjob['custom_vals'] );

			tjwt_log_job_history( $jid, __( 'Sample job created via Demo Pack', 'technician-job-workflow-tracker' ) );
			if ( $sjob['tech_id'] > 0 ) {
				$tuser = get_userdata( $sjob['tech_id'] );
				tjwt_log_job_history( $jid, __( 'Technician assigned', 'technician-job-workflow-tracker' ), $tuser ? $tuser->display_name : '' );
			}
		}
	}

	if ( ! empty( $created_techs ) ) {
		set_transient( 'tjwt_demo_pack_credentials', $created_techs, 15 * MINUTE_IN_SECONDS );
	}
}

function tjwt_generate_job_code() {
	$settings = tjwt_get_settings();
	$seq      = absint( get_option( 'tjwt_job_sequence', 1000 ) ) + 1;
	update_option( 'tjwt_job_sequence', $seq );
	return sanitize_text_field( $settings['job_id_prefix'] ) . $seq;
}

function tjwt_log_job_history( $job_id, $action, $details = '', $user_id = 0 ) {
	$job_id = absint( $job_id );
	if ( ! $job_id ) {
		return;
	}
	if ( ! $user_id ) {
		$user_id = get_current_user_id();
	}
	$user      = get_userdata( $user_id );
	$user_name = $user ? $user->display_name : __( 'System', 'technician-job-workflow-tracker' );

	$history = get_post_meta( $job_id, '_tjwt_job_history', true );
	if ( ! is_array( $history ) ) {
		$history = array();
	}

	$history[] = array(
		'timestamp' => current_time( 'mysql' ),
		'user_id'   => absint( $user_id ),
		'user_name' => sanitize_text_field( $user_name ),
		'action'    => sanitize_text_field( $action ),
		'details'   => sanitize_textarea_field( $details ),
	);

	update_post_meta( $job_id, '_tjwt_job_history', $history );
}

function tjwt_calculate_job_progress( $job_id ) {
	$settings  = tjwt_get_settings();
	$steps     = get_post_meta( $job_id, '_tjwt_job_steps', true );
	$completed = get_post_meta( $job_id, '_tjwt_completed_steps', true );
	$photos    = get_post_meta( $job_id, '_tjwt_job_photos', true );

	if ( ! is_array( $steps ) ) {
		$steps = array();
	}
	if ( ! is_array( $completed ) ) {
		$completed = array();
	}
	if ( ! is_array( $photos ) ) {
		$photos = array();
	}

	$valid_photos = array();
	foreach ( $photos as $att_id ) {
		if ( wp_get_attachment_url( absint( $att_id ) ) ) {
			$valid_photos[] = absint( $att_id );
		}
	}

	$photo_count = count( $valid_photos );
	$min_photos  = max( 1, absint( $settings['min_photos_per_job'] ) );

	$total          = count( $steps );
	$done           = 0;
	$required_total = 0;
	$required_done  = 0;

	foreach ( $steps as $step ) {
		$sid         = isset( $step['id'] ) ? (string) $step['id'] : '';
		$is_required = ! empty( $step['required'] );
		$is_done     = in_array( $sid, $completed, true );

		if ( $is_done ) {
			$done++;
		}
		if ( $is_required ) {
			$required_total++;
			if ( $is_done ) {
				$required_done++;
			}
		}
	}

	$percent      = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 0;
	$steps_ready  = ( $required_done >= $required_total );
	$photos_ready = ( $photo_count >= $min_photos );

	return array(
		'total'          => $total,
		'done'           => $done,
		'required_total' => $required_total,
		'required_done'  => $required_done,
		'photo_count'    => $photo_count,
		'min_photos'     => $min_photos,
		'steps_ready'    => $steps_ready,
		'photos_ready'   => $photos_ready,
		'can_complete'   => ( $steps_ready && $photos_ready ),
		'percent'        => $percent,
	);
}

function tjwt_format_date( $date_string ) {
	if ( empty( $date_string ) ) {
		return '—';
	}
	$settings = tjwt_get_settings();
	$ts       = strtotime( $date_string );
	if ( ! $ts ) {
		return esc_html( $date_string );
	}
	return date_i18n( $settings['date_format'], $ts );
}

function tjwt_is_technician_active( $user_id ) {
	return ( 'inactive' !== get_user_meta( absint( $user_id ), '_tjwt_tech_status', true ) );
}

function tjwt_maybe_send_notification( $type, $job_id ) {
	$settings = tjwt_get_settings();
	$job      = get_post( $job_id );
	if ( ! $job ) {
		return;
	}
	$job_code = get_post_meta( $job_id, '_tjwt_job_code', true );

	if ( 'assigned' === $type && ! empty( $settings['notify_tech_assigned'] ) ) {
		$tech_id = absint( get_post_meta( $job_id, '_tjwt_assigned_tech', true ) );
		$tech    = get_userdata( $tech_id );
		if ( $tech && is_email( $tech->user_email ) ) {
			/* translators: 1: Job code, 2: Job title */
			$subject = sprintf( __( '[%1$s] New Job Assigned: %2$s', 'technician-job-workflow-tracker' ), $job_code, $job->post_title );
			$portal  = tjwt_get_portal_url();
			$message = sprintf(
				/* translators: 1: Technician name, 2: Job code, 3: Job title, 4: Scheduled date, 5: Customer name, 6: Service address, 7: Portal URL */
				__(
					'Hello %1$s,

You have been assigned to job %2$s (%3$s).
Scheduled Date: %4$s
Customer: %5$s
Address: %6$s

View details in your Technician Portal: %7$s',
					'technician-job-workflow-tracker'
				),
				$tech->display_name,
				$job_code,
				$job->post_title,
				get_post_meta( $job_id, '_tjwt_scheduled_date', true ),
				get_post_meta( $job_id, '_tjwt_customer_name', true ),
				get_post_meta( $job_id, '_tjwt_service_address', true ),
				$portal ? $portal : home_url()
			);
			wp_mail( $tech->user_email, $subject, $message );
		}
	}

	if ( 'completed' === $type && ! empty( $settings['notify_admin_complete'] ) ) {
		$admin_email = get_option( 'admin_email' );
		if ( is_email( $admin_email ) ) {
			/* translators: 1: Job code, 2: Job title */
			$subject = sprintf( __( '[%1$s] Job Completed: %2$s', 'technician-job-workflow-tracker' ), $job_code, $job->post_title );
			$message = sprintf(
				/* translators: 1: Job code, 2: Job title, 3: Customer name, 4: Admin job view URL */
				__(
					'Job %1$s (%2$s) has been marked as Completed.
Customer: %3$s
Review in WordPress Admin: %4$s',
					'technician-job-workflow-tracker'
				),
				$job_code,
				$job->post_title,
				get_post_meta( $job_id, '_tjwt_customer_name', true ),
				admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job_id )
			);
			wp_mail( $admin_email, $subject, $message );
		}
	}
}

/**
 * 4. Register Top-Level Admin Menu & Submenus
 */
function tjwt_register_admin_menus() {
	$cap         = 'manage_options';
	$parent_slug = 'tjwt-dashboard';

	add_menu_page(
		__( 'Job & Workflow Tracker', 'technician-job-workflow-tracker' ),
		__( 'Job Tracker', 'technician-job-workflow-tracker' ),
		$cap,
		$parent_slug,
		'tjwt_render_overview_page',
		'dashicons-hammer',
		26
	);

	add_submenu_page(
		$parent_slug,
		__( 'Overview', 'technician-job-workflow-tracker' ),
		__( 'Overview', 'technician-job-workflow-tracker' ),
		$cap,
		$parent_slug,
		'tjwt_render_overview_page'
	);

	add_submenu_page(
		$parent_slug,
		__( 'Workflows', 'technician-job-workflow-tracker' ),
		__( 'Workflows', 'technician-job-workflow-tracker' ),
		$cap,
		'tjwt-workflows',
		'tjwt_render_workflows_page'
	);

	add_submenu_page(
		$parent_slug,
		__( 'Jobs', 'technician-job-workflow-tracker' ),
		__( 'Jobs', 'technician-job-workflow-tracker' ),
		$cap,
		'tjwt-jobs',
		'tjwt_render_jobs_page'
	);

	add_submenu_page(
		$parent_slug,
		__( 'Technicians', 'technician-job-workflow-tracker' ),
		__( 'Technicians', 'technician-job-workflow-tracker' ),
		$cap,
		'tjwt-technicians',
		'tjwt_render_technicians_page'
	);

	add_submenu_page(
		$parent_slug,
		__( 'Settings', 'technician-job-workflow-tracker' ),
		__( 'Settings', 'technician-job-workflow-tracker' ),
		$cap,
		'tjwt-settings',
		'tjwt_render_settings_page'
	);
}
add_action( 'admin_menu', 'tjwt_register_admin_menus', 9 );

/**
 * 5. Enqueue Separate Admin CSS & JS Files
 */
function tjwt_enqueue_admin_assets( $hook ) {
	if ( false === strpos( $hook, 'tjwt-' ) ) {
		return;
	}

	wp_enqueue_style(
		'tjwt-admin-style',
		TJWT_PLUGIN_URL . 'assets/css/tjwt-admin.css',
		array(),
		TJWT_VERSION
	);

	wp_enqueue_script(
		'tjwt-admin-script',
		TJWT_PLUGIN_URL . 'assets/js/tjwt-admin.js',
		array( 'jquery' ),
		TJWT_VERSION,
		true
	);

	wp_localize_script(
		'tjwt-admin-script',
		'tjwtAdminData',
		array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'tjwt_admin_ajax_nonce' ),
			'portalNonce' => wp_create_nonce( 'tjwt_portal_nonce' ),
			'i18n'        => array(
				'confirmDelete'   => __( 'Are you sure you want to delete this item? This action cannot be undone.', 'technician-job-workflow-tracker' ),
				'confirmReset'    => __( 'WARNING: This will permanently erase ALL workflows, jobs, uploaded job photos, logs, and settings! Are you absolutely sure?', 'technician-job-workflow-tracker' ),
				'confirmDemoPack' => __( 'Import the Full Demo Pack (3 Workflows + 2 Sample Technicians + 3 Assigned Sample Jobs)?', 'technician-job-workflow-tracker' ),
				'stepPlaceholder' => __( 'Describe workflow step...', 'technician-job-workflow-tracker' ),
				'requiredLabel'   => __( 'Required', 'technician-job-workflow-tracker' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'tjwt_enqueue_admin_assets' );

/**
 * 6. Handle Admin Form Submissions & Actions
 */
function tjwt_handle_admin_actions() {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Import Full Demo Pack (3 Workflows + 2 Sample Technicians + 3 Assigned Sample Jobs)
	if ( isset( $_GET['page'], $_GET['action'], $_GET['_wpnonce'] )
		&& 'tjwt-dashboard' === $_GET['page']
		&& 'import_demo_pack' === $_GET['action']
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tjwt_import_demo_pack' ) ) {
		tjwt_import_full_demo_pack();
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-dashboard&msg=demo_imported' ) );
		exit;
	}

	// Save Workflow
	if ( isset( $_POST['tjwt_save_workflow_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_save_workflow_nonce'] ) ), 'tjwt_save_workflow' ) ) {
		$wf_id       = isset( $_POST['workflow_id'] ) ? absint( $_POST['workflow_id'] ) : 0;
		$title       = isset( $_POST['workflow_title'] ) ? sanitize_text_field( wp_unslash( $_POST['workflow_title'] ) ) : '';
		$description = isset( $_POST['workflow_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['workflow_description'] ) ) : '';

		if ( empty( $title ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-workflows&action=edit&workflow_id=' . $wf_id . '&err=empty_title' ) );
			exit;
		}

		$post_data = array(
			'post_title'   => $title,
			'post_content' => $description,
			'post_type'    => 'tjwt_workflow',
			'post_status'  => 'publish',
		);

		if ( $wf_id > 0 && 'tjwt_workflow' === get_post_type( $wf_id ) ) {
			$post_data['ID'] = $wf_id;
			wp_update_post( $post_data );
		} else {
			$wf_id = wp_insert_post( $post_data );
		}

		$steps = array();
		if ( isset( $_POST['steps'] ) && is_array( $_POST['steps'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( wp_unslash( $_POST['steps'] ) as $step ) {
				$label = isset( $step['label'] ) ? sanitize_text_field( $step['label'] ) : '';
				if ( '' === $label ) {
					continue;
				}
				$sid     = ! empty( $step['id'] ) ? sanitize_key( $step['id'] ) : 'step_' . wp_generate_password( 8, false );
				$steps[] = array(
					'id'       => $sid,
					'label'    => $label,
					'required' => ! empty( $step['required'] ) ? 1 : 0,
				);
			}
		}
		update_post_meta( $wf_id, '_tjwt_workflow_steps', $steps );

		$fields        = array();
		$allowed_types = array_keys( tjwt_get_field_types() );
		if ( isset( $_POST['custom_fields'] ) && is_array( $_POST['custom_fields'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( wp_unslash( $_POST['custom_fields'] ) as $field ) {
				$flabel = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
				if ( '' === $flabel ) {
					continue;
				}
				$ftype    = isset( $field['type'] ) && in_array( $field['type'], $allowed_types, true ) ? $field['type'] : 'text';
				$foptions = isset( $field['options'] ) ? sanitize_text_field( $field['options'] ) : '';
				$fkey     = ! empty( $field['key'] ) ? sanitize_key( $field['key'] ) : sanitize_key( $flabel ) . '_' . wp_generate_password( 4, false );

				$fields[] = array(
					'key'      => $fkey,
					'label'    => $flabel,
					'type'     => $ftype,
					'options'  => $foptions,
					'required' => ! empty( $field['required'] ) ? 1 : 0,
				);
			}
		}
		update_post_meta( $wf_id, '_tjwt_workflow_fields', $fields );

		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-workflows&msg=saved' ) );
		exit;
	}

	// Delete Workflow
	if ( isset( $_GET['page'], $_GET['action'], $_GET['workflow_id'], $_GET['_wpnonce'] )
		&& 'tjwt-workflows' === $_GET['page']
		&& 'delete' === $_GET['action']
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tjwt_delete_workflow_' . absint( $_GET['workflow_id'] ) ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wf_id = absint( $_GET['workflow_id'] );
		if ( 'tjwt_workflow' === get_post_type( $wf_id ) ) {
			wp_delete_post( $wf_id, true );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-workflows&msg=deleted' ) );
		exit;
	}

	// Export Jobs CSV
	if ( isset( $_GET['page'], $_GET['action'], $_GET['_wpnonce'] )
		&& 'tjwt-jobs' === $_GET['page']
		&& 'export_csv' === $_GET['action']
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tjwt_export_jobs_csv' ) ) {
		$jobs = get_posts(
			array(
				'post_type'      => 'tjwt_job',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$statuses   = tjwt_get_job_statuses();
		$priorities = tjwt_get_job_priorities();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=service-jobs-' . gmdate( 'Y-m-d' ) . '.csv' );

		$output = fopen( 'php://output', 'w' );
		fputcsv( $output, array( 'Job ID', 'Title', 'Workflow', 'Priority', 'Customer Name', 'Customer Phone', 'Customer Email', 'Service Address', 'Scheduled Date', 'Technician', 'Progress %', 'Status' ) );

		foreach ( $jobs as $job ) {
			$wf_id    = absint( get_post_meta( $job->ID, '_tjwt_workflow_id', true ) );
			$tech_id  = absint( get_post_meta( $job->ID, '_tjwt_assigned_tech', true ) );
			$tech     = $tech_id ? get_userdata( $tech_id ) : null;
			$st       = get_post_meta( $job->ID, '_tjwt_job_status', true );
			$prio     = get_post_meta( $job->ID, '_tjwt_job_priority', true ) ?: 'normal';
			$progress = tjwt_calculate_job_progress( $job->ID );

			fputcsv(
				$output,
				array(
					get_post_meta( $job->ID, '_tjwt_job_code', true ),
					$job->post_title,
					$wf_id ? get_the_title( $wf_id ) : '',
					$priorities[ $prio ] ?? $prio,
					get_post_meta( $job->ID, '_tjwt_customer_name', true ),
					get_post_meta( $job->ID, '_tjwt_customer_phone', true ),
					get_post_meta( $job->ID, '_tjwt_customer_email', true ),
					get_post_meta( $job->ID, '_tjwt_service_address', true ),
					get_post_meta( $job->ID, '_tjwt_scheduled_date', true ),
					$tech ? $tech->display_name : 'Unassigned',
					$progress['percent'] . '%',
					$statuses[ $st ] ?? $st,
				)
			);
		}
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	// Save Job
	if ( isset( $_POST['tjwt_save_job_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_save_job_nonce'] ) ), 'tjwt_save_job' ) ) {
		$job_id             = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$is_new             = ( 0 === $job_id );
		$job_title          = isset( $_POST['job_title'] ) ? sanitize_text_field( wp_unslash( $_POST['job_title'] ) ) : '';
		$workflow_id        = isset( $_POST['workflow_id'] ) ? absint( $_POST['workflow_id'] ) : 0;
		$customer_name      = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
		$customer_phone     = isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '';
		$customer_email     = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
		$service_address    = isset( $_POST['service_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['service_address'] ) ) : '';
		$scheduled_date     = isset( $_POST['scheduled_date'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_date'] ) ) : '';
		$assigned_tech      = isset( $_POST['assigned_tech'] ) ? absint( $_POST['assigned_tech'] ) : 0;
		$job_notes          = isset( $_POST['job_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['job_notes'] ) ) : '';
		$allowed_statuses   = array_keys( tjwt_get_job_statuses() );
		$allowed_priorities = array_keys( tjwt_get_job_priorities() );
		$settings           = tjwt_get_settings();
		$job_status         = isset( $_POST['job_status'] ) && in_array( $_POST['job_status'], $allowed_statuses, true ) ? sanitize_key( $_POST['job_status'] ) : $settings['default_status'];
		$job_priority       = isset( $_POST['job_priority'] ) && in_array( $_POST['job_priority'], $allowed_priorities, true ) ? sanitize_key( $_POST['job_priority'] ) : 'normal';

		if ( empty( $job_title ) || ! $workflow_id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-jobs&action=edit&job_id=' . $job_id . '&err=missing_fields' ) );
			exit;
		}

		$old_tech   = $is_new ? 0 : absint( get_post_meta( $job_id, '_tjwt_assigned_tech', true ) );
		$old_status = $is_new ? '' : get_post_meta( $job_id, '_tjwt_job_status', true );
		$old_wf     = $is_new ? 0 : absint( get_post_meta( $job_id, '_tjwt_workflow_id', true ) );

		if ( $assigned_tech > 0 && 'new' === $job_status && $is_new ) {
			$job_status = 'assigned';
		}

		$post_data = array(
			'post_title'  => $job_title,
			'post_type'   => 'tjwt_job',
			'post_status' => 'publish',
		);

		if ( ! $is_new && 'tjwt_job' === get_post_type( $job_id ) ) {
			$post_data['ID'] = $job_id;
			wp_update_post( $post_data );
		} else {
			$job_id = wp_insert_post( $post_data );
			update_post_meta( $job_id, '_tjwt_job_code', tjwt_generate_job_code() );
			/* translators: %s: Job status */
			$tjwt_created_detail = sprintf( __( 'Status: %s', 'technician-job-workflow-tracker' ), $job_status );
			tjwt_log_job_history( $job_id, __( 'Job created', 'technician-job-workflow-tracker' ), $tjwt_created_detail );
		}

		update_post_meta( $job_id, '_tjwt_workflow_id', $workflow_id );
		update_post_meta( $job_id, '_tjwt_customer_name', $customer_name );
		update_post_meta( $job_id, '_tjwt_customer_phone', $customer_phone );
		update_post_meta( $job_id, '_tjwt_customer_email', $customer_email );
		update_post_meta( $job_id, '_tjwt_service_address', $service_address );
		update_post_meta( $job_id, '_tjwt_scheduled_date', $scheduled_date );
		update_post_meta( $job_id, '_tjwt_assigned_tech', $assigned_tech );
		update_post_meta( $job_id, '_tjwt_job_notes', $job_notes );
		update_post_meta( $job_id, '_tjwt_job_status', $job_status );
		update_post_meta( $job_id, '_tjwt_job_priority', $job_priority );

		if ( $is_new || $old_wf !== $workflow_id ) {
			$wf_steps = get_post_meta( $workflow_id, '_tjwt_workflow_steps', true );
			update_post_meta( $job_id, '_tjwt_job_steps', is_array( $wf_steps ) ? $wf_steps : array() );
			update_post_meta( $job_id, '_tjwt_completed_steps', array() );
		}

		$wf_fields     = get_post_meta( $workflow_id, '_tjwt_workflow_fields', true );
		$custom_values = array();
		if ( is_array( $wf_fields ) && isset( $_POST['tjwt_custom'] ) && is_array( $_POST['tjwt_custom'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_custom = wp_unslash( $_POST['tjwt_custom'] );
			foreach ( $wf_fields as $field ) {
				$fkey = $field['key'];
				$val  = isset( $raw_custom[ $fkey ] ) ? $raw_custom[ $fkey ] : '';
				switch ( $field['type'] ) {
					case 'textarea':
						$custom_values[ $fkey ] = sanitize_textarea_field( $val );
						break;
					case 'email':
						$custom_values[ $fkey ] = sanitize_email( $val );
						break;
					case 'number':
						$custom_values[ $fkey ] = is_numeric( $val ) ? floatval( $val ) : '';
						break;
					case 'checkbox':
						$custom_values[ $fkey ] = ! empty( $val ) ? '1' : '0';
						break;
					default:
						$custom_values[ $fkey ] = sanitize_text_field( $val );
						break;
				}
			}
		}
		update_post_meta( $job_id, '_tjwt_custom_field_values', $custom_values );

		if ( $assigned_tech > 0 && $assigned_tech !== $old_tech ) {
			$tech_user = get_userdata( $assigned_tech );
			$tech_name = $tech_user ? $tech_user->display_name : '#' . $assigned_tech;
			tjwt_log_job_history( $job_id, __( 'Technician assigned', 'technician-job-workflow-tracker' ), $tech_name );
			tjwt_maybe_send_notification( 'assigned', $job_id );
		}

		if ( ! $is_new && $job_status !== $old_status ) {
			$statuses = tjwt_get_job_statuses();
			$label    = isset( $statuses[ $job_status ] ) ? $statuses[ $job_status ] : $job_status;
			if ( 'on_hold' === $job_status ) {
				tjwt_log_job_history( $job_id, __( 'Job put on hold', 'technician-job-workflow-tracker' ) );
			} elseif ( 'completed' === $job_status ) {
				tjwt_log_job_history( $job_id, __( 'Job completed', 'technician-job-workflow-tracker' ) );
			} else {
				tjwt_log_job_history( $job_id, __( 'Status updated by Admin', 'technician-job-workflow-tracker' ), $label );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job_id . '&msg=saved' ) );
		exit;
	}

	// Quick Admin Job Status Override
	if ( isset( $_POST['tjwt_admin_override_status_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_admin_override_status_nonce'] ) ), 'tjwt_admin_override_status' ) ) {
		$job_id           = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$new_status       = isset( $_POST['override_status'] ) ? sanitize_key( wp_unslash( $_POST['override_status'] ) ) : '';
		$override_reason  = isset( $_POST['override_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['override_reason'] ) ) : '';
		$allowed_statuses = tjwt_get_job_statuses();

		if ( 'tjwt_job' === get_post_type( $job_id ) && isset( $allowed_statuses[ $new_status ] ) ) {
			update_post_meta( $job_id, '_tjwt_job_status', $new_status );
			$detail = $allowed_statuses[ $new_status ] . ( $override_reason ? ' — ' . $override_reason : '' );
			tjwt_log_job_history( $job_id, __( 'Job status changed by Admin', 'technician-job-workflow-tracker' ), $detail );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job_id . '&msg=status_updated' ) );
		exit;
	}

	// Delete Job
	if ( isset( $_GET['page'], $_GET['action'], $_GET['job_id'], $_GET['_wpnonce'] )
		&& 'tjwt-jobs' === $_GET['page']
		&& 'delete' === $_GET['action']
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tjwt_delete_job_' . absint( $_GET['job_id'] ) ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$job_id = absint( $_GET['job_id'] );
		if ( 'tjwt_job' === get_post_type( $job_id ) ) {
			wp_delete_post( $job_id, true );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-jobs&msg=deleted' ) );
		exit;
	}

	// Save Customer Confirmation
	if ( isset( $_POST['tjwt_save_confirmation_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_save_confirmation_nonce'] ) ), 'tjwt_save_confirmation' ) ) {
		$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		if ( 'tjwt_job' === get_post_type( $job_id ) ) {
			$confirmation = array(
				'customer_name'  => isset( $_POST['confirm_customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_customer_name'] ) ) : '',
				'date'           => isset( $_POST['confirm_date'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_date'] ) ) : '',
				'notes'          => isset( $_POST['confirm_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['confirm_notes'] ) ) : '',
				'signature_type' => 'manual_record',
				'signature_data' => '',
				'recorded_by'    => get_current_user_id(),
				'recorded_at'    => current_time( 'mysql' ),
			);
			update_post_meta( $job_id, '_tjwt_customer_confirmation', $confirmation );
			/* translators: 1: Customer name, 2: Confirmation date */
			$tjwt_confirm_detail = sprintf( __( 'Confirmed by %1$s on %2$s', 'technician-job-workflow-tracker' ), $confirmation['customer_name'], $confirmation['date'] );
			tjwt_log_job_history(
				$job_id,
				__( 'Customer confirmation recorded', 'technician-job-workflow-tracker' ),
				$tjwt_confirm_detail
			);
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job_id . '&msg=confirmed' ) );
		exit;
	}

	// Add Technician
	if ( isset( $_POST['tjwt_add_tech_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_add_tech_nonce'] ) ), 'tjwt_add_tech' ) ) {
		$username  = isset( $_POST['tech_username'] ) ? sanitize_user( wp_unslash( $_POST['tech_username'] ) ) : '';
		$email     = isset( $_POST['tech_email'] ) ? sanitize_email( wp_unslash( $_POST['tech_email'] ) ) : '';
		$full_name = isset( $_POST['tech_name'] ) ? sanitize_text_field( wp_unslash( $_POST['tech_name'] ) ) : '';
		$phone     = isset( $_POST['tech_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['tech_phone'] ) ) : '';
		$specialty = isset( $_POST['tech_specialty'] ) ? sanitize_text_field( wp_unslash( $_POST['tech_specialty'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password = isset( $_POST['tech_password'] ) ? wp_unslash( $_POST['tech_password'] ) : wp_generate_password( 12, true );

		if ( empty( $username ) || ! is_email( $email ) || username_exists( $username ) || email_exists( $email ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&err=invalid_user' ) );
			exit;
		}

		$user_id = wp_create_user( $username, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&err=create_failed' ) );
			exit;
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $full_name ? $full_name : $username,
				'first_name'   => $full_name,
				'role'         => 'tjwt_technician',
			)
		);
		update_user_meta( $user_id, '_tjwt_tech_phone', $phone );
		update_user_meta( $user_id, '_tjwt_tech_specialty', $specialty );
		update_user_meta( $user_id, '_tjwt_tech_status', 'active' );

		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&msg=tech_added' ) );
		exit;
	}

	// Edit Technician
	if ( isset( $_POST['tjwt_edit_tech_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_edit_tech_nonce'] ) ), 'tjwt_edit_tech' ) ) {
		$tech_id   = isset( $_POST['tech_id'] ) ? absint( $_POST['tech_id'] ) : 0;
		$tech_user = get_userdata( $tech_id );

		if ( ! $tech_user || ! in_array( 'tjwt_technician', (array) $tech_user->roles, true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&err=not_found' ) );
			exit;
		}

		$full_name = isset( $_POST['tech_name'] ) ? sanitize_text_field( wp_unslash( $_POST['tech_name'] ) ) : '';
		$email     = isset( $_POST['tech_email'] ) ? sanitize_email( wp_unslash( $_POST['tech_email'] ) ) : '';
		$phone     = isset( $_POST['tech_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['tech_phone'] ) ) : '';
		$specialty = isset( $_POST['tech_specialty'] ) ? sanitize_text_field( wp_unslash( $_POST['tech_specialty'] ) ) : '';
		$status    = isset( $_POST['tech_status'] ) && 'inactive' === $_POST['tech_status'] ? 'inactive' : 'active';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$new_pass = isset( $_POST['tech_password'] ) ? wp_unslash( $_POST['tech_password'] ) : '';

		if ( ! is_email( $email ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&action=edit&tech_id=' . $tech_id . '&err=invalid_email' ) );
			exit;
		}

		$existing_email_owner = email_exists( $email );
		if ( $existing_email_owner && absint( $existing_email_owner ) !== $tech_id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&action=edit&tech_id=' . $tech_id . '&err=email_in_use' ) );
			exit;
		}

		$update_data = array(
			'ID'           => $tech_id,
			'user_email'   => $email,
			'display_name' => $full_name ? $full_name : $tech_user->user_login,
			'first_name'   => $full_name,
		);
		if ( '' !== trim( $new_pass ) ) {
			$update_data['user_pass'] = $new_pass;
		}

		wp_update_user( $update_data );
		update_user_meta( $tech_id, '_tjwt_tech_phone', $phone );
		update_user_meta( $tech_id, '_tjwt_tech_specialty', $specialty );
		update_user_meta( $tech_id, '_tjwt_tech_status', $status );

		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&msg=tech_updated' ) );
		exit;
	}

	// Delete Technician
	if ( isset( $_GET['page'], $_GET['action'], $_GET['tech_id'], $_GET['_wpnonce'] )
		&& 'tjwt-technicians' === $_GET['page']
		&& 'delete_tech' === $_GET['action']
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tjwt_delete_tech_' . absint( $_GET['tech_id'] ) ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tech_id   = absint( $_GET['tech_id'] );
		$tech_user = get_userdata( $tech_id );

		if ( $tech_user && in_array( 'tjwt_technician', (array) $tech_user->roles, true ) && ! user_can( $tech_id, 'manage_options' ) ) {
			$assigned_jobs = get_posts(
				array(
					'post_type'      => 'tjwt_job',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_key'       => '_tjwt_assigned_tech',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'meta_value'     => $tech_id,
				)
			);
			foreach ( $assigned_jobs as $jid ) {
				update_post_meta( $jid, '_tjwt_assigned_tech', 0 );
				tjwt_log_job_history( $jid, __( 'Technician unassigned (account deleted)', 'technician-job-workflow-tracker' ), $tech_user->display_name );
			}

			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $tech_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&msg=tech_deleted' ) );
		exit;
	}

	// Toggle Technician Status
	if ( isset( $_GET['page'], $_GET['action'], $_GET['tech_id'], $_GET['_wpnonce'] )
		&& 'tjwt-technicians' === $_GET['page']
		&& 'toggle_status' === $_GET['action']
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tjwt_toggle_tech_' . absint( $_GET['tech_id'] ) ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tech_id = absint( $_GET['tech_id'] );
		$current = get_user_meta( $tech_id, '_tjwt_tech_status', true );
		update_user_meta( $tech_id, '_tjwt_tech_status', ( 'inactive' === $current ) ? 'active' : 'inactive' );
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-technicians&msg=status_updated' ) );
		exit;
	}

	// Save Settings
	if ( isset( $_POST['tjwt_save_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_save_settings_nonce'] ) ), 'tjwt_save_settings' ) ) {
		$allowed_statuses = array_keys( tjwt_get_job_statuses() );
		$default_status   = isset( $_POST['default_status'] ) && in_array( $_POST['default_status'], $allowed_statuses, true ) ? sanitize_key( $_POST['default_status'] ) : 'new';

		$settings = array(
			'job_id_prefix'         => isset( $_POST['job_id_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id_prefix'] ) ) : 'JOB-',
			'default_status'        => $default_status,
			'min_photos_per_job'    => isset( $_POST['min_photos_per_job'] ) ? max( 1, min( 20, absint( $_POST['min_photos_per_job'] ) ) ) : 1,
			'max_photos_per_job'    => isset( $_POST['max_photos_per_job'] ) ? max( 1, min( 50, absint( $_POST['max_photos_per_job'] ) ) ) : 10,
			'max_photo_size_mb'     => isset( $_POST['max_photo_size_mb'] ) ? max( 1, min( 25, absint( $_POST['max_photo_size_mb'] ) ) ) : 5,
			'portal_page_id'        => isset( $_POST['portal_page_id'] ) ? absint( $_POST['portal_page_id'] ) : 0,
			'date_format'           => isset( $_POST['date_format'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format'] ) ) : 'Y-m-d',
			'notify_tech_assigned'  => ! empty( $_POST['notify_tech_assigned'] ) ? 1 : 0,
			'notify_admin_complete' => ! empty( $_POST['notify_admin_complete'] ) ? 1 : 0,
			'delete_data_uninstall' => ! empty( $_POST['delete_data_uninstall'] ) ? 1 : 0,
		);

		update_option( 'tjwt_settings', $settings );
		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-settings&msg=saved' ) );
		exit;
	}

	// Factory Reset All Plugin Data
	if ( isset( $_POST['tjwt_reset_plugin_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tjwt_reset_plugin_nonce'] ) ), 'tjwt_reset_plugin_data' ) ) {
		$confirm_text = isset( $_POST['tjwt_reset_confirm_text'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['tjwt_reset_confirm_text'] ) ) ) : '';
		if ( 'RESET' !== strtoupper( $confirm_text ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tjwt-settings&err=reset_confirm' ) );
			exit;
		}

		$remove_techs = ! empty( $_POST['tjwt_reset_delete_techs'] );
		tjwt_purge_all_plugin_data( $remove_techs );
		tjwt_activate_plugin();

		wp_safe_redirect( admin_url( 'admin.php?page=tjwt-settings&msg=reset_done' ) );
		exit;
	}
}
add_action( 'admin_init', 'tjwt_handle_admin_actions' );

/**
 * 7. Admin Pages Rendering
 */
function tjwt_render_overview_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'technician-job-workflow-tracker' ) );
	}

	$workflows_count = wp_count_posts( 'tjwt_workflow' )->publish ?? 0;
	$all_jobs        = get_posts(
		array(
			'post_type'      => 'tjwt_job',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	$total_jobs     = count( $all_jobs );
	$pending_jobs   = 0;
	$progress_jobs  = 0;
	$completed_jobs = 0;

	foreach ( $all_jobs as $jid ) {
		$st = get_post_meta( $jid, '_tjwt_job_status', true );
		if ( in_array( $st, array( 'new', 'assigned', 'on_hold' ), true ) ) {
			$pending_jobs++;
		} elseif ( 'in_progress' === $st ) {
			$progress_jobs++;
		} elseif ( 'completed' === $st ) {
			$completed_jobs++;
		}
	}

	$recent_jobs = get_posts(
		array(
			'post_type'      => 'tjwt_job',
			'post_status'    => 'publish',
			'posts_per_page' => 8,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	$statuses    = tjwt_get_job_statuses();
	$priorities  = tjwt_get_job_priorities();
	$portal_url  = tjwt_get_portal_url();
	$demo_url    = wp_nonce_url( admin_url( 'admin.php?page=tjwt-dashboard&action=import_demo_pack' ), 'tjwt_import_demo_pack' );
	$demo_creds  = get_transient( 'tjwt_demo_pack_credentials' );
	if ( $demo_creds ) {
		delete_transient( 'tjwt_demo_pack_credentials' );
	}
	?>
	<div class="wrap tjwt-wrap">
		<div class="tjwt-header-bar">
			<h1><?php esc_html_e( 'Technician Job & Workflow Tracker', 'technician-job-workflow-tracker' ); ?></h1>
			<div class="tjwt-header-actions">
				<?php if ( $portal_url ) : ?>
					<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Open Technician Portal', 'technician-job-workflow-tracker' ); ?> &nearr;</a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $demo_url ); ?>" id="tjwt-import-demo-pack-btn" class="button"><?php esc_html_e( 'Import Demo Pack', 'technician-job-workflow-tracker' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-workflows&action=edit' ) ); ?>" class="button button-secondary">+ <?php esc_html_e( 'Create Workflow', 'technician-job-workflow-tracker' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=edit' ) ); ?>" class="button button-primary">+ <?php esc_html_e( 'Create Job', 'technician-job-workflow-tracker' ); ?></a>
			</div>
		</div>

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['msg'] ) && 'demo_imported' === $_GET['msg'] ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><strong><?php esc_html_e( 'Demo Pack Imported!', 'technician-job-workflow-tracker' ); ?></strong> <?php esc_html_e( 'Created 3 reusable workflows, 2 sample technicians, and 3 assigned sample jobs.', 'technician-job-workflow-tracker' ); ?></p>
				<?php if ( is_array( $demo_creds ) && ! empty( $demo_creds ) ) : ?>
					<p><strong><?php esc_html_e( 'Generated Sample Technician Logins (save these now):', 'technician-job-workflow-tracker' ); ?></strong></p>
					<ul style="list-style: disc; margin-left: 20px;">
						<?php foreach ( $demo_creds as $dc ) : ?>
							<li>
								<strong><?php echo esc_html( $dc['name'] ); ?></strong> &mdash;
								<?php esc_html_e( 'Username:', 'technician-job-workflow-tracker' ); ?> <code><?php echo esc_html( $dc['username'] ); ?></code> |
								<?php esc_html_e( 'Password:', 'technician-job-workflow-tracker' ); ?> <code><?php echo esc_html( $dc['password'] ); ?></code>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! $portal_url ) : ?>
			<div class="notice notice-info">
				<p>
					<?php
					printf(
						wp_kses(
							/* translators: %s: settings URL */
							__( '<strong>Setup Tip:</strong> Create a page with the <code>[technician_job_portal]</code> shortcode and select it in <a href="%s">Job Tracker &rarr; Settings</a> so technicians have a direct login portal.', 'technician-job-workflow-tracker' ),
							array(
								'strong' => array(),
								'code'   => array(),
								'a'      => array( 'href' => array() ),
							)
						),
						esc_url( admin_url( 'admin.php?page=tjwt-settings' ) )
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<div class="tjwt-stats-grid">
			<div class="tjwt-stat-card">
				<span class="tjwt-stat-label"><?php esc_html_e( 'Total Workflows', 'technician-job-workflow-tracker' ); ?></span>
				<strong class="tjwt-stat-value"><?php echo esc_html( $workflows_count ); ?></strong>
			</div>
			<div class="tjwt-stat-card">
				<span class="tjwt-stat-label"><?php esc_html_e( 'Total Jobs', 'technician-job-workflow-tracker' ); ?></span>
				<strong class="tjwt-stat-value"><?php echo esc_html( $total_jobs ); ?></strong>
			</div>
			<div class="tjwt-stat-card tjwt-stat-warning">
				<span class="tjwt-stat-label"><?php esc_html_e( 'Pending Jobs', 'technician-job-workflow-tracker' ); ?></span>
				<strong class="tjwt-stat-value"><?php echo esc_html( $pending_jobs ); ?></strong>
			</div>
			<div class="tjwt-stat-card tjwt-stat-info">
				<span class="tjwt-stat-label"><?php esc_html_e( 'In-Progress Jobs', 'technician-job-workflow-tracker' ); ?></span>
				<strong class="tjwt-stat-value"><?php echo esc_html( $progress_jobs ); ?></strong>
			</div>
			<div class="tjwt-stat-card tjwt-stat-success">
				<span class="tjwt-stat-label"><?php esc_html_e( 'Completed Jobs', 'technician-job-workflow-tracker' ); ?></span>
				<strong class="tjwt-stat-value"><?php echo esc_html( $completed_jobs ); ?></strong>
			</div>
		</div>

		<div class="tjwt-card">
			<h2><?php esc_html_e( 'Recent Jobs', 'technician-job-workflow-tracker' ); ?></h2>
			<?php if ( empty( $recent_jobs ) ) : ?>
				<p><?php esc_html_e( 'No jobs created yet. Click "Import Demo Pack" above to populate 3 sample workflows, 2 technicians, and 3 assigned jobs in one click—or create your own workflow template first.', 'technician-job-workflow-tracker' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Job ID', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Job Title', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Priority', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Customer', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Technician', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Scheduled', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Status', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'technician-job-workflow-tracker' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $recent_jobs as $job ) :
							$code     = get_post_meta( $job->ID, '_tjwt_job_code', true );
							$status   = get_post_meta( $job->ID, '_tjwt_job_status', true );
							$priority = get_post_meta( $job->ID, '_tjwt_job_priority', true ) ?: 'normal';
							$tech_id  = absint( get_post_meta( $job->ID, '_tjwt_assigned_tech', true ) );
							$tech     = $tech_id ? get_userdata( $tech_id ) : null;
							?>
							<tr>
								<td><strong><?php echo esc_html( $code ); ?></strong></td>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job->ID ) ); ?>"><?php echo esc_html( $job->post_title ); ?></a></td>
								<td><span class="tjwt-prio tjwt-prio-<?php echo esc_attr( $priority ); ?>"><?php echo esc_html( $priorities[ $priority ] ?? $priority ); ?></span></td>
								<td><?php echo esc_html( get_post_meta( $job->ID, '_tjwt_customer_name', true ) ); ?></td>
								<td><?php echo $tech ? esc_html( $tech->display_name ) : '<em>' . esc_html__( 'Unassigned', 'technician-job-workflow-tracker' ) . '</em>'; ?></td>
								<td><?php echo esc_html( tjwt_format_date( get_post_meta( $job->ID, '_tjwt_scheduled_date', true ) ) ); ?></td>
								<td><span class="tjwt-badge tjwt-badge-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $statuses[ $status ] ?? $status ); ?></span></td>
								<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job->ID ) ); ?>"><?php esc_html_e( 'Manage', 'technician-job-workflow-tracker' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

function tjwt_render_workflows_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'technician-job-workflow-tracker' ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';

	if ( 'edit' === $action ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wf_id       = isset( $_GET['workflow_id'] ) ? absint( $_GET['workflow_id'] ) : 0;
		$wf          = $wf_id ? get_post( $wf_id ) : null;
		$title       = $wf ? $wf->post_title : '';
		$description = $wf ? $wf->post_content : '';
		$steps       = $wf ? get_post_meta( $wf_id, '_tjwt_workflow_steps', true ) : array();
		$fields      = $wf ? get_post_meta( $wf_id, '_tjwt_workflow_fields', true ) : array();
		$field_types = tjwt_get_field_types();
		if ( ! is_array( $steps ) ) {
			$steps = array();
		}
		if ( ! is_array( $fields ) ) {
			$fields = array();
		}
		?>
		<div class="wrap tjwt-wrap">
			<div class="tjwt-header-bar">
				<h1><?php echo $wf_id ? esc_html__( 'Edit Workflow Template', 'technician-job-workflow-tracker' ) : esc_html__( 'Create Workflow Template', 'technician-job-workflow-tracker' ); ?></h1>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-workflows' ) ); ?>" class="button">&larr; <?php esc_html_e( 'Back to Workflows', 'technician-job-workflow-tracker' ); ?></a>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'tjwt_save_workflow', 'tjwt_save_workflow_nonce' ); ?>
				<input type="hidden" name="workflow_id" value="<?php echo esc_attr( $wf_id ); ?>">

				<div class="tjwt-card">
					<h2><?php esc_html_e( 'Workflow Details', 'technician-job-workflow-tracker' ); ?></h2>
					<table class="form-table">
						<tr>
							<th><label for="workflow_title"><?php esc_html_e( 'Workflow Name *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><input type="text" id="workflow_title" name="workflow_title" class="regular-text" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'e.g., AC Servicing, CCTV Installation, Plumbing Repair', 'technician-job-workflow-tracker' ); ?>" required></td>
						</tr>
						<tr>
							<th><label for="workflow_description"><?php esc_html_e( 'Description', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><textarea id="workflow_description" name="workflow_description" rows="3" class="large-text"><?php echo esc_textarea( $description ); ?></textarea></td>
						</tr>
					</table>
				</div>

				<div class="tjwt-card">
					<div class="tjwt-section-head">
						<h2><?php esc_html_e( 'Workflow Steps', 'technician-job-workflow-tracker' ); ?></h2>
						<button type="button" id="tjwt-add-step-btn" class="button button-secondary">+ <?php esc_html_e( 'Add Step', 'technician-job-workflow-tracker' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Define ordered steps technicians follow on-site. Use arrows to reorder.', 'technician-job-workflow-tracker' ); ?></p>

					<div id="tjwt-steps-container" class="tjwt-repeater-list">
						<?php foreach ( $steps as $index => $step ) : ?>
							<div class="tjwt-repeater-row tjwt-step-row">
								<span class="tjwt-step-num"><?php echo esc_html( $index + 1 ); ?>.</span>
								<input type="hidden" name="steps[<?php echo esc_attr( $index ); ?>][id]" value="<?php echo esc_attr( $step['id'] ); ?>">
								<input type="text" name="steps[<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $step['label'] ); ?>" class="regular-text" required>
								<label class="tjwt-inline-check">
									<input type="checkbox" name="steps[<?php echo esc_attr( $index ); ?>][required]" value="1" <?php checked( ! empty( $step['required'] ) ); ?>>
									<?php esc_html_e( 'Required', 'technician-job-workflow-tracker' ); ?>
								</label>
								<button type="button" class="button button-small tjwt-move-up">&uarr;</button>
								<button type="button" class="button button-small tjwt-move-down">&darr;</button>
								<button type="button" class="button button-small tjwt-remove-row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="tjwt-card">
					<div class="tjwt-section-head">
						<h2><?php esc_html_e( 'Custom Job Fields', 'technician-job-workflow-tracker' ); ?></h2>
						<button type="button" id="tjwt-add-field-btn" class="button button-secondary">+ <?php esc_html_e( 'Add Custom Field', 'technician-job-workflow-tracker' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Add service-specific fields (e.g., AC Brand, AC Model, Number of Units). For Select fields, separate options with commas.', 'technician-job-workflow-tracker' ); ?></p>

					<div id="tjwt-fields-container" class="tjwt-repeater-list">
						<?php foreach ( $fields as $fidx => $field ) : ?>
							<div class="tjwt-repeater-row tjwt-field-row">
								<input type="hidden" name="custom_fields[<?php echo esc_attr( $fidx ); ?>][key]" value="<?php echo esc_attr( $field['key'] ); ?>">
								<input type="text" name="custom_fields[<?php echo esc_attr( $fidx ); ?>][label]" value="<?php echo esc_attr( $field['label'] ); ?>" placeholder="<?php esc_attr_e( 'Field Label', 'technician-job-workflow-tracker' ); ?>" required>
								<select name="custom_fields[<?php echo esc_attr( $fidx ); ?>][type]" class="tjwt-field-type-select">
									<?php foreach ( $field_types as $tkey => $tlabel ) : ?>
										<option value="<?php echo esc_attr( $tkey ); ?>" <?php selected( $field['type'], $tkey ); ?>><?php echo esc_html( $tlabel ); ?></option>
									<?php endforeach; ?>
								</select>
								<input type="text" name="custom_fields[<?php echo esc_attr( $fidx ); ?>][options]" value="<?php echo esc_attr( $field['options'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Options (comma separated, for Select)', 'technician-job-workflow-tracker' ); ?>" class="tjwt-field-options-input">
								<label class="tjwt-inline-check">
									<input type="checkbox" name="custom_fields[<?php echo esc_attr( $fidx ); ?>][required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?>>
									<?php esc_html_e( 'Required', 'technician-job-workflow-tracker' ); ?>
								</label>
								<button type="button" class="button button-small tjwt-remove-row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<p class="submit">
					<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save Workflow Template', 'technician-job-workflow-tracker' ); ?></button>
				</p>
			</form>
		</div>
		<?php
		return;
	}

	$workflows = get_posts(
		array(
			'post_type'      => 'tjwt_workflow',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	?>
	<div class="wrap tjwt-wrap">
		<div class="tjwt-header-bar">
			<h1><?php esc_html_e( 'Service Workflow Templates', 'technician-job-workflow-tracker' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-workflows&action=edit' ) ); ?>" class="button button-primary">+ <?php esc_html_e( 'Add New Workflow', 'technician-job-workflow-tracker' ); ?></a>
		</div>

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['msg'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Workflow template updated successfully.', 'technician-job-workflow-tracker' ); ?></p></div>
		<?php endif; ?>

		<div class="tjwt-card">
			<?php if ( empty( $workflows ) ) : ?>
				<p><?php esc_html_e( 'No workflow templates found yet. Click "+ Add New Workflow" above or use "Import Demo Pack" on the Overview page.', 'technician-job-workflow-tracker' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Workflow Name', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Description', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Steps', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Custom Fields', 'technician-job-workflow-tracker' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'technician-job-workflow-tracker' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $workflows as $wf ) :
							$steps   = get_post_meta( $wf->ID, '_tjwt_workflow_steps', true );
							$fields  = get_post_meta( $wf->ID, '_tjwt_workflow_fields', true );
							$del_url = wp_nonce_url( admin_url( 'admin.php?page=tjwt-workflows&action=delete&workflow_id=' . $wf->ID ), 'tjwt_delete_workflow_' . $wf->ID );
							?>
							<tr>
								<td><strong><?php echo esc_html( $wf->post_title ); ?></strong></td>
								<td><?php echo esc_html( wp_trim_words( $wf->post_content, 16 ) ); ?></td>
								<td><?php echo esc_html( is_array( $steps ) ? count( $steps ) : 0 ); ?></td>
								<td><?php echo esc_html( is_array( $fields ) ? count( $fields ) : 0 ); ?></td>
								<td>
									<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-workflows&action=edit&workflow_id=' . $wf->ID ) ); ?>"><?php esc_html_e( 'Edit', 'technician-job-workflow-tracker' ); ?></a>
									<a class="button button-small tjwt-delete-link tjwt-btn-danger-link" href="<?php echo esc_url( $del_url ); ?>"><?php esc_html_e( 'Delete', 'technician-job-workflow-tracker' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

function tjwt_render_jobs_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'technician-job-workflow-tracker' ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
	$statuses   = tjwt_get_job_statuses();
	$priorities = tjwt_get_job_priorities();
	$techs      = get_users( array( 'role' => 'tjwt_technician' ) );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'view' === $action && isset( $_GET['job_id'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$job_id = absint( $_GET['job_id'] );
		$job    = get_post( $job_id );
		if ( ! $job || 'tjwt_job' !== $job->post_type ) {
			wp_die( esc_html__( 'Invalid job.', 'technician-job-workflow-tracker' ) );
		}

		$code         = get_post_meta( $job_id, '_tjwt_job_code', true );
		$wf_id        = absint( get_post_meta( $job_id, '_tjwt_workflow_id', true ) );
		$status       = get_post_meta( $job_id, '_tjwt_job_status', true );
		$priority     = get_post_meta( $job_id, '_tjwt_job_priority', true ) ?: 'normal';
		$tech_id      = absint( get_post_meta( $job_id, '_tjwt_assigned_tech', true ) );
		$tech         = $tech_id ? get_userdata( $tech_id ) : null;
		$steps        = get_post_meta( $job_id, '_tjwt_job_steps', true );
		$completed    = get_post_meta( $job_id, '_tjwt_completed_steps', true );
		$wf_fields    = get_post_meta( $wf_id, '_tjwt_workflow_fields', true );
		$custom_vals  = get_post_meta( $job_id, '_tjwt_custom_field_values', true );
		$photos       = get_post_meta( $job_id, '_tjwt_job_photos', true );
		$history      = get_post_meta( $job_id, '_tjwt_job_history', true );
		$confirmation = get_post_meta( $job_id, '_tjwt_customer_confirmation', true );
		$progress     = tjwt_calculate_job_progress( $job_id );
		?>
		<div class="wrap tjwt-wrap">
			<div class="tjwt-header-bar">
				<h1>
					<?php echo esc_html( $code . ' — ' . $job->post_title ); ?>
					<span class="tjwt-badge tjwt-badge-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $statuses[ $status ] ?? $status ); ?></span>
					<span class="tjwt-prio tjwt-prio-<?php echo esc_attr( $priority ); ?>"><?php echo esc_html( $priorities[ $priority ] ?? $priority ); ?></span>
				</h1>
				<div>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=edit&job_id=' . $job_id ) ); ?>" class="button button-primary"><?php esc_html_e( 'Edit Job', 'technician-job-workflow-tracker' ); ?></a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs' ) ); ?>" class="button">&larr; <?php esc_html_e( 'All Jobs', 'technician-job-workflow-tracker' ); ?></a>
				</div>
			</div>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Job updated successfully.', 'technician-job-workflow-tracker' ); ?></p></div>
			<?php endif; ?>

			<div class="tjwt-two-col">
				<div>
					<div class="tjwt-card">
						<h2><?php esc_html_e( 'Customer & Schedule Details', 'technician-job-workflow-tracker' ); ?></h2>
						<table class="widefat striped">
							<tr><th><?php esc_html_e( 'Workflow Template', 'technician-job-workflow-tracker' ); ?></th><td><?php echo esc_html( get_the_title( $wf_id ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Priority', 'technician-job-workflow-tracker' ); ?></th><td><span class="tjwt-prio tjwt-prio-<?php echo esc_attr( $priority ); ?>"><?php echo esc_html( $priorities[ $priority ] ?? $priority ); ?></span></td></tr>
							<tr><th><?php esc_html_e( 'Customer Name', 'technician-job-workflow-tracker' ); ?></th><td><?php echo esc_html( get_post_meta( $job_id, '_tjwt_customer_name', true ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Phone', 'technician-job-workflow-tracker' ); ?></th><td><?php echo esc_html( get_post_meta( $job_id, '_tjwt_customer_phone', true ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Email', 'technician-job-workflow-tracker' ); ?></th><td><?php echo esc_html( get_post_meta( $job_id, '_tjwt_customer_email', true ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Service Address', 'technician-job-workflow-tracker' ); ?></th><td><?php echo nl2br( esc_html( get_post_meta( $job_id, '_tjwt_service_address', true ) ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Scheduled Date', 'technician-job-workflow-tracker' ); ?></th><td><?php echo esc_html( tjwt_format_date( get_post_meta( $job_id, '_tjwt_scheduled_date', true ) ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Assigned Technician', 'technician-job-workflow-tracker' ); ?></th><td><?php echo $tech ? esc_html( $tech->display_name ) : '—'; ?></td></tr>
							<tr><th><?php esc_html_e( 'Job Notes', 'technician-job-workflow-tracker' ); ?></th><td><?php echo nl2br( esc_html( get_post_meta( $job_id, '_tjwt_job_notes', true ) ) ); ?></td></tr>
						</table>

						<?php if ( is_array( $wf_fields ) && ! empty( $wf_fields ) ) : ?>
							<h3><?php esc_html_e( 'Workflow Custom Fields', 'technician-job-workflow-tracker' ); ?></h3>
							<table class="widefat striped">
								<?php
								foreach ( $wf_fields as $field ) :
									$val = is_array( $custom_vals ) && isset( $custom_vals[ $field['key'] ] ) ? $custom_vals[ $field['key'] ] : '';
									if ( 'checkbox' === $field['type'] ) {
										$val = ( '1' === $val ) ? __( 'Yes', 'technician-job-workflow-tracker' ) : __( 'No', 'technician-job-workflow-tracker' );
									}
									?>
									<tr>
										<th><?php echo esc_html( $field['label'] ); ?></th>
										<td><?php echo esc_html( $val ); ?></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php endif; ?>
					</div>

					<div class="tjwt-card">
						<h2 id="tjwt-admin-progress-heading">
							<?php
							/* translators: %d: Completion percentage */
							printf( esc_html__( 'Workflow Progress (%d%%)', 'technician-job-workflow-tracker' ), absint( $progress['percent'] ) );
							?>
						</h2>
						<p class="description"><?php esc_html_e( 'As Administrator, you can check or uncheck any technician task step directly below.', 'technician-job-workflow-tracker' ); ?></p>
						<div class="tjwt-progress-bar"><div id="tjwt-admin-progress-fill" class="tjwt-progress-fill" style="width:<?php echo esc_attr( $progress['percent'] ); ?>%;"></div></div>
						<ul class="tjwt-checklist-admin">
							<?php
							if ( is_array( $steps ) ) :
								foreach ( $steps as $step ) :
									$is_done = is_array( $completed ) && in_array( $step['id'], $completed, true );
									$cb_id   = 'tjwt_admin_step_' . esc_attr( $step['id'] );
									?>
									<li class="<?php echo $is_done ? 'is-done' : ''; ?>">
										<input type="checkbox" id="<?php echo esc_attr( $cb_id ); ?>" class="tjwt-admin-step-toggle" data-job-id="<?php echo esc_attr( $job_id ); ?>" data-step-id="<?php echo esc_attr( $step['id'] ); ?>" <?php checked( $is_done ); ?>>
										<label for="<?php echo esc_attr( $cb_id ); ?>"><?php echo esc_html( $step['label'] ); ?></label>
										<?php if ( ! empty( $step['required'] ) ) : ?>
											<span class="tjwt-req-tag"><?php esc_html_e( 'Required', 'technician-job-workflow-tracker' ); ?></span>
										<?php endif; ?>
									</li>
									<?php
								endforeach;
							endif;
							?>
						</ul>
					</div>

					<div class="tjwt-card">
						<h2>
							<?php
							/* translators: 1: Uploaded photo count, 2: Minimum required photo count */
							printf( esc_html__( 'Uploaded Service Photos (%1$d / %2$d Required)', 'technician-job-workflow-tracker' ), absint( $progress['photo_count'] ), absint( $progress['min_photos'] ) );
							?>
						</h2>
						<?php if ( is_array( $photos ) && ! empty( $photos ) ) : ?>
							<div class="tjwt-photo-grid">
								<?php
								foreach ( $photos as $att_id ) :
									$url = wp_get_attachment_url( absint( $att_id ) );
									if ( $url ) :
										?>
										<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" class="tjwt-photo-thumb">
											<img src="<?php echo esc_url( $url ); ?>" alt="">
										</a>
										<?php
									endif;
								endforeach;
								?>
							</div>
						<?php else : ?>
							<p><?php esc_html_e( 'No photos uploaded yet.', 'technician-job-workflow-tracker' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<div>
					<div class="tjwt-card">
						<h2><?php esc_html_e( 'Admin Status Override', 'technician-job-workflow-tracker' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Reopen a completed job as incomplete (In Progress) or update its status manually.', 'technician-job-workflow-tracker' ); ?></p>
						<form method="post" action="">
							<?php wp_nonce_field( 'tjwt_admin_override_status', 'tjwt_admin_override_status_nonce' ); ?>
							<input type="hidden" name="job_id" value="<?php echo esc_attr( $job_id ); ?>">
							<p>
								<label><strong><?php esc_html_e( 'Set Job Status', 'technician-job-workflow-tracker' ); ?></strong></label><br>
								<select name="override_status" class="widefat">
									<?php foreach ( $statuses as $skey => $slabel ) : ?>
										<option value="<?php echo esc_attr( $skey ); ?>" <?php selected( $status, $skey ); ?>><?php echo esc_html( $slabel ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p>
								<label><strong><?php esc_html_e( 'Reason / Admin Note (Optional)', 'technician-job-workflow-tracker' ); ?></strong></label><br>
								<input type="text" name="override_reason" class="widefat" placeholder="<?php esc_attr_e( 'e.g., Reopened for follow-up inspection', 'technician-job-workflow-tracker' ); ?>">
							</p>
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Update Job Status', 'technician-job-workflow-tracker' ); ?></button>
						</form>
					</div>

					<?php if ( 'completed' === $status ) : ?>
						<div class="tjwt-card">
							<h2><?php esc_html_e( 'Customer Confirmation', 'technician-job-workflow-tracker' ); ?></h2>
							<form method="post" action="">
								<?php wp_nonce_field( 'tjwt_save_confirmation', 'tjwt_save_confirmation_nonce' ); ?>
								<input type="hidden" name="job_id" value="<?php echo esc_attr( $job_id ); ?>">
								<p>
									<label><strong><?php esc_html_e( 'Customer Confirmation Name *', 'technician-job-workflow-tracker' ); ?></strong></label><br>
									<input type="text" name="confirm_customer_name" class="widefat" value="<?php echo esc_attr( $confirmation['customer_name'] ?? get_post_meta( $job_id, '_tjwt_customer_name', true ) ); ?>" required>
								</p>
								<p>
									<label><strong><?php esc_html_e( 'Confirmation Date *', 'technician-job-workflow-tracker' ); ?></strong></label><br>
									<input type="date" name="confirm_date" class="widefat" value="<?php echo esc_attr( $confirmation['date'] ?? current_time( 'Y-m-d' ) ); ?>" required>
								</p>
								<p>
									<label><strong><?php esc_html_e( 'Confirmation Notes', 'technician-job-workflow-tracker' ); ?></strong></label><br>
									<textarea name="confirm_notes" rows="3" class="widefat"><?php echo esc_textarea( $confirmation['notes'] ?? '' ); ?></textarea>
								</p>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Customer Confirmation', 'technician-job-workflow-tracker' ); ?></button>
							</form>
						</div>
					<?php endif; ?>

					<div class="tjwt-card">
						<h2><?php esc_html_e( 'Chronological Job History', 'technician-job-workflow-tracker' ); ?></h2>
						<?php if ( is_array( $history ) && ! empty( $history ) ) : ?>
							<ul class="tjwt-history-timeline">
								<?php foreach ( array_reverse( $history ) as $entry ) : ?>
									<li>
										<span class="tjwt-history-time"><?php echo esc_html( $entry['timestamp'] ); ?> &bull; <?php echo esc_html( $entry['user_name'] ); ?></span>
										<strong><?php echo esc_html( $entry['action'] ); ?></strong>
										<?php if ( ! empty( $entry['details'] ) ) : ?>
											<p><?php echo esc_html( $entry['details'] ); ?></p>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
		return;
	}

	if ( 'edit' === $action ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$job_id    = isset( $_GET['job_id'] ) ? absint( $_GET['job_id'] ) : 0;
		$job       = $job_id ? get_post( $job_id ) : null;
		$workflows = get_posts(
			array(
				'post_type'      => 'tjwt_workflow',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		$settings  = tjwt_get_settings();
		$sel_wf    = $job ? absint( get_post_meta( $job_id, '_tjwt_workflow_id', true ) ) : ( ! empty( $workflows ) ? $workflows[0]->ID : 0 );
		$sel_stat  = $job ? get_post_meta( $job_id, '_tjwt_job_status', true ) : $settings['default_status'];
		$sel_prio  = $job ? ( get_post_meta( $job_id, '_tjwt_job_priority', true ) ?: 'normal' ) : 'normal';
		$sel_tech  = $job ? absint( get_post_meta( $job_id, '_tjwt_assigned_tech', true ) ) : 0;
		$wf_fields = $sel_wf ? get_post_meta( $sel_wf, '_tjwt_workflow_fields', true ) : array();
		$c_vals    = $job ? get_post_meta( $job_id, '_tjwt_custom_field_values', true ) : array();
		?>
		<div class="wrap tjwt-wrap">
			<div class="tjwt-header-bar">
				<h1><?php echo $job_id ? esc_html__( 'Edit Service Job', 'technician-job-workflow-tracker' ) : esc_html__( 'Create Service Job', 'technician-job-workflow-tracker' ); ?></h1>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs' ) ); ?>" class="button">&larr; <?php esc_html_e( 'Back to Jobs', 'technician-job-workflow-tracker' ); ?></a>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'tjwt_save_job', 'tjwt_save_job_nonce' ); ?>
				<input type="hidden" name="job_id" value="<?php echo esc_attr( $job_id ); ?>">

				<div class="tjwt-card">
					<table class="form-table">
						<tr>
							<th><label for="job_title"><?php esc_html_e( 'Job Title *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><input type="text" id="job_title" name="job_title" class="regular-text" value="<?php echo esc_attr( $job ? $job->post_title : '' ); ?>" required></td>
						</tr>
						<tr>
							<th><label for="tjwt_job_workflow_select"><?php esc_html_e( 'Workflow Template *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td>
								<select id="tjwt_job_workflow_select" name="workflow_id" required>
									<option value=""><?php esc_html_e( '-- Select Workflow --', 'technician-job-workflow-tracker' ); ?></option>
									<?php foreach ( $workflows as $wf ) : ?>
										<option value="<?php echo esc_attr( $wf->ID ); ?>" <?php selected( $sel_wf, $wf->ID ); ?>><?php echo esc_html( $wf->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="job_priority"><?php esc_html_e( 'Job Priority', 'technician-job-workflow-tracker' ); ?></label></th>
							<td>
								<select id="job_priority" name="job_priority">
									<?php foreach ( $priorities as $pkey => $plabel ) : ?>
										<option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( $sel_prio, $pkey ); ?>><?php echo esc_html( $plabel ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="customer_name"><?php esc_html_e( 'Customer Name *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><input type="text" id="customer_name" name="customer_name" class="regular-text" value="<?php echo esc_attr( $job ? get_post_meta( $job_id, '_tjwt_customer_name', true ) : '' ); ?>" required></td>
						</tr>
						<tr>
							<th><label for="customer_phone"><?php esc_html_e( 'Customer Phone *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><input type="text" id="customer_phone" name="customer_phone" class="regular-text" value="<?php echo esc_attr( $job ? get_post_meta( $job_id, '_tjwt_customer_phone', true ) : '' ); ?>" required></td>
						</tr>
						<tr>
							<th><label for="customer_email"><?php esc_html_e( 'Customer Email', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><input type="email" id="customer_email" name="customer_email" class="regular-text" value="<?php echo esc_attr( $job ? get_post_meta( $job_id, '_tjwt_customer_email', true ) : '' ); ?>"></td>
						</tr>
						<tr>
							<th><label for="service_address"><?php esc_html_e( 'Service Address *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><textarea id="service_address" name="service_address" rows="3" class="large-text" required><?php echo esc_textarea( $job ? get_post_meta( $job_id, '_tjwt_service_address', true ) : '' ); ?></textarea></td>
						</tr>
						<tr>
							<th><label for="scheduled_date"><?php esc_html_e( 'Scheduled Date *', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><input type="date" id="scheduled_date" name="scheduled_date" value="<?php echo esc_attr( $job ? get_post_meta( $job_id, '_tjwt_scheduled_date', true ) : current_time( 'Y-m-d' ) ); ?>" required></td>
						</tr>
						<tr>
							<th><label for="assigned_tech"><?php esc_html_e( 'Assigned Technician', 'technician-job-workflow-tracker' ); ?></label></th>
							<td>
								<select id="assigned_tech" name="assigned_tech">
									<option value="0"><?php esc_html_e( '-- Unassigned --', 'technician-job-workflow-tracker' ); ?></option>
									<?php
									foreach ( $techs as $tech ) :
										if ( ! tjwt_is_technician_active( $tech->ID ) && $tech->ID !== $sel_tech ) {
											continue;
										}
										?>
										<option value="<?php echo esc_attr( $tech->ID ); ?>" <?php selected( $sel_tech, $tech->ID ); ?>><?php echo esc_html( $tech->display_name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="job_status"><?php esc_html_e( 'Job Status', 'technician-job-workflow-tracker' ); ?></label></th>
							<td>
								<select id="job_status" name="job_status">
									<?php foreach ( $statuses as $skey => $slabel ) : ?>
										<option value="<?php echo esc_attr( $skey ); ?>" <?php selected( $sel_stat, $skey ); ?>><?php echo esc_html( $slabel ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="job_notes"><?php esc_html_e( 'Internal / Dispatch Notes', 'technician-job-workflow-tracker' ); ?></label></th>
							<td><textarea id="job_notes" name="job_notes" rows="3" class="large-text"><?php echo esc_textarea( $job ? get_post_meta( $job_id, '_tjwt_job_notes', true ) : '' ); ?></textarea></td>
						</tr>
					</table>

					<h3><?php esc_html_e( 'Workflow Custom Fields', 'technician-job-workflow-tracker' ); ?></h3>
					<div id="tjwt-dynamic-custom-fields">
						<?php echo tjwt_render_custom_fields_inputs( $wf_fields, $c_vals ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>

				<p class="submit">
					<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save Service Job', 'technician-job-workflow-tracker' ); ?></button>
				</p>
			</form>
		</div>
		<?php
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$search_q      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$filter_status = isset( $_GET['filter_status'] ) ? sanitize_key( wp_unslash( $_GET['filter_status'] ) ) : '';
	$filter_tech   = isset( $_GET['filter_tech'] ) ? absint( $_GET['filter_tech'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$args = array(
		'post_type'      => 'tjwt_job',
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	if ( '' !== $search_q ) {
		$args['s'] = $search_q;
	}
	$meta_query = array();
	if ( '' !== $filter_status ) {
		$meta_query[] = array(
			'key'   => '_tjwt_job_status',
			'value' => $filter_status,
		);
	}
	if ( $filter_tech > 0 ) {
		$meta_query[] = array(
			'key'   => '_tjwt_assigned_tech',
			'value' => $filter_tech,
		);
	}
	if ( ! empty( $meta_query ) ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$args['meta_query'] = $meta_query;
	}

	$jobs       = get_posts( $args );
	$export_url = wp_nonce_url( admin_url( 'admin.php?page=tjwt-jobs&action=export_csv' ), 'tjwt_export_jobs_csv' );
	?>
	<div class="wrap tjwt-wrap">
		<div class="tjwt-header-bar">
			<h1><?php esc_html_e( 'Service Jobs', 'technician-job-workflow-tracker' ); ?></h1>
			<div class="tjwt-header-actions">
				<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Export CSV', 'technician-job-workflow-tracker' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=edit' ) ); ?>" class="button button-primary">+ <?php esc_html_e( 'Create New Job', 'technician-job-workflow-tracker' ); ?></a>
			</div>
		</div>

		<form method="get" class="tjwt-filter-bar">
			<input type="hidden" name="page" value="tjwt-jobs">
			<input type="search" name="s" value="<?php echo esc_attr( $search_q ); ?>" placeholder="<?php esc_attr_e( 'Search jobs...', 'technician-job-workflow-tracker' ); ?>">
			<select name="filter_status">
				<option value=""><?php esc_html_e( 'All Statuses', 'technician-job-workflow-tracker' ); ?></option>
				<?php foreach ( $statuses as $skey => $slabel ) : ?>
					<option value="<?php echo esc_attr( $skey ); ?>" <?php selected( $filter_status, $skey ); ?>><?php echo esc_html( $slabel ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="filter_tech">
				<option value="0"><?php esc_html_e( 'All Technicians', 'technician-job-workflow-tracker' ); ?></option>
				<?php foreach ( $techs as $t ) : ?>
					<option value="<?php echo esc_attr( $t->ID ); ?>" <?php selected( $filter_tech, $t->ID ); ?>><?php echo esc_html( $t->display_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'technician-job-workflow-tracker' ); ?></button>
		</form>

		<div class="tjwt-card">
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Job ID', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Title', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Priority', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Customer', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Technician', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Progress', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Status', 'technician-job-workflow-tracker' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'technician-job-workflow-tracker' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $jobs ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No service jobs match your criteria.', 'technician-job-workflow-tracker' ); ?></td></tr>
					<?php else : ?>
						<?php
						foreach ( $jobs as $job ) :
							$code     = get_post_meta( $job->ID, '_tjwt_job_code', true );
							$status   = get_post_meta( $job->ID, '_tjwt_job_status', true );
							$priority = get_post_meta( $job->ID, '_tjwt_job_priority', true ) ?: 'normal';
							$tech_id  = absint( get_post_meta( $job->ID, '_tjwt_assigned_tech', true ) );
							$tech     = $tech_id ? get_userdata( $tech_id ) : null;
							$progress = tjwt_calculate_job_progress( $job->ID );
							$del_url  = wp_nonce_url( admin_url( 'admin.php?page=tjwt-jobs&action=delete&job_id=' . $job->ID ), 'tjwt_delete_job_' . $job->ID );
							?>
							<tr>
								<td><strong><?php echo esc_html( $code ); ?></strong></td>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job->ID ) ); ?>"><?php echo esc_html( $job->post_title ); ?></a></td>
								<td><span class="tjwt-prio tjwt-prio-<?php echo esc_attr( $priority ); ?>"><?php echo esc_html( $priorities[ $priority ] ?? $priority ); ?></span></td>
								<td><?php echo esc_html( get_post_meta( $job->ID, '_tjwt_customer_name', true ) ); ?></td>
								<td><?php echo $tech ? esc_html( $tech->display_name ) : '—'; ?></td>
								<td><?php echo esc_html( $progress['done'] . '/' . $progress['total'] . ' (' . $progress['percent'] . '%)' ); ?></td>
								<td><span class="tjwt-badge tjwt-badge-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $statuses[ $status ] ?? $status ); ?></span></td>
								<td>
									<div class="tjwt-action-btns">
										<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=view&job_id=' . $job->ID ) ); ?>"><?php esc_html_e( 'View', 'technician-job-workflow-tracker' ); ?></a>
										<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&action=edit&job_id=' . $job->ID ) ); ?>"><?php esc_html_e( 'Edit', 'technician-job-workflow-tracker' ); ?></a>
										<a class="button button-small tjwt-delete-link tjwt-btn-danger-link" href="<?php echo esc_url( $del_url ); ?>"><?php esc_html_e( 'Delete', 'technician-job-workflow-tracker' ); ?></a>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php
}

function tjwt_render_custom_fields_inputs( $wf_fields, $values = array() ) {
	if ( ! is_array( $wf_fields ) || empty( $wf_fields ) ) {
		return '<p class="description">' . esc_html__( 'No custom fields configured for this workflow.', 'technician-job-workflow-tracker' ) . '</p>';
	}
	if ( ! is_array( $values ) ) {
		$values = array();
	}

	ob_start();
	echo '<table class="form-table">';
	foreach ( $wf_fields as $field ) {
		$key      = esc_attr( $field['key'] );
		$label    = esc_html( $field['label'] );
		$required = ! empty( $field['required'] ) ? 'required' : '';
		$val      = isset( $values[ $field['key'] ] ) ? $values[ $field['key'] ] : '';

		echo '<tr><th><label for="tjwt_cf_' . esc_attr( $key ) . '">' . esc_html( $label ) . ( $required ? ' *' : '' ) . '</label></th><td>';
		switch ( $field['type'] ) {
			case 'textarea':
				echo '<textarea id="tjwt_cf_' . esc_attr( $key ) . '" name="tjwt_custom[' . esc_attr( $key ) . ']" rows="3" class="large-text" ' . esc_attr( $required ) . '>' . esc_textarea( $val ) . '</textarea>';
				break;
			case 'number':
			case 'date':
			case 'email':
				echo '<input type="' . esc_attr( $field['type'] ) . '" id="tjwt_cf_' . esc_attr( $key ) . '" name="tjwt_custom[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '" class="regular-text" ' . esc_attr( $required ) . '>';
				break;
			case 'select':
				$opts = array_filter( array_map( 'trim', explode( ',', $field['options'] ?? '' ) ) );
				echo '<select id="tjwt_cf_' . esc_attr( $key ) . '" name="tjwt_custom[' . esc_attr( $key ) . ']" ' . esc_attr( $required ) . '>';
				echo '<option value="">' . esc_html__( '-- Select --', 'technician-job-workflow-tracker' ) . '</option>';
				foreach ( $opts as $opt ) {
					echo '<option value="' . esc_attr( $opt ) . '" ' . selected( $val, $opt, false ) . '>' . esc_html( $opt ) . '</option>';
				}
				echo '</select>';
				break;
			case 'checkbox':
				echo '<input type="checkbox" id="tjwt_cf_' . esc_attr( $key ) . '" name="tjwt_custom[' . esc_attr( $key ) . ']" value="1" ' . checked( $val, '1', false ) . ' ' . esc_attr( $required ) . '>';
				break;
			default:
				echo '<input type="text" id="tjwt_cf_' . esc_attr( $key ) . '" name="tjwt_custom[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '" class="regular-text" ' . esc_attr( $required ) . '>';
				break;
		}
		echo '</td></tr>';
	}
	echo '</table>';
	return ob_get_clean();
}

function tjwt_render_technicians_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'technician-job-workflow-tracker' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$action       = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
	$edit_tech_id = ( 'edit' === $action && isset( $_GET['tech_id'] ) ) ? absint( $_GET['tech_id'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$edit_tech    = $edit_tech_id ? get_userdata( $edit_tech_id ) : null;
	$techs        = get_users( array( 'role' => 'tjwt_technician' ) );
	?>
	<div class="wrap tjwt-wrap">
		<h1><?php esc_html_e( 'Technician Management', 'technician-job-workflow-tracker' ); ?></h1>

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['msg'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Technician updated successfully.', 'technician-job-workflow-tracker' ); ?></p></div>
		<?php endif; ?>
		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['err'] ) ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not save technician. Please check username/email uniqueness.', 'technician-job-workflow-tracker' ); ?></p></div>
		<?php endif; ?>

		<div class="tjwt-two-col">
			<div class="tjwt-card">
				<?php
				if ( $edit_tech && in_array( 'tjwt_technician', (array) $edit_tech->roles, true ) ) :
					$t_phone     = get_user_meta( $edit_tech->ID, '_tjwt_tech_phone', true );
					$t_specialty = get_user_meta( $edit_tech->ID, '_tjwt_tech_specialty', true );
					$t_active    = tjwt_is_technician_active( $edit_tech->ID );
					?>
					<div class="tjwt-section-head">
						<h2>
							<?php
							/* translators: %s: Technician display name */
							printf( esc_html__( 'Edit Technician: %s', 'technician-job-workflow-tracker' ), esc_html( $edit_tech->display_name ) );
							?>
						</h2>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-technicians' ) ); ?>" class="button button-small"><?php esc_html_e( 'Cancel', 'technician-job-workflow-tracker' ); ?></a>
					</div>
					<form method="post" action="">
						<?php wp_nonce_field( 'tjwt_edit_tech', 'tjwt_edit_tech_nonce' ); ?>
						<input type="hidden" name="tech_id" value="<?php echo esc_attr( $edit_tech->ID ); ?>">
						<p><label><strong><?php esc_html_e( 'Username (Read-only)', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" class="widefat" value="<?php echo esc_attr( $edit_tech->user_login ); ?>" disabled></p>
						<p><label><strong><?php esc_html_e( 'Full Name *', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_name" class="widefat" value="<?php echo esc_attr( $edit_tech->display_name ); ?>" required></p>
						<p><label><strong><?php esc_html_e( 'Email *', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="email" name="tech_email" class="widefat" value="<?php echo esc_attr( $edit_tech->user_email ); ?>" required></p>
						<p><label><strong><?php esc_html_e( 'Phone Number', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_phone" class="widefat" value="<?php echo esc_attr( $t_phone ); ?>"></p>
						<p><label><strong><?php esc_html_e( 'Specialty / Trade', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_specialty" class="widefat" value="<?php echo esc_attr( $t_specialty ); ?>"></p>
						<p>
							<label><strong><?php esc_html_e( 'Account Access Status', 'technician-job-workflow-tracker' ); ?></strong></label><br>
							<select name="tech_status" class="widefat">
								<option value="active" <?php selected( $t_active, true ); ?>><?php esc_html_e( 'Active', 'technician-job-workflow-tracker' ); ?></option>
								<option value="inactive" <?php selected( $t_active, false ); ?>><?php esc_html_e( 'Deactivated', 'technician-job-workflow-tracker' ); ?></option>
							</select>
						</p>
						<p><label><strong><?php esc_html_e( 'New Password (leave blank to keep current)', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="password" name="tech_password" class="widefat" autocomplete="new-password"></p>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Update Technician', 'technician-job-workflow-tracker' ); ?></button>
					</form>
				<?php else : ?>
					<h2><?php esc_html_e( 'Add New Technician', 'technician-job-workflow-tracker' ); ?></h2>
					<form method="post" action="">
						<?php wp_nonce_field( 'tjwt_add_tech', 'tjwt_add_tech_nonce' ); ?>
						<p><label><strong><?php esc_html_e( 'Full Name *', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_name" class="widefat" required></p>
						<p><label><strong><?php esc_html_e( 'Username *', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_username" class="widefat" required></p>
						<p><label><strong><?php esc_html_e( 'Email *', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="email" name="tech_email" class="widefat" required></p>
						<p><label><strong><?php esc_html_e( 'Phone Number', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_phone" class="widefat"></p>
						<p><label><strong><?php esc_html_e( 'Specialty / Trade', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="text" name="tech_specialty" class="widefat" placeholder="<?php esc_attr_e( 'e.g., HVAC, Electrical, Plumbing', 'technician-job-workflow-tracker' ); ?>"></p>
						<p><label><strong><?php esc_html_e( 'Password *', 'technician-job-workflow-tracker' ); ?></strong></label><br><input type="password" name="tech_password" class="widefat" required></p>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Create Technician Account', 'technician-job-workflow-tracker' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="tjwt-card">
				<h2><?php esc_html_e( 'Registered Technicians', 'technician-job-workflow-tracker' ); ?></h2>
				<?php if ( empty( $techs ) ) : ?>
					<p><?php esc_html_e( 'No technicians registered yet.', 'technician-job-workflow-tracker' ); ?></p>
				<?php else : ?>
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Technician', 'technician-job-workflow-tracker' ); ?></th>
								<th><?php esc_html_e( 'Contact & Specialty', 'technician-job-workflow-tracker' ); ?></th>
								<th><?php esc_html_e( 'Assigned Jobs', 'technician-job-workflow-tracker' ); ?></th>
								<th><?php esc_html_e( 'Access', 'technician-job-workflow-tracker' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'technician-job-workflow-tracker' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $techs as $tech ) :
								$is_active  = tjwt_is_technician_active( $tech->ID );
								$phone      = get_user_meta( $tech->ID, '_tjwt_tech_phone', true );
								$specialty  = get_user_meta( $tech->ID, '_tjwt_tech_specialty', true );
								$tech_jobs  = get_posts(
									array(
										'post_type'      => 'tjwt_job',
										'post_status'    => 'publish',
										'posts_per_page' => -1,
										'fields'         => 'ids',
										// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
										'meta_key'       => '_tjwt_assigned_tech',
										// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
										'meta_value'     => $tech->ID,
									)
								);
								$edit_url   = admin_url( 'admin.php?page=tjwt-technicians&action=edit&tech_id=' . $tech->ID );
								$toggle_url = wp_nonce_url( admin_url( 'admin.php?page=tjwt-technicians&action=toggle_status&tech_id=' . $tech->ID ), 'tjwt_toggle_tech_' . $tech->ID );
								$delete_url = wp_nonce_url( admin_url( 'admin.php?page=tjwt-technicians&action=delete_tech&tech_id=' . $tech->ID ), 'tjwt_delete_tech_' . $tech->ID );
								?>
								<tr>
									<td><strong><?php echo esc_html( $tech->display_name ); ?></strong><br><small>@<?php echo esc_html( $tech->user_login ); ?></small></td>
									<td><?php echo esc_html( $tech->user_email ); ?><br><small><?php echo esc_html( $phone ); ?> <?php echo $specialty ? '• ' . esc_html( $specialty ) : ''; ?></small></td>
									<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=tjwt-jobs&filter_tech=' . $tech->ID ) ); ?>">
										<?php
										/* translators: %d: Number of assigned jobs */
										printf( esc_html__( '%d Jobs', 'technician-job-workflow-tracker' ), count( $tech_jobs ) );
										?>
									</a></td>
									<td><span class="tjwt-badge <?php echo $is_active ? 'tjwt-badge-completed' : 'tjwt-badge-cancelled'; ?>"><?php echo $is_active ? esc_html__( 'Active', 'technician-job-workflow-tracker' ) : esc_html__( 'Deactivated', 'technician-job-workflow-tracker' ); ?></span></td>
									<td>
										<div class="tjwt-action-btns">
											<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'technician-job-workflow-tracker' ); ?></a>
											<a href="<?php echo esc_url( $toggle_url ); ?>" class="button button-small"><?php echo $is_active ? esc_html__( 'Deactivate', 'technician-job-workflow-tracker' ) : esc_html__( 'Activate', 'technician-job-workflow-tracker' ); ?></a>
											<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small tjwt-delete-link tjwt-btn-danger-link"><?php esc_html_e( 'Delete', 'technician-job-workflow-tracker' ); ?></a>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}

function tjwt_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'technician-job-workflow-tracker' ) );
	}

	$settings = tjwt_get_settings();
	$statuses = tjwt_get_job_statuses();
	$pages    = get_pages();
	?>
	<div class="wrap tjwt-wrap">
		<h1><?php esc_html_e( 'Job & Workflow Tracker Settings', 'technician-job-workflow-tracker' ); ?></h1>

		<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['msg'] ) && 'saved' === $_GET['msg'] ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'technician-job-workflow-tracker' ); ?></p></div>
		<?php elseif ( isset( $_GET['msg'] ) && 'reset_done' === $_GET['msg'] ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All plugin data has been completely reset to factory defaults.', 'technician-job-workflow-tracker' ); ?></p></div>
		<?php endif; ?>

		<?php if ( isset( $_GET['err'] ) && 'reset_confirm' === $_GET['err'] ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Reset cancelled: You must type RESET in the confirmation box to erase all plugin data.', 'technician-job-workflow-tracker' ); ?></p></div>
		<?php endif; // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

		<div class="tjwt-card">
			<h2><?php esc_html_e( 'General & Portal Configuration', 'technician-job-workflow-tracker' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'tjwt_save_settings', 'tjwt_save_settings_nonce' ); ?>
				<table class="form-table">
					<tr>
						<th><label for="job_id_prefix"><?php esc_html_e( 'Job ID Prefix', 'technician-job-workflow-tracker' ); ?></label></th>
						<td><input type="text" id="job_id_prefix" name="job_id_prefix" value="<?php echo esc_attr( $settings['job_id_prefix'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="default_status"><?php esc_html_e( 'Default Job Status', 'technician-job-workflow-tracker' ); ?></label></th>
						<td>
							<select id="default_status" name="default_status">
								<?php foreach ( $statuses as $skey => $slabel ) : ?>
									<option value="<?php echo esc_attr( $skey ); ?>" <?php selected( $settings['default_status'], $skey ); ?>><?php echo esc_html( $slabel ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="min_photos_per_job"><?php esc_html_e( 'Minimum Required Photos Per Job', 'technician-job-workflow-tracker' ); ?></label></th>
						<td>
							<input type="number" id="min_photos_per_job" name="min_photos_per_job" min="1" max="20" value="<?php echo esc_attr( $settings['min_photos_per_job'] ); ?>">
							<p class="description"><?php esc_html_e( 'Technicians must upload at least this many photos before marking a job completed.', 'technician-job-workflow-tracker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="max_photos_per_job"><?php esc_html_e( 'Max Photos Per Job', 'technician-job-workflow-tracker' ); ?></label></th>
						<td><input type="number" id="max_photos_per_job" name="max_photos_per_job" min="1" max="50" value="<?php echo esc_attr( $settings['max_photos_per_job'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="max_photo_size_mb"><?php esc_html_e( 'Max Photo Upload Size (MB)', 'technician-job-workflow-tracker' ); ?></label></th>
						<td><input type="number" id="max_photo_size_mb" name="max_photo_size_mb" min="1" max="25" value="<?php echo esc_attr( $settings['max_photo_size_mb'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="portal_page_id"><?php esc_html_e( 'Technician Portal Page', 'technician-job-workflow-tracker' ); ?></label></th>
						<td>
							<select id="portal_page_id" name="portal_page_id">
								<option value="0"><?php esc_html_e( '-- Select Page with [technician_job_portal] --', 'technician-job-workflow-tracker' ); ?></option>
								<?php foreach ( $pages as $p ) : ?>
									<option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( $settings['portal_page_id'], $p->ID ); ?>><?php echo esc_html( $p->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Place the [technician_job_portal] shortcode on the selected page.', 'technician-job-workflow-tracker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="date_format"><?php esc_html_e( 'Date Format', 'technician-job-workflow-tracker' ); ?></label></th>
						<td><input type="text" id="date_format" name="date_format" value="<?php echo esc_attr( $settings['date_format'] ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Email Notifications', 'technician-job-workflow-tracker' ); ?></th>
						<td>
							<label><input type="checkbox" name="notify_tech_assigned" value="1" <?php checked( ! empty( $settings['notify_tech_assigned'] ) ); ?>> <?php esc_html_e( 'Email technician when assigned a job', 'technician-job-workflow-tracker' ); ?></label><br>
							<label><input type="checkbox" name="notify_admin_complete" value="1" <?php checked( ! empty( $settings['notify_admin_complete'] ) ); ?>> <?php esc_html_e( 'Email site admin when a job is completed', 'technician-job-workflow-tracker' ); ?></label>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Uninstall Cleanup Behavior', 'technician-job-workflow-tracker' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="delete_data_uninstall" value="1" <?php checked( ! empty( $settings['delete_data_uninstall'] ) ); ?>>
								<strong><?php esc_html_e( 'Remove all plugin data (workflows, jobs, uploaded job photos, technician metadata, and settings) when the plugin is deleted/uninstalled.', 'technician-job-workflow-tracker' ); ?></strong>
							</label>
							<p class="description"><?php esc_html_e( 'Enable this if you plan to uninstall and reinstall the plugin later and want a completely fresh start without old records.', 'technician-job-workflow-tracker' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'technician-job-workflow-tracker' ); ?></button></p>
			</form>
		</div>

		<div class="tjwt-card tjwt-card-danger">
			<h2><?php esc_html_e( 'Reset Plugin Data (Fresh Start)', 'technician-job-workflow-tracker' ); ?></h2>
			<p><?php esc_html_e( 'Use this option to wipe all existing workflows, service jobs, uploaded job photos, activity logs, and job sequence counters back to zero—for example, after testing or reinstalling over an older installation.', 'technician-job-workflow-tracker' ); ?></p>
			<form method="post" action="" id="tjwt-reset-plugin-form">
				<?php wp_nonce_field( 'tjwt_reset_plugin_data', 'tjwt_reset_plugin_nonce' ); ?>
				<p>
					<label>
						<input type="checkbox" name="tjwt_reset_delete_techs" value="1">
						<?php esc_html_e( 'Also delete all Technician user accounts (tjwt_technician role)', 'technician-job-workflow-tracker' ); ?>
					</label>
				</p>
				<p>
					<label for="tjwt_reset_confirm_text"><strong><?php esc_html_e( 'Type RESET to confirm:', 'technician-job-workflow-tracker' ); ?></strong></label><br>
					<input type="text" id="tjwt_reset_confirm_text" name="tjwt_reset_confirm_text" placeholder="RESET" class="regular-text" required>
				</p>
				<button type="submit" class="button tjwt-btn-danger-solid"><?php esc_html_e( 'Reset All Plugin Data Now', 'technician-job-workflow-tracker' ); ?></button>
			</form>
		</div>
	</div>
	<?php
}

/**
 * 8. AJAX Handlers (Admin & Technician Portal)
 */
function tjwt_ajax_get_workflow_fields() {
	check_ajax_referer( 'tjwt_admin_ajax_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'technician-job-workflow-tracker' ) ), 403 );
	}
	$wf_id     = isset( $_POST['workflow_id'] ) ? absint( $_POST['workflow_id'] ) : 0;
	$wf_fields = $wf_id ? get_post_meta( $wf_id, '_tjwt_workflow_fields', true ) : array();
	wp_send_json_success( array( 'html' => tjwt_render_custom_fields_inputs( $wf_fields ) ) );
}
add_action( 'wp_ajax_tjwt_get_workflow_fields', 'tjwt_ajax_get_workflow_fields' );

function tjwt_authorize_technician_job( $job_id ) {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'Authentication required.', 'technician-job-workflow-tracker' ) ), 401 );
	}
	$job = get_post( $job_id );
	if ( ! $job || 'tjwt_job' !== $job->post_type ) {
		wp_send_json_error( array( 'message' => __( 'Job not found.', 'technician-job-workflow-tracker' ) ), 404 );
	}
	$user_id = get_current_user_id();
	if ( current_user_can( 'manage_options' ) ) {
		return $job;
	}
	if ( ! tjwt_is_technician_active( $user_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Your technician account is deactivated.', 'technician-job-workflow-tracker' ) ), 403 );
	}
	if ( absint( get_post_meta( $job_id, '_tjwt_assigned_tech', true ) ) !== $user_id ) {
		wp_send_json_error( array( 'message' => __( 'Access denied: You are not assigned to this job.', 'technician-job-workflow-tracker' ) ), 403 );
	}
	return $job;
}

function tjwt_ajax_toggle_job_step() {
	check_ajax_referer( 'tjwt_portal_nonce', 'nonce' );
	$job_id  = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
	$step_id = isset( $_POST['step_id'] ) ? sanitize_key( wp_unslash( $_POST['step_id'] ) ) : '';
	$checked = ! empty( $_POST['checked'] );

	tjwt_authorize_technician_job( $job_id );

	$steps     = get_post_meta( $job_id, '_tjwt_job_steps', true );
	$completed = get_post_meta( $job_id, '_tjwt_completed_steps', true );
	if ( ! is_array( $steps ) ) {
		$steps = array();
	}
	if ( ! is_array( $completed ) ) {
		$completed = array();
	}

	$step_label = '';
	foreach ( $steps as $st ) {
		if ( isset( $st['id'] ) && $st['id'] === $step_id ) {
			$step_label = $st['label'];
			break;
		}
	}
	if ( '' === $step_label ) {
		wp_send_json_error( array( 'message' => __( 'Invalid workflow step.', 'technician-job-workflow-tracker' ) ), 400 );
	}

	if ( $checked ) {
		if ( ! in_array( $step_id, $completed, true ) ) {
			$completed[] = $step_id;
			tjwt_log_job_history( $job_id, __( 'Workflow step completed', 'technician-job-workflow-tracker' ), $step_label );
		}
	} else {
		$completed  = array_values( array_diff( $completed, array( $step_id ) ) );
		$action_lbl = current_user_can( 'manage_options' )
			? __( 'Workflow step marked incomplete by Admin', 'technician-job-workflow-tracker' )
			: __( 'Workflow step unchecked', 'technician-job-workflow-tracker' );
		tjwt_log_job_history( $job_id, $action_lbl, $step_label );
	}
	update_post_meta( $job_id, '_tjwt_completed_steps', $completed );

	$current_status = get_post_meta( $job_id, '_tjwt_job_status', true );
	if ( $checked && in_array( $current_status, array( 'new', 'assigned' ), true ) ) {
		update_post_meta( $job_id, '_tjwt_job_status', 'in_progress' );
		$current_status = 'in_progress';
		tjwt_log_job_history( $job_id, __( 'Job started', 'technician-job-workflow-tracker' ) );
	}

	$progress = tjwt_calculate_job_progress( $job_id );
	$statuses = tjwt_get_job_statuses();

	wp_send_json_success(
		array(
			'progress'     => $progress,
			'status'       => $current_status,
			'status_label' => $statuses[ $current_status ] ?? $current_status,
		)
	);
}
add_action( 'wp_ajax_tjwt_toggle_job_step', 'tjwt_ajax_toggle_job_step' );

function tjwt_ajax_add_job_note() {
	check_ajax_referer( 'tjwt_portal_nonce', 'nonce' );
	$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
	$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';

	tjwt_authorize_technician_job( $job_id );
	if ( '' === trim( $note ) ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a note.', 'technician-job-workflow-tracker' ) ), 400 );
	}

	tjwt_log_job_history( $job_id, __( 'Notes added', 'technician-job-workflow-tracker' ), $note );
	$user = wp_get_current_user();

	wp_send_json_success(
		array(
			'entry' => array(
				'timestamp' => current_time( 'mysql' ),
				'user_name' => $user->display_name,
				'action'    => __( 'Notes added', 'technician-job-workflow-tracker' ),
				'details'   => $note,
			),
		)
	);
}
add_action( 'wp_ajax_tjwt_add_job_note', 'tjwt_ajax_add_job_note' );

function tjwt_ajax_upload_job_photo() {
	check_ajax_referer( 'tjwt_portal_nonce', 'nonce' );
	$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
	tjwt_authorize_technician_job( $job_id );

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( empty( $_FILES['tjwt_photo'] ) || ! isset( $_FILES['tjwt_photo']['tmp_name'], $_FILES['tjwt_photo']['name'], $_FILES['tjwt_photo']['size'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No image file received.', 'technician-job-workflow-tracker' ) ), 400 );
	}

	$settings = tjwt_get_settings();
	$photos   = get_post_meta( $job_id, '_tjwt_job_photos', true );
	if ( ! is_array( $photos ) ) {
		$photos = array();
	}

	if ( count( $photos ) >= absint( $settings['max_photos_per_job'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Maximum photo limit reached for this job.', 'technician-job-workflow-tracker' ) ), 400 );
	}

	$max_bytes = absint( $settings['max_photo_size_mb'] ) * 1024 * 1024;
	if ( absint( $_FILES['tjwt_photo']['size'] ) > $max_bytes ) {
		/* translators: %d: Maximum upload file size in megabytes */
		wp_send_json_error( array( 'message' => sprintf( __( 'File exceeds maximum size of %d MB.', 'technician-job-workflow-tracker' ), absint( $settings['max_photo_size_mb'] ) ) ), 400 );
	}

	$allowed_mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$tmp_name  = $_FILES['tjwt_photo']['tmp_name'];
	$file_name = sanitize_file_name( wp_unslash( $_FILES['tjwt_photo']['name'] ) );
	$filetype  = wp_check_filetype_and_ext( $tmp_name, $file_name, $allowed_mimes );

	if ( empty( $filetype['type'] ) || ! in_array( $filetype['type'], $allowed_mimes, true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid file type. Only JPG, PNG, and WebP images are permitted.', 'technician-job-workflow-tracker' ) ), 400 );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$attachment_id = media_handle_upload(
		'tjwt_photo',
		$job_id,
		array(),
		array(
			'test_form' => false,
			'mimes'     => $allowed_mimes,
		)
	);

	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ), 500 );
	}

	$photos[] = $attachment_id;
	update_post_meta( $job_id, '_tjwt_job_photos', $photos );
	tjwt_log_job_history( $job_id, __( 'Photos uploaded', 'technician-job-workflow-tracker' ), basename( get_attached_file( $attachment_id ) ) );

	$progress = tjwt_calculate_job_progress( $job_id );

	wp_send_json_success(
		array(
			'attachment_id' => $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
			'progress'      => $progress,
		)
	);
}
add_action( 'wp_ajax_tjwt_upload_job_photo', 'tjwt_ajax_upload_job_photo' );

function tjwt_ajax_complete_job() {
	check_ajax_referer( 'tjwt_portal_nonce', 'nonce' );
	$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
	tjwt_authorize_technician_job( $job_id );

	$progress = tjwt_calculate_job_progress( $job_id );
	if ( ! $progress['steps_ready'] ) {
		wp_send_json_error( array( 'message' => __( 'Please complete all required workflow steps before marking this job complete.', 'technician-job-workflow-tracker' ) ), 400 );
	}
	if ( ! $progress['photos_ready'] ) {
		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: %d: Minimum required number of service photos */
					__( 'Photo upload is mandatory: please upload at least %d service photo(s) before completing this job.', 'technician-job-workflow-tracker' ),
					absint( $progress['min_photos'] )
				),
			),
			400
		);
	}

	update_post_meta( $job_id, '_tjwt_job_status', 'completed' );
	tjwt_log_job_history( $job_id, __( 'Job completed', 'technician-job-workflow-tracker' ) );
	tjwt_maybe_send_notification( 'completed', $job_id );

	$statuses = tjwt_get_job_statuses();
	wp_send_json_success(
		array(
			'status'       => 'completed',
			'status_label' => $statuses['completed'],
		)
	);
}
add_action( 'wp_ajax_tjwt_complete_job', 'tjwt_ajax_complete_job' );

/**
 * 9. Frontend Technician Portal Shortcodes:
 *    - Primary: [technician_job_portal]
 *    - Alias:   [service_job_portal]
 */
function tjwt_enqueue_portal_assets() {
	wp_enqueue_style(
		'tjwt-portal-style',
		TJWT_PLUGIN_URL . 'assets/css/tjwt-frontend.css',
		array(),
		TJWT_VERSION
	);

	wp_enqueue_script(
		'tjwt-portal-script',
		TJWT_PLUGIN_URL . 'assets/js/tjwt-frontend.js',
		array( 'jquery' ),
		TJWT_VERSION,
		true
	);

	wp_localize_script(
		'tjwt-portal-script',
		'tjwtPortalData',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'tjwt_portal_nonce' ),
			'i18n'    => array(
				'confirmComplete' => __( 'Mark this service job as Completed?', 'technician-job-workflow-tracker' ),
				'uploading'       => __( 'Uploading photo...', 'technician-job-workflow-tracker' ),
				'savingNote'      => __( 'Saving note...', 'technician-job-workflow-tracker' ),
			),
		)
	);
}

function tjwt_render_portal_shortcode() {
	tjwt_enqueue_portal_assets();

	if ( ! is_user_logged_in() ) {
		ob_start();
		?>
		<div class="tjwt-portal-wrap tjwt-login-wrapper">
			<div class="tjwt-login-card">
				<div class="tjwt-login-header">
					<div class="tjwt-login-icon" aria-hidden="true">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
						</svg>
					</div>
					<h2><?php esc_html_e( 'Technician Portal', 'technician-job-workflow-tracker' ); ?></h2>
					<p><?php esc_html_e( 'Sign in with your technician credentials to view and complete assigned service jobs.', 'technician-job-workflow-tracker' ); ?></p>
				</div>
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['login'] ) && 'failed' === $_GET['login'] ) : ?>
					<div class="tjwt-alert-error tjwt-login-alert">
						<?php esc_html_e( 'Invalid username or password. Please try again.', 'technician-job-workflow-tracker' ); ?>
					</div>
				<?php endif; ?>
				<div class="tjwt-login-form-body">
					<?php
					wp_login_form(
						array(
							'redirect'       => get_permalink(),
							'form_id'        => 'tjwt-tech-loginform',
							'label_username' => __( 'Username or Email Address', 'technician-job-workflow-tracker' ),
							'label_password' => __( 'Password', 'technician-job-workflow-tracker' ),
							'label_remember' => __( 'Keep me signed in', 'technician-job-workflow-tracker' ),
							'label_log_in'   => __( 'Sign In to Portal', 'technician-job-workflow-tracker' ),
							'id_username'    => 'tjwt_user_login',
							'id_password'    => 'tjwt_user_pass',
							'id_remember'    => 'tjwt_rememberme',
							'id_submit'      => 'tjwt_wp_submit',
							'remember'       => true,
						)
					);
					?>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	$user     = wp_get_current_user();
	$user_id  = $user->ID;
	$is_admin = current_user_can( 'manage_options' );
	$is_tech  = current_user_can( 'tjwt_access_portal' ) || in_array( 'tjwt_technician', (array) $user->roles, true );

	if ( ! $is_admin && ! $is_tech ) {
		return '<div class="tjwt-portal-wrap"><p class="tjwt-alert-error">' . esc_html__( 'You do not have permission to access the Technician Portal.', 'technician-job-workflow-tracker' ) . '</p></div>';
	}

	if ( ! $is_admin && ! tjwt_is_technician_active( $user_id ) ) {
		return '<div class="tjwt-portal-wrap"><p class="tjwt-alert-error">' . esc_html__( 'Your technician account has been deactivated. Contact your administrator.', 'technician-job-workflow-tracker' ) . '</p></div>';
	}

	$priorities = tjwt_get_job_priorities();

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['tjwt_job_id'] ) || isset( $_GET['swm_job_id'] ) ) {
		$job_id = isset( $_GET['tjwt_job_id'] ) ? absint( $_GET['tjwt_job_id'] ) : absint( $_GET['swm_job_id'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$job    = get_post( $job_id );
		if ( ! $job || 'tjwt_job' !== $job->post_type ) {
			return '<div class="tjwt-portal-wrap"><p class="tjwt-alert-error">' . esc_html__( 'Job not found.', 'technician-job-workflow-tracker' ) . '</p></div>';
		}

		$assigned_tech = absint( get_post_meta( $job_id, '_tjwt_assigned_tech', true ) );
		if ( ! $is_admin && $assigned_tech !== $user_id ) {
			return '<div class="tjwt-portal-wrap"><p class="tjwt-alert-error">' . esc_html__( "Unauthorized: You cannot view another technician's job.", 'technician-job-workflow-tracker' ) . '</p></div>';
		}

		$code        = get_post_meta( $job_id, '_tjwt_job_code', true );
		$wf_id       = absint( get_post_meta( $job_id, '_tjwt_workflow_id', true ) );
		$status      = get_post_meta( $job_id, '_tjwt_job_status', true );
		$priority    = get_post_meta( $job_id, '_tjwt_job_priority', true ) ?: 'normal';
		$statuses    = tjwt_get_job_statuses();
		$steps       = get_post_meta( $job_id, '_tjwt_job_steps', true );
		$completed   = get_post_meta( $job_id, '_tjwt_completed_steps', true );
		$wf_fields   = get_post_meta( $wf_id, '_tjwt_workflow_fields', true );
		$custom_vals = get_post_meta( $job_id, '_tjwt_custom_field_values', true );
		$photos      = get_post_meta( $job_id, '_tjwt_job_photos', true );
		$history     = get_post_meta( $job_id, '_tjwt_job_history', true );
		$progress    = tjwt_calculate_job_progress( $job_id );
		$back_url    = remove_query_arg( array( 'tjwt_job_id', 'swm_job_id' ), get_permalink() );

		$missing_reasons = array();
		if ( ! $progress['steps_ready'] ) {
			$missing_reasons[] = __( 'complete all required checklist steps', 'technician-job-workflow-tracker' );
		}
		if ( ! $progress['photos_ready'] ) {
			/* translators: %d: Minimum required number of service photos */
			$missing_reasons[] = sprintf( __( 'upload at least %d service photo(s)', 'technician-job-workflow-tracker' ), absint( $progress['min_photos'] ) );
		}

		ob_start();
		?>
		<div class="tjwt-portal-wrap" data-job-id="<?php echo esc_attr( $job_id ); ?>">
			<div class="tjwt-portal-topbar">
				<a href="<?php echo esc_url( $back_url ); ?>" class="tjwt-btn tjwt-btn-outline">&larr; <?php esc_html_e( 'Back to Jobs', 'technician-job-workflow-tracker' ); ?></a>
				<div>
					<span class="tjwt-prio-pill tjwt-prio-<?php echo esc_attr( $priority ); ?>"><?php echo esc_html( $priorities[ $priority ] ?? $priority ); ?></span>
					<span id="tjwt-job-status-pill" class="tjwt-status-pill tjwt-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $statuses[ $status ] ?? $status ); ?></span>
				</div>
			</div>

			<div class="tjwt-portal-card">
				<span class="tjwt-job-code"><?php echo esc_html( $code ); ?> &bull; <?php echo esc_html( get_the_title( $wf_id ) ); ?></span>
				<h2 class="tjwt-detail-title"><?php echo esc_html( $job->post_title ); ?></h2>

				<div class="tjwt-info-grid">
					<div><strong><?php esc_html_e( 'Customer:', 'technician-job-workflow-tracker' ); ?></strong> <?php echo esc_html( get_post_meta( $job_id, '_tjwt_customer_name', true ) ); ?></div>
					<div><strong><?php esc_html_e( 'Phone:', 'technician-job-workflow-tracker' ); ?></strong> <a href="tel:<?php echo esc_attr( get_post_meta( $job_id, '_tjwt_customer_phone', true ) ); ?>"><?php echo esc_html( get_post_meta( $job_id, '_tjwt_customer_phone', true ) ); ?></a></div>
					<div><strong><?php esc_html_e( 'Scheduled:', 'technician-job-workflow-tracker' ); ?></strong> <?php echo esc_html( tjwt_format_date( get_post_meta( $job_id, '_tjwt_scheduled_date', true ) ) ); ?></div>
					<div><strong><?php esc_html_e( 'Address:', 'technician-job-workflow-tracker' ); ?></strong> <?php echo esc_html( get_post_meta( $job_id, '_tjwt_service_address', true ) ); ?></div>
				</div>

				<?php $notes = get_post_meta( $job_id, '_tjwt_job_notes', true ); ?>
				<?php if ( ! empty( $notes ) ) : ?>
					<div class="tjwt-dispatch-note">
						<strong><?php esc_html_e( 'Instructions:', 'technician-job-workflow-tracker' ); ?></strong>
						<p><?php echo nl2br( esc_html( $notes ) ); ?></p>
					</div>
				<?php endif; ?>

				<?php if ( is_array( $wf_fields ) && ! empty( $wf_fields ) ) : ?>
					<div class="tjwt-custom-specs">
						<h4><?php esc_html_e( 'Service Specifications', 'technician-job-workflow-tracker' ); ?></h4>
						<ul>
							<?php
							foreach ( $wf_fields as $field ) :
								$val = is_array( $custom_vals ) && isset( $custom_vals[ $field['key'] ] ) ? $custom_vals[ $field['key'] ] : '';
								if ( 'checkbox' === $field['type'] ) {
									$val = ( '1' === $val ) ? __( 'Yes', 'technician-job-workflow-tracker' ) : __( 'No', 'technician-job-workflow-tracker' );
								}
								?>
								<li><strong><?php echo esc_html( $field['label'] ); ?>:</strong> <?php echo esc_html( $val ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			</div>

			<div class="tjwt-portal-card">
				<div class="tjwt-progress-wrap">
					<div class="tjwt-progress-meta">
						<strong><?php esc_html_e( 'Workflow Checklist', 'technician-job-workflow-tracker' ); ?></strong>
						<span id="tjwt-progress-text"><?php echo esc_html( $progress['done'] . '/' . $progress['total'] . ' (' . $progress['percent'] . '%)' ); ?></span>
					</div>
					<div class="tjwt-progress-track">
						<div id="tjwt-progress-bar-fill" class="tjwt-progress-bar-fill" style="width: <?php echo esc_attr( $progress['percent'] ); ?>%;"></div>
					</div>
				</div>

				<div class="tjwt-step-list">
					<?php
					if ( is_array( $steps ) ) :
						foreach ( $steps as $step ) :
							$is_done = is_array( $completed ) && in_array( $step['id'], $completed, true );
							?>
							<label class="tjwt-step-item <?php echo $is_done ? 'is-completed' : ''; ?>">
								<input type="checkbox" class="tjwt-step-checkbox" data-step-id="<?php echo esc_attr( $step['id'] ); ?>" <?php checked( $is_done ); ?> <?php disabled( 'completed', $status ); ?>>
								<span class="tjwt-step-text"><?php echo esc_html( $step['label'] ); ?></span>
								<?php if ( ! empty( $step['required'] ) ) : ?>
									<span class="tjwt-req-badge"><?php esc_html_e( 'Required', 'technician-job-workflow-tracker' ); ?></span>
								<?php endif; ?>
							</label>
							<?php
						endforeach;
					endif;
					?>
				</div>
			</div>

			<div class="tjwt-portal-card">
				<h3><?php esc_html_e( 'Service Photos (Mandatory)', 'technician-job-workflow-tracker' ); ?></h3>
				<div id="tjwt-photo-req-banner" class="tjwt-photo-req-banner <?php echo $progress['photos_ready'] ? 'is-satisfied' : ''; ?>">
					<?php
					/* translators: 1: Uploaded photo count, 2: Minimum required photo count */
					printf( esc_html__( 'Uploaded: %1$d / %2$d mandatory photo(s)', 'technician-job-workflow-tracker' ), absint( $progress['photo_count'] ), absint( $progress['min_photos'] ) );
					?>
				</div>
				<div id="tjwt-portal-photo-grid" class="tjwt-portal-photos">
					<?php
					if ( is_array( $photos ) ) :
						foreach ( $photos as $att_id ) :
							$url = wp_get_attachment_url( absint( $att_id ) );
							if ( $url ) :
								?>
								<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><img src="<?php echo esc_url( $url ); ?>" alt=""></a>
								<?php
							endif;
						endforeach;
					endif;
					?>
				</div>

				<?php if ( 'completed' !== $status ) : ?>
					<form id="tjwt-photo-upload-form" class="tjwt-upload-box" enctype="multipart/form-data">
						<input type="file" id="tjwt-photo-input" name="tjwt_photo" accept="image/jpeg,image/png,image/webp" capture="environment" required>
						<button type="submit" id="tjwt-upload-photo-btn" class="tjwt-btn tjwt-btn-primary"><?php esc_html_e( 'Upload Photo', 'technician-job-workflow-tracker' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( 'completed' !== $status ) : ?>
				<div class="tjwt-portal-card">
					<button type="button" id="tjwt-complete-job-btn" class="tjwt-btn tjwt-btn-success tjwt-btn-block" <?php disabled( ! $progress['can_complete'] ); ?>>
						<?php esc_html_e( 'Mark Job as Completed', 'technician-job-workflow-tracker' ); ?>
					</button>
					<p id="tjwt-complete-hint" class="tjwt-hint-text" <?php echo $progress['can_complete'] ? 'style="display:none;"' : ''; ?>>
						<?php
						/* translators: %s: List of remaining requirements to finish the job */
						echo esc_html( sprintf( __( 'To finish this job: %s.', 'technician-job-workflow-tracker' ), implode( ' ' . __( 'and', 'technician-job-workflow-tracker' ) . ' ', $missing_reasons ) ) );
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="tjwt-portal-card">
				<h3><?php esc_html_e( 'Field Notes & Activity Log', 'technician-job-workflow-tracker' ); ?></h3>
				<?php if ( 'completed' !== $status ) : ?>
					<div class="tjwt-note-form">
						<textarea id="tjwt-new-note-text" rows="3" placeholder="<?php esc_attr_e( 'Add technician note, observations, parts used...', 'technician-job-workflow-tracker' ); ?>"></textarea>
						<button type="button" id="tjwt-add-note-btn" class="tjwt-btn tjwt-btn-secondary"><?php esc_html_e( 'Add Note', 'technician-job-workflow-tracker' ); ?></button>
					</div>
				<?php endif; ?>

				<ul id="tjwt-portal-history-list" class="tjwt-portal-history">
					<?php
					if ( is_array( $history ) ) :
						foreach ( array_reverse( $history ) as $entry ) :
							?>
							<li>
								<small><?php echo esc_html( $entry['timestamp'] . ' • ' . $entry['user_name'] ); ?></small>
								<strong><?php echo esc_html( $entry['action'] ); ?></strong>
								<?php if ( ! empty( $entry['details'] ) ) : ?>
									<p><?php echo esc_html( $entry['details'] ); ?></p>
								<?php endif; ?>
							</li>
							<?php
						endforeach;
					endif;
					?>
				</ul>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	$args = array(
		'post_type'      => 'tjwt_job',
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	if ( ! $is_admin ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$args['meta_query'] = array(
			array(
				'key'   => '_tjwt_assigned_tech',
				'value' => $user_id,
			),
		);
	}

	$jobs     = get_posts( $args );
	$statuses = tjwt_get_job_statuses();

	ob_start();
	?>
	<div class="tjwt-portal-wrap">
		<div class="tjwt-portal-topbar">
			<div>
				<h2><?php esc_html_e( 'My Assigned Jobs', 'technician-job-workflow-tracker' ); ?></h2>
				<span class="tjwt-tech-greeting">
					<?php
					/* translators: %s: Logged-in user display name */
					printf( esc_html__( 'Logged in as %s', 'technician-job-workflow-tracker' ), esc_html( $user->display_name ) );
					?>
				</span>
			</div>
			<a href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>" class="tjwt-btn tjwt-btn-outline"><?php esc_html_e( 'Log Out', 'technician-job-workflow-tracker' ); ?></a>
		</div>

		<?php if ( empty( $jobs ) ) : ?>
			<div class="tjwt-portal-card">
				<p><?php esc_html_e( 'You have no assigned service jobs at the moment.', 'technician-job-workflow-tracker' ); ?></p>
			</div>
		<?php else : ?>
			<div class="tjwt-job-cards-grid">
				<?php
				foreach ( $jobs as $job ) :
					$code     = get_post_meta( $job->ID, '_tjwt_job_code', true );
					$status   = get_post_meta( $job->ID, '_tjwt_job_status', true );
					$priority = get_post_meta( $job->ID, '_tjwt_job_priority', true ) ?: 'normal';
					$customer = get_post_meta( $job->ID, '_tjwt_customer_name', true );
					$address  = get_post_meta( $job->ID, '_tjwt_service_address', true );
					$sched    = get_post_meta( $job->ID, '_tjwt_scheduled_date', true );
					$progress = tjwt_calculate_job_progress( $job->ID );
					$open_url = add_query_arg( 'tjwt_job_id', $job->ID, get_permalink() );
					?>
					<div class="tjwt-portal-card tjwt-job-card">
						<div class="tjwt-job-card-head">
							<span class="tjwt-job-code"><?php echo esc_html( $code ); ?></span>
							<div>
								<span class="tjwt-prio-pill tjwt-prio-<?php echo esc_attr( $priority ); ?>"><?php echo esc_html( $priorities[ $priority ] ?? $priority ); ?></span>
								<span class="tjwt-status-pill tjwt-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $statuses[ $status ] ?? $status ); ?></span>
							</div>
						</div>
						<h3 class="tjwt-job-card-title"><?php echo esc_html( $job->post_title ); ?></h3>
						<p class="tjwt-job-meta"><strong><?php esc_html_e( 'Customer:', 'technician-job-workflow-tracker' ); ?></strong> <?php echo esc_html( $customer ); ?></p>
						<p class="tjwt-job-meta"><strong><?php esc_html_e( 'Date:', 'technician-job-workflow-tracker' ); ?></strong> <?php echo esc_html( tjwt_format_date( $sched ) ); ?></p>
						<p class="tjwt-job-meta"><strong><?php esc_html_e( 'Address:', 'technician-job-workflow-tracker' ); ?></strong> <?php echo esc_html( $address ); ?></p>

						<div class="tjwt-progress-wrap">
							<div class="tjwt-progress-meta">
								<span><?php esc_html_e( 'Progress', 'technician-job-workflow-tracker' ); ?></span>
								<span><?php echo esc_html( $progress['done'] . '/' . $progress['total'] . ' (' . $progress['percent'] . '%)' ); ?></span>
							</div>
							<div class="tjwt-progress-track">
								<div class="tjwt-progress-bar-fill" style="width: <?php echo esc_attr( $progress['percent'] ); ?>%;"></div>
							</div>
						</div>

						<a href="<?php echo esc_url( $open_url ); ?>" class="tjwt-btn tjwt-btn-primary tjwt-btn-block">
							<?php esc_html_e( 'Open Job Details', 'technician-job-workflow-tracker' ); ?>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'technician_job_portal', 'tjwt_render_portal_shortcode' );
add_shortcode( 'service_job_portal', 'tjwt_render_portal_shortcode' );
