<?php
// 1.11.1: el diagnóstico dentro del primer correo.
global $wpdb;
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' );
$GLOBALS['_now'] = '2026-12-29 10:00:00';
list( $d ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1111', 'name' => 'Clínica Sonrisa', 'email' => 'c@sonrisa.com', 'website' => 'https://sonrisa.com' ), 0 );
$wpdb->update( $pt, array( 'status' => 'en_cola', 'domain' => 'sonrisa.com', 'issues' => '[{"code":"rendimiento_bajo","data":{"score":31}},{"code":"sin_https","data":[]},{"code":"no_movil","data":[]}]', 'audit' => '{"perf":31,"seo":72,"bp":92,"shot_pc_url":"https://x.com/s.png"}', 'audit_at' => olzp_now() ), array( 'id' => $d ) );
$p  = olzp_get_prospect( $d );
$dd = olzp_mail_diag_data( $p );
ok( 3 === count( $dd['scores'] ) && 31 === $dd['scores'][0]['value'] && count( $dd['issues'] ) >= 2 && '' !== $dd['issues'][0]['fix'], 'datos: notas y problemas con solución' );
$m  = olzp_compose( $p, 1 );
$wpdb->insert( $qt, array( 'prospect_id' => $d, 'step' => 1, 'subject' => $m[0], 'body' => $m[1], 'status' => 'aprobado', 'send_after' => olzp_now(), 'created_at' => olzp_now() ) );
$item = $wpdb->get_row( "SELECT * FROM $qt WHERE prospect_id = $d", ARRAY_A );
$h  = olzp_email_html( $item['body'], $item, $p );
ok( false !== strpos( $h, '// Diagnóstico de sonrisa.com' ) && false !== strpos( $h, 'Velocidad en celular' ) && false !== strpos( $h, '>31<' ) && false !== strpos( $h, '✓ ' ) && false !== strpos( $h, 'diagnóstico completo' ), 'el primer correo lleva el diagnóstico (notas, problemas y solución)' );
ok( 1 === substr_count( $h, '// Diagnóstico de' ) && false === strpos( $h, '// Lo que encontramos' ), 'reemplaza la lista corta, sin repetir' );
ok( strpos( $h, '// Diagnóstico de' ) < strpos( $h, 'Ver mi diagn' ) || false === strpos( $h, 'Ver mi diagn' ), 'va antes del botón' );
$h2 = olzp_email_html( $item['body'], array_merge( $item, array( 'step' => 2 ) ), $p );
ok( false === strpos( $h2, '// Diagnóstico de' ), 'los seguimientos no lo repiten' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'mail_diag' => 0 ) );
ok( false === strpos( olzp_email_html( $item['body'], $item, $p ), '// Diagnóstico de' ), 'se puede apagar en Ajustes' );
unset( $GLOBALS['olzp_settings_override'] );
$GLOBALS['_mails'] = array();
olzp_send_item( $item );
ok( false !== strpos( $GLOBALS['_mails'][0]['body'], '// Diagnóstico de sonrisa.com' ), 'se envía así' );
$plain = olzp_email_plain( $item['body'], $p, array_merge( olzp_get_settings(), array( '_diag' => true ) ) );
ok( false !== strpos( $plain, 'DIAGNÓSTICO DE SONRISA.COM' ) && false !== strpos( $plain, 'Velocidad en celular: 31/100' ) && false !== strpos( $plain, 'Cómo lo resolvemos:' ), 'versión en texto también' );
ok( strlen( $h ) < 90000, 'tamaño del correo bajo el límite de Gmail (' . strlen( $h ) . ' bytes)' );
file_put_contents( __DIR__ . '/out-mail-diag.html', $h );
$s = olzp_get_settings(); $s['mail_diag'] = 1;
$pv = olzp_email_preview( $s, 'sin_web' );
ok( false !== strpos( $pv, '// Diagnóstico de' ) && false !== strpos( $pv, 'No tiene página web propia' ), 'vista previa (sin web)' );
file_put_contents( __DIR__ . '/out-mail-sinweb.html', $pv );
$GLOBALS['_now'] = '2026-12-03 10:00:00';

// 1.11.2: capturas de su web y enlace al diagnóstico completo dentro del correo
$GLOBALS['_now'] = '2026-12-29 10:00:00';
$wpdb->update( $pt, array( 'audit' => '{"perf":31,"seo":72,"bp":92,"shot_pc_url":"https://x.com/pc.png","shot_url":"https://x.com/m.png"}' ), array( 'id' => $d ) );
$p  = olzp_get_prospect( $d );
$h  = olzp_email_html( $item['body'], $item, $p );
$au = olzp_audit_url( $p );
ok( false !== strpos( $h, 'src="https://x.com/pc.png"' ) && false !== strpos( $h, 'src="https://x.com/m.png"' ) && false !== strpos( $h, 'Su web en computador' ) && false !== strpos( $h, 'En celular' ), 'el correo trae las capturas de su web (computador y celular)' );
ok( substr_count( $h, 'href="' . esc_url( $au ) . '"' ) >= 3 && false !== strpos( $h, 'Ver el diagnóstico completo →' ), 'las capturas y el enlace llevan al diagnóstico completo' );
ok( 1 === substr_count( $h, 'pc.png' ), 'la captura no se repite' );
$pl = olzp_email_plain( $item['body'], $p, array_merge( olzp_get_settings(), array( '_diag' => true ) ) );
ok( false !== strpos( $pl, 'Diagnóstico completo, con capturas de su web: ' . $au ), 'texto: enlace al diagnóstico completo' );
file_put_contents( __DIR__ . '/out-mail-diag.html', $h );
// Sin web: ejemplo de trabajo nuestro
$s = olzp_get_settings(); $s['mail_diag'] = 1;
$pv = olzp_email_preview( $s, 'sin_web' );
ok( false !== strpos( $pv, 'Así podría verse su web' ), 'sin web: muestra cómo podría verse su web' );
file_put_contents( __DIR__ . '/out-mail-sinweb.html', $pv );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
