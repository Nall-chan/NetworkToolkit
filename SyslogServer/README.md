[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# Syslog Server <!-- omit in toc -->

Empfängt Syslog-Meldungen von Routern, NAS, Switches und anderen Geräten per UDP oder TCP und verteilt sie an Syslog Devices.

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

- Empfängt [Syslog](https://de.wikipedia.org/wiki/Syslog)-Meldungen über einen UDP Socket oder einen Server Socket (TCP) von Symcon.
- Versteht beide Formate: BSD-Syslog ([RFC 3164](https://www.rfc-editor.org/rfc/rfc3164)) und Syslog-Protokoll ([RFC 5424](https://www.rfc-editor.org/rfc/rfc5424)), auch mit den üblichen Abweichungen (ohne Hostname, ISO-Zeitstempel).
- TCP mit beiden Rahmungsarten nach [RFC 6587](https://www.rfc-editor.org/rfc/rfc6587): Längenangabe (Octet Counting) oder Zeilenende.
- Verteilt die ausgewerteten Meldungen an [Syslog Devices](../SyslogDevice/README.md) und merkt sich die Absender für den [Syslog Configurator](../SyslogConfigurator/README.md).

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Die Geräte sind so eingestellt, dass sie ihre Meldungen an die IP-Adresse von Symcon senden (üblich: UDP-Port 514).

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **Syslog Server** zu finden. Beim Anlegen bietet die Konsole einen UDP Socket oder einen Server Socket (TCP) an, jeweils mit Port 514 vorgeschlagen. Für UDP und TCP gleichzeitig werden zwei Syslog Server angelegt.

![Konfiguration](imgs/config.png)

> [!IMPORTANT]
> Der UDP Socket muss auf der Adresse lauschen, an die die Geräte senden. `0.0.0.0` (alle Schnittstellen) ist vorgeschlagen. Ist eine bestimmte Adresse eingetragen, kommen Meldungen an andere Adressen von Symcon (z.B. `127.0.0.1`) nicht an.

Der Syslog Server hat keine Eigenschaften. Die Zusammenfassung zeigt Protokoll und Port des Sockets, z.B. `UDP 514`. Die Absender werden mit dem [Syslog Configurator](../SyslogConfigurator/README.md) eingerichtet.

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 104 | Inaktiv, der Socket ist nicht geöffnet |

## 5. Statusvariablen

Der Syslog Server hat keine Statusvariablen.

## 6. Visualisierung

Der Syslog Server hat keine Darstellung in der Visualisierung.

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
