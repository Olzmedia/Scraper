<?php
// 1.11.0: bandeja de respuestas en la app.
global $wpdb;
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' );
require_once OLZP_SRC . '/includes/inbox.php';
$GLOBALS['_now'] = '2026-12-28 09:00:00';
$GLOBALS['_is_admin'] = false;

$raw = "Hola, sí me interesa.\n\n¿Cuánto cuesta una web con tienda?\nGracias,\nAna\n\nEl lun, 28 dic 2026 a las 8:00, Claudio <info@olzmedia.com> escribió:\n> Hola, revisé su web…\n> saludos";
ok( "Hola, sí me interesa.\n\n¿Cuánto cuesta una web con tienda?\nGracias,\nAna" === olzp_reply_body( $raw ), 'respuesta completa sin lo citado y con saltos de línea' );

list( $a ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1110a', 'name' => 'Boutique Ana', 'email' => 'ana@boutique.com', 'phone' => '3175550808', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $a ) );
$wpdb->insert( $qt, array( 'prospect_id' => $a, 'step' => 1, 'subject' => 'Su boutique en Google', 'body' => 'Hola, revisé su web…', 'status' => 'enviado', 'sent_at' => '2026-12-28 08:00:00', 'open_count' => 1, 'created_at' => olzp_now() ) );
$u0 = olzp_inbox_unread();
$sq = (int) get_option( 'olzp_phone_alert_seq' );
olzp_handle_reply( $a, 'ana@boutique.com', 'Re: Su boutique en Google', olzp_clean_reply( $raw ), '', olzp_reply_body( $raw ), 'mid-1' );
ok( $u0 + 1 === olzp_inbox_unread(), 'llega a la bandeja como no leída' );
$al = olzp_phone_alerts_since( $sq );
ok( ! empty( $al[0]['thread'] ), 'el aviso del teléfono abre la conversación' );
olzp_handle_reply( $a, 'ana@boutique.com', 'Re: Su boutique en Google', 'x', '', 'x', 'mid-1' );
ok( 1 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'messages' ) . " WHERE prospect_id = $a" ), 'no se guarda dos veces' );

$l = olzp_inbox_list();
$row = $l['items'][0];
ok( $row['id'] === $a && 1 === $row['unread'] && 0 === strpos( $row['text'], 'Hola, sí me interesa.' ) && '09:00' === $row['when'] && 'Respondió' === $row['status'], 'bandeja: la más reciente arriba, con el texto y sin leer' );
ok( (bool) array_filter( olzp_inbox_list( 'unread' )['items'], function ( $i ) use ( $a ) { return $i['id'] === $a; } ), 'filtro «Sin leer»' );

$th = olzp_inbox_thread( $a );
ok( 2 === count( $th['messages'] ) && 'out' === $th['messages'][0]['dir'] && $th['messages'][0]['auto'] && 1 === $th['messages'][0]['opens'] && 'in' === $th['messages'][1]['dir'] && false !== strpos( $th['messages'][1]['body'], "¿Cuánto cuesta una web con tienda?\nGracias" ), 'conversación: tu correo (abierto) y su respuesta completa' );
ok( 'Re: Su boutique en Google' === $th['subject'] && 4 === count( $th['replies'] ) && 0 === strpos( $th['wa'], 'https://wa.me/573175550808' ), 'conversación: asunto, respuestas rápidas y WhatsApp' );
ok( $u0 === olzp_inbox_unread() && 0 === olzp_inbox_list()['items'][0]['unread'], 'al abrirla queda leída' );

$GLOBALS['_now'] = '2026-12-28 09:30:00';
$GLOBALS['_mails'] = array();
ok( 'Escribe tu respuesta.' === olzp_inbox_send( $a, '  ' ), 'respuesta vacía: error' );
ok( true === olzp_inbox_send( $a, "Hola Ana, con tienda queda en \$4.500.000.\n¿Hablamos?" ), 'le respondes desde la app' );
$m = end( $GLOBALS['_mails'] );
ok( 'ana@boutique.com' === $m['to'] && 'Re: Su boutique en Google' === $m['subj'] && false !== strpos( $m['body'], '4.500.000' ), 'sale por correo en la misma conversación' );
$th = olzp_inbox_thread( $a );
ok( 3 === count( $th['messages'] ) && 'out' === $th['messages'][2]['dir'] && ! $th['messages'][2]['auto'] && 0 === strpos( $th['messages'][2]['body'], 'Hola Ana' ), 'tu respuesta queda en la conversación' );
ok( 0 === strpos( olzp_inbox_list()['items'][0]['text'], 'Tú: Hola Ana' ), 'en la bandeja se ve «Tú: …»' );

// Vuelve a escribir (ya estaba en conversación)
$GLOBALS['_now'] = '2026-12-28 11:00:00';
$sq = (int) get_option( 'olzp_phone_alert_seq' );
ok( true === olzp_inbox_incoming( $a, 'Re: Su boutique', 'Perfecto, ¿cuándo empezamos?', 'mid-2' ) && false === olzp_inbox_incoming( $a, 'Re', 'x', 'mid-2' ), 'nuevo correo de alguien en conversación: a la bandeja (una sola vez)' );
ok( 1 === olzp_inbox_list()['items'][0]['unread'] && ! empty( olzp_phone_alerts_since( $sq )[0]['thread'] ), 'sin leer y con aviso al teléfono' );

// Formulario del diagnóstico
list( $f ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1110f', 'name' => 'Gimnasio Fuerza', 'email' => 'g@fuerza.com' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $f ) );
$fs = olzp_audit_slug( olzp_get_prospect( $f ) );
olzp_audit_contact( $fs, olzp_hash( 'contact' . $fs ), array( 'nombre' => 'Luis', 'contacto' => '3001112233', 'mensaje' => 'Quiero cotizar', 'canal' => 'correo' ) );
$fm = $wpdb->get_row( 'SELECT * FROM ' . olzp_table( 'messages' ) . " WHERE prospect_id = $f", ARRAY_A );
ok( $fm && 'form' === $fm['channel'] && false !== strpos( $fm['body'], "Quiero cotizar\nNombre: Luis" ), 'el formulario del diagnóstico también llega a la bandeja' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
