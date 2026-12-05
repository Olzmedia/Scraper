<?php
// Pruebas de la versión 1.2: cobertura en cuadrícula, Serper, enriquecimiento y Excel.
global $wpdb;
$GLOBALS['_now'] = '2026-12-08 10:00:00';
$GLOBALS['_opts']['olzp_settings']['serper_key'] = 'SERPER';
$GLOBALS['_opts']['olzp_settings']['google_daily_max'] = 500;

/* Cuadrícula y variantes */
$pts = olzp_grid_points( 4.6, -74.08, 10, 3 );
$far = 0;
foreach ( $pts as $p ) {
	$dy  = ( $p[0] - 4.6 ) * 111.32;
	$dx  = ( $p[1] + 74.08 ) * 111.32 * cos( deg2rad( 4.6 ) );
	$far = max( $far, sqrt( $dx * $dx + $dy * $dy ) );
}
ok( $pts[0] === array( 4.6, -74.08 ) && count( $pts ) >= 30 && $far <= 11.6, 'cuadrícula: ' . count( $pts ) . ' celdas, la más lejana a ' . round( $far, 1 ) . ' km' );
ok( count( olzp_grid_points( 4.6, -74.08, 50, 1 ) ) === 80, 'tope de 80 celdas' );
ok( olzp_campaign_variants( 'veterinaria, Clínica Veterinaria; pet shop, VETERINARIA' ) === array( 'veterinaria', 'Clínica Veterinaria', 'pet shop' ), 'variantes sin repetir' );

/* Campaña con cuadrícula: Google Places + Google Maps (Serper) */
$gcalls = array(); $scalls = array(); $gseq = 0;
$GLOBALS['_http'] = array(
	'places.googleapis.com' => function ( $u ) use ( &$gseq ) {
		$gseq++;
		$body = json_decode( $GLOBALS['_last_post'][1]['body'], true );
		$GLOBALS['_gbodies'][] = $body;
		$places = array( array( 'id' => 'GP' . $gseq, 'displayName' => array( 'text' => 'Negocio G' . $gseq ), 'internationalPhoneNumber' => '+57 300 900 ' . str_pad( $gseq, 4, '0', STR_PAD_LEFT ) ) );
		return resp( json_encode( array( 'places' => $places, 'nextPageToken' => 1 === $gseq ? 'TOK2' : '' ) ) );
	},
	'google.serper.dev/maps' => function ( $u ) {
		$body = json_decode( $GLOBALS['_last_post'][1]['body'], true );
		$GLOBALS['_sbodies'][] = $body;
		$n = 1 === (int) $body['page'] ? 16 : 3;
		$places = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$k = count( $GLOBALS['_sbodies'] ) . '-' . $i;
			$places[] = array( 'title' => 'Mapa ' . $k, 'placeId' => 1 === count( $GLOBALS['_sbodies'] ) && 0 === $i ? 'GP1' : 'SP' . $k, 'phoneNumber' => '+57 310 ' . sprintf( '%07d', crc32( $k ) % 9999999 ), 'type' => 'Veterinaria', 'ratingCount' => 7, 'latitude' => 4.6, 'longitude' => -74.08 );
		}
		return resp( json_encode( array( 'places' => $places ) ) );
	},
) + $GLOBALS['_http'];
$GLOBALS['_gbodies'] = array(); $GLOBALS['_sbodies'] = array();

$wpdb->insert( 'wp_olzp_campaigns', array( 'name' => 'Grid', 'keyword' => 'veterinaria, pet shop', 'location' => 'Bogotá, Colombia', 'radius_km' => 3, 'step_km' => 3, 'grid' => 1, 'sources' => 'google,gmaps', 'lat' => 4.6, 'lng' => -74.08, 'created_at' => olzp_now() ) );
$cid    = (int) $wpdb->insert_id;
$c      = olzp_get_campaign( $cid );
$combos = olzp_campaign_combos( $c );
ok( count( $combos ) === 2 * count( olzp_grid_points( 4.6, -74.08, 3, 3 ) ), 'combinaciones = variantes × celdas (' . count( $combos ) . ')' );

$new = olzp_run_campaign( $cid, 4 );
$gb  = $GLOBALS['_gbodies'][0];
ok( $gb['textQuery'] === 'veterinaria' && isset( $gb['locationRestriction']['rectangle'] ) && abs( $gb['locationRestriction']['rectangle']['high']['latitude'] - 4.6 - 1.5 / 111.32 ) < 1e-6, 'Google Places busca dentro del rectángulo de la celda' );
ok( isset( $GLOBALS['_gbodies'][1]['pageToken'] ) && 'TOK2' === $GLOBALS['_gbodies'][1]['pageToken'], 'Google sigue a la página 2 de la misma celda' );
$sb = $GLOBALS['_sbodies'][0];
ok( 'veterinaria' === $sb['q'] && '@4.600000,-74.080000,14z' === $sb['ll'] && 'co' === $sb['gl'] && 1 === $sb['page'], 'Serper Maps con coordenadas, zoom y país: ' . json_encode( $sb ) );
ok( 2 === (int) $GLOBALS['_sbodies'][1]['page'], 'Serper pasa a la página 2 si la primera vino llena' );
$cur = olzp_campaign_cursor( olzp_get_campaign( $cid ) );
ok( 1 === $cur['g']['i'] && 1 === $cur['s']['i'] && 1 === $cur['s']['page'], 'guarda el avance por fuente: ' . json_encode( $cur ) );
ok( $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_prospects WHERE dedupe_key = 'google:GP1'" ) == 1 && $wpdb->get_var( "SELECT source FROM wp_olzp_prospects WHERE dedupe_key = 'google:GP1'" ) === 'google', 'Places y Maps se unen por placeId (sin duplicar)' );
ok( $new === 2 + 15 + 3, "negocios nuevos en 4 consultas: $new" );
list( $pd, $pt ) = olzp_campaign_progress( olzp_get_campaign( $cid ) );
ok( 1 === $pd && $pt === count( $combos ), "avance $pd/$pt" );
for ( $i = 0; $i < 20 && olzp_campaign_pending( olzp_get_campaign( $cid ) ); $i++ ) {
	olzp_run_campaign( $cid, 10 );
}
ok( ! olzp_campaign_pending( olzp_get_campaign( $cid ) ), 'la campaña termina de recorrer todas las celdas' );
$GLOBALS['_gbodies'] = array();
olzp_run_campaign( $cid, 5 );
ok( array() === $GLOBALS['_gbodies'], 'campaña completa no gasta consultas' );

$GLOBALS['_opts']['olzp_settings']['serper_daily_max'] = olzp_serper_count_today();
$r = olzp_serper_maps( $c, 'x', null );
ok( is_wp_error( $r ) && 'olzp_serper_limit' === $r->get_error_code(), 'respeta el límite diario de Serper' );
$GLOBALS['_opts']['olzp_settings']['serper_daily_max'] = 9999;

/* Coincidencia de nombres */
ok( olzp_name_tokens( 'Clínica Veterinaria La Patita Feliz S.A.S.' ) === array( 'patita', 'feliz' ), 'palabras distintivas: ' . json_encode( olzp_name_tokens( 'Clínica Veterinaria La Patita Feliz S.A.S.' ) ) );
ok( olzp_name_in_text( 'Veterinaria Patita Feliz', 'La PATITA feliz - clínica en Bogotá' ) && ! olzp_name_in_text( 'Veterinaria Patita Feliz', 'Veterinaria Gato Feliz' ), 'reconoce el nombre en un texto' );
ok( olzp_domain_matches_name( 'patitafeliz.com', 'Veterinaria Patita Feliz' ) && olzp_domain_matches_name( 'vetpatita.co', 'Veterinaria Patita Feliz' ) && ! olzp_domain_matches_name( 'paginasamarillas.com.co', 'Patita' ) && ! olzp_domain_matches_name( 'otravet.com', 'Veterinaria Patita Feliz' ), 'reconoce la web propia' );
ok( 've' === olzp_country_gl( 'Venezuela' ) && 'do' === olzp_country_gl( 'República Dominicana' ) && 'co' === olzp_country_gl( '' ), 'código de país para Google' );

/* Enriquecimiento */
$GLOBALS['_dns']['patitafeliz.com'] = true;
$GLOBALS['_http'] = array(
	'google.serper.dev/search' => function () {
		$q = json_decode( $GLOBALS['_last_post'][1]['body'], true )['q'];
		$GLOBALS['_squeries'][] = $q;
		if ( false !== strpos( $q, 'Patita Feliz' ) ) {
			return resp( json_encode( array( 'organic' => array(
				array( 'link' => 'https://www.facebook.com/patitafeliz?ref=x', 'title' => 'Veterinaria Patita Feliz | Facebook', 'snippet' => 'Bogotá' ),
				array( 'link' => 'https://otrositio.com/a', 'title' => 'Otra cosa', 'snippet' => 'escríbenos a falso@otrositio.com' ),
				array( 'link' => 'https://www.paginasamarillas.com.co/empresas/patita-feliz', 'title' => 'Patita Feliz - Bogotá', 'snippet' => 'Veterinaria Patita Feliz, contacto' ),
				array( 'link' => 'https://www.patitafeliz.com/contacto', 'title' => 'Patita Feliz Veterinaria', 'snippet' => 'Escríbanos a contacto@patitafeliz.com o llámenos' ),
			) ) ) );
		}
		return resp( json_encode( array( 'organic' => array(
			array( 'link' => 'https://dir.com/tienda-uno', 'title' => 'Tienda Uno Medellín', 'snippet' => 'Correo: ventas.tiendauno@gmail.com' ),
		) ) ) );
	},
	'paginasamarillas.com.co' => resp( '<html><body><h1>Patita Feliz</h1><p>Veterinaria Patita Feliz</p> patitafeliz.vet@gmail.com <footer>info@paginasamarillas.com.co</footer></body></html>' ),
) + $GLOBALS['_http'];
$GLOBALS['_squeries'] = array();
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't12:1', 'name' => 'Veterinaria Patita Feliz', 'city' => 'Bogotá', 'country' => 'Colombia', 'status' => 'sin_contacto', 'score' => 70, 'issues' => '[{"code":"sin_web","data":[]}]', 'audit_at' => olzp_now(), 'token' => str_repeat( 'r', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$eid = (int) $wpdb->insert_id;
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 't12:2', 'name' => 'Tienda Uno', 'city' => 'Medellín', 'website' => 'https://tiendauno.co', 'domain' => 'tiendauno.co', 'status' => 'sin_contacto', 'score' => 40, 'issues' => '[{"code":"no_movil","data":[]}]', 'audit_at' => olzp_now(), 'token' => str_repeat( 's', 24 ), 'scanned_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$e2 = (int) $wpdb->insert_id;
$wpdb->query( "UPDATE wp_olzp_prospects SET enriched_at = '2026-12-01 00:00:00' WHERE id NOT IN ($eid, $e2)" );
ok( 2 === olzp_enrich_due( 5 ), 'enriquece a los que no tienen correo' );
$E = olzp_get_prospect( $eid );
ok( '"Veterinaria Patita Feliz" Bogotá correo contacto' === $GLOBALS['_squeries'][0], 'busca el nombre exacto en Google' );
ok( 'https://www.patitafeliz.com/' === $E['website'] && 'patitafeliz.com' === $E['domain'], 'encuentra la web propia: ' . $E['website'] );
ok( 'contacto@patitafeliz.com' === $E['email'], 'elige el correo de su dominio: ' . $E['email'] );
ok( json_decode( $E['links'], true ) === array( 'https://www.facebook.com/patitafeliz' ), 'guarda su Facebook (sin parámetros)' );
ok( 'nuevo' === $E['status'] && null === $E['audit_at'], 'al hallar web, se vuelve a diagnosticar y auditar' );
$E2 = olzp_get_prospect( $e2 );
ok( 'ventas.tiendauno@gmail.com' === $E2['email'] && 'escaneado' === $E2['status'], 'correo hallado en Google: listo para contactar' );
ok( 0 === olzp_enrich_due( 5 ), 'no repite el enriquecimiento' );
$found = olzp_enrich_from_results( array( 'organic' => array( array( 'link' => 'https://otrositio.com/a', 'title' => 'Otra cosa', 'snippet' => 'falso@otrositio.com' ) ) ), array( 'name' => 'Veterinaria Patita Feliz', 'website' => '' ) );
ok( array() === $found['emails'], 'ignora correos de resultados que no mencionan al negocio' );
ok( array( 'patitafeliz.vet@gmail.com' ) === olzp_emails_from_page( '<p>Veterinaria Patita Feliz</p> patitafeliz.vet@gmail.com info@paginasamarillas.com.co', 'https://www.paginasamarillas.com.co/x', 'Veterinaria Patita Feliz' ), 'en directorios descarta el correo del propio directorio' );

/* Excel */
ok( 'A' === olzp_col_letter( 0 ) && 'Z' === olzp_col_letter( 25 ) && 'AA' === olzp_col_letter( 26 ) && 27 === olzp_col_index( 'AB12' ), 'columnas de Excel' );
ok( '573001112222' === olzp_xlsx_cell_value( '5.73001112222E+11' ) && '4.5' === olzp_xlsx_cell_value( '4.5' ), 'números largos de Excel a texto' );
$head = array( 'ID', 'Negocio', 'Teléfono', 'Notas' );
$rows = array( array( 1, 'Café Ñandú & Cía <b>', '+57 300 111 2222', '=HYPERLINK("x")' ), array( 2, 'Otro', '', "línea 1\nlínea 2" ) );
$x = __DIR__ . '/t.xlsx';
ok( olzp_xlsx_write( $x, $head, $rows ), 'escribe xlsx' );
$back = olzp_xlsx_read( $x );
ok( $back[0] === $head && $back[1] === array( '1', 'Café Ñandú & Cía <b>', '+57 300 111 2222', '=HYPERLINK("x")' ) && $back[2][3] === "línea 1\nlínea 2", 'ida y vuelta xlsx: ' . json_encode( $back ) );

$csv = __DIR__ . '/t.csv';
file_put_contents( $csv, "Nombre;Ciudad;Correo\nPanader\xeda Luz;Bogot\xe1;luz@pan.com\n" );
$cr = olzp_csv_read( $csv );
ok( $cr[1] === array( 'Panadería Luz', 'Bogotá', 'luz@pan.com' ), 'CSV con punto y coma y acentos de Excel en Windows' );

$map = olzp_import_map_headers( array( 'ID', 'Nombre del negocio', 'E-mail', 'Teléfono / WhatsApp', 'Sitio web', 'Ciudad', 'Estado', 'Observaciones', 'Otra' ) );
ok( $map === array( 0 => 'id', 1 => 'name', 2 => 'email', 3 => 'phone', 4 => 'website', 5 => 'city', 6 => 'status', 7 => 'notes' ), 'detecta columnas: ' . json_encode( $map ) );
ok( 'baja' === olzp_status_from_label( 'Pidió no contactar' ) && 'cliente' === olzp_status_from_label( 'GANADO' ) && 'descartado' === olzp_status_from_label( 'descartado' ) && '' === olzp_status_from_label( 'xyz' ), 'entiende los estados escritos a mano' );

// Exportar → editar → importar
$ids  = array_map( 'intval', $wpdb->get_col( "SELECT id FROM wp_olzp_prospects WHERE name IN ('Restaurante El Fogón','Vet Vieja','Tienda Uno') ORDER BY id" ) );
if ( count( $ids ) < 2 ) { $ids = array_map( 'intval', $wpdb->get_col( 'SELECT id FROM wp_olzp_prospects ORDER BY id LIMIT 3' ) ); }
$exp  = array();
foreach ( $ids as $i ) { $exp[] = olzp_export_row( olzp_get_prospect( $i ) ); }
$H    = olzp_export_headers();
ok( count( $H ) === count( $exp[0] ) && is_int( $exp[0][0] ), 'exportación con ' . count( $H ) . ' columnas' );
$si   = array_search( 'Estado', $H, true ); $ei = array_search( 'Correo', $H, true ); $ni = array_search( 'Notas', $H, true );
$exp[0][ $si ] = 'Cliente';
$exp[1][ $ei ] = 'nuevo-correo@gmail.com';
$exp[1][ $ni ] = 'Llamar el lunes';
$exp[] = array_fill( 0, count( $H ), '' );
$newrow = array_fill( 0, count( $H ), '' ); $newrow[1] = 'Negocio Importado'; $newrow[6] = '+57 320 555 0001'; $newrow[7] = 'hola@importado.com'; $newrow[3] = 'Cali';
$exp[] = $newrow;
$duprow = $newrow; $duprow[1] = 'Negocio Importado Sede 2'; $duprow[7] = '';
$exp[] = $duprow;
olzp_xlsx_write( $x, $H, $exp );
$st = olzp_import_rows( olzp_xlsx_read( $x ), array( 'update' => true ) );
ok( 2 === $st['actualizados'] && 1 === $st['nuevos'] && 1 === $st['duplicados'], 'importación: ' . json_encode( array_diff_key( $st, array( 'columnas' => 1 ) ) ) );
ok( 'cliente' === olzp_get_prospect( $ids[0] )['status'] && 0 == $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_queue WHERE prospect_id = {$ids[0]} AND status IN ('pendiente','aprobado')" ), 'marcado como Cliente en Excel: deja de recibir correos' );
ok( 'nuevo-correo@gmail.com' === olzp_get_prospect( $ids[1] )['email'] && 'Llamar el lunes' === olzp_get_prospect( $ids[1] )['notes'], 'actualiza correo y notas por ID' );
$imp = $wpdb->get_row( "SELECT * FROM wp_olzp_prospects WHERE name = 'Negocio Importado'" );
ok( $imp && 'nuevo' === $imp['status'] && 'import' === $imp['source'] && 'hola@importado.com' === $imp['email'] && 'Cali' === $imp['city'], 'fila nueva entra como prospecto para diagnosticar' );

$st2 = olzp_import_rows( array( array( 'Empresa', 'Correo' ), array( 'Cliente Viejo SAS', 'gerencia@clienteviejo.com' ) ), array( 'as' => 'cliente' ) );
$cv  = $wpdb->get_row( "SELECT * FROM wp_olzp_prospects WHERE name = 'Cliente Viejo SAS'" );
ok( 1 === $st2['nuevos'] && 'cliente' === $cv['status'], 'importar clientes actuales: quedan excluidos de los envíos' );
$st3 = olzp_import_rows( array( array( 'Columna rara', 'Otra' ), array( 'a', 'b' ) ) );
ok( ! empty( $st3['error'] ), 'avisa si no reconoce columnas' );
@unlink( $x ); @unlink( $csv );
