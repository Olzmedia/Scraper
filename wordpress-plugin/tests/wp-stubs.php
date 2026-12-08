<?php
// Stubs mínimos de WordPress + wpdb sobre SQLite para probar la lógica del plugin.
define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'OLZP_SRC' ) ) { define( 'OLZP_SRC', dirname( __DIR__ ) . '/olz-prospectos' ); }
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT_K', 'OBJECT_K' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'OLZP_VERSION', '1.9.6' );
define( 'OLZP_DB_VERSION', '6' );
date_default_timezone_set( 'UTC' );

$GLOBALS['_opts'] = array();
$GLOBALS['_trans'] = array();
$GLOBALS['_mails'] = array();
$GLOBALS['_actions'] = array();
$GLOBALS['_http'] = array(); // url => callable|array respuesta
$GLOBALS['_now'] = '2026-12-03 10:00:00';

class WP_Error {
	private $c; private $m;
	function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
	function get_error_code() { return $this->c; }
	function get_error_message() { return $this->m; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['_opts'] ) ? $GLOBALS['_opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['_opts'][ $k ] = $v; return true; }
function get_transient( $k ) { return isset( $GLOBALS['_trans'][ $k ] ) ? $GLOBALS['_trans'][ $k ] : false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['_trans'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['_trans'][ $k ] ); return true; }
function current_time( $f ) {
	$ts = strtotime( $GLOBALS['_now'] );
	return 'mysql' === $f ? $GLOBALS['_now'] : gmdate( $f, $ts );
}
function wp_list_pluck( $list, $field ) { $o = array(); foreach ( $list as $i ) { $o[] = is_array( $i ) ? $i[ $field ] : $i->$field; } return $o; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function home_url( $p = '' ) { return 'https://olzmedia.com' . $p; }
function add_query_arg( $args, $url, $u3 = null ) { if ( ! is_array( $args ) ) { $args = array( $args => $url ); $url = $u3; } return $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . http_build_query( $args ); }
function wp_generate_password( $n = 12, $a = true, $b = false ) { return substr( str_repeat( bin2hex( random_bytes( 32 ) ), 2 ), 0, $n ); }
function do_action( $h, ...$args ) { $GLOBALS['_actions'][] = array( $h, $args ); }
function add_action() {}
function add_filter() {}
function remove_action() {}
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return (string) $s; }
function make_clickable( $s ) { return $s; }
function wp_specialchars_decode( $s ) { return $s; }
function wp_rand( $a, $b ) { return $a; }
function wp_mail( $to, $subj, $body, $headers = array() ) { $GLOBALS['_mails'][] = compact( 'to', 'subj', 'body', 'headers' ); return true; }
function wp_remote_get( $url, $args = array() ) { return _http( $url ); }
function wp_remote_post( $url, $args = array() ) { $GLOBALS['_last_post'] = array( $url, $args ); return _http( $url ); }
function _http( $url ) {
	foreach ( $GLOBALS['_http'] as $pat => $resp ) {
		if ( strpos( $url, $pat ) !== false ) { return is_callable( $resp ) ? $resp( $url ) : $resp; }
	}
	return new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' );
}
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function checkdnsrr_stub() {}
function sleep_stub() {}

// wpdb sobre SQLite
class FakeWpdb {
	public $prefix = 'wp_'; public $options = 'wp_options'; public $insert_id = 0; public $pdo;
	function __construct() { $this->pdo = new PDO( 'sqlite::memory:' ); $this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION ); }
	function prepare( $q, ...$args ) {
		if ( count( $args ) === 1 && is_array( $args[0] ) ) { $args = $args[0]; }
		$i = 0; $self = $this;
		return preg_replace_callback( '/%[dsF]/', function ( $m ) use ( &$i, $args, $self ) {
			$v = $args[ $i++ ];
			if ( $m[0] === '%d' ) return (string) (int) $v;
			if ( $m[0] === '%F' ) return (string) (float) $v;
			return $self->pdo->quote( (string) $v );
		}, $q );
	}
	function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	function query( $sql ) { $sql = str_replace( array('INSERT IGNORE','AS UNSIGNED'), array('INSERT OR IGNORE','AS INTEGER'), $sql ); return $this->pdo->exec( $sql ); }
	function get_var( $sql ) { $sql = str_replace('AS UNSIGNED','AS INTEGER',$sql); $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_NUM ); return $r ? $r[0] : null; }
	function get_row( $sql, $o = null ) { $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_ASSOC ); return $r ?: null; }
	function get_col( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	function get_results( $sql, $o = null ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC ); }
	function insert( $t, $d ) {
		$cols = array_keys( $d );
		$st = $this->pdo->prepare( "INSERT INTO $t (" . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_fill( 0, count( $cols ), '?' ) ) . ')' );
		$st->execute( array_values( $d ) ); $this->insert_id = (int) $this->pdo->lastInsertId(); return 1;
	}
	function update( $t, $d, $w ) {
		$set = implode( ',', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $d ) ) );
		$wh = implode( ' AND ', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $w ) ) );
		$st = $this->pdo->prepare( "UPDATE $t SET $set WHERE $wh" ); $st->execute( array_merge( array_values( $d ), array_values( $w ) ) ); return $st->rowCount();
	}
	function delete( $t, $w ) {
		$wh = implode( ' AND ', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $w ) ) );
		$st = $this->pdo->prepare( "DELETE FROM $t WHERE $wh" ); $st->execute( array_values( $w ) ); return $st->rowCount();
	}
}
$GLOBALS['wpdb'] = new FakeWpdb();
$GLOBALS['wpdb']->pdo->exec( "
CREATE TABLE wp_olzp_prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, campaign_id INT DEFAULT 0, dedupe_key TEXT UNIQUE, source TEXT DEFAULT '', name TEXT DEFAULT '', category TEXT DEFAULT '', address TEXT, city TEXT DEFAULT '', country TEXT DEFAULT '', lat REAL, lng REAL, phone TEXT DEFAULT '', website TEXT DEFAULT '', domain TEXT DEFAULT '', email TEXT DEFAULT '', contact_form TEXT DEFAULT '', rating REAL, reviews INT DEFAULT 0, status TEXT DEFAULT 'nuevo', score INT DEFAULT 0, issues TEXT, token TEXT DEFAULT '', notes TEXT, audit TEXT, audit_slug TEXT DEFAULT '', audit_at TEXT, audit_views INT DEFAULT 0, audit_viewed_at TEXT, links TEXT, checks TEXT, deal_value REAL DEFAULT 0, proposal TEXT, proposal_views INT DEFAULT 0, proposal_viewed_at TEXT, remind_at TEXT, remind_note TEXT DEFAULT '', remind_alerted INT DEFAULT 0, call_at TEXT, call_note TEXT DEFAULT '', enriched_at TEXT, enrich_tries INT DEFAULT 0, scanned_at TEXT, contacted_at TEXT, replied_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE wp_olzp_campaigns (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, keyword TEXT, location TEXT, radius_km INT DEFAULT 10, sources TEXT DEFAULT 'google,osm', osm_tags TEXT, target TEXT DEFAULT 'todos', min_reviews INT DEFAULT 0, active INT DEFAULT 1, lat REAL, lng REAL, google_token TEXT, google_done INT DEFAULT 0, osm_done INT DEFAULT 0, niche TEXT DEFAULT '', grid INT DEFAULT 0, step_km REAL DEFAULT 3, search_cursor TEXT, found INT DEFAULT 0, last_run TEXT, created_at TEXT);
CREATE TABLE wp_olzp_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, prospect_id INT, channel TEXT DEFAULT 'email', step INT DEFAULT 1, subject TEXT, body TEXT, status TEXT DEFAULT 'pendiente', send_after TEXT, sent_at TEXT, opened_at TEXT, open_count INT DEFAULT 0, variant TEXT DEFAULT '', sender TEXT DEFAULT '', last_open_at TEXT, error TEXT, created_at TEXT);
CREATE TABLE wp_olzp_events (id INTEGER PRIMARY KEY AUTOINCREMENT, prospect_id INT, queue_id INT DEFAULT 0, type TEXT, info TEXT, created_at TEXT);
CREATE TABLE wp_options (option_name TEXT PRIMARY KEY, option_value TEXT, autoload TEXT);
CREATE TABLE wp_olzp_log (id INTEGER PRIMARY KEY AUTOINCREMENT, level TEXT, message TEXT, created_at TEXT);
CREATE TABLE wp_olzp_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, prospect_id INT, dir TEXT DEFAULT 'in', channel TEXT DEFAULT 'email', subject TEXT DEFAULT '', body TEXT, msg_id TEXT DEFAULT '', created_at TEXT, read_at TEXT);
" );

function sanitize_title( $s ) { $s = strtolower( trim( preg_replace( '/[^A-Za-z0-9]+/', '-', $s ), '-' ) ); return $s; }
function remove_accents( $s ) { return iconv( 'UTF-8', 'ASCII//TRANSLIT', $s ); }
function get_query_var( $k ) { return ''; }
function wp_upload_dir() { return array( 'basedir' => __DIR__ . '/uploads', 'baseurl' => 'https://olzmedia.com/wp-content/uploads' ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9.\-_]/', '', $s ); }
function date_i18n( $f, $ts ) { return date( 'j/m/Y', $ts ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
function current_user_can( $c ) { return ! empty( $GLOBALS['_is_admin'] ); }
function apply_filters( $h, $v ) { return isset( $GLOBALS['_filters'][ $h ] ) ? $GLOBALS['_filters'][ $h ]( $v ) : $v; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); } }
function esc_url_raw( $u ) { return (string) $u; }
function wp_next_scheduled( $h ) { return isset( $GLOBALS['_next'] ) ? $GLOBALS['_next'] : 0; }
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $s ) { return $s; } }
if ( ! function_exists( 'delete_option' ) ) { function delete_option( $k ) { unset( $GLOBALS['_opts'][ $k ] ); return true; } }
if ( ! defined( 'DB_NAME' ) ) { define( 'DB_NAME', 'test' ); }
$GLOBALS['_ssl'] = true;
if ( ! function_exists( 'is_ssl' ) ) { function is_ssl() { return $GLOBALS['_ssl']; } }
if ( ! function_exists( 'register_rest_route' ) ) { function register_rest_route( $ns, $p, $a ) { $GLOBALS['_routes'][ $p ] = $a; } }
if ( ! function_exists( 'rest_ensure_response' ) ) { function rest_ensure_response( $r ) { return $r; } }
if ( ! function_exists( 'sanitize_email' ) ) { function sanitize_email( $e ) { return filter_var( trim( (string) $e ), FILTER_SANITIZE_EMAIL ); } }
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $ts ) { return gmdate( $f, $ts ); } }
$GLOBALS['wpdb']->pdo->sqliteCreateFunction( 'GET_LOCK', function ( $n, $t ) { return empty( $GLOBALS['_lock_busy'] ) ? 1 : 0; }, 2 );
$GLOBALS['wpdb']->pdo->sqliteCreateFunction( 'RELEASE_LOCK', function ( $n ) { return 1; }, 1 );
class FakeReq { public $b; public $k; function __construct( $b, $k ) { $this->b = $b; $this->k = $k; } function get_json_params() { return $this->b; } function get_body() { return json_encode( $this->b ); } function get_header( $h ) { return $this->k; } }
// Peticiones en paralelo: en pruebas pasan por el mismo stub HTTP y se registran.
function olzp_http_multi( $urls, $timeout = 70 ) {
	$out = array();
	foreach ( $urls as $k => $u ) {
		$GLOBALS['_multi'][] = $u;
		$r = _http( $u );
		$out[ $k ] = is_wp_error( $r ) ? $r : array( 'code' => (int) $r['response']['code'], 'body' => (string) $r['body'] );
	}
	return $out;
}
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return 'https://olzmedia.com/wp-admin/' . $p; } }
// DNS falso para la revisión del dominio.
$GLOBALS['_txt'] = array();
function olzp_dns_txt( $host ) { return isset( $GLOBALS['_txt'][ $host ] ) ? $GLOBALS['_txt'][ $host ] : array(); }
if ( ! function_exists( 'sanitize_textarea_field' ) ) { function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
function esc_js( $s ) { return addslashes( (string) $s ); }
