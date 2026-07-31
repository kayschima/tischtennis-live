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

if (!defined('ABSPATH')) {
    exit;
}

class TT_Live_DE {

    private string $option_name = 'tt_live_de_options';

    public function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_styles']);
        add_shortcode('tt_tabelle', [$this, 'render_tabelle']);
        add_shortcode('tt_spielplan', [$this, 'render_spielplan']);
    }

    public function enqueue_styles(): void {
        wp_enqueue_style(
            'tt-live-de',
            plugin_dir_url(__FILE__) . 'css/tt-live-de.css',
            [],
            '1.1'
        );
    }

    public function add_admin_menu(): void {
        add_options_page(
            'Tischtennis Live Einstellungen',
            'TT Live DE',
            'manage_options',
            'tt-live-de',
            [$this, 'render_settings_page']
        );
    }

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

    public function sanitize_options(array $input): array {
        $output = [];
        $output['domain'] = isset($input['domain']) ? esc_url_raw(trim($input['domain'])) : '';
        $cache_minutes = isset($input['cache_minutes']) ? (int) $input['cache_minutes'] : 15;
        $output['cache_minutes'] = max(0, $cache_minutes);
        return $output;
    }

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

    public function render_main_section(): void {
        echo '<p>Trage hier die Basis-Domain der gewünschten tischtennislive.de-Installation ein.</p>';
    }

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

    private function get_options(): array {
        $defaults = [
            'domain' => 'https://segeberg.tischtennislive.de',
            'cache_minutes' => 15,
        ];
        $options = get_option($this->option_name);
        return is_array($options) ? array_merge($defaults, $options) : $defaults;
    }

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

    private function build_url(string $domain, array $params): string {
        $base = rtrim($domain, '/');
        $base .= '/Export/default.aspx';
        $params = array_merge([
            'Format' => 'XML',
            'SportArt' => '96',
        ], $params);
        return add_query_arg($params, $base);
    }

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

            if (!empty($teamid) && $heimteamid !== $teamid && $gastteamid !== $teamid) {
                continue;
            }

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

new TT_Live_DE();
