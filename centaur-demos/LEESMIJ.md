# Centaur demo's (WordPress-plug-in)

Toont de overzichten **Komende demo's** en **Hulp gezocht** uit de halplanning op de website van AHV Centaur. De gegevens komen uit de SharePoint-lijsten van de halplanning op `https://ahvcentaur.sharepoint.com/sites/Democommissie127`. De overzichten volgen dezelfde regels als de afbeeldingen in de halplanning-app (FR-76 en FR-77):

- **Komende demo's**: alle demo's vanaf vandaag in de gekozen periode, met een vinkje als er genoeg begeleiders zijn en anders "Nog N nodig".
- **Hulp gezocht**: alleen de demo's die nog te weinig begeleiders hebben, met het aantal dat nog nodig is.
- Demo's van aanvragen met de status *Verwijderd* worden niet getoond.
- Een gewenste borrel staat opvallend achter de titel. Ingezette begeleiders staan cursief onder de titel; dat is per blok uit te zetten.

Bezoekers hebben geen Microsoft-account nodig: de website leest SharePoint met een eigen **app-registratie** (applicatie-identiteit) die alleen leesrechten heeft op die ene site. Gegevens van aanvragers (namen, e-mailadressen, telefoonnummers) worden niet opgehaald.

## Gebruik

**Blokken**: *Komende demo's* en *Hulp gezocht* (categorie Widgets). In de zijbalk stel je in:

| Instelling | Standaard | |
|---|---|---|
| Aantal weken vooruit | 6 | 1 tot en met 20, vanaf vandaag |
| Kop tonen | aan | |
| Namen van begeleiders tonen | aan | |

**Shortcodes**:

```
[centaur_komende_demos]
[centaur_hulp_gezocht weken="10"]
[centaur_komende_demos weken="4" kop="nee" begeleiders="nee"]
```

De opgehaalde gegevens worden 15 minuten bewaard (instelbaar). Lukt het ophalen niet, dan tonen de blokken de laatst opgehaalde gegevens met de vermelding wanneer die zijn bijgewerkt. Beheerders zien bij een fout ook de reden.

## Inrichten in Microsoft Entra ID

Hiervoor is een globale beheerder van de tenant `ahvcentaur` nodig (of iemand met de rol *Application Administrator* plus iemand die de toestemming kan verlenen).

### 1. App registreren

1. Ga naar [entra.microsoft.com](https://entra.microsoft.com) → **Identiteit → Toepassingen → App-registraties → Nieuwe registratie**.
2. Naam: bijvoorbeeld `Website AHV Centaur – demo's lezen`. Ondersteunde accounttypen: *Alleen accounts in deze organisatiemap*. Geen omleidings-URI. **Registreren**.
3. Noteer op de overzichtspagina de **Toepassings-id (client)** en de **Map-id (tenant)**.

### 2. Recht Sites.Selected

1. **API-machtigingen → Een machtiging toevoegen → Microsoft Graph → Toepassingsmachtigingen** → `Sites.Selected` → **Toevoegen**.
2. **Beheerderstoestemming verlenen voor AHV Centaur**.

`Sites.Selected` geeft op zichzelf nog nergens toegang. In stap 4 krijgt de app leesrechten op alleen de site Democommissie127. Kies dus **niet** `Sites.Read.All`: daarmee kan de website alle SharePoint-sites van de vereniging lezen.

### 3. Clientgeheim

**Certificaten en geheimen → Nieuw clientgeheim**. Kies een looptijd (maximaal 24 maanden) en kopieer de **Waarde** direct; die is later niet meer te zien. Zet in de agenda wanneer het geheim verloopt. Daarna werken de blokken niet meer totdat er een nieuw geheim is ingevuld (tot die tijd tonen ze de laatst opgehaalde gegevens).

### 4. Leesrechten op de site geven

Met **PnP PowerShell** (als SharePoint-beheerder):

```powershell
Connect-PnPOnline -Url https://ahvcentaur.sharepoint.com/sites/Democommissie127 -Interactive -ClientId <client-id van je PnP-app>
Grant-PnPAzureADAppSitePermission -AppId "<client-id van de website-app>" -DisplayName "Website AHV Centaur" -Permissions Read -Site https://ahvcentaur.sharepoint.com/sites/Democommissie127
```

PnP PowerShell installeren en een eigen PnP-app (eenmalig):

- PnP.PowerShell werkt alleen in **PowerShell 7.4 of nieuwer** (`winget install Microsoft.PowerShell`), niet in Windows PowerShell 5.1. Installeren in `pwsh`: `Install-Module PnP.PowerShell -Scope CurrentUser`.
- Sinds september 2024 heeft elke tenant een eigen app-registratie voor PnP nodig. Dat is een andere app dan die van de website. Maak die aan met `Register-PnPEntraIDAppForInteractiveLogin -ApplicationName "PnP PowerShell" -Tenant ahvcentaur.onmicrosoft.com -Interactive` en gebruik de getoonde client-id bij `-ClientId`.

Foutmeldingen bij `Connect-PnPOnline`: beide liggen aan de instellingen van de **PnP-app** onder **Verificatie**.

- **AADSTS500113: No reply address is registered for the application**: de app heeft geen omleidings-URI. Kies **Een platform toevoegen → Mobiele en desktoptoepassingen**, vul bij aangepaste omleidings-URI's `http://localhost` in en kies **Configureren**.
- **AADSTS7000218: The request body must contain … 'client_assertion' or 'client_secret'**: Entra ID behandelt de app als vertrouwelijke client. Zet onder **Geavanceerde instellingen** de optie **Openbare clientstromen toestaan** op **Ja** en sla op. Staat `http://localhost` onder **Web**, verwijder het daar en voeg het toe onder **Mobiele en desktoptoepassingen**.

Foutmelding bij `Grant-PnPAzureADAppSitePermission`:

- **accessDenied: Request Doesn't have the required Permission scopes to access a site**: de PnP-app mist een Graph-recht. Ga in de PnP-app naar **API-machtigingen → Een machtiging toevoegen → Microsoft Graph → Gedelegeerde machtigingen** → `Sites.FullControl.All` → **Toevoegen**, en kies **Beheerderstoestemming verlenen**. Meld je daarna opnieuw aan (`Disconnect-PnPOnline` en dan weer `Connect-PnPOnline`), want het oude token heeft het nieuwe recht nog niet. Wie de opdracht uitvoert moet SharePoint-beheerder of globale beheerder zijn.

Een wijziging kan een minuut duren. Sluit het aanmeldvenster voordat je het opnieuw probeert. Is de PnP-app met de hand aangemaakt, controleer dan ook de **API-machtigingen**: minimaal SharePoint → Gedelegeerd → `AllSites.FullControl`, met beheerderstoestemming. Je kunt de app ook verwijderen en opnieuw registreren met `Register-PnPEntraIDAppForInteractiveLogin`; die zet dit allemaal goed.

Of met **Graph Explorer** (vraagt de toestemming `Sites.FullControl.All` voor de beheerder die het uitvoert):

1. `GET https://graph.microsoft.com/v1.0/sites/ahvcentaur.sharepoint.com:/sites/Democommissie127?$select=id` en kopieer de `id`.
2. `POST https://graph.microsoft.com/v1.0/sites/{id}/permissions` met als inhoud:

```json
{
  "roles": ["read"],
  "grantedToIdentities": [
    { "application": { "id": "<client-id van de website-app>", "displayName": "Website AHV Centaur" } }
  ]
}
```

### 5. WordPress

Ga naar **Instellingen → Centaur demo's**, vul tenant-id, client-id en clientgeheim in, sla op en kies **Verbinding testen**.

Wie het geheim liever niet in de database heeft, zet het in `wp-config.php` (de velden zijn dan niet meer te wijzigen in het beheerscherm):

```php
define( 'CENTAUR_DEMOS_TENANT_ID', '...' );
define( 'CENTAUR_DEMOS_CLIENT_ID', '...' );
define( 'CENTAUR_DEMOS_CLIENT_SECRET', '...' );
// Optioneel, standaard de site van de Democommissie:
// define( 'CENTAUR_DEMOS_SITE_URL', 'https://ahvcentaur.sharepoint.com/sites/Democommissie127' );
```

## Technisch

- Microsoft Graph v1.0, client credentials (OAuth 2.0). Het toegangstoken wordt bewaard totdat het bijna verloopt.
- Gelezen lijsten (op interne naam, anders op weergavenaam): `Demos`, `Inzet`, `Begeleiders`, `DemoTypes` en van `Aanvragen` alleen de items met status *Verwijderd* (alleen het id). Kolommen: zie `lists.ts` in de halplanning.
- Er wordt één keer opgehaald voor 20 weken vooruit; alle blokken op de site gebruiken die gegevens.
- Tijdzone altijd Europe/Amsterdam, ongeacht de instelling van WordPress.
- Testgegevens zonder SharePoint: geef met het filter `centaur_demos_vooraf_gegevens` een array `[ 'demos' => [...], 'opgehaald' => time() ]` terug (zie `dev/testgegevens.php` in de projectmap).
- Vereist WordPress 6.3 of nieuwer en PHP 7.4 of nieuwer. Geen bouwstap: de editor gebruikt alleen de `wp.*`-pakketten van WordPress.
