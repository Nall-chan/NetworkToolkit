[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# Syslog Device <!-- omit in toc -->

Wertet die Syslog-Meldungen eines Absenders aus: Statusvariablen, Meldungsprotokoll von Symcon und Aktionen.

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

- Filtert die Meldungen eines [Syslog Server](../SyslogServer/README.md) nach Absender (IP-Adresse), Schweregrad und optional nach dem Text (regulärer Ausdruck).
- Zeigt die letzte Meldung mit Schweregrad, Programm und Zeitpunkt in Statusvariablen an.
- Schreibt Meldungen ab einem einstellbaren Schweregrad in das Meldungsprotokoll von Symcon.
- Führt eine Liste von Aktionen aus (z.B. Skript, Benachrichtigung, Variable schalten), je Aktion ab einem eigenen Schweregrad. Die Meldung wird der Aktion mitgegeben.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Ein [Syslog Server](../SyslogServer/README.md)

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **Syslog Device** zu finden. Bequemer ist das Anlegen über den [Syslog Configurator](../SyslogConfigurator/README.md), der die Absender mit ihren letzten Meldungen zeigt.

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| IP-Adresse des Absenders | Host | string | | Nur Meldungen dieser IP-Adresse. Leer = Meldungen aller Absender. |
| Meldungen auswerten bis Schweregrad | MaxSeverity | integer | `7` | Meldungen mit höherem Wert (= weniger wichtig) werden ignoriert, siehe Tabelle der Schweregrade. Absender und Schweregrad filtert bereits der Datenfluss: Symcon stellt andere Meldungen der Instanz gar nicht erst zu, das spart Last bei gesprächigen Absendern. |
| Filter auf den Meldungstext | Filter | string | | Regulärer Ausdruck ohne Begrenzungszeichen, Groß- und Kleinschreibung egal, z.B. `disk\|raid`. Leer = alle Meldungen. |
| Ins Meldungsprotokoll schreiben bis Schweregrad | LogSeverity | integer | `-1` | `-1` = aus. Sonst werden Meldungen bis zu diesem Schweregrad ins Meldungsprotokoll geschrieben: `0`–`3` als Fehler, `4` als Warnung, `5` als Hinweis, `6`–`7` als Meldung. |
| Aktionen | Actions | string | `[]` | Liste der Aktionen, siehe unten. |

Schweregrade nach RFC 5424:

| Wert | Schweregrad |
| --- | --- |
| 0 | Notfall (Emergency) |
| 1 | Alarm (Alert) |
| 2 | Kritisch (Critical) |
| 3 | Fehler (Error) |
| 4 | Warnung (Warning) |
| 5 | Hinweis (Notice) |
| 6 | Information (Informational) |
| 7 | Debug |

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 201 | Ungültiger regulärer Ausdruck im Filter |

### Aktionen

Jede Zeile der Liste **Aktionen** hat die Spalten **Aktiv**, **Beschreibung**, **Bis Schweregrad** und die Aktion selbst. Eine Aktion wird ausgeführt, wenn die Meldung die Filter der Instanz passiert und ihr Schweregrad höchstens so groß ist wie **Bis Schweregrad** der Zeile.

Die Meldung steht der Aktion als Parameter zur Verfügung, in einem Skript über `$_IPS`:

| Parameter | Inhalt |
| --- | --- |
| SYSLOG_HOST | IP-Adresse des Absenders |
| SYSLOG_HOSTNAME | Hostname aus der Meldung, leer wenn nicht enthalten |
| SYSLOG_SEVERITY | Schweregrad 0–7 |
| SYSLOG_FACILITY | Facility 0–23 (z.B. `4` = auth, `16`–`23` = local0–local7) |
| SYSLOG_APPNAME | Programm |
| SYSLOG_PROCID | Prozess-ID |
| SYSLOG_MSGID | Meldungs-ID (nur RFC 5424) |
| SYSLOG_MESSAGE | Meldungstext |
| SYSLOG_TIMESTAMP | Zeitpunkt (Unix-Zeit), aus der Meldung oder Empfangszeit |

Beispiel für ein Skript als Aktion:

```php
<?php
IPS_LogMessage('NAS', $_IPS['SYSLOG_APPNAME'] . ': ' . $_IPS['SYSLOG_MESSAGE']);
```

## 5. Statusvariablen

| Ident | Name | Typ | Bedeutung |
| --- | --- | --- | --- |
| MESSAGE | Letzte Meldung | string | Text der letzten ausgewerteten Meldung. |
| SEVERITY | Schweregrad | integer | Schweregrad der letzten Meldung (0–7), mit Text und Farbe. |
| APP_NAME | Programm | string | Programm der letzten Meldung, leer wenn nicht enthalten. |
| TIMESTAMP | Zeitpunkt der letzten Meldung | integer | Zeitpunkt aus der Meldung, sonst Empfangszeit. |

## 6. Visualisierung

### Kachel Visualisierung

Der Schweregrad erscheint als Text mit Farbe (z.B. „Fehler“ in Rot).

### WebFront Visualisierung

Das klassische WebFront zeigt die Symbole (Font Awesome) der Statusvariablen nicht an.

## 7. PHP-Befehlsreferenz

Das Modul hat keine eigenen PHP-Befehle.

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Das Modul hat keine bedienbaren Statusvariablen. Eigene Aktionen führt die Instanz über die Liste **Aktionen** aus.

## 9. Anhang

### 1. Changelog

Siehe [Changelog der Library](../README.md#2-changelog).

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)
