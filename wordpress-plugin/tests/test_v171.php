<?php
// 1.7.1: límite de Google visible y avisado una vez.
global $wpdb;
$bk = $GLOBALS['_opts']['olzp_settings'];
$GLOBALS['_opts']['olzp_settings'] = array_merge( $bk, array( 'google_key' => 'K', 'google_daily_max' => 5 ) );
$wpdb->query( "DELETE FROM wp_options WHERE option_name LIKE 'olzp_places_usage_%'" );
$wpdb->insert( 'wp_options', array( 'option_name' => 'olzp_places_usage_' . olzp_google_period( 'Ymd' ), 'option_value' => '5', 'autoload' => 'no' ) );
$wpdb->insert( 'wp_olzp_campaigns', array( 'name' => 'Limite', 'keyword' => 'x', 'location' => 'David, Chiriquí, Panamá', 'sources' => 'google', 'lat' => 8.4, 'lng' => -82.4, 'created_at' => olzp_now() ) );
$lc = (int) $wpdb->insert_id;
$before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_log' );
olzp_run_campaign( $lc ); olzp_run_campaign( $lc ); olzp_run_campaign( $lc );
$msgs = $wpdb->get_col( "SELECT message FROM wp_olzp_log WHERE message LIKE '%consultas de hoy%'" );
ok( 1 === count( $msgs ) && false !== strpos( $msgs[0], 'se usaron las 5 consultas' ), 'el aviso de límite sale una sola vez al día' );
$d = olzp_live_payload();
ok( false !== strpos( $d['meta'], 'Google: 5/5 consultas hoy' ) && true === $d['google_full'], 'el panel muestra el consumo de Google: ' . $d['meta'] );
$GLOBALS['_opts']['olzp_settings']['google_daily_max'] = 200;
ok( false !== strpos( olzp_live_payload()['meta'], 'Google: 5/30' ) && false === olzp_live_payload()['google_full'], 'al subir el límite se libera de inmediato (tope efectivo 30)' );
$GLOBALS['_opts']['olzp_settings'] = $bk;
// 1.7.2: tope del proyecto en Google Cloud
$bk2 = $GLOBALS['_opts']['olzp_settings'];
$GLOBALS['_opts']['olzp_settings'] = array_merge( $bk2, array( 'google_key' => 'K', 'google_daily_max' => 500 ) );
$gq = 0;
$GLOBALS['_http'] = array( 'places.googleapis.com' => function () use ( &$gq ) { $gq++; return resp( '{"error":{"message":"Quota exceeded for quota metric \'SearchTextRequest\' and limit \'SearchTextRequest per day\' of service \'places.googleapis.com\' for consumer \'project_number:779779740788\'."}}', 429 ); } ) + $GLOBALS['_http'];
$wpdb->insert( 'wp_olzp_campaigns', array( 'name' => 'Cuota', 'keyword' => 'inmobiliaria', 'location' => 'Ciudad de Panamá, Panamá, Panamá', 'sources' => 'google', 'lat' => 8.98, 'lng' => -79.52, 'created_at' => olzp_now() ) );
$qc = (int) $wpdb->insert_id;
olzp_run_campaign( $qc, 5 ); olzp_run_campaign( $qc, 5 );
ok( 1 === $gq, 'con el tope de Google Cloud deja de pedir hasta mañana (' . $gq . ' petición)' );
$qm = $wpdb->get_col( "SELECT message FROM wp_olzp_log WHERE message LIKE '%tope diario de búsquedas%'" );
ok( 1 === count( $qm ) && false !== strpos( $qm[0], 'SearchTextRequest per day' ) && false !== strpos( $qm[0], 'Revisar' ), 'explica cómo subirlo, una sola vez' );
ok( false !== strpos( olzp_live_payload()['meta'], 'tope de Google Cloud alcanzado' ), 'el panel lo muestra' );
ok( 0 === (int) olzp_get_campaign( $qc )['google_done'], 'la campaña no se da por terminada: sigue mañana' );
$GLOBALS['_opts']['olzp_settings'] = $bk2;
