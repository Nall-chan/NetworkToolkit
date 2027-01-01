[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# WebHook Reverse Proxy <!-- omit in toc -->

Stellt Dateien aus dem Datenverzeichnis von Symcon und Inhalte anderer Server im Netzwerk über WebHooks bereit. Ersatz für den alten `user`-Ordner des WebServers.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
  - [Hooks](#hooks)
  - [Zugriff auf lokale Dateien](#zugriff-auf-lokale-dateien)
  - [Authentifizierung](#authentifizierung)
  - [Adressen](#adressen)
  - [Einbinden in die Visualisierung](#einbinden-in-die-visualisierung)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Liefert Dateien aus den Ordnern `user` und `HookProxy` im Datenverzeichnis von Symcon aus, z.B. Bilder, HTML-, CSS- und JavaScript-Dateien, Audio und Video. Ohne Skript, nur über die Konfiguration.
- Reicht Inhalte anderer Server (http, https, ftp) durch, z.B. das Standbild einer Kamera im lokalen Netzwerk.
- Je Hook wählbar: keine Authentifizierung, Benutzername und Passwort (HTTP-Basic) oder ein geheimer Pfadteil (Token).
- Optional werden Anfragen aus der Visualisierung ohne Authentifizierung zugelassen.
- Unterstützt Teilabrufe (Spulen in Audio und Video) und Browser-Cache (unveränderte Dateien werden nicht erneut übertragen).

Der alte `user`-Ordner des WebServers hat eine eigene Authentifizierung, die nur für diesen Ordner gilt, und wird von Symcon nicht mehr empfohlen. Mit diesem Modul bleiben die Dateien im selben Ordner und sind über `/hook/<Name>/` erreichbar.

## 2. Voraussetzungen

- Symcon ab Version 9.0

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **WebHook Reverse Proxy** zu finden. Eine Instanz kann beliebig viele Hooks bereitstellen.

![Konfiguration](imgs/config.png)

### Hooks

Jede Zeile der Liste **Hooks** ist ein WebHook unter `/hook/<Name>/`. Beim Bearbeiten einer Zeile zeigt das Fenster nur die Einstellungen, die zur gewählten Art und Authentifizierung gehören.

| Spalte | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Aktiv | Active | boolean | `true` | Nur aktive Hooks werden bereitgestellt. |
| Hook | Hook | string | | Name des Hooks, ergibt die Adresse `/hook/<Name>/`. Buchstaben, Ziffern, `_`, `.` und `-`, jeder Name nur einmal. |
| Art | Type | integer | `0` | `0` = Ordner, `1` = URL |
| Ordner | Root | integer | `0` | Nur Art Ordner: `0` = `user`, `1` = `HookProxy` im Datenverzeichnis von Symcon (z.B. `C:\ProgramData\Symcon\` unter Windows, `/var/lib/symcon/` unter Linux). Den Ordner `HookProxy` legt die Instanz bei Bedarf an. |
| Unterordner oder URL | Source | string | | Art Ordner: Unterordner, z.B. `bilder/garten`, leer = ganzer Ordner. Art URL: vollständige Adresse, z.B. `http://192.168.1.20/snapshot.jpg`. |
| Authentifizierung | Auth | integer | `0` | `0` = keine, `1` = Basic-Authentifizierung, `2` = Token im Pfad, siehe [Authentifizierung](#authentifizierung). |
| Visu erlauben | AllowVisu | boolean | `false` | Anfragen aus der Visualisierung ohne Authentifizierung zulassen, siehe [Einbinden in die Visualisierung](#einbinden-in-die-visualisierung). |
| Download | ForceDownload | boolean | `false` | Der Browser speichert die Datei, statt sie anzuzeigen. |
| Query weiterreichen | AllowQuery | boolean | `false` | Nur Art URL: Parameter der Anfrage (`?a=1`) ergänzen bzw. überschreiben die Parameter der URL. |
| Keine SSL-Prüfung | NoSSLCheck | boolean | `false` | Nur Art URL: Zertifikat nicht prüfen, z.B. bei selbst signierten Zertifikaten. |

Verhalten der Art **Ordner**:

- Unterordner werden mitgeliefert: `/hook/bilder/garten/teich.jpg` liefert `<Ordner>/garten/teich.jpg`.
- Beim Aufruf eines Ordners wird `index.html` bzw. `index.htm` ausgeliefert. Gibt es keine, antwortet der Hook mit `403`. Ordnerinhalte werden nie aufgelistet.
- Dateien und Ordner, deren Name mit `.` beginnt (z.B. `.htpasswd`), werden nicht ausgeliefert.
- Pfade außerhalb des gewählten Ordners (`..`, Verknüpfungen) werden abgewiesen.
- Nur `GET` und `HEAD` sind erlaubt.

Beispiel per PHP:

```php
IPS_SetProperty(12345, 'Hooks', json_encode([
    ['Active' => true, 'Hook' => 'bilder', 'Type' => 0, 'Root' => 0, 'Source' => 'bilder', 'Auth' => 2, 'AllowVisu' => true, 'ForceDownload' => false, 'AllowQuery' => false, 'NoSSLCheck' => false]
]));
IPS_ApplyChanges(12345);
```

Ungültige Zeilen (z.B. doppelter Name, Unterordner mit `..`, URL ohne Host) werden nicht bereitgestellt. Die Instanz zeigt dann Status 201, den Grund nennt die Liste **Adressen**.

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 201 | Mindestens ein Hook ist ungültig |

### Zugriff auf lokale Dateien

Das Modul greift nur in diesem Umfang auf das Dateisystem zu:

- **Lesen** nur unterhalb der Ordner `user` und `HookProxy` im Datenverzeichnis von Symcon. Andere Ordner lassen sich nicht einstellen, die Auswahl ist eine feste Liste.
- **Prüfen jedes Pfads:** Der angefragte Pfad wird per `realpath` aufgelöst und muss danach noch im gewählten Ordner liegen. `..`, Verknüpfungen nach außen und Namen mit führendem `.` werden abgewiesen. Ordnerinhalte werden nie aufgelistet.
- **Schreiben** nur einmalig: Fehlt der Ordner `HookProxy`, legt die Instanz ihn an. Dateien schreibt, ändert oder löscht das Modul nie.
- Hooks der Art URL nehmen nur `http`, `https` und `ftp` an. Lokale Dateien lassen sich darüber nicht abrufen (kein `file://`).

Der Ordner `user` ist der bisherige Ordner des WebServers für eigene Dateien. Der Ordner `HookProxy` ist für Nutzer gedacht, die ihre Dateien bewusst getrennt vom `user`-Ordner ablegen wollen.

### Große Dateien

Symcon begrenzt die Ausgabe eines WebHooks auf 1 MB (1.048.576 Byte). Das gilt für Dateien und für Inhalte anderer Server:

- **Audio und Video:** Player rufen die Datei in Teilen ab. Das Modul liefert je Abruf höchstens 512 KB, die Dateigröße ist dadurch nicht begrenzt.
- **Alles andere** (z.B. Fotos, PDF-Dateien, Downloads) wird am Stück abgerufen. Ist der Inhalt größer als die Grenze, antwortet das Modul mit einer Fehlerseite (HTTP 500) und schreibt eine Warnung ins Meldungsprotokoll.

Für größere Dateien den [Spezialschalter](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/spezialschalter/) `ScriptOutputBufferLimit` erhöhen (Angabe in Byte) und Symcon neu starten. Das Modul übernimmt den neuen Wert. Der Schalter gilt für die Ausgaben aller Skripte, größere Ausgaben belegen entsprechend mehr Arbeitsspeicher.

### Authentifizierung

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Benutzername | Username | string | | Benutzername für alle Hooks mit Basic-Authentifizierung. |
| Passwort | Password | string | | Passwort für alle Hooks mit Basic-Authentifizierung. |

- **Keine**: Jeder, der die Adresse kennt und Symcon erreicht, kann die Dateien abrufen.
- **Basic-Authentifizierung**: Der Browser fragt nach Benutzername und Passwort der Instanz. Für Bilder in der Visualisierung oder in der Symcon-App ungeeignet, da dort keine Abfrage erscheint.
- **Token im Pfad**: Die Adresse enthält einen geheimen Teil, z.B. `/hook/bilder/_zwmptSA7tD8vvIGyuWgvw/teich.jpg`. Ohne oder mit falschem Token antwortet der Hook mit `404`. Relative Links in HTML-, CSS- und JavaScript-Dateien behalten den Token automatisch, eine ganze Webseite im Ordner funktioniert also ohne Anpassung. Das Token wird aus einem Geheimnis der Instanz berechnet. **Token erneuern** erzeugt ein neues Geheimnis, alle bisherigen Token-Adressen werden ungültig.

> [!IMPORTANT]
> Basic-Authentifizierung und Token nur über HTTPS (z.B. Symcon Connect) verwenden, wenn die Adresse außerhalb des eigenen Netzwerks genutzt wird. Ohne Verschlüsselung sind Passwort und Token mitlesbar.

Abgewiesene Zugriffe (falsches Passwort, falsches Token) schreibt die Instanz als Warnung mit IP-Adresse ins Meldungsprotokoll. Bei Zugriffen über Symcon Connect steht dort die Adresse des Aufrufers mit dem Zusatz `(via 127.0.0.1)`. Die erste Anfrage eines Browsers ohne Passwort gehört zum normalen Ablauf der Basic-Authentifizierung und wird nicht gemeldet.

### Adressen

Die Liste **Adressen** im Aktionsbereich zeigt je Hook die Adresse (bei Token mit dem Token) und Hinweise wie `inaktiv`, `Ordner existiert nicht` oder den Grund einer ungültigen Zeile. Ein Klick auf eine Adresse öffnet ein Fenster mit dem Token und der relativen Adresse zum Kopieren sowie Links für alle Netzwerkadressen des Servers (Port 3777) und, falls aktiv, für Symcon Connect. Die Adresse gilt relativ zum Server, z.B. `http://192.168.1.10:3777/hook/bilder/`.

### Einbinden in die Visualisierung

Bilder, HTML-Seiten und Medien werden mit ihrer Adresse eingebunden, z.B. in einer HTML-Box:

```html
<img src="/hook/bilder/_zwmptSA7tD8vvIGyuWgvw/teich.jpg">
```

Mit **Visu erlauben** werden Anfragen ohne Passwort bzw. Token angenommen, wenn der Browser sie von einer Seite der Visualisierung sendet (Kachel-Visualisierung unter `/tile/` oder die Startseite `/`, auf der je nach Einstellung das WebFront oder die Kachel-Visualisierung läuft) und die Visualisierung unter derselben Adresse geladen wurde wie der Hook. Auf welchem Gerät der Browser läuft, spielt keine Rolle. Das gilt auch für Inhalte in HTML-Boxen.

> [!TIP]
> Hook-Adressen in der Visualisierung relativ angeben (`/hook/bilder/…`, ohne `http://` und Host). Dann passen sie zu jeder Adresse, unter der die Visualisierung aufgerufen wird. Das funktioniert auch über Symcon Connect. Bei einer absoluten Adresse mit anderem Namen als im Browser (z.B. Visualisierung über `http://symcon.local:3777`, Bild über `http://192.168.1.10:3777/hook/…`) wird die Anfrage abgewiesen.

> [!WARNING]
> **Visu erlauben** prüft nur die vom Browser gesendete Herkunftsseite (Referer). Außerhalb eines Browsers lässt sie sich fälschen. Die Option erspart den Token in der Visualisierung, schützt aber nicht vor gezielten direkten Abrufen. Für vertrauliche Inhalte den Token verwenden und **Visu erlauben** abschalten. In den Symcon-Apps ist voraussichtlich der Token nötig, da Apps meist keine Herkunftsseite senden (nicht geprüft).

## 5. Statusvariablen

Das Modul legt keine Statusvariablen an.

## 6. Visualisierung

Das Modul hat keine eigene Darstellung in der Visualisierung.

## 7. PHP-Befehlsreferenz

Das Modul hat keine eigenen PHP-Befehle.

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Das Modul hat keine bedienbaren Statusvariablen und keine eigenen Aktionen.

## 9. Anhang

### 1. Changelog

Siehe [Changelog der Library](../README.md#2-changelog).

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)
