<?php
// 1.5: nichos, panel en vivo y revisión.
global $wpdb;
$ni = olzp_niches();
ok( count( $ni ) >= 20, count( $ni ) . ' nichos predefinidos' );
$okn = true;
foreach ( $ni as $k => $v ) {
	if ( 4 !== count( $v ) || count( olzp_campaign_variants( $v[2] ) ) < 2 ) { $okn = false; echo "  nicho mal: $k\n"; }
	foreach ( explode( "\n", $v[3] ) as $tag ) { if ( ! preg_match( '/^[a-z_:]+=[A-Za-z0-9_:\-]+$/', $tag ) ) { $okn = false; echo "  etiqueta mala: $k $tag\n"; } }
	if ( '' === olzp_osm_build_query( $v[3], '', 4.6, -74, 5000 ) ) { $okn = false; }
}
ok( $okn, 'cada nicho trae 2+ búsquedas y etiquetas OSM válidas' );

// Panel en vivo
delete_transient( 'olzp_tick_lock' ); delete_transient( 'olzp_live' );
$GLOBALS['_now'] = '2026-12-09 10:00:00';
update_option( 'olzp_last_tick', '2026-12-09 09:58:00' );
$GLOBALS['_next'] = time() + 170;
$d = olzp_live_payload();
ok( 'espera' === $d['state'] && 'Próximo ciclo en 3 min.' === $d['text'], 'en espera con cuenta regresiva: ' . $d['text'] );
ok( false !== strpos( $d['meta'], 'Enviando en horario' ), 'dice si está en horario de envío: ' . $d['meta'] );
set_transient( 'olzp_tick_lock', time() );
olzp_live( 'enviando', 'Enviando correo inicial a X <x@y.com>' );
$d = olzp_live_payload();
ok( 'trabajando' === $d['state'] && 'Enviando correos' === $d['label'] && false !== strpos( $d['text'], 'x@y.com' ), 'trabajando: ' . $d['label'] . ' · ' . $d['text'] );
delete_transient( 'olzp_tick_lock' );
update_option( 'olzp_last_tick', '2026-12-09 09:00:00' );
ok( 'detenido' === olzp_live_payload()['state'], 'avisa si el motor lleva rato sin correr' );
$GLOBALS['_now'] = '2026-12-12 10:00:00'; // sábado
update_option( 'olzp_last_tick', '2026-12-12 09:59:00' );
ok( false !== strpos( olzp_live_payload()['meta'], 'Fuera del horario de envío' ), 'explica que fuera de horario los correos esperan' );
$GLOBALS['_now'] = '2026-12-09 10:00:00';
olzp_log( 'Prueba A' ); $ida = (int) $wpdb->insert_id; olzp_log( 'Prueba B' );
$d = olzp_live_payload( $ida );
ok( 1 === count( $d['logs'] ) && 'Prueba B' === $d['logs'][0]['message'] && $d['last_id'] > $ida, 'solo trae la actividad nueva' );
$d0 = olzp_live_payload();
ok( isset( $d0['found_today'], $d0['scanned_today'], $d0['sent_today'], $d0['queue_ready'] ) && false !== strpos( $d0['sent_today'], '/' ), 'contadores de hoy' );

// El motor reporta lo que hace
delete_transient( 'olzp_live' );
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't15:1', 'name' => 'Live Test', 'website' => '', 'status' => 'nuevo', 'issues' => '[]', 'token' => str_repeat( 'l', 24 ), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$lid = (int) $wpdb->insert_id;
olzp_scan_prospect( $lid );
$lv = get_transient( 'olzp_live' );
ok( 'diagnosticando' === $lv['stage'] && false !== strpos( $lv['text'], 'Live Test' ), 'al revisar una web lo anuncia' );
ok( false !== strpos( $wpdb->get_var( 'SELECT message FROM wp_olzp_log ORDER BY id DESC LIMIT 1' ), 'Revisado Live Test: sin web' ), 'y lo deja en la actividad' );

// Revisión: errores que antes se reintentaban en cada ciclo
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't15:2', 'name' => 'Correo roto', 'email' => 'no-es-un-correo', 'status' => 'escaneado', 'score' => 99, 'audit_at' => olzp_now(), 'issues' => '[{"code":"sin_web","data":[]}]', 'token' => str_repeat( 'm', 24 ), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$rid = (int) $wpdb->insert_id;
olzp_auto_enqueue( 500 );
ok( 'correo_invalido' === olzp_get_prospect( $rid )['status'], 'correo con formato roto: no se reintenta en cada ciclo' );
