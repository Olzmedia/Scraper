<?php
// 1.6.1: eliminar / resetear (va al final porque borra todo).
global $wpdb;
@mkdir( __DIR__ . '/uploads/olzp-auditorias', 0777, true );
file_put_contents( __DIR__ . '/uploads/olzp-auditorias/x.jpg', 'x' );
$GLOBALS['_opts']['olzp_settings']['google_key'] = 'GUARDADA';
$wpdb->insert( 'wp_olzp_prospects', array( 'dedupe_key' => 'r:1', 'name' => 'No quiere', 'email' => 'no@quiere.com', 'status' => 'baja', 'campaign_id' => 1, 'notes' => 'x', 'issues' => '[]', 'token' => str_repeat( 'b', 24 ), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
$before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_prospects' );
$kept_expected = (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_olzp_prospects WHERE status IN ('baja','rebote')" );
$r = olzp_reset_all( array( 'data' => true, 'campaigns' => true, 'settings' => false, 'keep_suppressed' => true ) );
ok( $r['prospects'] === $before - $kept_expected && $r['kept'] === $kept_expected && $kept_expected >= 1, 'borra los prospectos y conserva los que pidieron no contactar (' . $r['kept'] . ')' );
ok( 0 == $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_campaigns' ) && 0 == $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_queue' ) && 0 == $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_events' ), 'borra campañas, correos e historial' );
ok( 1 == $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_log' ) && false !== strpos( $wpdb->get_var( 'SELECT message FROM wp_olzp_log' ), 'Se reinició el plugin' ), 'la actividad queda limpia con una nota del reinicio' );
ok( 0 == $wpdb->get_var( "SELECT campaign_id FROM wp_olzp_prospects WHERE email = 'no@quiere.com'" ) && null === $wpdb->get_var( "SELECT notes FROM wp_olzp_prospects WHERE email = 'no@quiere.com'" ), 'los conservados quedan sin campaña ni notas' );
ok( olzp_is_suppressed( 'no@quiere.com' ), 'y siguen bloqueados para no volver a escribirles' );
ok( ! file_exists( __DIR__ . '/uploads/olzp-auditorias/x.jpg' ), 'borra las capturas de las auditorías' );
ok( 'GUARDADA' === olzp_get_settings()['google_key'], 'los ajustes se conservan si no se eligen' );
$r2 = olzp_reset_all( array( 'data' => true, 'campaigns' => true, 'settings' => true, 'keep_suppressed' => false ) );
ok( 0 == $wpdb->get_var( 'SELECT COUNT(*) FROM wp_olzp_prospects' ) && '' === olzp_get_settings()['google_key'], 'borrado total: sin prospectos y ajustes de fábrica' );
