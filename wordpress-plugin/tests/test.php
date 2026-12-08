<?php
require __DIR__ . '/wp-stubs.php';

// Red controlada: definidos antes que el plugin (sus guards los respetan).
$GLOBALS['_dns'] = array( 'vieja.com' => true, 'buena.com' => true, 'caida.com' => false );
function olzp_dns_resolves( $d ) { return ! empty( $GLOBALS['_dns'][ $d ] ); }
function olzp_mx_lookup( $d ) { return 'sinmx.com' !== $d; }
function olzp_ssl_days_left( $h ) { return false !== strpos( $h, 'vieja.com' ) ? -3 : 200; }

$P = OLZP_SRC . '/includes/';
foreach ( array( 'brand', 'helpers', 'db', 'locations', 'sources', 'scanner', 'audit', 'design', 'serper', 'excel', 'tracking', 'holidays', 'mailer', 'cron' ) as $f ) { require $P . $f . '.php'; }

$fails = 0; $n = 0;
function ok( $cond, $msg ) { global $fails, $n; $n++; if ( ! $cond ) { $fails++; echo "FALLA: $msg\n"; } }
function resp( $body, $code = 200 ) { return array( 'response' => array( 'code' => $code ), 'body' => $body ); }
global $wpdb;

/* ---------- Funciones puras ---------- */
$e = olzp_extract_emails( '<a href="mailto:Info@Vieja.com?subject=x">x</a> ventas@gmail.com logo@2x.png foo@example.com contacto [at] vieja.com', 'vieja.com' );
ok( $e[0] === 'info@vieja.com', 'prioriza correo del dominio: ' . json_encode( $e ) );
ok( ! in_array( 'foo@example.com', $e, true ), 'filtra example.com' );
ok( in_array( 'ventas@gmail.com', $e, true ), 'incluye gmail' );

ok( olzp_normalize_domain( 'https://WWW.Vieja.com/path' ) === 'vieja.com', 'normaliza dominio' );
ok( olzp_is_social_domain( 'm.facebook.com' ) && ! olzp_is_social_domain( 'notfacebook.com' ), 'detecta redes sociales' );

$old = '<html><head><title>Vieja</title><meta name="generator" content="WordPress 5.2.1"></head><body>© 2019 Vieja. <script src="http://x.com/a.js"></script> <script src="/jquery-1.12.js"></script></body></html>';
$codes = wp_list_pluck( olzp_analyze_html( $old, array( 'https' => true, 'latest_wp' => '6.8.2', 'year' => 2026 ) ), 'code' );
foreach ( array( 'no_movil', 'sin_descripcion', 'wp_desactualizado', 'contenido_viejo', 'contenido_mixto', 'tecnologia_vieja' ) as $c ) { ok( in_array( $c, $codes, true ), "detecta $c" ); }
ok( ! in_array( 'sin_titulo', $codes, true ), 'no marca título si existe' );

$good = '<html><head><title>Ok</title><meta name="viewport" content="width=device-width"><meta name="description" content="Buena web"></head><body>© 2020–2026 Buena</body></html>';
ok( olzp_analyze_html( $good, array( 'https' => true, 'year' => 2026 ) ) === array(), 'web sana sin problemas' );

$parked = olzp_analyze_html( '<html>This domain is for sale! Buy now</html>' );
ok( count( $parked ) === 1 && $parked[0]['code'] === 'dominio_parqueado', 'detecta parqueado' );
ok( in_array( 'errores_php', wp_list_pluck( olzp_analyze_html( '<b>Warning</b>: Undefined variable' ), 'code' ), true ), 'detecta errores PHP' );

$q = olzp_osm_build_query( "amenity=veterinary\nshop=pet\nmal formato!!", '', 4.6, -74.08, 10000 );
ok( strpos( $q, '["amenity"="veterinary"]["name"](around:10000,4.600000,-74.080000)' ) !== false && strpos( $q, 'shop' ) !== false && strpos( $q, 'formato' ) === false, 'query OSM con etiquetas: ' . $q );
ok( strpos( olzp_osm_build_query( '', 'Panadería "x"', 1, 2, 90000 ), '["name"~"Panadería x",i]["name"](around:50000' ) !== false, 'query OSM por nombre y radio máximo' );

$links = olzp_find_contact_links( '<a href="/contacto">Contáctanos</a><a href="https://otro.com/contact">x</a><a href="mailto:a@b.c">contacto</a><a href="nosotros.html">Nosotros</a>', 'https://vieja.com/inicio/index.html' );
ok( $links === array( 'https://vieja.com/contacto', 'https://vieja.com/inicio/nosotros.html' ), 'enlaces de contacto internos: ' . json_encode( $links ) );
ok( olzp_has_contact_form( '<form action="x"><input name="n"><textarea></textarea></form>' ) && ! olzp_has_contact_form( '<form></form><textarea></textarea>' ), 'detecta formulario de contacto' );

ok( olzp_message_type( array( array( 'code' => 'solo_redes' ) ) ) === 'sin_web', 'solo redes = sin web' );
ok( olzp_message_type( array( array( 'code' => 'no_movil' ), array( 'code' => 'ssl_vencido' ) ) ) === 'caida', 'crítico = caída' );
ok( olzp_message_type( array( array( 'code' => 'no_movil' ) ) ) === 'problemas', 'leve = problemas' );
ok( olzp_message_type( array() ) === '', 'sin problemas = sin oportunidad' );
ok( olzp_score_issues( array( array( 'code' => 'sin_web' ) ), 60 ) === 70, 'puntaje con bono por reseñas' );
ok( olzp_score_issues( array(), 100 ) === 0, 'sin problemas = 0 aunque tenga reseñas' );
ok( olzp_issue_text( array( 'code' => 'lenta', 'data' => array( 'seg' => 5.2 ) ) ) === 'Tarda 5.2 segundos en cargar', 'texto con variables' );
ok( olzp_issue_text( array( 'code' => 'dominio_vencido', 'data' => array() ) ) === 'El dominio está vencido', 'texto sin variables limpia placeholder' );
ok( olzp_wa_link( '+57 (300) 123-4567', 'Hola Ñ' ) === 'https://wa.me/573001234567?text=Hola%20%C3%91', 'enlace WhatsApp' );
ok( olzp_wa_link( '123', 'x' ) === '', 'teléfono corto sin enlace' );
ok( olzp_split_location( 'Bogotá, Cundinamarca, Colombia' ) === array( 'Bogotá', 'Colombia' ), 'separa ciudad y país' );

/* ---------- Flujo completo ---------- */
$GLOBALS['_opts']['olzp_settings'] = array( 'google_key' => 'KEY', 'google_monthly_max' => 900, 'from_email' => 'contacto@olzmedia.com', 'per_tick' => 5, 'daily_limit' => 3, 'min_score' => 20 );
$GLOBALS['_opts']['olzp_secret'] = 's3cr3t';

$GLOBALS['_http'] = array(
	'nominatim' => resp( json_encode( array( array( 'lat' => '4.61', 'lon' => '-74.08' ) ) ) ),
	'places.googleapis.com' => resp( json_encode( array(
		'places' => array(
			array( 'id' => 'G1', 'displayName' => array( 'text' => 'Vet Sin Web' ), 'internationalPhoneNumber' => '+57 300 111 2222', 'userRatingCount' => 55, 'formattedAddress' => 'Cra 1', 'addressComponents' => array( array( 'types' => array( 'locality' ), 'longText' => 'Bogotá' ) ) ),
			array( 'id' => 'G2', 'displayName' => array( 'text' => 'Vet Vieja' ), 'websiteUri' => 'http://www.vieja.com/', 'userRatingCount' => 12 ),
			array( 'id' => 'G3', 'displayName' => array( 'text' => 'Vet Cerrada' ), 'businessStatus' => 'CLOSED_PERMANENTLY' ),
			array( 'id' => 'G4', 'displayName' => array( 'text' => 'Vet Buena' ), 'websiteUri' => 'https://buena.com' ),
			array( 'id' => 'G5', 'displayName' => array( 'text' => 'Vet Caída' ), 'websiteUri' => 'https://caida.com' ),
		),
	) ) ),
	'overpass' => resp( json_encode( array( 'elements' => array(
		array( 'type' => 'node', 'id' => 1, 'lat' => 4.6, 'lon' => -74, 'tags' => array( 'name' => 'Veterinaria Sin Web', 'phone' => '300 111 2222', 'email' => 'vet@gmail.com' ) ),
		array( 'type' => 'way', 'id' => 2, 'center' => array( 'lat' => 4.7, 'lon' => -74.1 ), 'tags' => array( 'name' => 'Pet Shop OSM', 'shop' => 'pet', 'contact:email' => 'petosm@hotmail.com' ) ),
	) ) ) ),
	'rdap.org' => resp( '', 404 ),
	'api.wordpress.org' => resp( json_encode( array( 'offers' => array( array( 'version' => '6.8.2' ) ) ) ) ),
	'vieja.com/contacto' => resp( '<p>Escríbanos: info@vieja.com</p><form><textarea></textarea></form>' ),
	'vieja.com' => resp( $old . '<a href="/contacto">Contacto</a>' ),
	'buena.com' => resp( $good ),
);

$wpdb->insert( olzp_table( 'campaigns' ), array( 'name' => 'Vets Bogotá', 'keyword' => 'veterinarias', 'location' => 'Bogotá, Colombia', 'radius_km' => 10, 'sources' => 'google,osm', 'osm_tags' => 'amenity=veterinary', 'created_at' => olzp_now() ) );
$new = olzp_run_campaign( 1 );
ok( $new === 5, "encuentra 5 nuevos (4 Google abiertos + 1 OSM; el duplicado se fusiona): $new" );
$camp = olzp_get_campaign( 1 );
ok( (int) $camp['google_done'] === 1 && (int) $camp['osm_done'] === 1 && (float) $camp['lat'] === 4.61, 'campaña completa y geolocalizada' );
$g1 = $wpdb->get_row( "SELECT * FROM wp_olzp_prospects WHERE dedupe_key = 'google:G1'" );
ok( $g1['email'] === 'vet@gmail.com' && $g1['city'] === 'Bogotá', 'fusiona correo de OSM en el negocio de Google (por teléfono)' );
ok( $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_prospects WHERE name = 'Vet Cerrada'" ) == 0, 'omite negocios cerrados' );
ok( olzp_run_campaign( 1 ) === 0, 'no repite una campaña completa' );

// Diagnóstico
foreach ( $wpdb->get_col( 'SELECT id FROM wp_olzp_prospects' ) as $id ) { olzp_scan_prospect( (int) $id ); }
$rows = array();
foreach ( $wpdb->get_results( 'SELECT * FROM wp_olzp_prospects' ) as $r ) { $rows[ $r['name'] ] = $r; }
$vieja = $rows['Vet Vieja'];
$vcodes = wp_list_pluck( olzp_decode_issues( $vieja['issues'] ), 'code' );
ok( $vieja['email'] === 'info@vieja.com' && $vieja['contact_form'] === 'https://www.vieja.com/contacto', 'encuentra correo y formulario en /contacto: ' . $vieja['email'] . ' ' . $vieja['contact_form'] );
ok( in_array( 'ssl_vencido', $vcodes, true ) && in_array( 'wp_desactualizado', $vcodes, true ), 'vieja: SSL vencido y WP viejo ' . json_encode( $vcodes ) );
ok( $vieja['status'] === 'escaneado' && $vieja['score'] > 50, 'vieja con oportunidad: ' . $vieja['status'] . ' ' . $vieja['score'] );
ok( $rows['Vet Buena']['status'] === 'sin_oportunidad' && (int) $rows['Vet Buena']['score'] === 0, 'web buena: sin oportunidad' );
ok( strpos( $rows['Vet Caída']['issues'], 'dns_fallo' ) !== false && $rows['Vet Caída']['status'] === 'sin_contacto', 'caída sin correo: ' . $rows['Vet Caída']['status'] );
ok( strpos( $rows['Vet Sin Web']['issues'], 'sin_web' ) !== false && $rows['Vet Sin Web']['status'] === 'escaneado', 'sin web con correo de OSM' );

// Encolar y enviar (jueves 10:00 dentro del horario)
ok( olzp_auto_enqueue() === 0, 'espera la auditoría antes de encolar' );
olzp_audit_due( 20 );
$queued = olzp_auto_enqueue();
ok( $queued === 3, "encola 3 (sin web, vieja, pet shop): $queued" );
ok( $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_queue WHERE status = 'aprobado'" ) == 3, 'modo automático = aprobado' );
$msgv = $wpdb->get_row( "SELECT q.* FROM wp_olzp_queue q JOIN wp_olzp_prospects p ON p.id = q.prospect_id WHERE p.name = 'Vet Vieja'" );
ok( strpos( $msgv['subject'], 'vieja.com no está funcionando' ) !== false && strpos( $msgv['body'], '• El certificado de seguridad (SSL) venció' ) !== false, 'redacta correo de web caída con problemas: ' . $msgv['subject'] );

$GLOBALS['_opts']['olzp_settings']['daily_limit'] = 2;
$sent = olzp_send_due();
ok( $sent === 2 && count( $GLOBALS['_mails'] ) === 2, "respeta límite diario: $sent" );
ok( olzp_send_due() === 0, 'no envía más hoy' );
$m0 = $GLOBALS['_mails'][0];
ok( in_array( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $m0['headers'], true ) && strpos( $m0['body'], 'olzp_baja=' ) !== false && strpos( $m0['body'], 'olzp_open=' ) !== false, 'cabeceras de baja, enlace de baja y píxel' );
ok( $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_queue WHERE step = 2 AND status = 'aprobado' AND send_after = '2026-12-06 10:00:00'" ) == 2, 'programa seguimiento a los 3 días' );
ok( $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_prospects WHERE status = 'contactado'" ) == 2, 'marca contactados' );

// Fin de semana: no envía
$GLOBALS['_now'] = '2026-12-05 10:00:00'; // sábado
ok( ! olzp_in_send_window(), 'sábado fuera de horario' );
ok( olzp_send_due() === 0, 'no envía en sábado' );

// Lunes: seguimiento + el pendiente
$GLOBALS['_now'] = '2026-12-07 09:00:00';
$GLOBALS['_mails'] = array();
$GLOBALS['_opts']['olzp_settings']['daily_limit'] = 10;
$sent = olzp_send_due();
$subjects = wp_list_pluck( $GLOBALS['_mails'], 'subj' );
ok( $sent === 3, "lunes envía 2 seguimientos + 1 inicial: $sent" );
ok( count( array_filter( $subjects, function ( $s ) { return 0 === strpos( $s, 'Re: ' ) && false === strpos( $s, 'Re: Re:' ); } ) ) === 2, 'seguimientos con "Re:" una sola vez: ' . json_encode( $subjects ) );

// Respuesta: detiene seguimientos
$pid = (int) $wpdb->get_var( "SELECT id FROM wp_olzp_prospects WHERE name = 'Vet Vieja'" );
olzp_stop_prospect( $pid, 'respondio' );
ok( $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_queue WHERE prospect_id = $pid AND status IN ('pendiente','aprobado')" ) == 0, 'respuesta cancela seguimientos' );
ok( in_array( 'olzp_prospect_replied', wp_list_pluck( $GLOBALS['_actions'], 0 ), true ), 'dispara hook para OLZ CRM' );

// Baja: suprime el correo para siempre
$sid = (int) $wpdb->get_var( "SELECT id FROM wp_olzp_prospects WHERE name = 'Vet Sin Web'" );
olzp_stop_prospect( $sid, 'baja' );
ok( olzp_is_suppressed( 'vet@gmail.com' ), 'correo suprimido tras la baja' );
$wpdb->insert( olzp_table( 'prospects' ), array( 'dedupe_key' => 'manual:1', 'name' => 'Otra sede', 'email' => 'vet@gmail.com', 'status' => 'escaneado', 'score' => 90, 'issues' => '[{"code":"sin_web","data":[]}]', 'token' => 'tttttttttttttttttttttttt', 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$r = olzp_enqueue_prospect( $wpdb->insert_id, true );
ok( is_wp_error( $r ) && $r->get_error_code() === 'olzp_suppressed', 'no vuelve a escribir a quien pidió la baja' );
// Excluido justo antes de enviar
$wpdb->query( "UPDATE wp_olzp_queue SET status='aprobado', send_after='2026-12-01 00:00:00' WHERE prospect_id = $sid" );
$GLOBALS['_mails'] = array();
olzp_send_due();
ok( count( array_filter( $GLOBALS['_mails'], function ( $m ) { return $m['to'] === 'vet@gmail.com'; } ) ) === 0, 'verifica exclusión al momento de enviar' );

// Modo con aprobación y filtro de campaña
$GLOBALS['_opts']['olzp_settings']['mode'] = 'aprobacion';
$wpdb->update( 'wp_olzp_campaigns', array( 'target' => 'sin_web' ), array( 'id' => 1 ) );
$wpdb->insert( olzp_table( 'prospects' ), array( 'campaign_id' => 1, 'dedupe_key' => 'manual:2', 'name' => 'Con problemas', 'email' => 'x@probl.com', 'status' => 'escaneado', 'score' => 50, 'issues' => '[{"code":"no_movil","data":[]}]', 'token' => 'uuuuuuuuuuuuuuuuuuuuuuuu', 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$id2 = $wpdb->insert_id;
ok( is_wp_error( olzp_enqueue_prospect( $id2 ) ), 'campaña "solo sin web" filtra webs con problemas' );
$wpdb->insert( olzp_table( 'prospects' ), array( 'campaign_id' => 1, 'dedupe_key' => 'manual:3', 'name' => 'Nuevo sin web', 'email' => 'y@nuevo.com', 'status' => 'escaneado', 'score' => 60, 'issues' => '[{"code":"sin_web","data":[]}]', 'token' => 'vvvvvvvvvvvvvvvvvvvvvvvv', 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$qid = olzp_enqueue_prospect( $wpdb->insert_id );
ok( ! is_wp_error( $qid ) && $wpdb->get_var( "SELECT status FROM wp_olzp_queue WHERE id = $qid" ) === 'pendiente', 'modo aprobación deja el correo pendiente' );

// Ciclo completo con candado
$GLOBALS['_trans']['olzp_tick_lock'] = 1;
olzp_tick();
ok( ! get_option( 'olzp_last_tick' ), 'respeta el candado entre ciclos' );
unset( $GLOBALS['_trans']['olzp_tick_lock'] );
olzp_tick();
ok( (bool) get_option( 'olzp_last_tick' ) && ! get_transient( 'olzp_tick_lock' ), 'ciclo completo corre y libera el candado' );

require __DIR__ . "/test_v11.php";
require __DIR__ . "/test_v12.php";
require __DIR__ . "/test_v13.php";
require __DIR__ . "/test_v14.php";
require __DIR__ . "/test_v141.php";
require __DIR__ . "/test_v15.php";
require __DIR__ . "/test_v16.php";
require __DIR__ . "/test_v17.php";
require __DIR__ . "/test_v171.php";
require __DIR__ . "/test_v161.php";
require __DIR__ . "/test_v193.php";
require __DIR__ . "/test_v194.php";
require __DIR__ . "/test_v195.php";
require __DIR__ . "/test_v196.php";
require __DIR__ . "/test_v197.php";
require __DIR__ . "/test_v198.php";
require __DIR__ . "/test_v199.php";
require __DIR__ . "/test_v1100.php";
require __DIR__ . "/test_v1101.php";
require __DIR__ . "/test_v1102.php";
require __DIR__ . "/test_v1110.php";
require __DIR__ . "/test_v1111.php";
require __DIR__ . "/test_v1112.php";
require __DIR__ . "/test_v1130.php";
require __DIR__ . "/test_v1131.php";
require __DIR__ . "/test_v1133.php";
require __DIR__ . "/test_v1134.php";
require __DIR__ . "/test_v1140.php";
require __DIR__ . "/test_v1150.php";
require __DIR__ . "/test_v1153.php";
echo "\n$n pruebas, $fails fallas\n";
exit( $fails ? 1 : 0 );
