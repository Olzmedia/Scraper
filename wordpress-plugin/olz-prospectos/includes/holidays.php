<?php
/**
 * Festivos de Colombia y límites de la Ley 2300 de 2023 (art. 5):
 * publicidad solo lunes a viernes 7:00–19:00 y sábados 8:00–15:00; nunca domingos ni festivos.
 *
 * @package OLZ_Prospectos
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'olzp_easter' ) ) {
	/** Domingo de Pascua (calendario gregoriano) como timestamp UTC a medianoche. */
	function olzp_easter( $y ) {
		$y = (int) $y;
		$a = $y % 19;
		$b = intdiv( $y, 100 );
		$c = $y % 100;
		$d = intdiv( $b, 4 );
		$e = $b % 4;
		$f = intdiv( $b + 8, 25 );
		$g = intdiv( $b - $f + 1, 3 );
		$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
		$i = intdiv( $c, 4 );
		$k = $c % 4;
		$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
		$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
		$mo = intdiv( $h + $l - 7 * $m + 114, 31 );
		$da = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;
		return gmmktime( 0, 0, 0, $mo, $da, $y );
	}
}

if ( ! function_exists( 'olzp_holidays_co' ) ) {
	/** Festivos de Colombia de un año: array 'Y-m-d' => nombre. */
	function olzp_holidays_co( $y ) {
		static $cache = array();
		$y = (int) $y;
		if ( isset( $cache[ $y ] ) ) {
			return $cache[ $y ];
		}
		$out   = array();
		$add   = function ( $ts, $name ) use ( &$out ) {
			$out[ gmdate( 'Y-m-d', $ts ) ] = $name;
		};
		$monday = function ( $ts ) {
			$dow = (int) gmdate( 'N', $ts );
			return 1 === $dow ? $ts : $ts + ( 8 - $dow ) * DAY_IN_SECONDS;
		};
		foreach ( array( '01-01' => 'Año Nuevo', '05-01' => 'Día del Trabajo', '07-20' => 'Independencia', '08-07' => 'Batalla de Boyacá', '12-08' => 'Inmaculada Concepción', '12-25' => 'Navidad' ) as $md => $n ) {
			$add( strtotime( $y . '-' . $md . ' UTC' ), $n );
		}
		foreach ( array( '01-06' => 'Reyes Magos', '03-19' => 'San José', '06-29' => 'San Pedro y San Pablo', '08-15' => 'Asunción', '10-12' => 'Día de la Raza', '11-01' => 'Todos los Santos', '11-11' => 'Independencia de Cartagena' ) as $md => $n ) {
			$add( $monday( strtotime( $y . '-' . $md . ' UTC' ) ), $n );
		}
		$e = olzp_easter( $y );
		$add( $e - 3 * DAY_IN_SECONDS, 'Jueves Santo' );
		$add( $e - 2 * DAY_IN_SECONDS, 'Viernes Santo' );
		$add( $e + 43 * DAY_IN_SECONDS, 'Ascensión' );
		$add( $e + 64 * DAY_IN_SECONDS, 'Corpus Christi' );
		$add( $e + 71 * DAY_IN_SECONDS, 'Sagrado Corazón' );
		ksort( $out );
		return $cache[ $y ] = $out;
	}
}

if ( ! function_exists( 'olzp_holiday_name' ) ) {
	/** Nombre del festivo si la fecha ('Y-m-d') lo es; '' si no. */
	function olzp_holiday_name( $date ) {
		$date = substr( (string) $date, 0, 10 );
		if ( ! preg_match( '/^(\d{4})-\d{2}-\d{2}$/', $date, $m ) ) {
			return '';
		}
		$h = olzp_holidays_co( (int) $m[1] );
		return isset( $h[ $date ] ) ? $h[ $date ] : '';
	}
}

if ( ! function_exists( 'olzp_is_holiday' ) ) {
	function olzp_is_holiday( $date = null ) {
		if ( null === $date ) {
			$date = current_time( 'Y-m-d' );
		}
		return '' !== olzp_holiday_name( $date );
	}
}

if ( ! function_exists( 'olzp_law_hours' ) ) {
	/**
	 * Horario legal (Ley 2300) para un día de la semana: array( inicio, fin ) o null si no se puede (domingo).
	 */
	function olzp_law_hours( $dow ) {
		$dow = (int) $dow;
		if ( 7 === $dow ) {
			return null;
		}
		return 6 === $dow ? array( 8, 15 ) : array( 7, 19 );
	}
}

if ( ! function_exists( 'olzp_next_holiday' ) ) {
	/** Próximo festivo desde hoy (incluido): array( 'date', 'name' ) o null. */
	function olzp_next_holiday( $from = null ) {
		$from = null === $from ? current_time( 'Y-m-d' ) : substr( $from, 0, 10 );
		$y    = (int) substr( $from, 0, 4 );
		foreach ( array( $y, $y + 1 ) as $yy ) {
			foreach ( olzp_holidays_co( $yy ) as $d => $n ) {
				if ( $d >= $from ) {
					return array( 'date' => $d, 'name' => $n );
				}
			}
		}
		return null;
	}
}

if ( ! function_exists( 'olzp_window_note' ) ) {
	/** Por qué no se envía ahora: festivo, domingo o fuera de horario. */
	function olzp_window_note() {
		$s = olzp_get_settings();
		if ( ! empty( $s['skip_holidays'] ) ) {
			$h = olzp_holiday_name( current_time( 'Y-m-d' ) );
			if ( '' !== $h ) {
				return 'Hoy es festivo (' . $h . '): por la Ley 2300 no se envía publicidad. Salen el próximo día hábil.';
			}
			if ( 7 === (int) current_time( 'N' ) ) {
				return 'Domingo: por la Ley 2300 no se envía publicidad. Salen el próximo día hábil.';
			}
		}
		return 'Fuera del horario de envío (' . (int) $s['window_start'] . ':00 a ' . (int) $s['window_end'] . ':00). Salen en el próximo horario.';
	}
}
