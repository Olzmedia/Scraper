<?php
/**
 * Fuentes de negocios: Google Places (New) y OpenStreetMap (Nominatim + Overpass).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_user_agent' ) ) {
	function olzp_user_agent() {
		return 'OLZProspectos/' . OLZP_VERSION . ' (+' . home_url( '/' ) . ')';
	}
}

if ( ! function_exists( 'olzp_split_location' ) ) {
	/**
	 * "Bogotá, Colombia" => ['Bogotá', 'Colombia'].
	 */
	function olzp_split_location( $location ) {
		$parts = array_map( 'trim', explode( ',', (string) $location ) );
		$parts = array_values( array_filter( $parts, 'strlen' ) );
		$city  = isset( $parts[0] ) ? $parts[0] : '';
		$ctry  = count( $parts ) > 1 ? end( $parts ) : '';
		return array( $city, $ctry );
	}
}

// Contadores persistentes de Google Places, con el calendario de facturación de Google (hora del Pacífico).
if ( ! function_exists( 'olzp_google_period' ) ) {
	function olzp_google_period( $format ) {
		return ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/Los_Angeles' ) ) )->format( $format );
	}
}
if ( ! function_exists( 'olzp_google_counter' ) ) {
	function olzp_google_counter( $period ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'olzp_places_usage_' . $period ) );
	}
}
if ( ! function_exists( 'olzp_google_count_today' ) ) {
	function olzp_google_count_today() {
		return olzp_google_counter( olzp_google_period( 'Ymd' ) );
	}
}
if ( ! function_exists( 'olzp_google_count_month' ) ) {
	function olzp_google_count_month() {
		return olzp_google_counter( olzp_google_period( 'Ym' ) );
	}
}
if ( ! function_exists( 'olzp_google_month_max' ) ) {
	function olzp_google_month_max() {
		return max( 0, min( 900, (int) olzp_setting( 'google_monthly_max' ) ) );
	}
}
if ( ! function_exists( 'olzp_google_daily_max' ) ) {
	function olzp_google_daily_max() {
		return max( 0, min( 30, (int) olzp_setting( 'google_daily_max' ) ) );
	}
}
if ( ! function_exists( 'olzp_google_reserve_counter' ) ) {
	// UPDATE condicional atómico; si la base falla, no se consulta a Google. Los intentos no se devuelven.
	function olzp_google_reserve_counter( $period, $limit ) {
		global $wpdb;
		if ( $limit <= 0 ) {
			return false;
		}
		$name    = 'olzp_places_usage_' . $period;
		$created = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')", $name ) );
		if ( false === $created ) {
			return false;
		}
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $name, $limit ) );
	}
}
if ( ! function_exists( 'olzp_google_reserve' ) ) {
	function olzp_google_reserve() {
		$day = olzp_google_period( 'Ymd' );
		if ( ! olzp_google_reserve_counter( $day, olzp_google_daily_max() ) ) {
			return new WP_Error( 'olzp_google_limit', 'Google Places: se usaron las ' . olzp_google_daily_max() . ' consultas de hoy. Sigue mañana.' );
		}
		if ( ! olzp_google_reserve_counter( substr( $day, 0, 6 ), olzp_google_month_max() ) ) {
			return new WP_Error( 'olzp_google_limit', 'Google Places: se usó el presupuesto del mes (' . olzp_google_month_max() . ' consultas). Súbelo en Ajustes → Fuentes o usa el teléfono.' );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_google_search_page' ) ) {
	/**
	 * Pide una página (hasta 20 negocios) a Google Places Text Search.
	 * Devuelve ['items'=>[], 'next'=>token|'' ] o WP_Error.
	 */
	function olzp_google_search_page( $campaign, $args = array() ) {
		$key = trim( (string) olzp_setting( 'google_key' ) );
		if ( '' === $key ) {
			return new WP_Error( 'olzp_no_key', 'Falta la API key de Google Places en Ajustes.' );
		}
		if ( get_transient( 'olzp_google_quota_' . current_time( 'Ymd' ) ) ) {
			return new WP_Error( 'olzp_google_quota', 'Google Places sigue en su tope diario del proyecto; se reintenta mañana.' );
		}
		if ( olzp_google_month_max() <= 0 ) {
			return new WP_Error( 'olzp_google_limit', 'Google Places está apagado: el presupuesto mensual está en 0 (Ajustes → Fuentes). El teléfono y OpenStreetMap siguen buscando.' );
		}
		if ( olzp_google_count_month() >= olzp_google_month_max() ) {
			return new WP_Error( 'olzp_google_limit', 'Google Places: se usó el presupuesto del mes (' . olzp_google_month_max() . ' consultas). Súbelo en Ajustes → Fuentes o usa el teléfono.' );
		}
		if ( olzp_google_count_today() >= olzp_google_daily_max() ) {
			return new WP_Error( 'olzp_google_limit', 'Google Places: se usaron las ' . olzp_google_daily_max() . ' consultas de hoy. Sigue mañana.' );
		}
		$q     = isset( $args['q'] ) ? $args['q'] : $campaign['keyword'];
		$pt    = isset( $args['pt'] ) ? $args['pt'] : null;
		$token = isset( $args['token'] ) ? $args['token'] : ( isset( $campaign['google_token'] ) ? $campaign['google_token'] : '' );

		$body = array(
			'textQuery'    => trim( $pt ? $q : $q . ' en ' . $campaign['location'] ),
			'pageSize'     => 20,
			'languageCode' => 'es',
		);
		if ( $token ) {
			$body['pageToken'] = $token;
		}
		if ( $pt ) {
			$half_lat = ( (float) $campaign['step_km'] / 2 ) / 111.32;
			$half_lng = ( (float) $campaign['step_km'] / 2 ) / ( 111.32 * max( 0.01, cos( deg2rad( $pt[0] ) ) ) );
			$body['locationRestriction'] = array(
				'rectangle' => array(
					'low'  => array( 'latitude' => $pt[0] - $half_lat, 'longitude' => $pt[1] - $half_lng ),
					'high' => array( 'latitude' => $pt[0] + $half_lat, 'longitude' => $pt[1] + $half_lng ),
				),
			);
		} elseif ( ! empty( $campaign['lat'] ) && ! empty( $campaign['lng'] ) && (int) $campaign['radius_km'] > 0 ) {
			$body['locationBias'] = array(
				'circle' => array(
					'center' => array(
						'latitude'  => (float) $campaign['lat'],
						'longitude' => (float) $campaign['lng'],
					),
					'radius' => (float) min( 50000, (int) $campaign['radius_km'] * 1000 ),
				),
			);
		}

		$fields = 'places.id,places.displayName,places.formattedAddress,places.location,places.websiteUri,places.nationalPhoneNumber,places.internationalPhoneNumber,places.rating,places.userRatingCount,places.businessStatus,places.primaryTypeDisplayName,places.addressComponents,nextPageToken';

		$reservation = olzp_google_reserve();
		if ( is_wp_error( $reservation ) ) {
			return $reservation;
		}
		$res = wp_remote_post(
			'https://places.googleapis.com/v1/places:searchText',
			array(
				'timeout' => 25,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => $key,
					'X-Goog-FieldMask' => $fields,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code ) {
			$msg = isset( $json['error']['message'] ) ? $json['error']['message'] : 'HTTP ' . $code;
			if ( 429 === $code || false !== stripos( $msg, 'quota' ) ) {
				// Tope del proyecto en Google Cloud: no insistir hasta mañana.
				set_transient( 'olzp_google_quota_' . current_time( 'Ymd' ), $msg, DAY_IN_SECONDS );
				return new WP_Error( 'olzp_google_quota', 'Google Places: tu proyecto de Google Cloud llegó a su tope diario de búsquedas («SearchTextRequest per day»). El plugin deja de pedir a Google hasta mañana; para subirlo: Google Cloud → APIs y servicios → Places API (New) → Cuotas y límites del sistema → «SearchTextRequest per day» → Revisar. Mientras tanto siguen OpenStreetMap y Google Maps (Serper).' );
			}
			return new WP_Error( 'olzp_google_http', 'Google Places: ' . $msg );
		}

		list( $loc_city, $loc_country ) = olzp_split_location( $campaign['location'] );
		$items = array();
		$places = isset( $json['places'] ) && is_array( $json['places'] ) ? $json['places'] : array();
		foreach ( $places as $p ) {
			$item = olzp_map_google_place( $p, $loc_city, $loc_country, $campaign['keyword'] );
			if ( $item ) {
				$items[] = $item;
			}
		}
		return array(
			'items' => $items,
			'next'  => isset( $json['nextPageToken'] ) ? (string) $json['nextPageToken'] : '',
		);
	}
}

if ( ! function_exists( 'olzp_map_google_place' ) ) {
	function olzp_map_google_place( $p, $fallback_city = '', $fallback_country = '', $keyword = '' ) {
		if ( empty( $p['id'] ) ) {
			return null;
		}
		if ( isset( $p['businessStatus'] ) && 'CLOSED_PERMANENTLY' === $p['businessStatus'] ) {
			return null;
		}
		$city    = $fallback_city;
		$country = $fallback_country;
		if ( ! empty( $p['addressComponents'] ) && is_array( $p['addressComponents'] ) ) {
			foreach ( $p['addressComponents'] as $c ) {
				$types = isset( $c['types'] ) ? (array) $c['types'] : array();
				$text  = isset( $c['longText'] ) ? $c['longText'] : '';
				if ( in_array( 'locality', $types, true ) && $text ) {
					$city = $text;
				} elseif ( in_array( 'country', $types, true ) && $text ) {
					$country = $text;
				}
			}
		}
		$phone = '';
		if ( ! empty( $p['internationalPhoneNumber'] ) ) {
			$phone = $p['internationalPhoneNumber'];
		} elseif ( ! empty( $p['nationalPhoneNumber'] ) ) {
			$phone = $p['nationalPhoneNumber'];
		}
		return array(
			'dedupe_key' => 'google:' . $p['id'],
			'source'     => 'google',
			'name'       => isset( $p['displayName']['text'] ) ? $p['displayName']['text'] : '',
			'category'   => isset( $p['primaryTypeDisplayName']['text'] ) ? $p['primaryTypeDisplayName']['text'] : $keyword,
			'address'    => isset( $p['formattedAddress'] ) ? $p['formattedAddress'] : '',
			'city'       => $city,
			'country'    => $country,
			'lat'        => isset( $p['location']['latitude'] ) ? (float) $p['location']['latitude'] : null,
			'lng'        => isset( $p['location']['longitude'] ) ? (float) $p['location']['longitude'] : null,
			'phone'      => $phone,
			'website'    => isset( $p['websiteUri'] ) ? $p['websiteUri'] : '',
			'rating'     => isset( $p['rating'] ) ? (float) $p['rating'] : null,
			'reviews'    => isset( $p['userRatingCount'] ) ? (int) $p['userRatingCount'] : 0,
		);
	}
}

if ( ! function_exists( 'olzp_geocode' ) ) {
	/**
	 * Coordenadas de una ciudad con Nominatim (OpenStreetMap). Cacheado 30 días.
	 */
	function olzp_geocode( $location ) {
		$location = trim( (string) $location );
		if ( '' === $location ) {
			return null;
		}
		$ck     = 'olzp_geo_' . md5( strtolower( $location ) );
		$cached = get_transient( $ck );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = wp_remote_get(
			add_query_arg(
				array(
					'format' => 'json',
					'limit'  => 1,
					'q'      => $location,
				),
				'https://nominatim.openstreetmap.org/search'
			),
			array(
				'timeout' => 20,
				'headers' => array(
					'User-Agent'      => olzp_user_agent(),
					'Accept-Language' => 'es',
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $json[0]['lat'] ) ) {
			return null;
		}
		$geo = array(
			'lat' => (float) $json[0]['lat'],
			'lng' => (float) $json[0]['lon'],
		);
		set_transient( $ck, $geo, 30 * DAY_IN_SECONDS );
		return $geo;
	}
}

if ( ! function_exists( 'olzp_osm_build_query' ) ) {
	/**
	 * Consulta Overpass. $tags: líneas "clave=valor" (p. ej. amenity=veterinary).
	 * Sin etiquetas, busca por nombre que contenga la palabra clave.
	 */
	function olzp_osm_build_query( $tags, $keyword, $lat, $lng, $radius_m ) {
		$radius_m = (int) max( 500, min( 50000, $radius_m ) );
		$around   = sprintf( '(around:%d,%F,%F)', $radius_m, (float) $lat, (float) $lng );
		$filters  = array();
		$lines    = preg_split( '/[\r\n,;]+/', (string) $tags );
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( ! preg_match( '/^([a-z_:]+)\s*=\s*([A-Za-z0-9_:\-]+)$/', $line, $m ) ) {
				continue;
			}
			$filters[] = sprintf( '["%s"="%s"]', $m[1], $m[2] );
		}
		if ( ! $filters ) {
			$kw = trim( preg_replace( '/[^\p{L}\p{N} |]+/u', '', (string) $keyword ), ' |' );
			if ( '' === $kw ) {
				return '';
			}
			$filters[] = sprintf( '["name"~"%s",i]', $kw );
		}
		$body = '';
		foreach ( $filters as $f ) {
			$body .= 'node' . $f . '["name"]' . $around . ';';
			$body .= 'way' . $f . '["name"]' . $around . ';';
		}
		return '[out:json][timeout:60];(' . $body . ');out center tags 400;';
	}
}

if ( ! function_exists( 'olzp_map_osm_element' ) ) {
	function olzp_map_osm_element( $el, $fallback_city = '', $fallback_country = '', $keyword = '' ) {
		$t = isset( $el['tags'] ) ? $el['tags'] : array();
		if ( empty( $t['name'] ) || empty( $el['id'] ) ) {
			return null;
		}
		$get = function ( $keys ) use ( $t ) {
			foreach ( $keys as $k ) {
				if ( ! empty( $t[ $k ] ) ) {
					return trim( explode( ';', $t[ $k ] )[0] );
				}
			}
			return '';
		};
		$lat = isset( $el['lat'] ) ? $el['lat'] : ( isset( $el['center']['lat'] ) ? $el['center']['lat'] : null );
		$lng = isset( $el['lon'] ) ? $el['lon'] : ( isset( $el['center']['lon'] ) ? $el['center']['lon'] : null );

		$street   = trim( $get( array( 'addr:street' ) ) . ' ' . $get( array( 'addr:housenumber' ) ) );
		$category = $get( array( 'amenity', 'shop', 'craft', 'office', 'healthcare', 'tourism', 'leisure' ) );
		$city     = $get( array( 'addr:city' ) );

		return array(
			'dedupe_key' => 'osm:' . ( isset( $el['type'] ) ? $el['type'] : 'node' ) . '/' . $el['id'],
			'source'     => 'osm',
			'name'       => $t['name'],
			'category'   => $category ? $category : $keyword,
			'address'    => $street,
			'city'       => $city ? $city : $fallback_city,
			'country'    => $fallback_country,
			'lat'        => null !== $lat ? (float) $lat : null,
			'lng'        => null !== $lng ? (float) $lng : null,
			'phone'      => $get( array( 'phone', 'contact:phone', 'contact:mobile', 'mobile', 'contact:whatsapp' ) ),
			'website'    => $get( array( 'website', 'contact:website', 'url' ) ),
			'email'      => strtolower( $get( array( 'email', 'contact:email' ) ) ),
			'rating'     => null,
			'reviews'    => 0,
		);
	}
}

if ( ! function_exists( 'olzp_osm_search' ) ) {
	function olzp_osm_search( $campaign ) {
		if ( empty( $campaign['lat'] ) || empty( $campaign['lng'] ) ) {
			return new WP_Error( 'olzp_no_geo', 'No se pudo ubicar "' . $campaign['location'] . '" en el mapa.' );
		}
		$q = olzp_osm_build_query( $campaign['osm_tags'], $campaign['keyword'], $campaign['lat'], $campaign['lng'], (int) $campaign['radius_km'] * 1000 );
		if ( '' === $q ) {
			return new WP_Error( 'olzp_osm_query', 'Falta palabra clave o etiquetas OSM.' );
		}
		// Servidores públicos de Overpass: si uno está saturado (429/502/504) se prueba el siguiente.
		$servers = apply_filters(
			'olzp_overpass_servers',
			array(
				'https://overpass-api.de/api/interpreter',
				'https://overpass.private.coffee/api/interpreter',
				'https://overpass.kumi.systems/api/interpreter',
			)
		);
		$start = (int) get_transient( 'olzp_overpass_next' ) % max( 1, count( $servers ) );
		$res   = null;
		$code  = 0;
		for ( $k = 0; $k < count( $servers ); $k++ ) {
			$idx = ( $start + $k ) % count( $servers );
			$res = wp_remote_post(
				$servers[ $idx ],
				array(
					'timeout' => 30,
					'headers' => array( 'User-Agent' => olzp_user_agent() ),
					'body'    => array( 'data' => $q ),
				)
			);
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			if ( 200 === $code ) {
				set_transient( 'olzp_overpass_next', $idx, DAY_IN_SECONDS );
				break;
			}
			set_transient( 'olzp_overpass_next', $idx + 1, DAY_IN_SECONDS );
		}
		if ( 200 !== $code ) {
			$why = is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . $code;
			return new WP_Error( 'olzp_osm_http', 'OpenStreetMap está saturado (' . $why . ' en ' . count( $servers ) . ' servidores); se reintentará en el próximo ciclo.' );
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		list( $city, $country ) = olzp_split_location( $campaign['location'] );
		$items = array();
		$els   = isset( $json['elements'] ) && is_array( $json['elements'] ) ? $json['elements'] : array();
		foreach ( $els as $el ) {
			$item = olzp_map_osm_element( $el, $city, $country, $campaign['keyword'] );
			if ( $item ) {
				$items[] = $item;
			}
		}
		return $items;
	}
}

if ( ! function_exists( 'olzp_grid_points' ) ) {
	/**
	 * Centros de celdas que cubren el círculo (radio y paso en km). El centro va primero.
	 */
	function olzp_grid_points( $lat, $lng, $radius_km, $step_km, $max = 80 ) {
		$lat    = (float) $lat;
		$lng    = (float) $lng;
		$r      = max( 0.5, (float) $radius_km );
		$step   = max( 0.5, (float) $step_km );
		$pts    = array( array( round( $lat, 6 ), round( $lng, 6 ) ) );
		$n      = (int) floor( $r / $step );
		$cells  = array();
		for ( $y = -$n; $y <= $n; $y++ ) {
			for ( $x = -$n; $x <= $n; $x++ ) {
				if ( 0 === $x && 0 === $y ) {
					continue;
				}
				$dx = $x * $step;
				$dy = $y * $step;
				if ( sqrt( $dx * $dx + $dy * $dy ) > $r + $step / 2 ) {
					continue;
				}
				$cells[] = array( $dx * $dx + $dy * $dy, $dy, $dx );
			}
		}
		usort(
			$cells,
			function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		foreach ( $cells as $c ) {
			if ( count( $pts ) >= $max ) {
				break;
			}
			$pts[] = array(
				round( $lat + $c[1] / 111.32, 6 ),
				round( $lng + $c[2] / ( 111.32 * max( 0.01, cos( deg2rad( $lat ) ) ) ), 6 ),
			);
		}
		return $pts;
	}
}

if ( ! function_exists( 'olzp_campaign_variants' ) ) {
	/**
	 * "veterinaria, clínica veterinaria; pet shop" => 3 búsquedas.
	 */
	function olzp_campaign_variants( $keyword ) {
		$parts = preg_split( '/[,;\n\r|]+/', (string) $keyword );
		$out   = array();
		foreach ( $parts as $p ) {
			$p = trim( preg_replace( '/\s+/', ' ', $p ) );
			if ( '' !== $p ) {
				$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $p ) : strtolower( $p );
				if ( ! isset( $out[ $k ] ) ) {
					$out[ $k ] = $p;
				}
			}
		}
		return array_slice( array_values( $out ), 0, 10 );
	}
}

if ( ! function_exists( 'olzp_campaign_combos' ) ) {
	/**
	 * Combinaciones búsqueda × celda. Sin cuadrícula: una por palabra clave en toda la ciudad.
	 */
	function olzp_campaign_combos( $c ) {
		$variants = olzp_campaign_variants( $c['keyword'] );
		$points   = array( null );
		if ( ! empty( $c['grid'] ) && ! empty( $c['lat'] ) && ! empty( $c['lng'] ) ) {
			$points = olzp_grid_points( $c['lat'], $c['lng'], $c['radius_km'], $c['step_km'] );
		}
		$combos = array();
		foreach ( $points as $pt ) {
			foreach ( $variants as $v ) {
				$combos[] = array( 'q' => $v, 'pt' => $pt );
			}
		}
		return $combos;
	}
}

if ( ! function_exists( 'olzp_campaign_cursor' ) ) {
	function olzp_campaign_cursor( $c ) {
		$cur = json_decode( isset( $c['search_cursor'] ) ? (string) $c['search_cursor'] : '', true );
		$cur = is_array( $cur ) ? $cur : array();
		return array_replace_recursive(
			array(
				'g' => array( 'i' => 0, 'token' => '' ),
				's' => array( 'i' => 0, 'page' => 1, 'done' => 0 ),
			),
			$cur
		);
	}
}

if ( ! function_exists( 'olzp_campaign_sources' ) ) {
	function olzp_campaign_sources( $c ) {
		return array_filter( array_map( 'trim', explode( ',', (string) $c['sources'] ) ) );
	}
}

if ( ! function_exists( 'olzp_run_campaign' ) ) {
	/**
	 * Avanza la campaña: varias consultas por llamada (Google Places, Google Maps vía Serper) y OSM una vez.
	 * Devuelve cuántos negocios nuevos encontró.
	 */
	function olzp_run_campaign( $campaign_id, $max_steps = null ) {
		global $wpdb;
		$c = olzp_get_campaign( $campaign_id );
		if ( ! $c ) {
			return 0;
		}
		$t       = olzp_table( 'campaigns' );
		$sources = olzp_campaign_sources( $c );
		$new     = 0;
		$start   = time();
		$steps   = null === $max_steps ? max( 1, (int) olzp_setting( 'search_steps' ) ) : (int) $max_steps;

		if ( empty( $c['lat'] ) ) {
			$geo = olzp_geocode( $c['location'] );
			if ( $geo ) {
				$wpdb->update( $t, array( 'lat' => $geo['lat'], 'lng' => $geo['lng'] ), array( 'id' => $c['id'] ) );
				$c['lat'] = $geo['lat'];
				$c['lng'] = $geo['lng'];
			}
		}

		$combos  = olzp_campaign_combos( $c );
		$total   = count( $combos );
		$cur     = olzp_campaign_cursor( $c );
		$g_on    = in_array( 'google', $sources, true ) && ! (int) $c['google_done'] && $total;
		$s_on    = in_array( 'gmaps', $sources, true ) && ! (int) $cur['s']['done'] && $total;
		$g_done  = (int) $c['google_done'];
		$save    = function ( $items ) use ( $c, &$new ) {
			foreach ( $items as $item ) {
				list( , $is_new ) = olzp_upsert_prospect( $item, $c['id'] );
				$new += $is_new ? 1 : 0;
			}
		};

		while ( $steps > 0 && ( $g_on || $s_on ) && time() - $start < 45 ) {
			if ( $g_on ) {
				$combo = $combos[ min( $cur['g']['i'], $total - 1 ) ];
				olzp_live( 'buscando', 'Google Places: «' . $combo['q'] . '» en ' . $c['location'] . ' · búsqueda ' . ( $cur['g']['i'] + 1 ) . ' de ' . $total );
				$r     = olzp_google_search_page( $c, array( 'q' => $combo['q'], 'pt' => $combo['pt'], 'token' => $cur['g']['token'] ) );
				$steps--;
				if ( is_wp_error( $r ) ) {
					olzp_log_once_daily( $r->get_error_code(), 'Campaña "' . $c['name'] . '": ' . $r->get_error_message() );
					$g_on = false;
					if ( 'olzp_no_key' === $r->get_error_code() ) {
						$g_done = 1;
					}
				} else {
					$save( $r['items'] );
					if ( '' !== $r['next'] ) {
						$cur['g']['token'] = $r['next'];
					} else {
						$cur['g']['i']++;
						$cur['g']['token'] = '';
						if ( $cur['g']['i'] >= $total ) {
							$g_done = 1;
							$g_on   = false;
						}
					}
				}
			}
			if ( $s_on && $steps > 0 ) {
				$combo = $combos[ min( $cur['s']['i'], $total - 1 ) ];
				olzp_live( 'buscando', 'Google Maps: «' . $combo['q'] . '» en ' . $c['location'] . ' · búsqueda ' . ( $cur['s']['i'] + 1 ) . ' de ' . $total . ', página ' . $cur['s']['page'] );
				$r     = olzp_serper_maps( $c, $combo['q'], $combo['pt'], $cur['s']['page'] );
				$steps--;
				if ( is_wp_error( $r ) ) {
					olzp_log_once_daily( $r->get_error_code(), 'Campaña "' . $c['name'] . '" (Google Maps): ' . $r->get_error_message() );
					$s_on = false;
					if ( 'olzp_no_serper' === $r->get_error_code() ) {
						$cur['s']['done'] = 1;
					}
				} else {
					$save( $r );
					if ( count( $r ) >= 15 && $cur['s']['page'] < 3 ) {
						$cur['s']['page']++;
					} else {
						$cur['s']['i']++;
						$cur['s']['page'] = 1;
						if ( $cur['s']['i'] >= $total ) {
							$cur['s']['done'] = 1;
							$s_on             = false;
						}
					}
				}
			}
		}

		$osm_done = (int) $c['osm_done'];
		if ( in_array( 'osm', $sources, true ) && ! $osm_done ) {
			$c['keyword'] = implode( '|', olzp_campaign_variants( $c['keyword'] ) );
			olzp_live( 'buscando', 'OpenStreetMap: negocios en ' . $c['location'] );
			$r            = olzp_osm_search( $c );
			if ( is_wp_error( $r ) ) {
				olzp_log( 'Campaña "' . $c['name'] . '": ' . $r->get_error_message(), 'error' );
				if ( 'olzp_osm_http' !== $r->get_error_code() ) {
					$osm_done = 1;
				}
			} else {
				$save( $r );
				$osm_done = 1;
			}
		}

		$wpdb->update(
			$t,
			array(
				'search_cursor' => wp_json_encode( $cur ),
				'google_done'   => $g_done,
				'google_token'  => $cur['g']['token'],
				'osm_done'      => $osm_done,
			),
			array( 'id' => $c['id'] )
		);
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET found = found + %d, last_run = %s WHERE id = %d", $new, olzp_now(), $c['id'] ) );
		if ( $new ) {
			olzp_log( 'Campaña "' . $c['name'] . '": ' . $new . ' negocios nuevos.' );
		}
		return $new;
	}
}

if ( ! function_exists( 'olzp_campaign_progress' ) ) {
	/**
	 * Avance de la búsqueda: [hechas, total] de combinaciones de la fuente más atrasada.
	 */
	function olzp_campaign_progress( $c ) {
		$total = count( olzp_campaign_combos( $c ) );
		$cur   = olzp_campaign_cursor( $c );
		$src   = olzp_campaign_sources( $c );
		$done  = $total;
		if ( in_array( 'google', $src, true ) && ! (int) $c['google_done'] ) {
			$done = min( $done, (int) $cur['g']['i'] );
		}
		if ( in_array( 'gmaps', $src, true ) && ! (int) $cur['s']['done'] ) {
			$done = min( $done, (int) $cur['s']['i'] );
		}
		if ( in_array( 'movil', $src, true ) ) {
			$mc = olzp_mobile_cursor( $c['id'] );
			if ( ! $mc['done'] ) {
				$done = min( $done, (int) $mc['i'] );
			}
		}
		return array( $done, $total );
	}
}

if ( ! function_exists( 'olzp_campaign_pending' ) ) {
	function olzp_campaign_pending( $c ) {
		$sources = olzp_campaign_sources( $c );
		$cur     = olzp_campaign_cursor( $c );
		return ( in_array( 'google', $sources, true ) && ! (int) $c['google_done'] )
			|| ( in_array( 'gmaps', $sources, true ) && ! (int) $cur['s']['done'] )
			|| ( in_array( 'osm', $sources, true ) && ! (int) $c['osm_done'] );
	}
}

if ( ! function_exists( 'olzp_mobile_campaign_pending' ) ) {
	/**
	 * La campaña tiene búsquedas pendientes para el teléfono.
	 */
	function olzp_mobile_campaign_pending( $c ) {
		if ( ! in_array( 'movil', olzp_campaign_sources( $c ), true ) ) {
			return false;
		}
		$mc = olzp_mobile_cursor( $c['id'] );
		return ! $mc['done'];
	}
}

if ( ! function_exists( 'olzp_mobile_cursor' ) ) {
	/**
	 * Avance del teléfono en una campaña. Va en su propia opción para no pisarse con el ciclo del servidor.
	 */
	function olzp_mobile_cursor( $campaign_id, $set = null ) {
		$key = 'olzp_mcur_' . (int) $campaign_id;
		if ( is_array( $set ) ) {
			update_option( $key, $set, false );
			return $set;
		}
		$cur = get_option( $key, array() );
		return array_merge( array( 'i' => 0, 'done' => 0, 'tries' => 0, 'found' => 0 ), is_array( $cur ) ? $cur : array() );
	}
}
