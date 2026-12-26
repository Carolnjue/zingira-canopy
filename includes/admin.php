<?php
/**
 * wp-admin screens for Seedling to Canopy: one place to act on applications,
 * mentees, mentors, sponsor reporting and settings.
 *
 * @package Zingira_Canopy
 */

defined( 'ABSPATH' ) || exit;

final class Zingira_Canopy_Admin {

	const CAP = 'edit_posts';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu_order' ), 999 );
		add_action( 'wp_ajax_zcan_admin', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_zcan_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_zcan_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_zcan_testmail', array( __CLASS__, 'test_mail' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . Zingira_Canopy::COHORT, array( __CLASS__, 'save_cohort' ) );
		add_action( 'save_post_' . Zingira_Canopy::WORK, array( __CLASS__, 'save_work_admin' ) );
		add_filter( 'manage_' . Zingira_Canopy::COHORT . '_posts_columns', array( __CLASS__, 'cohort_columns' ) );
		add_action( 'manage_' . Zingira_Canopy::COHORT . '_posts_custom_column', array( __CLASS__, 'cohort_column' ), 10, 2 );
	}

	public static function menu() {
		$n     = count( self::needs_action() );
		$badge = $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '';
		add_menu_page( 'Canopy', 'Canopy' . $badge, self::CAP, 'zcan', array( __CLASS__, 'page_main' ), 'dashicons-palmtree', 3 );
		add_submenu_page( 'zcan', 'Applications and mentees', 'Dashboard', self::CAP, 'zcan', array( __CLASS__, 'page_main' ) );
		add_submenu_page( 'zcan', 'Report', 'Report', self::CAP, 'zcan-report', array( __CLASS__, 'page_report' ) );
		add_submenu_page( 'zcan', 'Settings', 'Settings', 'manage_options', 'zcan-settings', array( __CLASS__, 'page_settings' ) );
	}

	/* Keep "Dashboard" first under Canopy. */
	public static function menu_order() {
		global $submenu;
		if ( empty( $submenu['zcan'] ) ) {
			return;
		}
		$order = array( 'zcan' => 0, 'zcan-report' => 1, 'edit.php?post_type=' . Zingira_Canopy::COHORT => 2, 'edit.php?post_type=' . Zingira_Canopy_Extras::EVENT => 3, 'edit.php?post_type=' . Zingira_Canopy_Extras::PARTNER => 4, 'zcan-settings' => 5 );
		usort( $submenu['zcan'], function ( $a, $b ) use ( $order ) {
			$x = isset( $order[ $a[2] ] ) ? $order[ $a[2] ] : 9;
			$y = isset( $order[ $b[2] ] ) ? $order[ $b[2] ] : 9;
			return $x - $y;
		} );
	}

	/* ------------------------------------------------------------------
	 * Data
	 * ---------------------------------------------------------------- */

	/* All applications, newest first, each linked to its account when there is one. */
	public static function applications() {
		if ( ! post_type_exists( 'ple_entry' ) ) {
			return array();
		}
		$posts = get_posts( array( 'post_type' => 'ple_entry', 'post_status' => 'any', 'numberposts' => 300, 'orderby' => 'date', 'order' => 'DESC' ) );
		$out   = array();
		$seen  = array();
		foreach ( array_reverse( $posts ) as $p ) {
			$mentor = 0 === strpos( $p->post_title, 'Mentor application' );
			if ( ! $mentor && 0 !== strpos( $p->post_title, 'Mentorship application' ) ) {
				continue;
			}
			$f     = Zingira_Canopy::entry_fields( $p->ID );
			$phone = Zingira_Canopy::phone( isset( $f['WhatsApp'] ) ? $f['WhatsApp'] : '' );
			$st    = (string) get_post_meta( $p->ID, '_zcan_app', true );
			$uid   = (int) get_post_meta( $p->ID, '_zcan_uid', true );
			if ( $uid && ! get_userdata( $uid ) ) {
				/* The account was deleted: the application is open again. */
				$uid = 0;
				delete_post_meta( $p->ID, '_zcan_uid' );
				if ( 'notnow' !== $st ) {
					$st = 'new';
					update_post_meta( $p->ID, '_zcan_app', 'new' );
				}
			}
			if ( ! $uid && $phone ) {
				$u = Zingira_Canopy::user_by_phone( $phone );
				$fits = $u && ! get_user_meta( $u->ID, '_zcan_off', true ) && ( $mentor ? Zingira_Canopy::is_mentor( $u->ID ) : Zingira_Canopy::is_mentee( $u->ID ) );
				if ( $fits ) {
					$uid = (int) $u->ID;
					update_post_meta( $p->ID, '_zcan_uid', $uid );
					if ( '' === $st || 'new' === $st || 'invited' === $st ) {
						$st = 'accepted';
						update_post_meta( $p->ID, '_zcan_app', $st );
					}
				}
			}
			if ( 'invited' === $st ) {
				$st = $uid ? 'accepted' : 'new';
			}
			$type = $mentor ? 'mentor' : 'mentee';
			$dup  = ( $phone && isset( $seen[ $type . $phone ] ) ) ? $seen[ $type . $phone ] : 0;
			if ( $phone ) {
				$seen[ $type . $phone ] = $p->ID;
			}
			$out[] = array(
				'id'     => $p->ID,
				'type'   => $type,
				'f'      => $f,
				'phone'  => $phone,
				'status' => in_array( $st, array( 'accepted', 'notnow' ), true ) ? $st : 'new',
				'uid'    => $uid,
				'dup'    => $dup,
				'date'   => get_post_time( 'U', true, $p ),
			);
		}
		return array_reverse( $out );
	}

	public static function mentors() {
		$ids  = get_users( array( 'role' => 'canopy_mentor', 'fields' => 'ID' ) );
		$lead = Zingira_Canopy::lead();
		if ( $lead && ! in_array( $lead, array_map( 'intval', $ids ), true ) ) {
			array_unshift( $ids, $lead );
		}
		return array_values( array_filter( array_map( 'intval', $ids ), function ( $id ) {
			return ! get_user_meta( $id, '_zcan_off', true );
		} ) );
	}

	public static function mentor_load( $m ) {
		return count( Zingira_Canopy::my_mentee_ids( $m ) );
	}

	/* Everything the My Canopy management screens need, in one response. */
	public static function overview() {
		$lead = Zingira_Canopy::lead();
		$me   = get_current_user_id();
		$apps = array();
		foreach ( self::applications() as $a ) {
			$f      = $a['f'];
			$g      = function ( $k ) use ( $f ) {
				return isset( $f[ $k ] ) ? (string) $f[ $k ] : '';
			};
			$apps[] = array(
				'id'       => $a['id'],
				'type'     => $a['type'],
				'name'     => $g( 'Name' ),
				'phone'    => $a['phone'],
				'place'    => trim( $g( 'Town or county' ) . ', ' . $g( 'Country' ), ', ' ),
				'area'     => $g( 'Area' ) ? $g( 'Area' ) : $g( 'Interests' ),
				'bg'       => trim( 'mentor' === $a['type'] ? $g( 'Organisation and role' ) . ( $g( 'Time available' ) ? ' · ' . $g( 'Time available' ) : '' ) : $g( 'Where they are now' ) . ( $g( 'Studied' ) ? ' · ' . $g( 'Studied' ) : '' ), ' ·' ),
				'minor'    => 'Under 18' === $g( 'Age' ),
				'guardian' => trim( $g( 'Parent or guardian' ) . ' ' . $g( 'Parent or guardian phone' ) ),
				'status'   => $a['status'],
				'uid'      => $a['uid'],
				'dup'      => (bool) $a['dup'],
				'date'     => (int) $a['date'],
				'f'        => $f,
				'akey'     => Zingira_Canopy::area_key( $g( 'Area' ) ),
			);
		}
		$mentors = array();
		foreach ( self::mentors() as $m ) {
			$u = get_userdata( $m );
			if ( ! $u ) {
				continue;
			}
			$mentors[] = array(
				'id'      => $m,
				'name'    => $u->display_name,
				'org'     => (string) get_user_meta( $m, '_zcan_org', true ),
				'phone'   => (string) get_user_meta( $m, '_zcan_phone', true ),
				'load'    => self::mentor_load( $m ),
				'cap'     => (int) get_user_meta( $m, '_zcan_capacity', true ),
				'paused'  => (bool) get_user_meta( $m, '_zcan_paused', true ),
				'active'  => ! get_user_meta( $m, '_zcan_needpass', true ) || (bool) get_user_meta( $m, '_zcan_activated', true ),
				'lead'    => $m === $lead,
				'manager' => user_can( $m, 'canopy_manage' ) || user_can( $m, 'edit_posts' ),
				'admin'   => user_can( $m, 'edit_posts' ),
				'self'    => $m === $me,
				'areas'   => Zingira_Canopy::mentor_areas( $m ),
			);
		}
		$mentees = array();
		foreach ( get_users( array( 'role' => 'canopy_mentee', 'orderby' => 'registered', 'order' => 'DESC', 'number' => 300 ) ) as $u ) {
			$c            = Zingira_Canopy::mentee_card( $u->ID );
			$c['name']    = $u->display_name;
			$c['mentor']  = Zingira_Canopy::mentor_of( $u->ID );
			$c['partner'] = (bool) get_user_meta( $u->ID, '_zcan_partner', true );
			$c['defMeet'] = (string) get_user_meta( $c['mentor'], '_zcan_meet_default', true );
			$c['areaName'] = html_entity_decode( $c['areaName'] );
			$mentees[]    = $c;
		}
		$todo = array();
		foreach ( self::needs_action() as $t ) {
			$todo[] = array( 'k' => $t[0], 't' => html_entity_decode( wp_strip_all_tags( $t[1] ) ), 'a' => $t[2] );
		}
		$names = array();
		foreach ( zcan_areas() as $k => $a ) {
			$names[ $k ] = html_entity_decode( $a['name'] );
		}
		return array( 'apps' => $apps, 'mentors' => $mentors, 'mentees' => $mentees, 'todo' => $todo, 'stages' => wp_list_pluck( zcan_stages(), 'name' ), 'areaNames' => $names );
	}

	public static function settings_data() {
		$s       = Zingira_Canopy::settings();
		$leads   = array();
		foreach ( get_users( array( 'role__in' => array( 'administrator', 'editor', 'canopy_manager' ), 'orderby' => 'display_name' ) ) as $u ) {
			if ( ! get_user_meta( $u->ID, '_zcan_off', true ) ) {
				$leads[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name );
			}
		}
		$cohorts = array();
		$newest  = Zingira_Canopy::newest_cohort();
		foreach ( get_posts( array( 'post_type' => Zingira_Canopy::COHORT, 'post_status' => 'publish', 'numberposts' => 50, 'orderby' => 'date', 'order' => 'DESC' ) ) as $c ) {
			$cohorts[] = array(
				'id'     => $c->ID,
				'title'  => $c->post_title,
				'code'   => (string) get_post_meta( $c->ID, '_zcan_code', true ),
				'start'  => (string) get_post_meta( $c->ID, '_zcan_start', true ),
				'count'  => count( get_users( array( 'meta_key' => '_zcan_cohort', 'meta_value' => $c->ID, 'fields' => 'ID' ) ) ),
				'newest' => $newest && $newest->ID === $c->ID,
			);
		}
		$log = array();
		foreach ( array_slice( (array) get_option( 'zcan_mail_log', array() ), 0, 20 ) as $l ) {
			$log[] = array( 'when' => wp_date( 'j M H:i', $l[0] ), 'ok' => (bool) $l[1], 'to' => $l[2], 'subject' => $l[3], 'err' => isset( $l[4] ) ? $l[4] : '' );
		}
		return array(
			's'       => array_intersect_key( $s, array_flip( array( 'notify', 'whatsapp', 'signer', 'role', 'sender', 'lead', 'from' ) ) ),
			'leads'   => $leads,
			'cohorts' => $cohorts,
			'log'     => $log,
			'joinUrl' => home_url( '/' . Zingira_Canopy::BASE . '/' ),
		);
	}

	public static function report() {
		list( $funnel, $by, $rows ) = self::report_data();
		return array(
			'funnel' => $funnel,
			'by'     => $by,
			'head'   => array( 'Name', 'WhatsApp', 'Email', 'Country', 'Town', 'Gender', 'Cohort', 'Area', 'Joined', 'Activated', 'Seedling', 'Sapling', 'Canopy', 'Certificate', 'Ground partner', 'Knowledge of the field (start)', 'Knowledge of the field (end)', 'Earned from nature work (start)', 'Earned from nature work (end)', 'Organised a community activity (start)', 'Organised a community activity (end)', 'Events attended' ),
			'rows'   => $rows,
			'events' => Zingira_Canopy_Extras::report_rows(),
			'mentors' => count( self::mentors() ),
		);
	}

	/* The to-do list at the top of the dashboard. */
	public static function needs_action() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$items = array();
		foreach ( self::applications() as $a ) {
			if ( 'new' === $a['status'] && ! $a['dup'] ) {
				$items[] = array( 'app', ( 'mentor' === $a['type'] ? 'Mentor application' : 'New application' ) . ': <b>' . esc_html( isset( $a['f']['Name'] ) ? $a['f']['Name'] : '' ) . '</b>', '#app-' . $a['id'] );
			}
		}
		$waiting = get_posts( array( 'post_type' => Zingira_Canopy::WORK, 'post_status' => 'private', 'numberposts' => 50, 'meta_key' => '_zcan_status', 'meta_value' => 'submitted' ) );
		foreach ( $waiting as $w ) {
			$sent = (int) get_post_meta( $w->ID, '_zcan_sent', true );
			if ( $sent && $sent < time() - 3 * DAY_IN_SECONDS ) {
				$items[] = array( 'work', 'Work waiting more than 3 days: <b>' . esc_html( $w->post_title ) . '</b>', home_url( '/' . Zingira_Canopy::BASE . '/#review' ) );
			}
		}
		foreach ( get_users( array( 'role' => 'canopy_mentee', 'number' => 300 ) ) as $u ) {
			$id   = (int) $u->ID;
			$name = esc_html( $u->display_name );
			if ( get_user_meta( $id, '_zcan_needpass', true ) && ! get_user_meta( $id, '_zcan_activated', true ) && get_user_meta( $id, '_zcan_invited', true ) && (int) get_user_meta( $id, '_zcan_tok_exp', true ) < time() ) {
				$items[] = array( 'link', 'Welcome link expired before use: <b>' . $name . '</b>', '#m-' . $id );
				continue;
			}
			if ( get_user_meta( $id, '_zcan_cert', true ) ) {
				continue;
			}
			if ( get_user_meta( $id, '_zcan_area', true ) && ! (int) get_user_meta( $id, '_zcan_session', true ) ) {
				$items[] = array( 'session', 'No session set yet: <b>' . $name . '</b>', '#m-' . $id );
			}
			$last = Zingira_Canopy::last_activity( $id );
			if ( $last && $last < time() - 14 * DAY_IN_SECONDS ) {
				$items[] = array( 'quiet', 'Inactive for more than 14 days: <b>' . $name . '</b>', '#m-' . $id );
			}
		}
		$cache = $items;
		return $items;
	}

	/* ------------------------------------------------------------------
	 * Dashboard
	 * ---------------------------------------------------------------- */

	private static function styles() {
		?>
		<style>
		.zc-wrap{max-width:1180px}
		.zc-wrap h2{margin-top:34px;font-size:19px}
		.zc-cards{display:flex;flex-wrap:wrap;gap:12px;margin:14px 0 6px}
		.zc-cards div{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:12px 18px;min-width:130px}
		.zc-cards b{display:block;font-size:26px;line-height:1.1}
		.zc-todo{background:#fff;border:1px solid #dcdcde;border-left:4px solid #dba617;border-radius:8px;padding:6px 16px;margin:14px 0}
		.zc-todo.ok{border-left-color:#00a32a}
		.zc-todo li{margin:8px 0}
		.zc-t{width:100%;border-collapse:collapse;background:#fff;border:1px solid #dcdcde;border-radius:10px;overflow:hidden}
		.zc-t th{background:#f6f7f7;text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#50575e;padding:10px 12px;border-bottom:1px solid #dcdcde}
		.zc-t td{padding:12px;border-bottom:1px solid #f0f0f1;vertical-align:top}
		.zc-t tr:last-child td{border-bottom:0}
		.zc-t tr.dim td{opacity:.55}
		.zc-t tr:target td{background:#fcf9e8}
		.zc-pill{display:inline-block;font-size:11px;font-weight:600;padding:2px 8px;border-radius:99px;background:#f0f0f1;color:#3c434a;margin:0 4px 4px 0}
		.zc-pill.mentor{background:#e7f0fb;color:#135e96}.zc-pill.mentee{background:#e9f6ec;color:#1e6b33}
		.zc-pill.warn{background:#fcf0f1;color:#a00}.zc-pill.ok{background:#e9f6ec;color:#1e6b33}.zc-pill.wait{background:#fcf9e8;color:#7a5c00}
		.zc-acts{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
		.zc-acts select,.zc-acts input{max-width:170px}
		.zc-small{color:#646970;font-size:12px}
		.zc-steps span{display:inline-block;width:22px;height:22px;border-radius:50%;text-align:center;line-height:22px;font-size:11px;font-weight:700;background:#f0f0f1;color:#646970;margin-right:3px}
		.zc-steps .approved{background:#00a32a;color:#fff}.zc-steps .submitted{background:#dba617;color:#fff}.zc-steps .changes{background:#d63638;color:#fff}
		.zc-note{display:none;margin-top:6px}
		.zc-tabs{display:flex;gap:6px;margin:12px 0}
		.zc-tabs a{padding:6px 12px;border-radius:99px;background:#fff;border:1px solid #dcdcde;text-decoration:none}
		.zc-tabs a.on{background:#1d2327;color:#fff;border-color:#1d2327}
		details.zc-more summary{cursor:pointer;color:#2271b1}
		details.zc-more dl{display:grid;grid-template-columns:200px 1fr;gap:4px 12px;margin:8px 0;max-width:760px}
		details.zc-more dt{color:#646970}
		@media(max-width:900px){.zc-t thead{display:none}.zc-t td{display:block;border:0;padding:6px 12px}.zc-t tr{display:block;border-bottom:1px solid #dcdcde;padding:8px 0}}
		</style>
		<?php
	}

	private static function g( $f, $k ) {
		return isset( $f[ $k ] ) ? (string) $f[ $k ] : '';
	}

	public static function page_main() {
		$apps    = self::applications();
		$todo    = self::needs_action();
		$mentors = self::mentors();
		$show    = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification
		$nonce   = wp_create_nonce( 'zcan_admin' );
		$mentees = get_users( array( 'role' => 'canopy_mentee', 'orderby' => 'registered', 'order' => 'DESC', 'number' => 300 ) );
		$certs   = 0;
		foreach ( $mentees as $u ) {
			$certs += get_user_meta( $u->ID, '_zcan_cert', true ) ? 1 : 0;
		}
		$newc = count( array_filter( $apps, function ( $a ) {
			return 'new' === $a['status'] && ! $a['dup'];
		} ) );
		self::styles();
		?>
		<div class="wrap zc-wrap">
			<h1>Seedling to Canopy</h1>
			<div class="zc-cards">
				<div><b><?php echo (int) $newc; ?></b>New applications</div>
				<div><b><?php echo (int) count( $mentees ); ?></b>Mentees</div>
				<div><b><?php echo (int) count( $mentors ); ?></b>Mentors</div>
				<div><b><?php echo (int) $certs; ?></b>Certificates</div>
				<div style="display:flex;flex-direction:column;justify-content:center;gap:6px"><a class="button button-primary" href="<?php echo esc_url( home_url( '/' . Zingira_Canopy::BASE . '/#review' ) ); ?>" target="_blank">Review work in My Canopy</a></div>
			</div>

			<h2 style="margin-top:20px">Needs action</h2>
			<?php if ( $todo ) : ?>
				<ul class="zc-todo"><?php foreach ( $todo as $t ) : ?><li><a href="<?php echo esc_attr( $t[2] ); ?>"<?php echo 0 === strpos( $t[2], 'http' ) ? ' target="_blank"' : ''; ?>><?php echo wp_kses( $t[1], array( 'b' => array() ) ); ?></a></li><?php endforeach; ?></ul>
			<?php else : ?>
				<div class="zc-todo ok"><p>All clear. Nothing needs your attention.</p></div>
			<?php endif; ?>

			<h2 id="applications">Applications</h2>
			<div class="zc-tabs"><?php foreach ( array( 'new' => 'New', 'all' => 'All' ) as $k => $l ) : ?><a class="<?php echo $show === $k ? 'on' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'show', $k, admin_url( 'admin.php?page=zcan' ) ) ); ?>#applications"><?php echo esc_html( $l ); ?></a><?php endforeach; ?></div>
			<?php
			$rows = array_filter( $apps, function ( $a ) use ( $show ) {
				return 'all' === $show || ( 'new' === $a['status'] && ! $a['dup'] );
			} );
			if ( ! $rows ) {
				echo '<p>' . ( 'new' === $show ? 'No new applications. <a href="' . esc_url( add_query_arg( 'show', 'all', admin_url( 'admin.php?page=zcan' ) ) ) . '#applications">See all</a>.' : 'No applications yet.' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<table class="zc-t"><thead><tr><th style="width:90px">Received</th><th>Applicant</th><th>Area</th><th>Background</th><th style="width:330px">Action</th></tr></thead><tbody>';
				foreach ( $rows as $a ) {
					self::app_row( $a, $mentors, $nonce );
				}
				echo '</tbody></table>';
			}
			?>

			<h2 id="mentees">Mentees</h2>
			<?php self::mentees_table( $mentees, $mentors, $nonce ); ?>

			<h2 id="mentors">Mentors</h2>
			<?php self::mentors_table( $mentors, $nonce ); ?>
		</div>
		<script>
		(function(){
			var N=<?php echo wp_json_encode( $nonce ); ?>,U=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			function post(d){var f=new FormData();f.append('action','zcan_admin');f.append('_n',N);for(var k in d){f.append(k,d[k])}return fetch(U,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success)throw new Error(j.data&&j.data.message?j.data.message:'Something went wrong');return j.data})}
			document.addEventListener('click',function(e){
				var b=e.target.closest('[data-op]');if(!b)return;e.preventDefault();
				var row=b.closest('tr'),d={op:b.dataset.op,id:b.dataset.id||''};
				if(b.dataset.confirm&&!confirm(b.dataset.confirm))return;
				[].forEach.call(row.querySelectorAll('[data-f]'),function(x){d[x.dataset.f]=x.type==='checkbox'?(x.checked?1:''):(x.type==='datetime-local'?(x.value?Math.round(new Date(x.value).getTime()/1000):0):x.value)});
				var w=b.dataset.wa?window.open('about:blank','_blank'):null;
				var note=row.querySelector('.zc-note');b.disabled=true;
				post(d).then(function(r){
					if(r.wa){if(w){w.location.href=r.wa}else{window.open(r.wa,'_blank')}}else if(w){w.close()}
					if(note){note.style.display='block';note.innerHTML=r.message+(r.wa?' <a href="'+r.wa+'" target="_blank">Open WhatsApp again</a>':'')}
					if(r.reload){setTimeout(function(){location.reload()},r.wa?2500:600)}else{b.disabled=false}
				}).catch(function(err){if(w)w.close();b.disabled=false;alert(err.message)});
			});
			document.addEventListener('change',function(e){var c=e.target.closest('[data-gate]');if(!c)return;var btn=c.closest('tr').querySelector('[data-op="accept"]');if(btn)btn.disabled=!c.checked});
		})();
		</script>
		<?php
	}

	private static function mentor_select( $mentors, $selected, $attr = 'data-f="mentor"' ) {
		$h = '<select ' . $attr . '>';
		foreach ( $mentors as $m ) {
			$u    = get_userdata( $m );
			$cap  = (int) get_user_meta( $m, '_zcan_capacity', true );
			$load = self::mentor_load( $m );
			$full = $m !== Zingira_Canopy::lead() && ( get_user_meta( $m, '_zcan_paused', true ) || ( $cap && $load >= $cap ) );
			$h   .= '<option value="' . (int) $m . '"' . selected( (int) $selected, $m, false ) . ( $full && (int) $selected !== $m ? ' disabled' : '' ) . '>' . esc_html( $u ? $u->display_name : '#' . $m ) . ' (' . $load . ( $cap && $m !== Zingira_Canopy::lead() ? '/' . $cap : '' ) . ( get_user_meta( $m, '_zcan_paused', true ) ? ', paused' : '' ) . ')</option>';
		}
		return $h . '</select>';
	}

	private static function app_row( $a, $mentors, $nonce ) {
		$f     = $a['f'];
		$g     = function ( $k ) use ( $f ) {
			return isset( $f[ $k ] ) ? (string) $f[ $k ] : '';
		};
		$minor = 'Under 18' === $g( 'Age' );
		$dim   = 'new' !== $a['status'] || $a['dup'];
		echo '<tr id="app-' . (int) $a['id'] . '"' . ( $dim ? ' class="dim"' : '' ) . '><td>' . esc_html( wp_date( 'j M', $a['date'] ) ) . '</td>';
		echo '<td><span class="zc-pill ' . esc_attr( $a['type'] ) . '">' . ( 'mentor' === $a['type'] ? 'Mentor' : 'Mentee' ) . '</span>' . ( $minor ? '<span class="zc-pill warn">Under 18</span>' : '' ) . ( $a['dup'] ? '<span class="zc-pill">Duplicate</span>' : '' ) . '<br><b>' . esc_html( $g( 'Name' ) ) . '</b><br><span class="zc-small">' . esc_html( trim( $g( 'Town or county' ) . ', ' . $g( 'Country' ), ', ' ) ) . ( $a['phone'] ? ' · <a href="https://wa.me/' . esc_attr( $a['phone'] ) . '" target="_blank">+' . esc_html( $a['phone'] ) . '</a>' : '' ) . '</span>';
		echo '<details class="zc-more"><summary>All answers</summary><dl>';
		foreach ( $f as $k => $v ) {
			echo '<dt>' . esc_html( $k ) . '</dt><dd>' . nl2br( esc_html( $v ) ) . '</dd>';
		}
		echo '</dl></details></td>';
		echo '<td>' . esc_html( $g( 'Area' ) ? $g( 'Area' ) : $g( 'Interests' ) ) . '</td>';
		echo '<td class="zc-small">' . esc_html( 'mentor' === $a['type'] ? $g( 'Organisation and role' ) . ( $g( 'Time available' ) ? ' · ' . $g( 'Time available' ) : '' ) : $g( 'Where they are now' ) . ( $g( 'Studied' ) ? ' · ' . $g( 'Studied' ) : '' ) ) . '</td><td>';
		if ( 'accepted' === $a['status'] ) {
			echo '<span class="zc-pill ok">Accepted</span> <a href="#' . ( 'mentor' === $a['type'] ? 'mentors' : 'm-' . (int) $a['uid'] ) . '">View</a>';
		} elseif ( 'notnow' === $a['status'] ) {
			echo '<span class="zc-pill">Not now</span> <a href="#" data-op="reopen" data-id="' . (int) $a['id'] . '">Undo</a>';
		} elseif ( $a['dup'] ) {
			echo '<span class="zc-small">Same number as a newer application.</span> <a href="#" data-op="notnow_quiet" data-id="' . (int) $a['id'] . '">Archive</a>';
		} else {
			echo '<div class="zc-acts">';
			if ( 'mentee' === $a['type'] ) {
				echo '<label class="zc-small">Mentor ' . self::mentor_select( $mentors, Zingira_Canopy::lead() ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $minor ) {
				echo '<label class="zc-small" style="display:block;width:100%"><input type="checkbox" data-f="consent" data-gate="1"> Guardian consent confirmed (' . esc_html( $g( 'Parent or guardian' ) . ' ' . $g( 'Parent or guardian phone' ) ) . ')</label>';
			}
			echo '<button class="button button-primary" data-op="accept" data-wa="1" data-id="' . (int) $a['id'] . '"' . ( $minor ? ' disabled' : '' ) . '>Accept &amp; send</button>';
			echo '<button class="button" data-op="notnow" data-wa="1" data-id="' . (int) $a['id'] . '">Not now</button>';
			echo '</div><div class="zc-note zc-small"></div>';
		}
		echo '</td></tr>';
	}

	private static function mentees_table( $mentees, $mentors, $nonce ) {
		if ( ! $mentees ) {
			echo '<p>No mentees yet. Accept an application to add one.</p>';
			return;
		}
		$areas = zcan_areas();
		echo '<table class="zc-t"><thead><tr><th>Mentee</th><th>Area</th><th>Progress</th><th>Mentor</th><th>Next session</th><th style="width:250px">Action</th></tr></thead><tbody>';
		foreach ( $mentees as $u ) {
			$c    = Zingira_Canopy::mentee_card( $u->ID );
			$last = $c['last'];
			$days = $last ? (int) floor( ( time() - $last ) / DAY_IN_SECONDS ) : 0;
			$st   = ! $c['active'] ? '<span class="zc-pill wait">Link sent, not opened</span>' : ( ! $c['profile'] ? '<span class="zc-pill wait">Profile not done</span>' : '' );
			echo '<tr id="m-' . (int) $u->ID . '"><td><b>' . esc_html( $u->display_name ) . '</b>' . ( $c['minor'] ? ' <span class="zc-pill warn">Under 18</span>' : '' ) . ( get_user_meta( $u->ID, '_zcan_partner', true ) ? ' <span class="zc-pill ok">Ground partner</span>' : '' ) . '<br><span class="zc-small"><a href="https://wa.me/' . esc_attr( $c['phone'] ) . '" target="_blank">+' . esc_html( $c['phone'] ) . '</a>' . ( $c['place'] ? ' · ' . esc_html( $c['place'] ) : '' ) . '</span><br>' . $st . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td>' . esc_html( $c['areaName'] ? html_entity_decode( $c['areaName'] ) : '–' ) . '</td>';
			echo '<td><div class="zc-steps">';
			for ( $i = 1; $i <= 3; $i++ ) {
				echo '<span class="' . esc_attr( $c['steps'][ $i ] ) . '" title="' . esc_attr( zcan_stages()[ $i ]['name'] . ': ' . ( $c['steps'][ $i ] ? $c['steps'][ $i ] : 'not started' ) ) . '">' . ( 'approved' === $c['steps'][ $i ] ? '&#10003;' : (int) $i ) . '</span>';
			}
			echo '</div><span class="zc-small"' . ( $days > 14 && ! $c['cert'] ? ' style="color:#b32d2e;font-weight:600"' : '' ) . '>' . ( $c['cert'] ? 'Certificate issued' : ( $last ? 'Active ' . ( 0 === $days ? 'today' : $days . ' day' . ( 1 === $days ? '' : 's' ) . ' ago' ) : '' ) ) . '</span></td>';
			echo '<td>' . self::mentor_select( $mentors, Zingira_Canopy::mentor_of( $u->ID ), 'data-f="mentor" onchange="this.closest(\'tr\').querySelector(\'[data-op=assign]\').click()"' ) . '<button data-op="assign" data-id="' . (int) $u->ID . '" style="display:none"></button></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			$val = $c['session'] ? wp_date( 'Y-m-d\TH:i', $c['session'] ) : '';
			echo '<td><input type="datetime-local" data-f="ts" value="' . esc_attr( $val ) . '" style="max-width:190px"><br><input type="url" data-f="meet" placeholder="Google Meet link" value="' . esc_attr( $c['meet'] ? $c['meet'] : get_user_meta( Zingira_Canopy::mentor_of( $u->ID ), '_zcan_meet_default', true ) ) . '" style="max-width:190px;margin-top:4px"><br><button class="button button-small" data-op="session" data-wa="1" data-id="' . (int) $u->ID . '" style="margin-top:4px">Save &amp; tell mentee</button></td>';
			echo '<td><div class="zc-acts">';
			echo '<button class="button button-small" data-op="resend" data-wa="1" data-id="' . (int) $u->ID . '">' . ( $c['active'] ? 'New login link' : 'Resend welcome link' ) . '</button>';
			if ( $days > 14 && ! $c['cert'] ) {
				echo '<button class="button button-small" data-op="nudge" data-wa="1" data-id="' . (int) $u->ID . '">Nudge</button>';
			}
			if ( $c['cert'] && ! get_user_meta( $u->ID, '_zcan_partner', true ) ) {
				echo '<button class="button button-small" data-op="partner" data-id="' . (int) $u->ID . '">Make ground partner</button>';
			}
			echo '<button class="button button-small button-link-delete" data-op="delete" data-id="' . (int) $u->ID . '" data-confirm="Permanently delete ' . esc_attr( $u->display_name ) . ' and all their work? This cannot be undone.">Delete</button>';
			echo '</div><div class="zc-note zc-small"></div></td></tr>';
		}
		echo '</tbody></table><p class="zc-small">Session times are entered and shown in your own time zone; mentees see them in theirs.</p>';
	}

	private static function mentors_table( $mentors, $nonce ) {
		$lead = Zingira_Canopy::lead();
		echo '<table class="zc-t"><thead><tr><th>Mentor</th><th>Mentees</th><th>Status</th><th style="width:300px">Action</th></tr></thead><tbody>';
		foreach ( $mentors as $m ) {
			$u      = get_userdata( $m );
			$cap    = (int) get_user_meta( $m, '_zcan_capacity', true );
			$paused = (bool) get_user_meta( $m, '_zcan_paused', true );
			$active = ! get_user_meta( $m, '_zcan_needpass', true ) || get_user_meta( $m, '_zcan_activated', true );
			echo '<tr><td><b>' . esc_html( $u->display_name ) . '</b>' . ( $m === $lead ? ' <span class="zc-pill ok">Lead mentor</span>' : '' ) . '<br><span class="zc-small">' . esc_html( (string) get_user_meta( $m, '_zcan_org', true ) ) . '</span></td>';
			echo '<td>' . (int) self::mentor_load( $m ) . ( $m !== $lead ? ' of <input type="number" min="0" max="20" data-f="capacity" value="' . (int) $cap . '" style="width:56px">' : ' <span class="zc-small">(all unassigned)</span>' ) . '</td>';
			echo '<td>' . ( $paused ? '<span class="zc-pill">Paused</span>' : ( $active ? '<span class="zc-pill ok">Active</span>' : '<span class="zc-pill wait">Link sent, not opened</span>' ) ) . '</td><td><div class="zc-acts">';
			if ( $m !== $lead ) {
				echo '<button class="button button-small" data-op="capacity" data-id="' . (int) $m . '">Save capacity</button>';
				echo '<button class="button button-small" data-op="pause" data-id="' . (int) $m . '">' . ( $paused ? 'Resume' : 'Pause' ) . '</button>';
				echo '<button class="button button-small" data-op="mresend" data-wa="1" data-id="' . (int) $m . '">' . ( $active ? 'New login link' : 'Resend welcome link' ) . '</button>';
				echo '<button class="button button-small button-link-delete" data-op="deactivate" data-id="' . (int) $m . '" data-confirm="Deactivate ' . esc_attr( $u->display_name ) . '? Their mentees move to the lead mentor and their review history is kept.">Deactivate</button>';
			} else {
				echo '<span class="zc-small">Change the lead mentor in Settings.</span>';
			}
			echo '</div><div class="zc-note zc-small"></div></td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ------------------------------------------------------------------
	 * Actions
	 * ---------------------------------------------------------------- */

	public static function ajax() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'zcan_admin', '_n', false ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed. Reload the page and try again.' ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$r  = self::run( $op, $id, function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		} );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success( $r );
	}

	/* One action, shared by wp-admin and My Canopy. Returns an array or WP_Error. */
	public static function run( $op, $id, $p ) {
		$s = Zingira_Canopy::settings();
		switch ( $op ) {
			case 'accept':
				if ( 'ple_entry' !== get_post_type( $id ) ) {
					break;
				}
				$f      = Zingira_Canopy::entry_fields( $id );
				$mentor = 0 === strpos( get_post_field( 'post_title', $id ), 'Mentor application' );
				if ( ! $mentor && isset( $f['Age'] ) && 'Under 18' === $f['Age'] && ! $p( 'consent' ) ) {
					return new WP_Error( 'zcan', 'Confirm guardian consent first.' );
				}
				$uid = Zingira_Canopy::create_member( $f, $mentor ? 'canopy_mentor' : 'canopy_mentee', $id );
				if ( is_wp_error( $uid ) ) {
					return new WP_Error( 'zcan', $uid->get_error_message() );
				}
				if ( ! $mentor ) {
					$m = (int) $p( 'mentor' );
					if ( $m && $m !== Zingira_Canopy::lead() ) {
						update_user_meta( $uid, '_zcan_mentor', $m );
					}
					if ( isset( $f['Age'] ) && 'Under 18' === $f['Age'] ) {
						update_user_meta( $uid, '_zcan_consent', array( get_current_user_id(), time() ) );
					}
				}
				update_post_meta( $id, '_zcan_app', 'accepted' );
				update_post_meta( $id, '_zcan_uid', $uid );
				$wa = Zingira_Canopy::send_welcome( $uid );
				return array( 'wa' => $wa, 'reload' => true, 'message' => 'Accepted. WhatsApp has opened with the welcome message: press send.' );
			case 'notnow':
			case 'notnow_quiet':
				if ( 'ple_entry' !== get_post_type( $id ) ) {
					break;
				}
				update_post_meta( $id, '_zcan_app', 'notnow' );
				$f  = Zingira_Canopy::entry_fields( $id );
				$wa = '';
				if ( 'notnow' === $op && ! empty( $f['WhatsApp'] ) ) {
					$first = Zingira_Canopy::first_name( isset( $f['Name'] ) ? $f['Name'] : '' );
					$mentor = 0 === strpos( get_post_field( 'post_title', $id ), 'Mentor application' );
					$wa    = Zingira_Canopy::wa_url( $f['WhatsApp'], $mentor
						? "Hello {$first},\n\nThank you for offering to mentor with Seedling to Canopy. We do not need additional mentors for the current cohort, but we will keep your details and contact you when a place opens.\n\nWith thanks,\n" . $s['sender'] . "\nZingira Pesa"
						: "Hello {$first},\n\nThank you for applying to Seedling to Canopy. We are not able to offer you a place in this cohort, but we will keep your application on file and let you know when the next intake opens.\n\nIn the meantime, our free tools and articles are at " . $s['main'] . "/insights/\n\nWith best wishes,\n" . $s['sender'] . "\nZingira Pesa" );
				}
				return array( 'wa' => $wa, 'reload' => true, 'message' => 'Marked as not now.' );
			case 'reopen':
				delete_post_meta( $id, '_zcan_app' );
				return array( 'reload' => true, 'message' => 'Moved back to new.' );
			case 'assign':
				if ( ! Zingira_Canopy::is_mentee( $id ) ) {
					break;
				}
				$m = (int) $p( 'mentor' );
				if ( ! $m || $m === Zingira_Canopy::lead() ) {
					delete_user_meta( $id, '_zcan_mentor' );
				} else {
					update_user_meta( $id, '_zcan_mentor', $m );
					$mu = get_userdata( $m );
					$mn = get_userdata( $id );
					if ( $mu && $mn ) {
						Zingira_Canopy::notify( 'New mentee assigned: ' . $mn->display_name, 'You are now mentoring ' . $mn->display_name . '. See their profile and set your first session in My Canopy: ' . home_url( '/' . Zingira_Canopy::BASE . '/#mentees' ), $m );
					}
				}
				return array( 'message' => 'Mentor updated.' );
			case 'session':
				if ( ! Zingira_Canopy::is_mentee( $id ) ) {
					break;
				}
				$req = new WP_REST_Request( 'POST' );
				$req->set_param( 'uid', $id );
				$req->set_param( 'ts', (int) $p( 'ts' ) );
				$req->set_param( 'meet', $p( 'meet' ) );
				$r = Zingira_Canopy::r_session( $req );
				if ( is_wp_error( $r ) ) {
					return new WP_Error( 'zcan', $r->get_error_message() );
				}
				return array( 'wa' => $r['wa'], 'message' => $r['session'] ? 'Session saved. WhatsApp has opened: press send.' : 'Session cleared.' );
			case 'resend':
			case 'mresend':
				if ( ! get_userdata( $id ) ) {
					break;
				}
				return array( 'wa' => Zingira_Canopy::send_welcome( $id ), 'message' => 'New link created. WhatsApp has opened: press send. Older links no longer work.' );
			case 'nudge':
				$u = get_userdata( $id );
				if ( ! $u ) {
					break;
				}
				$first = Zingira_Canopy::first_name( $u->display_name );
				return array( 'wa' => Zingira_Canopy::wa_url( get_user_meta( $id, '_zcan_phone', true ), "Hello {$first}, I hope you are well. How is your Seedling to Canopy assignment going? Let me know if anything is holding you up; I am happy to help.\n\nMy Canopy: " . home_url( '/' . Zingira_Canopy::BASE . '/' ) . "\n\n" . $s['sender'] ), 'message' => 'WhatsApp has opened: press send.' );
			case 'partner':
				update_user_meta( $id, '_zcan_partner', time() );
				return array( 'reload' => true, 'message' => 'Marked as a ground partner.' );
			case 'delete':
				if ( ! Zingira_Canopy::is_mentee( $id ) || Zingira_Canopy::is_admin_user( $id ) || ! Zingira_Canopy::is_admin_user() ) {
					return new WP_Error( 'zcan', 'Only programme managers can delete mentees.' );
				}
				require_once ABSPATH . 'wp-admin/includes/user.php';
				foreach ( get_posts( array( 'post_type' => 'ple_entry', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_zcan_uid', 'meta_value' => $id, 'fields' => 'ids' ) ) as $e ) {
					wp_delete_post( $e, true );
				}
				wp_delete_user( $id );
				return array( 'reload' => true, 'message' => 'Deleted.' );
			case 'capacity':
				update_user_meta( $id, '_zcan_capacity', max( 0, min( 20, (int) $p( 'capacity' ) ) ) );
				return array( 'reload' => true, 'message' => 'Saved.' );
			case 'pause':
				if ( get_user_meta( $id, '_zcan_paused', true ) ) {
					delete_user_meta( $id, '_zcan_paused' );
				} else {
					update_user_meta( $id, '_zcan_paused', 1 );
				}
				return array( 'reload' => true, 'message' => 'Updated.' );
			case 'deactivate':
				if ( $id === Zingira_Canopy::lead() || $id === get_current_user_id() || user_can( $id, 'edit_posts' ) ) {
					break;
				}
				foreach ( get_users( array( 'meta_key' => '_zcan_mentor', 'meta_value' => $id, 'fields' => 'ID' ) ) as $mm ) {
					delete_user_meta( $mm, '_zcan_mentor' );
				}
				update_user_meta( $id, '_zcan_off', time() );
				delete_user_meta( $id, '_zcan_tok' );
				WP_Session_Tokens::get_instance( $id )->destroy_all();
				return array( 'reload' => true, 'message' => 'Deactivated. Their mentees are now with the lead mentor.' );
			case 'add_manager':
				$name  = $p( 'name' );
				$phone = Zingira_Canopy::phone( $p( 'phone' ) );
				$email = sanitize_email( $p( 'email' ) );
				if ( strlen( $name ) < 2 || strlen( $phone ) < 9 ) {
					return new WP_Error( 'zcan', 'Enter their name and WhatsApp number, with the country code.' );
				}
				$ex = Zingira_Canopy::user_by_phone( $phone );
				if ( $ex && user_can( $ex, 'edit_posts' ) ) {
					return new WP_Error( 'zcan', 'This number belongs to a website administrator, who already has full access.' );
				}
				$uid = Zingira_Canopy::create_member( array( 'Name' => $name, 'WhatsApp' => $phone, 'Email' => $email ), 'canopy_mentor' );
				if ( is_wp_error( $uid ) ) {
					return $uid;
				}
				get_userdata( $uid )->add_role( 'canopy_manager' );
				if ( $p( 'lead' ) ) {
					$set         = get_option( 'zcan_settings', array() );
					$set         = is_array( $set ) ? $set : array();
					$set['lead'] = $uid;
					update_option( 'zcan_settings', $set );
				}
				return array( 'wa' => Zingira_Canopy::send_welcome( $uid ), 'reload' => true, 'message' => 'Manager added. WhatsApp has opened with their personal link: press send.' );
			case 'toggle_manager':
				$u = get_userdata( $id );
				if ( ! $u || user_can( $u, 'edit_posts' ) ) {
					return new WP_Error( 'zcan', 'Website administrators always have full access.' );
				}
				if ( in_array( 'canopy_manager', (array) $u->roles, true ) ) {
					if ( $id === get_current_user_id() ) {
						return new WP_Error( 'zcan', 'You cannot remove your own access.' );
					}
					$u->remove_role( 'canopy_manager' );
					if ( ! $u->roles ) {
						$u->add_role( 'canopy_mentor' );
					}
					return array( 'reload' => true, 'message' => 'Manager access removed.' );
				}
				$u->add_role( 'canopy_manager' );
				return array( 'reload' => true, 'message' => 'They can now manage the programme.' );
			case 'save_settings':
				$set = get_option( 'zcan_settings', array() );
				$set = is_array( $set ) ? $set : array();
				foreach ( array( 'whatsapp', 'signer', 'role', 'sender' ) as $k ) {
					$v = $p( $k );
					if ( '' !== $v ) {
						$set[ $k ] = $v;
					}
				}
				$fr = sanitize_email( $p( 'from' ) );
				if ( $fr ) {
					if ( ! is_email( $fr ) ) {
						return new WP_Error( 'zcan', 'Enter a valid sending address.' );
					}
					$set['from'] = $fr;
				}
				$n = sanitize_email( $p( 'notify' ) );
				if ( ! is_email( $n ) ) {
					return new WP_Error( 'zcan', 'Enter a valid email address for alerts.' );
				}
				$set['notify'] = $n;
				$lead          = (int) $p( 'lead' );
				if ( $lead ) {
					if ( ! Zingira_Canopy::is_admin_user( $lead ) ) {
						return new WP_Error( 'zcan', 'The lead mentor must be a programme manager.' );
					}
					$set['lead'] = $lead;
				}
				update_option( 'zcan_settings', $set );
				return array( 'reload' => true, 'message' => 'Settings saved.' );
			case 'testmail':
				$err = '';
				add_action( 'wp_mail_failed', function ( $e ) use ( &$err ) {
					$err = $e->get_error_message();
				} );
				$ok = Zingira_Canopy::mail( $s['notify'], '[Canopy] Test email', 'This is a test from the Seedling to Canopy platform, sent at ' . wp_date( 'j M Y H:i' ) . '.' );
				return array( 'reload' => true, 'message' => $ok ? 'Test email sent to ' . $s['notify'] . '.' : 'The test email could not be sent' . ( $err ? ': ' . $err : '.' ) );
			case 'save_cohort':
				$title = $p( 'title' );
				$code  = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $p( 'code' ) ) );
				$start = $p( 'start' );
				if ( strlen( $title ) < 2 ) {
					return new WP_Error( 'zcan', 'Give the cohort a name.' );
				}
				if ( $start && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
					return new WP_Error( 'zcan', 'Choose a valid start date.' );
				}
				if ( $id && Zingira_Canopy::COHORT !== get_post_type( $id ) ) {
					return new WP_Error( 'zcan', 'That cohort no longer exists.' );
				}
				if ( ! $code ) {
					$code = strtoupper( 'CAN' . wp_generate_password( 4, false ) );
				}
				$clash = get_posts( array( 'post_type' => Zingira_Canopy::COHORT, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_zcan_code', 'meta_value' => $code, 'exclude' => $id ? array( $id ) : array() ) );
				if ( $clash ) {
					return new WP_Error( 'zcan', 'Another cohort already uses that cohort code.' );
				}
				if ( $id ) {
					wp_update_post( array( 'ID' => $id, 'post_title' => $title ) );
				} else {
					$id = wp_insert_post( array( 'post_type' => Zingira_Canopy::COHORT, 'post_status' => 'publish', 'post_title' => $title ) );
					if ( is_wp_error( $id ) || ! $id ) {
						return new WP_Error( 'zcan', 'The cohort could not be created.' );
					}
				}
				update_post_meta( $id, '_zcan_code', $code );
				update_post_meta( $id, '_zcan_start', $start );
				return array( 'reload' => true, 'message' => 'Cohort saved.' );
			case 'mentor_areas':
				if ( ! Zingira_Canopy::is_mentor( $id ) ) {
					break;
				}
				update_user_meta( $id, '_zcan_areas', Zingira_Canopy::area_keys( array_filter( explode( ',', $p( 'areas' ) ) ) ) );
				return array( 'reload' => true, 'message' => 'Areas saved.' );
			case 'delete_app':
				if ( 'ple_entry' !== get_post_type( $id ) || 'notnow' !== get_post_meta( $id, '_zcan_app', true ) && (int) get_post_meta( $id, '_zcan_uid', true ) && get_userdata( (int) get_post_meta( $id, '_zcan_uid', true ) ) ) {
					return new WP_Error( 'zcan', 'Only applications marked Not now, or whose account no longer exists, can be deleted.' );
				}
				wp_delete_post( $id, true );
				return array( 'reload' => true, 'message' => 'Application deleted.' );
		}
		return new WP_Error( 'zcan', 'That action could not be completed.' );
	}

	/* ------------------------------------------------------------------
	 * Report
	 * ---------------------------------------------------------------- */

	public static function report_data() {
		$apps    = self::applications();
		$mentees = get_users( array( 'role' => 'canopy_mentee', 'number' => 1000 ) );
		$areas   = zcan_areas();
		$funnel  = array( 'Applied' => 0, 'Accepted' => 0, 'Activated' => 0, 'Profile done' => 0, 'Attended an event' => 0, 'Step 1 approved' => 0, 'Step 2 approved' => 0, 'Certified' => 0, 'Ground partners' => 0 );
		$by      = array( 'Country' => array(), 'Gender' => array(), 'Area' => array(), 'Cohort' => array() );
		foreach ( $apps as $a ) {
			if ( 'mentee' === $a['type'] && ! $a['dup'] ) {
				$funnel['Applied']++;
			}
		}
		$rows = array();
		foreach ( $mentees as $u ) {
			$id   = $u->ID;
			$c    = Zingira_Canopy::mentee_card( $id );
			$funnel['Accepted']++;
			$funnel['Activated']       += $c['active'] ? 1 : 0;
			$funnel['Profile done']    += $c['profile'] ? 1 : 0;
			$funnel['Attended an event'] += $c['events'] ? 1 : 0;
			$funnel['Step 1 approved'] += 'approved' === $c['steps'][1] ? 1 : 0;
			$funnel['Step 2 approved'] += 'approved' === $c['steps'][2] ? 1 : 0;
			$funnel['Certified']       += $c['cert'] ? 1 : 0;
			$funnel['Ground partners'] += get_user_meta( $id, '_zcan_partner', true ) ? 1 : 0;
			$dims = array(
				'Country' => (string) get_user_meta( $id, '_zcan_country', true ),
				'Gender'  => (string) get_user_meta( $id, '_zcan_gender', true ),
				'Area'    => $c['areaName'] ? html_entity_decode( $c['areaName'] ) : '',
				'Cohort'  => get_the_title( (int) get_user_meta( $id, '_zcan_cohort', true ) ),
			);
			foreach ( $dims as $k => $v ) {
				$v = $v ? $v : 'Not stated';
				if ( ! isset( $by[ $k ][ $v ] ) ) {
					$by[ $k ][ $v ] = array( 0, 0 );
				}
				$by[ $k ][ $v ][0]++;
				$by[ $k ][ $v ][1] += $c['cert'] ? 1 : 0;
			}
			$b = json_decode( (string) get_user_meta( $id, '_zcan_baseline', true ), true );
			$x = json_decode( (string) get_user_meta( $id, '_zcan_exit', true ), true );
			$rows[] = array( $u->display_name, '+' . $c['phone'], Zingira_Canopy::real_email( $u ), $dims['Country'], (string) get_user_meta( $id, '_zcan_town', true ), $dims['Gender'], $dims['Cohort'], $dims['Area'], wp_date( 'Y-m-d', (int) get_user_meta( $id, '_zcan_joined', true ) ), $c['active'] ? 'yes' : 'no', $c['steps'][1], $c['steps'][2], $c['steps'][3], $c['cert'] ? home_url( '/' . Zingira_Canopy::BASE . '/certificate/' . get_user_meta( $id, '_zcan_cert', true ) . '/' ) : '', get_user_meta( $id, '_zcan_partner', true ) ? 'yes' : '', is_array( $b ) && isset( $b['conf'] ) ? $b['conf'] : '', is_array( $x ) && isset( $x['conf'] ) ? $x['conf'] : '', is_array( $b ) && isset( $b['income'] ) ? $b['income'] : '', is_array( $x ) && isset( $x['income'] ) ? $x['income'] : '', is_array( $b ) && isset( $b['project'] ) ? $b['project'] : '', is_array( $x ) && isset( $x['project'] ) ? $x['project'] : '', (int) $c['events'] );
		}
		return array( $funnel, $by, $rows );
	}

	public static function page_report() {
		list( $funnel, $by ) = self::report_data();
		self::styles();
		$max = max( 1, max( $funnel ) );
		?>
		<div class="wrap zc-wrap">
			<h1>Programme report</h1>
			<p>Live figures for sponsors and partners. <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=zcan_export' ), 'zcan_export' ) ); ?>">Download CSV</a></p>
			<h2>Mentee progress</h2>
			<table class="zc-t" style="max-width:760px"><tbody>
			<?php foreach ( $funnel as $k => $v ) : ?>
				<tr><td style="width:200px"><?php echo esc_html( $k ); ?></td><td><div style="display:flex;align-items:center;gap:10px"><div style="height:14px;border-radius:7px;background:#2e9a4d;width:<?php echo (int) round( $v / $max * 100 ); ?>%;min-width:4px"></div><b><?php echo (int) $v; ?></b></div></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;margin-top:10px">
			<?php foreach ( $by as $dim => $vals ) : ?>
				<div><h2><?php echo esc_html( 'By ' . strtolower( $dim ) ); ?></h2>
				<table class="zc-t"><thead><tr><th><?php echo esc_html( $dim ); ?></th><th>Mentees</th><th>Certified</th></tr></thead><tbody>
				<?php if ( ! $vals ) : ?><tr><td colspan="3" class="zc-small">No mentees yet.</td></tr><?php endif; ?>
				<?php foreach ( $vals as $k => $v ) : ?><tr><td><?php echo esc_html( $k ); ?></td><td><?php echo (int) $v[0]; ?></td><td><?php echo (int) $v[1]; ?></td></tr><?php endforeach; ?>
				</tbody></table></div>
			<?php endforeach; ?>
			</div>
			<p class="zc-small" style="margin-top:18px">Start and end answers (knowledge of the field, earnings from nature work, community activity) are in the CSV.</p>
		</div>
		<?php
	}

	public static function export() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'zcan_export' ) ) {
			wp_die( 'Not allowed' );
		}
		list( , , $rows ) = self::report_data();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=seedling-to-canopy-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Name', 'WhatsApp', 'Email', 'Country', 'Town', 'Gender', 'Cohort', 'Area', 'Joined', 'Activated', 'Seedling', 'Sapling', 'Canopy', 'Certificate', 'Ground partner', 'Knowledge of the field (start)', 'Knowledge of the field (end)', 'Earned from nature work (start)', 'Earned from nature work (end)', 'Organised a community activity (start)', 'Organised a community activity (end)', 'Events attended' ) );
		foreach ( $rows as $r ) {
			fputcsv( $out, $r );
		}
		exit;
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ---------------------------------------------------------------- */

	public static function page_settings() {
		$s = Zingira_Canopy::settings();
		self::styles();
		$admins = get_users( array( 'role__in' => array( 'administrator', 'editor', 'canopy_manager' ) ) );
		?>
		<div class="wrap zc-wrap">
			<h1>Canopy settings</h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?><div class="notice notice-success"><p>Settings saved.</p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="zcan_settings"><?php wp_nonce_field( 'zcan_settings' ); ?>
				<table class="form-table">
					<tr><th><label for="zl">Lead mentor</label></th><td><select id="zl" name="lead"><?php foreach ( $admins as $a ) : ?><option value="<?php echo (int) $a->ID; ?>"<?php selected( (int) $s['lead'], (int) $a->ID ); ?>><?php echo esc_html( $a->display_name ); ?></option><?php endforeach; ?></select><p class="description">Mentees without another mentor are theirs.</p></td></tr>
					<tr><th><label for="zsd">Messages signed by</label></th><td><input id="zsd" class="regular-text" name="sender" value="<?php echo esc_attr( $s['sender'] ); ?>"></td></tr>
					<tr><th><label for="zn">Send alerts to</label></th><td><input id="zn" class="regular-text" type="email" name="notify" value="<?php echo esc_attr( $s['notify'] ); ?>"></td></tr>
					<tr><th><label for="zw">WhatsApp help number</label></th><td><input id="zw" class="regular-text" name="whatsapp" value="<?php echo esc_attr( $s['whatsapp'] ); ?>"></td></tr>
					<tr><th><label for="zs">Certificate signed by</label></th><td><input id="zs" class="regular-text" name="signer" value="<?php echo esc_attr( $s['signer'] ); ?>"></td></tr>
					<tr><th><label for="zr">Signer's title</label></th><td><input id="zr" class="regular-text" name="role" value="<?php echo esc_attr( $s['role'] ); ?>"></td></tr>
				</table>
				<?php submit_button( 'Save settings' ); ?>
			</form>
			<h2>Cohorts</h2>
			<p>New mentees join your newest cohort. <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Zingira_Canopy::COHORT ) ); ?>">Manage cohorts</a>.</p>
			<h2>Email</h2>
			<?php
			$last = get_transient( 'zcan_testmail' );
			if ( $last ) {
				echo '<div class="notice ' . ( 0 === strpos( $last, 'Sent' ) ? 'notice-success' : 'notice-error' ) . '" style="margin-left:0"><p>' . esc_html( $last ) . '</p></div>';
			}
			?>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=zcan_testmail' ), 'zcan_testmail' ) ); ?>">Send a test email to <?php echo esc_html( $s['notify'] ); ?></a></p>
			<?php
			$log = get_option( 'zcan_mail_log', array() );
			if ( $log ) {
				echo '<table class="zc-t" style="max-width:900px"><thead><tr><th>When</th><th>To</th><th>Subject</th><th>Result</th></tr></thead><tbody>';
				foreach ( array_slice( $log, 0, 20 ) as $l ) {
					echo '<tr><td>' . esc_html( wp_date( 'j M H:i', $l[0] ) ) . '</td><td>' . esc_html( $l[2] ) . '</td><td>' . esc_html( $l[3] ) . '</td><td>' . ( $l[1] ? '<span class="zc-pill ok">Sent</span>' : '<span class="zc-pill warn">Failed</span> ' . esc_html( $l[4] ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
			?>
		</div>
		<?php
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'zcan_settings' ) ) {
			wp_die( 'Not allowed' );
		}
		$s = Zingira_Canopy::settings();
		foreach ( array( 'whatsapp', 'signer', 'role', 'sender' ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				$s[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ) );
			}
		}
		if ( isset( $_POST['notify'] ) ) {
			$s['notify'] = sanitize_email( wp_unslash( $_POST['notify'] ) );
		}
		if ( isset( $_POST['lead'] ) ) {
			$s['lead'] = (int) $_POST['lead'];
		}
		update_option( 'zcan_settings', $s );
		wp_safe_redirect( admin_url( 'admin.php?page=zcan-settings&saved=1' ) );
		exit;
	}

	public static function test_mail() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'zcan_testmail' ) ) {
			wp_die( 'Not allowed' );
		}
		$err = '';
		add_action( 'wp_mail_failed', function ( $e ) use ( &$err ) {
			$err = $e->get_error_message();
		} );
		$ok = Zingira_Canopy::mail( Zingira_Canopy::settings()['notify'], '[Canopy] Test email', 'This is a test from the Seedling to Canopy platform, sent at ' . wp_date( 'j M Y H:i' ) . '.' );
		set_transient( 'zcan_testmail', ( $ok ? 'Sent' : 'Not sent' ) . ' at ' . wp_date( 'H:i' ) . ( $err ? ': ' . $err : '.' ), HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=zcan-settings' ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * Cohort and work screens
	 * ---------------------------------------------------------------- */

	public static function meta_boxes() {
		add_meta_box( 'zcan_cohort', 'Cohort details', array( __CLASS__, 'cohort_box' ), Zingira_Canopy::COHORT, 'normal', 'high' );
		add_meta_box( 'zcan_work', 'Submitted work', array( __CLASS__, 'work_box' ), Zingira_Canopy::WORK, 'normal', 'high' );
	}

	public static function cohort_box( $post ) {
		$code  = get_post_meta( $post->ID, '_zcan_code', true );
		$start = get_post_meta( $post->ID, '_zcan_start', true );
		if ( ! $code ) {
			$code = strtoupper( 'CAN' . wp_generate_password( 4, false ) );
		}
		wp_nonce_field( 'zcan_cohort', 'zcan_cohort_nonce' );
		echo '<table class="form-table"><tr><th><label for="zc">Cohort code</label></th><td><input id="zc" name="zcan_code" value="' . esc_attr( $code ) . '" style="text-transform:uppercase"><p class="description">Only needed for group sign-ups. Accepted applicants get a personal link instead.</p></td></tr>';
		echo '<tr><th><label for="zst">Start date</label></th><td><input id="zst" type="date" name="zcan_start" value="' . esc_attr( $start ) . '"></td></tr></table>';
	}

	public static function save_cohort( $id ) {
		if ( ! isset( $_POST['zcan_cohort_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zcan_cohort_nonce'] ) ), 'zcan_cohort' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		if ( isset( $_POST['zcan_code'] ) ) {
			update_post_meta( $id, '_zcan_code', strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['zcan_code'] ) ) ) ) );
		}
		if ( isset( $_POST['zcan_start'] ) ) {
			update_post_meta( $id, '_zcan_start', sanitize_text_field( wp_unslash( $_POST['zcan_start'] ) ) );
		}
	}

	public static function work_box( $post ) {
		$w     = Zingira_Canopy::work_out( $post );
		$areas = zcan_areas();
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th style="width:180px">Mentee</th><td>' . esc_html( $w['mentee'] ) . ' · +' . esc_html( $w['phone'] ) . ' · ' . esc_html( $w['cohort'] ) . '</td></tr>';
		echo '<tr><th>Step</th><td>' . esc_html( ( isset( $areas[ $w['area'] ] ) ? html_entity_decode( $areas[ $w['area'] ]['name'] ) . ' · ' : '' ) . zcan_stages()[ $w['step'] ? $w['step'] : 1 ]['name'] ) . '</td></tr>';
		echo '<tr><th>Their write-up</th><td>' . nl2br( esc_html( $w['text'] ) ) . '</td></tr>';
		if ( $w['link'] ) {
			echo '<tr><th>Link</th><td><a href="' . esc_url( $w['link'] ) . '" target="_blank" rel="noopener">' . esc_html( $w['link'] ) . '</a></td></tr>';
		}
		if ( $w['photos'] ) {
			echo '<tr><th>Photos</th><td>';
			foreach ( $w['photos'] as $ph ) {
				echo '<a href="' . esc_url( $ph ) . '" target="_blank"><img src="' . esc_url( $ph ) . '" style="width:120px;height:90px;object-fit:cover;border-radius:6px;margin:0 6px 6px 0" alt=""></a>';
			}
			echo '</td></tr>';
		}
		wp_nonce_field( 'zcan_work', 'zcan_work_nonce' );
		echo '<tr><th>Status</th><td><select name="zcan_status">';
		foreach ( array( 'submitted' => 'Waiting for review', 'changes' => 'Changes requested', 'approved' => 'Approved' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $w['status'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr><tr><th>Feedback to the mentee</th><td><textarea name="zcan_feedback" rows="4" style="width:100%">' . esc_textarea( $w['feedback'] ) . '</textarea></td></tr></tbody></table>';
	}

	public static function save_work_admin( $id ) {
		if ( ! isset( $_POST['zcan_work_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zcan_work_nonce'] ) ), 'zcan_work' ) || ! current_user_can( 'canopy_review' ) ) {
			return;
		}
		$st = isset( $_POST['zcan_status'] ) ? sanitize_key( wp_unslash( $_POST['zcan_status'] ) ) : 'submitted';
		update_post_meta( $id, '_zcan_status', in_array( $st, array( 'submitted', 'changes', 'approved' ), true ) ? $st : 'submitted' );
		if ( isset( $_POST['zcan_feedback'] ) ) {
			update_post_meta( $id, '_zcan_feedback', sanitize_textarea_field( wp_unslash( $_POST['zcan_feedback'] ) ) );
		}
	}

	public static function cohort_columns( $c ) {
		return array( 'cb' => $c['cb'], 'title' => 'Cohort', 'zcode' => 'Cohort code', 'zstart' => 'Starts', 'zcount' => 'Mentees' );
	}

	public static function cohort_column( $col, $id ) {
		if ( 'zcode' === $col ) {
			echo '<code>' . esc_html( get_post_meta( $id, '_zcan_code', true ) ) . '</code>';
		} elseif ( 'zstart' === $col ) {
			echo esc_html( get_post_meta( $id, '_zcan_start', true ) );
		} elseif ( 'zcount' === $col ) {
			echo (int) count( get_users( array( 'meta_key' => '_zcan_cohort', 'meta_value' => $id, 'fields' => 'ID' ) ) );
		}
	}
}
