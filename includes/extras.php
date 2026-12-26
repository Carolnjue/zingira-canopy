<?php
/**
 * Partners and supporters, and programme events (with attendance), for
 * Seedling to Canopy. Managed from My Canopy; shown on the public site
 * through the [canopy_partners] and [canopy_events] shortcodes or blocks.
 *
 * @package Zingira_Canopy
 */

defined( 'ABSPATH' ) || exit;

final class Zingira_Canopy_Extras {

	const PARTNER = 'canopy_partner';
	const EVENT   = 'canopy_event';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 11 );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_shortcode( 'canopy_partners', array( __CLASS__, 'sc_partners' ) );
		add_shortcode( 'canopy_events', array( __CLASS__, 'sc_events' ) );
		add_action( 'delete_user', array( __CLASS__, 'forget_user' ) );
	}

	/* ------------------------------------------------------------------
	 * Lists used by both screens
	 * ---------------------------------------------------------------- */

	public static function partner_types() {
		return array(
			'funder'       => 'Funder',
			'implementing' => 'Implementing partner',
			'company'      => 'Supporting company',
			'university'   => 'University or research partner',
			'media'        => 'Media and communications partner',
			'community'    => 'Community partner',
		);
	}

	public static function formats() {
		return array(
			'online'    => 'Online',
			'in_person' => 'In person',
			'hybrid'    => 'In person and online',
		);
	}

	public static function kinds() {
		return array(
			'webinar'  => 'Webinar',
			'field'    => 'Field day',
			'clinic'   => 'Grants clinic',
			'demo'     => 'Demo day',
			'meetup'   => 'Cohort meet-up',
			'external' => 'External event',
			'other'    => 'Event',
		);
	}

	public static function zones() {
		return array(
			'Africa/Nairobi'      => 'Nairobi, Kampala, Dar es Salaam (EAT)',
			'Africa/Maputo'       => 'Maputo, Lusaka, Harare (CAT)',
			'Africa/Johannesburg' => 'Johannesburg (SAST)',
			'Africa/Lagos'        => 'Lagos, Douala, Kinshasa (WAT)',
			'Africa/Accra'        => 'Accra, Dakar (GMT)',
			'Africa/Addis_Ababa'  => 'Addis Ababa (EAT)',
			'Europe/London'       => 'London',
			'Europe/Berlin'       => 'Berlin, Bonn, Paris',
			'America/New_York'    => 'New York, Washington DC',
			'America/Los_Angeles' => 'Seattle, Los Angeles',
			'UTC'                 => 'UTC',
		);
	}

	public static function audiences() {
		return array( 'mentees' => 'Mentees', 'mentors' => 'Mentors', 'public' => 'The public' );
	}

	/* ------------------------------------------------------------------
	 * Setup
	 * ---------------------------------------------------------------- */

	public static function register() {
		$common = array(
			'public'          => false,
			'show_ui'         => false, /* Managed in My Canopy. */
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
		);
		register_post_type( self::PARTNER, array_merge( $common, array(
			'labels' => array( 'name' => 'Partners and supporters', 'singular_name' => 'Partner', 'all_items' => 'Partners', 'add_new_item' => 'Add a partner', 'edit_item' => 'Edit partner' ),
		) ) );
		register_post_type( self::EVENT, array_merge( $common, array(
			'labels' => array( 'name' => 'Events', 'singular_name' => 'Event', 'all_items' => 'Events', 'add_new_item' => 'Add an event', 'edit_item' => 'Edit event' ),
		) ) );
		if ( function_exists( 'register_block_type' ) ) {
			wp_register_script( 'zcan-blocks', plugins_url( 'assets/blocks.js', Zingira_Canopy::$file ), array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-components' ), Zingira_Canopy::VERSION, true );
			register_block_type( 'zingira-canopy/partners', array(
				'editor_script'   => 'zcan-blocks',
				'render_callback' => array( __CLASS__, 'sc_partners' ),
				'attributes'      => array( 'title' => array( 'type' => 'string', 'default' => 'Partners and supporters' ) ),
			) );
			register_block_type( 'zingira-canopy/events', array(
				'editor_script'   => 'zcan-blocks',
				'render_callback' => array( __CLASS__, 'sc_events' ),
				'attributes'      => array(
					'title' => array( 'type' => 'string', 'default' => 'Upcoming events' ),
					'limit' => array( 'type' => 'number', 'default' => 4 ),
				),
			) );
		}
		self::seed();
	}

	/*
	 * 1.6.0: two hidden drafts so the list is not blank. They are never shown
	 * publicly until a manager checks the details and switches them on.
	 */
	private static function seed() {
		if ( get_option( 'zcan_partners_seeded' ) ) {
			return;
		}
		update_option( 'zcan_partners_seeded', Zingira_Canopy::VERSION, false );
		if ( get_posts( array( 'post_type' => self::PARTNER, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) ) ) {
			return;
		}
		$drafts = array(
			array( 'Pentarch Communications', 'media', 'https://pentarchcommunications.com', 'Official communications partner of Zingira Pesa.' ),
			array( 'Atacama Consulting', 'implementing', 'https://atacama.co.ug', 'Partner firm on natural capital accounting in Eastern and Southern Africa.' ),
		);
		foreach ( $drafts as $i => $d ) {
			$id = wp_insert_post( array( 'post_type' => self::PARTNER, 'post_status' => 'publish', 'post_title' => $d[0], 'menu_order' => $i ) );
			if ( $id && ! is_wp_error( $id ) ) {
				update_post_meta( $id, '_zcan_ptype', $d[1] );
				update_post_meta( $id, '_zcan_plink', $d[2] );
				update_post_meta( $id, '_zcan_pline', $d[3] );
				update_post_meta( $id, '_zcan_pdraft', 1 );
				update_post_meta( $id, '_zcan_pnote', 'Draft added with the 1.6.0 update. Check the wording, add the logo and confirm the partner is happy to be listed before showing it.' );
			}
		}
	}

	public static function rest() {
		$user = function () {
			return is_user_logged_in();
		};
		$man = function () {
			return Zingira_Canopy::is_admin_user();
		};
		$routes = array(
			array( '/events', 'GET', 'r_events', $user ),
			array( '/events/(?P<id>\d+)/rsvp', 'POST', 'r_rsvp', $user ),
			array( '/partners', 'GET', 'r_partners', $user ),
			array( '/manage/events', 'GET', 'r_manage_events', $man ),
			array( '/manage/event', 'POST', 'r_save_event', $man ),
			array( '/manage/event/(?P<id>\d+)/roster', 'GET', 'r_roster', $man ),
			array( '/manage/event/(?P<id>\d+)/attendance', 'POST', 'r_attendance', $man ),
			array( '/manage/partners', 'GET', 'r_manage_partners', $man ),
			array( '/manage/partner', 'POST', 'r_save_partner', $man ),
		);
		foreach ( $routes as $r ) {
			register_rest_route( Zingira_Canopy::NS, $r[0], array( 'methods' => $r[1], 'callback' => array( __CLASS__, $r[2] ), 'permission_callback' => $r[3] ) );
		}
	}

	private static function err( $m ) {
		return new WP_Error( 'zcan', $m, array( 'status' => 400 ) );
	}

	private static function ids( $v ) {
		$v = is_array( $v ) ? $v : json_decode( (string) $v, true );
		return is_array( $v ) ? array_values( array_unique( array_filter( array_map( 'intval', $v ) ) ) ) : array();
	}

	public static function forget_user( $uid ) {
		foreach ( get_posts( array( 'post_type' => self::EVENT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $eid ) {
			foreach ( array( '_zcan_rsvp', '_zcan_att' ) as $k ) {
				$list = self::ids( get_post_meta( $eid, $k, true ) );
				if ( in_array( (int) $uid, $list, true ) ) {
					update_post_meta( $eid, $k, wp_json_encode( array_values( array_diff( $list, array( (int) $uid ) ) ) ) );
				}
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Partners
	 * ---------------------------------------------------------------- */

	public static function partner_out( $p, $full = false ) {
		$types = self::partner_types();
		$type  = (string) get_post_meta( $p->ID, '_zcan_ptype', true );
		$lid   = (int) get_post_meta( $p->ID, '_zcan_plogo_id', true );
		$logo  = $lid ? wp_get_attachment_image_url( $lid, 'medium' ) : '';
		$logo  = $logo ? $logo : (string) get_post_meta( $p->ID, '_zcan_plogo', true );
		$out   = array(
			'id'       => $p->ID,
			'name'     => $p->post_title,
			'type'     => $type,
			'typeName' => isset( $types[ $type ] ) ? $types[ $type ] : '',
			'link'     => (string) get_post_meta( $p->ID, '_zcan_plink', true ),
			'line'     => (string) get_post_meta( $p->ID, '_zcan_pline', true ),
			'logo'     => $logo,
		);
		if ( $full ) {
			$out['show']  = (bool) get_post_meta( $p->ID, '_zcan_pshow', true );
			$out['draft'] = (bool) get_post_meta( $p->ID, '_zcan_pdraft', true );
			$out['note']  = (string) get_post_meta( $p->ID, '_zcan_pnote', true );
			$out['order'] = (int) $p->menu_order;
		}
		return $out;
	}

	public static function partners( $public_only = true ) {
		$args = array( 'post_type' => self::PARTNER, 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
		if ( $public_only ) {
			$args['meta_query'] = array( array( 'key' => '_zcan_pshow', 'value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$out = array();
		foreach ( get_posts( $args ) as $p ) {
			if ( $public_only && get_post_meta( $p->ID, '_zcan_pdraft', true ) ) {
				continue;
			}
			$out[] = self::partner_out( $p, ! $public_only );
		}
		return $out;
	}

	public static function r_partners() {
		return self::partners( true );
	}

	public static function r_manage_partners() {
		return array( 'list' => self::partners( false ), 'types' => self::partner_types() );
	}

	public static function r_save_partner( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( $id && self::PARTNER !== get_post_type( $id ) ) {
			return self::err( 'That partner no longer exists.' );
		}
		if ( $req['delete'] ) {
			$lid = (int) get_post_meta( $id, '_zcan_plogo_id', true );
			if ( $lid ) {
				wp_delete_attachment( $lid, true );
			}
			wp_delete_post( $id, true );
			return array( 'ok' => true, 'message' => 'Partner removed.' );
		}
		if ( null !== $req['show'] && null === $req['name'] ) {
			/* Quick visibility switch from the list. */
			if ( $req['show'] && get_post_meta( $id, '_zcan_pdraft', true ) ) {
				return self::err( 'This is still a draft. Open it, check the details and save it as confirmed first.' );
			}
			update_post_meta( $id, '_zcan_pshow', $req['show'] ? 1 : 0 );
			return array( 'ok' => true, 'partner' => self::partner_out( get_post( $id ), true ), 'message' => $req['show'] ? 'Now shown on the website.' : 'Hidden from the website.' );
		}
		$name  = sanitize_text_field( (string) $req['name'] );
		$types = self::partner_types();
		$type  = sanitize_key( (string) $req['type'] );
		$link  = esc_url_raw( trim( (string) $req['link'] ) );
		$line  = sanitize_text_field( mb_substr( (string) $req['line'], 0, 140 ) );
		if ( strlen( $name ) < 2 ) {
			return self::err( 'Enter the organisation’s name.' );
		}
		if ( ! isset( $types[ $type ] ) ) {
			return self::err( 'Choose what kind of partner this is.' );
		}
		if ( $link && ! wp_http_validate_url( $link ) ) {
			return self::err( 'The website address does not look right.' );
		}
		$confirmed = (bool) $req['confirmed'];
		$show      = (bool) $req['show'];
		if ( $show && ! $confirmed ) {
			return self::err( 'Tick “We work with this organisation” before showing it on the website.' );
		}
		$data = array( 'post_type' => self::PARTNER, 'post_status' => 'publish', 'post_title' => $name, 'menu_order' => (int) $req['order'] );
		if ( $id ) {
			$data['ID'] = $id;
			wp_update_post( $data );
		} else {
			$id = wp_insert_post( $data );
			if ( ! $id || is_wp_error( $id ) ) {
				return self::err( 'The partner could not be saved.' );
			}
		}
		update_post_meta( $id, '_zcan_ptype', $type );
		update_post_meta( $id, '_zcan_plink', $link );
		update_post_meta( $id, '_zcan_pline', $line );
		update_post_meta( $id, '_zcan_pnote', sanitize_textarea_field( mb_substr( (string) $req['note'], 0, 1000 ) ) );
		update_post_meta( $id, '_zcan_pshow', $show ? 1 : 0 );
		if ( $confirmed ) {
			delete_post_meta( $id, '_zcan_pdraft' );
		} else {
			update_post_meta( $id, '_zcan_pdraft', 1 );
		}
		if ( null !== $req['logo_url'] ) {
			update_post_meta( $id, '_zcan_plogo', esc_url_raw( trim( (string) $req['logo_url'] ) ) );
		}
		if ( $req['logo_remove'] ) {
			$old = (int) get_post_meta( $id, '_zcan_plogo_id', true );
			if ( $old ) {
				wp_delete_attachment( $old, true );
			}
			delete_post_meta( $id, '_zcan_plogo_id' );
			delete_post_meta( $id, '_zcan_plogo' );
		}
		$files = $req->get_file_params();
		if ( ! empty( $files['logo']['name'] ) ) {
			if ( (int) $files['logo']['size'] > 2 * MB_IN_BYTES ) {
				return self::err( 'The logo is larger than 2 MB. Use a smaller PNG or JPG.' );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$aid = media_handle_upload( 'logo', $id, array( 'post_title' => $name . ' logo' ), array(
				'test_form' => false,
				'mimes'     => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ),
			) );
			if ( is_wp_error( $aid ) ) {
				return self::err( 'The logo could not be uploaded: ' . $aid->get_error_message() );
			}
			$old = (int) get_post_meta( $id, '_zcan_plogo_id', true );
			if ( $old ) {
				wp_delete_attachment( $old, true );
			}
			update_post_meta( $id, '_zcan_plogo_id', (int) $aid );
		}
		return array( 'ok' => true, 'partner' => self::partner_out( get_post( $id ), true ), 'message' => 'Partner saved.' );
	}

	/* ------------------------------------------------------------------
	 * Events
	 * ---------------------------------------------------------------- */

	private static function zone( $tz ) {
		try {
			return new DateTimeZone( $tz ? $tz : 'Africa/Nairobi' );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'Africa/Nairobi' );
		}
	}

	/* "Thu 21 Jan 2027 · 17:00–18:30 EAT" in the event's own time zone. */
	public static function when_text( $start, $end, $tz ) {
		if ( ! $start ) {
			return '';
		}
		$z    = self::zone( $tz );
		$s    = new DateTime( '@' . $start );
		$s->setTimezone( $z );
		$text = $s->format( 'D j M Y' ) . ' · ' . $s->format( 'H:i' );
		if ( $end && $end > $start ) {
			$e = new DateTime( '@' . $end );
			$e->setTimezone( $z );
			$text .= $e->format( 'Y-m-d' ) === $s->format( 'Y-m-d' ) ? '–' . $e->format( 'H:i' ) : ' to ' . $e->format( 'D j M, H:i' );
		}
		$abbr = $s->format( 'T' );
		$city = 'UTC' === $z->getName() ? '' : str_replace( '_', ' ', substr( $z->getName(), strrpos( $z->getName(), '/' ) + 1 ) );
		return $text . ' ' . ( preg_match( '/^[A-Z]{2,5}$/', $abbr ) ? $abbr : 'UTC' . $abbr ) . ( $city ? ' (' . $city . ' time)' : '' );
	}

	public static function event_out( $p, $uid = 0, $full = false ) {
		$m     = function ( $k ) use ( $p ) {
			return get_post_meta( $p->ID, '_zcan_' . $k, true );
		};
		$rsvp  = self::ids( $m( 'rsvp' ) );
		$att   = self::ids( $m( 'att' ) );
		$aud   = array_values( array_intersect( array_keys( self::audiences() ), (array) json_decode( (string) $m( 'aud' ), true ) ) );
		$cap   = (int) $m( 'cap' );
		$ext   = (int) $m( 'ext' );
		$start = (int) $m( 'start' );
		$end   = (int) $m( 'end' );
		$tz    = (string) $m( 'tz' );
		$kinds = self::kinds();
		$fmts  = self::formats();
		$going = $uid && in_array( (int) $uid, $rsvp, true );
		$out   = array(
			'id'       => $p->ID,
			'title'    => $p->post_title,
			'summary'  => (string) $m( 'summary' ),
			'kind'     => (string) $m( 'kind' ),
			'kindName' => isset( $kinds[ $m( 'kind' ) ] ) ? $kinds[ $m( 'kind' ) ] : 'Event',
			'format'   => (string) $m( 'format' ),
			'fmtName'  => isset( $fmts[ $m( 'format' ) ] ) ? $fmts[ $m( 'format' ) ] : '',
			'start'    => $start,
			'end'      => $end,
			'tz'       => $tz,
			'whenText' => self::when_text( $start, $end, $tz ),
			'place'    => (string) $m( 'place' ),
			'aud'      => $aud,
			'reg'      => (string) $m( 'reg' ),
			'regUrl'   => (string) $m( 'regurl' ),
			'cap'      => $cap,
			'count'    => count( $rsvp ) + $ext,
			'full'     => $cap && ( count( $rsvp ) + $ext ) >= $cap,
			'going'    => $going,
			'attended' => $uid && in_array( (int) $uid, $att, true ),
			'status'   => (string) $m( 'state' ) ? (string) $m( 'state' ) : 'live',
			'past'     => ( $end ? $end : $start + 2 * HOUR_IN_SECONDS ) < time(),
		);
		/* The join link is for people who have said they are coming, and for managers. */
		$out['link'] = ( $full || $going ) ? (string) $m( 'link' ) : '';
		if ( $full ) {
			$out['ext']      = $ext;
			$out['rsvpN']    = count( $rsvp );
			$out['attN']     = count( $att );
			$out['note']     = (string) $m( 'note' );
			$out['localIn']  = self::local_fields( $start, $end, $tz );
		}
		return $out;
	}

	/* Date and times as typed, in the event's own zone, for the edit form. */
	private static function local_fields( $start, $end, $tz ) {
		if ( ! $start ) {
			return array( 'date' => '', 'from' => '', 'to' => '' );
		}
		$z = self::zone( $tz );
		$s = new DateTime( '@' . $start );
		$s->setTimezone( $z );
		$e = $end ? new DateTime( '@' . $end ) : null;
		if ( $e ) {
			$e->setTimezone( $z );
		}
		return array( 'date' => $s->format( 'Y-m-d' ), 'from' => $s->format( 'H:i' ), 'to' => $e ? $e->format( 'H:i' ) : '' );
	}

	/* Events in date order. $when: upcoming, past or all. */
	public static function events( $when = 'upcoming', $states = array( 'live', 'cancelled' ), $limit = 50 ) {
		$args = array(
			'post_type'   => self::EVENT,
			'post_status' => 'publish',
			'numberposts' => $limit,
			'meta_key'    => '_zcan_start', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'     => 'meta_value_num',
			'order'       => 'past' === $when ? 'DESC' : 'ASC',
		);
		$cut = time() - 2 * HOUR_IN_SECONDS;
		if ( 'upcoming' === $when ) {
			$args['meta_query'] = array( array( 'key' => '_zcan_start', 'value' => $cut, 'compare' => '>=', 'type' => 'NUMERIC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		} elseif ( 'past' === $when ) {
			$args['meta_query'] = array( array( 'key' => '_zcan_start', 'value' => $cut, 'compare' => '<', 'type' => 'NUMERIC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return array_values( array_filter( get_posts( $args ), function ( $p ) use ( $states ) {
			$s = (string) get_post_meta( $p->ID, '_zcan_state', true );
			return in_array( $s ? $s : 'live', $states, true );
		} ) );
	}

	private static function audience_of( $uid ) {
		$a = array( 'public' );
		if ( Zingira_Canopy::is_mentee( $uid ) ) {
			$a[] = 'mentees';
		}
		if ( Zingira_Canopy::is_mentor( $uid ) || user_can( $uid, 'canopy_review' ) ) {
			$a[] = 'mentors';
		}
		return $a;
	}

	private static function for_me( $p, $uid ) {
		if ( Zingira_Canopy::is_admin_user( $uid ) ) {
			return true;
		}
		$aud = (array) json_decode( (string) get_post_meta( $p->ID, '_zcan_aud', true ), true );
		return (bool) array_intersect( $aud, self::audience_of( $uid ) );
	}

	public static function r_events() {
		$uid = get_current_user_id();
		$up  = array();
		foreach ( self::events( 'upcoming' ) as $p ) {
			if ( self::for_me( $p, $uid ) ) {
				$up[] = self::event_out( $p, $uid );
			}
		}
		$past = array();
		foreach ( self::events( 'past', array( 'live' ), 12 ) as $p ) {
			if ( self::for_me( $p, $uid ) ) {
				$past[] = self::event_out( $p, $uid );
			}
		}
		return array( 'upcoming' => $up, 'past' => $past, 'attended' => count( self::attended( $uid ) ) );
	}

	public static function r_rsvp( WP_REST_Request $req ) {
		$p   = get_post( (int) $req['id'] );
		$uid = get_current_user_id();
		if ( ! $p || self::EVENT !== $p->post_type || ! self::for_me( $p, $uid ) ) {
			return new WP_Error( 'zcan', 'This event is not open to you.', array( 'status' => 403 ) );
		}
		$e = self::event_out( $p, $uid );
		if ( 'live' !== $e['status'] || $e['past'] ) {
			return self::err( 'Registration for this event has closed.' );
		}
		$list = self::ids( get_post_meta( $p->ID, '_zcan_rsvp', true ) );
		if ( $req['going'] ) {
			if ( ! in_array( $uid, $list, true ) ) {
				if ( $e['full'] ) {
					return self::err( 'This event is full. Message us on WhatsApp to join the waiting list.' );
				}
				$list[] = $uid;
			}
		} else {
			$list = array_values( array_diff( $list, array( $uid ) ) );
		}
		update_post_meta( $p->ID, '_zcan_rsvp', wp_json_encode( $list ) );
		Zingira_Canopy::touch( $uid );
		return self::event_out( get_post( $p->ID ), $uid );
	}

	public static function r_manage_events() {
		$uid = get_current_user_id();
		$map = function ( $list ) use ( $uid ) {
			return array_map( function ( $p ) use ( $uid ) {
				return Zingira_Canopy_Extras::event_out( $p, $uid, true );
			}, $list );
		};
		return array(
			'upcoming'  => $map( self::events( 'upcoming', array( 'live', 'cancelled' ) ) ),
			'past'      => $map( self::events( 'past', array( 'live', 'cancelled' ), 40 ) ),
			'drafts'    => $map( self::events( 'all', array( 'draft' ) ) ),
			'zones'     => self::zones(),
			'formats'   => self::formats(),
			'kinds'     => self::kinds(),
			'audiences' => self::audiences(),
			'tz'        => wp_timezone_string() && false !== strpos( wp_timezone_string(), '/' ) ? wp_timezone_string() : 'Africa/Nairobi',
		);
	}

	public static function r_save_event( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( $id && self::EVENT !== get_post_type( $id ) ) {
			return self::err( 'That event no longer exists.' );
		}
		if ( $req['delete'] ) {
			foreach ( self::ids( get_post_meta( $id, '_zcan_att', true ) ) as $u ) {
				self::set_attended( $u, $id, false );
			}
			wp_delete_post( $id, true );
			return array( 'ok' => true, 'message' => 'Event deleted.' );
		}
		$title = sanitize_text_field( (string) $req['title'] );
		$tz    = (string) $req['tz'];
		$zones = self::zones();
		$fmts  = self::formats();
		$kinds = self::kinds();
		$fmt   = sanitize_key( (string) $req['format'] );
		$kind  = sanitize_key( (string) $req['kind'] );
		$date  = (string) $req['date'];
		$from  = (string) $req['from'];
		$to    = (string) $req['to'];
		$aud   = array_values( array_intersect( array_keys( self::audiences() ), array_map( 'sanitize_key', (array) $req['aud'] ) ) );
		$reg   = in_array( (string) $req['reg'], array( 'app', 'whatsapp', 'form' ), true ) ? (string) $req['reg'] : 'app';
		$state = in_array( (string) $req['state'], array( 'live', 'draft', 'cancelled' ), true ) ? (string) $req['state'] : 'live';
		$link  = esc_url_raw( trim( (string) $req['link'] ) );
		$rurl  = esc_url_raw( trim( (string) $req['regurl'] ) );
		if ( strlen( $title ) < 3 ) {
			return self::err( 'Give the event a title.' );
		}
		if ( ! isset( $zones[ $tz ] ) ) {
			return self::err( 'Choose the time zone the event runs in.' );
		}
		if ( ! isset( $fmts[ $fmt ] ) ) {
			return self::err( 'Choose online, in person, or both.' );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{2}:\d{2}$/', $from ) || ( $to && ! preg_match( '/^\d{2}:\d{2}$/', $to ) ) ) {
			return self::err( 'Enter the date and start time.' );
		}
		if ( ! $aud ) {
			return self::err( 'Choose who the event is for.' );
		}
		if ( 'online' !== $fmt && strlen( trim( (string) $req['place'] ) ) < 3 ) {
			return self::err( 'Enter where the event takes place.' );
		}
		if ( 'form' === $reg && ! $rurl ) {
			return self::err( 'Add the link to the registration form.' );
		}
		$z     = self::zone( $tz );
		$s     = DateTime::createFromFormat( 'Y-m-d H:i', $date . ' ' . $from, $z );
		$e     = $to ? DateTime::createFromFormat( 'Y-m-d H:i', $date . ' ' . $to, $z ) : null;
		$start = $s ? $s->getTimestamp() : 0;
		$end   = $e ? $e->getTimestamp() : 0;
		if ( $end && $end <= $start ) {
			$end += DAY_IN_SECONDS; /* Runs past midnight. */
		}
		if ( ! $start ) {
			return self::err( 'Enter a valid date and time.' );
		}
		$data = array( 'post_type' => self::EVENT, 'post_status' => 'publish', 'post_title' => $title );
		if ( $id ) {
			$data['ID'] = $id;
			wp_update_post( $data );
		} else {
			$id = wp_insert_post( $data );
			if ( ! $id || is_wp_error( $id ) ) {
				return self::err( 'The event could not be saved.' );
			}
		}
		$meta = array(
			'summary' => sanitize_textarea_field( mb_substr( (string) $req['summary'], 0, 600 ) ),
			'kind'    => isset( $kinds[ $kind ] ) ? $kind : 'other',
			'format'  => $fmt,
			'start'   => $start,
			'end'     => $end,
			'tz'      => $tz,
			'place'   => 'online' === $fmt ? '' : sanitize_text_field( (string) $req['place'] ),
			'link'    => 'in_person' === $fmt ? '' : $link,
			'aud'     => wp_json_encode( $aud ),
			'reg'     => $reg,
			'regurl'  => 'form' === $reg ? $rurl : '',
			'cap'     => max( 0, min( 100000, (int) $req['cap'] ) ),
			'ext'     => max( 0, min( 100000, (int) $req['ext'] ) ),
			'state'   => $state,
			'note'    => sanitize_textarea_field( mb_substr( (string) $req['note'], 0, 1000 ) ),
		);
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_zcan_' . $k, $v );
		}
		return array( 'ok' => true, 'event' => self::event_out( get_post( $id ), get_current_user_id(), true ), 'message' => 'live' === $state ? 'Event saved and published.' : ( 'draft' === $state ? 'Saved as a draft. Only managers can see it.' : 'Saved as cancelled.' ) );
	}

	/* Who could attend: mentees and mentors the event is for, with those who said yes first. */
	public static function r_roster( WP_REST_Request $req ) {
		$p = get_post( (int) $req['id'] );
		if ( ! $p || self::EVENT !== $p->post_type ) {
			return self::err( 'That event no longer exists.' );
		}
		$aud  = (array) json_decode( (string) get_post_meta( $p->ID, '_zcan_aud', true ), true );
		$rsvp = self::ids( get_post_meta( $p->ID, '_zcan_rsvp', true ) );
		$att  = self::ids( get_post_meta( $p->ID, '_zcan_att', true ) );
		$ids  = array_merge( $rsvp, $att );
		if ( in_array( 'mentees', $aud, true ) || in_array( 'public', $aud, true ) ) {
			$ids = array_merge( $ids, array_map( 'intval', get_users( array( 'role' => 'canopy_mentee', 'fields' => 'ID', 'number' => 500 ) ) ) );
		}
		if ( in_array( 'mentors', $aud, true ) ) {
			$ids = array_merge( $ids, Zingira_Canopy_Admin::mentors() );
		}
		$out = array();
		foreach ( array_unique( $ids ) as $u ) {
			$user = get_userdata( $u );
			if ( ! $user || get_user_meta( $u, '_zcan_off', true ) ) {
				continue;
			}
			$out[] = array(
				'id'      => (int) $u,
				'name'    => $user->display_name,
				'role'    => Zingira_Canopy::is_mentee( $u ) ? 'Mentee' : 'Mentor',
				'going'   => in_array( (int) $u, $rsvp, true ),
				'present' => in_array( (int) $u, $att, true ),
			);
		}
		usort( $out, function ( $a, $b ) {
			return ( $b['going'] - $a['going'] ) ?: ( strcmp( $a['role'], $b['role'] ) ?: strcasecmp( $a['name'], $b['name'] ) );
		} );
		return array( 'event' => self::event_out( $p, get_current_user_id(), true ), 'people' => $out );
	}

	public static function r_attendance( WP_REST_Request $req ) {
		$p = get_post( (int) $req['id'] );
		if ( ! $p || self::EVENT !== $p->post_type ) {
			return self::err( 'That event no longer exists.' );
		}
		$new = array_values( array_filter( self::ids( $req['present'] ), 'get_userdata' ) );
		$old = self::ids( get_post_meta( $p->ID, '_zcan_att', true ) );
		foreach ( array_diff( $old, $new ) as $u ) {
			self::set_attended( $u, $p->ID, false );
		}
		foreach ( array_diff( $new, $old ) as $u ) {
			self::set_attended( $u, $p->ID, true );
		}
		update_post_meta( $p->ID, '_zcan_att', wp_json_encode( $new ) );
		if ( null !== $req['ext'] ) {
			update_post_meta( $p->ID, '_zcan_ext', max( 0, (int) $req['ext'] ) );
		}
		return array( 'ok' => true, 'message' => count( $new ) . ' marked as present.', 'event' => self::event_out( get_post( $p->ID ), get_current_user_id(), true ) );
	}

	private static function set_attended( $uid, $eid, $on ) {
		$list = self::attended( $uid );
		$list = $on ? array_values( array_unique( array_merge( $list, array( (int) $eid ) ) ) ) : array_values( array_diff( $list, array( (int) $eid ) ) );
		update_user_meta( $uid, '_zcan_attended', $list );
		if ( $on ) {
			Zingira_Canopy::touch( $uid );
		}
	}

	public static function attended( $uid ) {
		$l = get_user_meta( $uid, '_zcan_attended', true );
		return is_array( $l ) ? array_values( array_filter( array_map( 'intval', $l ), function ( $e ) {
			return Zingira_Canopy_Extras::EVENT === get_post_type( $e );
		} ) ) : array();
	}

	/* For the sponsor report. */
	public static function report_rows() {
		$rows = array();
		foreach ( self::events( 'past', array( 'live' ), 60 ) as $p ) {
			$e      = self::event_out( $p, 0, true );
			$rows[] = array( 'title' => $e['title'], 'when' => $e['start'] ? wp_date( 'j M Y', $e['start'], self::zone( $e['tz'] ) ) : '', 'kind' => $e['kindName'], 'format' => $e['fmtName'], 'registered' => $e['count'], 'attended' => $e['attN'] );
		}
		return $rows;
	}

	/* ------------------------------------------------------------------
	 * Public shortcodes and blocks
	 * ---------------------------------------------------------------- */

	private static function style() {
		wp_enqueue_style( 'zcan-public', plugins_url( 'assets/public.css', Zingira_Canopy::$file ), array(), Zingira_Canopy::VERSION );
	}

	private static function initials( $name ) {
		$w = preg_split( '/\s+/', trim( preg_replace( '/[^\p{L}\p{N}\s]/u', '', $name ) ) );
		return strtoupper( mb_substr( $w[0], 0, 1 ) . ( isset( $w[1] ) ? mb_substr( $w[1], 0, 1 ) : '' ) );
	}

	/* "Upcoming events" → "Upcoming <em>events</em>"; a "|" sets where the gold part starts. */
	private static function heading( $title ) {
		$title = trim( (string) $title );
		if ( '' === $title ) {
			return '';
		}
		if ( false !== strpos( $title, '|' ) ) {
			list( $a, $b ) = array_map( 'trim', explode( '|', $title, 2 ) );
		} else {
			$cut = strrpos( $title, ' ' );
			$a   = false === $cut ? '' : substr( $title, 0, $cut );
			$b   = false === $cut ? $title : substr( $title, $cut + 1 );
		}
		return '<h2 class="zcp-h2">' . ( '' !== $a ? esc_html( $a ) . ' ' : '' ) . '<em>' . esc_html( $b ) . '</em></h2>';
	}

	/* Section opening that matches the mentorship page: eyebrow and heading on the left, a short lead on the right. */
	private static function open( $kind, $a, $count = 0 ) {
		$h = '<section class="zcp-sec zcp-' . $kind . '" aria-label="' . esc_attr( str_replace( '|', '', $a['title'] ? $a['title'] : $a['eyebrow'] ) ) . '"><div class="zcp-wrap">';
		if ( $a['eyebrow'] || $a['title'] || $a['intro'] ) {
			$h .= '<header class="zcp-head"><div>' . ( $a['eyebrow'] ? '<span class="zcp-eyebrow"><i aria-hidden="true"><b></b><b></b><b></b><b></b></i>' . esc_html( $a['eyebrow'] ) . '</span>' : '' ) . self::heading( $a['title'] ) . '</div>'
				. ( $a['intro'] ? '<p class="zcp-lead">' . esc_html( $a['intro'] ) . '</p>' : '' ) . '</header>';
		}
		return $h;
	}

	private static function empty_state( $kind, $text ) {
		$wa   = Zingira_Canopy::settings()['whatsapp'];
		$icon = 'events' === $kind
			? '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3.5 10h17M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle cx="12" cy="15" r="1.6" fill="currentColor"/></svg>'
			: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21c-4.5-2.6-8-6-8-10.2A4.3 4.3 0 0 1 12 8a4.3 4.3 0 0 1 8 2.8C20 15 16.5 18.4 12 21z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';
		$cta  = 'events' === $kind
			? '<a class="zcp-btn ghost" href="' . esc_url( Zingira_Canopy::wa_url( $wa, "Hello, please tell me when the next Seedling to Canopy event is announced.\nName: \nTown and country: " ) ) . '" target="_blank" rel="noopener">Tell me on WhatsApp</a>'
			: '<a class="zcp-btn ghost" href="mailto:' . esc_attr( Zingira_Canopy::settings()['from'] ) . '?subject=' . rawurlencode( 'Supporting Seedling to Canopy' ) . '">Become a supporter</a>';
		return '<div class="zcp-empty"><span class="zcp-eicon">' . $icon . '</span><div><p>' . esc_html( $text ) . '</p>' . $cta . '</div></div>';
	}

	public static function sc_partners( $atts = array() ) {
		$a    = shortcode_atts( array( 'title' => 'Partners and supporters', 'eyebrow' => 'Partners', 'type' => '', 'intro' => 'The organisations that fund, host and support Seedling to Canopy.', 'empty' => '' ), (array) $atts, 'canopy_partners' );
		$list = self::partners( true );
		if ( $a['type'] ) {
			$want = array_map( 'trim', explode( ',', $a['type'] ) );
			$list = array_values( array_filter( $list, function ( $p ) use ( $want ) {
				return in_array( $p['type'], $want, true );
			} ) );
		}
		if ( ! $list && ! $a['empty'] ) {
			return '';
		}
		self::style();
		$h = self::open( 'partners', $a );
		if ( ! $list ) {
			return $h . self::empty_state( 'partners', $a['empty'] ) . '</div></section>';
		}
		$h .= '<ul class="zcp-grid">';
		foreach ( $list as $p ) {
			$mark  = $p['logo'] ? '<img src="' . esc_url( $p['logo'] ) . '" alt="' . esc_attr( $p['name'] ) . '" loading="lazy">' : '<span class="zcp-mono" aria-hidden="true">' . esc_html( self::initials( $p['name'] ) ) . '</span>';
			$inner = '<span class="zcp-mark">' . $mark . '</span><span class="zcp-name">' . esc_html( $p['name'] ) . '</span><span class="zcp-type">' . esc_html( $p['typeName'] ) . '</span>';
			$h    .= '<li' . ( $p['line'] ? ' title="' . esc_attr( $p['line'] ) . '"' : '' ) . '>' . ( $p['link'] ? '<a href="' . esc_url( $p['link'] ) . '" target="_blank" rel="noopener">' . $inner . '</a>' : '<span class="zcp-item">' . $inner . '</span>' ) . '</li>';
		}
		return $h . '</ul></div></section>';
	}

	public static function sc_events( $atts = array() ) {
		$a    = shortcode_atts( array( 'title' => 'Upcoming events', 'eyebrow' => 'Events', 'limit' => 4, 'intro' => 'Webinars, grants clinics and field days for mentees, mentors and anyone who wants to work with nature.', 'empty' => '' ), (array) $atts, 'canopy_events' );
		$list = array();
		foreach ( self::events( 'upcoming', array( 'live' ) ) as $p ) {
			$aud = (array) json_decode( (string) get_post_meta( $p->ID, '_zcan_aud', true ), true );
			if ( in_array( 'public', $aud, true ) ) {
				$list[] = self::event_out( $p );
			}
			if ( count( $list ) >= max( 1, (int) $a['limit'] ) ) {
				break;
			}
		}
		if ( ! $list && ! $a['empty'] ) {
			return '';
		}
		self::style();
		$h = self::open( 'events', $a );
		if ( ! $list ) {
			return $h . self::empty_state( 'events', $a['empty'] ) . '</div></section>';
		}
		$wa = Zingira_Canopy::settings()['whatsapp'];
		$h .= '<ol class="zcp-list' . ( 1 === count( $list ) ? ' one' : '' ) . '">';
		foreach ( $list as $e ) {
			$d = new DateTime( '@' . $e['start'] );
			$d->setTimezone( self::zone( $e['tz'] ) );
			if ( $e['full'] ) {
				$cta = '<span class="zcp-full">Fully booked</span>';
			} elseif ( 'form' === $e['reg'] && $e['regUrl'] ) {
				$cta = '<a class="zcp-btn" href="' . esc_url( $e['regUrl'] ) . '" target="_blank" rel="noopener">Register</a>';
			} else {
				$text = 'Hello, I would like to register for "' . $e['title'] . '" on ' . $d->format( 'j F Y' ) . ".\nName: \nTown and country: ";
				$cta  = '<a class="zcp-btn" href="' . esc_url( Zingira_Canopy::wa_url( $wa, $text ) ) . '" target="_blank" rel="noopener">Register on WhatsApp</a>';
			}
			$where = 'online' === $e['format'] ? 'Online' : ( 'hybrid' === $e['format'] ? $e['place'] . ' and online' : $e['place'] );
			$left  = $e['cap'] ? (int) max( 0, $e['cap'] - $e['count'] ) : 0;
			$h    .= '<li class="zcp-ev"><time class="zcp-date" datetime="' . esc_attr( gmdate( 'c', $e['start'] ) ) . '"><b>' . esc_html( $d->format( 'j' ) ) . '</b>' . esc_html( $d->format( 'M' ) ) . '</time>'
				. '<div class="zcp-body"><span class="zcp-kind">' . esc_html( $e['kindName'] ) . '</span><h3>' . esc_html( $e['title'] ) . '</h3>'
				. '<p class="zcp-meta"><span>' . esc_html( $e['whenText'] ) . '</span><span>' . esc_html( $where ) . ( $left ? ' · ' . $left . ' places left' : '' ) . '</span></p>'
				. ( $e['summary'] ? '<p class="zcp-sum">' . esc_html( $e['summary'] ) . '</p>' : '' ) . '</div>'
				. '<div class="zcp-cta">' . $cta . ( 'in_person' === $e['format'] || $e['full'] ? '' : '<small>Joining link sent when you register</small>' ) . '</div></li>';
		}
		return $h . '</ol></div></section>';
	}
}
