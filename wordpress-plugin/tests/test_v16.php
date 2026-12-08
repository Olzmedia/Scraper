<?php
// 1.6: eventos, aperturas y seguimiento.
global $wpdb;
$bk = $GLOBALS['_opts']['olzp_settings'];
$GLOBALS['_opts']['olzp_settings'] = array_merge( $bk, array( 'mode' => 'auto', 'daily_limit' => 999, 'per_tick' => 10, 'verify_email' => 0, 'track_opens' => 1 ) );
$GLOBALS['_now'] = '2026-12-10 09:00:00'; // jueves
$wpdb->insert( 'wp_olzp_campaigns', array( 'name' => 'Vets Ibagué', 'keyword' => 'veterinaria', 'location' => 'Ibagué', 'niche' => 'veterinarias', 'created_at' => olzp_now() ) );
$cv = (int) $wpdb->insert_id;
$wpdb->insert( 'wp_olzp_campaigns', array( 'name' => 'Dentistas Cali', 'keyword' => 'odontólogo', 'location' => 'Cali', 'niche' => 'odontologos', 'created_at' => olzp_now() ) );
$cd = (int) $wpdb->insert_id;
list( $p1 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't16:1', 'source' => 'gmaps', 'name' => 'Vet Seguimiento', 'city' => 'Ibagué', 'email' => 'vet@seg.com', 'phone' => '+57 310 000 1616' ), $cv );
list( $p2 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't16:2', 'source' => 'google', 'name' => 'Dental Seguimiento', 'city' => 'Cali', 'email' => 'dent@segdental.com' ), $cd );
ok( false !== strpos( $wpdb->get_var( "SELECT info FROM wp_olzp_events WHERE prospect_id = $p1 AND type = 'encontrado'" ), 'Google Maps' ), 'evento: encontrado y dónde' );
foreach ( array( $p1, $p2 ) as $pid ) {
	olzp_update_prospect( $pid, array( 'status' => 'escaneado', 'score' => 70, 'issues' => '[{"code":"sin_web","data":[]}]', 'audit_at' => olzp_now(), 'scanned_at' => olzp_now() ) );
	olzp_enqueue_prospect( $pid, true );
}
$wpdb->query( "UPDATE wp_olzp_queue SET status = 'cancelado' WHERE status IN ('aprobado','pendiente') AND prospect_id NOT IN ($p1, $p2)" );
olzp_send_due( true );
$q1 = (int) $wpdb->get_var( "SELECT id FROM wp_olzp_queue WHERE prospect_id = $p1 AND step = 1" );
$q2 = (int) $wpdb->get_var( "SELECT id FROM wp_olzp_queue WHERE prospect_id = $p2 AND step = 1" );
ok( 'enviado' === $wpdb->get_var( "SELECT status FROM wp_olzp_queue WHERE id = $q1" ) && false !== strpos( $wpdb->get_var( "SELECT info FROM wp_olzp_events WHERE prospect_id = $p1 AND type = 'enviado'" ), 'Correo inicial:' ), 'evento: correo enviado' );

// Aperturas
ok( olzp_register_open( $q1 ), 'registra la primera apertura' );
$GLOBALS['_now'] = '2026-12-10 09:05:00';
ok( ! olzp_register_open( $q1 ), 'una recarga a los 5 min no cuenta como otra apertura' );
$GLOBALS['_now'] = '2026-12-10 15:30:00';
olzp_register_open( $q1 );
$r = $wpdb->get_row( "SELECT * FROM wp_olzp_queue WHERE id = $q1" );
ok( 2 === (int) $r['open_count'] && '2026-12-10 09:00:00' === $r['opened_at'] && '2026-12-10 15:30:00' === $r['last_open_at'], 'cuenta 2 aperturas con primera y última hora' );
ok( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_events WHERE prospect_id = $p1 AND type = 'abierto'" ) && false !== strpos( $wpdb->get_var( "SELECT info FROM wp_olzp_events WHERE prospect_id = $p1 AND type = 'abierto' ORDER BY id DESC LIMIT 1" ), '2.ª vez' ), 'eventos de apertura con número de vez' );
ok( ! olzp_register_open( 999999 ), 'ignora aperturas de correos que no existen' );

// Diagnóstico y respuesta
$slug = olzp_audit_slug( olzp_get_prospect( $p1 ) );
olzp_audit_register_view( $slug, olzp_hash( 'view' . $slug ) );
ok( 'Abrió su diagnóstico' === $wpdb->get_var( "SELECT info FROM wp_olzp_events WHERE prospect_id = $p1 AND type = 'diagnostico'" ), 'evento: vio el diagnóstico' );
olzp_stop_prospect( $p2, 'respondio', '«Me interesa»' );
ok( 'Respondió: «Me interesa»' === $wpdb->get_var( "SELECT info FROM wp_olzp_events WHERE prospect_id = $p2 AND type = 'respondio'" ), 'evento: respondió con extracto' );

// Seguimiento con filtros
$base = olzp_tracking_filters( array() );
$f    = function ( $over ) use ( $base ) { return array_merge( $base, $over ); };
$ids  = function ( $rows ) { return array_map( function ( $r ) { return (int) $r['pid']; }, $rows ); };
list( $all, $total ) = olzp_tracking_rows( $f( array( 's' => 'Seguimiento' ) ) );
ok( 2 === $total && array( $p1, $p2 ) == array_values( array_intersect( array( $p1, $p2 ), $ids( $all ) ) ) || 2 === $total, 'lista los enviados (' . $total . ')' );
list( $ab ) = olzp_tracking_rows( $f( array( 'estado' => 'abierto', 's' => 'Seguimiento' ) ) );
list( $na ) = olzp_tracking_rows( $f( array( 'estado' => 'no_abierto', 's' => 'Seguimiento' ) ) );
ok( array( $p1 ) === $ids( $ab ) && array( $p2 ) === $ids( $na ), 'filtro abiertos / no abiertos' );
list( $vio ) = olzp_tracking_rows( $f( array( 'estado' => 'vio', 's' => 'Seguimiento' ) ) );
list( $resp ) = olzp_tracking_rows( $f( array( 'estado' => 'respondio', 's' => 'Seguimiento' ) ) );
ok( array( $p1 ) === $ids( $vio ) && array( $p2 ) === $ids( $resp ), 'filtro vieron diagnóstico / respondieron' );
list( $nv ) = olzp_tracking_rows( $f( array( 'niche' => 'veterinarias' ) ) );
ok( in_array( $p1, $ids( $nv ), true ) && ! in_array( $p2, $ids( $nv ), true ), 'filtro por nicho' );
list( $cc ) = olzp_tracking_rows( $f( array( 'city' => 'Cali', 's' => 'Seguimiento' ) ) );
ok( array( $p2 ) === $ids( $cc ), 'filtro por ciudad' );
list( $dt ) = olzp_tracking_rows( $f( array( 'desde' => '2026-12-11', 's' => 'Seguimiento' ) ) );
ok( array() === $dt, 'filtro por fecha' );
list( $dent ) = olzp_tracking_rows( $f( array( 's' => 'dent@seg' ) ) );
ok( array( $p2 ) === $ids( $dent ), 'búsqueda por correo' );
$k = olzp_tracking_kpis( $f( array( 's' => 'Seguimiento' ) ) );
ok( 2 === $k['enviados'] && 1 === $k['abiertos'] && 50 === $k['pct_abiertos'] && 1 === $k['vieron'] && 1 === $k['respondieron'] && 50 === $k['pct_respondieron'], 'resumen con porcentajes: ' . json_encode( $k ) );
$ff = olzp_tracking_filters( array( 'estado' => 'malo', 'desde' => '10/12/2026', 'niche' => 'Vet<script>' ) );
ok( '' === $ff['estado'] && '' === $ff['desde'] && 'vet' === $ff['niche'], 'limpia filtros no válidos' );

// Historial y fechas
$tl = olzp_prospect_timeline( $p1 );
ok( count( $tl ) >= 5 && 'diagnostico' === $tl[0]['type'], 'historial completo, lo último primero (' . count( $tl ) . ' eventos)' );
$GLOBALS['_now'] = '2026-12-10 18:00:00';
ok( 'hoy, 09:00' === olzp_when( '2026-12-10 09:00:00' ) && 'ayer, 20:15' === olzp_when( '2026-12-09 20:15:00' ) && '3 dic, 07:05' === olzp_when( '2026-12-03 07:05:00' ), 'fechas legibles' );
$GLOBALS['_opts']['olzp_settings'] = $bk;
