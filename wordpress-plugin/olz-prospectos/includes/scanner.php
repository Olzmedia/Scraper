<?php
/**
 * Diagnóstico de la web de cada prospecto.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_analyze_html' ) ) {
	/**
	 * Análisis puro del HTML. $ctx: ['https'=>bool, 'latest_wp'=>'6.x', 'year'=>2026].
	 * Devuelve lista de issues [code, data].
	 */
	function olzp_analyze_html( $html, $ctx = array() ) {
		$issues = array();
		$html   = (string) $html;
		$lower  = strtolower( $html );
		$year   = isset( $ctx['year'] ) ? (int) $ctx['year'] : (int) gmdate( 'Y' );

		$parked = array( 'this domain is for sale', 'domain is for sale', 'buy this domain', 'this domain has expired', 'domain has expired', 'domain expired', 'parked free', 'parkingcrew', 'sedoparking', 'dominio está a la venta', 'este dominio está en venta', 'dominio a la venta', 'este dominio ha expirado', 'dominio expirado', 'dominio vencido', 'cuenta suspendida', 'account suspended', 'this account has been suspended', 'hugedomains', 'dan.com' );
		foreach ( $parked as $p ) {
			if ( false !== strpos( $lower, $p ) ) {
				$issues[] = array( 'code' => 'dominio_parqueado', 'data' => array() );
				return $issues;
			}
		}

		$building = array( 'under construction', 'en construcción', 'en construccion', 'coming soon', 'próximamente', 'sitio en mantenimiento', 'website coming soon', 'estamos trabajando en nuestro sitio' );
		$text_len = strlen( trim( preg_replace( '/\s+/', ' ', strip_tags( preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $html ) ) ) ) );
		foreach ( $building as $b ) {
			if ( false !== strpos( $lower, $b ) && $text_len < 3000 ) {
				$issues[] = array( 'code' => 'en_construccion', 'data' => array() );
				break;
			}
		}

		if ( preg_match( '/(fatal error|parse error|warning<\/b>:|<b>warning<\/b>|deprecated<\/b>:|<b>notice<\/b>|error establishing a database connection|uncaught exception)/i', $html ) ) {
			$issues[] = array( 'code' => 'errores_php', 'data' => array() );
		}

		if ( ! preg_match( '/<meta[^>]+name=["\']viewport["\']/i', $html ) ) {
			$issues[] = array( 'code' => 'no_movil', 'data' => array() );
		}

		if ( ! preg_match( '#<title[^>]*>\s*[^<\s][^<]*</title>#i', $html ) ) {
			$issues[] = array( 'code' => 'sin_titulo', 'data' => array() );
		}

		if ( ! preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']\s*[^"\'\s]/i', $html )
			&& ! preg_match( '/<meta[^>]+content=["\']\s*[^"\'\s][^>]+name=["\']description["\']/i', $html ) ) {
			$issues[] = array( 'code' => 'sin_descripcion', 'data' => array() );
		}

		if ( preg_match( '/<meta[^>]+name=["\']generator["\'][^>]+content=["\']WordPress\s+([0-9.]+)/i', $html, $m ) && ! empty( $ctx['latest_wp'] ) ) {
			$ver = $m[1];
			if ( version_compare( olzp_major_minor( $ver ), olzp_major_minor( $ctx['latest_wp'] ), '<' ) ) {
				$issues[] = array( 'code' => 'wp_desactualizado', 'data' => array( 'ver' => $ver ) );
			}
		}

		if ( preg_match_all( '/(?:©|&copy;|&#169;|copyright)\s*(?:[^0-9<]{0,20})((?:19|20)\d{2})(?:\s*[-–]\s*((?:19|20)\d{2}))?/iu', $html, $m, PREG_SET_ORDER ) ) {
			$max = 0;
			foreach ( $m as $row ) {
				$max = max( $max, (int) $row[1], isset( $row[2] ) ? (int) $row[2] : 0 );
			}
			if ( $max && $max <= $year - 2 && $max >= 1995 ) {
				$issues[] = array( 'code' => 'contenido_viejo', 'data' => array( 'anio' => $max ) );
			}
		}

		if ( ! empty( $ctx['https'] ) && preg_match( '/<(?:script|img|link|iframe)[^>]+(?:src|href)=["\']http:\/\//i', $html ) ) {
			$issues[] = array( 'code' => 'contenido_mixto', 'data' => array() );
		}

		if ( preg_match( '/jquery[.-]?1\.[0-9]|\.swf["\']|<frameset|<marquee/i', $html ) ) {
			$issues[] = array( 'code' => 'tecnologia_vieja', 'data' => array() );
		}

		$mb = strlen( $html ) / 1048576;
		if ( $mb > 2.5 ) {
			$issues[] = array( 'code' => 'pesada', 'data' => array( 'mb' => round( $mb, 1 ) ) );
		}

		return $issues;
	}
}

if ( ! function_exists( 'olzp_site_brand' ) ) {
	/**
	 * Nombre del negocio según su propia web (og:site_name o el título), o '' si no está claro.
	 */
	function olzp_site_brand( $html, $domain ) {
		$generic = '/^(inicio|home|bienvenid[oa]s?|welcome|p[aá]gina principal|index|portada|sitio web|website|default)$/iu';
		$clean   = function ( $t ) {
			$t = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( (string) $t ), ENT_QUOTES, 'UTF-8' ) ) );
			return ( strlen( $t ) >= 2 && strlen( $t ) <= 60 ) ? $t : '';
		};
		foreach ( array( '/<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']+)/i', '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:site_name["\']/i', '/<meta[^>]+name=["\']application-name["\'][^>]+content=["\']([^"\']+)/i' ) as $re ) {
			if ( preg_match( $re, $html, $m ) ) {
				$b = $clean( $m[1] );
				if ( $b && ! preg_match( $generic, $b ) ) {
					return $b;
				}
			}
		}
		if ( ! preg_match( '#<title[^>]*>\s*([^<]*?)\s*</title>#i', $html, $m ) ) {
			return '';
		}
		$parts = array();
		foreach ( preg_split( '/\s+[|–—:·•»-]\s+|\s*\|\s*/u', html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) as $seg ) {
			$seg = $clean( $seg );
			if ( $seg && ! preg_match( $generic, $seg ) ) {
				$parts[] = $seg;
			}
		}
		foreach ( $parts as $seg ) {
			if ( function_exists( 'olzp_domain_matches_name' ) && olzp_domain_matches_name( $domain, $seg ) ) {
				return $seg;
			}
		}
		if ( 1 === count( $parts ) && strlen( $parts[0] ) <= 40 ) {
			return $parts[0];
		}
		return count( $parts ) > 1 ? end( $parts ) : '';
	}
}

if ( ! function_exists( 'olzp_site_checks' ) ) {
	/**
	 * Datos técnicos de la portada para la «Revisión técnica» del diagnóstico (lo bueno y lo malo).
	 */
	function olzp_site_checks( $html ) {
		$html  = (string) $html;
		$lower = strtolower( $html );
		$c     = array();
		$c['viewport']    = (bool) preg_match( '/<meta[^>]+name=["\']viewport["\']/i', $html );
		$c['title']       = preg_match( '#<title[^>]*>\s*([^<]*?)\s*</title>#i', $html, $m ) ? substr( trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ), 0, 90 ) : '';
		$c['description'] = (bool) ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']\s*[^"\'\s]/i', $html ) || preg_match( '/<meta[^>]+content=["\']\s*[^"\'\s][^>]+name=["\']description["\']/i', $html ) );
		$c['h1']          = (bool) preg_match( '/<h1[\s>]/i', $html );
		$c['og']          = (bool) preg_match( '/property=["\']og:(title|image)["\']/i', $html );
		$c['analytics']   = (bool) preg_match( '/googletagmanager\.com|google-analytics\.com|gtag\(|fbq\(/i', $html );
		$c['whatsapp']    = (bool) preg_match( '#wa\.me/|api\.whatsapp\.com|whatsapp://|web\.whatsapp\.com#i', $html );
		$c['tel']         = false !== strpos( $lower, 'href="tel:' ) || false !== strpos( $lower, "href='tel:" );
		$c['map']         = (bool) preg_match( '#google\.[a-z.]+/maps|maps\.app\.goo\.gl|maps\.google\.#i', $html );
		$social           = array();
		foreach ( array( 'facebook', 'instagram', 'tiktok', 'linkedin', 'youtube' ) as $net ) {
			if ( preg_match( '#https?://(www\.)?' . $net . '\.com/[^"\'\s<>]+#i', $html ) ) {
				$social[] = $net;
			}
		}
		$c['social'] = $social;
		$cms         = '';
		if ( preg_match( '/<meta[^>]+name=["\']generator["\'][^>]+content=["\']([^"\']{2,40})/i', $html, $m ) ) {
			$cms = trim( $m[1] );
		} elseif ( false !== strpos( $lower, 'wp-content/' ) ) {
			$cms = 'WordPress';
		} elseif ( false !== strpos( $lower, 'wixstatic.com' ) ) {
			$cms = 'Wix';
		} elseif ( false !== strpos( $lower, 'cdn.shopify.com' ) ) {
			$cms = 'Shopify';
		} elseif ( false !== strpos( $lower, 'squarespace' ) ) {
			$cms = 'Squarespace';
		}
		$c['cms']  = substr( $cms, 0, 40 );
		$c['year'] = 0;
		if ( preg_match_all( '/(?:©|&copy;|&#169;|copyright)\s*(?:[^0-9<]{0,20})((?:19|20)\d{2})(?:\s*[-–]\s*((?:19|20)\d{2}))?/iu', $html, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $row ) {
				$c['year'] = max( $c['year'], (int) $row[1], isset( $row[2] ) ? (int) $row[2] : 0 );
			}
		}
		$c['kb']  = (int) round( strlen( $html ) / 1024 );
		$imgs     = preg_match_all( '/<img\b[^>]*>/i', $html, $im );
		$no_alt   = 0;
		foreach ( $imgs ? $im[0] : array() as $tag ) {
			if ( ! preg_match( '/\balt=["\']\s*[^"\'\s]/i', $tag ) ) {
				$no_alt++;
			}
		}
		$c['imgs']        = (int) $imgs;
		$c['imgs_no_alt'] = $no_alt;
		return $c;
	}
}

if ( ! function_exists( 'olzp_major_minor' ) ) {
	function olzp_major_minor( $ver ) {
		$p = explode( '.', (string) $ver );
		return ( isset( $p[0] ) ? (int) $p[0] : 0 ) . '.' . ( isset( $p[1] ) ? (int) $p[1] : 0 );
	}
}

if ( ! function_exists( 'olzp_find_contact_links' ) ) {
	/**
	 * Páginas internas donde suele estar el correo, en orden: contacto, nosotros/sedes y política de datos
	 * (en Colombia la política de tratamiento de datos siempre trae un correo).
	 */
	function olzp_find_contact_links( $html, $base_url, $max = 4 ) {
		if ( ! preg_match_all( '/<a[^>]+href=["\']([^"\'#]+)["\'][^>]*>(.*?)<\/a>/is', (string) $html, $m, PREG_SET_ORDER ) ) {
			return array();
		}
		$groups    = array(
			1 => '/contact|contacto|cont[aá]ctenos|cont[aá]ctanos|escr[ií]benos|escribenos|cotiza|agenda|citas|reserva/i',
			2 => '/nosotros|about|qui[eé]nes|quienes-somos|sedes|ubicaci[oó]n|ubicacion|equipo/i',
			3 => '/privacidad|privacy|tratamiento|datos-personales|datos personales|habeas|aviso-legal|aviso legal|legal|t[eé]rminos|terminos|pol[ií]tica/i',
		);
		$base_host = olzp_normalize_domain( $base_url );
		$found     = array();
		foreach ( $m as $row ) {
			$href = trim( $row[1] );
			$text = strtolower( strip_tags( $row[2] ) );
			if ( preg_match( '/^(mailto|tel|javascript|whatsapp):/i', $href ) || preg_match( '/\.(pdf|jpe?g|png|zip|docx?)(\?|$)/i', $href ) ) {
				continue;
			}
			$prio = 0;
			foreach ( $groups as $g => $re ) {
				if ( preg_match( $re, $href . ' ' . $text ) ) {
					$prio = $g;
					break;
				}
			}
			if ( ! $prio ) {
				continue;
			}
			$abs = olzp_absolute_url( $href, $base_url );
			if ( $abs && olzp_normalize_domain( $abs ) === $base_host && ! isset( $found[ $abs ] ) ) {
				$found[ $abs ] = $prio * 100 + count( $found );
			}
		}
		asort( $found );
		return array_slice( array_keys( $found ), 0, max( 1, (int) $max ) );
	}
}

if ( ! function_exists( 'olzp_absolute_url' ) ) {
	function olzp_absolute_url( $href, $base ) {
		if ( preg_match( '#^https?://#i', $href ) ) {
			return $href;
		}
		$p = parse_url( $base );
		if ( empty( $p['host'] ) ) {
			return '';
		}
		$root = ( isset( $p['scheme'] ) ? $p['scheme'] : 'https' ) . '://' . $p['host'];
		if ( 0 === strpos( $href, '//' ) ) {
			return ( isset( $p['scheme'] ) ? $p['scheme'] : 'https' ) . ':' . $href;
		}
		if ( 0 === strpos( $href, '/' ) ) {
			return $root . $href;
		}
		$path = isset( $p['path'] ) ? preg_replace( '#/[^/]*$#', '/', $p['path'] ) : '/';
		return $root . ( '' === $path ? '/' : $path ) . $href;
	}
}

if ( ! function_exists( 'olzp_has_contact_form' ) ) {
	function olzp_has_contact_form( $html ) {
		return (bool) preg_match( '/<form\b[^>]*>(?:(?!<\/form>).)*<textarea/is', (string) $html );
	}
}

if ( ! function_exists( 'olzp_latest_wp_version' ) ) {
	function olzp_latest_wp_version() {
		$v = get_transient( 'olzp_latest_wp' );
		if ( $v ) {
			return $v;
		}
		$res = wp_remote_get( 'https://api.wordpress.org/core/version-check/1.7/', array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		$v    = isset( $json['offers'][0]['version'] ) ? $json['offers'][0]['version'] : '';
		if ( $v ) {
			set_transient( 'olzp_latest_wp', $v, WEEK_IN_SECONDS );
		}
		return $v;
	}
}

if ( ! function_exists( 'olzp_dns_resolves' ) ) {
	function olzp_dns_resolves( $domain ) {
		if ( function_exists( 'checkdnsrr' ) ) {
			return checkdnsrr( $domain, 'A' ) || checkdnsrr( $domain, 'AAAA' ) || checkdnsrr( 'www.' . $domain, 'A' );
		}
		return gethostbyname( $domain ) !== $domain;
	}
}

if ( ! function_exists( 'olzp_ssl_days_left' ) ) {
	/**
	 * Días que le quedan al certificado SSL (negativo = vencido). null si no hay SSL.
	 */
	function olzp_ssl_days_left( $host ) {
		if ( ! function_exists( 'stream_socket_client' ) || ! function_exists( 'openssl_x509_parse' ) ) {
			return null;
		}
		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
				),
			)
		);
		$errno  = 0;
		$errstr = '';
		$fp     = @stream_socket_client( 'ssl://' . $host . ':443', $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $fp ) {
			return null;
		}
		$params = stream_context_get_params( $fp );
		fclose( $fp );
		if ( empty( $params['options']['ssl']['peer_certificate'] ) ) {
			return null;
		}
		$cert = openssl_x509_parse( $params['options']['ssl']['peer_certificate'] );
		if ( empty( $cert['validTo_time_t'] ) ) {
			return null;
		}
		return (int) floor( ( $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS );
	}
}

if ( ! function_exists( 'olzp_domain_days_left' ) ) {
	/**
	 * Días para el vencimiento del dominio según RDAP. null si el registro no lo publica.
	 */
	function olzp_domain_days_left( $domain ) {
		$parts = explode( '.', $domain );
		if ( count( $parts ) < 2 ) {
			return null;
		}
		$ck     = 'olzp_rdap_' . md5( $domain );
		$cached = get_transient( $ck );
		if ( false !== $cached ) {
			return 'none' === $cached ? null : (int) floor( ( (int) $cached - time() ) / DAY_IN_SECONDS );
		}
		$candidates = array( $domain );
		if ( count( $parts ) > 2 ) {
			$candidates[] = implode( '.', array_slice( $parts, -3 ) );
			$candidates[] = implode( '.', array_slice( $parts, -2 ) );
		}
		foreach ( array_unique( $candidates ) as $d ) {
			$res = wp_remote_get( 'https://rdap.org/domain/' . rawurlencode( $d ), array( 'timeout' => 10, 'redirection' => 3 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				continue;
			}
			$json = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $json['events'] ) ) {
				foreach ( $json['events'] as $e ) {
					if ( isset( $e['eventAction'], $e['eventDate'] ) && 'expiration' === $e['eventAction'] ) {
						$ts = strtotime( $e['eventDate'] );
						if ( $ts ) {
							set_transient( $ck, $ts, 7 * DAY_IN_SECONDS );
							return (int) floor( ( $ts - time() ) / DAY_IN_SECONDS );
						}
					}
				}
			}
			break;
		}
		set_transient( $ck, 'none', 7 * DAY_IN_SECONDS );
		return null;
	}
}

if ( ! function_exists( 'olzp_fetch' ) ) {
	function olzp_fetch( $url, $sslverify = true, $timeout = 20 ) {
		$start = microtime( true );
		$res   = wp_remote_get(
			$url,
			array(
				'timeout'     => (int) $timeout,
				'redirection' => 5,
				'sslverify'   => $sslverify,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
				'limit_response_size' => 4 * 1048576,
			)
		);
		return array( $res, microtime( true ) - $start );
	}
}

if ( ! function_exists( 'olzp_scan_prospect' ) ) {
	/**
	 * Diagnostica un prospecto y guarda el resultado.
	 */
	function olzp_scan_prospect( $id ) {
		$p = olzp_get_prospect( $id );
		if ( ! $p ) {
			return false;
		}
		$issues  = array();
		$checks  = array();
		$rename  = '';
		$emails  = array();
		$email   = $p['email'];
		$form    = '';
		$website = trim( $p['website'] );
		$domain  = olzp_normalize_domain( $website );
		olzp_live( 'diagnosticando', 'Revisando ' . ( $domain ? 'la web ' . $domain . ' de ' : 'a ' ) . $p['name'] );

		if ( '' === $website || '' === $domain ) {
			$issues[] = array( 'code' => 'sin_web', 'data' => array() );
		} elseif ( olzp_is_social_domain( $domain ) ) {
			$issues[] = array( 'code' => 'solo_redes', 'data' => array() );
		} else {
			$resolves = olzp_dns_resolves( $domain );
			$days     = olzp_domain_days_left( $domain );
			$checks['domain_days'] = $days;

			if ( null !== $days && $days < 0 ) {
				$issues[] = array( 'code' => 'dominio_vencido', 'data' => array( 'dominio' => $domain ) );
			} elseif ( ! $resolves ) {
				$issues[] = array( 'code' => 'dns_fallo', 'data' => array( 'dominio' => $domain ) );
			} else {
				if ( null !== $days && $days <= 45 ) {
					$issues[] = array( 'code' => 'dominio_por_vencer', 'data' => array( 'dominio' => $domain, 'dias' => $days ) );
				}
				$url = preg_match( '#^https?://#i', $website ) ? $website : 'https://' . $website;
				$url = preg_replace( '#^http://#i', 'https://', $url );

				list( $res, $secs ) = olzp_fetch( $url, true );
				$ssl_bad            = false;
				if ( is_wp_error( $res ) && preg_match( '/ssl|certificate|cURL error (35|51|58|60)/i', $res->get_error_message() ) ) {
					$ssl_bad            = true;
					list( $res, $secs ) = olzp_fetch( $url, false );
				}
				if ( is_wp_error( $res ) ) {
					list( $res, $secs ) = olzp_fetch( preg_replace( '#^https://#i', 'http://', $url ), false );
				}

				if ( is_wp_error( $res ) ) {
					$issues[] = array( 'code' => 'sin_respuesta', 'data' => array() );
				} else {
					$code      = (int) wp_remote_retrieve_response_code( $res );
					$html      = (string) wp_remote_retrieve_body( $res );
					$final_url = $url;
					if ( isset( $res['http_response'] ) && is_object( $res['http_response'] ) && method_exists( $res['http_response'], 'get_response_object' ) ) {
						$obj = $res['http_response']->get_response_object();
						if ( ! empty( $obj->url ) ) {
							$final_url = $obj->url;
						}
					}
					$is_https = 0 === stripos( $final_url, 'https://' );
					$checks['https'] = $is_https;
					$checks['secs']  = round( (float) $secs, 1 );
					$checks['code']  = $code;

					if ( $code >= 500 ) {
						$issues[] = array( 'code' => 'error_servidor', 'data' => array( 'code' => $code ) );
					} elseif ( 404 === $code || 410 === $code ) {
						$issues[] = array( 'code' => 'error_404', 'data' => array() );
					} elseif ( $code >= 400 && 403 !== $code && 429 !== $code ) {
						$issues[] = array( 'code' => 'error_http', 'data' => array( 'code' => $code ) );
					}

					if ( ! $is_https ) {
						$issues[] = array( 'code' => 'sin_https', 'data' => array() );
					} else {
						$ssl_days = olzp_ssl_days_left( parse_url( $final_url, PHP_URL_HOST ) );
						$checks['ssl_days'] = $ssl_days;
						$checks['ssl_ok']   = ! $ssl_bad && ( null === $ssl_days || $ssl_days >= 0 );
						if ( null !== $ssl_days && $ssl_days < 0 ) {
							$issues[] = array( 'code' => 'ssl_vencido', 'data' => array() );
						} elseif ( $ssl_bad ) {
							$issues[] = array( 'code' => 'ssl_invalido', 'data' => array() );
						} elseif ( null !== $ssl_days && $ssl_days <= 10 ) {
							$issues[] = array( 'code' => 'ssl_por_vencer', 'data' => array( 'dias' => $ssl_days ) );
						}
					}

					if ( $secs > 8 ) {
						$issues[] = array( 'code' => 'muy_lenta', 'data' => array( 'seg' => round( $secs ) ) );
					} elseif ( $secs > 4 ) {
						$issues[] = array( 'code' => 'lenta', 'data' => array( 'seg' => round( $secs, 1 ) ) );
					}

					if ( $code < 400 && '' !== $html ) {
						$issues = array_merge(
							$issues,
							olzp_analyze_html(
								$html,
								array(
									'https'     => $is_https,
									'latest_wp' => olzp_latest_wp_version(),
									'year'      => (int) current_time( 'Y' ),
								)
							)
						);

						$checks = array_merge( $checks, olzp_site_checks( $html ) );
						// En Maps la ficha puede ser de un edificio o una plaza y la web de una empresa que está ahí.
						// Si la web no menciona el nombre de la ficha, se usa el nombre de la web.
						$brand = olzp_site_brand( $html, olzp_normalize_domain( $final_url ) );
						$checks['site_name'] = $brand;
						$title_txt = isset( $checks['title'] ) ? $checks['title'] : '';
						if ( $brand && function_exists( 'olzp_name_in_text' ) && ! olzp_domain_matches_name( $domain, $p['name'] ) && ! olzp_name_in_text( $p['name'], $title_txt . ' ' . $brand ) && ! olzp_name_in_text( $brand, $p['name'] ) ) {
							$rename = $brand;
						}
						$emails = olzp_extract_emails( $html, $domain );
						$pages  = array( $html );
						if ( olzp_has_contact_form( $html ) ) {
							$form = $final_url;
						}
						$best = function () use ( &$emails, $domain ) {
							return $emails && olzp_email_rank( $emails[0], $domain ) >= 10;
						};
						$fetched = 0;
						if ( ! $best() || ! $form ) {
							$links = olzp_find_contact_links( $html, $final_url, 4 );
							if ( ! $links ) {
								// Sin menú legible (web hecha con JavaScript): probamos las rutas de siempre.
								$root  = preg_replace( '#^(https?://[^/]+).*$#i', '$1', $final_url );
								$links = array( $root . '/contacto/', $root . '/contactenos/' );
							}
							foreach ( $links as $link ) {
								// Basta con un correo del dominio; o con cualquiera después de revisar 2 páginas.
								if ( ( $best() && $form ) || ( $emails && $fetched >= 2 ) || ( $best() && $fetched >= 1 ) ) {
									break;
								}
								$fetched++;
								list( $r2 ) = olzp_fetch( $link, false, 12 );
								if ( is_wp_error( $r2 ) || (int) wp_remote_retrieve_response_code( $r2 ) >= 400 ) {
									continue;
								}
								$h2      = (string) wp_remote_retrieve_body( $r2 );
								$pages[] = $h2;
								$emails  = array_values( array_unique( array_merge( $emails, olzp_extract_emails( $h2, $domain ) ) ) );
								usort(
									$emails,
									function ( $a, $b ) use ( $domain ) {
										return olzp_email_rank( $b, $domain ) - olzp_email_rank( $a, $domain );
									}
								);
								if ( ! $form && olzp_has_contact_form( $h2 ) ) {
									$form = $link;
								}
							}
						}
						// Fuera los correos de la agencia que hizo la web («Diseñado por…»).
						$all    = implode( ' ', $pages );
						$emails = array_values(
							array_filter(
								$emails,
								function ( $e ) use ( $all ) {
									return ! olzp_email_is_credit( $all, $e );
								}
							)
						);
					}
				}
			}
		}

		if ( ! $email || ! olzp_email_domain_ok( $email ) ) {
			foreach ( $emails as $cand ) {
				if ( olzp_email_domain_ok( $cand ) ) {
					$email = $cand;
					break;
				}
			}
		}

		$extra = array();
		if ( ! empty( $rename ) && 'cliente' !== $p['status'] ) {
			$extra['name']  = substr( $rename, 0, 190 );
			$extra['notes'] = trim( 'Nombre en Google Maps: ' . $p['name'] . ' (la web ' . $domain . ' es de «' . $rename . '»).' . "\n" . (string) $p['notes'] );
			olzp_log( 'La ficha «' . $p['name'] . '» lleva a la web de «' . $rename . '»: se usará ese nombre.' );
			olzp_event( $id, 'nota', 'Nombre corregido: en Maps figuraba «' . $p['name'] . '», la web es de «' . $rename . '»' );
			// Los correos que aún no salen (seguimientos) también pasan a usar el nombre correcto.
			global $wpdb;
			$qt = olzp_table( 'queue' );
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, subject, body FROM $qt WHERE prospect_id = %d AND status IN ('pendiente','aprobado')", $id ), ARRAY_A ) as $qi ) {
				$wpdb->update(
					$qt,
					array(
						'subject' => str_replace( $p['name'], $rename, (string) $qi['subject'] ),
						'body'    => str_replace( $p['name'], $rename, (string) $qi['body'] ),
					),
					array( 'id' => $qi['id'] )
				);
			}
			$p['name'] = $rename;
		}
		$score = olzp_score_issues( $issues, $p['reviews'] );
		$type  = olzp_message_type( $issues );
		if ( '' === $type || $score < (int) olzp_setting( 'min_score' ) ) {
			$status = 'sin_oportunidad';
		} elseif ( ! $email ) {
			$status = 'sin_contacto';
		} elseif ( ! olzp_email_domain_ok( $email ) ) {
			$status = 'correo_invalido';
		} else {
			$status = 'escaneado';
		}
		if ( in_array( $p['status'], array( 'en_cola', 'contactado', 'respondio', 'cliente', 'descartado', 'baja', 'rebote' ), true ) ) {
			$status = $p['status'];
		}

		olzp_update_prospect(
			$id,
			array(
				'issues'       => wp_json_encode( $issues ),
				'score'        => $score,
				'email'        => substr( (string) $email, 0, 190 ),
				'contact_form' => substr( (string) $form, 0, 255 ),
				'checks'       => $checks ? wp_json_encode( array_merge( $checks, array( 'form' => '' !== $form, 'email_visible' => (bool) $emails ) ) ) : null,
				'domain'       => $domain,
				'status'       => $status,
				'scanned_at'   => olzp_now(),
			) + $extra
		);
		$what = array(
			'escaneado'       => 'listo para contactar',
			'sin_contacto'    => 'sin correo (queda para WhatsApp)',
			'correo_invalido' => 'correo inválido',
			'sin_oportunidad' => 'web en buen estado, se omite',
		);
		olzp_log( 'Revisado ' . $p['name'] . ': ' . ( 'sin_web' === olzp_message_type( $issues ) ? 'sin web' : count( $issues ) . ' problema(s)' ) . ' · ' . ( isset( $what[ $status ] ) ? $what[ $status ] : $status ) . ( $email && 'escaneado' === $status ? ' · ' . $email : '' ) );
		olzp_event( $id, 'revisado', ( 'sin_web' === olzp_message_type( $issues ) ? 'Sin web' : count( $issues ) . ' problema(s)' ) . ' · puntaje ' . $score . ( isset( $what[ $status ] ) ? ' · ' . $what[ $status ] : '' ) );
		do_action( 'olzp_prospect_scanned', $id, $issues, $score );
		return true;
	}
}
