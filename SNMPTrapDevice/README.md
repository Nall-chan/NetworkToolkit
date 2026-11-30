[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# SNMP Trap Device <!-- omit in toc -->

Wertet die SNMP-Traps eines Absenders aus: Statusvariablen, Meldungsprotokoll von Symcon und Aktionen.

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

- Filtert die Traps eines [SNMP Trap Server](../SNMPTrapServer/README.md) nach Absender (IP-Adresse) und optional nach der Trap-OID (genau oder als Anfang, z.B. `1.3.6.1.6.3.1.1.5` für alle Standard-Traps). Beides filtert bereits der Datenfluss, andere Traps erreichen die Instanz nicht.
- Zeigt den letzten Trap mit seinen Variablen und dem Zeitpunkt an.
- Schreibt Traps auf Wunsch in das Meldungsprotokoll.
- Führt eine Liste von Aktionen aus, denen der Trap mitgegeben wird.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Ein [SNMP Trap Server](../SNMPTrapServer/README.md)

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **SNMP Trap Device** zu finden. Bequemer ist das Anlegen über den [SNMP Trap Configurator](../SNMPTrapConfigurator/README.md).

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| IP-Adresse des Absenders | Host | string | | Leer = Traps aller Absender. |
| OID des Traps | TrapOID | string | | Genau oder als Anfang an einer Punktgrenze (`1.3.6.1.6.3.1.1.5` erfasst `…5.3`, nicht `…51`). Leer = alle Traps. |
| Ins Meldungsprotokoll schreiben | LogType | integer | `-1` | `-1` = aus, `10201` = Meldung, `10203` = Hinweis, `10204` = Warnung, `10205` = Fehler |
| Aktionen | Actions | string | `[]` | Liste der Aktionen, siehe unten. |

Typische Trap-OIDs (SNMPv2-MIB): `1.3.6.1.6.3.1.1.5.1` coldStart, `…5.2` warmStart, `…5.3` linkDown, `…5.4` linkUp, `…5.5` authenticationFailure. Herstellerspezifische Traps beginnen meist mit `1.3.6.1.4.1.<Hersteller>`. SNMPv1-Traps erscheinen nach RFC 3584 umgesetzt, z.B. Enterprise `1.3.6.1.4.1.8072.2.3`, Specific Trap `17` als `1.3.6.1.4.1.8072.2.3.0.17`.

### Aktionen

Jede Zeile der Liste **Aktionen** hat die Spalten **Aktiv** und **Beschreibung** und die Aktion selbst. Aktive Aktionen werden bei jedem Trap ausgeführt, der die Filter der Instanz passiert. Der Trap steht der Aktion als Parameter zur Verfügung, in einem Skript über `$_IPS`:

| Parameter | Inhalt |
| --- | --- |
| SNMP_HOST | IP-Adresse des Absenders |
| SNMP_VERSION | `1`, `2c` oder `3` |
| SNMP_USER | Benutzer (nur SNMPv3) |
| SNMP_TRAPOID | OID des Traps |
| SNMP_UPTIME | Laufzeit des Absenders in Hundertstelsekunden |
| SNMP_ENTERPRISE | Enterprise-OID (nur SNMPv1) |
| SNMP_VARIABLES | Variablen als JSON-Liste mit `OID`, `Type` und `Value` |

Beispiel für ein Skript als Aktion:

```php
<?php
foreach (json_decode($_IPS['SNMP_VARIABLES'], true) as $Variable) {
    IPS_LogMessage('Trap ' . $_IPS['SNMP_HOST'], $Variable['OID'] . ' = ' . $Variable['Value']);
}
```

## 5. Statusvariablen

| Ident | Name | Typ | Bedeutung |
| --- | --- | --- | --- |
| TRAP_OID | Letzter Trap | string | OID des letzten Traps. |
| VARIABLES | Variablen des letzten Traps | string | Je Zeile `OID = Wert`. Texte bleiben Text, Binärwerte erscheinen als `0x…`. |
| TIMESTAMP | Zeitpunkt des letzten Traps | integer | Empfangszeit. |

## 6. Visualisierung

### Kachel Visualisierung

Die Variablen werden als Wert ohne Bedienung angezeigt, die Variablen des Traps mehrzeilig.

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
