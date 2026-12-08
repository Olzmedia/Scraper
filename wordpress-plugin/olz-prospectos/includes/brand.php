<?php
/**
 * Marca de esta copia del plugin. El mismo código sirve para tres negocios:
 * - olzmedia: vende páginas web (diagnóstico de la web del negocio).
 * - molivoco: invita a los negocios a publicarse en el directorio Molivoco.
 * - ilpedido: ofrece ilpedido (menú y pedidos por WhatsApp) a comida y comercio,
 *   y Agenmarka (agenda de citas por enlace) a salud, belleza y servicios.
 * La marca la fija includes/brand-config.php (lo genera el empaquetado de cada versión).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'OLZP_BRAND' ) && file_exists( __DIR__ . '/brand-config.php' ) ) {
	require __DIR__ . '/brand-config.php';
}
if ( ! defined( 'OLZP_BRAND' ) ) {
	define( 'OLZP_BRAND', 'olzmedia' );
}

if ( ! function_exists( 'olzp_brand_key' ) ) {
	function olzp_brand_key() {
		$k = isset( $GLOBALS['olzp_brand_override'] ) ? (string) $GLOBALS['olzp_brand_override'] : (string) OLZP_BRAND;
		return in_array( $k, array( 'olzmedia', 'molivoco', 'ilpedido', 'agenmarka' ), true ) ? $k : 'olzmedia';
	}
}

if ( ! function_exists( 'olzp_brand' ) ) {
	/** Datos de la marca: name, product, url, domain, about (para mensajes de WhatsApp). */
	function olzp_brand( $key = null ) {
		$all = array(
			'olzmedia' => array(
				'name'    => 'OLZ Media',
				'product' => 'OLZ Prospectos',
				'url'     => 'https://olzmedia.com',
				'domain'  => 'olzmedia.com',
				'about'   => 'por el diagnóstico de su web que le envié',
				'web'     => true,
				'tag'     => '// diagnóstico web',
			),
			'molivoco' => array(
				'name'    => 'Molivoco',
				'product' => 'Molivoco Prospectos',
				'url'     => 'https://molivoco.com',
				'domain'  => 'molivoco.com',
				'about'   => 'para publicar su negocio en Molivoco',
				'web'     => false,
				'tag'     => '// directorio de negocios',
			),
			'ilpedido' => array(
				'name'    => 'ilpedido',
				'product' => 'ilpedido Prospectos',
				'url'     => 'https://ilpedido.com',
				'domain'  => 'ilpedido.com',
				'about'   => 'por lo que le envié para recibir pedidos y citas por WhatsApp',
				'web'     => false,
				'tag'     => '// pedidos por WhatsApp',
			),
			'agenmarka' => array(
				'name'    => 'Agenmarka',
				'product' => 'Agenmarka Prospectos',
				'url'     => 'https://agenmarka.com',
				'domain'  => 'agenmarka.com',
				'about'   => 'por lo que le envié para recibir citas por WhatsApp',
				'web'     => false,
				'tag'     => '// citas por WhatsApp',
			),
		);
		$b = $all[ olzp_brand_key() ];
		return null === $key ? $b : ( isset( $b[ $key ] ) ? $b[ $key ] : '' );
	}
}

if ( ! function_exists( 'olzp_is_web_brand' ) ) {
	/** ¿Esta copia vende páginas web (OLZ Media)? Las otras marcas escriben a todos los negocios, tengan o no buena web. */
	function olzp_is_web_brand() {
		return (bool) olzp_brand( 'web' );
	}
}

if ( ! function_exists( 'olzp_prospect_sector' ) ) {
	function olzp_prospect_sector( $p ) {
		if ( ! function_exists( 'olzp_sector_palette' ) || ! function_exists( 'olzp_niches' ) ) {
			return '';
		}
		$niche = olzp_sector_palette( $p )['niche'];
		$all   = olzp_niches();
		return isset( $all[ $niche ] ) ? (string) $all[ $niche ][0] : '';
	}
}

if ( ! function_exists( 'olzp_brand_offer' ) ) {
	/**
	 * Qué se le ofrece a este negocio: name, url, subject (asunto), que (qué recibe), line (beneficio por rubro).
	 */
	function olzp_brand_offer( $p ) {
		$sector = olzp_prospect_sector( $p );
		$slug   = ! empty( $p['audit_slug'] ) ? $p['audit_slug'] : ( function_exists( 'sanitize_title' ) ? sanitize_title( (string) $p['name'] ) : '' );
		$utm    = '?utm_source=prospectos&utm_medium=correo' . ( $slug ? '&utm_campaign=' . rawurlencode( $slug ) : '' );
		switch ( olzp_brand_key() ) {
			case 'molivoco':
				$lines = array(
					'Comida'              => 'En Molivoco la gente busca dónde comer por zona y categoría: con su ficha ven su menú, fotos, horario y le escriben por WhatsApp en un toque.',
					'Salud'               => 'En Molivoco los pacientes comparan consultorios y clínicas de su zona: con su ficha ven sus servicios, horarios y le escriben por WhatsApp.',
					'Belleza y bienestar' => 'En Molivoco las personas buscan salones, spas y barberías cerca: con su ficha ven sus fotos y servicios y le escriben por WhatsApp para reservar.',
					'Comercio'            => 'En Molivoco los clientes buscan tiendas por categoría y zona: con su ficha y su tienda en línea ven sus productos y le escriben por WhatsApp.',
				);
				return array(
					'key'     => 'molivoco',
					'name'    => 'Molivoco',
					'url'     => 'https://molivoco.com/' . $utm,
					'subject' => 'su negocio ya puede aparecer en Molivoco',
					'que'     => 'clientes',
					'line'    => isset( $lines[ $sector ] ) ? $lines[ $sector ] : 'Molivoco es el directorio donde las personas buscan negocios por categoría y zona: con su ficha lo encuentran, ven sus fotos, horario y ubicación, y le escriben por WhatsApp en un toque.',
				);
			case 'ilpedido':
			case 'agenmarka':
				$services = in_array( $sector, array( 'Salud', 'Belleza y bienestar', 'Servicios', 'Profesionales', 'Turismo y educación' ), true );
				$solo_ag  = 'agenmarka' === olzp_brand_key();
				// ilpedido con «Ofrecer Agenmarka» apagado (porque Agenmarka tiene su propia web y plugin): a servicios no se les escribe.
				$ag_on    = $solo_ag || ! function_exists( 'olzp_setting' ) || (bool) olzp_setting( 'offer_agenmarka' );
				if ( ( $services || $solo_ag ) && ! $ag_on ) {
					return array( 'key' => 'none', 'name' => '', 'url' => '', 'subject' => '', 'que' => '', 'line' => '' );
				}
				if ( $services || $solo_ag ) {
					$lines = array(
						'Salud'               => 'Con Agenmarka sus pacientes eligen el día y la hora en un enlace y la cita le llega a su WhatsApp, con recordatorio para que no falten. Sin llamadas perdidas ni mensajes de ida y vuelta.',
						'Belleza y bienestar' => 'Con Agenmarka sus clientes reservan solos el servicio, el día y la hora desde un enlace en su Instagram o WhatsApp, y la cita le llega confirmada. Menos mensajes, menos citas perdidas.',
					);
					return array(
						'key'     => 'agenmarka',
						'name'    => 'Agenmarka',
						'url'     => 'https://agenmarka.com/' . $utm,
						'subject' => 'citas por WhatsApp sin llamadas perdidas',
						'que'     => 'citas',
						'line'    => isset( $lines[ $sector ] ) ? $lines[ $sector ] : 'Con Agenmarka sus clientes eligen el día y la hora en un enlace y la cita le llega a su WhatsApp, con recordatorio automático. Usted deja de perder clientes por no contestar a tiempo.',
					);
				}
				$lines = array(
					'Comida'   => 'Con ilpedido tiene su menú con fotos y precios en un enlace: el cliente arma su pedido y le llega completo a su WhatsApp, listo para preparar. Sin comisiones por pedido, a diferencia de las apps de domicilios.',
					'Comercio' => 'Con ilpedido tiene su catálogo con fotos y precios en un enlace: el cliente arma su pedido y le llega completo a su WhatsApp. Sin comisiones por venta.',
				);
				return array(
					'key'     => 'ilpedido',
					'name'    => 'ilpedido',
					'url'     => 'https://ilpedido.com/' . $utm,
					'subject' => 'su menú y pedidos por WhatsApp en un enlace',
					'que'     => 'pedidos',
					'line'    => isset( $lines[ $sector ] ) ? $lines[ $sector ] : 'Con ilpedido tiene su menú o catálogo con fotos y precios en un enlace: el cliente arma su pedido y le llega completo a su WhatsApp. Sin comisiones por pedido.',
				);
			default:
				return array(
					'key'     => 'olzmedia',
					'name'    => 'OLZ Media',
					'url'     => 'https://olzmedia.com/',
					'subject' => '',
					'que'     => 'clientes',
					'line'    => '',
				);
		}
	}
}

if ( ! function_exists( 'olzp_brand_templates' ) ) {
	/** Textos de los correos para Molivoco e ilpedido/Agenmarka. */
	function olzp_brand_templates( $brand ) {
		$sign = "\n\nSaludos,\n{firma}";
		if ( 'molivoco' === $brand ) {
			$open = "Hola, equipo de {nombre}:\n\nSoy {remitente}, de Molivoco, el directorio de negocios de {ciudad} y de Latinoamérica. Encontré su negocio en Google Maps{con_resenas}";
			$tail = "\n\n{beneficio}\n\nPublicarlo toma 5 minutos y el plan básico no tiene costo:\n\n{enlace}\n\nSi prefiere, respóndame con su logo y unas fotos y yo lo publico por usted.";
			return array(
				'sin_web_subject'     => '{nombre}: {asunto_oferta}',
				'sin_web_subject_b'   => '¿Sus clientes de {ciudad} lo encuentran en internet, {nombre}?',
				'sin_web_body'        => $open . ' y vi que todavía no tiene página web: una ficha en Molivoco le da presencia en internet desde hoy.' . $tail . $sign,
				'problemas_subject'   => '{nombre}: {asunto_oferta}',
				'problemas_subject_b' => 'Más clientes de {ciudad} para {nombre}',
				'problemas_body'      => $open . ' y me gustaría que también aparezca en Molivoco, enlazado a su web {web}, para que le lleguen más clientes de {ciudad}.' . $tail . $sign,
				'caida_subject'       => '{nombre}: su web {web} no abre (y una solución mientras tanto)',
				'caida_subject_b'     => '{nombre}: {asunto_oferta}',
				'caida_body'          => $open . ". Intenté entrar a {web} y no está funcionando:\n\n{problemas}\n\nMientras la arregla, con una ficha en Molivoco sus clientes pueden seguir encontrándolo y escribiéndole." . $tail . $sign,
				'seg1_subject'        => 'Re: {asunto}',
				'seg1_body'           => "Hola de nuevo, equipo de {nombre}:\n\nLes escribí hace unos días para publicar su negocio en Molivoco. Por si se perdió entre otros correos, aquí está el enlace:\n\n{enlace}\n\nSi me responde con un \"sí\", yo mismo dejo lista su ficha." . $sign,
				'seg2_subject'        => 'Re: {asunto}',
				'seg2_body'           => "Hola, equipo de {nombre}:\n\nEste es mi último mensaje para no llenarles el correo. Cuando quieran aparecer en Molivoco, pueden hacerlo aquí: {enlace}\n\nLes deseo muchos éxitos.\n\n{firma}",
				'wa_template'         => 'Hola, {nombre}. Soy {remitente}, de Molivoco, el directorio de negocios de {ciudad}. Me gustaría publicar su negocio con fotos, horario y su WhatsApp; el plan básico no tiene costo: {enlace} ¿Se lo dejo listo yo?',
			);
		}
		if ( 'ilpedido' === $brand || 'agenmarka' === $brand ) {
			$open = "Hola, equipo de {nombre}:\n\nSoy {remitente}, de {producto}. Encontré su negocio en Google Maps{con_resenas} buscando {rubro_lc} en {ciudad}";
			$tail = "\n\n{beneficio}\n\nAsí funciona y puede crear el suyo aquí:\n\n{enlace}\n\nSi le interesa, se lo dejo listo yo mismo con sus datos: solo responda este correo o escríbame por WhatsApp.";
			return array(
				'sin_web_subject'     => '{nombre}: {asunto_oferta}',
				'sin_web_subject_b'   => '¿{nombre} recibe {que_recibe} por WhatsApp?',
				'sin_web_body'        => $open . '.' . $tail . $sign,
				'problemas_subject'   => '{nombre}: {asunto_oferta}',
				'problemas_subject_b' => '¿{nombre} recibe {que_recibe} por WhatsApp?',
				'problemas_body'      => $open . '. Vi que ya tiene su web {web}: {producto} se suma a ella con un enlace que puede poner en su web, Instagram y WhatsApp.' . $tail . $sign,
				'caida_subject'       => '{nombre}: {asunto_oferta}',
				'caida_subject_b'     => '¿{nombre} recibe {que_recibe} por WhatsApp?',
				'caida_body'          => $open . '. De paso noté que su web {web} no está abriendo; mientras tanto, con {producto} sus clientes pueden seguir escribiéndole.' . $tail . $sign,
				'seg1_subject'        => 'Re: {asunto}',
				'seg1_body'           => "Hola de nuevo, equipo de {nombre}:\n\nLes escribí hace unos días sobre {producto} para recibir {que_recibe} por WhatsApp. Por si se perdió entre otros correos, aquí está:\n\n{enlace}\n\nCon un \"sí\" se lo dejo listo con sus datos." . $sign,
				'seg2_subject'        => 'Re: {asunto}',
				'seg2_body'           => "Hola, equipo de {nombre}:\n\nEste es mi último mensaje para no llenarles el correo. Si más adelante quieren recibir {que_recibe} por WhatsApp con {producto}, aquí está: {enlace}\n\nLes deseo muchos éxitos.\n\n{firma}",
				'wa_template'         => 'Hola, {nombre}. Soy {remitente}, de {producto}. {beneficio} Mírelo aquí: {enlace} ¿Se lo dejo listo con sus datos?',
			);
		}
		return array();
	}
}

if ( ! function_exists( 'olzp_brand_settings' ) ) {
	/** Ajustes por defecto que cambian según la marca. */
	function olzp_brand_settings( $brand ) {
		if ( 'molivoco' === $brand ) {
			return array(
				'from_name'     => 'Molivoco',
				'mail_theme'    => 'claro',
				'brand_color'   => '#1E2A4E',
				'accent_color'  => '#2B59C3',
				'firma'         => "Claudio Useche\nMolivoco · molivoco.com",
				'brand_name'    => 'Molivoco',
				'sig_role'      => 'Molivoco · Directorio de negocios',
				'legal_footer'  => 'Molivoco · Directorio de negocios de Latinoamérica',
				'cta_label'     => 'Publicar mi negocio',
				'cta_text'      => 'Hola, quiero publicar {nombre} en Molivoco.',
				'min_score'     => 0,
				'audit_enabled' => 0,
				'mail_diag'     => 0,
				'mail_shot'     => 0,
				'packages'      => "Básico | 0 | Ficha del negocio con fotos, horario y mapa; Botón de WhatsApp; Aparece en las búsquedas por zona y categoría\nDestacado | 50.000 | Todo lo del plan básico; Arriba en su categoría y zona; Insignia de verificado; Estadísticas de visitas\nTienda | 90.000 | Todo lo de Destacado; Tienda en línea con catálogo; Pedidos por WhatsApp; Cupones de descuento",
				'quick_replies' => "## Precio\nHola, {nombre}. Gracias por responder. Publicar su negocio en Molivoco no tiene costo en el plan básico; si quiere salir arriba en su categoría, el plan Destacado es {precio_desde} al mes. ¿Se lo dejo publicado hoy?\n\n## Cómo publico\nHola, {nombre}. Es muy fácil: entre a molivoco.com, toque «Publicar negocio» y llene nombre, fotos, horario y WhatsApp. Si prefiere, envíeme su logo y unas fotos y lo publico yo.\n\n## Llamada\nHola, {nombre}. Con gusto. ¿Le queda bien una llamada de 10 minutos hoy o mañana? Dígame la hora y le marco.",
			);
		}
		if ( 'agenmarka' === $brand ) {
			return array(
				'from_name'     => 'Agenmarka',
				'mail_theme'    => 'claro',
				'brand_color'   => '#6C3CE1',
				'accent_color'  => '#1FA88E',
				'firma'         => "Claudio Useche\nAgenmarka · agenmarka.com",
				'brand_name'    => 'Agenmarka',
				'sig_role'      => 'Citas por WhatsApp',
				'legal_footer'  => 'Agenmarka · Agenda de citas por WhatsApp',
				'cta_label'     => 'Ver cómo funciona',
				'cta_text'      => 'Hola, quiero Agenmarka para {nombre}.',
				'min_score'     => 0,
				'audit_enabled' => 0,
				'mail_diag'     => 0,
				'mail_shot'     => 0,
				'packages'      => "Gratis | 0 | Agenda en un enlace; Citas a su WhatsApp; 1 profesional\nPro | 49.000 | Todo lo del plan Gratis; Recordatorios automáticos; Su logo y colores; Estadísticas\nEquipo | 99.000 | Todo lo de Pro; Varios profesionales y sedes; Soporte prioritario",
				'quick_replies' => "## Precio\nHola, {nombre}. Gracias por responder. Puede empezar gratis y, si quiere recordatorios automáticos y su marca, el plan Pro es {precio_desde} al mes, sin comisiones por cita. ¿Se lo dejo listo hoy?\n\n## Cómo funciona\nHola, {nombre}. Le creo su enlace con sus servicios y horarios; usted lo comparte en WhatsApp, Instagram y Google, y cada cita le llega a su WhatsApp. Usted solo confirma.\n\n## Llamada\nHola, {nombre}. Con gusto. ¿Le queda bien una llamada de 10 minutos hoy o mañana? Dígame la hora y le marco.",
			);
		}
		if ( 'ilpedido' === $brand ) {
			return array(
				'offer_agenmarka' => 1,
				'mail_theme'    => 'claro',
				'brand_color'   => '#E8452C',
				'accent_color'  => '#D97706',
				'from_name'     => 'ilpedido',
				'firma'         => "Claudio Useche\nilpedido.com · agenmarka.com",
				'brand_name'    => 'ilpedido',
				'sig_role'      => 'Pedidos y citas por WhatsApp',
				'legal_footer'  => 'ilpedido · Agenmarka · Pedidos y citas por WhatsApp',
				'cta_label'     => 'Ver cómo funciona',
				'cta_text'      => 'Hola, quiero {producto} para {nombre}.',
				'min_score'     => 0,
				'audit_enabled' => 0,
				'mail_diag'     => 0,
				'mail_shot'     => 0,
				'packages'      => "Gratis | 0 | Menú o agenda en un enlace; Pedidos o citas a su WhatsApp; Hasta 30 productos o servicios\nPro | 49.000 | Todo lo del plan Gratis; Productos y servicios ilimitados; Su logo y colores; Recordatorios automáticos; Estadísticas\nNegocio | 99.000 | Todo lo de Pro; Varias sedes o profesionales; Mesas con QR o agenda por persona; Soporte prioritario",
				'quick_replies' => "## Precio\nHola, {nombre}. Gracias por responder. Puede empezar gratis y, si quiere todas las funciones, el plan Pro es {precio_desde} al mes, sin comisiones por pedido ni por cita. ¿Se lo dejo listo hoy?\n\n## Cómo funciona\nHola, {nombre}. Le creo su enlace con sus productos o servicios; usted lo comparte en WhatsApp, Instagram y Google, y cada pedido o cita le llega a su WhatsApp. Usted solo confirma.\n\n## Llamada\nHola, {nombre}. Con gusto. ¿Le queda bien una llamada de 10 minutos hoy o mañana? Dígame la hora y le marco.",
			);
		}
		return array();
	}
}

if ( ! function_exists( 'olzp_settings_for' ) ) {
	/** Ajustes para el correo de este negocio: en ilpedido, el remitente y la firma dicen Agenmarka si eso se le ofrece. */
	function olzp_settings_for( $p, $s = null ) {
		$s = is_array( $s ) ? $s : olzp_get_settings();
		if ( in_array( olzp_brand_key(), array( 'ilpedido', 'agenmarka' ), true ) && is_array( $p ) ) {
			$o = olzp_brand_offer( $p );
			if ( 'agenmarka' === $o['key'] ) {
				if ( 'ilpedido' === trim( (string) $s['from_name'] ) ) {
					$s['from_name'] = 'Agenmarka';
				}
				if ( 'ilpedido' === trim( (string) $s['brand_name'] ) ) {
					$s['brand_name'] = 'Agenmarka';
				}
				if ( '#E8452C' === strtoupper( (string) $s['brand_color'] ) ) { // Colores de ilpedido sin cambiar: se usan los de Agenmarka.
					$s['brand_color']  = '#6C3CE1';
					$s['accent_color'] = '#1FA88E';
				}
				$s['_tag'] = '// citas por WhatsApp';
				if ( 'Pedidos y citas por WhatsApp' === (string) $s['sig_role'] ) {
					$s['sig_role'] = 'Citas por WhatsApp';
				}
				if ( 0 === strpos( (string) $s['legal_footer'], 'ilpedido · Agenmarka' ) ) {
					$s['legal_footer'] = 'Agenmarka · Agenda de citas por WhatsApp';
				}
				$s['site_url'] = 'https://agenmarka.com/';
			} elseif ( 'agenmarka' === olzp_brand_key() ) {
				$s['site_url'] = '' !== trim( (string) $s['site_url'] ) ? $s['site_url'] : 'https://agenmarka.com/';
			} elseif ( '' === trim( (string) $s['site_url'] ) || false === strpos( (string) $s['site_url'], 'ilpedido' ) ) {
				$s['site_url'] = 'https://ilpedido.com/';
			}
		}
		return $s;
	}
}

if ( ! function_exists( 'olzp_brand_strip' ) ) {
	/** Colores de la franja de arriba del correo: los cinco de OLZ Media o los de la marca. */
	function olzp_brand_strip( $s ) {
		$n = strtolower( preg_replace( '/[^a-z]/i', '', (string) $s['brand_name'] ) );
		if ( 'olzmedia' === $n || '' === $n ) {
			return array( '#F6C200', '#F07820', '#E84040', '#2B59C3', '#00D4D4' );
		}
		$b = olzp_hex( $s['brand_color'], '#1E2A4E' );
		$a = olzp_hex( $s['accent_color'], $b );
		return array( $b, $b, $b, $a, $a );
	}
}

if ( ! function_exists( 'olzp_brand_page_css' ) ) {
	/** En las páginas públicas (propuesta, agendar): los colores de la marca en vez de los de OLZ Media. */
	function olzp_brand_page_css( $s ) {
		$n = strtolower( preg_replace( '/[^a-z]/i', '', (string) $s['brand_name'] ) );
		if ( 'olzmedia' === $n || '' === $n ) {
			return '';
		}
		$b  = olzp_hex( $s['brand_color'], '#2B59C3' );
		$a  = olzp_hex( $s['accent_color'], $b );
		$lum = function ( $h ) {
			$h = ltrim( $h, '#' );
			return 0.299 * hexdec( substr( $h, 0, 2 ) ) + 0.587 * hexdec( substr( $h, 2, 2 ) ) + 0.114 * hexdec( substr( $h, 4, 2 ) );
		};
		$hi = $lum( $b ) >= $lum( $a ) ? $b : $a; // El más claro: se lee mejor sobre el fondo oscuro.
		$on = olzp_text_on( $hi );
		return '<style>:root{--yellow:' . $hi . ';--cyan:' . $a . '}'
			. '.strip{background:linear-gradient(90deg,' . $b . ' 0%,' . $b . ' 60%,' . $a . ' 100%)}'
			. '.dots i{background:' . $hi . '!important}.dots i:nth-child(n+3){display:none}.dots i:nth-child(2){background:' . $a . '!important}'
			. '.yes,.go,.t.on{color:' . $on . '!important}</style>';
	}
}

if ( ! function_exists( 'olzp_brand_steps' ) ) {
	/** «Cómo trabajamos» de la propuesta, según lo que se vende. */
	function olzp_brand_steps( $p ) {
		$key = olzp_is_web_brand() ? 'web' : olzp_brand_offer( $p )['key'];
		$all = array(
			'web'       => array(
				array( 'Una llamada corta', 'Entendemos su negocio, sus clientes y lo que quiere lograr.' ),
				array( 'Le mostramos el diseño', 'En pocos días ve cómo quedará, antes de publicar nada.' ),
				array( 'Ajustes hasta que le guste', 'Usted aprueba cada parte.' ),
				array( 'Publicamos y lo acompañamos', 'Le dejamos todo funcionando y le enseñamos a usarlo.' ),
			),
			'molivoco'  => array(
				array( 'Nos envía sus datos', 'Logo, fotos, horario, dirección y WhatsApp. Por aquí o por WhatsApp.' ),
				array( 'Publicamos su ficha', 'La dejamos lista y en su categoría y zona el mismo día.' ),
				array( 'Lo encuentran y le escriben', 'Las personas lo ven en Molivoco y le escriben directo a su WhatsApp.' ),
				array( 'Ve sus resultados', 'Le mostramos cuántas personas vieron su negocio.' ),
			),
			'ilpedido'  => array(
				array( 'Nos envía su menú o catálogo', 'Fotos, precios y su WhatsApp. Por aquí o por WhatsApp.' ),
				array( 'Creamos su enlace', 'Su menú queda listo en ilpedido en uno o dos días.' ),
				array( 'Lo comparte', 'En su WhatsApp, Instagram, Google y en un QR para el local.' ),
				array( 'Recibe los pedidos', 'Cada pedido le llega completo a su WhatsApp; usted solo confirma.' ),
			),
			'agenmarka' => array(
				array( 'Nos envía sus servicios y horarios', 'Por aquí o por WhatsApp.' ),
				array( 'Creamos su agenda', 'Su enlace de citas queda listo en uno o dos días.' ),
				array( 'Lo comparte', 'En su WhatsApp, Instagram y Google.' ),
				array( 'Recibe las citas', 'Cada cita le llega a su WhatsApp, con recordatorio para el cliente.' ),
			),
		);
		return isset( $all[ $key ] ) ? $all[ $key ] : $all['web'];
	}
}
