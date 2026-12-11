<?php
/**
 * Minimale Microsoft Graph-client met een applicatie-identiteit (client credentials).
 * Alleen lezen; de app heeft het recht Sites.Selected met leesrechten op één site.
 */

defined( 'ABSPATH' ) || exit;

class Centaur_Demos_Fout extends Exception {}

class Centaur_Demos_Graph {
	const BASIS = 'https://graph.microsoft.com/v1.0';

	private $instellingen;

	public function __construct( array $instellingen ) {
		$this->instellingen = $instellingen;
	}

	/** Haalt alle items op, ook als Graph ze over meerdere pagina's verdeelt. */
	public function alle( $pad ) {
		$items = array();
		$url   = self::BASIS . $pad;
		$max   = 100; // Vangnet tegen eindeloos doorbladeren.
		while ( $url && $max-- > 0 ) {
			$antwoord = $this->haal( $url );
			if ( isset( $antwoord['value'] ) && is_array( $antwoord['value'] ) ) {
				$items = array_merge( $items, $antwoord['value'] );
			}
			$url = isset( $antwoord['@odata.nextLink'] ) ? $antwoord['@odata.nextLink'] : '';
		}
		return $items;
	}

	public function get( $pad ) {
		return $this->haal( self::BASIS . $pad );
	}

	private function haal( $url ) {
		$antwoord = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->token(),
					'Accept'        => 'application/json',
					// Filteren op geïndexeerde kolommen; deze kop voorkomt een fout als een index (nog) ontbreekt.
					'Prefer'        => 'HonorNonIndexedQueriesWarningMayFailRandomly',
				),
			)
		);
		if ( is_wp_error( $antwoord ) ) {
			throw new Centaur_Demos_Fout( 'Microsoft Graph is niet bereikbaar: ' . $antwoord->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $antwoord );
		$data = json_decode( wp_remote_retrieve_body( $antwoord ), true );
		if ( 200 !== $code ) {
			$melding = isset( $data['error']['message'] ) ? $data['error']['message'] : 'onbekende fout';
			if ( 401 === $code || 403 === $code ) {
				$melding .= ' (controleer of de app leesrechten heeft op de SharePoint-site)';
			}
			throw new Centaur_Demos_Fout( sprintf( 'Microsoft Graph gaf HTTP %d: %s', $code, $melding ) );
		}
		return is_array( $data ) ? $data : array();
	}

	private function token() {
		$i       = $this->instellingen;
		$sleutel = 'centaur_demos_token_' . md5( $i['tenant_id'] . '|' . $i['client_id'] . '|' . $i['client_secret'] );
		$token   = get_transient( $sleutel );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}

		$antwoord = wp_remote_post(
			'https://login.microsoftonline.com/' . rawurlencode( $i['tenant_id'] ) . '/oauth2/v2.0/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type'    => 'client_credentials',
					'client_id'     => $i['client_id'],
					'client_secret' => $i['client_secret'],
					'scope'         => 'https://graph.microsoft.com/.default',
				),
			)
		);
		if ( is_wp_error( $antwoord ) ) {
			throw new Centaur_Demos_Fout( 'Aanmelden bij Microsoft is mislukt: ' . $antwoord->get_error_message() );
		}
		$data = json_decode( wp_remote_retrieve_body( $antwoord ), true );
		if ( empty( $data['access_token'] ) ) {
			$melding = isset( $data['error_description'] ) ? strtok( $data['error_description'], "\r\n" ) : 'geen toegangstoken ontvangen';
			throw new Centaur_Demos_Fout( 'Aanmelden bij Microsoft is mislukt: ' . $melding );
		}
		$geldig = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
		set_transient( $sleutel, $data['access_token'], max( 60, $geldig - 300 ) );
		return $data['access_token'];
	}
}
