<?php
// 1.9.8: avisos al teléfono, respuestas rápidas y propuesta en un clic.
global $wpdb;
$pt = olzp_table( 'prospects' ); $ev = olzp_table( 'events' );
if ( ! function_exists( 'esc_js' ) ) { function esc_js( $s ) { return addslashes( (string) $s ); } }
require_once OLZP_SRC . '/includes/contact.php';
$GLOBALS['_now'] = '2026-12-20 10:00:00'; $GLOBALS['_is_admin'] = false;
$GLOBALS['olzp_settings_override'] = olzp_get_settings();
$find = function ( $id ) { foreach ( olzp_today_items() as $i ) { if ( $i['id'] === $id ) { return $i; } } return null; };

// Dinero y paquetes
ok( 1500000.0 === olzp_parse_money( '$ 1.500.000' ) && 350.5 === olzp_parse_money( '350,50' ) && 2500.0 === olzp_parse_money( '2,500' ) && 0.0 === olzp_parse_money( 'x' ), 'precios: 1.500.000, 350,50, 2,500' );
$pk = olzp_packages();
ok( 3 === count( $pk ) && 'Web esencial' === $pk[0]['name'] && 1200000.0 === $pk[0]['price'] && count( $pk[0]['items'] ) >= 5, 'paquetes por defecto' );

// Respuestas rápidas
list( $a ) = olzp_upsert_prospect( array( 'dedupe_key' => 't198a', 'name' => 'Spa Aurora', 'email' => 'hola@spaaurora.com', 'phone' => '3115550101', 'country' => 'Colombia', 'city' => 'Ibagué' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $a ) );
$wpdb->insert( olzp_table( 'queue' ), array( 'prospect_id' => $a, 'step' => 1, 'subject' => 'Su web en Google', 'body' => 'x', 'status' => 'enviado', 'sent_at' => olzp_now(), 'created_at' => olzp_now() ) );
$GLOBALS['_mails'] = array();
$seq0 = (int) get_option( 'olzp_phone_alert_seq', 0 );
ok( true === olzp_handle_reply( $a, 'hola@spaaurora.com', 'Re: Su web en Google', '¿Cuánto cuesta?' ), 'respondió' );
$al = olzp_phone_alerts_since( $seq0 );
ok( 1 === count( $al ) && false !== strpos( $al[0]['title'], 'Spa Aurora' ) && false !== strpos( $al[0]['text'], 'Cuánto cuesta' ) && 0 === strpos( $al[0]['wa'], 'https://wa.me/573115550101' ) && 'tel:+573115550101' === $al[0]['tel'], 'aviso al teléfono: respondió, con WhatsApp y llamada' );

ok( array() === olzp_phone_alerts_since( -1 ), 'app recién instalada: no recibe avisos viejos' );
ok( array() === olzp_phone_alerts_since( $seq0 + 1 ), 'no repite avisos ya recibidos' );
$it = $find( $a );
ok( $it && 'respondio' === $it['kind'] && 4 === count( $it['replies'] ) && $it['propose'], 'tarjeta con 4 respuestas rápidas y propuesta' );
$r0 = $it['replies'][0];
ok( 'Precio' === $r0['label'] && false !== strpos( $r0['text'], 'Hola, Spa Aurora' ) && false !== strpos( $r0['text'], '$1.200.000' ) && false === strpos( $r0['text'], '{' ) && 0 === strpos( $r0['wa'], 'https://wa.me/573115550101?text=' ), 'respuesta «Precio» armada: ' . $r0['text'] );
ok( false !== strpos( $it['replies'][1]['text'], 'colabellapetclub.com' ), 'respuesta «Ejemplos» con tu portafolio' );
ok( true === olzp_today_reply( $a, 0 ), 'responder por correo' );
$m = end( $GLOBALS['_mails'] );
ok( 'hola@spaaurora.com' === $m['to'] && 'Re: Su web en Google' === $m['subj'] && false !== strpos( $m['body'], '1.200.000' ), 'correo en la misma conversación (Re: asunto)' );
ok( null === $find( $a ), 'respondida: sale de la lista' );
ok( is_string( olzp_today_reply( $a, 99 ) ), 'respuesta inexistente: error' );

// Propuesta
ok( is_string( olzp_proposal_create( $a, 9 ) ) && is_string( olzp_proposal_create( 999999, 0 ) ), 'propuesta: paquete o negocio inválido' );
$pr = olzp_proposal_create( $a, 1, '2.300.000', 'Incluye el dominio por un año' );

$p  = olzp_get_prospect( $a );
ok( is_array( $pr ) && false !== strpos( $pr['url'], $p['audit_slug'] ) && 0 === strpos( $pr['wa'], 'https://wa.me/573115550101' ) && false !== strpos( rawurldecode( $pr['wa'] ), $pr['url'] ) && 'hola@spaaurora.com' === $pr['email'], 'propuesta creada con enlace y WhatsApp listo' );
ok( 'propuesta' === $p['status'] && 2300000.0 === (float) $p['deal_value'], 'pasa a Propuesta en Ventas con el valor' );
$d = olzp_proposal( $p );
ok( 'Web profesional' === $d['package'] && 2300000.0 === (float) $d['price'] && 'Incluye el dominio por un año' === $d['note'] && '' === $d['accepted'], 'guarda paquete, precio y nota' );
$h = olzp_render_proposal_page( $p );
ok( false !== strpos( $h, 'Web profesional' ) && false !== strpos( $h, '$2.300.000' ) && false !== strpos( $h, 'Acepto, empecemos' ) && false !== strpos( $h, 'Incluye el dominio por un año' ) && false !== strpos( $h, 'olzp_prop_view=' ) && substr_count( $h, '<li>' ) >= 6, 'página de la propuesta' );
file_put_contents( __DIR__ . '/out-propuesta.html', $h );
$GLOBALS['_mails'] = array();
ok( true === olzp_proposal_send_mail( $a ) && 'Propuesta para Spa Aurora' === $GLOBALS['_mails'][0]['subj'] && false !== strpos( $GLOBALS['_mails'][0]['body'], 'Ver la propuesta' ), 'propuesta por correo con botón «Ver la propuesta»' );
ok( null === $find( $a ), 'recién enviada: no pide seguimiento todavía' );

// La abre
$slug = $p['audit_slug'];
ok( false === olzp_proposal_view( $slug, 'malo' ), 'visita con clave falsa no cuenta' );
$seq1 = (int) get_option( 'olzp_phone_alert_seq' );
$GLOBALS['_now'] = '2026-12-20 11:00:00';
ok( true === olzp_proposal_view( $slug, olzp_hash( 'pview' . $slug ) ) && 1 === (int) olzp_get_prospect( $a )['proposal_views'], 'cuenta la visita' );
$al = olzp_phone_alerts_since( $seq1 );
ok( 1 === count( $al ) && false !== strpos( $al[0]['title'], 'Abrió tu propuesta' ), 'aviso al teléfono: abrió la propuesta' );
$it = $find( $a );
ok( $it && 'seguimiento' === $it['kind'] && 0 === strpos( $it['reason'], 'Abrió tu propuesta' ), 'sale de una vez en Seguimiento: ' . ( $it ? $it['reason'] : '' ) );
olzp_proposal_view( $slug, olzp_hash( 'pview' . $slug ) );
ok( 1 === (int) olzp_get_prospect( $a )['proposal_views'], 'no cuenta dos veces en 10 minutos' );
$GLOBALS['_now'] = '2026-12-20 12:00:00';
olzp_proposal_view( $slug, olzp_hash( 'pview' . $slug ) );
ok( 0 === strpos( $find( $a )['reason'], 'Vio tu propuesta 2 veces' ) && false !== strpos( array_slice( olzp_phone_alerts_since( $seq1 ), -1 )[0]['title'], 'Volvió a ver' ), 'segunda vez: «Vio tu propuesta 2 veces» y aviso' );
olzp_today_action( $a, 'seguimiento' );
ok( null === $find( $a ), '«Le hice seguimiento» la saca hasta que la vuelva a ver' );

// La acepta
ok( is_string( olzp_proposal_accept( $slug, 'x' ) ), 'aceptar con clave falsa: error' );
$GLOBALS['_now'] = '2026-12-20 13:00:00';
ok( true === olzp_proposal_accept( $slug, olzp_hash( 'paccept' . $slug ) ) && 'negociando' === olzp_get_prospect( $a )['status'] && '' !== olzp_proposal( olzp_get_prospect( $a ) )['accepted'], 'aceptó: pasa a Negociando' );
ok( true === olzp_proposal_accept( $slug, olzp_hash( 'paccept' . $slug ) ), 'aceptar dos veces no falla' );
$items = olzp_today_items();
ok( $items && $items[0]['id'] === $a && 'acepto' === $items[0]['kind'] && false !== strpos( $items[0]['reason'], 'Web profesional' ), '«¡Aceptó tu propuesta!» queda de primero' );
ok( 1 === count( array_filter( $items, function ( $i ) use ( $a ) { return $i['id'] === $a; } ) ), 'sin repetirlo en Seguimiento' );
ok( false !== strpos( array_slice( olzp_phone_alerts_since( $seq1 ), -1 )[0]['title'], 'Aceptó tu propuesta' ), 'aviso al teléfono: aceptó' );
ok( false !== strpos( olzp_render_proposal_page( olzp_get_prospect( $a ) ), 'class="card cta is-done"' ), 'la página muestra «Gracias» si ya aceptó' );
olzp_today_action( $a, 'ganado' );
ok( 'cliente' === olzp_get_prospect( $a )['status'] && null === $find( $a ), '«Ya empezamos»: cliente' );

// Avisos: llámalo hoy, formulario y caducidad
list( $b ) = olzp_upsert_prospect( array( 'dedupe_key' => 't198b', 'name' => 'Taller Rueda', 'email' => 't@rueda.com', 'phone' => '3115550202', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $b ) );
$s2 = (int) get_option( 'olzp_phone_alert_seq' );
olzp_hot_lead( $b, 'Vio su diagnóstico 2 veces' );
$al = olzp_phone_alerts_since( $s2 );
ok( 1 === count( $al ) && false !== strpos( $al[0]['title'], 'Llámalo hoy: Taller Rueda' ), 'aviso al teléfono: llámalo hoy' );
$GLOBALS['_now'] = '2026-12-20 20:00:00';
ok( array() === olzp_phone_alerts_since( $s2 ), 'avisos de hace más de 6 horas ya no se mandan' );
ok( 'Acción inválida.' === olzp_contact_do( 'xx', array() ) && is_array( olzp_contact_do( 'proposal', array( 'id' => $b, 'package' => 0 ) ) ), 'acciones de contacto' );
unset( $GLOBALS['olzp_settings_override'] );
$GLOBALS['_now'] = '2026-12-03 10:00:00';

// La app recibe los avisos en su consulta de siempre
$GLOBALS['_now'] = '2026-12-20 10:00:00';
$k198 = str_repeat( 'd', 64 ); update_option( 'olzp_mobile_key_hash', hash( 'sha256', $k198 ) );
$sq = (int) get_option( 'olzp_phone_alert_seq' );
$r  = olzp_mobile_control( new FakeReq( array( 'ready' => false ), $k198 ) );
$r  = is_object( $r ) && method_exists( $r, 'get_data' ) ? $r->get_data() : $r;
ok( array() === $r['alerts'] && $sq === $r['alert_seq'], 'app nueva: recibe el número, sin avisos viejos' );
olzp_phone_alert( $b, '🔥 Prueba', 'texto', 'llamar' );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => false, 'alert_seq' => $sq ), $k198 ) );
$r = is_object( $r ) && method_exists( $r, 'get_data' ) ? $r->get_data() : $r;
ok( 1 === count( $r['alerts'] ) && '🔥 Prueba' === $r['alerts'][0]['title'] && $sq + 1 === $r['alert_seq'], 'app: recibe el aviso nuevo en la consulta' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
