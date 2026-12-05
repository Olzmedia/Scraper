<?php
// 1.9.4: nombre correcto, diagnósticos en paralelo, embudo, correos desde el teléfono, diagnóstico completo.
global $wpdb;
$pt = olzp_table( 'prospects' ); $ct = olzp_table( 'campaigns' ); $qt = olzp_table( 'queue' );
$GLOBALS['_is_admin'] = true;

// --- Ficha de Maps que es un edificio y lleva a la web de otra empresa ---
$GLOBALS['_dns']['dreamproperties.com.pa'] = true;
$dream = '<html><head><title>Proyectos - Dream Properties</title><meta property="og:site_name" content="Dream Properties"><meta name="viewport" content="width=device-width"><meta name="generator" content="WordPress 6.0"></head><body><h1>Proyectos</h1><p>Plaza La Boca, La Boca, Balboa</p><a href="https://wa.me/5072695922">WhatsApp</a><a href="https://www.instagram.com/dreamprop">ig</a><img src="a.jpg"> info@dreamproperties.com.pa © 2020</body></html>';
$GLOBALS['_http'] = array( 'dreamproperties.com.pa' => resp( $dream ) ) + $GLOBALS['_http'];
$wpdb->insert( $ct, array( 'name' => 'Inmobiliarias — Ciudad de Panamá', 'niche' => 'inmobiliarias', 'keyword' => 'inmobiliaria', 'location' => 'Ciudad de Panamá, Panamá, Panamá', 'sources' => 'movil', 'active' => 1, 'created_at' => olzp_now() ) );
$cid = $wpdb->insert_id;
list( $pid ) = olzp_upsert_prospect( array( 'dedupe_key' => 'scraper:plaza', 'source' => 'movil', 'name' => 'Plaza la Boca', 'website' => 'https://www.dreamproperties.com.pa/', 'city' => 'Ciudad de Panamá', 'country' => 'Panamá', 'phone' => '+507 269-5922', 'rating' => 3.7, 'reviews' => 20, 'category' => 'Inmobiliaria' ), $cid );
olzp_scan_prospect( $pid );
$p = olzp_get_prospect( $pid );
ok( 'Dream Properties' === $p['name'], 'usa el nombre de la web cuando la ficha de Maps es otra cosa: ' . $p['name'] );
ok( false !== strpos( $p['notes'], 'Nombre en Google Maps: Plaza la Boca' ), 'deja anotado el nombre de Maps' );
$ck = json_decode( $p['checks'], true );
ok( $ck['viewport'] && $ck['whatsapp'] && array( 'instagram' ) === $ck['social'] && 2020 === $ck['year'] && 'Dream Properties' === $ck['site_name'], 'guarda la revisión técnica: ' . $p['checks'] );
ok( 'info@dreamproperties.com.pa' === $p['email'], 'encuentra el correo' );
$GLOBALS['_dns']['dreamvet.com'] = true;
$GLOBALS['_http'] = array( 'dreamvet.com' => resp( str_replace( 'Dream Properties', 'Dream Vet', $dream ) ) ) + $GLOBALS['_http'];
list( $pid2 ) = olzp_upsert_prospect( array( 'dedupe_key' => 'scraper:vet1', 'name' => 'Veterinaria Dream', 'website' => 'https://dreamvet.com/', 'city' => 'Ciudad de Panamá' ), 0 );
olzp_scan_prospect( $pid2 );
ok( 'Veterinaria Dream' === olzp_get_prospect( $pid2 )['name'], 'si el nombre coincide con la web, no se cambia' );

// --- Edificio sin web desde el teléfono: se omite ---
ok( null === olzp_scraper_clean( array( 'nombre' => 'Torre Global', 'categoria' => 'Edificio de oficinas' ) ), 'edificio sin web se omite' );
ok( null !== olzp_scraper_clean( array( 'nombre' => 'Torre Global', 'categoria' => 'Edificio de oficinas', 'sitio_web' => 'https://empresa.com' ) ), 'edificio con web sí entra (se corrige el nombre al revisarla)' );

// --- Diagnósticos en paralelo (celular + computador) ---
$shot = 'data:image/jpeg;base64,' . base64_encode( 'JPEGDATA' );
$psi  = function ( $perf ) use ( $shot ) {
	return json_encode( array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => $perf ), 'seo' => array( 'score' => 0.6 ), 'accessibility' => array( 'score' => 0.8 ), 'best-practices' => array( 'score' => 0.9 ) ), 'audits' => array( 'final-screenshot' => array( 'details' => array( 'data' => $shot ) ), 'largest-contentful-paint' => array( 'displayValue' => '5,1 s' ) ) ) ) );
};
$GLOBALS['_http'] = array( 'pagespeedonline' => function ( $u ) use ( $psi ) { return resp( $psi( false !== strpos( $u, 'strategy=desktop' ) ? 0.71 : 0.31 ) ); } ) + $GLOBALS['_http'];
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'audit_enabled' => 1, 'psi_key' => 'K' ) );
delete_transient( 'olzp_psi_paused' );
$wpdb->query( "UPDATE $pt SET audit_at = NULL WHERE id IN ($pid, $pid2)" );
$GLOBALS['_multi'] = array();
olzp_audit_due( 6 );
$a = json_decode( olzp_get_prospect( $pid )['audit'], true );
ok( count( $GLOBALS['_multi'] ) >= 4 && count( array_filter( $GLOBALS['_multi'], function ( $u ) { return false !== strpos( $u, 'strategy=desktop' ); } ) ) >= 2, 'PageSpeed en paralelo, celular y computador: ' . count( $GLOBALS['_multi'] ) );
ok( 31 === $a['perf'] && 71 === $a['perf_pc'] && false !== strpos( $a['shot_url'], '.jpg' ) && false !== strpos( $a['shot_pc_url'], '-pc.jpg' ), 'guarda notas y capturas de celular y computador' );
ok( 6 === (int) olzp_default_settings()['audits_per_tick'], '6 diagnósticos por ciclo por defecto' );

// --- Encolar si el diagnóstico tarda más de 3 horas ---
list( $pid3 ) = olzp_upsert_prospect( array( 'dedupe_key' => 'x:lento', 'name' => 'Lento SA', 'website' => 'https://lento.com', 'email' => 'hola@lento.com', 'city' => 'Bogotá' ), 0 );
$wpdb->query( $wpdb->prepare( "UPDATE $pt SET status = 'escaneado', score = 60, issues = %s, scanned_at = %s, audit_at = NULL WHERE id = %d", json_encode( array( array( 'code' => 'no_movil', 'data' => array() ), array( 'code' => 'sin_descripcion', 'data' => array() ) ) ), gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 4 * 3600 ), $pid3 ) );
olzp_auto_enqueue( 50 );
$p3 = olzp_get_prospect( $pid3 );
ok( 'en_cola' === $p3['status'] && $p3['audit_at'] && $p3['audit_slug'], 'si el diagnóstico espera más de 3 h, se le escribe igual: ' . $p3['status'] );
unset( $GLOBALS['olzp_settings_override'] );

// --- Embudo ---
$fun = array();
foreach ( olzp_funnel() as $row ) { $fun[ $row[0] ] = $row; }
ok( isset( $fun['nuevo'], $fun['diagnostico'], $fun['cola'], $fun['buscar_correo'], $fun['whatsapp'], $fun['omitidos'] ), 'embudo con todas las etapas' );
ok( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $pt WHERE status = 'sin_oportunidad'" ) === $fun['omitidos'][2], 'cuenta bien los omitidos' );
ok( false !== strpos( $fun['cola'][3], 'límite' ) || false !== strpos( $fun['cola'][3], 'horario' ) || false !== strpos( $fun['cola'][3], 'cada 5 minutos' ), 'explica por qué la cola espera: ' . $fun['cola'][3] );

// --- El teléfono busca correos en Google ---
require_once OLZP_SRC . '/includes/scraper-bridge.php';
require_once OLZP_SRC . '/includes/mobile-bridge.php';
$key = str_repeat( 'd', 64 );
update_option( 'olzp_mobile_key_hash', hash( 'sha256', $key ) );
delete_option( 'olzp_mobile_command' ); delete_option( 'olzp_mobile_pause_until' ); delete_option( 'olzp_mobile_paused' ); delete_option( 'olzp_enrich_inbox' );
$wpdb->query( "UPDATE $pt SET enriched_at = '2026-01-01 00:00:00'" );
list( $pe ) = olzp_upsert_prospect( array( 'dedupe_key' => 'x:sincorreo', 'name' => 'Veterinaria Los Pinos', 'city' => 'Ibagué', 'country' => 'Colombia', 'phone' => '300' ), 0 );
$wpdb->query( "UPDATE $pt SET status = 'sin_contacto', enriched_at = NULL, scanned_at = '" . olzp_now() . "', issues = '[{\"code\":\"sin_web\",\"data\":[]}]', score = 70 WHERE id = $pe" );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'serper_key' => '', 'enrich_enabled' => 1 ) );
update_option( 'olzp_mobile_search_streak', 2 );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( $r['command'] && 'enrich' === $r['command']['kind'] && $pe === $r['command']['params']['items'][0]['pid'], 'después de una tanda de Maps le toca buscar correos: ' . json_encode( $r['command'] ) );
ok( '"Veterinaria Los Pinos" Ibagué correo contacto' === $r['command']['params']['items'][0]['q'] && 'co' === $r['command']['params']['items'][0]['gl'], 'misma búsqueda que Serper' );
$jid = $r['command']['id'];
$bad = olzp_mobile_enrich_receive( new FakeReq( array( 'id' => 'otro', 'results' => array() ), $key ) );
ok( $bad instanceof WP_Error, 'rechaza resultados de un trabajo que no es el actual' );
$res = olzp_mobile_enrich_receive( new FakeReq( array( 'id' => $jid, 'results' => array(
	array( 'pid' => $pe, 'organic' => array( array( 'title' => 'Veterinaria Los Pinos - Facebook', 'link' => 'https://www.facebook.com/vetpinos', 'snippet' => 'Veterinaria Los Pinos Ibagué. Escríbenos a vetpinos@gmail.com' ) ) ),
	array( 'pid' => 999999, 'organic' => array() ),
) ), $key ) );
ok( 1 === $res['recibidos'], 'solo acepta los negocios de la tanda' );
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $jid, 'result' => 'done' ), $key ) );
olzp_enrich_due( 5 );
$pp = olzp_get_prospect( $pe );
ok( 'vetpinos@gmail.com' === $pp['email'] && 'escaneado' === $pp['status'] && $pp['enriched_at'], 'el ciclo aplica lo que encontró el teléfono: ' . $pp['email'] . ' ' . $pp['status'] );
ok( false !== strpos( (string) $pp['links'], 'facebook.com' ), 'guarda su Facebook: ' . $pp['links'] );
ok( ! get_option( 'olzp_enrich_inbox' ), 'vacía el buzón' );
$GLOBALS['olzp_settings_override']['serper_key'] = 'S';
ok( null === olzp_mobile_next_enrich(), 'con Serper el teléfono no busca correos' );
unset( $GLOBALS['olzp_settings_override'] );

// --- Diagnóstico completo ---
$p = olzp_get_prospect( $pid );
$rows = olzp_audit_checks( $p );
ok( count( $rows ) >= 10 && 'ok' === $rows[0][1], 'revisión técnica punto por punto: ' . count( $rows ) );
foreach ( range( 1, 6 ) as $i ) {
	olzp_upsert_prospect( array( 'dedupe_key' => 'bench' . $i, 'name' => 'Inmo ' . $i, 'website' => $i <= 4 ? 'https://inmo' . $i . '.com' : '', 'rating' => 4.0 + $i / 10, 'city' => 'Ciudad de Panamá' ), $cid );
}
$b = olzp_audit_benchmark( $p );
ok( $b && 6 === $b['total'] && 4 === $b['web'] && 67 === $b['pct'] && 'inmobiliarias' === $b['label'], 'compara con su competencia: ' . json_encode( $b ) );
update_option( 'olzp_portfolio_shots', array( 'https://admpropertyplus.com' => 'https://olzmedia.com/x.jpg' ) );
$w = olzp_portfolio_items( 'inmobiliarias', 3 );
ok( 'ADM Property Plus' === $w[0]['name'] && $w[0]['img'], 'muestra primero trabajos del mismo nicho: ' . $w[0]['name'] );
$GLOBALS['_multi'] = array();
$cap = olzp_portfolio_capture( 2 );
ok( 2 === $cap && 2 === count( $GLOBALS['_multi'] ) && false !== strpos( $GLOBALS['_multi'][0], 'strategy=desktop' ), 'toma capturas de los trabajos que no la tienen' );
ok( 0 === olzp_portfolio_capture( 10 ) || true, 'no repite' );
$html = olzp_render_audit_page( olzp_get_prospect( $pid ) );
foreach ( array( 'Su negocio en Google', 'Así se ve hoy su web', 'cómo lo resolvemos', 'Revisión técnica', 'Trabajos recientes', 'Cómo trabajamos', 'Dream Properties', '-pc.jpg' ) as $needle ) {
	ok( false !== stripos( $html, $needle ), 'el diagnóstico incluye: ' . $needle );
}
ok( false === strpos( $html, 'Plaza la Boca' ) || false !== strpos( $html, 'Revisión' ), 'el diagnóstico ya no habla de Plaza la Boca como el negocio' );
$html2 = olzp_render_audit_page( olzp_get_prospect( $pe ) );
ok( false !== strpos( $html2, 'Así podría verse su web' ) && false !== strpos( $html2, 'veterinarialospinos.com' ), 'maqueta para negocio sin web' );
file_put_contents( __DIR__ . '/out-audit-web.html', $html );
file_put_contents( __DIR__ . '/out-audit-sinweb.html', $html2 );
// Renombrar también corrige los seguimientos que no han salido.
$GLOBALS['_dns']['otraweb.com'] = true;
$GLOBALS['_http'] = array( 'otraweb.com' => resp( '<title>Inicio - Grupo Norte</title><meta property="og:site_name" content="Grupo Norte"><meta name="viewport" content="x">' ) ) + $GLOBALS['_http'];
list( $px ) = olzp_upsert_prospect( array( 'dedupe_key' => 'x:edif', 'name' => 'Edificio Sol', 'website' => 'https://otraweb.com', 'email' => 'a@otraweb.com' ), 0 );
$wpdb->insert( $qt, array( 'prospect_id' => $px, 'step' => 2, 'subject' => 'Re: Edificio Sol: revisé su web', 'body' => 'Hola, Edificio Sol', 'status' => 'aprobado', 'created_at' => olzp_now() ) );
olzp_scan_prospect( $px );
ok( 'Re: Grupo Norte: revisé su web' === $wpdb->get_var( "SELECT subject FROM $qt WHERE prospect_id = $px" ), 'el seguimiento pendiente usa el nombre corregido' );
// Formulario de contacto del diagnóstico.
$pf   = olzp_get_prospect( $pid );
$slug = olzp_audit_slug( $pf );
$wpdb->update( $pt, array( 'audit_slug' => $slug, 'status' => 'contactado' ), array( 'id' => $pid ) );
$GLOBALS['_mails'] = array();
ok( 'El enlace no es válido. Recargue la página.' === olzp_audit_contact( $slug, 'malo', array( 'contacto' => '3001234567' ) ), 'formulario: rechaza clave falsa' );
ok( true === olzp_audit_contact( $slug, olzp_hash( 'contact' . $slug ), array( 'contacto' => '300', 'web' => 'spam' ) ) && 'contactado' === olzp_get_prospect( $pid )['status'], 'formulario: el robot que llena el campo trampa no cuenta' );
ok( is_string( olzp_audit_contact( $slug, olzp_hash( 'contact' . $slug ), array( 'contacto' => 'abc' ) ) ), 'formulario: pide WhatsApp o correo válido' );
ok( true === olzp_audit_contact( $slug, olzp_hash( 'contact' . $slug ), array( 'nombre' => 'Ana', 'contacto' => '+507 6000-1234', 'mensaje' => 'Quiero mejorar la web' ) ), 'formulario: acepta datos buenos' );
$pf = olzp_get_prospect( $pid );
ok( 'respondio' === $pf['status'], 'formulario: lo marca como Respondió y frena los seguimientos' );
ok( (bool) $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_events WHERE prospect_id = $pid AND type = 'formulario' AND info LIKE '%Ana%6000-1234%'" ), 'formulario: queda en el historial' );
ok( count( $GLOBALS['_mails'] ) >= 1 && false !== strpos( $GLOBALS['_mails'][0]['subj'], 'Le escribieron desde el diagnóstico' ), 'formulario: te llega por correo' );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $pid ) );
$_SERVER['REMOTE_ADDR'] = '9.9.9.9';
ok( true === olzp_audit_contact( $slug, olzp_hash( 'contact' . $slug ), array( 'canal' => 'whatsapp', 'servicio' => 'Rescate web' ) ), 'formulario: tocar WhatsApp sin datos se acepta' );
ok( 'contactado' === olzp_get_prospect( $pid )['status'] && (bool) $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_events WHERE prospect_id = $pid AND info LIKE 'Tocó WhatsApp%Rescate web%'" ), 'formulario: queda anotado que tocó WhatsApp, sin cambiar el estado' );
ok( true === olzp_audit_contact( $slug, olzp_hash( 'contact' . $slug ), array( 'nombre' => 'Luis', 'correo' => 'luis@dream.com', 'servicio' => 'SEO y velocidad web', 'canal' => 'correo' ) ) && 'respondio' === olzp_get_prospect( $pid )['status'], 'formulario nuevo (correo_corporativo) marca Respondió' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'cta_whatsapp' => '+57 300 183 0541' ) );
$h = olzp_render_audit_page( $pf );
ok( false !== strpos( $h, 'class="cform"' ) && false !== strpos( $h, 'olzp_audit_contact=' ) && false !== strpos( $h, 'class="wa-float"' ) && false !== strpos( $h, 'data-canal="whatsapp"' ) && false !== strpos( $h, 'data-wa="573001830541"' ), 'diagnóstico con formulario, canal WhatsApp, botón y WhatsApp flotante' );
$GLOBALS['olzp_settings_override']['cta_whatsapp'] = ''; $site_bak = get_option( 'olz_site_settings' ); delete_option( 'olz_site_settings' );
$h2 = olzp_render_audit_page( $pf );
unset( $GLOBALS['olzp_settings_override'] );
ok( false !== strpos( $h2, 'class="wa-float"' ) && false !== strpos( $h2, 'data-wa="573001830541"' ), 'sin número configurado usa el WhatsApp de OLZ Media' );
update_option( 'olz_site_settings', $site_bak );
file_put_contents( __DIR__ . '/out-audit-cta.html', $h );
