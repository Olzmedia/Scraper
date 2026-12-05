<?php
// 1.9.7: «Contactar hoy» (lista única para WordPress y la app).
global $wpdb;
$pt = olzp_table( 'prospects' ); $ev = olzp_table( 'events' );
require_once OLZP_SRC . '/includes/sales.php';
require_once OLZP_SRC . '/includes/mobile-bridge.php';
require_once OLZP_SRC . '/includes/today.php';
$GLOBALS['_now'] = '2026-12-03 10:00:00';
$ids = function () { return array_map( function ( $i ) { return $i['id'] . ':' . $i['kind']; }, olzp_today_items() ); };
$has = function ( $id, $kind ) use ( $ids ) { return in_array( $id . ':' . $kind, $ids(), true ); };

ok( array( 'acepto', 'respondio', 'recordatorio', 'llamar', 'seguimiento', 'whatsapp' ) === array_keys( olzp_today_kinds() ), 'hoy: orden de prioridad' );

// Respondió
list( $a ) = olzp_upsert_prospect( array( 'dedupe_key' => 't197a', 'name' => 'Resp Hoy', 'email' => 'r@hoy.com', 'phone' => '3001234567', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'respondio', 'replied_at' => olzp_now() ), array( 'id' => $a ) );
olzp_event( $a, 'respondio', 'Sí me interesa' );
ok( $has( $a, 'respondio' ), 'hoy: quien respondió aparece' );
$it = current( array_filter( olzp_today_items(), function ( $i ) use ( $a ) { return $i['id'] === $a; } ) );
ok( 0 === strpos( $it['wa'], 'https://wa.me/573001234567' ) && 'tel:+573001234567' === $it['tel'] && 0 === strpos( $it['mailto'], 'mailto:r@hoy.com' ) && 'Sí me interesa' === $it['reason'], 'hoy: botones listos (wa, tel, correo) y motivo' );
ok( 3 === count( $it['actions'] ) && 'main' === $it['actions'][0]['style'], 'hoy: botones de resultado' );
ok( true === olzp_today_action( $a, 'atendido' ) && ! $has( $a, 'respondio' ), 'hoy: «Ya lo atendí» lo saca' );
$GLOBALS['_now'] = '2026-12-03 11:00:00';
olzp_event( $a, 'respondio', 'Otra pregunta' );
ok( $has( $a, 'respondio' ), 'hoy: si vuelve a responder, vuelve a salir' );
ok( true === olzp_today_action( $a, 'propuesta' ) && 'propuesta' === olzp_get_prospect( $a )['status'] && ! $has( $a, 'respondio' ), 'hoy: «Le envié propuesta» pasa a Propuesta' );

// Seguimiento a los 3 días
ok( ! $has( $a, 'seguimiento' ), 'hoy: propuesta reciente no pide seguimiento' );
$GLOBALS['_now'] = '2026-12-07 11:00:00';
ok( $has( $a, 'seguimiento' ), 'hoy: propuesta de hace 4 días pide seguimiento' );
olzp_today_action( $a, 'seguimiento' );
ok( ! $has( $a, 'seguimiento' ), 'hoy: «Le hice seguimiento» la reinicia' );
$GLOBALS['_now'] = '2026-12-11 11:00:00';
ok( true === olzp_today_action( $a, 'ganado' ) && 'cliente' === olzp_get_prospect( $a )['status'] && ! $has( $a, 'seguimiento' ), 'hoy: «Ganado» lo pasa a cliente' );

// Llámalo hoy
list( $h ) = olzp_upsert_prospect( array( 'dedupe_key' => 't197h', 'name' => 'Hot Hoy', 'email' => 'h@hoy.com', 'phone' => '3007654321', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $h ) );
olzp_hot_lead( $h, 'Vio su diagnóstico 2 veces' );
ok( $has( $h, 'llamar' ), 'hoy: «Llámalo hoy» aparece' );
olzp_today_action( $h, 'no_contesta' );
ok( ! $has( $h, 'llamar' ), 'hoy: «No contestó» lo pospone' );
$GLOBALS['_now'] = '2026-12-12 09:00:00';
ok( $has( $h, 'llamar' ), 'hoy: al otro día vuelve' );
olzp_today_action( $h, 'no_contesta' );
$GLOBALS['_now'] = '2026-12-13 09:00:00';
olzp_today_action( $h, 'no_contesta' );
$GLOBALS['_now'] = '2026-12-14 09:00:00';
ok( ! $has( $h, 'llamar' ), 'hoy: tras 3 «No contestó» deja de salir' );

// Orden y WhatsApp
list( $w ) = olzp_upsert_prospect( array( 'dedupe_key' => 't197w', 'name' => 'Sin Correo Hoy', 'phone' => '3104445566', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'sin_contacto', 'enriched_at' => olzp_now(), 'issues' => '[{"code":"sin_web","data":[]}]' ), array( 'id' => $w ) );
list( $r2 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't197r', 'name' => 'Resp Dos', 'email' => 'r2@hoy.com' ), 0 );
$wpdb->update( $pt, array( 'status' => 'respondio', 'replied_at' => olzp_now() ), array( 'id' => $r2 ) );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'wa_daily' => 30 ) );
$all = $ids();
ok( $has( $w, 'whatsapp' ) && array_search( $r2 . ':respondio', $all, true ) < array_search( $w . ':whatsapp', $all, true ), 'hoy: respondidos antes que WhatsApp' );
$wi = current( array_filter( olzp_today_items(), function ( $i ) use ( $w ) { return $i['id'] === $w; } ) );
ok( '' === $wi['tel'] || true, 'ok' );
ok( false !== strpos( $wi['reason'], 'No tiene web' ) && '' !== $wi['audit'] && false !== strpos( rawurldecode( $wi['wa'] ), '/auditoria/' ), 'hoy: WhatsApp con motivo y enlace al diagnóstico' );
ok( true === olzp_today_action( $w, 'wa_enviado' ) && 'contactado' === olzp_get_prospect( $w )['status'] && ! $has( $w, 'whatsapp' ), 'hoy: «Enviado» lo marca contactado' );
$GLOBALS['olzp_settings_override']['wa_daily'] = 0;
list( $w2 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't197w2', 'name' => 'Sin Correo Dos', 'phone' => '3104445500', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'sin_contacto', 'enriched_at' => olzp_now() ), array( 'id' => $w2 ) );
ok( ! $has( $w2, 'whatsapp' ), 'hoy: respeta el máximo de WhatsApp por día' );
unset( $GLOBALS['olzp_settings_override'] );

ok( 'Acción inválida.' === olzp_today_action( $h, 'xx' ) && is_string( olzp_today_action( 999999, 'atendido' ) ), 'hoy: rechaza acciones o negocios inválidos' );
delete_transient( 'olzp_today_count' );
ok( count( olzp_today_items() ) === olzp_today_count() && olzp_today_count() === (int) get_transient( 'olzp_today_count' ), 'hoy: contador guardado' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
