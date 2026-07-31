<?php

/*
Plugin Name: Tischtennis Live Ergebnisse
Plugin URI: https://github.com/kayschima/tischtennis-live
Description: Mit dem PlugIn können Mannschaftsaufstellungen und Ergebnisse von Tischtennisvereinen live auf der eigenen Webseite angezeigt werden.
Version: 1.1
Author: Kay Markschies
Author URI: https://github.com/kayschima
License: MIT
*/

// Direkter Aufruf der Datei außerhalb von WordPress wird verhindert.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hauptklasse des Plugins "Tischtennis Live Ergebnisse".
 *
 * Lädt Tabellen- und Spielplan-Daten über die XML-Export-Schnittstelle
 * einer tischtennislive.de-Installation und stellt sie per Shortcode
 * im Frontend dar. Enthält außerdem die Einstellungsseite im Backend
 * (Domain + Cache-Dauer) sowie das Caching via WordPress-Transients.
 */
class TT_Live_DE {

    /** @var string Name der WordPress-Option, unter der die Plugin-Einstellungen gespeichert werden. */
    private string $option_name = 'tt_live_de_options';

    /**
     * Registriert alle WordPress-Hooks: Admin-Menü, Settings-API,
     * Stylesheet-Einbindung und die beiden Shortcodes.
     */
    public function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_styles']);
        add_shortcode('tt_tabelle', [$this, 'render_tabelle']);
        add_shortcode('tt_spielplan', [$this, 'render_spielplan']);
    }

    /**
     * Bindet das Plugin-Stylesheet im Frontend ein (Hook: wp_enqueue_scripts).
     */
    public function enqueue_styles(): void {
        wp_enqueue_style(
            'tt-live-de',
            plugin_dir_url(__FILE__) . 'css/tt-live-de.css',
            [],
            '1.1'
        );
    }

    /**
     * Fügt unter "Einstellungen → TT Live DE" eine Optionsseite hinzu
     * (Hook: admin_menu). Zugriff nur mit der Berechtigung manage_options.
     */
    public function add_admin_menu(): void {
        add_options_page(
            'Tischtennis Live Einstellungen',
            'TT Live DE',
            'manage_options',
            'tt-live-de',
            [$this, 'render_settings_page']
        );
    }

    /**
     * Registriert die Plugin-Einstellungen über die WordPress Settings-API
     * (Hook: admin_init): die Optionsgruppe, den Abschnitt "Basis-Einstellungen"
     * sowie die Felder "Domain" und "Cache-Dauer".
     */
    public function register_settings(): void {
        register_setting('tt_live_de_group', $this->option_name, [$this, 'sanitize_options']);

        add_settings_section(
            'tt_live_de_main_section',
            'Basis-Einstellungen',
            [$this, 'render_main_section'],
            'tt-live-de'
        );

        add_settings_field(
            'domain',
            'Domain',
            [$this, 'render_domain_field'],
            'tt-live-de',
            'tt_live_de_main_section'
        );

        add_settings_field(
            'cache_minutes',
            'Cache-Dauer (Minuten)',
            [$this, 'render_cache_minutes_field'],
            'tt-live-de',
            'tt_live_de_main_section'
        );
    }

    /**
     * Bereinigt die Eingaben aus dem Einstellungsformular vor dem Speichern.
     *
     * @param array $input Rohdaten aus dem Formular.
     * @return array Bereinigte Optionen: 'domain' als validierte URL,
     *               'cache_minutes' als Integer >= 0.
     */
    public function sanitize_options(array $input): array {
        $output = [];
        $output['domain'] = isset($input['domain']) ? esc_url_raw(trim($input['domain'])) : '';
        $cache_minutes = isset($input['cache_minutes']) ? (int) $input['cache_minutes'] : 15;
        $output['cache_minutes'] = max(0, $cache_minutes);
        return $output;
    }

    /**
     * Gibt die Einstellungsseite im Backend aus, inklusive einer
     * Dokumentation der verfügbaren Shortcodes mit Beispielen.
     */
    public function render_settings_page(): void {
        ?>
        <div class="wrap">
            <h1>Tischtennis Live DE Einstellungen</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('tt_live_de_group');
                do_settings_sections('tt-live-de');
                submit_button();
                ?>
            </form>
            <h2>Shortcodes</h2>
            <p><code>[tt_tabelle ligaid="21730"]</code> – Zeigt die Tabelle der angegebenen Liga an.</p>
            <p>
                <code>[tt_spielplan ligaid="21730" runde="1" teamID="137677"]</code>
                – Zeigt den Spielplan der angegebenen Liga, Runde und des angegebenen Teams an.
                Der Parameter <code>teamID</code> ist optional. Wenn er weggelassen wird, werden alle Spiele der Runde angezeigt.
            </p>
        </div>
        <?php
    }

    /**
     * Gibt den Beschreibungstext oberhalb der Einstellungsfelder aus.
     */
    public function render_main_section(): void {
        echo '<p>Trage hier die Basis-Domain der gewünschten tischtennislive.de-Installation ein.</p>';
    }

    /**
     * Rendert das Eingabefeld für die Basis-Domain der
     * tischtennislive.de-Installation (z. B. https://segeberg.tischtennislive.de).
     */
    public function render_domain_field(): void {
        $options = get_option($this->option_name);
        $domain = $options['domain'] ?? 'https://segeberg.tischtennislive.de';
        printf(
            '<input type="url" name="%s[domain]" value="%s" class="regular-text" placeholder="https://segeberg.tischtennislive.de">',
            esc_attr($this->option_name),
            esc_attr($domain)
        );
        echo '<p class="description">z. B. https://segeberg.tischtennislive.de (ohne abschließendes /)</p>';
    }

    /**
     * Rendert das Eingabefeld für die Cache-Dauer in Minuten.
     * Der Wert 0 deaktiviert den Cache vollständig.
     */
    public function render_cache_minutes_field(): void {
        $options = get_option($this->option_name);
        $cache_minutes = $options['cache_minutes'] ?? 15;
        printf(
            '<input type="number" name="%s[cache_minutes]" value="%s" class="small-text" min="0" step="1">',
            esc_attr($this->option_name),
            esc_attr($cache_minutes)
        );
        echo '<p class="description">Dauer in Minuten, für die die XML-Daten zwischengespeichert werden. 0 deaktiviert den Cache.</p>';
    }

    /**
     * Liest die Plugin-Einstellungen aus der Datenbank und ergänzt sie
     * um Standardwerte, falls noch keine Optionen gespeichert wurden.
     *
     * @return array Einstellungen mit den Schlüsseln 'domain' und 'cache_minutes'.
     */
    private function get_options(): array {
        $defaults = [
            'domain' => 'https://segeberg.tischtennislive.de',
            'cache_minutes' => 15,
        ];
        $options = get_option($this->option_name);
        return is_array($options) ? array_merge($defaults, $options) : $defaults;
    }

    /**
     * Ruft eine XML-Datei per HTTP ab und parst sie.
     *
     * Das Ergebnis wird als WordPress-Transient zwischengespeichert
     * (Schlüssel: md5-Hash der URL), sofern die Cache-Dauer > 0 ist.
     * Der HTTP-Timeout beträgt 15 Sekunden.
     *
     * @param string $url Vollständige Export-URL.
     * @return SimpleXMLElement|false Geparstes XML oder false bei Fehlern
     *                                (HTTP-Fehler, ungültiges XML).
     */
    private function fetch_xml(string $url) {
        $options = $this->get_options();
        $transient_key = 'tt_live_de_' . md5($url);
        $cached = get_transient($transient_key);
        $cache_seconds = max(0, (int) $options['cache_minutes']) * MINUTE_IN_SECONDS;

        if ($cached !== false) {
            $body = $cached;
        } else {
            $response = wp_remote_get($url, ['timeout' => 15]);

            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                return false;
            }

            $body = wp_remote_retrieve_body($response);

            if ($cache_seconds > 0) {
                set_transient($transient_key, $body, $cache_seconds);
            }
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        libxml_clear_errors();

        return $xml !== false ? $xml : false;
    }

    /**
     * Baut die URL zur XML-Export-Schnittstelle (Export/default.aspx).
     *
     * Die Parameter 'Format=XML' und 'SportArt=96' (Tischtennis) werden
     * immer gesetzt und können durch $params ergänzt bzw. überschrieben werden.
     *
     * @param string $domain Basis-Domain der tischtennislive.de-Installation.
     * @param array  $params Zusätzliche Query-Parameter (z. B. LigaID, Area, Runde).
     * @return string Vollständige, URL-kodierte Export-URL.
     */
    private function build_url(string $domain, array $params): string {
        $base = rtrim($domain, '/');
        $base .= '/Export/default.aspx';
        $params = array_merge([
            'Format' => 'XML',
            'SportArt' => '96',
        ], $params);
        return add_query_arg($params, $base);
    }

    /**
     * Shortcode [tt_tabelle]: Gibt die Ligatabelle als HTML-Tabelle aus.
     *
     * Beispiel: [tt_tabelle ligaid="21730"]
     *
     * @param array $atts Shortcode-Attribute; 'ligaid' ist erforderlich.
     * @return string HTML-Ausgabe der Tabelle oder eine Fehlermeldung.
     */
    public function render_tabelle(array $atts): string {
        $options = $this->get_options();
        $atts = shortcode_atts(['ligaid' => ''], $atts, 'tt_tabelle');
        $ligaid = sanitize_text_field($atts['ligaid']);

        if (empty($ligaid)) {
            return '<p class="tt-live-error">Bitte eine LigaID angeben.</p>';
        }

        $url = $this->build_url($options['domain'], [
            'LigaID' => $ligaid,
            'Area' => 'Tabelle',
        ]);

        $xml = $this->fetch_xml($url);

        if ($xml === false) {
            return '<p class="tt-live-error">Tabelle konnte nicht geladen werden.</p>';
        }

        $output = '<div class="tt-live-tabelle">';
        $output .= '<h3>' . esc_html((string) $xml->Liga) . '</h3>';
        $output .= '<p class="tt-live-meta">' . esc_html((string) $xml->Verband) . ' – Stand: ' . esc_html((string) $xml->Datum) . ' ' . esc_html((string) $xml->Zeit) . '</p>';
        $output .= '<div class="tt-live-table-wrapper">';
        $output .= '<table>';
        $output .= '<thead><tr>';
        $output .= '<th>Platz</th>';
        $output .= '<th>Mannschaft</th>';
        $output .= '<th>Spiele</th>';
        $output .= '<th>S</th>';
        $output .= '<th>U</th>';
        $output .= '<th>N</th>';
        $output .= '<th>Sätze</th>';
        $output .= '<th>Bälle</th>';
        $output .= '<th>Punkte</th>';
        $output .= '</tr></thead>';
        $output .= '<tbody>';

        // Pro Mannschaft eine Tabellenzeile mit allen Statistik-Werten ausgeben.
        foreach ($xml->Content->Mannschaft as $mannschaft) {
            $saetze = ((int) $mannschaft->SpielePlus) . ':' . ((int) $mannschaft->SpieleMinus);
            $baelle = ((int) $mannschaft->PunktePlus) . ':' . ((int) $mannschaft->PunkteMinus);
            $punkte = ((int) $mannschaft->PunktePlus) . ':' . ((int) $mannschaft->PunkteMinus);
            $output .= '<tr>';
            $output .= '<td>' . esc_html((string) $mannschaft->Platz) . '</td>';
            $output .= '<td>' . esc_html((string) $mannschaft->Mannschaft) . '</td>';
            $output .= '<td>' . esc_html((string) $mannschaft->Spiele) . '</td>';
            $output .= '<td>' . esc_html((string) $mannschaft->Siege) . '</td>';
            $output .= '<td>' . esc_html((string) $mannschaft->Unentschieden) . '</td>';
            $output .= '<td>' . esc_html((string) $mannschaft->Niederlagen) . '</td>';
            $output .= '<td>' . esc_html($saetze) . '</td>';
            $output .= '<td>' . esc_html($baelle) . '</td>';
            $output .= '<td>' . esc_html($punkte) . '</td>';
            $output .= '</tr>';
        }

        $output .= '</tbody></table>';
        $output .= '</div>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Shortcode [tt_spielplan]: Gibt den Spielplan einer Liga/Runde aus.
     *
     * Beispiel: [tt_spielplan ligaid="21730" runde="1" teamID="137677"]
     *
     * @param array $atts Shortcode-Attribute:
     *                    'ligaid' (erforderlich), 'runde' (Standard: 1)
     *                    und 'teamid' (optional, filtert auf eine Mannschaft).
     * @return string HTML-Ausgabe des Spielplans oder eine Fehlermeldung.
     */
    public function render_spielplan(array $atts): string {
        $options = $this->get_options();
        $atts = shortcode_atts([
            'ligaid' => '',
            'runde' => '1',
            'teamid' => '',
        ], $atts, 'tt_spielplan');
        $ligaid = sanitize_text_field($atts['ligaid']);
        $runde = sanitize_text_field($atts['runde']);
        $teamid = sanitize_text_field($atts['teamid']);

        if (empty($ligaid)) {
            return '<p class="tt-live-error">Bitte eine LigaID angeben.</p>';
        }

        $url = $this->build_url($options['domain'], [
            'LigaID' => $ligaid,
            'Area' => 'Spielplan',
            'Runde' => $runde,
        ]);

        $xml = $this->fetch_xml($url);

        if ($xml === false) {
            return '<p class="tt-live-error">Spielplan konnte nicht geladen werden.</p>';
        }

        $output = '<div class="tt-live-spielplan">';
        $output .= '<h3>' . esc_html((string) $xml->Liga) . ' – Spielplan Runde ' . esc_html($runde) . '</h3>';
        $output .= '<p class="tt-live-meta">' . esc_html((string) $xml->Verband) . ' – Stand: ' . esc_html((string) $xml->Datum) . ' ' . esc_html((string) $xml->Zeit) . '</p>';
        $output .= '<div class="tt-live-table-wrapper">';
        $output .= '<table>';
        $output .= '<thead><tr>';
        $output .= '<th>Datum</th>';
        $output .= '<th>Zeit</th>';
        $output .= '<th>Heim</th>';
        $output .= '<th>Gast</th>';
        $output .= '<th>Halle</th>';
        $output .= '<th>Ergebnis</th>';
        $output .= '</tr></thead>';
        $output .= '<tbody>';

        foreach ($xml->Content->Spiel as $spiel) {
            $heimteamid = (string) $spiel->HeimTeamID;
            $gastteamid = (string) $spiel->GastTeamID;

            // Optionaler Team-Filter: Spiele ohne Beteiligung des Teams überspringen.
            if (!empty($teamid) && $heimteamid !== $teamid && $gastteamid !== $teamid) {
                continue;
            }

            // Datum im WordPress-Datumsformat der Seite ausgeben.
            $datum = date_i18n(get_option('date_format'), strtotime((string) $spiel->Datum));
            $ergebnis = (string) $spiel->Ergebnis;
            $link = (string) $spiel->Link;

            $output .= '<tr>';
            $output .= '<td>' . esc_html($datum) . '</td>';
            $output .= '<td>' . esc_html((string) $spiel->Zeit) . '</td>';
            $output .= '<td>' . esc_html((string) $spiel->Heimmannschaft) . '</td>';
            $output .= '<td>' . esc_html((string) $spiel->Gastmannschaft) . '</td>';
            $output .= '<td>' . esc_html((string) $spiel->SpSt) . '</td>';
            $output .= '<td>';
            // Ergebnis verlinken, falls ein Link zum Spielbericht vorhanden ist.
            if (!empty($link)) {
                $output .= '<a href="' . esc_url($link) . '" target="_blank" rel="noopener noreferrer">' . esc_html($ergebnis) . '</a>';
            } else {
                $output .= esc_html($ergebnis);
            }
            $output .= '</td>';
            $output .= '</tr>';
        }

        $output .= '</tbody></table>';
        $output .= '</div>';
        $output .= '</div>';

        return $output;
    }
}

// Plugin-Instanz erzeugen; alle Hooks werden im Konstruktor registriert.
new TT_Live_DE();
