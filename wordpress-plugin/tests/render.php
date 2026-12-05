<?php
// Ejecuta test.php para tener datos y luego renderiza las páginas del panel.
ob_start();
require __DIR__ . '/test.php_nolexit.php';
ob_end_clean();

function is_admin() { return true; }
function wp_get_referer() { return ""; }
function selected( $a, $b, $echo = true ) { $o = (string) $a === (string) $b ? ' selected' : ''; if ( $echo ) { echo $o; } return $o; }
function checked( $a, $b = true ) { echo $a == $b ? ' checked' : ''; }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_nonce_field() { echo '<input type="hidden" name="_wpnonce" value="n">'; }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return 'https://olzmedia.com/wp-admin/' . $p; } }
function wp_nonce_url( $u ) { return $u . '&_wpnonce=n'; }
function wp_create_nonce() { return 'n'; }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); } }
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $s ) { return $s; } }
function number_format_i18n( $n ) { return number_format( $n ); }
function paginate_links() { return ''; }
function get_current_user_id() { return 1; }
function plugin_dir_url() { return ''; }
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function add_menu_page() {}
function add_submenu_page() {}

// OBJECT_K para el panel
class FakeWpdb2 extends FakeWpdb {}
$GLOBALS['wpdb_orig'] = $GLOBALS['wpdb'];
$old = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class( $old ) extends FakeWpdb {
	function __construct( $o ) { $this->pdo = $o->pdo; }
	function get_results( $sql, $o = null ) {
		$rows = parent::get_results( $sql, $o );
		if ( 'OBJECT_K' === $o ) { $out = array(); foreach ( $rows as $r ) { $out[ reset( $r ) ] = (object) $r; } return $out; }
		return $rows;
	}
};
define( 'OLZP_URL', '' );
require_once OLZP_SRC . '/includes/sales.php';
require_once OLZP_SRC . '/includes/today.php';
if ( ! function_exists( 'esc_js' ) ) { function esc_js( $s ) { return addslashes( (string) $s ); } }
require_once OLZP_SRC . '/includes/contact.php';
require_once OLZP_SRC . '/includes/mobile-app.php';
require_once OLZP_SRC . '/includes/mailboxes.php';
require_once OLZP_SRC . '/includes/reminders.php';
require_once OLZP_SRC . '/includes/owner.php';
require_once OLZP_SRC . '/includes/inbox.php';
require_once OLZP_SRC . '/includes/booking.php';
require_once OLZP_SRC . '/includes/report.php';
require_once OLZP_SRC . '/includes/health.php';
require OLZP_SRC . '/includes/admin.php';

$_GET = array( 'page' => 'olzp-prospectos' );
foreach ( array( 'dashboard', 'campaigns', 'prospects', 'queue', 'settings' ) as $page ) {
	ob_start();
	call_user_func( 'olzp_page_' . $page );
	file_put_contents( __DIR__ . "/out-$page.html", '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' );
	echo "render OK: $page\n";
}
// Ficha de un negocio con historial.
$_GET = array( 'page' => 'olzp-prospectos', 'ver' => $GLOBALS['wpdb']->get_var( "SELECT id FROM wp_olzp_prospects WHERE name = 'Vet Seguimiento'" ) );
ob_start(); olzp_page_prospects(); file_put_contents( __DIR__ . '/out-detalle.html', '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' ); echo "render OK: detalle\n";
$_GET = array( 'page' => 'olzp-prospectos' );
require_once OLZP_SRC . '/includes/scraper-bridge.php';
require_once OLZP_SRC . '/includes/mobile-bridge.php';
update_option( 'olzp_mobile_key_hash', hash( 'sha256', str_repeat( 'c', 64 ) ) );
$GLOBALS['wpdb']->insert( 'wp_olzp_campaigns', array( 'name' => 'Odontólogos — Maracay, Aragua, Venezuela', 'keyword' => 'odontólogo, clínica dental', 'location' => 'Maracay, Aragua, Venezuela', 'sources' => 'osm,movil', 'grid' => 1, 'step_km' => 3, 'radius_km' => 6, 'lat' => 10.24, 'lng' => -67.59, 'active' => 1, 'found' => 23, 'created_at' => olzp_now() ) );
$mcid = $GLOBALS['wpdb']->insert_id;
olzp_mobile_cursor( $mcid, array( 'i' => 12, 'done' => 0, 'tries' => 0 ) );
update_option( 'olzp_mobile_seen', time() - 14 );
update_option( 'olzp_mobile_state', array( 'status' => 'Buscando «odontólogo» en Maracay · celda 3 de 6 · 23 encontrados', 'found' => 23, 'app' => '1.0.12', 'ready' => false ) );
update_option( 'olzp_mobile_command', array( 'id' => str_repeat( 'a', 32 ), 'kind' => 'search', 'state' => 'running', 'campaign_id' => $mcid, 'name' => 'Odontólogos — Maracay, Aragua, Venezuela', 'start' => 12, 'count' => 6, 'total' => 66, 'progress' => 2 ) );
$_SERVER['REQUEST_METHOD'] = 'GET'; $GLOBALS['_is_admin'] = true;
ob_start(); olzp_mobile_page(); file_put_contents( __DIR__ . '/out-mobile.html', '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' ); echo "render OK: mobile\n";
ob_start(); olzp_page_campaigns(); file_put_contents( __DIR__ . '/out-campaigns.html', '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' ); echo "render OK: campaigns2\n";
echo olzp_live_payload()['meta'], "\n";
require_once OLZP_SRC . '/includes/sales.php';
global $wpdb;
foreach ( array( array( 'Clínica Dental Sonríe', 'respondio', 0 ), array( 'Inmobiliaria Norte', 'propuesta', 1800000 ), array( 'Spa Lotus', 'negociando', 950000 ), array( 'Veterinaria Pinos', 'cliente', 1200000 ) ) as $i => $d ) {
	list( $sid ) = olzp_upsert_prospect( array( 'dedupe_key' => 'sales' . $i, 'name' => $d[0], 'phone' => '300123456' . $i, 'email' => 'x' . $i . '@x.com', 'city' => 'Ibagué', 'category' => 'Negocio', 'country' => 'Colombia' ), 0 );
	$wpdb->update( 'wp_olzp_prospects', array( 'status' => $d[1], 'deal_value' => $d[2], 'updated_at' => olzp_now() ), array( 'id' => $sid ) );
}
list( $hid ) = olzp_upsert_prospect( array( 'dedupe_key' => 'salesh', 'name' => 'Restaurante El Fogón', 'phone' => '3205551234', 'city' => 'Ibagué', 'category' => 'Restaurante', 'country' => 'Colombia' ), 0 );
$wpdb->update( 'wp_olzp_prospects', array( 'status' => 'contactado' ), array( 'id' => $hid ) );
olzp_hot_lead( $hid, 'Vio su diagnóstico 2 veces' );
ob_start(); olzp_page_sales(); file_put_contents( __DIR__ . '/out-sales.html', '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' ); echo "render OK: sales\n";
require_once OLZP_SRC . '/includes/today.php';
$GLOBALS['_now'] = '2026-12-03 10:00:00';
olzp_event( (int) $wpdb->get_var( "SELECT id FROM wp_olzp_prospects WHERE dedupe_key = 'sales0'" ), 'respondio', 'Hola, sí me interesa. ¿Cuánto cuesta una web nueva?' );
$wpdb->query( "UPDATE wp_olzp_prospects SET updated_at = '2026-11-28 10:00:00' WHERE dedupe_key IN ('sales1','sales2')" );
list( $wid ) = olzp_upsert_prospect( array( 'dedupe_key' => 'todayw', 'name' => 'Barbería Los Pinos', 'phone' => '3157778899', 'city' => 'Ibagué', 'category' => 'Barbería', 'country' => 'Colombia', 'rating' => 4.7, 'reviews' => 86 ), 0 );
$wpdb->update( 'wp_olzp_prospects', array( 'status' => 'sin_contacto', 'enriched_at' => olzp_now(), 'issues' => '[{"code":"sin_web","data":[]}]', 'rating' => 4.7, 'reviews' => 86 ), array( 'id' => $wid ) );
ob_start(); olzp_page_today(); file_put_contents( __DIR__ . '/out-today.html', '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' ); echo "render OK: today\n";
ob_start(); olzp_page_dashboard(); file_put_contents( __DIR__ . '/out-dashboard2.html', '<!doctype html><html><body>' . ob_get_clean() . '</body></html>' ); echo "render OK: dashboard2\n";
