<?php
/**
 * Plugin Name:       Zingira Canopy
 * Description:       Seedling to Canopy mentorship platform: applications, one-click acceptance, personal welcome links, mentee profiles, six 90-day pathways, mentor assignment and review, sessions, events and attendance, partners and supporters, certificates and sponsor reporting. Works alongside Pentarch Live Edit.
 * Version:           1.6.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Pentarch Systems Solutions for Zingira Pesa
 * Text Domain:       zingira-canopy
 *
 * @package Zingira_Canopy
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/pathways.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/extras.php';

final class Zingira_Canopy {

	const VERSION = '1.6.3';
	const NS      = 'canopy/v1';
	const WORK    = 'canopy_work';
	const COHORT  = 'canopy_cohort';
	const BASE    = 'canopy';
	const TOKEN_DAYS = 60;

	public static $file;

	public static function init( $file ) {
		self::$file = $file;
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'keep_signed_in' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'route' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_members_out' ) );
		add_action( 'phpmailer_init', array( __CLASS__, 'mail_fallback' ), 9999 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'log_mail_ok' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'log_mail_fail' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_photos' ) );
		add_action( 'delete_user', array( __CLASS__, 'delete_user_work' ) );
		add_action( 'added_post_meta', array( __CLASS__, 'on_application' ), 10, 4 );
		add_filter( 'authenticate', array( __CLASS__, 'block_inactive' ), 99, 1 );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'cookie_days' ), 10, 3 );
		register_activation_hook( $file, array( __CLASS__, 'activate' ) );
		Zingira_Canopy_Admin::init();
		Zingira_Canopy_Extras::init();
	}

	/* ------------------------------------------------------------------
	 * Setup
	 * ---------------------------------------------------------------- */

	public static function activate() {
		self::roles();
		self::register();
		self::rewrites();
		flush_rewrite_rules();
	}

	public static function roles() {
		add_role( 'canopy_mentee', 'Canopy mentee', array( 'read' => true ) );
		add_role( 'canopy_mentor', 'Canopy mentor', array( 'read' => true, 'canopy_review' => true ) );
		add_role( 'canopy_manager', 'Canopy programme manager', array( 'read' => true, 'canopy_review' => true, 'canopy_manage' => true ) );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'canopy_review' );
			$admin->add_cap( 'canopy_manage' );
		}
		update_option( 'zcan_roles', self::VERSION );
	}

	public static function register() {
		if ( get_option( 'zcan_roles' ) !== self::VERSION ) {
			self::roles();
		}
		/* 1.5.0: personal links sent earlier get the longer life too. */
		if ( get_option( 'zcan_links_v' ) !== self::VERSION ) {
			foreach ( get_users( array( 'meta_key' => '_zcan_tok', 'fields' => 'ID' ) ) as $id ) {
				$exp = (int) get_user_meta( $id, '_zcan_tok_exp', true );
				update_user_meta( $id, '_zcan_tok_exp', max( $exp, time() + self::TOKEN_DAYS * DAY_IN_SECONDS ) );
			}
			update_option( 'zcan_links_v', self::VERSION, false );
		}
		$common = array(
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'zcan',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
		);
		register_post_type( self::COHORT, array_merge( $common, array(
			'labels' => array( 'name' => 'Cohorts', 'singular_name' => 'Cohort', 'add_new_item' => 'Add a cohort', 'edit_item' => 'Edit cohort', 'all_items' => 'Cohorts' ),
		) ) );
		register_post_type( self::WORK, array_merge( $common, array(
			'labels'           => array( 'name' => 'Submitted work', 'singular_name' => 'Submitted work', 'edit_item' => 'Review work', 'all_items' => 'Submitted work' ),
			'capabilities'     => array( 'create_posts' => 'do_not_allow' ),
			'delete_with_user' => true,
			'show_in_menu'     => false,
		) ) );
	}

	public static function rewrites() {
		add_rewrite_rule( '^' . self::BASE . '/?$', 'index.php?zcan=app', 'top' );
		add_rewrite_rule( '^' . self::BASE . '/certificate/([a-z0-9]{12,40})/?$', 'index.php?zcan=cert&zcan_key=$matches[1]', 'top' );
		add_rewrite_rule( '^join/([A-Za-z0-9]{12})/?$', 'index.php?zcan=app&zcan_key=$matches[1]', 'top' );
		add_rewrite_rule( '^' . self::BASE . '/photo/([0-9]+)/?$', 'index.php?zcan=photo&zcan_key=$matches[1]', 'top' );
		add_rewrite_rule( '^' . self::BASE . '/app\\.webmanifest/?$', 'index.php?zcan=manifest', 'top' );
		if ( get_option( 'zcan_rw' ) !== self::VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'zcan_rw', self::VERSION );
		}
	}

	public static function query_vars( $v ) {
		$v[] = 'zcan';
		$v[] = 'zcan_key';
		return $v;
	}

	public static function settings() {
		$s = get_option( 'zcan_settings', array() );
		$s = wp_parse_args( is_array( $s ) ? $s : array(), array(
			'notify'   => get_option( 'admin_email' ),
			'whatsapp' => '+1 530 757 1490',
			'signer'   => "Dr Moffatt Kang'iri Ngugi",
			'role'     => 'Founder and CEO, Zingira Pesa Ltd',
			'logo'     => 'https://zingirapesa.com/wp-content/uploads/2026/11/zp-logo-header.webp',
			'main'     => 'https://zingirapesa.com',
			'lead'     => 0,
			'sender'   => 'Dr Moffatt Ngugi',
			'from'     => 'moffattngugi@zingirapesa.com',
		) );
		if ( ! $s['lead'] || ! get_userdata( (int) $s['lead'] ) ) {
			$s['lead'] = self::guess_lead();
		}
		return $s;
	}

	/* The lead mentor: every mentee without another mentor is theirs. */
	private static function guess_lead() {
		$admins = get_users( array( 'role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC' ) );
		foreach ( $admins as $a ) {
			if ( false !== stripos( $a->display_name . ' ' . $a->user_login . ' ' . $a->user_email, 'moffat' ) ) {
				return (int) $a->ID;
			}
		}
		return $admins ? (int) $admins[0]->ID : 0;
	}

	public static function lead() {
		return (int) self::settings()['lead'];
	}

	/* ------------------------------------------------------------------
	 * Small helpers
	 * ---------------------------------------------------------------- */

	/* International digits only, e.g. 254712345678. Kenyan local numbers are converted. */
	public static function phone( $p ) {
		$d = preg_replace( '/\D/', '', (string) $p );
		if ( 0 === strpos( $d, '00' ) ) {
			$d = substr( $d, 2 );
		}
		if ( 0 === strpos( $d, '0' ) && strlen( $d ) === 10 ) {
			$d = '254' . substr( $d, 1 );
		}
		return $d;
	}

	public static function user_by_phone( $phone ) {
		$phone = self::phone( $phone );
		if ( strlen( $phone ) < 9 ) {
			return null;
		}
		$u = get_users( array( 'meta_key' => '_zcan_phone', 'meta_value' => $phone, 'number' => 1 ) );
		return $u ? $u[0] : null;
	}

	public static function is_admin_user( $uid = 0 ) {
		return $uid ? ( user_can( $uid, 'canopy_manage' ) || user_can( $uid, 'edit_posts' ) ) : ( current_user_can( 'canopy_manage' ) || current_user_can( 'edit_posts' ) );
	}

	public static function is_mentee( $uid ) {
		$u = get_userdata( $uid );
		return $u && in_array( 'canopy_mentee', (array) $u->roles, true );
	}

	public static function is_mentor( $uid ) {
		$u = get_userdata( $uid );
		return $u && ( in_array( 'canopy_mentor', (array) $u->roles, true ) || ( self::is_admin_user( $u->ID ) && (int) $u->ID === self::lead() ) );
	}

	public static function mentor_of( $mentee ) {
		$m = (int) get_user_meta( $mentee, '_zcan_mentor', true );
		return ( $m && get_userdata( $m ) ) ? $m : self::lead();
	}

	/* Can the current user see this mentee's details and work? */
	public static function can_see( $mentee ) {
		$me = get_current_user_id();
		if ( ! $me ) {
			return false;
		}
		if ( (int) $mentee === $me || self::is_admin_user() ) {
			return true;
		}
		return current_user_can( 'canopy_review' ) && self::mentor_of( $mentee ) === $me;
	}

	public static function real_email( $u ) {
		return ( $u && $u->user_email && false === strpos( $u->user_email, '@members.invalid' ) ) ? $u->user_email : '';
	}

	public static function first_name( $name ) {
		$name = trim( (string) $name );
		return $name ? strtok( $name, ' ' ) : '';
	}

	public static function app_url( $args = array() ) {
		return add_query_arg( $args, home_url( '/' . self::BASE . '/' ) );
	}

	public static function wa_url( $phone, $text ) {
		return 'https://wa.me/' . self::phone( $phone ) . '?text=' . rawurlencode( $text );
	}

	/* Fields saved with an application by Pentarch Live Edit. */
	public static function entry_fields( $id ) {
		$f = json_decode( (string) get_post_meta( $id, '_fields', true ), true );
		return is_array( $f ) ? $f : array();
	}

	/* A mentor's areas, from "A; B; C" (application) or an array of keys (My Canopy). */
	public static function area_keys( $v ) {
		$all  = zcan_areas();
		$list = is_array( $v ) ? $v : preg_split( '/\s*;\s*/', (string) $v );
		$out  = array();
		foreach ( $list as $x ) {
			$k = isset( $all[ $x ] ) ? $x : self::area_key( $x );
			if ( $k && ! in_array( $k, $out, true ) ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	public static function mentor_areas( $uid ) {
		$a = get_user_meta( $uid, '_zcan_areas', true );
		return is_array( $a ) ? array_values( $a ) : array();
	}

	public static function area_key( $name ) {
		foreach ( zcan_areas() as $k => $a ) {
			if ( 0 === strcasecmp( html_entity_decode( $a['name'] ), html_entity_decode( (string) $name ) ) ) {
				return $k;
			}
		}
		return '';
	}

	public static function newest_cohort() {
		$c = get_posts( array( 'post_type' => self::COHORT, 'post_status' => 'publish', 'numberposts' => 1 ) );
		return $c ? $c[0] : null;
	}

	public static function touch( $uid ) {
		update_user_meta( $uid, '_zcan_last', time() );
	}

	public static function last_activity( $uid ) {
		$last = max( (int) get_user_meta( $uid, '_zcan_last', true ), (int) get_user_meta( $uid, '_zcan_joined', true ) );
		for ( $i = 1; $i <= 3; $i++ ) {
			$w = self::work_for( $uid, $i );
			if ( $w ) {
				$last = max( $last, (int) get_post_modified_time( 'U', true, $w ) );
			}
		}
		return $last;
	}

	/* ------------------------------------------------------------------
	 * Email
	 * ---------------------------------------------------------------- */

	/*
	 * PHP's mail() is switched off on this server, so every wp_mail() call would
	 * fail. When nothing else has set up a mailer, use the server's sendmail.
	 */
	public static function mail_fallback( $phpmailer ) {
		if ( 'mail' === $phpmailer->Mailer && ! function_exists( 'mail' ) ) {
			$sendmail = ini_get( 'sendmail_path' ) ? strtok( ini_get( 'sendmail_path' ), ' ' ) : '/usr/sbin/sendmail';
			if ( function_exists( 'popen' ) && @is_executable( $sendmail ) ) {
				$phpmailer->isSendmail();
				$phpmailer->Sendmail = $sendmail;
				return;
			}
			$phpmailer->isSMTP();
			$phpmailer->Host        = 'localhost';
			$phpmailer->Port        = 25;
			$phpmailer->SMTPAuth    = false;
			$phpmailer->SMTPAutoTLS = false;
			$phpmailer->Timeout     = 10;
		}
	}

	public static function from_name( $name ) {
		return 'WordPress' === $name ? get_bloginfo( 'name' ) : $name;
	}

	private static function log_mail( $ok, $to, $subject, $err = '' ) {
		$log = get_option( 'zcan_mail_log', array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array( time(), $ok ? 1 : 0, is_array( $to ) ? implode( ', ', $to ) : (string) $to, (string) $subject, (string) $err ) );
		update_option( 'zcan_mail_log', array_slice( $log, 0, 40 ), false );
	}

	public static function log_mail_ok( $d ) {
		if ( isset( $d['subject'] ) && false !== strpos( (string) $d['subject'], 'Seedling to Canopy' ) || ( isset( $d['subject'] ) && 0 === strpos( (string) $d['subject'], '[Canopy]' ) ) ) {
			self::log_mail( true, isset( $d['to'] ) ? $d['to'] : '', $d['subject'] );
		}
	}

	public static function log_mail_fail( $e ) {
		$d = $e->get_error_data();
		if ( is_array( $d ) && isset( $d['subject'] ) ) {
			self::log_mail( false, isset( $d['to'] ) ? $d['to'] : '', $d['subject'], $e->get_error_message() );
		}
	}

	public static function mail( $to, $subject, $body ) {
		if ( ! $to || ! is_email( $to ) ) {
			return false;
		}
		$from    = self::settings()['from'];
		$headers = is_email( $from ) ? array( 'From: Zingira Pesa · Seedling to Canopy <' . $from . '>', 'Reply-To: ' . $from ) : array();
		return wp_mail( $to, $subject, $body . "\n\n—\nSeedling to Canopy · Zingira Pesa\n" . self::settings()['main'] . '/mentorship/', $headers );
	}

	public static function notify( $subject, $body, $also = 0 ) {
		$to = self::settings()['notify'];
		if ( $to ) {
			self::mail( $to, '[Canopy] ' . $subject, $body );
		}
		if ( $also ) {
			$m = get_userdata( $also );
			$e = self::real_email( $m );
			if ( $e && strtolower( $e ) !== strtolower( (string) $to ) ) {
				self::mail( $e, '[Canopy] ' . $subject, $body );
			}
		}
	}

	/* Thank applicants who gave an email address, as soon as their application is saved. */
	public static function on_application( $mid, $post_id, $key, $value ) {
		if ( '_fields' !== $key || 'ple_entry' !== get_post_type( $post_id ) ) {
			return;
		}
		$title = get_post_field( 'post_title', $post_id );
		$mentor = 0 === strpos( $title, 'Mentor application' );
		if ( ! $mentor && 0 !== strpos( $title, 'Mentorship application' ) ) {
			return;
		}
		$f = is_array( $value ) ? $value : json_decode( (string) $value, true );
		if ( ! is_array( $f ) || empty( $f['Email'] ) || ! is_email( $f['Email'] ) ) {
			return;
		}
		$first = self::first_name( isset( $f['Name'] ) ? $f['Name'] : '' );
		$body  = $mentor
			? "Dear {$first},\n\nThank you for offering to mentor with Seedling to Canopy. We have received your application and will contact you within one week to discuss how you would like to contribute."
			: "Dear {$first},\n\nThank you for applying to Seedling to Canopy. We have received your application and will contact you on WhatsApp within one week.";
		self::mail( $f['Email'], 'Seedling to Canopy: application received', $body . "\n\nKind regards,\n" . self::settings()['sender'] . "\nZingira Pesa" );
	}

	/* ------------------------------------------------------------------
	 * Accounts, welcome links and access
	 * ---------------------------------------------------------------- */

	/* Create (or reuse) the account for an accepted applicant. Returns user ID or WP_Error. */
	public static function create_member( $f, $role, $entry_id = 0 ) {
		$name  = sanitize_text_field( isset( $f['Name'] ) ? $f['Name'] : '' );
		$phone = self::phone( isset( $f['WhatsApp'] ) ? $f['WhatsApp'] : '' );
		$email = sanitize_email( isset( $f['Email'] ) ? $f['Email'] : '' );
		if ( strlen( $phone ) < 9 ) {
			return new WP_Error( 'zcan_phone', 'This application has no valid WhatsApp number.' );
		}
		$existing = self::user_by_phone( $phone );
		if ( ! $existing && $email && email_exists( $email ) ) {
			$existing = get_user_by( 'email', $email );
		}
		if ( $existing ) {
			$uid = (int) $existing->ID;
			if ( 'canopy_mentor' === $role && ! user_can( $uid, 'edit_posts' ) && ! in_array( 'canopy_mentor', (array) $existing->roles, true ) ) {
				$existing->add_role( 'canopy_mentor' );
			}
		} else {
			$uid = wp_insert_user( array(
				'user_login'   => ( 'canopy_mentor' === $role ? 'r' : 'm' ) . $phone,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => $email && ! email_exists( $email ) ? $email : 'm' . $phone . '@members.invalid',
				'display_name' => $name,
				'first_name'   => self::first_name( $name ),
				'role'         => $role,
			) );
			if ( is_wp_error( $uid ) ) {
				return $uid;
			}
			update_user_meta( $uid, '_zcan_needpass', 1 );
		}
		update_user_meta( $uid, '_zcan_phone', $phone );
		foreach ( array( 'Country' => '_zcan_country', 'Town or county' => '_zcan_town', 'Gender' => '_zcan_gender', 'Organisation and role' => '_zcan_org', 'Age' => '_zcan_age' ) as $k => $m ) {
			if ( ! empty( $f[ $k ] ) ) {
				update_user_meta( $uid, $m, sanitize_text_field( $f[ $k ] ) );
			}
		}
		if ( $entry_id ) {
			update_user_meta( $uid, '_zcan_entry', (int) $entry_id );
		}
		if ( 'canopy_mentee' === $role ) {
			if ( ! get_user_meta( $uid, '_zcan_cohort', true ) ) {
				$c = self::newest_cohort();
				if ( $c ) {
					update_user_meta( $uid, '_zcan_cohort', $c->ID );
				}
			}
			if ( ! get_user_meta( $uid, '_zcan_joined', true ) ) {
				update_user_meta( $uid, '_zcan_joined', time() );
			}
			$area = self::area_key( isset( $f['Area'] ) ? $f['Area'] : '' );
			if ( $area && ! get_user_meta( $uid, '_zcan_pref_area', true ) ) {
				update_user_meta( $uid, '_zcan_pref_area', $area );
			}
			if ( isset( $f['Age'] ) && 'Under 18' === $f['Age'] ) {
				update_user_meta( $uid, '_zcan_minor', 1 );
			}
			$seed = array(
				'place'  => isset( $f['Town or county'] ) ? sanitize_text_field( $f['Town or county'] ) : '',
				'light'  => isset( $f['Loves doing and good at'] ) ? sanitize_textarea_field( $f['Loves doing and good at'] ) : '',
				'roots'  => isset( $f['Nature problem in their area'] ) ? sanitize_textarea_field( $f['Nature problem in their area'] ) : '',
				'stage'  => isset( $f['Where they are now'] ) ? sanitize_text_field( $f['Where they are now'] ) : '',
				'study'  => isset( $f['Studied'] ) ? sanitize_text_field( $f['Studied'] ) : '',
			);
			if ( ! get_user_meta( $uid, '_zcan_seed', true ) ) {
				update_user_meta( $uid, '_zcan_seed', wp_slash( wp_json_encode( $seed ) ) );
			}
		} else {
			if ( ! get_user_meta( $uid, '_zcan_capacity', true ) ) {
				update_user_meta( $uid, '_zcan_capacity', 3 );
			}
			$keys = self::area_keys( isset( $f['Area'] ) ? $f['Area'] : '' );
			if ( $keys ) {
				update_user_meta( $uid, '_zcan_areas', $keys );
			}
			delete_user_meta( $uid, '_zcan_off' );
		}
		return $uid;
	}

	/* A personal sign-in link. Only a hash is stored; a new link replaces the old one. */
	public static function issue_link( $uid ) {
		$tok = wp_generate_password( 12, false, false );
		update_user_meta( $uid, '_zcan_tok', hash( 'sha256', $tok ) );
		update_user_meta( $uid, '_zcan_tok_exp', time() + self::TOKEN_DAYS * DAY_IN_SECONDS );
		return home_url( '/join/' . $tok );
	}

	public static function welcome_text( $uid, $link ) {
		$u      = get_userdata( $uid );
		$name   = $u ? trim( $u->display_name ) : '';
		$mentor = self::is_mentor( $uid ) && ! self::is_mentee( $uid );
		$s      = self::settings();
		$home   = preg_replace( '#^https?://#', '', home_url( '/' . self::BASE ) );
		if ( $u && in_array( 'canopy_manager', (array) $u->roles, true ) ) {
			return 'Hello ' . $name . ",\n\nYou now have access to manage *Seedling to Canopy* from My Canopy: applications, mentees, mentors, reports and settings.\n\n*To get started (2 minutes):*\n1. Open your personal link: " . $link . "\n2. Choose a password\n3. After that, log in any time at " . $home . " with your WhatsApp number and password\n\nThe link works until you choose your password (up to " . self::TOKEN_DAYS . " days).\n\nZingira Pesa";
		}
		if ( $mentor ) {
			return 'Hello ' . $name . ",\n\nThank you for joining *Seedling to Canopy* as a mentor.\n\n*Your next step (2 minutes):*\n1. Open your personal link: " . $link . "\n2. Meet your mentees on your My Canopy page\n\nOpening the link signs you in, and you stay signed in on that phone. You can also choose a password to log in on another phone at " . $home . ".\n\n" . $s['sender'] . "\nZingira Pesa";
		}
		return 'Hello ' . $name . ",\n\nCongratulations! You have been accepted into *Seedling to Canopy*, Zingira Pesa's youth mentorship programme.\n\n*Your next step (5 minutes):*\n1. Open your personal link: " . $link . "\n2. Tell us a little about yourself (no experience needed)\n\nOpening the link signs you in, and you stay signed in on that phone. You can also choose a password to log in on another phone at " . $home . ".\n\nYour mentor will then confirm the time of your first 30-minute session.\n\n" . $s['sender'] . "\nZingira Pesa";
	}

	/* Issue a link, email it if possible, and return the WhatsApp message link. */
	public static function send_welcome( $uid ) {
		$link = self::issue_link( $uid );
		$text = self::welcome_text( $uid, $link );
		$u    = get_userdata( $uid );
		$e    = self::real_email( $u );
		if ( $e ) {
			self::mail( $e, 'Seedling to Canopy: your personal link', str_replace( '*', '', $text ) );
		}
		update_user_meta( $uid, '_zcan_invited', time() );
		return self::wa_url( get_user_meta( $uid, '_zcan_phone', true ), $text );
	}

	public static function block_inactive( $user ) {
		if ( $user instanceof WP_User && get_user_meta( $user->ID, '_zcan_off', true ) ) {
			return new WP_Error( 'zcan_off', 'This account is no longer active.' );
		}
		return $user;
	}

	/* Members and the programme team stay signed in on their phone for a year. */
	public static function cookie_days( $len, $uid, $remember ) {
		return ( $remember && ( self::is_mentee( $uid ) || self::is_mentor( $uid ) || self::is_admin_user( $uid ) ) ) ? YEAR_IN_SECONDS : $len;
	}

	/* Each visit (at most once a week) renews the sign-in, so active members are never signed out. */
	public static function keep_signed_in() {
		if ( ! is_user_logged_in() || wp_doing_cron() ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! ( self::is_mentee( $uid ) || self::is_mentor( $uid ) ) ) {
			return;
		}
		$last = (int) get_user_meta( $uid, '_zcan_renewed', true );
		if ( $last > time() - WEEK_IN_SECONDS || headers_sent() ) {
			return;
		}
		update_user_meta( $uid, '_zcan_renewed', time() );
		wp_set_auth_cookie( $uid, true, is_ssl() );
	}

	public static function admin_bar( $show ) {
		return current_user_can( 'edit_posts' ) ? $show : false;
	}

	/* Mentees and mentors use My Canopy, not wp-admin. */
	public static function keep_members_out() {
		if ( wp_doing_ajax() || ! is_user_logged_in() || current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( isset( $_SERVER['SCRIPT_NAME'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ), 'admin-post.php' ) ) {
			return;
		}
		wp_safe_redirect( home_url( '/' . self::BASE . '/' ) );
		exit;
	}

	/* Photos belong to the work they were sent with. */
	public static function delete_photos( $id ) {
		if ( self::WORK !== get_post_type( $id ) ) {
			return;
		}
		foreach ( (array) json_decode( (string) get_post_meta( $id, '_zcan_photos', true ), true ) as $aid ) {
			wp_delete_attachment( (int) $aid, true );
		}
	}

	public static function delete_user_work( $uid ) {
		foreach ( get_posts( array( 'post_type' => self::WORK, 'post_status' => 'any', 'author' => (int) $uid, 'numberposts' => -1, 'fields' => 'ids' ) ) as $wid ) {
			wp_delete_post( $wid, true );
		}
		foreach ( get_users( array( 'meta_key' => '_zcan_mentor', 'meta_value' => (int) $uid, 'fields' => 'ID' ) ) as $m ) {
			delete_user_meta( $m, '_zcan_mentor' );
		}
	}

	private static function url( $f ) {
		return plugins_url( 'assets/' . $f, self::$file ) . '?v=' . self::VERSION;
	}

	/* ------------------------------------------------------------------
	 * Front-end routes
	 * ---------------------------------------------------------------- */

	public static function route() {
		$r = get_query_var( 'zcan' );
		if ( $r && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( 'app' === $r ) {
			status_header( 200 );
			nocache_headers();
			self::app_page();
			exit;
		}
		if ( 'cert' === $r ) {
			self::certificate( sanitize_key( get_query_var( 'zcan_key' ) ) );
			exit;
		}
		if ( 'photo' === $r ) {
			self::photo( (int) get_query_var( 'zcan_key' ) );
			exit;
		}
		if ( 'manifest' === $r ) {
			status_header( 200 );
			header( 'Content-Type: application/manifest+json' );
			$icon = get_site_icon_url( 512 );
			echo wp_json_encode( array(
				'name'             => 'My Canopy',
				'short_name'       => 'My Canopy',
				'description'      => 'Seedling to Canopy mentorship by Zingira Pesa',
				'start_url'        => home_url( '/' . self::BASE . '/' ),
				'scope'            => home_url( '/' ),
				'display'          => 'standalone',
				'background_color' => '#FBFAF6',
				'theme_color'      => '#11303F',
				'icons'            => $icon ? array( array( 'src' => $icon, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ), array( 'src' => get_site_icon_url( 192 ), 'sizes' => '192x192', 'type' => 'image/png' ) ) : array(),
			) );
			exit;
		}
	}

	/* Work photos are only shown to the mentee, their mentor and admins. */
	private static function photo( $aid ) {
		$att = get_post( $aid );
		$ok  = $att && 'attachment' === $att->post_type && $att->post_parent && self::WORK === get_post_type( $att->post_parent ) && self::can_see( (int) get_post_field( 'post_author', $att->post_parent ) );
		$file = $ok ? get_attached_file( $aid ) : '';
		if ( ! $file || ! file_exists( $file ) ) {
			status_header( $ok ? 404 : 403 );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: ' . ( get_post_mime_type( $aid ) ? get_post_mime_type( $aid ) : 'image/jpeg' ) );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'Cache-Control: private, max-age=86400' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	private static function app_page() {
		$s    = self::settings();
		$boot = array(
			'app'    => home_url( '/' . self::BASE . '/' ),
			'rest'   => esc_url_raw( rest_url( self::NS . '/' ) ),
			'nonce'  => wp_create_nonce( 'wp_rest' ),
			'logged' => is_user_logged_in(),
			'home'   => home_url( '/' ),
			'main'   => $s['main'],
			'logo'   => $s['logo'],
			'wa'     => $s['whatsapp'],
			'admin'  => current_user_can( 'edit_posts' ) ? admin_url( 'admin.php?page=zcan' ) : '',
			'code'   => isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'w'      => get_query_var( 'zcan_key' ) ? preg_replace( '/[^0-9A-Za-z]/', '', (string) get_query_var( 'zcan_key' ) ) : ( isset( $_GET['invite'] ) ? preg_replace( '/[^0-9a-f.]/', '', sanitize_text_field( wp_unslash( $_GET['invite'] ) ) ) : '' ), // phpcs:ignore WordPress.Security.NonceVerification
		);
		$boot['wn'] = '';
		if ( $boot['w'] && false === strpos( $boot['w'], '.' ) && 12 === strlen( $boot['w'] ) ) {
			$f = get_users( array( 'meta_key' => '_zcan_tok', 'meta_value' => hash( 'sha256', $boot['w'] ), 'number' => 1 ) );
			if ( $f && (int) get_user_meta( $f[0]->ID, '_zcan_tok_exp', true ) > time() ) {
				$boot['wn'] = self::first_name( $f[0]->display_name );
			}
		}
		header( 'Referrer-Policy: no-referrer' );
		?><!doctype html>
<html lang="en-GB"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>My Canopy · Seedling to Canopy</title>
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<meta property="og:title" content="My Canopy · Seedling to Canopy">
<meta property="og:description" content="Zingira Pesa's youth mentorship programme.">
<meta name="theme-color" content="#11303F">
<link rel="manifest" href="<?php echo esc_url( home_url( '/' . self::BASE . '/app.webmanifest/' ) ); ?>">
<meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="My Canopy">
<?php if ( get_site_icon_url() ) : ?><link rel="icon" href="<?php echo esc_url( get_site_icon_url( 32 ) ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( get_site_icon_url( 180 ) ); ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,600&family=Manrope:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( self::url( 'app.css' ) ); ?>">
</head><body>
<div id="zc-app" aria-live="polite"><div class="zc-boot"><span class="zc-spin"></span></div></div>
<script>window.ZCAN=<?php echo wp_json_encode( $boot ); ?>;</script>
<script src="<?php echo esc_url( self::url( 'app.js' ) ); ?>"></script>
</body></html>
		<?php
	}

	private static function certificate( $key ) {
		$users = $key ? get_users( array( 'meta_key' => '_zcan_cert', 'meta_value' => $key, 'number' => 1 ) ) : array();
		if ( ! $users ) {
			status_header( 404 );
			wp_die( 'Certificate not found.', 'Not found', array( 'response' => 404 ) );
		}
		$u      = $users[0];
		$s      = self::settings();
		$areas  = zcan_areas();
		$area   = get_user_meta( $u->ID, '_zcan_area', true );
		$aname  = isset( $areas[ $area ] ) ? $areas[ $area ]['name'] : '';
		$final  = isset( $areas[ $area ] ) ? $areas[ $area ]['steps'][3]['title'] : '';
		$cid    = (int) get_user_meta( $u->ID, '_zcan_cohort', true );
		$cohort = $cid ? get_the_title( $cid ) : '';
		$done   = (int) get_user_meta( $u->ID, '_zcan_cert_at', true );
		$start  = (int) get_user_meta( $u->ID, '_zcan_joined', true );
		$issued = $done ? $done : time();
		$url    = home_url( '/' . self::BASE . '/certificate/' . $key . '/' );
		$own    = get_current_user_id() === (int) $u->ID;
		/* LinkedIn's "Add licence or certification" form, pre-filled for the holder. */
		$li     = add_query_arg( array_map( 'rawurlencode', array(
			'startTask'        => 'CERTIFICATION_NAME',
			'name'             => 'Seedling to Canopy · 90-day youth mentorship' . ( $aname ? ' (' . html_entity_decode( $aname ) . ')' : '' ),
			'organizationName' => 'Zingira Pesa',
			'issueYear'        => wp_date( 'Y', $issued ),
			'issueMonth'       => wp_date( 'n', $issued ),
			'certUrl'          => $url,
			'certId'           => strtoupper( $key ),
		) ), 'https://www.linkedin.com/profile/add' );
		?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Certificate · <?php echo esc_html( $u->display_name ); ?></title>
<?php if ( get_site_icon_url() ) : ?><link rel="icon" href="<?php echo esc_url( get_site_icon_url( 32 ) ); ?>"><?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:title" content="<?php echo esc_attr( $u->display_name . ' completed Seedling to Canopy' ); ?>">
<meta property="og:description" content="<?php echo esc_attr( 'A 90-day youth mentorship with Zingira Pesa' . ( $aname ? ' in ' . $aname : '' ) . '.' ); ?>">
<meta property="og:image" content="https://zingirapesa.com/wp-content/uploads/2026/11/zingira-pesa-natural-capital-share.jpg">
<meta property="og:url" content="<?php echo esc_url( home_url( '/' . self::BASE . '/certificate/' . $key . '/' ) ); ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,600&family=Manrope:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( self::url( 'cert.css' ) ); ?>">
</head><body>
<div class="bar"><a href="<?php echo esc_url( home_url( '/' . self::BASE . '/' ) ); ?>">&larr; My Canopy</a><span class="acts"><?php if ( $own ) : ?><a class="li" href="<?php echo esc_url( $li ); ?>" target="_blank" rel="noopener">Add to LinkedIn</a><?php endif; ?><button onclick="window.print()">Download or print</button></span></div>
<p class="ver"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l2.4 2.1 3.2-.3.9 3.1 2.8 1.6-1.1 3 1.1 3-2.8 1.6-.9 3.1-3.2-.3L12 22l-2.4-2.1-3.2.3-.9-3.1-2.8-1.6 1.1-3-1.1-3 2.8-1.6.9-3.1 3.2.3z" fill="#1B6A35"/><path d="M8 12.2l2.7 2.7L16.2 9.4" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span><b>Verified certificate.</b> Issued by Zingira Pesa to <?php echo esc_html( $u->display_name ); ?> on <?php echo esc_html( wp_date( 'j F Y', $issued ) ); ?><?php echo $aname ? ' for the ' . esc_html( html_entity_decode( $aname ) ) . ' pathway' : ''; ?>. Certificate ID <?php echo esc_html( strtoupper( $key ) ); ?>.</span></p>
<div class="sheet" tabindex="0" role="region" aria-label="Certificate"><div class="fit"><div class="c">
	<div class="side"><div class="s"><b>From Seedling<br><em>to Canopy</em></b><div class="stg">Seedling · Sapling · Canopy</div></div></div>
	<div class="frame"></div>
	<div class="main">
		<div class="logo"><img src="<?php echo esc_url( $s['logo'] ); ?>" alt="Zingira Pesa"></div>
		<div class="k">Certificate of completion</div>
		<h1>Youth Mentorship Programme</h1>
		<div class="to">This certifies that</div>
		<div class="name"><?php echo esc_html( $u->display_name ); ?></div>
		<div class="txt">has completed the 90-day <b>Seedling to Canopy</b> mentorship programme<?php echo $aname ? ' in <b>' . esc_html( $aname ) . '</b>' : ''; ?><?php echo $final ? ', finishing with <i>' . esc_html( $final ) . '</i>' : ''; ?>.</div>
		<div class="row">
			<div class="sig"><b><?php echo esc_html( $s['signer'] ); ?></b><?php echo esc_html( $s['role'] ); ?></div>
			<div class="seal">90 DAYS<br>COMPLETED</div>
			<div class="meta"><?php echo esc_html( $cohort ); ?><br><?php echo $start ? esc_html( wp_date( 'j M Y', $start ) ) . ' – ' : ''; ?><?php echo esc_html( wp_date( 'j M Y', $done ? $done : time() ) ); ?><br>Verify: <?php echo esc_html( preg_replace( '#^https?://#', '', home_url( '/' . self::BASE . '/certificate/' . $key ) ) ); ?></div>
		</div>
	</div>
</div></div></div>
<script>
/* Fit the A4 sheet to small screens; printing always uses the full size. */
(function(){var c=document.querySelector('.c'),w=document.querySelector('.fit');function f(){c.style.transform='';var s=Math.min(1,w.clientWidth/c.offsetWidth);c.style.transform=s<1?'scale('+s+')':'';w.style.height=s<1?Math.ceil(c.offsetHeight*s)+'px':'';}f();addEventListener('resize',f);addEventListener('beforeprint',function(){c.style.transform='';w.style.height='';});addEventListener('afterprint',f);})();
</script>
</body></html>
		<?php
	}

	/* ------------------------------------------------------------------
	 * REST
	 * ---------------------------------------------------------------- */

	public static function rest() {
		$open = '__return_true';
		$user = function () {
			return is_user_logged_in();
		};
		$rev = function () {
			return current_user_can( 'canopy_review' );
		};
		$man = function () {
			return self::is_admin_user();
		};
		$routes = array(
			array( '/join', 'POST', 'r_join', $open ),
			array( '/login', 'POST', 'r_login', $open ),
			array( '/welcome', 'POST', 'r_welcome', $open ),
			array( '/logout', 'POST', 'r_logout', $user ),
			array( '/password', 'POST', 'r_password', $user ),
			array( '/me', 'GET', 'r_me', $user ),
			array( '/compass', 'POST', 'r_compass', $user ),
			array( '/exit', 'POST', 'r_exit', $user ),
			array( '/work', 'POST', 'r_work', $user ),
			array( '/review', 'GET', 'r_review_list', $rev ),
			array( '/review/(?P<id>\d+)', 'POST', 'r_review', $rev ),
			array( '/mentees', 'GET', 'r_mentees', $rev ),
			array( '/session', 'POST', 'r_session', $rev ),
			array( '/resend', 'POST', 'r_resend', $rev ),
			array( '/mentor', 'POST', 'r_mentor_settings', $rev ),
			array( '/manage', 'GET', 'r_manage', $man ),
			array( '/manage', 'POST', 'r_manage_do', $man ),
			array( '/manage/report', 'GET', 'r_manage_report', $man ),
			array( '/manage/settings', 'GET', 'r_manage_settings', $man ),
		);
		foreach ( $routes as $r ) {
			register_rest_route( self::NS, $r[0], array( 'methods' => $r[1], 'callback' => array( __CLASS__, $r[2] ), 'permission_callback' => $r[3] ) );
		}
	}

	private static function throttle( $key, $max ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$k  = 'zcan_t_' . md5( $key . $ip );
		$n  = (int) get_transient( $k );
		if ( $n >= $max ) {
			return new WP_Error( 'zcan_busy', 'Too many tries. Please wait a few minutes and try again.', array( 'status' => 429 ) );
		}
		set_transient( $k, $n + 1, 15 * MINUTE_IN_SECONDS );
		return true;
	}

	private static function cohort_by_code( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( '' === $code ) {
			return null;
		}
		$q = get_posts( array( 'post_type' => self::COHORT, 'post_status' => 'publish', 'numberposts' => 1, 'meta_key' => '_zcan_code', 'meta_value' => $code ) );
		return $q ? $q[0] : null;
	}

	/* Sign-up with a cohort code: kept for group intakes. */
	public static function r_join( WP_REST_Request $req ) {
		$t = self::throttle( 'join', 6 );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		if ( '' !== (string) $req['website'] ) {
			return new WP_Error( 'zcan_bad', 'Please try again.', array( 'status' => 400 ) );
		}
		$name  = sanitize_text_field( (string) $req['name'] );
		$phone = self::phone( $req['phone'] );
		$email = sanitize_email( (string) $req['email'] );
		$pass  = (string) $req['password'];
		$c     = self::cohort_by_code( $req['code'] );
		if ( ! $c ) {
			return new WP_Error( 'zcan_code', 'That cohort code is not right. Check the code we sent you on WhatsApp.', array( 'status' => 400 ) );
		}
		if ( strlen( $name ) < 3 ) {
			return new WP_Error( 'zcan_name', 'Please enter your full name.', array( 'status' => 400 ) );
		}
		if ( strlen( $phone ) < 9 ) {
			return new WP_Error( 'zcan_phone', 'Please enter your full WhatsApp number, with the country code.', array( 'status' => 400 ) );
		}
		if ( strlen( $pass ) < 8 ) {
			return new WP_Error( 'zcan_pass', 'Choose a password of at least 8 characters.', array( 'status' => 400 ) );
		}
		if ( $email && ! is_email( $email ) ) {
			return new WP_Error( 'zcan_email', 'That email address does not look right.', array( 'status' => 400 ) );
		}
		if ( self::user_by_phone( $phone ) || username_exists( 'm' . $phone ) ) {
			return new WP_Error( 'zcan_exists', 'This number already has an account. Log in instead.', array( 'status' => 400 ) );
		}
		if ( $email && email_exists( $email ) ) {
			return new WP_Error( 'zcan_exists', 'This email already has an account. Log in instead.', array( 'status' => 400 ) );
		}
		$uid = wp_insert_user( array(
			'user_login'   => 'm' . $phone,
			'user_pass'    => $pass,
			'user_email'   => $email ? $email : 'm' . $phone . '@members.invalid',
			'display_name' => $name,
			'first_name'   => self::first_name( $name ),
			'role'         => 'canopy_mentee',
		) );
		if ( is_wp_error( $uid ) ) {
			return new WP_Error( 'zcan_fail', 'We could not create your account. Please try again.', array( 'status' => 400 ) );
		}
		update_user_meta( $uid, '_zcan_phone', $phone );
		update_user_meta( $uid, '_zcan_cohort', $c->ID );
		update_user_meta( $uid, '_zcan_joined', time() );
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true, is_ssl() );
		self::notify( 'New mentee joined: ' . $name, $name . ' (+' . $phone . ') joined ' . $c->post_title . ' with the cohort code.' );
		return array( 'ok' => true );
	}

	public static function r_login( WP_REST_Request $req ) {
		$t = self::throttle( 'login', 10 );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$id   = trim( (string) $req['id'] );
		$pass = (string) $req['password'];
		$user = null;
		if ( is_email( $id ) ) {
			$user = get_user_by( 'email', $id );
		} else {
			$user = self::user_by_phone( $id );
			if ( ! $user ) {
				$user = get_user_by( 'login', $id );
			}
		}
		if ( ! $user || ! wp_check_password( $pass, $user->user_pass, $user->ID ) || get_user_meta( $user->ID, '_zcan_off', true ) ) {
			return new WP_Error( 'zcan_login', 'That number or password is not right.', array( 'status' => 403 ) );
		}
		/* Logging in with a password proves they have one: stop offering the choose-a-password screen. */
		delete_user_meta( $user->ID, '_zcan_needpass' );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
		return array( 'ok' => true );
	}

	/* Personal link: used once, on the button press (link previews only fetch the page). */
	public static function r_welcome( WP_REST_Request $req ) {
		$t = self::throttle( 'welcome', 12 );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$w = (string) $req['w'];
		if ( false === strpos( $w, '.' ) ) {
			$tok   = preg_replace( '/[^0-9A-Za-z]/', '', $w );
			$found = 12 === strlen( $tok ) ? get_users( array( 'meta_key' => '_zcan_tok', 'meta_value' => hash( 'sha256', $tok ), 'number' => 1, 'fields' => 'ID' ) ) : array();
			$uid   = $found ? (int) $found[0] : 0;
		} else {
			$parts = explode( '.', $w, 2 );
			$uid   = (int) $parts[0];
			$tok   = preg_replace( '/[^0-9a-f]/', '', $parts[1] );
		}
		$hash  = $uid ? (string) get_user_meta( $uid, '_zcan_tok', true ) : '';
		$exp   = $uid ? (int) get_user_meta( $uid, '_zcan_tok_exp', true ) : 0;
		if ( ! $hash || ! $tok || ! hash_equals( $hash, hash( 'sha256', $tok ) ) ) {
			return new WP_Error( 'zcan_link', 'This link is no longer active. Log in with your WhatsApp number and password, or ask us for a new link.', array( 'status' => 403 ) );
		}
		if ( $exp < time() ) {
			return new WP_Error( 'zcan_link', 'This link has expired. Ask us on WhatsApp for a new one.', array( 'status' => 403 ) );
		}
		if ( get_user_meta( $uid, '_zcan_off', true ) ) {
			return new WP_Error( 'zcan_off', 'This account is no longer active.', array( 'status' => 403 ) );
		}
		/* The link keeps working until a password is chosen (or it expires), so a busy member can come back on any phone. */
		update_user_meta( $uid, '_zcan_needpass', 1 );
		update_user_meta( $uid, '_zcan_activated', get_user_meta( $uid, '_zcan_activated', true ) ? get_user_meta( $uid, '_zcan_activated', true ) : time() );
		self::touch( $uid );
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true, is_ssl() );
		return array( 'ok' => true );
	}

	public static function r_password( WP_REST_Request $req ) {
		$pass = (string) $req['password'];
		if ( strlen( $pass ) < 8 ) {
			return new WP_Error( 'zcan_pass', 'Choose a password of at least 8 characters.', array( 'status' => 400 ) );
		}
		$uid = get_current_user_id();
		wp_set_password( $pass, $uid );
		delete_user_meta( $uid, '_zcan_needpass' );
		delete_user_meta( $uid, '_zcan_tok' );
		delete_user_meta( $uid, '_zcan_tok_exp' );
		/* The new session must also sign the nonce we return, or the next request fails. */
		add_action( 'set_logged_in_cookie', function ( $cookie ) {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		} );
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true, is_ssl() );
		return array( 'ok' => true, 'nonce' => wp_create_nonce( 'wp_rest' ) );
	}

	public static function r_logout() {
		wp_logout();
		return array( 'ok' => true );
	}

	public static function work_for( $uid, $step ) {
		$q = get_posts( array(
			'post_type'   => self::WORK,
			'post_status' => 'private',
			'author'      => $uid,
			'numberposts' => 1,
			'meta_key'    => '_zcan_step',
			'meta_value'  => (int) $step,
		) );
		return $q ? $q[0] : null;
	}

	public static function work_out( $p ) {
		$photos = array();
		foreach ( (array) json_decode( (string) get_post_meta( $p->ID, '_zcan_photos', true ), true ) as $aid ) {
			if ( get_post( (int) $aid ) ) {
				$photos[] = home_url( '/' . self::BASE . '/photo/' . (int) $aid . '/' );
			}
		}
		$u = get_userdata( $p->post_author );
		return array(
			'id'       => $p->ID,
			'step'     => (int) get_post_meta( $p->ID, '_zcan_step', true ),
			'area'     => (string) get_post_meta( $p->ID, '_zcan_area', true ),
			'text'     => (string) get_post_meta( $p->ID, '_zcan_text', true ),
			'link'     => (string) get_post_meta( $p->ID, '_zcan_link', true ),
			'photos'   => $photos,
			'status'   => (string) get_post_meta( $p->ID, '_zcan_status', true ),
			'feedback' => (string) get_post_meta( $p->ID, '_zcan_feedback', true ),
			'date'     => (int) get_post_meta( $p->ID, '_zcan_sent', true ) ? (int) get_post_meta( $p->ID, '_zcan_sent', true ) : get_post_modified_time( 'U', true, $p ),
			'mentee'   => $u ? $u->display_name : '',
			'uid'      => $u ? (int) $u->ID : 0,
			'phone'    => $u ? (string) get_user_meta( $u->ID, '_zcan_phone', true ) : '',
			'cohort'   => $u ? get_the_title( (int) get_user_meta( $u->ID, '_zcan_cohort', true ) ) : '',
		);
	}

	private static function person( $uid ) {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return null;
		}
		$name  = ( (int) $uid === self::lead() && self::settings()['sender'] ) ? self::settings()['sender'] : $u->display_name;
		$first = preg_match( '/^(Dr|Prof|Mr|Mrs|Ms)\.?\s+(\S+)/i', $name, $t ) ? $t[1] . ' ' . $t[2] : self::first_name( $name );
		return array( 'id' => (int) $uid, 'name' => $name, 'first' => $first, 'phone' => (string) get_user_meta( $uid, '_zcan_phone', true ) );
	}

	public static function r_me() {
		$uid    = get_current_user_id();
		$u      = wp_get_current_user();
		$cid    = (int) get_user_meta( $uid, '_zcan_cohort', true );
		$area   = (string) get_user_meta( $uid, '_zcan_area', true );
		$mentee = self::is_mentee( $uid );
		$work   = array();
		$status = array();
		if ( $mentee ) {
			for ( $i = 1; $i <= 3; $i++ ) {
				$w            = self::work_for( $uid, $i );
				$work[ $i ]   = $w ? self::work_out( $w ) : null;
				$status[ $i ] = $w ? $work[ $i ]['status'] : '';
			}
			self::touch( $uid );
		}
		$cert   = (string) get_user_meta( $uid, '_zcan_cert', true );
		$mentor = $mentee ? self::person( self::mentor_of( $uid ) ) : null;
		if ( $mentor ) {
			unset( $mentor['id'] );
		}
		$seed = json_decode( (string) get_user_meta( $uid, '_zcan_seed', true ), true );
		$out  = array(
			'name'      => $u->display_name,
			'first'     => self::first_name( $u->display_name ),
			'reviewer'  => current_user_can( 'canopy_review' ),
			'admin'     => self::is_admin_user(),
			'manager'   => self::is_admin_user(),
			'mentee'    => $mentee,
			'needpass'  => (bool) get_user_meta( $uid, '_zcan_needpass', true ),
			'cohort'    => $cid ? array( 'name' => get_the_title( $cid ), 'start' => (string) get_post_meta( $cid, '_zcan_start', true ) ) : null,
			'compass'   => json_decode( (string) get_user_meta( $uid, '_zcan_compass', true ), true ),
			'seed'      => is_array( $seed ) ? $seed : array(),
			'pref'      => (string) get_user_meta( $uid, '_zcan_pref_area', true ),
			'area'      => $area,
			'areas'     => zcan_areas(),
			'stages'    => zcan_stages(),
			'work'      => $work,
			'status'    => $status,
			'cert'      => $cert ? home_url( '/' . self::BASE . '/certificate/' . $cert . '/' ) : '',
			'exitDone'  => (bool) get_user_meta( $uid, '_zcan_exit', true ),
			'joined'    => (int) get_user_meta( $uid, '_zcan_joined', true ),
			'mentor'    => $mentor,
			'session'   => array( 'ts' => (int) get_user_meta( $uid, '_zcan_session', true ), 'meet' => (string) get_user_meta( $uid, '_zcan_meet', true ) ),
			'attended'  => count( Zingira_Canopy_Extras::attended( $uid ) ),
		);
		if ( $out['reviewer'] ) {
			$out['pending']  = count( self::review_query( false, 'ids' ) );
			$out['capacity'] = (int) get_user_meta( $uid, '_zcan_capacity', true );
			$out['paused']   = (bool) get_user_meta( $uid, '_zcan_paused', true );
			$out['meet']     = (string) get_user_meta( $uid, '_zcan_meet_default', true );
			$out['myAreas']  = self::mentor_areas( $uid );
		}
		return $out;
	}

	/* Mentorship Profile: one screen, pre-filled from the application. */
	public static function r_compass( WP_REST_Request $req ) {
		$uid   = get_current_user_id();
		$areas = zcan_areas();
		$area  = sanitize_key( (string) $req['area'] );
		if ( ! isset( $areas[ $area ] ) ) {
			return new WP_Error( 'zcan_area', 'Choose what you would like to learn.', array( 'status' => 400 ) );
		}
		if ( get_user_meta( $uid, '_zcan_area', true ) && self::work_for( $uid, 1 ) && get_user_meta( $uid, '_zcan_area', true ) !== $area ) {
			return new WP_Error( 'zcan_area', 'Your area is fixed once you have sent work. Ask your mentor if you need to change it.', array( 'status' => 400 ) );
		}
		$c = array();
		foreach ( array( 'place', 'growth', 'help', 'roots', 'light' ) as $k ) {
			$c[ $k ] = sanitize_textarea_field( substr( (string) $req[ $k ], 0, 2000 ) );
		}
		if ( '' === $c['place'] ) {
			return new WP_Error( 'zcan_place', 'Tell us where you live.', array( 'status' => 400 ) );
		}
		$c['area'] = $area;
		$first     = ! get_user_meta( $uid, '_zcan_compass', true );
		update_user_meta( $uid, '_zcan_compass', wp_slash( wp_json_encode( $c ) ) );
		update_user_meta( $uid, '_zcan_area', $area );
		$base = array();
		foreach ( array( 'conf', 'income', 'project' ) as $k ) {
			if ( null !== $req[ 'b_' . $k ] && '' !== (string) $req[ 'b_' . $k ] ) {
				$base[ $k ] = sanitize_text_field( (string) $req[ 'b_' . $k ] );
			}
		}
		if ( $base && ! get_user_meta( $uid, '_zcan_baseline', true ) ) {
			update_user_meta( $uid, '_zcan_baseline', wp_slash( wp_json_encode( $base ) ) );
		}
		self::touch( $uid );
		if ( $first ) {
			$u = wp_get_current_user();
			self::notify( 'Profile completed: ' . $u->display_name, $u->display_name . ' chose ' . $areas[ $area ]['name'] . ' and will work in ' . $c['place'] . ".\n\nHopes to get: " . $c['growth'] . "\nMay find hard: " . $c['help'] . "\n\nSet their first session: " . home_url( '/' . self::BASE . '/#mentees' ), self::mentor_of( $uid ) );
		}
		return self::r_me();
	}

	/* End-of-programme questions, asked again after the certificate. */
	public static function r_exit( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		$x   = array();
		foreach ( array( 'conf', 'income', 'project', 'next' ) as $k ) {
			$x[ $k ] = sanitize_textarea_field( substr( (string) $req[ $k ], 0, 1000 ) );
		}
		update_user_meta( $uid, '_zcan_exit', wp_slash( wp_json_encode( $x ) ) );
		return self::r_me();
	}

	/* Keep work photos out of the public uploads folder. */
	public static function private_dir( $d ) {
		$d['subdir'] = '/canopy-private' . $d['subdir'];
		$d['path']   = $d['basedir'] . $d['subdir'];
		$d['url']    = $d['baseurl'] . $d['subdir'];
		$root        = $d['basedir'] . '/canopy-private';
		if ( ! file_exists( $root . '/.htaccess' ) ) {
			wp_mkdir_p( $root );
			file_put_contents( $root . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $root . '/index.php', "<?php // Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $d;
	}

	public static function r_work( WP_REST_Request $req ) {
		$uid  = get_current_user_id();
		$step = (int) $req['step'];
		$area = (string) get_user_meta( $uid, '_zcan_area', true );
		if ( ! self::is_mentee( $uid ) ) {
			return new WP_Error( 'zcan_role', 'Only mentees send work.', array( 'status' => 403 ) );
		}
		if ( ! $area ) {
			return new WP_Error( 'zcan_compass', 'Confirm your Mentorship Profile first.', array( 'status' => 400 ) );
		}
		if ( $step < 1 || $step > 3 ) {
			return new WP_Error( 'zcan_step', 'Unknown step.', array( 'status' => 400 ) );
		}
		if ( $step > 1 ) {
			$prev = self::work_for( $uid, $step - 1 );
			if ( ! $prev || 'approved' !== get_post_meta( $prev->ID, '_zcan_status', true ) ) {
				return new WP_Error( 'zcan_locked', 'This step opens when your mentor approves the one before it.', array( 'status' => 400 ) );
			}
		}
		$w = self::work_for( $uid, $step );
		if ( $w && 'approved' === get_post_meta( $w->ID, '_zcan_status', true ) ) {
			return new WP_Error( 'zcan_done', 'This step is already approved.', array( 'status' => 400 ) );
		}
		$text      = sanitize_textarea_field( substr( (string) $req['text'], 0, 8000 ) );
		$link      = esc_url_raw( (string) $req['link'] );
		$files     = $req->get_file_params();
		$has_files = ! empty( $files['photos'] ) && ! empty( $files['photos']['name'][0] );
		if ( strlen( $text ) < 20 && ! $link && ! $has_files && ! $w ) {
			return new WP_Error( 'zcan_empty', 'Add a few lines about your work, a link or some photos.', array( 'status' => 400 ) );
		}
		$areas = zcan_areas();
		$u     = wp_get_current_user();
		$title = $u->display_name . ' · ' . $areas[ $area ]['name'] . ' · ' . zcan_stages()[ $step ]['name'];
		if ( ! $w ) {
			$id = wp_insert_post( array( 'post_type' => self::WORK, 'post_status' => 'private', 'post_author' => $uid, 'post_title' => $title ) );
			if ( ! $id || is_wp_error( $id ) ) {
				return new WP_Error( 'zcan_fail', 'Could not save. Please try again.', array( 'status' => 500 ) );
			}
		} else {
			$id = $w->ID;
			wp_update_post( array( 'ID' => $id, 'post_title' => $title ) );
		}
		$photos = array_values( array_filter( (array) json_decode( (string) get_post_meta( $id, '_zcan_photos', true ), true ) ) );
		if ( $has_files ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			add_filter( 'upload_dir', array( __CLASS__, 'private_dir' ) );
			add_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
			$count = min( 6, count( $files['photos']['name'] ) );
			for ( $i = 0; $i < $count; $i++ ) {
				if ( count( $photos ) >= 12 ) {
					break;
				}
				if ( UPLOAD_ERR_OK !== (int) $files['photos']['error'][ $i ] || (int) $files['photos']['size'][ $i ] > 8 * MB_IN_BYTES ) {
					continue;
				}
				$ext = strtolower( pathinfo( (string) $files['photos']['name'][ $i ], PATHINFO_EXTENSION ) );
				$ext = in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'heic' ), true ) ? $ext : 'jpg';
				$_FILES['zcan_one'] = array(
					'name'     => 'w' . $id . '-' . strtolower( wp_generate_password( 12, false ) ) . '.' . $ext,
					'type'     => $files['photos']['type'][ $i ],
					'tmp_name' => $files['photos']['tmp_name'][ $i ],
					'error'    => $files['photos']['error'][ $i ],
					'size'     => $files['photos']['size'][ $i ],
				);
				$aid = media_handle_upload( 'zcan_one', $id, array(), array(
					'test_form' => false,
					'mimes'     => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic' ),
				) );
				if ( ! is_wp_error( $aid ) ) {
					$photos[] = (int) $aid;
				}
			}
			remove_filter( 'upload_dir', array( __CLASS__, 'private_dir' ) );
			remove_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
		}
		update_post_meta( $id, '_zcan_step', $step );
		update_post_meta( $id, '_zcan_area', $area );
		if ( '' !== $text ) {
			update_post_meta( $id, '_zcan_text', $text );
		}
		if ( '' !== $link ) {
			update_post_meta( $id, '_zcan_link', $link );
		}
		update_post_meta( $id, '_zcan_photos', wp_json_encode( array_values( $photos ) ) );
		update_post_meta( $id, '_zcan_status', 'submitted' );
		update_post_meta( $id, '_zcan_sent', time() );
		wp_update_post( array( 'ID' => $id ) );
		self::touch( $uid );
		self::notify( 'Work to review: ' . $title, $title . " has been sent for review.\n\n" . $text . ( $link ? "\n\nLink: " . $link : '' ) . "\n\nReview it: " . home_url( '/' . self::BASE . '/#review' ), self::mentor_of( $uid ) );
		return self::r_me();
	}

	/* Work the current reviewer may see: their own mentees, or everything for admins. */
	private static function review_query( $all, $fields = 'all', $limit = 60 ) {
		$args = array( 'post_type' => self::WORK, 'post_status' => 'private', 'numberposts' => $limit, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => $fields );
		if ( ! $all ) {
			$args['meta_key']   = '_zcan_status';
			$args['meta_value'] = 'submitted';
		}
		$me = get_current_user_id();
		if ( ! self::is_admin_user() || 'ids' === $fields ) {
			$mine = self::my_mentee_ids( $me );
			if ( ! $mine ) {
				return array();
			}
			$args['author__in'] = $mine;
		}
		return get_posts( $args );
	}

	public static function my_mentee_ids( $mentor ) {
		$ids = array();
		foreach ( get_users( array( 'role' => 'canopy_mentee', 'fields' => 'ID', 'number' => 500 ) ) as $id ) {
			if ( self::mentor_of( (int) $id ) === (int) $mentor ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	public static function r_review_list( WP_REST_Request $req ) {
		return array_map( array( __CLASS__, 'work_out' ), self::review_query( 'all' === $req['show'] ) );
	}

	public static function r_review( WP_REST_Request $req ) {
		$p = get_post( (int) $req['id'] );
		if ( ! $p || self::WORK !== $p->post_type ) {
			return new WP_Error( 'zcan_404', 'Not found.', array( 'status' => 404 ) );
		}
		if ( ! self::can_see( (int) $p->post_author ) ) {
			return new WP_Error( 'zcan_403', 'This mentee is not assigned to you.', array( 'status' => 403 ) );
		}
		$status = 'approved' === $req['status'] ? 'approved' : 'changes';
		$fb     = sanitize_textarea_field( substr( (string) $req['feedback'], 0, 4000 ) );
		if ( 'changes' === $status && strlen( $fb ) < 5 ) {
			return new WP_Error( 'zcan_fb', 'Tell the mentee what to change.', array( 'status' => 400 ) );
		}
		update_post_meta( $p->ID, '_zcan_status', $status );
		update_post_meta( $p->ID, '_zcan_feedback', $fb );
		update_post_meta( $p->ID, '_zcan_reviewer', get_current_user_id() );
		update_post_meta( $p->ID, '_zcan_reviewed', time() );
		self::maybe_certify( (int) $p->post_author );
		$u = get_userdata( $p->post_author );
		$e = self::real_email( $u );
		if ( $e ) {
			$msg = 'approved' === $status ? 'Well done! Your mentor approved your work.' : 'Your mentor has asked for a few changes.';
			self::mail( $e, 'Seedling to Canopy: ' . $msg, $msg . ( $fb ? "\n\n" . $fb : '' ) . "\n\nOpen My Canopy: " . home_url( '/' . self::BASE . '/' ) );
		}
		$out       = self::work_out( get_post( $p->ID ) );
		$first     = $u ? self::first_name( $u->display_name ) : '';
		$out['wa'] = $u ? self::wa_url( get_user_meta( $u->ID, '_zcan_phone', true ), 'approved' === $status ? "Hello {$first}, well done! I have approved your work. The next step is now open in My Canopy: " . home_url( '/' . self::BASE . '/' ) : "Hello {$first}, I have reviewed your work and left some feedback in My Canopy: " . home_url( '/' . self::BASE . '/' ) ) : '';
		return $out;
	}

	private static function maybe_certify( $uid ) {
		for ( $i = 1; $i <= 3; $i++ ) {
			$w = self::work_for( $uid, $i );
			if ( ! $w || 'approved' !== get_post_meta( $w->ID, '_zcan_status', true ) ) {
				return;
			}
		}
		if ( ! get_user_meta( $uid, '_zcan_cert', true ) ) {
			update_user_meta( $uid, '_zcan_cert', strtolower( wp_generate_password( 16, false ) ) );
			update_user_meta( $uid, '_zcan_cert_at', time() );
			$u = get_userdata( $uid );
			self::notify( 'Certificate issued: ' . ( $u ? $u->display_name : '' ), ( $u ? $u->display_name : 'A mentee' ) . ' has completed Seedling to Canopy. Certificate: ' . home_url( '/' . self::BASE . '/certificate/' . get_user_meta( $uid, '_zcan_cert', true ) . '/' ) );
		}
	}

	/* A mentor's own mentees, with only what a mentor needs. */
	public static function mentee_card( $uid ) {
		$u      = get_userdata( $uid );
		$areas  = zcan_areas();
		$a      = (string) get_user_meta( $uid, '_zcan_area', true );
		$c      = json_decode( (string) get_user_meta( $uid, '_zcan_compass', true ), true );
		$minor  = (bool) get_user_meta( $uid, '_zcan_minor', true );
		$steps  = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$w         = self::work_for( $uid, $i );
			$steps[ $i ] = $w ? (string) get_post_meta( $w->ID, '_zcan_status', true ) : '';
		}
		$last = self::last_activity( $uid );
		$full = self::is_admin_user();
		return array(
			'id'       => (int) $uid,
			'name'     => ( $minor && ! $full ) ? self::first_name( $u->display_name ) : $u->display_name,
			'first'    => self::first_name( $u->display_name ),
			'phone'    => (string) get_user_meta( $uid, '_zcan_phone', true ),
			'area'     => $a,
			'areaName' => isset( $areas[ $a ] ) ? $areas[ $a ]['name'] : '',
			'place'    => ( $minor && ! $full ) ? '' : ( is_array( $c ) && ! empty( $c['place'] ) ? $c['place'] : (string) get_user_meta( $uid, '_zcan_town', true ) ),
			'growth'   => is_array( $c ) ? (string) $c['growth'] : '',
			'help'     => is_array( $c ) ? (string) $c['help'] : '',
			'minor'    => $minor,
			'steps'    => $steps,
			'profile'  => (bool) $a,
			'active'   => (bool) get_user_meta( $uid, '_zcan_activated', true ) || ! get_user_meta( $uid, '_zcan_needpass', true ),
			'session'  => (int) get_user_meta( $uid, '_zcan_session', true ),
			'meet'     => (string) get_user_meta( $uid, '_zcan_meet', true ),
			'last'     => $last,
			'cert'     => (bool) get_user_meta( $uid, '_zcan_cert', true ),
			'events'   => count( Zingira_Canopy_Extras::attended( $uid ) ),
		);
	}

	public static function r_mentees() {
		$ids = self::my_mentee_ids( get_current_user_id() );
		return array_map( array( __CLASS__, 'mentee_card' ), $ids );
	}

	public static function r_session( WP_REST_Request $req ) {
		$uid = (int) $req['uid'];
		if ( ! self::is_mentee( $uid ) || ! self::can_see( $uid ) ) {
			return new WP_Error( 'zcan_403', 'This mentee is not assigned to you.', array( 'status' => 403 ) );
		}
		$ts   = (int) $req['ts'];
		$meet = esc_url_raw( (string) $req['meet'] );
		if ( $ts && $ts < time() - DAY_IN_SECONDS ) {
			return new WP_Error( 'zcan_ts', 'Choose a date in the future.', array( 'status' => 400 ) );
		}
		update_user_meta( $uid, '_zcan_session', $ts );
		update_user_meta( $uid, '_zcan_meet', $meet );
		if ( $meet ) {
			update_user_meta( get_current_user_id(), '_zcan_meet_default', $meet );
		}
		$u     = get_userdata( $uid );
		$first = self::first_name( $u->display_name );
		$tz    = wp_timezone_string();
		$when  = $ts ? wp_date( 'l j F, H:i', $ts ) . ' (' . ( false !== strpos( $tz, '/' ) ? str_replace( '_', ' ', substr( $tz, strrpos( $tz, '/' ) + 1 ) ) . ' time' : 'UTC' . $tz ) . ')' : '';
		$text  = $ts ? "Hello {$first}, your next mentorship session is on {$when}." . ( $meet ? "\nJoin here: " . $meet : '' ) . "\n\nYou can also see it in My Canopy: " . home_url( '/' . self::BASE . '/' ) : '';
		$e     = self::real_email( $u );
		if ( $e && $ts ) {
			self::mail( $e, 'Seedling to Canopy: your next session', $text );
		}
		$card       = self::mentee_card( $uid );
		$card['wa'] = $ts ? self::wa_url( $card['phone'], $text ) : '';
		return $card;
	}

	/* New personal link: also the way to reset a forgotten password. */
	public static function r_resend( WP_REST_Request $req ) {
		$uid = (int) $req['uid'];
		if ( ! self::is_mentee( $uid ) || ! self::can_see( $uid ) ) {
			return new WP_Error( 'zcan_403', 'This mentee is not assigned to you.', array( 'status' => 403 ) );
		}
		return array( 'wa' => self::send_welcome( $uid ) );
	}

	public static function r_mentor_settings( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		if ( null !== $req['capacity'] ) {
			update_user_meta( $uid, '_zcan_capacity', max( 0, min( 20, (int) $req['capacity'] ) ) );
		}
		if ( null !== $req['meet'] ) {
			update_user_meta( $uid, '_zcan_meet_default', esc_url_raw( (string) $req['meet'] ) );
		}
		if ( null !== $req['areas'] ) {
			update_user_meta( $uid, '_zcan_areas', self::area_keys( (array) $req['areas'] ) );
		}
		if ( null !== $req['paused'] ) {
			if ( $req['paused'] ) {
				update_user_meta( $uid, '_zcan_paused', 1 );
			} else {
				delete_user_meta( $uid, '_zcan_paused' );
			}
		}
		return self::r_me();
	}

	/* ------------------------------------------------------------------
	 * Programme management in My Canopy (no wp-admin needed)
	 * ---------------------------------------------------------------- */

	public static function r_manage() {
		return Zingira_Canopy_Admin::overview();
	}

	public static function r_manage_do( WP_REST_Request $req ) {
		$r = Zingira_Canopy_Admin::run( sanitize_key( (string) $req['op'] ), (int) $req['id'], function ( $k ) use ( $req ) {
			$v = $req[ $k ];
			return null === $v ? '' : sanitize_text_field( (string) $v );
		} );
		if ( is_wp_error( $r ) ) {
			return new WP_Error( 'zcan', $r->get_error_message(), array( 'status' => 400 ) );
		}
		return $r;
	}

	public static function r_manage_report() {
		return Zingira_Canopy_Admin::report();
	}

	public static function r_manage_settings() {
		return Zingira_Canopy_Admin::settings_data();
	}
}

Zingira_Canopy::init( __FILE__ );
