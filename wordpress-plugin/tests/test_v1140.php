<?php
// 1.14.0: más correos encontrados y mejor filtrados.
global $wpdb;
$cf = function ( $email, $key = 0x5a ) { $h = sprintf( '%02x', $key ); foreach ( str_split( $email ) as $c ) { $h .= sprintf( '%02x', ord( $c ) ^ $key ); } return $h; };
ok( 'citas@clinica.co' === olzp_cf_decode( $cf( 'citas@clinica.co' ) ), 'decodifica Cloudflare' );
$e = olzp_extract_emails( '<a href="/cdn-cgi/l/email-protection#' . $cf( 'ventas@negocio.com' ) . '">[email&#160;protected]</a> <span data-cfemail="' . $cf( 'hola@negocio.com', 0x21 ) . '"></span>', 'negocio.com' );
ok( in_array( 'ventas@negocio.com', $e, true ) && in_array( 'hola@negocio.com', $e, true ), 'correos protegidos por Cloudflare: ' . json_encode( $e ) );
$e = olzp_extract_emails( 'Escríbenos: gerencia (arroba) negocio (punto) com · info [at] negocio [dot] com · {"email":"citas@negocio.com"} · ">admin@negocio.com" · reservas&#64;negocio.com', 'negocio.com' );
foreach ( array( 'gerencia@negocio.com', 'info@negocio.com', 'citas@negocio.com', 'admin@negocio.com', 'reservas@negocio.com' ) as $x ) { ok( in_array( $x, $e, true ), 'ofuscado: ' . $x . ' en ' . json_encode( $e ) ); }
$e = olzp_extract_emails( 'Correo: ventas@negocio.comTeléfono 300 · info@negocio.com.coDirección', 'negocio.com' );
ok( in_array( 'ventas@negocio.com', $e, true ) && in_array( 'info@negocio.com.co', $e, true ), 'separa el correo del texto pegado: ' . json_encode( $e ) );
$e = olzp_extract_emails( 'notificacionesjudiciales@negocio.com hojasdevida@negocio.com facturacionelectronica@negocio.com tuemail@gmail.com info@tudominio.com ventas@laempresa.com noreply@negocio.com nombre@empresa.com', 'negocio.com' );
ok( array( 'ventas@laempresa.com' ) === $e, 'descarta judiciales, hojas de vida, facturas y ejemplos; deja los reales: ' . json_encode( $e ) );
$e = olzp_extract_emails( 'soporte@agenciaweb.com privacidad@negocio.com dueno@gmail.com contacto@negocio.com', 'negocio.com' );
ok( 'contacto@negocio.com' === $e[0] && 'privacidad@negocio.com' === $e[1] && 'dueno@gmail.com' === $e[2] && 'soporte@agenciaweb.com' === $e[3], 'orden: del dominio, después Gmail, al final otros dominios: ' . json_encode( $e ) );
ok( olzp_email_is_credit( '<footer>Diseñado por Pixel Studio · hola@pixelstudio.co</footer>', 'hola@pixelstudio.co' ) && ! olzp_email_is_credit( '<p>Escríbenos a hola@clinica.co</p>', 'hola@clinica.co' ), 'reconoce el correo de la agencia que hizo la web' );
$links = olzp_find_contact_links( '<a href="/politica-de-tratamiento-de-datos/">Política de datos</a><a href="/sedes">Nuestras sedes</a><a href="/contactenos">Contáctenos</a><a href="/blog">Blog</a><a href="/doc.pdf">Contacto PDF</a>', 'https://negocio.com/' );
ok( array( 'https://negocio.com/contactenos', 'https://negocio.com/sedes', 'https://negocio.com/politica-de-tratamiento-de-datos/' ) === $links, 'páginas en orden: contacto, sedes, política de datos: ' . json_encode( $links ) );

// Escaneo: el correo está solo en la política de datos.
$GLOBALS['_dns']['clinicadatos.com'] = true; $GLOBALS['_dns']['sinmenu.com'] = true;
$home = '<html><head><title>Clínica Datos</title><meta name="viewport" content="width=device-width"></head><body>Clínica Datos <a href="/politica-de-privacidad/">Política de privacidad</a> © 2019 · Diseñado por Pixel Studio hola@pixelstudio.co</body></html>';
$GLOBALS['_http'] = array_merge( array(
	'clinicadatos.com/politica' => array( 'response' => array( 'code' => 200 ), 'body' => '<p>Responsable: Clínica Datos. Correo: <a href="/cdn-cgi/l/email-protection#' . $cf( 'gerencia@clinicadatos.com' ) . '">x</a></p>' ),
	'clinicadatos.com' => array( 'response' => array( 'code' => 200 ), 'body' => $home ),
	'sinmenu.com/contacto/' => array( 'response' => array( 'code' => 200 ), 'body' => '<p>info (arroba) sinmenu.com</p>' ),
	'sinmenu.com' => array( 'response' => array( 'code' => 200 ), 'body' => '<html><head><title>Sin Menú</title></head><body><div id="app"></div></body></html>' ),
), $GLOBALS['_http'] );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'verify_email' => 0, 'min_score' => 0 ) );
$ids = array();
foreach ( array( 'Clínica Datos' => 'https://clinicadatos.com', 'Sin Menú' => 'https://sinmenu.com' ) as $nm => $w ) {
	list( $ids[ $nm ] ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1140:' . $nm, 'source' => 'gmaps', 'name' => $nm, 'city' => 'Cali', 'website' => $w, 'phone' => '+57 300 114 ' . rand( 1000, 9999 ) ), 0 );
	olzp_scan_prospect( $ids[ $nm ] );
}
$pa = olzp_get_prospect( $ids['Clínica Datos'] ); $pb = olzp_get_prospect( $ids['Sin Menú'] );
ok( 'gerencia@clinicadatos.com' === $pa['email'], 'encuentra el correo en la política de datos y no usa el de la agencia: ' . $pa['email'] );
ok( 'info@sinmenu.com' === $pb['email'], 'web sin menú: prueba /contacto/ y lo encuentra: ' . $pb['email'] );
unset( $GLOBALS['olzp_settings_override'] );

// Búsqueda de correos: 3 intentos distintos, el siguiente a los 3 días.
$pr = array( 'name' => 'Panadería Sol', 'city' => 'Pasto' );
ok( '"Panadería Sol" Pasto correo contacto' === olzp_enrich_query( $pr, 0 ) && false !== strpos( olzp_enrich_query( $pr, 1 ), '"@gmail.com" OR "@hotmail.com"' ) && false !== strpos( olzp_enrich_query( $pr, 2 ), 'facebook OR instagram' ), 'tres búsquedas distintas' );
$pt = olzp_table( 'prospects' );
$wpdb->query( "UPDATE $pt SET enriched_at = '2026-01-01 00:00:00', enrich_tries = 3" );
list( $ps ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1140:sol', 'source' => 'gmaps', 'name' => 'Panadería Sol', 'city' => 'Pasto', 'phone' => '+57 300 114 0001' ), 0 );
$GLOBALS['_now'] = '2027-02-10 10:00:00';
$wpdb->update( $pt, array( 'status' => 'sin_contacto', 'email' => '', 'enriched_at' => '2027-02-09 10:00:00', 'enrich_tries' => 1 ), array( 'id' => $ps ) );
$due = function () use ( $wpdb, $pt ) { return array_map( 'intval', $wpdb->get_col( "SELECT id FROM $pt WHERE " . olzp_enrich_where() ) ); };
ok( ! in_array( $ps, $due(), true ), 'no repite la búsqueda antes de 3 días' );
$GLOBALS['_now'] = '2027-02-13 11:00:00';
ok( array( $ps ) === $due(), 'a los 3 días toca el segundo intento (y no los que ya hicieron 3)' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'serper_key' => '', 'enrich_enabled' => 1 ) );
delete_option( 'olzp_enrich_inbox' ); delete_option( 'olzp_mobile_enrich_pause_until' );
$job = olzp_mobile_next_enrich();
ok( $job && false !== strpos( $job['params']['items'][0]['q'], '"@gmail.com"' ), 'el teléfono hace el segundo intento con otra búsqueda: ' . ( $job ? $job['params']['items'][0]['q'] : '' ) );
olzp_enrich_apply( $ps, array( 'organic' => array() ) );
$pp = olzp_get_prospect( $ps );
ok( 2 === (int) $pp['enrich_tries'] && '2027-02-13 11:00:00' === $pp['enriched_at'], 'cuenta el intento' );
unset( $GLOBALS['olzp_settings_override'] );

// Enfoque: los nichos que traen correos van primero; los que casi no traen, al final.
$ct = olzp_table( 'campaigns' );
$mk = function ( $name ) use ( $wpdb, $ct ) { $wpdb->insert( $ct, array( 'name' => $name, 'keyword' => $name, 'location' => 'Cali', 'created_at' => olzp_now() ) ); return (int) $wpdb->insert_id; };
$cLow = $mk( 'Tiendas de barrio' ); $cNew = $mk( 'Nuevo nicho' ); $cHi = $mk( 'Clínicas dentales' );
for ( $i = 0; $i < 100; $i++ ) { olzp_upsert_prospect( array( 'dedupe_key' => "ylow$i", 'source' => 'movil', 'name' => "Tienda $i", 'city' => 'Cali', 'phone' => '+57 311 000 ' . sprintf( '%04d', $i ), 'email' => $i < 1 ? "t$i@gmail.com" : '' ), $cLow ); }
for ( $i = 0; $i < 50; $i++ ) { olzp_upsert_prospect( array( 'dedupe_key' => "yhi$i", 'source' => 'movil', 'name' => "Clínica $i", 'city' => 'Cali', 'phone' => '+57 312 000 ' . sprintf( '%04d', $i ), 'email' => $i < 12 ? "c$i@clinica$i.com" : '' ), $cHi ); }
$y = olzp_campaign_email_yield();
ok( 100 === $y[ $cLow ][0] && 1 === $y[ $cLow ][1] && 24 === $y[ $cHi ][2], 'mide cuántos traen correo por campaña: ' . json_encode( array( $y[ $cLow ], $y[ $cHi ] ) ) );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'auto_focus' => 1 ) );
$ord = wp_list_pluck( olzp_focus_order( array( array( 'id' => $cLow ), array( 'id' => $cNew ), array( 'id' => $cHi ) ) ), 'id' );
ok( array( $cHi, $cNew, $cLow ) === array_map( 'intval', $ord ), 'orden: la que da correos, la nueva, y al final la que casi no da' );
unset( $GLOBALS['olzp_settings_override'] );

// Contenido: estrellas en el texto y asunto B sin «gratis».
$pr = array( 'id' => 0, 'name' => 'Vet Luna', 'city' => 'Cali', 'category' => 'Veterinaria', 'domain' => '', 'website' => '', 'reviews' => 134, 'rating' => '4.80', 'issues' => '[{"code":"sin_web","data":[]}]', 'token' => 'x', 'audit_slug' => 'vet-luna' );
$v = olzp_message_vars( $pr );
ok( ' (con 4,8 estrellas y 134 reseñas)' === $v['con_resenas'], 'menciona las estrellas: ' . $v['con_resenas'] );
$pr['rating'] = '3.20';
ok( ' (con 134 reseñas)' === olzp_message_vars( $pr )['con_resenas'], 'con menos de 4 estrellas no las menciona' );
$d = olzp_default_templates();
ok( false === stripos( $d['sin_web_body'] . $d['problemas_subject_b'], 'gratis' ) && false === stripos( $d['sin_web_body'], 'sin costo' ), 'sin «gratis» ni «sin costo» en los textos nuevos' );
$GLOBALS['_opts']['olzp_settings'] = array( 'problemas_subject_b' => 'Diagnóstico gratis de {web}', 'sin_web_body' => 'Mi texto propio' );
olzp_upgrade_templates_v5();
ok( '{nombre}: revisé {web} desde el celular' === $GLOBALS['_opts']['olzp_settings']['problemas_subject_b'] && 'Mi texto propio' === $GLOBALS['_opts']['olzp_settings']['sin_web_body'], 'actualiza el asunto B que no editaste y respeta tu texto' );
$GLOBALS['_opts']['olzp_settings'] = array();

// Seguimientos en el mismo hilo del primer correo.
$GLOBALS['_now'] = '2027-02-16 10:00:00';
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'verify_email' => 0, 'mode' => 'auto', 'from_email' => 'info@olzmedia.com', 'mailboxes' => '' ) );
list( $ph ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1140:hilo', 'source' => 'gmaps', 'name' => 'Vet Hilo', 'city' => 'Cali', 'email' => 'vethilo@gmail.com', 'phone' => '+57 300 114 0002' ), 0 );
$wpdb->update( $pt, array( 'status' => 'escaneado', 'issues' => '[{"code":"sin_web","data":[]}]', 'score' => 80 ), array( 'id' => $ph ) );
$q1 = olzp_enqueue_prospect( $ph, true );
$GLOBALS['_mails'] = array();
olzp_send_item( $wpdb->get_row( "SELECT * FROM wp_olzp_queue WHERE id = $q1", ARRAY_A ) );
$q2 = $wpdb->get_row( "SELECT * FROM wp_olzp_queue WHERE prospect_id = $ph AND step = 2", ARRAY_A );
olzp_send_item( $q2 );
$h1 = implode( "\n", $GLOBALS['_mails'][0]['headers'] ); $h2 = implode( "\n", $GLOBALS['_mails'][1]['headers'] );
ok( false === strpos( $h1, 'In-Reply-To' ) && preg_match( '/In-Reply-To: <olzp-' . $q1 . '\.[0-9a-f]{8}@olzmedia\.com>/', $h2 ) && false !== strpos( $h2, 'References: <olzp-' . $q1 ), 'el seguimiento responde al primer correo (mismo hilo): ' . $h2 );
unset( $GLOBALS['olzp_settings_override'] );
