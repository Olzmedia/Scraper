<?php
// 1.3: PageSpeed sin trancar, Overpass con respaldo.
global $wpdb;
$GLOBALS['_opts']['olzp_settings']['google_key'] = 'KEY';
$GLOBALS['_opts']['olzp_settings']['psi_key'] = '';
$psi_seen = array();
$GLOBALS['_http'] = array(
	'pagespeedonline' => function ( $u ) use ( &$psi_seen ) {
		$psi_seen[] = $u;
		if ( false !== strpos( $u, '&key=' ) ) { return resp( '{"error":{"message":"Requests to this API pagespeedonline method are blocked."}}', 403 ); }
		return resp( '{"error":{"message":"Quota exceeded for quota metric \'Queries\' and limit \'Queries per day\' of service \'pagespeedonline.googleapis.com\' for consumer \'project_number:583797351490\'."}}', 429 );
	},
) + $GLOBALS['_http'];
delete_transient( 'olzp_psi_paused' );
$r = olzp_psi_run( 'https://x.com' );
ok( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'blocked' ), 'muestra el error de TU clave, no el cupo compartido: ' . ( is_wp_error( $r ) ? $r->get_error_message() : '' ) );
ok( false !== strpos( olzp_psi_error_hint( "Quota exceeded ... project_number:583797351490" ), 'PageSpeed Insights API' ), 'explica el cupo compartido sin clave' );

$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't13:1', 'name' => 'Psi Uno', 'website' => 'https://psi1.com', 'domain' => 'psi1.com', 'email' => 'a@gmail.com', 'status' => 'escaneado', 'score' => 50, 'issues' => '[{"code":"no_movil","data":[]}]', 'token' => str_repeat( 'w', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$a = (int) $wpdb->insert_id;
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't13:2', 'name' => 'Psi Dos', 'website' => 'https://psi2.com', 'domain' => 'psi2.com', 'email' => 'b@gmail.com', 'status' => 'escaneado', 'score' => 50, 'issues' => '[{"code":"no_movil","data":[]}]', 'token' => str_repeat( 'v', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$b = (int) $wpdb->insert_id;
$psi_seen = array();
olzp_audit_prospect( $a );
ok( get_transient( 'olzp_psi_paused' ) && olzp_get_prospect( $a )['audit_at'] && false !== strpos( olzp_get_prospect( $a )['audit'], 'psi_skipped' ), 'error de clave: pausa PageSpeed y la auditoría sale igual (no tranca el envío)' );
$nseen = count( $psi_seen );
olzp_audit_prospect( $b );
ok( count( $psi_seen ) === $nseen && olzp_get_prospect( $b )['audit_at'], 'en pausa no gasta más consultas' );
// Cuando PageSpeed vuelve, completa las auditorías pendientes de contactar
delete_transient( 'olzp_psi_paused' );
$GLOBALS['_http']['pagespeedonline'] = function () use ( $psi ) { return resp( json_encode( $psi ) ); };
$GLOBALS['_http'] = array( 'pagespeedonline' => $GLOBALS['_http']['pagespeedonline'] ) + $GLOBALS['_http'];
$wpdb->query( "UPDATE wp_olzp_prospects SET status = 'contactado' WHERE id = $b" );
olzp_audit_due( 200 );
ok( false !== strpos( (string) olzp_get_prospect( $a )['audit'], '"perf":32' ), 'al reanudarse, agrega PageSpeed a los que aún no se contactaron' );
ok( false !== strpos( (string) olzp_get_prospect( $b )['audit'], 'psi_skipped' ), 'no toca a los ya contactados' );

// Overpass con respaldo
$tried = array();
$GLOBALS['_http'] = array(
	'overpass-api.de' => function ( $u ) use ( &$tried ) { $tried[] = $u; return resp( 'busy', 504 ); },
	'overpass.private.coffee' => function ( $u ) use ( &$tried ) { $tried[] = $u; return resp( json_encode( array( 'elements' => array( array( 'type' => 'node', 'id' => 77, 'lat' => 1, 'lon' => 2, 'tags' => array( 'name' => 'Respaldo OSM' ) ) ) ) ) ); },
) + $GLOBALS['_http'];
delete_transient( 'olzp_overpass_next' );
$items = olzp_osm_search( array( 'lat' => 9, 'lng' => -79.5, 'osm_tags' => '', 'keyword' => 'vet', 'radius_km' => 5, 'location' => 'Ciudad de Panamá, Panamá' ) );
ok( ! is_wp_error( $items ) && 'Respaldo OSM' === $items[0]['name'] && 2 === count( $tried ), 'si Overpass está saturado usa otro servidor' );
$tried = array();
olzp_osm_search( array( 'lat' => 9, 'lng' => -79.5, 'osm_tags' => '', 'keyword' => 'vet', 'radius_km' => 5, 'location' => 'Panamá' ) );
ok( 1 === count( $tried ) && false !== strpos( $tried[0], 'private.coffee' ), 'recuerda el servidor que funcionó' );
$GLOBALS['_http'] = array( 'overpass' => resp( 'x', 502 ), 'kumi' => resp( 'x', 502 ), 'private.coffee' => resp( 'x', 502 ) ) + $GLOBALS['_http'];
$r = olzp_osm_search( array( 'lat' => 9, 'lng' => -79.5, 'osm_tags' => '', 'keyword' => 'vet', 'radius_km' => 5, 'location' => 'Panamá' ) );
ok( is_wp_error( $r ) && 'olzp_osm_http' === $r->get_error_code(), 'todos caídos: reintenta en el próximo ciclo' );
