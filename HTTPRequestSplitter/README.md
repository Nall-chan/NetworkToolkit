[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# HTTP Request Splitter <!-- omit in toc -->

Gibt nur HTTP-Anfragen mit passendem Pfad und/oder Query-Parameter an seine untergeordneten Instanzen weiter.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Arbeitet unter dem [HTTP Server](../HTTPServer/README.md), dem [WebHook Receiver](../WebHookReceiver/README.md) oder einem weiteren HTTP Request Splitter.
- Auswahl nach Pfad (genau oder mit Unterpfaden) und/oder nach einem Query-Parameter (vorhanden oder mit bestimmtem Wert).
- Entfernt auf Wunsch den gewählten Pfad, sodass die Kinder nur den Rest sehen.
- Einfache Kinder (z.B. JSON Decoder) erhalten wahlweise Body, Query als JSON oder die ganze Anfrage, eigene Module die ganze Anfrage.
- Antwortet ein Kind, wird diese Antwort an den Aufrufer gesendet.

Beispiel: Ein HTTP Server auf Port 8080 mit zwei Splittern. `/wetter` geht an einen JSON Decoder für die Wetterstation, `/strom?zaehler=1` an einen zweiten JSON Decoder.

![Datenfluss mit HTTP Request Splittern](imgs/dataflow_example.svg)

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Ein [HTTP Server](../HTTPServer/README.md) oder [WebHook Receiver](../WebHookReceiver/README.md)

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **HTTP Request Splitter** zu finden. Er wird unter einem HTTP Server oder WebHook Receiver angelegt, die gewünschten Instanzen (z.B. JSON Decoder) darunter.

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Pfad | Path | string | | z.B. `/wetter`, Groß- und Kleinschreibung egal. Leer = alle Pfade. Beim WebHook Receiver ist es der Pfad nach `/hook/<Name>`. |
| Unterpfade einschließen | SubPaths | boolean | `true` | `/wetter/garten` passt auch zu `/wetter`, `/wetterstation` nicht. |
| Pfad entfernen | StripPath | boolean | `false` | Die Kinder erhalten nur den Rest, z.B. `/garten`. |
| Query-Parameter | QueryName | string | | Name eines Parameters, der vorhanden sein muss. Leer = keine Prüfung. |
| Wert | QueryValue | string | | Erwarteter Wert des Parameters. Leer = Parameter muss nur vorhanden sein. |
| Daten für einfache Kinder | Payload | integer | `0` | Wie beim WebHook Receiver: `0` = automatisch, `1` = Body, `2` = Query als JSON, `3` = ganze Anfrage. |

Die Zusammenfassung zeigt den Filter, z.B. `/strom/…?zaehler=1`.

> [!NOTE]
> Passt eine Anfrage zu keinem Splitter, antwortet der übergeordnete Empfänger trotzdem mit seiner eingestellten Antwort (z.B. `200 OK`).

## 5. Statusvariablen

Das Modul hat keine Statusvariablen.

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
