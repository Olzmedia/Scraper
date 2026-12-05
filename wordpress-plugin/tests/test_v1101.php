<?php
// 1.10.1: tus propias visitas al diagnóstico o la propuesta no cuentan.
global $wpdb;
$pt = olzp_table( 'prospects' );
require_once OLZP_SRC . '/includes/owner.php';
$GLOBALS['_now'] = '2026-12-25 10:00:00';
$GLOBALS['_is_admin'] = false;
$_COOKIE = array(); $_GET = array();
delete_option( 'olzp_owner_ips' );
$srv = $_SERVER;

list( $o ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1101', 'name' => 'Pizzería Nápoles', 'email' => 'p@napoles.com', 'phone' => '3145550505', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $o ) );
$slug = olzp_audit_slug( olzp_get_prospect( $o ) );
$k    = olzp_hash( 'view' . $slug );
$views = function () use ( $o ) { return (int) olzp_get_prospect( $o )['audit_views']; };

// El teléfono usa la app desde una IP
$_SERVER['REMOTE_ADDR'] = '181.50.10.20';
olzp_owner_seen();
ok( olzp_is_owner_visit(), 'la IP de tu teléfono queda marcada como tuya' );
ok( true === olzp_audit_register_view( $slug, $k ) || 0 === $views(), 'abrirlo desde tu teléfono…' );
ok( 0 === $views(), '…no cuenta como vista del cliente' );

// El cliente, desde otra IP
$_SERVER['REMOTE_ADDR'] = '190.85.1.2';
ok( ! olzp_is_owner_visit(), 'otra IP: es el cliente' );
olzp_audit_register_view( $slug, $k );
ok( 1 === $views(), 'la vista del cliente sí cuenta' );

// Enlace de la app (?yo=…) y cookie: aunque cambies de red
$GLOBALS['_now'] = '2026-12-25 11:00:00';
$_GET['yo'] = olzp_owner_token();
ok( olzp_is_owner_visit(), 'enlace con ?yo=… desde la app: eres tú' );
olzp_audit_register_view( $slug, $k );
ok( 1 === $views(), 'no cuenta' );
$_GET = array();
$_COOKIE['olzp_yo'] = olzp_owner_token();
ok( olzp_is_owner_visit(), 'con tu cookie: eres tú en cualquier red' );
$_COOKIE['olzp_yo'] = 'falsa';
ok( ! olzp_is_owner_visit(), 'cookie falsa no sirve' );
$_COOKIE = array();
$_GET['yo'] = 'xx';
ok( ! olzp_is_owner_visit(), 'marca falsa no sirve' );
$_GET = array();

// La IP de tu teléfono caduca a las 6 horas (por si la toma otra persona)
$_SERVER['REMOTE_ADDR'] = '181.50.10.20';
$GLOBALS['_now'] = '2026-12-25 16:30:00';
ok( ! olzp_is_owner_visit(), 'IP vieja (más de 6 horas sin usar la app): ya no se asume que eres tú' );

// Enlaces de la app llevan la marca
$it = olzp_today_item( olzp_get_prospect( $o ), 'llamar', '' );
ok( false !== strpos( $it['audit'], 'yo=' . olzp_owner_token() ), 'el botón «Ver su diagnóstico» de la app lleva tu marca' );
ok( false === strpos( rawurldecode( $it['wa'] ), 'yo=' ), 'el enlace que le mandas al cliente por WhatsApp no la lleva' );

// Poner en cero
$wpdb->update( $pt, array( 'audit_views' => 4 ), array( 'id' => $o ) );
olzp_event( $o, 'caliente', 'x' );
$f = olzp_app_prospect( $o, 'reset_views' );
ok( 0 === $f['views'] && 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'events' ) . " WHERE prospect_id = $o AND type IN ('diagnostico','caliente')" ), 'poner las vistas en cero (y quitar «Llámalo hoy»)' );

$_SERVER = $srv; $_COOKIE = array(); $_GET = array();
delete_option( 'olzp_owner_ips' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
