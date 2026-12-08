<?php
/**
 * Diseño de los correos con el estilo de OLZ Media.
 *
 * Basado en la plantilla de Sales AI CRM: tablas y estilos en línea, lo único que
 * respetan Gmail y Outlook. Los textos se siguen editando como texto plano en
 * Ajustes → Plantillas; aquí se convierten en un correo con marca:
 *  - una línea que es solo el enlace del diagnóstico se vuelve un botón,
 *  - las líneas que empiezan con «•» se vuelven el recuadro de problemas,
 *  - se agregan firma con foto, bloque de confianza y pie con el motivo del correo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_hex' ) ) {
	function olzp_hex( $color, $fallback ) {
		$color = trim( (string) $color );
		return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color ) ? strtoupper( $color ) : $fallback;
	}
}

if ( ! function_exists( 'olzp_text_on' ) ) {
	/**
	 * Color de texto legible sobre un fondo (negro o blanco según la luminancia).
	 */
	function olzp_text_on( $hex ) {
		$h = ltrim( olzp_hex( $hex, '#F6C200' ), '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$r = hexdec( substr( $h, 0, 2 ) );
		$g = hexdec( substr( $h, 2, 2 ) );
		$b = hexdec( substr( $h, 4, 2 ) );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 150 ? '#07080C' : '#FFFFFF';
	}
}

if ( ! function_exists( 'olzp_brand_palette' ) ) {
	function olzp_brand_palette() {
		return array( '#F6C200', '#F07820', '#E84040', '#2B59C3', '#00D4D4' );
	}
}

if ( ! function_exists( 'olzp_logo_html' ) ) {
	/**
	 * Logo para correo: la imagen si hay, si no el logo de OLZ Media hecho con tablas
	 * (cinco cuadros de color + «olz.media»), que se ve aunque el correo bloquee imágenes.
	 */
	function olzp_logo_html( $s, $dark ) {
		$name = trim( (string) $s['brand_name'] ) ? trim( (string) $s['brand_name'] ) : olzp_brand( 'name' );
		if ( ! empty( $s['logo_url'] ) ) {
			return '<img src="' . esc_url( $s['logo_url'] ) . '" alt="' . esc_attr( $name ) . '" style="max-height:38px;max-width:200px;width:auto;height:auto;border:0;display:block">';
		}
		$ink   = $dark ? '#FFFFFF' : '#0A0B0F';
		$muted = $dark ? 'rgba(232,236,239,.55)' : '#6B7280';
		$mono  = "'JetBrains Mono',Consolas,'Courier New',monospace";
		$dots  = '';
		foreach ( olzp_brand_palette() as $c ) {
			$dots .= '<td style="width:7px;height:7px;background:' . $c . ';border-radius:2px;font-size:0;line-height:0">&nbsp;</td><td style="width:1px;font-size:0">&nbsp;</td>';
		}
		$norm = strtolower( preg_replace( '/[^a-z]/i', '', $name ) );
		if ( 'olzmedia' !== $norm ) {
			// Otras marcas: cuadro de su color con la inicial + el nombre (se ve aunque el correo bloquee imágenes).
			$bc   = olzp_hex( $s['brand_color'], '#1E2A4E' );
			$ini  = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
			return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
				. '<td style="vertical-align:middle;padding-right:10px"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="width:30px;height:30px;background:' . $bc . ';border-radius:8px;font-family:' . $mono . ';font-weight:800;font-size:16px;line-height:30px;color:' . olzp_text_on( $bc ) . '">' . esc_html( $ini ) . '</td></tr></table></td>'
				. '<td style="vertical-align:middle;font-family:' . $mono . ';font-weight:800;font-size:19px;letter-spacing:-.3px;white-space:nowrap;color:' . $ink . '">' . esc_html( $name ) . '</td>'
				. '</tr></table>';
		}
		if ( 'olzmedia' === $norm ) {
			$text = '<span style="color:' . $ink . '">olz</span><span style="color:' . esc_attr( olzp_hex( $s['accent_color'], '#00D4D4' ) ) . '">.</span><span style="color:' . $muted . '">media</span>';
		} else {
			$text = '<span style="color:' . $ink . '">' . esc_html( $name ) . '</span>';
		}
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
			. '<td style="vertical-align:middle;padding-right:10px"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . $dots . '</tr></table></td>'
			. '<td style="vertical-align:middle;font-family:' . $mono . ';font-weight:800;font-size:19px;letter-spacing:-.3px;white-space:nowrap">' . $text . '</td>'
			. '</tr></table>';
	}
}

if ( ! function_exists( 'olzp_issue_severity_map' ) ) {
	/**
	 * Texto del problema => color del punto, para pintar el recuadro según la gravedad.
	 */
	function olzp_issue_severity_map( $p ) {
		$cat = olzp_issue_catalog();
		$map = array();
		foreach ( olzp_decode_issues( isset( $p['issues'] ) ? $p['issues'] : '' ) as $i ) {
			if ( ! isset( $cat[ $i['code'] ] ) ) {
				continue;
			}
			$c                              = $cat[ $i['code'] ];
			$map[ olzp_issue_text( $i ) ] = $c[2] ? '#E84040' : ( $c[1] >= 20 ? '#F07820' : '#94A3B8' );
		}
		return $map;
	}
}

if ( ! function_exists( 'olzp_mail_diag_data' ) ) {
	/** Lo que va del diagnóstico dentro del correo: notas (velocidad, Google…) y hasta 4 problemas con su solución. */
	function olzp_mail_diag_data( $p ) {
		$cat    = olzp_issue_catalog();
		$fixes  = function_exists( 'olzp_issue_fixes' ) ? olzp_issue_fixes() : array();
		$issues = array();
		$list   = olzp_decode_issues( isset( $p['issues'] ) ? $p['issues'] : '' );
		usort(
			$list,
			function ( $a, $b ) use ( $cat ) {
				$wa = isset( $cat[ $a['code'] ] ) ? (int) $cat[ $a['code'] ][1] + ( $cat[ $a['code'] ][2] ? 100 : 0 ) : 0;
				$wb = isset( $cat[ $b['code'] ] ) ? (int) $cat[ $b['code'] ][1] + ( $cat[ $b['code'] ][2] ? 100 : 0 ) : 0;
				return $wb - $wa;
			}
		);
		foreach ( $list as $i ) {
			if ( ! isset( $cat[ $i['code'] ] ) || count( $issues ) >= 4 ) {
				continue;
			}
			$c        = $cat[ $i['code'] ];
			$issues[] = array(
				'title' => olzp_issue_text( $i ),
				'why'   => (string) $c[4],
				'fix'   => isset( $fixes[ $i['code'] ] ) ? (string) $fixes[ $i['code'] ] : '',
				'color' => $c[2] ? '#E84040' : ( $c[1] >= 20 ? '#F07820' : '#94A3B8' ),
			);
		}
		$a      = json_decode( (string) ( isset( $p['audit'] ) ? $p['audit'] : '' ), true );
		$scores = array();
		if ( is_array( $a ) ) {
			foreach ( array( 'perf' => 'Velocidad en celular', 'seo' => 'Aparecer en Google', 'bp' => 'Buenas prácticas' ) as $k => $l ) {
				if ( isset( $a[ $k ] ) && null !== $a[ $k ] ) {
					$scores[] = array( 'label' => $l, 'value' => (int) $a[ $k ] );
				}
			}
		}
		$http = function ( $u ) {
			return is_string( $u ) && preg_match( '#^https?://#i', $u ) ? $u : '';
		};
		$shots = array(
			'pc'     => is_array( $a ) && isset( $a['shot_pc_url'] ) ? $http( $a['shot_pc_url'] ) : '',
			'mobile' => is_array( $a ) && isset( $a['shot_url'] ) ? $http( $a['shot_url'] ) : '',
		);
		// Sin web (o sin capturas): un trabajo nuestro como ejemplo de cómo podría verse la suya.
		$sample = null;
		if ( '' === $shots['pc'] && '' === $shots['mobile'] && function_exists( 'olzp_portfolio_items' ) ) {
			$pal = function_exists( 'olzp_sector_palette' ) ? olzp_sector_palette( $p ) : array();
			foreach ( olzp_portfolio_items( isset( $pal['niche'] ) ? $pal['niche'] : '', 3 ) as $w ) {
				if ( '' !== $http( $w['img'] ) ) {
					$sample = array( 'img' => $w['img'], 'name' => $w['name'], 'url' => $w['url'] );
					break;
				}
			}
		}
		return array( 'issues' => $issues, 'scores' => $scores, 'shots' => $shots, 'sample' => $sample, 'url' => ! empty( $p['id'] ) || ! empty( $p['audit_slug'] ) ? olzp_audit_url( $p ) : '' );
	}
}

if ( ! function_exists( 'olzp_mail_mockup' ) ) {
	/**
	 * «Así se vería su web nueva»: una mini web con el nombre, rubro y colores del negocio,
	 * hecha con tablas (se ve igual en Gmail, Outlook y el celular, sin imágenes).
	 */
	function olzp_mail_mockup( $p, $go = '' ) {
		$pal    = function_exists( 'olzp_sector_palette' ) ? olzp_sector_palette( $p ) : array( 'main' => '#2B59C3', 'soft' => '#E8EEFF', 'services' => array() );
		$main   = olzp_hex( $pal['main'], '#2B59C3' );
		$soft   = olzp_hex( $pal['soft'], '#E8EEFF' );
		$name   = esc_html( (string) $p['name'] );
		$where  = esc_html( trim( ( isset( $p['category'] ) ? $p['category'] : '' ) . ( ! empty( $p['city'] ) ? ' en ' . $p['city'] : '' ) ) );
		$rating = isset( $p['rating'] ) && (float) $p['rating'] > 0 ? '★ ' . number_format( (float) $p['rating'], 1, ',', '' ) . ( ! empty( $p['reviews'] ) ? ' · ' . (int) $p['reviews'] . ' opiniones en Google' : '' ) : '';
		$dom    = function_exists( 'olzp_mock_domain' ) ? olzp_mock_domain( $p['name'] ) : 'sunegocio.com';
		$mono   = "'JetBrains Mono',Consolas,'Courier New',monospace";
		$srv    = '';
		foreach ( array_slice( (array) $pal['services'], 0, 3 ) as $sv ) {
			$srv .= '<span style="display:inline-block;margin:3px 4px 3px 0;padding:5px 10px;border-radius:99px;background:#FFFFFF;color:' . $main . ';font-size:12px;font-weight:600">' . esc_html( ucfirst( $sv ) ) . '</span>';
		}
		$addr = trim( (string) ( isset( $p['address'] ) ? $p['address'] : '' ) );
		$hrs  = function_exists( 'olzp_note_value' ) ? olzp_note_value( isset( $p['notes'] ) ? $p['notes'] : '', 'horario' ) : '';
		$info = '';
		foreach ( array( 'Dirección' => $addr, 'Horario' => $hrs, 'Teléfono' => isset( $p['phone'] ) ? $p['phone'] : '' ) as $k => $v ) {
			if ( '' !== trim( (string) $v ) ) {
				$info .= '<td valign="top" style="padding:0 8px 0 0;font-size:11px;line-height:1.4;color:#374151"><span style="display:block;color:#9CA3AF;font-size:10px;text-transform:uppercase;letter-spacing:.05em">' . $k . '</span>' . esc_html( function_exists( 'mb_substr' ) ? mb_substr( (string) $v, 0, 60 ) : substr( (string) $v, 0, 60 ) ) . '</td>';
			}
		}
		$site  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #D9DDE3;border-radius:8px;overflow:hidden;background:#FFFFFF">';
		$site .= '<tr><td style="background:#EEF0F3;padding:7px 10px;font-family:' . $mono . ';font-size:10px;color:#6B7280"><span style="color:#E84040">●</span> <span style="color:#F6C200">●</span> <span style="color:#22A06B">●</span> &nbsp;' . esc_html( $dom ) . '</td></tr>';
		$site .= '<tr><td style="padding:10px 14px;border-bottom:1px solid #EEF0F3"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="font-size:14px;font-weight:800;color:' . $main . '">' . $name . '</td><td align="right" style="font-size:10px;color:#9CA3AF">Inicio · Servicios · Contacto</td></tr></table></td></tr>';
		$site .= '<tr><td style="background:' . $main . ';padding:22px 16px">'
			. ( '' !== $where ? '<div style="font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:rgba(255,255,255,.75)">' . $where . '</div>' : '' )
			. '<div style="font-size:22px;line-height:1.2;font-weight:800;color:#FFFFFF;padding:4px 0">' . $name . '</div>'
			. ( '' !== $rating ? '<div style="font-size:12px;color:#FDE68A">' . esc_html( $rating ) . '</div>' : '' )
			. '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:12px"><tr>'
			. '<td style="background:#25D366;border-radius:6px;padding:8px 12px;font-size:12px;font-weight:700;color:#FFFFFF">Escríbanos por WhatsApp</td><td style="width:8px"></td>'
			. '<td style="border:1px solid rgba(255,255,255,.7);border-radius:6px;padding:7px 12px;font-size:12px;font-weight:700;color:#FFFFFF">Cómo llegar</td>'
			. '</tr></table></td></tr>';
		if ( '' !== $srv ) {
			$site .= '<tr><td style="background:' . $soft . ';padding:10px 14px">' . $srv . '</td></tr>';
		}
		if ( '' !== $info ) {
			$site .= '<tr><td style="padding:10px 14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $info . '</tr></table></td></tr>';
		}
		$site .= '</table>';
		if ( $go ) {
			$site = '<a href="' . esc_url( $go ) . '" target="_blank" style="text-decoration:none;color:inherit">' . $site . '</a>';
		}
		return $site;
	}
}

if ( ! function_exists( 'olzp_mail_diag' ) ) {
	/**
	 * El diagnóstico dentro del correo (para quien no entra al enlace): notas y problemas con su solución.
	 * Tablas y estilos en línea para que se vea bien en Gmail, Outlook y el celular.
	 */
	function olzp_mail_diag( $p, $s ) {
		$d = olzp_mail_diag_data( $p );
		if ( ! $d['issues'] && ! $d['scores'] ) {
			return '';
		}
		$brand = olzp_hex( $s['brand_color'], '#F6C200' );
		$mono  = "'JetBrains Mono',Consolas,'Courier New',monospace";
		$where = ! empty( $p['domain'] ) ? $p['domain'] : $p['name'];
		$html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;background:#F7F8FA;border:1px solid #E6E9EE;border-left:3px solid ' . $brand . ';border-radius:8px">';
		$html .= '<tr><td style="padding:14px 16px 4px;font-family:' . $mono . ';font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#6B7280">// Diagnóstico de ' . esc_html( $where ) . '</td></tr>';
		if ( $d['scores'] ) {
			$cells = '';
			foreach ( $d['scores'] as $sc ) {
				$v      = $sc['value'];
				$col    = $v >= 90 ? '#16A34A' : ( $v >= 50 ? '#B7791F' : '#DC2626' );
				$cells .= '<td align="center" style="padding:6px 4px;width:' . floor( 100 / count( $d['scores'] ) ) . '%"><div style="font-family:' . $mono . ';font-size:24px;font-weight:800;line-height:1.1;color:' . $col . '">' . $v . '<span style="font-size:12px;color:#9CA3AF">/100</span></div><div style="font-size:11px;line-height:1.3;color:#6B7280;padding-top:2px">' . esc_html( $sc['label'] ) . '</div></td>';
			}
			$html .= '<tr><td style="padding:6px 12px 8px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF;border:1px solid #E6E9EE;border-radius:8px"><tr>' . $cells . '</tr></table></td></tr>';
		}
		// Capturas de su web (computador y celular), cada una lleva al diagnóstico.
		$go = $d['url'];
		$img = function ( $src, $w, $alt ) use ( $go ) {
			$tag = '<img src="' . esc_url( $src ) . '" width="' . $w . '" alt="' . esc_attr( $alt ) . '" style="display:block;width:100%;max-width:' . $w . 'px;height:auto;border:0;border-radius:6px">';
			return $go ? '<a href="' . esc_url( $go ) . '" target="_blank" style="text-decoration:none">' . $tag . '</a>' : $tag;
		};
		$cap = 'font-size:11px;line-height:1.3;color:#6B7280;padding-top:4px;text-align:center';
		if ( '' !== $d['shots']['pc'] || '' !== $d['shots']['mobile'] ) {
			$cells = '';
			if ( '' !== $d['shots']['pc'] ) {
				$cells .= '<td valign="top" style="width:' . ( '' !== $d['shots']['mobile'] ? '70%' : '100%' ) . ';padding:0 4px">' . $img( $d['shots']['pc'], 360, 'Su web en computador' ) . '<div style="' . $cap . '">Su web en computador</div></td>';
			}
			if ( '' !== $d['shots']['mobile'] ) {
				$cells .= '<td valign="top" style="width:' . ( '' !== $d['shots']['pc'] ? '30%' : '100%' ) . ';padding:0 4px">' . $img( $d['shots']['mobile'], '' !== $d['shots']['pc'] ? 150 : 220, 'Su web en celular' ) . '<div style="' . $cap . '">En celular</div></td>';
			}
			$html .= '<tr><td style="padding:6px 12px 6px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $cells . '</tr></table></td></tr>';
		}
		foreach ( $d['issues'] as $i ) {
			$html .= '<tr><td style="padding:8px 16px">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
				. '<td style="width:16px;vertical-align:top;padding-top:7px"><div style="width:8px;height:8px;border-radius:50%;background:' . $i['color'] . '"></div></td>'
				. '<td style="font-size:14px;line-height:1.5;color:#1F2937"><b>' . esc_html( $i['title'] ) . '</b>'
				. ( '' !== $i['why'] ? '<br><span style="color:#4B5563">' . esc_html( $i['why'] ) . '</span>' : '' )
				. ( '' !== $i['fix'] ? '<br><span style="color:#0B8F8F">✓ ' . esc_html( $i['fix'] ) . '</span>' : '' )
				. '</td></tr></table></td></tr>';
		}
		// Así se vería su web nueva (con sus datos y los colores de su rubro).
		$no_web = '' === $d['shots']['pc'] && '' === $d['shots']['mobile'];
		$html  .= '<tr><td style="padding:10px 16px 4px;font-family:' . $mono . ';font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#6B7280">// ' . ( $no_web ? 'Así podría verse su web' : 'Así se vería renovada' ) . '</td></tr>';
		$html  .= '<tr><td style="padding:4px 12px 4px">' . olzp_mail_mockup( $p, $go ) . '<div style="' . $cap . '">Una idea con los datos que ya tiene en Google. La versión final lleva sus fotos y textos.</div></td></tr>';
		if ( $go ) {
			$html .= '<tr><td style="padding:10px 16px 6px;font-size:14px;line-height:1.5"><a href="' . esc_url( $go ) . '" target="_blank" style="color:#0B8F8F;font-weight:700;text-decoration:underline">Ver el diagnóstico completo →</a><br><span style="font-size:12px;color:#6B7280">Con todos los detalles, cómo está frente a su competencia y ejemplos de nuestro trabajo.</span></td></tr>';
		}
		if ( olzp_setting( 'book_enabled' ) && function_exists( 'olzp_book_url' ) && ( ! empty( $p['id'] ) || ! empty( $p['audit_slug'] ) ) ) {
			$html .= '<tr><td style="padding:4px 16px 16px;font-size:14px;line-height:1.5"><a href="' . esc_url( olzp_book_url( $p ) ) . '" target="_blank" style="color:#0B8F8F;font-weight:700;text-decoration:underline">📅 Agendar una llamada de 15 minutos →</a><br><span style="font-size:12px;color:#6B7280">Usted elige el día y la hora; lo llamo yo.</span></td></tr>';
		} else {
			$html .= '<tr><td style="padding:0 0 10px"></td></tr>';
		}
		return $html . '</table>';
	}
}

if ( ! function_exists( 'olzp_mail_diag_text' ) ) {
	/** Versión en texto (para quien lee el correo sin imágenes ni diseño). */
	function olzp_mail_diag_text( $p ) {
		$d = olzp_mail_diag_data( $p );
		if ( ! $d['issues'] && ! $d['scores'] ) {
			return '';
		}
		$out = array( 'DIAGNÓSTICO DE ' . strtoupper( ! empty( $p['domain'] ) ? $p['domain'] : $p['name'] ) );
		foreach ( $d['scores'] as $sc ) {
			$out[] = $sc['label'] . ': ' . $sc['value'] . '/100';
		}
		foreach ( $d['issues'] as $i ) {
			$out[] = '';
			$out[] = '• ' . $i['title'];
			if ( '' !== $i['why'] ) {
				$out[] = '  ' . $i['why'];
			}
			if ( '' !== $i['fix'] ) {
				$out[] = '  Cómo lo resolvemos: ' . $i['fix'];
			}
		}
		if ( '' !== $d['url'] ) {
			$out[] = '';
			$out[] = 'Diagnóstico completo, con capturas de su web: ' . $d['url'];
		}
		if ( olzp_setting( 'book_enabled' ) && function_exists( 'olzp_book_url' ) && ( ! empty( $p['id'] ) || ! empty( $p['audit_slug'] ) ) ) {
			$out[] = 'Agendar una llamada de 15 minutos: ' . olzp_book_url( $p );
		}
		return implode( "\n", $out );
	}
}

if ( ! function_exists( 'olzp_mail_button' ) ) {
	function olzp_mail_button( $url, $label, $color ) {
		$fg = olzp_text_on( $color );
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 8px"><tr>'
			. '<td style="background:' . esc_attr( $color ) . ';border-radius:8px">'
			. '<a href="' . esc_url( $url ) . '" style="display:inline-block;padding:14px 26px;font-family:\'JetBrains Mono\',Consolas,\'Courier New\',monospace;font-size:15px;font-weight:700;color:' . esc_attr( $fg ) . ';text-decoration:none;border-radius:8px">' . esc_html( $label ) . ' &rarr;</a>'
			. '</td></tr></table>'
			. '<p style="margin:0 0 18px;font-size:12px;line-height:1.5;color:#8A94A6">Si el botón no abre, copie este enlace: <a href="' . esc_url( $url ) . '" style="color:#8A94A6;word-break:break-all">' . esc_html( $url ) . '</a></p>';
	}
}

if ( ! function_exists( 'olzp_mail_shot' ) ) {
	/**
	 * Miniatura de su web (captura del diagnóstico) que lleva al diagnóstico. Vacío si no hay captura.
	 */
	function olzp_mail_shot( $p, $url, $s ) {
		if ( empty( $s['mail_shot'] ) || empty( $p['audit'] ) ) {
			return '';
		}
		$a   = json_decode( (string) $p['audit'], true );
		$img = is_array( $a ) ? ( ! empty( $a['shot_pc_url'] ) ? $a['shot_pc_url'] : ( ! empty( $a['shot_url'] ) ? $a['shot_url'] : '' ) ) : '';
		if ( ! $img || ! preg_match( '#^https?://#i', $img ) ) {
			return '';
		}
		$w = ! empty( $a['shot_pc_url'] ) ? 520 : 220;
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 14px"><tr><td style="border:1px solid #E6E9EE;border-radius:8px;overflow:hidden;background:#F7F8FA">'
			. '<a href="' . esc_url( $url ) . '" style="text-decoration:none"><img src="' . esc_url( $img ) . '" width="' . $w . '" alt="Así se ve hoy ' . esc_attr( $p['domain'] ? $p['domain'] : $p['name'] ) . '" style="display:block;width:100%;max-width:' . $w . 'px;height:auto;border:0;border-radius:8px 8px 0 0"></a>'
			. '<div style="padding:8px 12px;font-size:12px;color:#6B7280;font-family:Arial,sans-serif">Así se ve hoy ' . esc_html( $p['domain'] ? $p['domain'] : 'su web' ) . ' · toque para ver el diagnóstico</div>'
			. '</td></tr></table>';
	}
}

if ( ! function_exists( 'olzp_mail_body_blocks' ) ) {
	/**
	 * Convierte el texto plano de la plantilla en bloques HTML con estilo.
	 */
	function olzp_mail_body_blocks( $body, $p, $s ) {
		$brand  = olzp_hex( $s['brand_color'], '#F6C200' );
		$link   = olzp_hex( $s['accent_color'], '#00D4D4' );
		$link   = '#00D4D4' === $link ? '#0B8F8F' : $link; // El cian puro se lee mal sobre blanco.
		$sev    = olzp_issue_severity_map( $p );
		$paras  = preg_split( "/\n\s*\n/", str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $body ) ) );
		$html   = '';
		$pstyle = 'margin:0 0 16px;font-size:15px;line-height:1.65;color:#2B3440';
		$diag   = ! empty( $s['_diag'] ) ? olzp_mail_diag( $p, $s ) : '';
		foreach ( $paras as $para ) {
			$para = trim( $para );
			if ( '' === $para ) {
				continue;
			}
			$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $para ) ), 'strlen' ) );

			// Recuadro de problemas.
			$bullets = array_filter(
				$lines,
				function ( $l ) {
					return 0 === strpos( $l, '•' ) || 0 === strpos( $l, '- ' );
				}
			);
			if ( count( $bullets ) === count( $lines ) && '' !== $diag ) {
				$html     .= $diag; // El diagnóstico completo reemplaza la lista corta.
				$diag      = '';
				$diag_done = true;
				continue;
			}
			if ( count( $bullets ) === count( $lines ) ) {
				$rows = '';
				foreach ( $lines as $l ) {
					$txt   = trim( preg_replace( '/^(•|- )\s*/u', '', $l ) );
					$dot   = isset( $sev[ $txt ] ) ? $sev[ $txt ] : '#F07820';
					$rows .= '<tr><td style="width:18px;vertical-align:top;padding:9px 0 9px 16px"><div style="width:8px;height:8px;border-radius:50%;background:' . $dot . ';margin-top:7px"></div></td>'
						. '<td style="padding:8px 16px 8px 6px;font-size:14px;line-height:1.55;color:#1F2937">' . esc_html( $txt ) . '</td></tr>';
				}
				$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;background:#F7F8FA;border:1px solid #E6E9EE;border-left:3px solid ' . $brand . ';border-radius:8px">'
					. '<tr><td colspan="2" style="padding:12px 16px 2px;font-family:\'JetBrains Mono\',Consolas,monospace;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#6B7280">// Lo que encontramos</td></tr>'
					. $rows . '<tr><td colspan="2" style="height:6px;font-size:0;line-height:0">&nbsp;</td></tr></table>';
				continue;
			}

			// Un enlace solo en el párrafo: botón.
			if ( 1 === count( $lines ) && preg_match( '#^https?://\S+$#i', $lines[0] ) ) {
				$had   = '' !== $diag || ! empty( $diag_done );
				$html .= $diag;
				$diag  = '';
				if ( ! $had || false === strpos( $html, 'Su web en computador' ) && false === strpos( $html, 'Su web en celular' ) ) {
					$html .= olzp_mail_shot( $p, $lines[0], $s ); // La miniatura solo si el diagnóstico no trae las capturas.
				}
				$html .= olzp_mail_button( $lines[0], $s['cta_label'] ? $s['cta_label'] : 'Ver mi diagnóstico', $brand );
				continue;
			}

			$txt   = nl2br( esc_html( implode( "\n", $lines ) ) );
			$txt   = preg_replace( '#(https?://[^\s<]+)#i', '<a href="$1" style="color:' . $link . ';text-decoration:underline">$1</a>', $txt );
			$html .= '<p style="' . $pstyle . '">' . $txt . '</p>';
		}
		return $html . $diag; // Si la plantilla no tiene lista ni botón, va al final.
	}
}

if ( ! function_exists( 'olzp_format_phone' ) ) {
	/**
	 * Número legible con prefijo: 573001830541 => +57 300 183 0541.
	 */
	function olzp_format_phone( $phone ) {
		$d = olzp_normalize_phone( $phone );
		if ( strlen( $d ) < 7 ) {
			return '';
		}
		$prefixes = array(
			'57'  => array( 3, 3, 4 ),
			'58'  => array( 3, 3, 4 ),
			'507' => array( 4, 4 ),
			'52'  => array( 2, 4, 4 ),
			'51'  => array( 3, 3, 3 ),
			'593' => array( 2, 3, 4 ),
			'56'  => array( 1, 4, 4 ),
			'54'  => array( 2, 4, 4 ),
			'34'  => array( 3, 3, 3 ),
			'1'   => array( 3, 3, 4 ),
		);
		foreach ( $prefixes as $cc => $groups ) {
			$rest = substr( $d, strlen( $cc ) );
			if ( 0 === strpos( $d, (string) $cc ) && strlen( $rest ) === array_sum( $groups ) ) {
				$parts = array();
				$pos   = 0;
				foreach ( $groups as $g ) {
					$parts[] = substr( $rest, $pos, $g );
					$pos    += $g;
				}
				return '+' . $cc . ' ' . implode( ' ', $parts );
			}
		}
		return '+' . trim( chunk_split( $d, 3, ' ' ) );
	}
}

if ( ! function_exists( 'olzp_social_links' ) ) {
	/**
	 * Redes sociales configuradas: [nombre, url].
	 */
	function olzp_social_links( $s ) {
		$nets = array(
			'social_instagram' => 'Instagram',
			'social_facebook'  => 'Facebook',
			'social_linkedin'  => 'LinkedIn',
			'social_tiktok'    => 'TikTok',
			'social_youtube'   => 'YouTube',
			'social_x'         => 'X',
		);
		$out = array();
		foreach ( $nets as $k => $label ) {
			$url = isset( $s[ $k ] ) ? trim( (string) $s[ $k ] ) : '';
			if ( '' !== $url && preg_match( '#^https?://#i', $url ) ) {
				$out[] = array( $label, $url );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_mail_contact_links' ) ) {
	function olzp_mail_contact_links( $s ) {
		$out = array();
		if ( ! empty( $s['cta_whatsapp'] ) && strlen( olzp_normalize_phone( $s['cta_whatsapp'] ) ) >= 7 ) {
			$out[] = array( 'WhatsApp ' . olzp_format_phone( $s['cta_whatsapp'] ), 'https://wa.me/' . olzp_normalize_phone( $s['cta_whatsapp'] ) );
		}
		if ( ! empty( $s['site_url'] ) ) {
			$out[] = array( preg_replace( '#^https?://(www\.)?#i', '', untrailingslashit( $s['site_url'] ) ), $s['site_url'] );
		}
		$mail = is_email( $s['reply_to'] ) ? $s['reply_to'] : ( is_email( $s['from_email'] ) ? $s['from_email'] : '' );
		if ( $mail ) {
			$out[] = array( $mail, 'mailto:' . $mail );
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_render_email' ) ) {
	/**
	 * Correo completo con la marca. $pixel: URL del píxel de apertura (opcional).
	 */
	function olzp_render_email( $body, $p, $s, $pixel = '' ) {
		$theme  = in_array( $s['mail_theme'], array( 'oscuro', 'claro', 'color' ), true ) ? $s['mail_theme'] : 'oscuro';
		$brand  = olzp_hex( $s['brand_color'], '#F6C200' );
		$accent = olzp_hex( $s['accent_color'], '#00D4D4' );
		$head   = 'oscuro' === $theme ? '#0A0B0F' : ( 'color' === $theme ? $brand : '#FFFFFF' );
		$dark   = 'claro' !== $theme && ( 'oscuro' === $theme || '#FFFFFF' === olzp_text_on( $brand ) );
		$sub    = $dark ? 'rgba(232,236,239,.6)' : '#6B7280';
		$sans   = "-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Helvetica,Arial,sans-serif";
		$mono   = "'JetBrains Mono',Consolas,'Courier New',monospace";
		$name   = trim( (string) $s['brand_name'] ) ? trim( (string) $s['brand_name'] ) : olzp_brand( 'name' );

		// Franja con los cinco colores de la marca (celdas: Outlook no muestra degradados).
		$strip = '';
		foreach ( ( function_exists( 'olzp_brand_strip' ) ? olzp_brand_strip( $s ) : olzp_brand_palette() ) as $c ) {
			$strip .= '<td width="20%" style="height:4px;background:' . $c . ';font-size:0;line-height:0">&nbsp;</td>';
		}

		$header = '<tr><td style="background:' . $head . ';padding:22px 32px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
			. '<td style="vertical-align:middle">' . olzp_logo_html( $s, $dark ) . '</td>'
			. '<td align="right" style="vertical-align:middle;font-family:' . $mono . ';font-size:11px;color:' . $sub . ';white-space:nowrap">' . esc_html( ! empty( $s['_tag'] ) ? $s['_tag'] : ( function_exists( 'olzp_brand' ) ? olzp_brand( 'tag' ) : '// diagnóstico web' ) ) . '</td>'
			. '</tr></table></td></tr>';

		$content = '<tr><td style="padding:30px 32px 8px;font-family:' . $sans . '">' . olzp_mail_body_blocks( $body, $p, $s ) . '</td></tr>';

		// Firma estilo OLZ Media: logo, contacto y redes. Nada más.
		$sig = '';
		if ( ! empty( $s['sig_card'] ) ) {
			$rows = '';
			foreach ( olzp_mail_contact_links( $s ) as $l ) {
				$label  = 0 === strpos( $l[1], 'https://wa.me/' ) ? 'WhatsApp' : ( 0 === strpos( $l[1], 'mailto:' ) ? 'Correo' : 'Web' );
				$value  = 'WhatsApp' === $label ? olzp_format_phone( $s['cta_whatsapp'] ) : $l[0];
				$rows  .= '<tr><td style="padding:3px 14px 3px 0;font-family:' . $mono . ';font-size:11px;color:rgba(232,236,239,.45);white-space:nowrap;vertical-align:top">' . esc_html( $label ) . '</td>'
					. '<td style="padding:3px 0;font-family:' . $sans . ';font-size:14px;vertical-align:top"><a href="' . esc_url( $l[1] ) . '" style="color:' . ( 'WhatsApp' === $label ? '#3FD48F' : '#E8ECEF' ) . ';text-decoration:none;font-weight:600">' . esc_html( $value ) . '</a></td></tr>';
			}
			$social = '';
			foreach ( olzp_social_links( $s ) as $n ) {
				$social .= '<td style="padding:0 6px 0 0"><a href="' . esc_url( $n[1] ) . '" style="display:inline-block;padding:5px 10px;border:1px solid rgba(255,255,255,.18);border-radius:6px;font-family:' . $mono . ';font-size:11px;color:' . $accent . ';text-decoration:none">' . esc_html( $n[0] ) . '</a></td>';
			}
			$who = trim( (string) $s['sig_name'] ) ? esc_html( $s['sig_name'] ) . ( $s['sig_role'] ? ' <span style="color:rgba(232,236,239,.45)">· ' . esc_html( $s['sig_role'] ) . '</span>' : '' ) : '';
			$sig = '<tr><td style="padding:0 32px 26px">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0A0B0F;border-radius:10px"><tr><td style="padding:18px 20px">'
				. olzp_logo_html( $s, true )
				. ( $who ? '<div style="margin:10px 0 0;font-family:' . $sans . ';font-size:13px;color:#E8ECEF">' . $who . '</div>' : '' )
				. ( $rows ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:12px">' . $rows . '</table>' : '' )
				. ( $social ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:14px"><tr>' . $social . '</tr></table>' : '' )
				. '</td></tr></table></td></tr>';
		}

		// Pie.
		$unsub = ! empty( $p['token'] ) ? olzp_unsub_url( $p ) : '';
		$foot  = '<tr><td style="padding:18px 32px 24px;background:#F7F8FA;border-top:1px solid #E6E9EE;font-family:' . $sans . ';font-size:12px;line-height:1.6;color:#8A94A6">'
			. ( $s['legal_footer'] ? '<div style="color:#5B6474">' . esc_html( $s['legal_footer'] ) . '</div>' : '' )
			. ( $s['reason_line'] ? '<div style="margin-top:4px">' . esc_html( $s['reason_line'] ) . '</div>' : '' )
			. ( $unsub ? '<div style="margin-top:8px"><a href="' . esc_url( $unsub ) . '" style="color:#8A94A6;text-decoration:underline">No quiero recibir más correos</a></div>' : '' )
			. '</td></tr>';

		$img = $pixel ? '<img src="' . esc_url( $pixel ) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">' : '';

		return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="x-apple-disable-message-reformatting"><meta name="color-scheme" content="light"><title>' . esc_html( $name ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#EEF1F5;-webkit-font-smoothing:antialiased">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#EEF1F5"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#FFFFFF;border-radius:14px;overflow:hidden;box-shadow:0 1px 3px rgba(16,24,40,.08)">'
			. '<tr><td style="padding:0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $strip . '</tr></table></td></tr>'
			. $header . $content . $sig . $foot
			. '</table>' . $img
			. '</td></tr></table></body></html>';
	}
}

if ( ! function_exists( 'olzp_email_plain' ) ) {
	/**
	 * Versión en texto plano (ayuda a no caer en spam y a lectores de correo simples).
	 */
	function olzp_email_plain( $body, $p, $s ) {
		$txt = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $body ) );
		if ( ! empty( $s['_diag'] ) && function_exists( 'olzp_mail_diag_text' ) && '' !== ( $dt = olzp_mail_diag_text( $p ) ) ) {
			$txt .= "\n\n" . $dt;
		}
		if ( ! empty( $s['sig_card'] ) ) {
			$txt .= "\n" . $s['brand_name'] . ( $s['sig_name'] ? "\n" . $s['sig_name'] . ( $s['sig_role'] ? ' · ' . $s['sig_role'] : '' ) : '' );
			foreach ( olzp_mail_contact_links( $s ) as $l ) {
				if ( 0 === strpos( $l[1], 'mailto:' ) ) {
					$txt .= "\n" . $l[0];
				} elseif ( 0 === strpos( $l[1], 'https://wa.me/' ) ) {
					$txt .= "\n" . $l[0] . ' · ' . $l[1];
				} else {
					$txt .= "\n" . $l[1];
				}
			}
			foreach ( olzp_social_links( $s ) as $n ) {
				$txt .= "\n" . $n[0] . ': ' . $n[1];
			}
		}
		$txt .= "\n\n--\n" . trim( $s['legal_footer'] . "\n" . $s['reason_line'] );
		if ( ! empty( $p['token'] ) ) {
			$txt .= "\nNo quiero recibir más correos: " . olzp_unsub_url( $p );
		}
		return $txt;
	}
}

if ( ! function_exists( 'olzp_sample_prospect' ) ) {
	/**
	 * Prospecto de ejemplo para la vista previa y el correo de prueba.
	 */
	function olzp_sample_prospect( $type = 'problemas' ) {
		$issues = array(
			'sin_web'   => array( array( 'code' => 'sin_web', 'data' => array() ) ),
			'problemas' => array(
				array( 'code' => 'no_movil', 'data' => array() ),
				array( 'code' => 'muy_lenta', 'data' => array( 'seg' => 9 ) ),
				array( 'code' => 'rendimiento_bajo', 'data' => array( 'score' => 28 ) ),
				array( 'code' => 'contenido_viejo', 'data' => array( 'anio' => 2019 ) ),
			),
			'caida'     => array(
				array( 'code' => 'ssl_vencido', 'data' => array() ),
				array( 'code' => 'no_movil', 'data' => array() ),
			),
		);
		$key = isset( $issues[ $type ] ) ? $type : 'problemas';
		return array(
			'id'         => 0,
			'name'       => 'sin_web' === $key ? 'Clínica Veterinaria San Roque' : ( 'caida' === $key ? 'Odontología Sonríe' : 'Restaurante El Fogón' ),
			'city'       => 'Ibagué',
			'category'   => 'sin_web' === $key ? 'Veterinaria' : ( 'caida' === $key ? 'Odontólogo' : 'Restaurante' ),
			'domain'     => 'sin_web' === $key ? '' : ( 'caida' === $key ? 'sonrie.co' : 'elfogon.com.co' ),
			'website'    => 'sin_web' === $key ? '' : ( 'caida' === $key ? 'https://sonrie.co' : 'https://elfogon.com.co' ),
			'reviews'    => 48,
			'token'      => 'ejemplo-de-baja-0000000000',
			'audit_slug' => 'ejemplo-' . $key,
			'issues'     => wp_json_encode( $issues[ $key ] ),
			'phone'      => '',
		);
	}
}

if ( ! function_exists( 'olzp_email_preview' ) ) {
	/**
	 * HTML de vista previa para un paso: sin_web | problemas | caida | seg1 | seg2.
	 */
	function olzp_email_preview( $s, $which = 'problemas' ) {
		$GLOBALS['olzp_settings_override'] = $s;
		$type = in_array( $which, array( 'sin_web', 'problemas', 'caida' ), true ) ? $which : 'problemas';
		$p    = olzp_sample_prospect( $type );
		$step = 'seg1' === $which ? 2 : ( 'seg2' === $which ? 3 : 1 );
		$m1   = olzp_compose( $p, 1 );
		$m    = 1 === $step ? $m1 : olzp_compose( $p, $step, $m1[0] );
		$ps   = olzp_get_settings();
		$ps['_diag'] = 1 === $step && ! empty( $ps['mail_diag'] );
		$html = olzp_render_email( $m[1], $p, $ps );
		unset( $GLOBALS['olzp_settings_override'] );
		$bar = '<div style="font:600 13px/1.4 -apple-system,Segoe UI,Roboto,sans-serif;background:#0A0B0F;color:#E8ECEF;padding:10px 14px">Asunto: <span style="color:#F6C200">' . esc_html( $m[0] ) . '</span></div>';
		return str_replace( '<body style="margin:0;padding:0;background:#EEF1F5;-webkit-font-smoothing:antialiased">', '<body style="margin:0;padding:0;background:#EEF1F5;-webkit-font-smoothing:antialiased">' . $bar, $html );
	}
}
