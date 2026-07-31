# Tischtennis Live Ergebnisse (TT Live DE)

Mit diesem WordPress-Plugin können Tabellen und Spielpläne von Tischtennis-Mannschaften direkt von **tischtennislive.de** live auf der eigenen Webseite angezeigt werden. Die Daten werden über die XML-Export-Schnittstelle der jeweiligen tischtennislive.de-Installation abgerufen.

- **Version:** 1.1
- **Autor:** Kay Markschies
- **Lizenz:** MIT
- **Plugin-URI:** https://github.com/kayschima/tischtennis-live

## Funktionalitäten

- Anzeige der **Ligatabelle** (Platz, Mannschaft, Spiele, Siege, Unentschieden, Niederlagen, Sätze, Bälle, Punkte) inkl. Liganae, Verband und Datenstand.
- Anzeige des **Spielplans** einer Liga und Runde (Datum, Uhrzeit, Heim, Gast, Halle, Ergebnis) mit optionalem Filter auf eine bestimmte Mannschaft (Team-ID).
- Ergebnisse werden – sofern vorhanden – mit einem **Link zum Spielbericht** versehen (öffnet in neuem Tab).
- **Caching** der XML-Daten über WordPress-Transients (konfigurierbar), um die Ladezeiten zu reduzieren und den Server zu schonen.
- **Einstellungsseite** im WordPress-Backend (unter *Einstellungen → TT Live DE*) mit:
  - **Domain**: Basis-URL der tischtennislive.de-Installation (z. B. `https://segeberg.tischtennislive.de`, ohne abschließenden `/`)
  - **Cache-Dauer (Minuten)**: Wie lange die XML-Daten zwischengespeichert werden (`0` deaktiviert den Cache)
  - Übersicht der verfügbaren Shortcodes mit Beispielen
- Einbindung eines eigenen **Stylesheets** (`css/tt-live-de.css`) für die Ausgabe der Tabellen.
- Fehlermeldungen im Frontend, falls keine LigaID angegeben wurde oder die Daten nicht geladen werden konnten.

## Installation

1. Den Ordner `tt-live-de` in das Verzeichnis `wp-content/plugins/` der WordPress-Installation kopieren.
2. Das Plugin im WordPress-Backend unter *Plugins* aktivieren.
3. Unter *Einstellungen → TT Live DE* die Domain der gewünschten tischtennislive.de-Installation eintragen und speichern.

## Verwendung (Shortcodes)

### Ligatabelle

```
[tt_tabelle ligaid="21730"]
```

| Parameter | Beschreibung |
|-----------|--------------|
| `ligaid` | **(erforderlich)** ID der Liga auf tischtennislive.de |

### Spielplan

```
[tt_spielplan ligaid="21730" runde="1" teamID="137677"]
```

| Parameter | Beschreibung |
|-----------|--------------|
| `ligaid` | **(erforderlich)** ID der Liga auf tischtennislive.de |
| `runde` | Runde (Hin-/Rückrunde), Standard: `1` |
| `teamID` | **(optional)** ID einer Mannschaft. Wird der Parameter weggelassen, werden alle Spiele der Runde angezeigt. |

## Technische Hinweise

- Die Daten werden über `https://<domain>/Export/default.aspx` mit den Parametern `Format=XML` und `SportArt=96` abgerufen.
- Der HTTP-Timeout beträgt 15 Sekunden; der Cache-Standard liegt bei 15 Minuten.
- Alle Ausgaben werden mit den WordPress-Escaping-Funktionen (`esc_html`, `esc_url` u. a.) abgesichert.
- Voraussetzungen: WordPress mit PHP 7.4+ (typisierte Eigenschaften) und der PHP-Erweiterung `SimpleXML`.

## Lizenz

Dieses Plugin steht unter der [MIT-Lizenz](LICENSE).
