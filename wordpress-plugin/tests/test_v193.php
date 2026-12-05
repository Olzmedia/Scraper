<?php
// 1.9.3: teléfono Android como fuente de campañas.
require_once OLZP_SRC . '/includes/scraper-bridge.php';
require_once OLZP_SRC . '/includes/mobile-bridge.php';
global $wpdb;
$GLOBALS['_http']['nominatim.openstreetmap.org'] = resp( json_encode( array( array( 'lat' => '4.4389', 'lon' => '-75.2322' ) ) ) );
$ct = olzp_table( 'campaigns' ); $pt = olzp_table( 'prospects' );
$wpdb->insert( $ct, array( 'name' => 'Veterinarias — Ibagué, Tolima, Colombia', 'niche' => 'veterinarias', 'keyword' => 'veterinaria, pet shop', 'location' => 'Ibagué, Tolima, Colombia', 'radius_km' => 5, 'step_km' => 3, 'grid' => 1, 'sources' => 'movil', 'active' => 1, 'created_at' => olzp_now() ) );
$cid = $wpdb->insert_id;
$c = olzp_get_campaign( $cid );
ok( olzp_mobile_campaign_pending( $c ) && ! olzp_campaign_pending( $c ), 'campaña solo-teléfono: pendiente para el teléfono, no para el cron' );

$key = str_repeat( 'b', 64 );
update_option( 'olzp_mobile_key_hash', hash( 'sha256', $key ) );
ok( true === olzp_mobile_permission( new FakeReq( array(), $key ) ), 'clave válida' );
$GLOBALS['_ssl'] = false;
ok( olzp_mobile_permission( new FakeReq( array(), $key ) ) instanceof WP_Error, 'sin HTTPS se rechaza' );
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
ok( true === olzp_mobile_permission( new FakeReq( array(), $key ) ), 'HTTPS detrás de proxy/Cloudflare se acepta' );
unset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ); $GLOBALS['_ssl'] = true;

delete_option( 'olzp_mobile_command' );
$r   = olzp_mobile_control( new FakeReq( array( 'ready' => true, 'status' => 'Listo', 'app' => '1.0' ), $key ) );
$cmd = $r['command'];
ok( $cmd && 'search' === $cmd['kind'] && preg_match( '/^[a-f0-9]{32}$/', $cmd['id'] ), 'asigna búsqueda automática: ' . json_encode( $r ) );
$c = olzp_get_campaign( $cid );
ok( ! empty( $c['lat'] ) && ! empty( $c['lng'] ), 'ubica la campaña en el mapa' );
$total = count( olzp_campaign_combos( $c ) );
ok( 6 === count( $cmd['params']['items'] ) && $total > 6, 'manda tandas de 6 búsquedas (total ' . $total . ')' );
ok( 'Ibagué' === $cmd['params']['city'] && 'Colombia' === $cmd['params']['country'] && 120 === $cmd['params']['per_query'], 'ciudad, país y negocios por búsqueda' );
ok( 15 === $cmd['params']['items'][0]['zoom'] && 'veterinaria' === $cmd['params']['items'][0]['q'], 'zoom por celda de 3 km y término' );
$r2 = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( 'interrumpido' !== get_option( 'olzp_mobile_command' )['state'] || $r2['command'], 'ready mientras trabaja: se considera reinicio' );
// Volver al trabajo original para seguir la prueba.
$job = get_option( 'olzp_mobile_command' ); $id = $job['id'];
ok( 0 === (int) $job['start'], 'la nueva tanda arranca desde el avance guardado (0)' );

// Importación ligada a la campaña.
$rows = array(
	array( 'nombre' => 'Vet Los Pinos', 'telefono' => '+57 300 1234567', 'sitio_web' => 'https://vetpinos.com', 'direccion' => 'Cra 5 #10', 'calificacion' => '4,6', 'resenas' => '1.234', 'url_maps' => 'https://www.google.com/maps/place/Vet+Los+Pinos/data=!1?hl=es', 'coordenadas' => '4.44,-75.23', 'ciudad' => 'Ibagué', 'pais' => 'Colombia', 'horario' => 'Abierto 8–6', 'fuente' => 'google_maps_app', 'categoria' => 'Veterinaria' ),
	array( 'nombre' => 'Pet Shop Sin Web', 'telefono' => '3009998877', 'url_maps' => 'https://www.google.com/maps/place/PetShop', 'ciudad' => 'Ibagué', 'pais' => 'Colombia', 'fuente' => 'google_maps_app' ),
	array( 'nombre' => '', 'telefono' => '1' ),
);
$res = olzp_mobile_receive( new FakeReq( array( 'authorized' => true, 'campaign_id' => $cid, 'rows' => $rows ), $key ) );
ok( 2 === $res['nuevos'] && 1 === $res['omitidos'], 'importa 2 y omite la fila sin nombre: ' . json_encode( $res ) );
$p = $wpdb->get_row( "SELECT * FROM $pt WHERE name = 'Vet Los Pinos'", ARRAY_A );
ok( 'nuevo' === $p['status'] && 'movil' === $p['source'] && (int) $p['campaign_id'] === $cid, 'entra como Nuevo, fuente teléfono y con su campaña (sigue solo)' );
ok( 1234 === (int) $p['reviews'] && abs( $p['rating'] - 4.6 ) < 0.01 && 'vetpinos.com' === $p['domain'], 'reseñas 1.234, calificación 4,6 y dominio' );
ok( false !== strpos( (string) $p['notes'], 'horario: Abierto' ), 'guarda horario y enlace de Maps en notas' );
ok( 2 === (int) olzp_get_campaign( $cid )['found'], 'suma encontrados a la campaña' );
$res = olzp_mobile_receive( new FakeReq( array( 'authorized' => true, 'campaign_id' => $cid, 'rows' => array( array_merge( $rows[0], array( 'url_maps' => 'https://www.google.com/maps/place/Vet+Los+Pinos/data=!1?hl=en' ) ) ) ), $key ) );
ok( 1 === $res['duplicados'] && 0 === $res['nuevos'], 'mismo negocio con otro parámetro en el enlace no se duplica' );

// Avance y cierre de tanda.
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $id, 'progress' => 3, 'found' => 2, 'status' => 'Buscando veterinaria' ), $key ) );
ok( 3 === (int) olzp_mobile_cursor( $cid )['i'], 'guarda el avance dentro de la tanda' );
ok( false !== strpos( olzp_mobile_summary(), 'Buscando veterinaria' ), 'el panel muestra lo que hace el teléfono' );
$live = olzp_live_payload();
ok( false !== strpos( $live['meta'], 'Teléfono:' ), 'el panel en vivo incluye el teléfono' );
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $id, 'result' => 'done', 'progress' => 6 ), $key ) );
ok( 6 === (int) olzp_mobile_cursor( $cid )['i'] && 'done' === get_option( 'olzp_mobile_command' )['state'], 'tanda terminada avanza a 6' );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( 6 === $r['command']['params']['items'][0]['i'], 'la siguiente tanda empieza en 6' );
$id = $r['command']['id'];

// Reinicio del teléfono a mitad de tanda.
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $id, 'progress' => 2 ), $key ) );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( 8 === $r['command']['params']['items'][0]['i'], 'si el teléfono se reinicia, sigue desde la búsqueda 8' );
$id = $r['command']['id'];

// Captcha: pausa de 2 horas.
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $id, 'result' => 'blocked', 'status' => 'Google pidió verificación' ), $key ) );
ok( (int) get_option( 'olzp_mobile_pause_until' ) > time() + 7000, 'captcha: pausa 2 horas' );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( null === $r['command'], 'en pausa no recibe trabajo' );
ok( false !== strpos( olzp_mobile_summary(), 'captcha' ), 'el panel avisa la pausa por captcha' );
olzp_mobile_admin_command( 'resume' );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( $r['command'] && 8 === $r['command']['params']['items'][0]['i'], 'reanudar: retoma la misma tanda' );
$id = $r['command']['id'];

// Detener desde WordPress.
olzp_mobile_admin_command( 'pause' );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $id ), $key ) );
ok( $r['stop'] === $id, 'pausar detiene la tanda en curso' );
olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $id, 'result' => 'stopped' ), $key ) );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( null === $r['command'], 'pausado no recibe trabajo' );
olzp_mobile_admin_command( 'resume' );

// Tres errores seguidos: se salta la tanda.
for ( $k = 0; $k < 3; $k++ ) {
	$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
	olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $r['command']['id'], 'result' => 'error', 'status' => 'falló' ), $key ) );
}
ok( 14 === (int) olzp_mobile_cursor( $cid )['i'], 'tres errores: salta la tanda (' . olzp_mobile_cursor( $cid )['i'] . ')' );

// Terminar la campaña.
$guard = 0;
while ( $guard++ < 50 ) {
	$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
	if ( ! $r['command'] ) { break; }
	olzp_mobile_control( new FakeReq( array( 'ready' => false, 'id' => $r['command']['id'], 'result' => 'done' ), $key ) );
}
$mc = olzp_mobile_cursor( $cid );
ok( $mc['done'] && $mc['i'] >= $total, 'recorre toda la campaña y la marca terminada' );
ok( (bool) $wpdb->get_var( "SELECT COUNT(*) FROM " . olzp_table( 'log' ) . " WHERE message LIKE 'Teléfono terminó%'" ), 'avisa en la actividad que terminó' );
list( $d, $t ) = olzp_campaign_progress( olzp_get_campaign( $cid ) );
ok( $d === $t, 'barra de avance completa' );

// Sincronizar manual.
ok( true === olzp_mobile_admin_command( 'sync' ), 'mandar lo pendiente' );
$r = olzp_mobile_control( new FakeReq( array( 'ready' => true ), $key ) );
ok( 'sync' === $r['command']['kind'], 'el teléfono recibe la orden de sincronizar' );

// Modo revisión.
update_option( 'olzp_mobile_review', 1 );
$res = olzp_mobile_receive( new FakeReq( array( 'authorized' => true, 'rows' => array( array( 'nombre' => 'Revisar Uno', 'url_maps' => 'https://www.google.com/maps/place/R1', 'fuente' => 'google_maps_app' ) ) ), $key ) );
ok( 'revision_scraper' === $wpdb->get_var( "SELECT status FROM $pt WHERE name = 'Revisar Uno'" ), 'modo revisión: queda en Revisión scraper' );
update_option( 'olzp_mobile_review', 0 );

// Candado ocupado.
$GLOBALS['_lock_busy'] = true;
ok( olzp_mobile_receive( new FakeReq( array( 'authorized' => true, 'rows' => $rows ), $key ) ) instanceof WP_Error, 'candado ocupado responde 503' );
$GLOBALS['_lock_busy'] = false;

// Google: presupuesto 0 y tope diario 30.
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'google_key' => 'x', 'google_monthly_max' => 0, 'google_daily_max' => 200 ) );
delete_transient( 'olzp_google_quota_' . current_time( 'Ymd' ) );
$e = olzp_google_search_page( array( 'keyword' => 'x', 'location' => 'y', 'radius_km' => 0, 'lat' => null, 'lng' => null, 'step_km' => 3 ), array( 'q' => 'x', 'token' => '' ) );
ok( is_wp_error( $e ) && print_r( $e->get_error_message(), true ) && false !== strpos( $e->get_error_message(), 'apagado' ), 'Google con presupuesto 0 explica que está apagado: ' . ( is_wp_error( $e ) ? $e->get_error_message() : json_encode( $e ) ) );
ok( 30 === olzp_google_daily_max(), 'máximo diario efectivo 30 aunque diga 200' );
unset( $GLOBALS['olzp_settings_override'] );

// Borrar todo limpia el avance del teléfono.
olzp_reset_all( array( 'data' => true, 'campaigns' => true ) );
ok( 0 === (int) olzp_mobile_cursor( $cid )['i'] && ! get_option( 'olzp_mobile_command' ), 'resetear borra el avance del teléfono' );
// Mismo lugar con otro zoom/coordenadas en el enlace: se reconoce por el id del lugar.
$r1 = olzp_mobile_receive( new FakeReq( array( 'authorized' => true, 'rows' => array( array( 'nombre' => 'Lugar Id', 'url_maps' => 'https://www.google.com/maps/place/Lugar+Id/@4.1,-75.1,17z/data=!4m7!3m6!1s0x8e38c4:0xabc123!8m2!3d4.4!4d-75.2' ) ) ), $key ) );
$r2 = olzp_mobile_receive( new FakeReq( array( 'authorized' => true, 'rows' => array( array( 'nombre' => 'Lugar Id', 'url_maps' => 'https://www.google.com/maps/place/Lugar+Id/@4.2,-75.3,15z/data=!4m7!3m6!1s0x8e38c4:0xabc123!8m2!3d4.4!4d-75.2' ) ) ), $key ) );
ok( 1 === $r1['nuevos'] && 1 === $r2['duplicados'], 'mismo lugar con otro zoom no se duplica' );
