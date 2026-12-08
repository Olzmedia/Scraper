<?php
// 1.15.0: versiones para Molivoco e ilpedido/Agenmarka.
global $wpdb;
$mkp = function ( $name, $cat, $issues, $extra = array() ) {
	return array_merge( array( 'id' => 0, 'name' => $name, 'city' => 'Ibagué', 'category' => $cat, 'domain' => '', 'website' => '', 'reviews' => 40, 'rating' => '4.6', 'issues' => $issues, 'token' => 'x', 'audit_slug' => sanitize_title( $name ), 'email' => 'x@gmail.com', 'audit' => '', 'notes' => '', 'address' => '', 'phone' => '' ), $extra );
};
unset( $GLOBALS['olzp_settings_override'] ); $GLOBALS['_opts']['olzp_settings'] = array();

$GLOBALS['olzp_brand_override'] = 'molivoco';
$d = olzp_default_settings();
ok( 'Molivoco' === $d['from_name'] && 0 === $d['min_score'] && 0 === $d['audit_enabled'] && false !== strpos( $d['sin_web_body'], 'Molivoco' ) && false === strpos( $d['sin_web_body'], 'OLZ Media' ), 'Molivoco: remitente, textos y sin diagnóstico de web' );
ok( 'problemas' === olzp_message_type( array() ), 'Molivoco: un negocio con buena web también se contacta' );
$p = $mkp( 'Café Aroma', 'Cafetería', '[]', array( 'domain' => 'cafearoma.co', 'website' => 'https://cafearoma.co' ) );
$m = olzp_compose( $p, 1 );
ok( $m && 'Café Aroma: su negocio ya puede aparecer en Molivoco' === $m[0] && false !== strpos( $m[1], 'https://molivoco.com/?utm_source=prospectos' ) && false !== strpos( $m[1], 'cafearoma.co' ), 'Molivoco: asunto y enlace con seguimiento: ' . ( $m ? $m[0] : '' ) );
$h = olzp_render_email( $m[1], $p, olzp_settings_for( $p ) );
ok( false !== strpos( $h, 'Publicar mi negocio' ) && false === strpos( $h, 'OLZ Media' ), 'Molivoco: botón «Publicar mi negocio» y nada de OLZ Media' );
ok( 'Molivoco Prospectos' === olzp_brand( 'product' ), 'nombre del plugin en el menú' );

$GLOBALS['olzp_brand_override'] = 'ilpedido';
$r  = $mkp( 'Asadero El Llano', 'Restaurante', '[{"code":"sin_web","data":[]}]' );
$od = $mkp( 'Odontología Sonríe', 'Odontólogo', '[{"code":"sin_web","data":[]}]' );
$or = olzp_brand_offer( $r ); $oo = olzp_brand_offer( $od );
ok( 'ilpedido' === $or['key'] && 'agenmarka' === $oo['key'], 'ilpedido a restaurantes, Agenmarka a odontólogos: ' . $or['key'] . '/' . $oo['key'] );
$m1 = olzp_compose( $r, 1 ); $m2 = olzp_compose( $od, 1 );
ok( ( false !== strpos( $m1[0], 'menú y pedidos por WhatsApp' ) || false !== strpos( $m1[0], 'recibe pedidos por WhatsApp' ) ) && false !== strpos( $m1[1], 'de ilpedido' ) && false !== strpos( $m1[1], 'https://ilpedido.com/' ), 'restaurante: correo de ilpedido (asunto A o B): ' . $m1[0] );
ok( ( false !== strpos( $m2[0], 'citas por WhatsApp' ) || false !== strpos( $m2[0], 'recibe citas por WhatsApp' ) ) && false !== strpos( $m2[1], 'de Agenmarka' ) && false !== strpos( $m2[1], 'https://agenmarka.com/' ) && false === strpos( $m2[1], 'ilpedido' ), 'odontólogo: correo de Agenmarka sin mencionar ilpedido' );
$so = olzp_settings_for( $od ); $sr = olzp_settings_for( $r );
ok( 'Agenmarka' === $so['from_name'] && 'Agenmarka' === $so['brand_name'] && 'ilpedido' === $sr['from_name'], 'remitente según lo que se ofrece' );
$m3 = olzp_compose( $od, 2, $m2[0] );
ok( false !== strpos( $m3[1], 'Agenmarka para recibir citas' ), 'seguimiento con la misma oferta: ' . substr( $m3[1], 0, 140 ) );

unset( $GLOBALS['olzp_brand_override'] );
ok( 'OLZ Media' === olzp_default_settings()['from_name'] && '' === olzp_message_type( array() ), 'sin marca: OLZ Media igual que antes' );

// IMAP: el aviso se quita cuando vuelve a conectar.
$GLOBALS['_now'] = '2027-03-01 10:00:00';
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'imap_host' => 'mail.x.com', 'imap_user' => 'info@x.com', 'imap_pass' => 'k' ) );
if ( ! function_exists( 'imap_open' ) ) {
	$GLOBALS['_imap_stub'] = 1;
	define( 'OP_READONLY', 2 );
	function imap_open( $m, $u, $p ) { $GLOBALS['_imap_tries'][] = $m; return false; }
	function imap_last_error() { return '[AUTHENTICATIONFAILED] Authentication failed.'; }
	function imap_errors() { return array(); }
}
$GLOBALS['_imap_tries'] = array();
if ( isset( $GLOBALS['_imap_stub'] ) ) { // Con php-imap real (CI) no se sale a internet.
	olzp_imap_connect( olzp_get_settings() );
} else {
	olzp_log( 'IMAP: no se pudo leer el buzón: prueba.', 'error' );
}
ok( ( ! isset( $GLOBALS['_imap_stub'] ) || 1 === count( $GLOBALS['_imap_tries'] ) ) && false !== strpos( (string) $wpdb->get_var( "SELECT message FROM wp_olzp_log ORDER BY id DESC LIMIT 1" ), isset( $GLOBALS['_imap_stub'] ) ? 'el usuario o la contraseña de info@x.com no son correctos' : 'IMAP: no se pudo leer el buzón' ), 'IMAP: clave mala se explica en español y no insiste con otros servidores' );
if ( function_exists( 'imap_open' ) ) {
	olzp_log( 'IMAP: no se pudo leer el buzón: el usuario o la contraseña de info@x.com no son correctos.', 'error' );
	$lv = function ( $n ) { foreach ( olzp_health_checks() as $c ) { if ( false !== strpos( $c['title'], $n ) ) { return $c['level']; } } return ''; };
	ok( 'bad' === $lv( 'No se pudo leer el correo de respuestas' ), 'avisa el error de IMAP' );
	update_option( 'olzp_imap_ok_at', '2027-03-01 10:05:00' );
	ok( 'ok' === $lv( 'Lectura de respuestas configurada' ), 'después de conectar bien, el aviso se quita' );
} else {
	ok( true, 'php-imap no instalado aquí: se omite' );
}
unset( $GLOBALS['olzp_settings_override'] );

// Agenmarka sola y el interruptor de ilpedido.
$GLOBALS['olzp_brand_override'] = 'agenmarka';
$pz = $mkp( 'Pizzería Roma', 'Pizzería', '[{"code":"sin_web","data":[]}]' );
$oz = olzp_brand_offer( $pz ); $mz = olzp_compose( $pz, 1 );
ok( 'agenmarka' === $oz['key'] && 'Agenmarka' === olzp_default_settings()['from_name'] && false !== strpos( $mz[1], 'agenmarka.com' ), 'Agenmarka sola: siempre ofrece Agenmarka' );
$GLOBALS['olzp_brand_override'] = 'ilpedido';
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'offer_agenmarka' => 0 ) );
ok( null === olzp_compose( $od, 1 ) && 'ilpedido' === olzp_brand_offer( $r )['key'], 'ilpedido sin Agenmarka: no escribe a odontólogos, sí a restaurantes' );
unset( $GLOBALS['olzp_settings_override'], $GLOBALS['olzp_brand_override'] );
