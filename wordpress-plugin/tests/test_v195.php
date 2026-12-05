<?php
// 1.9.5: hasta 200 al día con calentamiento y envíos repartidos.
global $wpdb;
$ev = olzp_table( 'events' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'daily_limit' => 200, 'warmup' => 1, 'per_tick' => 6, 'window_start' => 8, 'window_end' => 18 ) );
delete_option( 'olzp_warmup' );
ok( 40 === olzp_daily_limit(), 'calentamiento: el primer día 40' );
update_option( 'olzp_warmup', array( 'start' => gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - 3 * DAY_IN_SECONDS ), 'checked' => current_time( 'Y-m-d' ) ) );
ok( 100 === olzp_daily_limit(), 'calentamiento: a los 3 días 100' );
update_option( 'olzp_warmup', array( 'start' => '2026-01-01', 'checked' => current_time( 'Y-m-d' ) ) );
ok( 200 === olzp_daily_limit(), 'calentamiento: llega a la meta de 200 y no la pasa' );
// Muchos rebotes: vuelve a empezar.
$wpdb->query( "DELETE FROM $ev WHERE type IN ('enviado','rebote')" );
for ( $i = 0; $i < 40; $i++ ) { $wpdb->insert( $ev, array( 'prospect_id' => 1, 'type' => 'enviado', 'created_at' => olzp_now() ) ); }
for ( $i = 0; $i < 4; $i++ ) { $wpdb->insert( $ev, array( 'prospect_id' => 1, 'type' => 'rebote', 'created_at' => olzp_now() ) ); }
update_option( 'olzp_warmup', array( 'start' => '2026-01-01', 'checked' => '' ) );
ok( 40 === olzp_daily_limit(), 'si rebota más del 5 %, vuelve a 40' );
ok( (bool) $wpdb->get_var( "SELECT COUNT(*) FROM " . olzp_table( 'log' ) . " WHERE message LIKE 'Rebotaron 4 de 40%'" ), 'lo avisa en la actividad' );
$GLOBALS['olzp_settings_override']['warmup'] = 0;
ok( 200 === olzp_daily_limit(), 'sin calentamiento usa la meta directo' );
// Reparto: a las 10:00 quedan 8 h = 96 ciclos; 200 → 3 por ciclo (con margen), no 6 de golpe.
$GLOBALS['_now'] = '2026-12-03 10:00:00';
$qt = olzp_table( 'queue' ); $pt = olzp_table( 'prospects' );
$wpdb->query( "UPDATE $qt SET status = 'enviado', sent_at = '2026-11-01 00:00:00' WHERE status IN ('aprobado','pendiente')" );
for ( $i = 0; $i < 10; $i++ ) {
	list( $id ) = olzp_upsert_prospect( array( 'dedupe_key' => 'rep' . $i, 'name' => 'Rep ' . $i, 'email' => 'r' . $i . '@rep' . $i . '.com', 'website' => 'https://rep' . $i . '.com' ), 0 );
	$wpdb->insert( $qt, array( 'prospect_id' => $id, 'step' => 1, 'subject' => 'Hola', 'body' => 'Hola', 'status' => 'aprobado', 'send_after' => '2026-12-01 00:00:00', 'created_at' => olzp_now() ) );
}
$before = olzp_sent_today();
$sd = olzp_send_due();
ok( $sd >= 2 && $sd <= 4, 'reparte en el día: ' . $sd . ' en este ciclo (no los 6)' );
$GLOBALS['_now'] = '2026-12-03 17:50:00';
$n2 = olzp_send_due();
ok( 6 === $n2 || $n2 === 10 - $sd, 'al final del horario sube al máximo por ciclo: ' . $n2 );
unset( $GLOBALS['olzp_settings_override'] );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
update_option( 'olzp_mobile_pause_until', time() + 3600 );
update_option( 'olzp_enrich_inbox', array( 5 => array() ) );
olzp_reset_all( array( 'data' => true, 'campaigns' => true ) );
ok( ! get_option( 'olzp_mobile_pause_until' ) && ! get_option( 'olzp_enrich_inbox' ), 'empezar de cero quita la pausa del teléfono' );
// Captcha al buscar correos: solo pausa los correos; resolverlo en la app quita la pausa.
require_once OLZP_SRC . '/includes/mobile-bridge.php';
$key = str_repeat( 'e', 64 ); update_option( 'olzp_mobile_key_hash', hash( 'sha256', $key ) );
delete_option( 'olzp_mobile_pause_until' ); delete_option( 'olzp_mobile_enrich_pause_until' );
update_option( 'olzp_mobile_command', array( 'id' => str_repeat( '1', 32 ), 'kind' => 'enrich', 'state' => 'running', 'pids' => array( 1 ), 'start' => 0, 'count' => 1, 'total' => 1 ) );
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => str_repeat( '1', 32 ), 'result' => 'blocked' ), $key ) );
ok( (int) get_option( 'olzp_mobile_enrich_pause_until' ) > time() + 20000 && ! get_option( 'olzp_mobile_pause_until' ), 'captcha buscando correos: pausa 6 h solo los correos, Maps sigue' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'serper_key' => '', 'enrich_enabled' => 1 ) );
ok( null === olzp_mobile_next_enrich(), 'en pausa no asigna búsquedas de correos' );
olzp_mobile_control( new FakeReq( array( 'ready' => true, 'unblocked' => true ), $key ) );
ok( ! get_option( 'olzp_mobile_enrich_pause_until' ) && ! get_option( 'olzp_mobile_pause_until' ), '«Ya la resolví» en la app quita la pausa' );
unset( $GLOBALS['olzp_settings_override'] );
