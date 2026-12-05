<?php
// 1.7: países, estados y ciudades para elegir.
$L = olzp_locations();
ok( array( 'Venezuela', 'Colombia', 'Panamá', 'España' ) === array_keys( $L ), 'cuatro países' );
ok( 24 === count( $L['Venezuela']['states'] ) && 33 === count( $L['Colombia']['states'] ) && 10 === count( $L['Panamá']['states'] ) && 19 === count( $L['España']['states'] ), 'estados completos: VE 24, CO 33, PA 10, ES 19' );
$vals = array(); $okc = true;
foreach ( $L as $country => $c ) { foreach ( $c['states'] as $st => $cities ) { if ( ! $cities ) { $okc = false; } foreach ( $cities as $city ) { $vals[] = olzp_location_value( $city, $st, $country ); } } }
ok( $okc && count( $vals ) === count( array_unique( $vals ) ), count( $vals ) . ' ciudades, sin repetidas' );
ok( 'Maracay' === olzp_location_capital( 'Venezuela', 'Aragua' ) && 'Ibagué' === olzp_location_capital( 'Colombia', 'Tolima' ) && 'Ciudad de Panamá' === olzp_location_capital( 'Panamá', 'Panamá' ) && 'Sevilla' === olzp_location_capital( 'España', 'Andalucía' ) && 'Caracas' === olzp_location_capital( 'Venezuela', 'Distrito Capital' ), 'capitales correctas' );
ok( '' === olzp_location_capital( 'Colombia', 'Cundinamarca' ), 'Cundinamarca no repite Bogotá como capital' );
ok( olzp_location_is_known( 'Maracay, Aragua, Venezuela' ) && ! olzp_location_is_known( 'Maracay, Venezuela' ) && ! olzp_location_is_known( '<script>' ), 'solo acepta ubicaciones de la lista' );
ok( array( 'Ibagué', 'Colombia' ) === olzp_split_location( 'Ibagué, Tolima, Colombia' ), 'ciudad y país para la búsqueda' );
ok( 'pa' === olzp_country_gl( 'Panamá' ) && 'es' === olzp_country_gl( 'España' ) && 've' === olzp_country_gl( 'Venezuela' ), 'Google del país correcto' );
