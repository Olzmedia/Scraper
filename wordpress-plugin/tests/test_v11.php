<?php
// Pruebas de la versión 1.1: auditoría, avisos y verificación de correos.
global $wpdb;
$GLOBALS['_now'] = '2026-12-07 11:00:00';
$GLOBALS['_opts']['olzp_settings']['mode'] = 'auto';
$GLOBALS['_opts']['olzp_settings']['cta_whatsapp'] = '+57 300 123 4567';
$GLOBALS['_opts']['olzp_settings']['tg_token'] = '123:ABC';
$GLOBALS['_opts']['olzp_settings']['tg_chat'] = '999';

ok( olzp_issue_label( 'no_movil' ) === 'No apta para celular' && olzp_issue_label( 'xyz_raro' ) === 'Xyz raro', 'etiquetas legibles' );

$jpg  = 'data:image/jpeg;base64,' . base64_encode( "\xFF\xD8\xFF\xE0fakejpeg" );
$psi  = array( 'lighthouseResult' => array(
	'categories' => array( 'performance' => array( 'score' => 0.32 ), 'seo' => array( 'score' => 0.6 ), 'accessibility' => array( 'score' => 0.8 ), 'best-practices' => array( 'score' => null ) ),
	'audits' => array(
		'largest-contentful-paint' => array( 'displayValue' => "7,9\xc2\xa0s" ),
		'first-contentful-paint' => array( 'displayValue' => '3,1 s' ),
		'final-screenshot' => array( 'details' => array( 'data' => $jpg ) ),
	),
) );
$parsed = olzp_parse_psi( $psi );
ok( 32 === $parsed['perf'] && 60 === $parsed['seo'] && null === $parsed['bp'] && $parsed['metrics']['Contenido principal visible'] === '7,9 s' && $parsed['shot'] === $jpg, 'interpreta PageSpeed: ' . json_encode( array_diff_key( $parsed, array( 'shot' => 1 ) ) ) );
ok( null === olzp_parse_psi( array() ), 'PageSpeed vacío = null' );

// Auditoría con PageSpeed
$psi_calls = 0;
$GLOBALS['_http'] = array_merge( array(
	'pagespeedonline' => function ( $u ) use ( $psi, &$psi_calls ) { $psi_calls++; return strpos( $u, 'falla.com' ) !== false ? resp( '{"error":{"message":"Lighthouse returned error"}}', 500 ) : resp( json_encode( $psi ) ); },
	'api.telegram.org' => resp( '{"ok":true}' ),
), $GLOBALS['_http'] );

$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't11:1', 'name' => 'Web Lenta Ñandú', 'category' => 'Restaurante', 'city' => 'Cali', 'phone' => '+57 311 000 1111', 'website' => 'https://lenta.com', 'domain' => 'lenta.com', 'email' => 'info@lenta.com', 'status' => 'escaneado', 'score' => 30, 'reviews' => 20, 'issues' => '[{"code":"no_movil","data":[]}]', 'token' => str_repeat( 'k', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$lid = (int) $wpdb->insert_id;
ok( olzp_audit_prospect( $lid ) === true, 'auditoría con PageSpeed' );
$L = olzp_get_prospect( $lid );
$A = json_decode( $L['audit'], true );
$codes = wp_list_pluck( olzp_decode_issues( $L['issues'] ), 'code' );
ok( $A['perf'] === 32 && ! isset( $A['shot'] ) && preg_match( '#/olzp-auditorias/web-lenta-nandu-[a-f0-9]{6}\.jpg$#', $A['shot_url'] ), 'guarda notas y captura como archivo: ' . $A['shot_url'] );
ok( is_file( __DIR__ . '/uploads/olzp-auditorias/' . basename( $A['shot_url'] ) ), 'archivo de captura existe' );
ok( in_array( 'rendimiento_bajo', $codes, true ) && in_array( 'seo_bajo', $codes, true ) && (int) $L['score'] > 30 && $L['audit_at'], 'suma problemas de Google y sube el puntaje: ' . $L['score'] );
olzp_update_prospect( $lid, array( 'audit_at' => null ) );
olzp_audit_prospect( $lid );
$codes2 = wp_list_pluck( olzp_decode_issues( olzp_get_prospect( $lid )['issues'] ), 'code' );
ok( count( array_keys( $codes2, 'rendimiento_bajo', true ) ) === 1, 'rehacer auditoría no duplica problemas' );

// Fallo de PageSpeed: reintenta una vez y luego sigue sin él
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't11:2', 'name' => 'Falla', 'website' => 'https://falla.com', 'domain' => 'falla.com', 'email' => 'a@falla.com', 'status' => 'escaneado', 'score' => 40, 'issues' => '[{"code":"no_movil","data":[]}]', 'token' => str_repeat( 'm', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$fid = (int) $wpdb->insert_id;
olzp_audit_prospect( $fid );
ok( null === olzp_get_prospect( $fid )['audit_at'], 'primer fallo: queda pendiente' );
olzp_audit_prospect( $fid );
ok( null !== olzp_get_prospect( $fid )['audit_at'], 'segundo fallo: sigue sin PageSpeed para no trancar el envío' );

// URL y correo
ok( strpos( olzp_audit_url( $L ), '?olzp_auditoria=web-lenta-nandu-' ) !== false, 'URL sin enlaces permanentes' );
$GLOBALS['_opts']['permalink_structure'] = '/%postname%/';
$aurl = olzp_audit_url( olzp_get_prospect( $lid ) );
ok( preg_match( '#^https://olzmedia.com/auditoria/web-lenta-nandu-[a-f0-9]{6}/$#', $aurl ), 'URL bonita: ' . $aurl );
$msg = olzp_compose( olzp_get_prospect( $lid ), 1 );
ok( strpos( $msg[1], $aurl ) !== false && strpos( $msg[1], 'Google le da 32/100 en velocidad' ) !== false, 'el correo lleva el enlace y la nota de Google' );
$wa = olzp_render_template( olzp_setting( 'wa_template' ), olzp_message_vars( olzp_get_prospect( $lid ) ) );
ok( strpos( $wa, $aurl ) !== false, 'el WhatsApp también lleva el enlace' );

// Página pública
$html = olzp_render_audit_page( olzp_get_prospect( $lid ) );
foreach ( array( 'noindex', 'Web Lenta Ñandú', 'web-lenta-nandu-', '.jpg', 'Velocidad', '>32<', 'Contenido principal visible', 'Google usa esta nota', 'olzp_audit_view', 'data-canal="whatsapp"' ) as $needle ) {
	ok( strpos( $html, $needle ) !== false, "auditoría muestra: $needle" );
}
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't11:3', 'name' => '<script>alert(1)</script> Café', 'category' => 'Café', 'city' => 'Bogotá', 'status' => 'sin_contacto', 'score' => 60, 'issues' => '[{"code":"sin_web","data":[]}]', 'token' => str_repeat( 'n', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$xid  = (int) $wpdb->insert_id;
olzp_audit_due( 5 );
$xh = olzp_render_audit_page( olzp_get_prospect( $xid ) );
ok( strpos( $xh, '<script>alert' ) === false && strpos( $xh, '&lt;script&gt;' ) !== false, 'escapa el nombre (sin XSS)' );
ok( strpos( $xh, 'Así podría verse su web' ) !== false && olzp_get_prospect( $xid )['audit_at'], 'negocio sin web: maqueta y auditoría inmediata (sin PageSpeed)' );
file_put_contents( __DIR__ . '/out-audit.html', $html );
file_put_contents( __DIR__ . '/out-audit-sinweb.html', $xh );

// Visitas y avisos
$slug = olzp_get_prospect( $lid )['audit_slug'];
$GLOBALS['_last_post'] = null;
ok( false === olzp_audit_register_view( $slug, 'mala' ), 'rechaza clave incorrecta' );
$GLOBALS['_is_admin'] = true;
olzp_audit_register_view( $slug, olzp_hash( 'view' . $slug ) );
ok( 0 === (int) olzp_get_prospect( $lid )['audit_views'], 'no cuenta tus propias visitas' );
$GLOBALS['_is_admin'] = false;
olzp_audit_register_view( $slug, olzp_hash( 'view' . $slug ) );
ok( 1 === (int) olzp_get_prospect( $lid )['audit_views'], 'cuenta la visita' );
$tg = $GLOBALS['_last_post'];
ok( $tg && strpos( $tg[0], 'api.telegram.org/bot123%3AABC/sendMessage' ) !== false && $tg[1]['body']['chat_id'] === '999' && strpos( $tg[1]['body']['text'], 'Abrió su diagnóstico: Web Lenta Ñandú' ) !== false && strpos( $tg[1]['body']['text'], 'wa.me/573110001111' ) !== false, 'avisa por Telegram con enlace de WhatsApp al prospecto' );
$GLOBALS['_last_post'] = null;
olzp_audit_register_view( $slug, olzp_hash( 'view' . $slug ) );
ok( 1 === (int) olzp_get_prospect( $lid )['audit_views'] && null === $GLOBALS['_last_post'], 'no duplica visitas en 10 minutos' );
$GLOBALS['_now'] = '2026-12-07 12:00:00';
olzp_audit_register_view( $slug, olzp_hash( 'view' . $slug ) );
ok( 2 === (int) olzp_get_prospect( $lid )['audit_views'] && $GLOBALS['_last_post'] && false !== strpos( $GLOBALS['_last_post'][1]['body']['text'], 'Llámalo hoy' ), 'segunda visita: aviso «Llámalo hoy»' );
$GLOBALS['_now'] = '2026-12-07 13:00:00';
$GLOBALS['_last_post'] = null;
olzp_audit_register_view( $slug, olzp_hash( 'view' . $slug ) );
ok( null === $GLOBALS['_last_post'], 'tercera visita: no repite el aviso' );

$GLOBALS['_last_post'] = null;
ok( false === olzp_notify( 'open', 'x' ) && null === $GLOBALS['_last_post'], 'aviso de apertura apagado por defecto' );
olzp_notify( 'reply', 'Respondió: A & B <x>', array( '«Sí, me interesa»' ) );
ok( strpos( $GLOBALS['_last_post'][1]['body']['text'], '<b>Respondió: A &amp; B &lt;x&gt;</b>' ) !== false, 'escapa HTML en Telegram' );
$GLOBALS['_opts']['olzp_settings']['notify_email'] = 'claudio@olzmedia.com';
$GLOBALS['_mails'] = array();
olzp_notify( 'reply', 'Respondió: Z', array( 'hola' ), 'https://x' );
ok( count( $GLOBALS['_mails'] ) === 1 && $GLOBALS['_mails'][0]['to'] === 'claudio@olzmedia.com', 'aviso también por correo' );
$GLOBALS['_opts']['olzp_settings']['notify_email'] = '';

ok( olzp_clean_reply( "Sí me interesa, llámeme mañana.\n\nSaludos\n\nEl mar, 3 dic 2026 a las 10:00, OLZ Media <c@olzmedia.com> escribió:\n> Hola, equipo" ) === 'Sí me interesa, llámeme mañana. Saludos', 'extracto sin la cita' );
ok( olzp_clean_reply( "On Tue, Dec 3 wrote:\n> x" ) === '', 'respuesta solo con cita = vacío' );
ok( olzp_imap_decode_part( base64_encode( 'Sí señor' ), 3 ) === 'Sí señor' && olzp_imap_decode_part( 'S=C3=AD', 4 ) === 'Sí' && olzp_imap_decode_part( "S\xed", 0, 'ISO-8859-1' ) === 'Sí', 'decodifica base64, quoted-printable y latin1' );

// Verificación de correos
ok( olzp_email_domain_ok( 'x@gmail.com' ) && ! olzp_email_domain_ok( 'x@sinmx.com' ) && ! olzp_email_domain_ok( 'no-es-correo' ), 'verifica MX' );
ok( get_transient( 'olzp_mx_' . md5( 'sinmx.com' ) ) === 'no', 'cachea el resultado por dominio' );
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't11:4', 'name' => 'Sin MX', 'email' => 'info@sinmx.com', 'status' => 'escaneado', 'score' => 70, 'issues' => '[{"code":"sin_web","data":[]}]', 'token' => str_repeat( 'p', 24 ), 'audit_at' => olzp_now(), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$mid = (int) $wpdb->insert_id;
$r = olzp_enqueue_prospect( $mid, true );
ok( is_wp_error( $r ) && 'olzp_bad_email' === $r->get_error_code() && 'correo_invalido' === olzp_get_prospect( $mid )['status'], 'no encola correos sin MX y los marca' );
$GLOBALS['_opts']['olzp_settings']['verify_email'] = 0;
ok( olzp_email_domain_ok( 'x@sinmx.com' ), 'la verificación se puede apagar' );
$GLOBALS['_opts']['olzp_settings']['verify_email'] = 1;

// Escaneo: elige el correo que sí recibe
$GLOBALS['_dns']['dos.com'] = true;
$GLOBALS['_http'] = array_merge( array( 'dos.com' => resp( '<html><head><title>x</title><meta name="viewport" content="w"></head><body>info@sinmx.com ventas@dos.com © 2015</body></html>' ) ), $GLOBALS['_http'] );
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't11:5', 'name' => 'Dos correos', 'website' => 'https://dos.com', 'status' => 'nuevo', 'reviews' => 10, 'issues' => '[]', 'token' => str_repeat( 'q', 24 ), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$did = (int) $wpdb->insert_id;
olzp_scan_prospect( $did );
ok( 'ventas@dos.com' === olzp_get_prospect( $did )['email'], 'el escaneo descarta correos sin MX: ' . olzp_get_prospect( $did )['email'] );
