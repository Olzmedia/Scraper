<?php
// 1.10.2: listas detrás de cada número y WhatsApp enviados (con deshacer).
global $wpdb;
$pt = olzp_table( 'prospects' );
$GLOBALS['_now'] = '2026-12-26 10:00:00';
$GLOBALS['_is_admin'] = false;

list( $w ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1102w', 'name' => 'Lavandería Burbuja', 'phone' => '3165550606', 'country' => 'Colombia', 'city' => 'Pereira', 'category' => 'Lavandería' ), 0 );
$wpdb->update( $pt, array( 'status' => 'sin_contacto', 'enriched_at' => olzp_now() ), array( 'id' => $w ) );
olzp_today_action( $w, 'wa_enviado' );
olzp_wa_log( $w, 'otra vez' );
ok( 'contactado' === olzp_get_prospect( $w )['status'] && 1 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'events' ) . " WHERE prospect_id = $w AND type = 'whatsapp'" ), 'WhatsApp: se marca una sola vez por día' );
$m = olzp_app_metric( 'whatsapp', 'today' );
$row = current( array_filter( $m['items'], function ( $i ) use ( $w ) { return $i['id'] === $w; } ) );
ok( 'WhatsApp enviados' === $m['title'] && 'Hoy' === $m['period'] && $row && '10:00' === $row['when'] && $row['undo'] && 'Lavandería · Pereira' === $row['place'], 'lista «WhatsApp enviados» de hoy con hora y deshacer' );
ok( true === olzp_wa_undo( $w ) && 'sin_contacto' === olzp_get_prospect( $w )['status'], 'deshacer: vuelve a la lista de WhatsApp' );
ok( ! array_filter( olzp_app_metric( 'whatsapp', 'today' )['items'], function ( $i ) use ( $w ) { return $i['id'] === $w; } ), 'y sale de «enviados»' );
ok( (bool) array_filter( olzp_wa_candidates( 100 ), function ( $c ) use ( $w ) { return (int) $c['id'] === $w; } ), 'vuelve a salir en «Primer mensaje por WhatsApp»' );
ok( is_string( olzp_wa_undo( $w ) ), 'nada que deshacer: error' );

// Si ya tenía correos enviados, deshacer no lo devuelve a «sin correo»
list( $e ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1102e', 'name' => 'Estética Brillo', 'email' => 'b@brillo.com', 'phone' => '3165550707', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $e ) );
$wpdb->insert( olzp_table( 'queue' ), array( 'prospect_id' => $e, 'step' => 1, 'subject' => 'Hola', 'body' => 'x', 'status' => 'enviado', 'sent_at' => olzp_now(), 'open_count' => 1, 'created_at' => olzp_now() ) );
olzp_event( $e, 'abierto', 'Abrió el correo' );
olzp_contact_do( 'wa_log', array( 'id' => $e, 'why' => 'Llámalo hoy' ) );
olzp_wa_undo( $e );
ok( 'contactado' === olzp_get_prospect( $e )['status'], 'deshacer con correos enviados: sigue contactado' );

// Otras listas
$GLOBALS['_now'] = '2026-12-27 09:00:00';
$y = olzp_app_metric( 'abiertos', 'yesterday' );
ok( 'Ayer' === $y['period'] && (bool) array_filter( $y['items'], function ( $i ) use ( $e ) { return $i['id'] === $e && '26/12 10:00' === $i['when'] && 'Abrió el correo' === $i['info']; } ), 'ayer: quién abrió el correo' );
ok( ! array_filter( olzp_app_metric( 'abiertos', 'today' )['items'], function ( $i ) use ( $e ) { return $i['id'] === $e; } ), 'hoy: todavía no' );
ok( (bool) array_filter( olzp_app_metric( 'encontrados', 'week' )['items'], function ( $i ) use ( $e ) { return $i['id'] === $e; } ), '7 días: negocios nuevos' );
ok( 9 === count( olzp_app_metrics() ) && 'Lista inválida.' === olzp_app_metric( 'xx' ), 'todas las listas del Resumen' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
