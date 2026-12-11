<?php
/**
 * Haalt de demo's op uit de SharePoint-lijsten van de halplanning en houdt ze even vast.
 *
 * Werkt zoals de rapporten "Hulp gezocht" en "Komende demo's" in de halplanning-app (FR-76, FR-77):
 * demo's van verwijderde aanvragen vallen weg, een demo is compleet als er minstens zoveel
 * begeleiders zijn ingezet als er nodig zijn.
 *
 * Er wordt één keer opgehaald voor de maximale periode (20 weken); elk blok filtert daaruit.
 * Persoonsgegevens van aanvragers worden niet opgehaald.
 */

defined( 'ABSPATH' ) || exit;

class Centaur_Demos_Bron {
	const MAX_WEKEN = 20;

	/** Interne lijstnaam (deel van /Lists/...) en weergavenaam, zoals in lists.ts van de halplanning. */
	const LIJSTEN = array(
		'demos'       => array( 'Demos', "Demo's" ),
		'inzet'       => array( 'Inzet', 'Inzet' ),
		'begeleiders' => array( 'Begeleiders', 'Begeleiders' ),
		'demoTypes'   => array( 'DemoTypes', 'Soorten demo' ),
		'aanvragen'   => array( 'Aanvragen', 'Aanvragen' ),
	);

	const OPTIE_RESERVE = 'centaur_demos_laatst_goed';
	const OPTIE_FOUT    = 'centaur_demos_laatste_fout';

	public static function tijdzone() {
		return new DateTimeZone( 'Europe/Amsterdam' );
	}

	public static function vandaag() {
		return new DateTimeImmutable( 'today', self::tijdzone() );
	}

	/**
	 * Gegevens voor de blokken: array met 'demos' (gesorteerd op start), 'opgehaald' (timestamp)
	 * en eventueel 'verouderd' => true als de laatste ophaalpoging mislukte.
	 *
	 * @throws Centaur_Demos_Fout Als er niets is op te halen en ook geen eerder opgehaalde gegevens zijn.
	 */
	public static function gegevens() {
		$van     = self::vandaag();
		$sleutel = 'centaur_demos_gegevens_' . $van->format( 'Ymd' );

		$gegevens = get_transient( $sleutel );
		if ( is_array( $gegevens ) ) {
			return $gegevens;
		}

		// Na een mislukte poging even niet opnieuw proberen, zodat een storing de site niet vertraagt.
		$fout = get_transient( 'centaur_demos_fout' );
		if ( is_string( $fout ) ) {
			return self::reserve( $fout );
		}

		try {
			$gegevens = self::ophalen( $van );
		} catch ( Exception $e ) {
			set_transient( 'centaur_demos_fout', $e->getMessage(), 2 * MINUTE_IN_SECONDS );
			update_option(
				self::OPTIE_FOUT,
				array(
					'tijd'    => time(),
					'melding' => $e->getMessage(),
				),
				false
			);
			return self::reserve( $e->getMessage() );
		}

		$instellingen = Centaur_Demos_Instellingen::alle();
		set_transient( $sleutel, $gegevens, $instellingen['cache_minuten'] * MINUTE_IN_SECONDS );
		update_option( self::OPTIE_RESERVE, $gegevens, false );
		delete_option( self::OPTIE_FOUT );
		return $gegevens;
	}

	private static function reserve( $melding ) {
		$reserve = get_option( self::OPTIE_RESERVE );
		if ( is_array( $reserve ) && isset( $reserve['demos'] ) ) {
			$reserve['verouderd'] = true;
			return $reserve;
		}
		throw new Centaur_Demos_Fout( $melding );
	}

	/** Gooit alle tijdelijk bewaarde gegevens weg (niet de reserve). */
	public static function leeg_cache() {
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_centaur\\_demos\\_%' OR option_name LIKE '\\_transient\\_timeout\\_centaur\\_demos\\_%'"
		);
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'transient' );
		}
	}

	/**
	 * Haalt de gegevens op uit SharePoint (via Microsoft Graph) voor de periode vanaf $van.
	 *
	 * @throws Centaur_Demos_Fout
	 */
	public static function ophalen( DateTimeImmutable $van ) {
		$tot = $van->modify( '+' . ( self::MAX_WEKEN * 7 + 1 ) . ' days' );

		/**
		 * Hiermee kunnen gegevens van elders worden aangeleverd (bijvoorbeeld testgegevens op een ontwikkelsite).
		 * Geef een array met 'demos' terug om SharePoint over te slaan.
		 */
		$vooraf = apply_filters( 'centaur_demos_vooraf_gegevens', null, $van, $tot );
		if ( is_array( $vooraf ) ) {
			return $vooraf;
		}

		$instellingen = Centaur_Demos_Instellingen::alle();
		if ( ! Centaur_Demos_Instellingen::compleet( $instellingen ) ) {
			throw new Centaur_Demos_Fout( 'De verbinding met SharePoint is nog niet ingesteld (Instellingen → Centaur demo’s).' );
		}

		$graph = new Centaur_Demos_Graph( $instellingen );
		list( $site, $lijsten ) = self::site_en_lijsten( $graph, $instellingen['site_url'] );
		try {
			return self::lees_lijsten( $graph, '/sites/' . $site . '/lists/', $lijsten, $van, $tot );
		} catch ( Centaur_Demos_Fout $e ) {
			// Misschien is een lijst opnieuw aangemaakt: zoek site en lijsten de volgende keer opnieuw op.
			delete_transient( 'centaur_demos_site_' . md5( $instellingen['site_url'] ) );
			throw $e;
		}
	}

	private static function lees_lijsten( Centaur_Demos_Graph $graph, $basis, array $lijsten, DateTimeImmutable $van, DateTimeImmutable $tot ) {
		$filter = "fields/Start ge '" . self::utc( $van ) . "' and fields/Start lt '" . self::utc( $tot ) . "'";
		$demos  = $graph->alle(
			$basis . $lijsten['demos'] . '/items?' . self::query(
				array(
					'$expand' => 'fields($select=Title,Start,DuurMinuten,DemoTypeLookupId,AantalDeelnemers,BegeleidersNodig,Borrel,AanvraagLookupId)',
					'$filter' => $filter,
					'$top'    => '999',
				)
			)
		);

		$verwijderd = array();
		foreach ( $graph->alle(
			$basis . $lijsten['aanvragen'] . '/items?' . self::query(
				array(
					'$expand' => 'fields($select=Status)',
					'$filter' => "fields/Status eq 'Verwijderd'",
					'$top'    => '999',
				)
			)
		) as $item ) {
			$verwijderd[ (int) $item['id'] ] = true;
		}

		$namen = function ( $lijst ) use ( $graph, $basis ) {
			$uit = array();
			foreach ( $graph->alle( $basis . $lijst . '/items?' . self::query( array( '$expand' => 'fields($select=Title)', '$top' => '999' ) ) ) as $item ) {
				$uit[ (int) $item['id'] ] = isset( $item['fields']['Title'] ) ? (string) $item['fields']['Title'] : '';
			}
			return $uit;
		};
		$begeleiders = $namen( $lijsten['begeleiders'] );
		$types       = $namen( $lijsten['demoTypes'] );

		// De inzet is klein per regel; alles ophalen is betrouwbaarder dan filteren op een lookup.
		$inzet = array();
		foreach ( $graph->alle( $basis . $lijsten['inzet'] . '/items?' . self::query( array( '$expand' => 'fields($select=DemoLookupId,BegeleiderLookupId)', '$top' => '999' ) ) ) as $item ) {
			$f            = isset( $item['fields'] ) ? $item['fields'] : array();
			$demo_id      = isset( $f['DemoLookupId'] ) ? (int) $f['DemoLookupId'] : 0;
			$begeleider_id = isset( $f['BegeleiderLookupId'] ) ? (int) $f['BegeleiderLookupId'] : 0;
			if ( $demo_id && isset( $begeleiders[ $begeleider_id ] ) ) {
				$inzet[ $demo_id ][] = $begeleiders[ $begeleider_id ];
			}
		}

		$uit = array();
		foreach ( $demos as $item ) {
			$f = isset( $item['fields'] ) ? $item['fields'] : array();
			if ( empty( $f['Start'] ) ) {
				continue;
			}
			$aanvraag = isset( $f['AanvraagLookupId'] ) ? (int) $f['AanvraagLookupId'] : 0;
			if ( isset( $verwijderd[ $aanvraag ] ) ) {
				continue;
			}
			$id    = (int) $item['id'];
			$ingezet = isset( $inzet[ $id ] ) ? $inzet[ $id ] : array();
			$type  = isset( $f['DemoTypeLookupId'] ) ? (int) $f['DemoTypeLookupId'] : 0;
			$uit[] = array(
				'id'          => $id,
				'titel'       => isset( $f['Title'] ) ? (string) $f['Title'] : '',
				'start'       => (string) $f['Start'],
				'duur'        => isset( $f['DuurMinuten'] ) && $f['DuurMinuten'] ? (int) round( $f['DuurMinuten'] ) : 60,
				'type'        => isset( $types[ $type ] ) && '' !== $types[ $type ] ? $types[ $type ] : 'Onbekend',
				'deelnemers'  => isset( $f['AantalDeelnemers'] ) ? (int) round( $f['AantalDeelnemers'] ) : null,
				'nodig'       => isset( $f['BegeleidersNodig'] ) ? (int) round( $f['BegeleidersNodig'] ) : 2,
				'borrel'      => isset( $f['Borrel'] ) && '' !== $f['Borrel'] ? (string) $f['Borrel'] : 'onbekend',
				'begeleiders' => $ingezet,
			);
		}

		return array(
			'demos'     => self::sorteer( $uit ),
			'opgehaald' => time(),
		);
	}

	/** Sorteert demo's op start en de begeleiders per demo alfabetisch. */
	public static function sorteer( array $demos ) {
		foreach ( $demos as &$demo ) {
			$demo['begeleiders'] = array_values( (array) $demo['begeleiders'] );
			usort( $demo['begeleiders'], 'strcasecmp' );
		}
		unset( $demo );
		usort(
			$demos,
			function ( $a, $b ) {
				return strtotime( $a['start'] ) - strtotime( $b['start'] );
			}
		);
		return $demos;
	}

	/** Site-id en lijst-id's, een dag bewaard. */
	private static function site_en_lijsten( Centaur_Demos_Graph $graph, $site_url ) {
		$sleutel = 'centaur_demos_site_' . md5( $site_url );
		$bewaard = get_transient( $sleutel );
		if ( is_array( $bewaard ) ) {
			return $bewaard;
		}

		$delen = wp_parse_url( $site_url );
		if ( empty( $delen['host'] ) || empty( $delen['path'] ) ) {
			throw new Centaur_Demos_Fout( 'De SharePoint-site-URL is ongeldig: ' . $site_url );
		}
		$site = $graph->get( '/sites/' . $delen['host'] . ':' . rtrim( $delen['path'], '/' ) . '?$select=id' );
		if ( empty( $site['id'] ) ) {
			throw new Centaur_Demos_Fout( 'De SharePoint-site is niet gevonden: ' . $site_url );
		}

		$gevonden = array();
		foreach ( $graph->alle( '/sites/' . $site['id'] . '/lists?' . self::query( array( '$select' => 'id,name,displayName', '$top' => '999' ) ) ) as $lijst ) {
			foreach ( self::LIJSTEN as $sleutel_lijst => $namen ) {
				$naam = isset( $lijst['name'] ) ? $lijst['name'] : '';
				$titel = isset( $lijst['displayName'] ) ? $lijst['displayName'] : '';
				// De interne naam gaat voor; de weergavenaam alleen als de interne naam niet gevonden is.
				if ( 0 === strcasecmp( $naam, $namen[0] ) || ( ! isset( $gevonden[ $sleutel_lijst ] ) && 0 === strcasecmp( $titel, $namen[1] ) ) ) {
					$gevonden[ $sleutel_lijst ] = $lijst['id'];
				}
			}
		}
		$ontbreekt = array_diff( array_keys( self::LIJSTEN ), array_keys( $gevonden ) );
		if ( $ontbreekt ) {
			$namen = array();
			foreach ( $ontbreekt as $s ) {
				$namen[] = self::LIJSTEN[ $s ][1];
			}
			throw new Centaur_Demos_Fout( 'Deze lijsten zijn niet gevonden op de SharePoint-site: ' . implode( ', ', $namen ) . '.' );
		}

		$uit = array( $site['id'], $gevonden );
		set_transient( $sleutel, $uit, DAY_IN_SECONDS );
		return $uit;
	}

	private static function utc( DateTimeImmutable $d ) {
		return $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	private static function query( array $parameters ) {
		$delen = array();
		foreach ( $parameters as $sleutel => $waarde ) {
			$delen[] = $sleutel . '=' . rawurlencode( $waarde );
		}
		return implode( '&', $delen );
	}
}
