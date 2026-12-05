<?php
// 1.13.3: festivos de Colombia y Ley 2300.
global $wpdb;
require_once OLZP_SRC . '/includes/holidays.php';
$exp = array( '2026-01-01', '2026-01-12', '2026-03-23', '2026-04-02', '2026-04-03', '2026-05-01', '2026-05-18', '2026-06-08', '2026-06-15', '2026-06-29', '2026-07-20', '2026-08-07', '2026-08-17', '2026-10-12', '2026-11-02', '2026-11-16', '2026-12-08', '2026-12-25' );
ok( array_keys( olzp_holidays_co( 2026 ) ) === $exp, 'los 18 festivos de Colombia 2026 exactos' );
ok( '2026-04-05' === gmdate( 'Y-m-d', olzp_easter( 2026 ) ) && '2027-03-28' === gmdate( 'Y-m-d', olzp_easter( 2027 ) ), 'Pascua 2026 y 2027' );
ok( 18 === count( olzp_holidays_co( 2027 ) ) && 'Viernes Santo' === olzp_holiday_name( '2027-03-26' ), 'festivos 2027 (Viernes Santo 26 mar)' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'days' => array( 1, 2, 3, 4, 5, 6 ), 'window_start' => 6, 'window_end' => 22, 'skip_holidays' => 1 ) );
$GLOBALS['_now'] = '2026-12-08 10:00:00'; // martes festivo
ok( ! olzp_in_send_window(), 'no envía en festivo' );
ok( false !== strpos( olzp_window_note(), 'festivo (Inmaculada' ), 'explica que es festivo' );
$GLOBALS['_now'] = '2026-12-09 10:00:00';
ok( olzp_in_send_window(), 'día hábil sí envía' );
ok( ! olzp_in_send_window( 6 ) && olzp_in_send_window( 7 ) && olzp_in_send_window( 18 ) && ! olzp_in_send_window( 19 ), 'lunes a viernes solo de 7 a 19' );
$GLOBALS['_now'] = '2026-12-12 10:00:00'; // sábado
ok( olzp_in_send_window( 8 ) && olzp_in_send_window( 14 ) && ! olzp_in_send_window( 15 ) && ! olzp_in_send_window( 7 ), 'sábado solo de 8 a 15' );
ok( ! olzp_in_send_window( 10, 7 ), 'domingo nunca' );
$GLOBALS['olzp_settings_override']['skip_holidays'] = 0;
$GLOBALS['_now'] = '2026-12-08 10:00:00';
ok( olzp_in_send_window() && olzp_in_send_window( 20 ), 'desactivado: envía en festivo y fuera del horario legal' );
$GLOBALS['olzp_settings_override']['skip_holidays'] = 1;
// Agenda: no ofrece festivos.
$GLOBALS['olzp_settings_override'] = array_merge( $GLOBALS['olzp_settings_override'], array( 'book_days' => '1,2,3,4,5', 'book_ahead' => 7, 'book_notice' => 0 ) );
$GLOBALS['_now'] = '2026-12-07 06:00:00';
$dates = wp_list_pluck( olzp_book_slots(), 'date' );
ok( ! in_array( '2026-12-08', $dates, true ) && in_array( '2026-12-07', $dates, true ) && in_array( '2026-12-09', $dates, true ), 'la agenda salta el festivo del 8 de diciembre' );
$GLOBALS['_now'] = '2026-12-25 10:00:00';
$hc = olzp_health_checks(); $f = '';
foreach ( $hc as $c ) { if ( false !== strpos( $c['title'], 'festivo' ) ) { $f = $c['level'] . ':' . $c['title']; } }
ok( 'warn:Hoy es festivo (Navidad)' === $f, 'salud avisa festivo' );
$nh = olzp_next_holiday( '2026-12-26' );
ok( '2027-01-01' === $nh['date'], 'próximo festivo cruza de año' );
unset( $GLOBALS['olzp_settings_override'] );
