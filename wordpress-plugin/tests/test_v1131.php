<?php
// 1.13.1: revisión para dejarlo trabajando solo.
global $wpdb;
require_once OLZP_SRC . '/includes/health.php';
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $ts ) { return gmdate( $f, $ts ); } }
$GLOBALS['_now'] = '2027-01-09 10:00:00';
$titles = function () { return implode( ' | ', wp_list_pluck( olzp_health_checks(), 'title' ) ); };
$lvl = function ( $needle ) { foreach ( olzp_health_checks() as $c ) { if ( false !== strpos( $c['title'], $needle ) ) { return $c['level']; } } return ''; };
delete_option( 'olzp_last_tick' ); delete_option( 'olzp_last_ext_cron' ); delete_option( 'olzp_mobile_state' );
ok( 'bad' === $lvl( 'El ciclo automático no corre' ) && 'warn' === $lvl( 'Sin cron externo' ) && 'warn' === $lvl( 'El teléfono no se conecta' ), 'detecta: sin ciclo, sin cron externo y teléfono desconectado' );
update_option( 'olzp_last_tick', '2027-01-09 09:57:00' ); update_option( 'olzp_last_ext_cron', '2027-01-09 09:57:00' );
update_option( 'olzp_mobile_state', array( 'status' => 'idle', 'at' => '2027-01-09 09:59:00' ) );
ok( 'ok' === $lvl( 'Ciclo automático funcionando (hace 3 min)' ) && '' === $lvl( 'Sin cron externo' ) && 'ok' === $lvl( 'Teléfono conectado (hace 1 min)' ), 'todo bien: ciclo, cron externo y teléfono' );
update_option( 'olzp_mobile_enrich_pause_until', strtotime( '+2 hours' ) );
ok( 'warn' === $lvl( 'Búsqueda de correos en pausa por verificación' ), 'avisa la pausa por captcha' );
delete_option( 'olzp_mobile_enrich_pause_until' );
update_option( 'olzp_send_paused', 1 );
ok( 'bad' === $lvl( 'Los envíos están en pausa' ), 'avisa si los envíos están en pausa' );
delete_option( 'olzp_send_paused' );
olzp_log( 'IMAP: no se pudo conectar (Authentication failed)', 'error' );
olzp_log( 'Falló el envío a a@b.com: x', 'error' );
olzp_log( 'Falló el envío a c@d.com: x', 'error' );
$c = current( array_filter( olzp_health_checks(), function ( $x ) { return false !== strpos( $x['title'], 'errores en las últimas 24 horas' ); } ) );
ok( $c && false !== strpos( $c['fix'], '2× Falló el envío a c@d.com' ), 'agrupa los errores repetidos' );
$first = olzp_health_checks()[0];
ok( 'bad' === $first['level'], 'lo rojo sale primero' );
ob_start(); olzp_health_box(); $h = ob_get_clean();
ok( false !== strpos( $h, 'Revisión para dejarlo trabajando solo' ) && false !== strpos( $h, 'is-bad' ), 'recuadro en el Panel' );
$wpdb->query( 'DELETE FROM ' . olzp_table( 'log' ) . " WHERE level = 'error'" );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
// 1.13.2: más nichos y todos los datos de la ficha
ok( count( olzp_niches() ) >= 70 && isset( olzp_niches()['bares'], olzp_niches()['lavaderos'], olzp_niches()['celulares'] ), 'más de 70 nichos' );
$secs = array_unique( array_map( function ( $n ) { return $n[0]; }, olzp_niches() ) );
ok( 7 === count( $secs ), 'todos los nichos en los 7 sectores (colores y textos por rubro)' );
$it = olzp_scraper_clean( array( 'nombre' => 'Fogón', 'url_maps' => 'https://www.google.com/maps/place/x/data=!1s0x8e3:0x9f', 'senales' => 'ficha de Google sin reclamar', 'plus_code' => '8XRG+2M', 'menu' => 'https://m.com', 'servicios' => 'Domicilio', 'fotos' => '1250', 'descripcion' => 'Comida típica' ) );
ok( false !== strpos( $it['initial_notes'], 'senales: ficha de Google sin reclamar' ) && false !== strpos( $it['initial_notes'], 'plus_code: 8XRG+2M' ) && false !== strpos( $it['initial_notes'], 'servicios: Domicilio' ) && false !== strpos( $it['initial_notes'], 'fotos: 1250' ), 'guarda los datos nuevos de la ficha' );
