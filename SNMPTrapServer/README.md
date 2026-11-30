[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# SNMP Trap Server <!-- omit in toc -->

Empfängt SNMP-Traps und -Informs (SNMPv1, v2c und v3) von Switches, Routern, USV, NAS und anderen Geräten und verteilt sie an SNMP Trap Devices.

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

- Empfängt [SNMP](https://de.wikipedia.org/wiki/Simple_Network_Management_Protocol)-Traps über einen UDP Socket von Symcon (üblich: Port 162).
- SNMPv1 und v2c mit Prüfung der Community, SNMPv1-Traps werden nach [RFC 3584](https://www.rfc-editor.org/rfc/rfc3584) auf eine Trap-OID umgesetzt.
- SNMPv3 mit Benutzern nach [RFC 3414](https://www.rfc-editor.org/rfc/rfc3414) (USM):
  - Authentifizierung: MD5, SHA-1, SHA-224, SHA-256, SHA-384, SHA-512 ([RFC 7860](https://www.rfc-editor.org/rfc/rfc7860))
  - Verschlüsselung: DES, AES-128 ([RFC 3826](https://www.rfc-editor.org/rfc/rfc3826)), AES-192 und AES-256 (Schlüsselverlängerung nach Blumenthal wie net-snmp `AES192`/`AES256`, oder nach Reeder wie Cisco bzw. net-snmp `AES192C`/`AES256C`)
- Beantwortet Informs (SNMPv1/v2c), damit der Absender sie nicht wiederholt.
- Verteilt die Traps an [SNMP Trap Devices](../SNMPTrapDevice/README.md) und merkt sich die Absender für den [SNMP Trap Configurator](../SNMPTrapConfigurator/README.md).

Geprüft mit net-snmp 5.9 (`snmptrap`, `snmpinform`) für alle genannten Verfahren.

> [!NOTE]
> SNMPv3-Informs werden empfangen und weitergegeben, aber nicht beantwortet (dafür müsste Symcon als eigene SNMP-Engine mit Engine-ID auftreten). Der Absender wiederholt sie dann. Für SNMPv3 Traps verwenden.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Die Geräte sind so eingestellt, dass sie Traps an die IP-Adresse von Symcon senden (Port 162).

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **SNMP Trap Server** zu finden. Beim Anlegen schlägt die Konsole einen UDP Socket auf Port 162 für alle Schnittstellen (`0.0.0.0`) vor.

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Erlaubte Communities | Communities | string | | SNMPv1/v2c: erlaubte Communities, durch Komma getrennt. Leer = alle. |
| SNMPv3-Benutzer | Users | string | `[]` | Liste mit Benutzername, Authentifizierung (`MD5`, `SHA`, `SHA224`, `SHA256`, `SHA384`, `SHA512` oder leer), Passwort, Verschlüsselung (`DES`, `AES`, `AES192`, `AES256`, `AES192C`, `AES256C` oder leer) und Passwort. |

Passwörter brauchen mindestens 8 Zeichen, Verschlüsselung setzt Authentifizierung voraus. Ein SNMPv3-Trap muss genau die Sicherheitsstufe des Benutzers haben. Traps von unbekannten Benutzern, mit falschem Passwort oder falscher Community werden verworfen; den Grund zeigt das Debug der Instanz.

> [!TIP]
> Die Engine-ID des Absenders muss nicht eingetragen werden, sie wird aus dem Trap übernommen.

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 104 | Inaktiv, der UDP Socket ist nicht geöffnet |
| 201 | Ungültiger Eintrag bei den SNMPv3-Benutzern (Grund im Debug) |

## 5. Statusvariablen

Der SNMP Trap Server hat keine Statusvariablen.

## 6. Visualisierung

Der SNMP Trap Server hat keine Darstellung in der Visualisierung.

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
