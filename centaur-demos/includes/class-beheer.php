<?php
/**
 * Beheerscherm: Instellingen → Centaur demo's.
 */

defined( 'ABSPATH' ) || exit;

class Centaur_Demos_Beheer {
	const PAGINA = 'centaur-demos';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'registreer' ) );
		add_action( 'admin_post_centaur_demos_test', array( __CLASS__, 'test' ) );
		add_filter( 'plugin_action_links_centaur-demos/centaur-demos.php', array( __CLASS__, 'links' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGINA ) ) . '">Instellingen</a>' );
		return $links;
	}

	public static function menu() {
		add_options_page( 'Centaur demo’s', 'Centaur demo’s', 'manage_options', self::PAGINA, array( __CLASS__, 'pagina' ) );
	}

	public static function registreer() {
		register_setting(
			'centaur_demos',
			Centaur_Demos_Instellingen::OPTIE,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'opschonen' ),
				'show_in_rest'      => false,
			)
		);
	}

	public static function opschonen( $invoer ) {
		$oud = Centaur_Demos_Instellingen::opgeslagen();
		if ( ! is_array( $invoer ) ) {
			return $oud;
		}
		$uit = array(
			'tenant_id'     => isset( $invoer['tenant_id'] ) ? sanitize_text_field( $invoer['tenant_id'] ) : $oud['tenant_id'],
			'client_id'     => isset( $invoer['client_id'] ) ? sanitize_text_field( $invoer['client_id'] ) : $oud['client_id'],
			'client_secret' => $oud['client_secret'],
			'site_url'      => isset( $invoer['site_url'] ) ? esc_url_raw( trim( $invoer['site_url'] ) ) : $oud['site_url'],
			'cache_minuten' => isset( $invoer['cache_minuten'] ) ? max( 1, min( 1440, (int) $invoer['cache_minuten'] ) ) : $oud['cache_minuten'],
		);
		// Een leeg geheim-veld betekent: niet wijzigen.
		if ( isset( $invoer['client_secret'] ) && '' !== trim( $invoer['client_secret'] ) ) {
			$uit['client_secret'] = trim( $invoer['client_secret'] );
		}
		if ( ! empty( $invoer['geheim_wissen'] ) ) {
			$uit['client_secret'] = '';
		}
		if ( '' === $uit['site_url'] ) {
			$uit['site_url'] = Centaur_Demos_Instellingen::STANDAARD_SITE;
		}
		Centaur_Demos_Bron::leeg_cache();
		return $uit;
	}

	public static function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Geen toegang.' );
		}
		check_admin_referer( 'centaur_demos_test' );

		Centaur_Demos_Bron::leeg_cache();
		try {
			$gegevens = Centaur_Demos_Bron::ophalen( Centaur_Demos_Bron::vandaag() );
			$aantal   = count( $gegevens['demos'] );
			$melding  = array( 'success', sprintf( 'De verbinding werkt. Er zijn %d demo’s gevonden in de komende %d weken.', $aantal, Centaur_Demos_Bron::MAX_WEKEN ) );
		} catch ( Exception $e ) {
			$melding = array( 'error', 'De verbinding werkt niet: ' . $e->getMessage() );
		}
		set_transient( 'centaur_demos_testresultaat_' . get_current_user_id(), $melding, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGINA ) );
		exit;
	}

	public static function pagina() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$waarden = Centaur_Demos_Instellingen::alle();
		$naam    = Centaur_Demos_Instellingen::OPTIE;

		$resultaat = get_transient( 'centaur_demos_testresultaat_' . get_current_user_id() );
		delete_transient( 'centaur_demos_testresultaat_' . get_current_user_id() );
		$fout = get_option( Centaur_Demos_Bron::OPTIE_FOUT );
		?>
		<div class="wrap">
			<h1>Centaur demo’s</h1>
			<p>De blokken <em>Komende demo’s</em> en <em>Hulp gezocht</em> lezen de halplanning uit SharePoint met een eigen app-registratie in Microsoft Entra ID.
				Bezoekers van de website hebben daarvoor geen Microsoft-account nodig. Zie <code>LEESMIJ.md</code> in de map van de plug-in voor het inrichten.</p>

			<?php if ( is_array( $resultaat ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $resultaat[0] ); ?>"><p><?php echo esc_html( $resultaat[1] ); ?></p></div>
			<?php elseif ( is_array( $fout ) ) : ?>
				<div class="notice notice-warning"><p>
					<?php echo esc_html( 'Laatste fout bij het ophalen (' . wp_date( 'j-n-Y H:i', $fout['tijd'] ) . '): ' . $fout['melding'] ); ?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'centaur_demos' ); ?>
				<table class="form-table" role="presentation">
					<?php
					self::veld( 'tenant_id', 'Tenant-id (Directory-id)', $waarden, 'Te vinden in Microsoft Entra ID → Overzicht.' );
					self::veld( 'client_id', 'Client-id (Application-id)', $waarden, 'Van de app-registratie.' );
					?>
					<tr>
						<th scope="row"><label for="centaur-client-secret">Clientgeheim</label></th>
						<td>
							<?php if ( Centaur_Demos_Instellingen::vast( 'client_secret' ) ) : ?>
								<p>Vastgelegd in <code>wp-config.php</code> (<code>CENTAUR_DEMOS_CLIENT_SECRET</code>).</p>
							<?php else : ?>
								<input type="password" id="centaur-client-secret" class="regular-text" name="<?php echo esc_attr( $naam ); ?>[client_secret]" value="" autocomplete="new-password"
									placeholder="<?php echo esc_attr( '' !== $waarden['client_secret'] ? '•••••••• (opgeslagen; leeg laten om te bewaren)' : '' ); ?>">
								<?php if ( '' !== $waarden['client_secret'] ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $naam ); ?>[geheim_wissen]" value="1"> Wissen</label>
								<?php endif; ?>
								<p class="description">Liever niet in de database? Zet het in <code>wp-config.php</code>: <code>define( 'CENTAUR_DEMOS_CLIENT_SECRET', '…' );</code></p>
							<?php endif; ?>
						</td>
					</tr>
					<?php self::veld( 'site_url', 'SharePoint-site', $waarden, 'De site met de lijsten van de halplanning.', 'url' ); ?>
					<tr>
						<th scope="row"><label for="centaur-cache">Bewaren (minuten)</label></th>
						<td>
							<input type="number" min="1" max="1440" id="centaur-cache" class="small-text" name="<?php echo esc_attr( $naam ); ?>[cache_minuten]" value="<?php echo esc_attr( $waarden['cache_minuten'] ); ?>">
							<p class="description">Zo lang worden de opgehaalde demo’s bewaard voordat SharePoint opnieuw wordt gelezen.</p>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Opslaan' ); ?>
			</form>

			<h2>Verbinding testen</h2>
			<p>Leegt de bewaarde gegevens en haalt de demo’s opnieuw op.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="centaur_demos_test">
				<?php wp_nonce_field( 'centaur_demos_test' ); ?>
				<?php submit_button( 'Verbinding testen', 'secondary', 'submit', false ); ?>
			</form>

			<h2>Gebruik</h2>
			<p>In de blokeditor: de blokken <strong>Komende demo’s</strong> en <strong>Hulp gezocht</strong> (categorie Widgets). Het aantal weken stel je in de zijbalk in.</p>
			<p>Als shortcode: <code>[centaur_komende_demos]</code> en <code>[centaur_hulp_gezocht]</code>, met de opties
				<code>weken="6"</code> (1 tot en met 20), <code>kop="nee"</code> (zonder kop) en <code>begeleiders="nee"</code> (zonder namen van begeleiders).</p>
		</div>
		<?php
	}

	private static function veld( $sleutel, $label, array $waarden, $uitleg, $type = 'text' ) {
		$id = 'centaur-' . str_replace( '_', '-', $sleutel );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( Centaur_Demos_Instellingen::vast( $sleutel ) ) {
			echo '<code>' . esc_html( $waarden[ $sleutel ] ) . '</code><p class="description">Vastgelegd in <code>wp-config.php</code> (<code>' . esc_html( Centaur_Demos_Instellingen::CONSTANTEN[ $sleutel ] ) . '</code>).</p>';
		} else {
			echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" class="regular-text" name="' . esc_attr( Centaur_Demos_Instellingen::OPTIE . '[' . $sleutel . ']' ) . '" value="' . esc_attr( $waarden[ $sleutel ] ) . '">';
			echo '<p class="description">' . esc_html( $uitleg ) . '</p>';
		}
		echo '</td></tr>';
	}
}
