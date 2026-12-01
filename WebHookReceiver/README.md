[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# WebHook Receiver <!-- omit in toc -->

Nimmt Anfragen an einem WebHook von Symcon an und gibt sie in den Datenfluss weiter, z.B. an einen JSON Decoder oder eine Register Variable.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
  - [Datenfluss](#datenfluss)
  - [Absicherung](#absicherung)
  - [Antwort](#antwort)
  - [Eigene Schnittstelle für Entwickler](#eigene-schnittstelle-für-entwickler)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

Viele Geräte und Dienste melden Ereignisse per HTTP an eine einstellbare Adresse (Webhook, HTTP-Callback), z.B. Sensoren, Kameras, Shelly-Aktionen, Wetterstationen oder Online-Dienste wie GitHub. Das Modul stellt dafür eine Adresse `/hook/<Name>` bereit und gibt jede Anfrage an die untergeordneten Instanzen weiter.

- Untergeordnete Instanzen mit der einfachen Schnittstelle (z.B. JSON Decoder, Register Variable) erhalten wahlweise den Body, die Query-Parameter als JSON oder die ganze Anfrage als JSON.
- Eigene Module erhalten über eine eigene Schnittstelle Methode, Pfad, Query, Header, Body und Absender und können die Antwort selbst bestimmen.
- Absicherung: erlaubte Methoden, erlaubte Absender (IP-Adressen und Netze), Authentifizierung (Basic, Token im Pfad oder Bearer-Token im Header) und Prüfung einer HMAC-Signatur.
- Einstellbare Antwort (Statuscode, Content-Type, Text).
- Mit dem [HTTP Request Splitter](../HTTPRequestSplitter/README.md) lassen sich Anfragen nach Unterpfad oder Query-Parameter auf verschiedene Instanzen verteilen. Für einen eigenen Port statt des Webservers von Symcon gibt es den [HTTP Server](../HTTPServer/README.md).

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Der Absender erreicht Symcon (lokal unter `http://<IP>:3777/hook/<Name>` oder von außen über Symcon Connect).

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **WebHook Receiver** zu finden. Jede Instanz stellt genau einen Hook bereit. Die gewünschten Instanzen (z.B. JSON Decoder) werden als untergeordnete Instanzen angelegt bzw. verbunden.

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Name des Hooks | Hook | string | | Ergibt die Adresse `/hook/<Name>`. Buchstaben, Ziffern, `_`, `.` und `-`. Unterpfade wie `/hook/<Name>/kueche` kommen ebenfalls an. |
| Daten für einfache untergeordnete Instanzen | Payload | integer | `0` | `0` = automatisch (Body, ohne Body die Query als JSON), `1` = Body, `2` = Query-Parameter als JSON, `3` = ganze Anfrage als JSON |
| Alle Methoden erlauben | AllowAllMethods | boolean | `false` | Jede Methode annehmen, auch eigene wie `UPDATE` oder `PROPFIND`. Die Liste **Erlaubte Methoden** wird dann ausgeblendet. |
| Erlaubte Methoden | Methods | string | GET, POST | Liste mit Häkchen, vorbelegt mit GET, POST, PUT, PATCH, DELETE. Über **Hinzufügen** lassen sich eigene Methoden ergänzen (z.B. `UPDATE`). Andere Methoden werden mit `405` abgewiesen. |
| Erlaubte Absender | AllowedNetworks | string | | IP-Adressen oder Netze, durch Komma getrennt, z.B. `192.168.1.0/24, fd00::/8`. Leer = alle. |
| Authentifizierung | Auth | integer | `0` | `0` = keine, `1` = Basic, `2` = Token im Pfad, `3` = Bearer-Token im Header |
| Benutzername / Passwort | Username / Password | string | | Nur Basic-Authentifizierung. |
| HMAC-Geheimnis | SignatureSecret | string | | Leer = keine Signaturprüfung. |
| Header mit der Signatur | SignatureHeader | string | `X-Hub-Signature-256` | |
| Statuscode | ResponseCode | integer | `200` | |
| Content-Type | ResponseType | string | `text/plain; charset=utf-8` | |
| Text | ResponseBody | string | `OK` | |

Beispiel: Ein Gerät ruft `http://192.168.1.10:3777/hook/wetter?temp=21.5&hum=55` auf. Bei `Payload` = automatisch erhält ein JSON Decoder `{"temp":"21.5","hum":"55"}` und legt daraus die Variablen `temp` und `hum` an. Ein POST mit JSON-Body wird unverändert weitergegeben.

> [!IMPORTANT]
> Eine Register Variable braucht als Ziel ein Skript. Darin stehen die empfangenen Daten in `$_IPS['VALUE']`.

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 104 | Inaktiv, kein Name eingetragen |
| 201 | Ungültiger Name des Hooks |
| 202 | Ungültiger Eintrag bei den erlaubten Absendern |
| 203 | Benutzername für die Basic-Authentifizierung fehlt |

Das Formular zeigt nur die Felder, die zur gewählten Authentifizierung gehören. Die Liste **Adressen** zeigt die vollständigen Adressen (bei Token im Pfad mit Token), ein Klick zeigt sie in einem Fenster zum Kopieren. Bei Token im Pfad und Bearer-Token zeigt das Feld **Token** das Token bzw. die fertige Header-Zeile `Authorization: Bearer …`. **Token erneuern** macht das bisherige Token ungültig.

### Datenfluss

![Datenfluss des WebHook Receivers](imgs/dataflow_overview.svg)

Der WebHook Receiver hat keine übergeordnete Instanz im Datenfluss, er erhält die Anfragen vom Webserver von Symcon über den Hook. Jede Anfrage geht an alle untergeordneten Instanzen: einfache Instanzen (z.B. JSON Decoder) erhalten die Daten nach der Einstellung `Payload`, eigene Module und der [HTTP Request Splitter](../HTTPRequestSplitter/README.md) die ganze Anfrage. Antworten gehen über die Rückgabe von `ReceiveData` an den Absender zurück.

### Absicherung

Die Prüfungen laufen in dieser Reihenfolge:

1. Erlaubte Absender: andere Adressen erhalten `403`. Über Symcon Connect gilt die Adresse aus `X-Forwarded-For`.
2. Erlaubte Methoden: andere Methoden erhalten `405` mit dem Header `Allow`.
3. Authentifizierung:
   - **Basic:** Benutzername und Passwort, sonst `401`.
   - **Token im Pfad:** `/hook/<Name>/<Token>`, sonst `404` (ohne Hinweis, dass der Hook existiert).
   - **Bearer-Token:** Header `Authorization: Bearer <Token>`, sonst `401`. Den Header gibt das Modul nicht an die untergeordneten Instanzen weiter.
4. HMAC-Signatur: HMAC-SHA256 des Body mit dem Geheimnis im eingestellten Header, als `sha256=<hex>` (z.B. GitHub), `<hex>` oder Base64. Sonst `401`.

Abgewiesene Zugriffe mit falschen Angaben stehen als Warnung im Meldungsprotokoll.

### Antwort

Ohne weitere Angaben antwortet der Hook mit dem eingestellten Statuscode, Content-Type und Text. Liefert eine untergeordnete Instanz in `ReceiveData` einen Text zurück, wird dieser als Antwort gesendet. Ein JSON-Objekt mit `Body` (und optional `Code` und `ContentType`) setzt die ganze Antwort:

```php
return json_encode(['Code' => 200, 'ContentType' => 'application/json', 'Body' => '{"ok":true}']);
```

### Eigene Schnittstelle für Entwickler

Eigene Module verbinden sich mit `parentRequirements` `{F900ADD6-3621-4BE5-8698-6F00D623BD49}` und `implemented` `{51DAD13C-F793-4E7A-845B-F53DC91877AA}`. Dieselbe Schnittstelle bieten der [HTTP Server](../HTTPServer/README.md) und der [HTTP Request Splitter](../HTTPRequestSplitter/README.md).

![Schnittstellen zu untergeordneten Instanzen](imgs/dataflow_interface.svg)

Sie erhalten:

| Feld | Inhalt |
| --- | --- |
| Method | Methode in Großbuchstaben |
| Path | Pfad nach dem Hook (ohne Token), z.B. `/kueche` |
| Query | Query-Parameter als Objekt |
| Headers | Header als Objekt (ohne `Authorization`) |
| ClientIP | Adresse des Absenders |
| Buffer | Body, Hex-kodiert (`hex2bin`) |

## 5. Statusvariablen

Das Modul hat keine Statusvariablen. Die Daten verarbeiten die untergeordneten Instanzen.

## 6. Visualisierung

Das Modul hat keine Darstellung in der Visualisierung.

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
