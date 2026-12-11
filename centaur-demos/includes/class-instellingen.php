<?php
/**
 * Instellingen van de plug-in. Waarden uit wp-config.php (constanten) gaan voor de waarden uit het beheerscherm.
 */

defined( 'ABSPATH' ) || exit;

class Centaur_Demos_Instellingen {
	const OPTIE = 'centaur_demos_instellingen';

	const STANDAARD_SITE = 'https://ahvcentaur.sharepoint.com/sites/Democommissie127';

	/** Sleutel => naam van de constante die de waarde kan vastzetten. */
	const CONSTANTEN = array(
		'tenant_id'     => 'CENTAUR_DEMOS_TENANT_ID',
		'client_id'     => 'CENTAUR_DEMOS_CLIENT_ID',
		'client_secret' => 'CENTAUR_DEMOS_CLIENT_SECRET',
		'site_url'      => 'CENTAUR_DEMOS_SITE_URL',
	);

	public static function standaard() {
		return array(
			'tenant_id'     => '',
			'client_id'     => '',
			'client_secret' => '',
			'site_url'      => self::STANDAARD_SITE,
			'cache_minuten' => 15,
		);
	}

	/** Opgeslagen waarden, zonder constanten. */
	public static function opgeslagen() {
		$waarden = get_option( self::OPTIE, array() );
		return array_merge( self::standaard(), is_array( $waarden ) ? $waarden : array() );
	}

	/** Waarden zoals de plug-in ze gebruikt. */
	public static function alle() {
		$waarden = self::opgeslagen();
		foreach ( self::CONSTANTEN as $sleutel => $constante ) {
			if ( self::vast( $sleutel ) ) {
				$waarden[ $sleutel ] = (string) constant( $constante );
			}
		}
		$waarden['cache_minuten'] = max( 1, min( 1440, (int) $waarden['cache_minuten'] ) );
		return $waarden;
	}

	/** Staat deze waarde vast in wp-config.php? */
	public static function vast( $sleutel ) {
		return isset( self::CONSTANTEN[ $sleutel ] ) && defined( self::CONSTANTEN[ $sleutel ] ) && '' !== (string) constant( self::CONSTANTEN[ $sleutel ] );
	}

	public static function compleet( $waarden = null ) {
		$waarden = is_array( $waarden ) ? $waarden : self::alle();
		return '' !== $waarden['tenant_id'] && '' !== $waarden['client_id'] && '' !== $waarden['client_secret'] && '' !== $waarden['site_url'];
	}
}
