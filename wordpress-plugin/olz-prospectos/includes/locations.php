<?php
/**
 * Países, estados y ciudades para elegir sin escribir.
 * Cada estado: la primera ciudad es la capital; las siguientes son otras ciudades importantes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_locations' ) ) {
	function olzp_locations() {
		return array(
			'Venezuela' => array(
				'label'  => 'Estado',
				'states' => array(
					'Amazonas'         => array( 'Puerto Ayacucho' ),
					'Anzoátegui'       => array( 'Barcelona', 'Puerto La Cruz', 'Lechería', 'El Tigre' ),
					'Apure'            => array( 'San Fernando de Apure' ),
					'Aragua'           => array( 'Maracay', 'Turmero', 'La Victoria' ),
					'Barinas'          => array( 'Barinas' ),
					'Bolívar'          => array( 'Ciudad Bolívar', 'Ciudad Guayana' ),
					'Carabobo'         => array( 'Valencia', 'Puerto Cabello', 'Guacara' ),
					'Cojedes'          => array( 'San Carlos' ),
					'Delta Amacuro'    => array( 'Tucupita' ),
					'Distrito Capital' => array( 'Caracas' ),
					'Falcón'           => array( 'Coro', 'Punto Fijo' ),
					'Guárico'          => array( 'San Juan de los Morros', 'Calabozo', 'Valle de la Pascua' ),
					'La Guaira'        => array( 'La Guaira' ),
					'Lara'             => array( 'Barquisimeto', 'Carora', 'Cabudare' ),
					'Mérida'           => array( 'Mérida', 'El Vigía' ),
					'Miranda'          => array( 'Los Teques', 'Guarenas', 'Guatire', 'Petare' ),
					'Monagas'          => array( 'Maturín' ),
					'Nueva Esparta'    => array( 'La Asunción', 'Porlamar' ),
					'Portuguesa'       => array( 'Guanare', 'Acarigua' ),
					'Sucre'            => array( 'Cumaná', 'Carúpano' ),
					'Táchira'          => array( 'San Cristóbal' ),
					'Trujillo'         => array( 'Trujillo', 'Valera' ),
					'Yaracuy'          => array( 'San Felipe' ),
					'Zulia'            => array( 'Maracaibo', 'Cabimas', 'Ciudad Ojeda' ),
				),
			),
			'Colombia'  => array(
				'label'  => 'Departamento',
				'states' => array(
					'Amazonas'                => array( 'Leticia' ),
					'Antioquia'               => array( 'Medellín', 'Bello', 'Envigado', 'Itagüí', 'Rionegro' ),
					'Arauca'                  => array( 'Arauca' ),
					'Atlántico'               => array( 'Barranquilla', 'Soledad' ),
					'Bogotá D.C.'             => array( 'Bogotá' ),
					'Bolívar'                 => array( 'Cartagena' ),
					'Boyacá'                  => array( 'Tunja', 'Duitama', 'Sogamoso' ),
					'Caldas'                  => array( 'Manizales' ),
					'Caquetá'                 => array( 'Florencia' ),
					'Casanare'                => array( 'Yopal' ),
					'Cauca'                   => array( 'Popayán' ),
					'Cesar'                   => array( 'Valledupar' ),
					'Chocó'                   => array( 'Quibdó' ),
					'Córdoba'                 => array( 'Montería' ),
					'Cundinamarca'            => array( 'Soacha', 'Chía', 'Zipaquirá', 'Facatativá', 'Fusagasugá', 'Girardot' ),
					'Guainía'                 => array( 'Inírida' ),
					'Guaviare'                => array( 'San José del Guaviare' ),
					'Huila'                   => array( 'Neiva', 'Pitalito' ),
					'La Guajira'              => array( 'Riohacha' ),
					'Magdalena'               => array( 'Santa Marta' ),
					'Meta'                    => array( 'Villavicencio' ),
					'Nariño'                  => array( 'Pasto', 'Ipiales', 'Tumaco' ),
					'Norte de Santander'      => array( 'Cúcuta' ),
					'Putumayo'                => array( 'Mocoa' ),
					'Quindío'                 => array( 'Armenia' ),
					'Risaralda'               => array( 'Pereira', 'Dosquebradas' ),
					'San Andrés y Providencia' => array( 'San Andrés' ),
					'Santander'               => array( 'Bucaramanga', 'Floridablanca', 'Barrancabermeja' ),
					'Sucre'                   => array( 'Sincelejo' ),
					'Tolima'                  => array( 'Ibagué', 'Espinal' ),
					'Valle del Cauca'         => array( 'Cali', 'Palmira', 'Tuluá', 'Buenaventura' ),
					'Vaupés'                  => array( 'Mitú' ),
					'Vichada'                 => array( 'Puerto Carreño' ),
				),
			),
			'Panamá'    => array(
				'label'  => 'Provincia',
				'states' => array(
					'Bocas del Toro' => array( 'Bocas del Toro', 'Changuinola' ),
					'Chiriquí'       => array( 'David' ),
					'Coclé'          => array( 'Penonomé', 'Aguadulce' ),
					'Colón'          => array( 'Colón' ),
					'Darién'         => array( 'La Palma' ),
					'Herrera'        => array( 'Chitré' ),
					'Los Santos'     => array( 'Las Tablas' ),
					'Panamá'         => array( 'Ciudad de Panamá', 'San Miguelito' ),
					'Panamá Oeste'   => array( 'La Chorrera', 'Arraiján' ),
					'Veraguas'       => array( 'Santiago de Veraguas' ),
				),
			),
			'España'    => array(
				'label'  => 'Comunidad',
				'states' => array(
					'Andalucía'            => array( 'Sevilla', 'Almería', 'Cádiz', 'Córdoba', 'Granada', 'Huelva', 'Jaén', 'Málaga', 'Marbella', 'Jerez de la Frontera' ),
					'Aragón'               => array( 'Zaragoza', 'Huesca', 'Teruel' ),
					'Asturias'             => array( 'Oviedo', 'Gijón' ),
					'Islas Baleares'       => array( 'Palma' ),
					'Canarias'             => array( 'Las Palmas de Gran Canaria', 'Santa Cruz de Tenerife' ),
					'Cantabria'            => array( 'Santander' ),
					'Castilla-La Mancha'   => array( 'Toledo', 'Albacete', 'Ciudad Real', 'Cuenca', 'Guadalajara' ),
					'Castilla y León'      => array( 'Valladolid', 'Ávila', 'Burgos', 'León', 'Palencia', 'Salamanca', 'Segovia', 'Soria', 'Zamora' ),
					'Cataluña'             => array( 'Barcelona', 'Girona', 'Lleida', 'Tarragona' ),
					'Comunidad Valenciana' => array( 'Valencia', 'Alicante', 'Castellón de la Plana', 'Elche' ),
					'Extremadura'          => array( 'Mérida', 'Badajoz', 'Cáceres' ),
					'Galicia'              => array( 'Santiago de Compostela', 'A Coruña', 'Lugo', 'Ourense', 'Pontevedra', 'Vigo' ),
					'La Rioja'             => array( 'Logroño' ),
					'Comunidad de Madrid'  => array( 'Madrid', 'Alcalá de Henares', 'Móstoles' ),
					'Región de Murcia'     => array( 'Murcia', 'Cartagena' ),
					'Navarra'              => array( 'Pamplona' ),
					'País Vasco'           => array( 'Vitoria-Gasteiz', 'Bilbao', 'San Sebastián' ),
					'Ceuta'                => array( 'Ceuta' ),
					'Melilla'              => array( 'Melilla' ),
				),
			),
		);
	}
}

if ( ! function_exists( 'olzp_location_capital' ) ) {
	/**
	 * Capital del estado ('' si su capital está en otro (Cundinamarca → Bogotá D.C.).
	 */
	function olzp_location_capital( $country, $state ) {
		$no_own = array( 'Colombia|Cundinamarca' );
		if ( in_array( $country . '|' . $state, $no_own, true ) ) {
			return '';
		}
		$all = olzp_locations();
		return isset( $all[ $country ]['states'][ $state ][0] ) ? $all[ $country ]['states'][ $state ][0] : '';
	}
}

if ( ! function_exists( 'olzp_location_value' ) ) {
	/**
	 * Texto de ubicación que entienden el mapa y Google: «Maracay, Aragua, Venezuela».
	 */
	function olzp_location_value( $city, $state, $country ) {
		return $city . ', ' . $state . ', ' . $country;
	}
}

if ( ! function_exists( 'olzp_location_is_known' ) ) {
	function olzp_location_is_known( $value ) {
		foreach ( olzp_locations() as $country => $c ) {
			foreach ( $c['states'] as $state => $cities ) {
				foreach ( $cities as $city ) {
					if ( olzp_location_value( $city, $state, $country ) === $value ) {
						return true;
					}
				}
			}
		}
		return false;
	}
}
