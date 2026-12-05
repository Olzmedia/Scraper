<?php
// 1.9.9: pantallas de la app (Resumen, Correos, Negocios, Ficha) y pausa de envíos.
global $wpdb;
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' );
require_once OLZP_SRC . '/includes/mobile-app.php';
$GLOBALS['_now'] = '2026-12-21 10:00:00';
$GLOBALS['_is_admin'] = false;

list( $x ) = olzp_upsert_prospect( array( 'dedupe_key' => 't199x', 'name' => 'Óptica Visión Clara', 'email' => 'v@vclara.com', 'phone' => '3125550303', 'country' => 'Colombia', 'city' => 'Neiva', 'category' => 'Óptica' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado', 'contacted_at' => olzp_now() ), array( 'id' => $x ) );
$wpdb->insert( $qt, array( 'prospect_id' => $x, 'step' => 1, 'subject' => 'Su óptica en Google', 'body' => 'Hola', 'status' => 'enviado', 'sent_at' => '2026-12-21 08:30:00', 'open_count' => 2, 'opened_at' => '2026-12-21 09:00:00', 'last_open_at' => '2026-12-21 09:40:00', 'created_at' => olzp_now() ) );
olzp_event( $x, 'enviado', 'Correo inicial' );
olzp_event( $x, 'abierto', 'Abrió el correo' );
$wpdb->insert( $qt, array( 'prospect_id' => $x, 'step' => 2, 'subject' => 'Re: Su óptica en Google', 'body' => 'Hola de nuevo', 'status' => 'aprobado', 'send_after' => '2026-12-24 09:00:00', 'created_at' => olzp_now() ) );

// Resumen
$s = olzp_app_summary();
ok( isset( $s['today'], $s['week'], $s['send'], $s['campaigns'], $s['best'], $s['money'] ) && $s['today']['enviados'] >= 1 && $s['today']['abiertos'] >= 1 && $s['week']['encontrados'] >= 1, 'resumen: hoy y semana con enviados, abiertos y encontrados' );
ok( is_int( $s['send']['sent'] ) && $s['send']['limit'] > 0 && '' !== $s['send']['text'] && '8:00–18:00' === $s['send']['hours'], 'resumen: estado del envío' );
ok( 0 === strpos( $s['money']['pipeline'], '$' ), 'resumen: dinero en juego' );

// Correos
$m = olzp_app_mail();
$sx = array_values( array_filter( $m['sent'], function ( $r ) use ( $x ) { return $r['id'] === $x; } ) );
ok( 1 === count( $sx ) && 2 === $sx[0]['opens'] && 'Hoy 08:30' === $sx[0]['when'], 'correos: enviados hoy con aperturas y hora' );
ok( (bool) array_filter( $m['next'], function ( $r ) use ( $x ) { return $r['id'] === $x && '24/12 09:00' === $r['when']; } ), 'correos: próximos con fecha' );
ok( (bool) array_filter( $m['opens'], function ( $r ) use ( $x ) { return $r['id'] === $x; } ), 'correos: abiertos recientes' );
$m = olzp_app_mail( 'pause' );
ok( $m['send']['paused'] && 'Envíos en pausa.' === $m['msg'] && 0 === strpos( $m['send']['text'], 'En pausa' ), 'pausar envíos' );
$wpdb->update( $qt, array( 'send_after' => '2026-12-21 09:00:00' ), array( 'prospect_id' => $x, 'step' => 2 ) );
$GLOBALS['_now'] = '2026-12-21 10:00:00';
ok( 0 === olzp_send_due(), 'en pausa: el ciclo no envía nada' );
$m = olzp_app_mail( 'resume' );
ok( ! $m['send']['paused'] && ! get_option( 'olzp_send_paused' ), 'reanudar envíos' );
$wpdb->update( $qt, array( 'send_after' => '2026-12-24 09:00:00' ), array( 'prospect_id' => $x, 'step' => 2 ) );

// Negocios
$r = olzp_app_prospects( 'visión' );
ok( 1 === count( $r['items'] ) && $r['items'][0]['id'] === $x && 'Contactado' === $r['items'][0]['status'] && 'Óptica · Neiva' === $r['items'][0]['place'], 'buscar por nombre' );
ok( 1 === count( olzp_app_prospects( 'Neiva', 'contactado' )['items'] ) && 0 === count( olzp_app_prospects( 'Neiva', 'cliente' )['items'] ), 'buscar con filtro de etapa' );
ok( 9 === count( $r['filters'] ) && 'Todos' === $r['filters'][0]['label'] && $r['filters'][0]['n'] > 0, 'filtros con cantidades' );

// Ficha
$f = olzp_app_prospect( $x );
ok( 'Óptica Visión Clara' === $f['name'] && 0 === strpos( $f['wa'], 'https://wa.me/573125550303' ) && 'tel:+573125550303' === $f['tel'] && 2 === count( $f['mails'] ) && 'Abierto 2 veces' === $f['mails'][1]['status'], 'ficha: datos, botones y correos con aperturas' );
ok( count( $f['events'] ) >= 2 && '📬' === $f['events'][0]['icon'] && 5 === count( $f['stages'] ) && 3 === count( $f['packages'] ), 'ficha: historial, etapas y paquetes' );
$f = olzp_app_prospect( $x, 'note', array( 'text' => 'Llamar el lunes' ) );
ok( 'Nota guardada.' === $f['msg'] && 0 === strpos( $f['notes'], '21/12: Llamar el lunes' ) && '📝' === $f['events'][0]['icon'], 'ficha: agregar nota' );
ok( 'Escribe la nota.' === olzp_app_prospect( $x, 'note', array( 'text' => ' ' ) ), 'nota vacía: error' );
$f = olzp_app_prospect( $x, 'move', array( 'stage' => 'negociando', 'value' => '1.800.000' ) );
ok( 'negociando' === $f['key'] && '$1.800.000' === $f['value'] && $f['stages'][2]['on'] && 'cancelado' === $wpdb->get_var( "SELECT status FROM $qt WHERE prospect_id = $x AND step = 2" ), 'ficha: mover a Negociando con valor (cancela correos pendientes)' );
ok( 'Etapa inválida.' === olzp_app_prospect( $x, 'move', array( 'stage' => 'xx' ) ) && 'Acción inválida.' === olzp_app_prospect( $x, 'zz' ) && is_string( olzp_app_prospect( 999999 ) ), 'ficha: errores' );
ok( 1 === count( olzp_app_prospects( 'visión', 'negociando' )['items'] ), 'aparece en Negociando' );

// Rutas registradas
$src = file_get_contents( OLZP_SRC . '/includes/mobile-app.php' );
ok( false !== strpos( $src, "'summary'   => function" ) && false !== strpos( $src, '\'/mobile/\' . $path' ) && false !== strpos( $src, "'olzp_mobile_permission'" ), 'rutas de la app protegidas con la clave del teléfono' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
