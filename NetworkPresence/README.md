[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# Network Presence <!-- omit in toc -->

Anwesenheit eines Geräts bzw. einer Person aus mehreren Quellen: Variablen anderer Instanzen (DHCP, Wake On LAN, Syslog, SNMP, beliebige andere) und ein eingebauter Ping.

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

Kein einzelnes Signal erkennt Anwesenheit zuverlässig: Eine DHCP-Anfrage meldet das Kommen sofort, aber nie das Gehen. Smartphones im Ruhezustand antworten oft minutenlang nicht auf Ping. Ein Access Point meldet Verbinden und Trennen genau, aber nicht jeder sendet das per Syslog oder SNMP. Das Modul verknüpft deshalb mehrere Quellen:

- Beobachtet beliebige Variablen anderer Instanzen, ohne Datenfluss und ohne eigene Netzwerkzugriffe, z.B.:
  - [DHCP Sniffer](../DHCPSniffer/README.md) **Anfrage empfangen**: Gerät verbindet sich mit dem Netzwerk.
  - [Wake On LAN](../WakeOnLan/README.md) **Letzte Adressanfrage** und **Erreichbar**.
  - [Syslog Device](../SyslogDevice/README.md) **Letzte Meldung** vom Access Point bzw. Controller (Verbinden/Trennen).
  - [SNMP Trap Device](../SNMPTrapDevice/README.md) **Letzter Trap** bzw. **Variablen des letzten Traps**.
  - Variablen anderer Module, z.B. Router, Bluetooth oder Geofencing einer App.
- Optional ein eigener Ping in einstellbarem Abstand.
- **Kommen** sofort beim ersten Lebenszeichen. **Gehen** nach einer einstellbaren Zeit ohne Lebenszeichen oder, bei einer ausdrücklichen Abmeldung (z.B. „getrennt“ vom Access Point), nach einer kurzen Karenzzeit, damit der Wechsel zwischen Access Points (Roaming) keine Abwesenheit auslöst.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Mindestens eine Quelle (Variable oder Ping).

> [!IMPORTANT]
> Viele Smartphones verwenden je WLAN eine zufällige MAC-Adresse. Für die Erkennung per DHCP oder Access Point muss im Smartphone für das Heim-WLAN die feste Geräteadresse eingestellt sein.

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **Network Presence** zu finden. Je Gerät bzw. Person wird eine Instanz angelegt. Sie hat keine übergeordnete Instanz.

![Konfiguration](imgs/config.png)

> [!TIP]
> Der [DHCP Configurator](../DHCPConfigurator/README.md) legt die Instanz bereits verknüpft mit dem DHCP Sniffer bzw. Wake On LAN des Geräts an, inklusive Ping auf dessen IP-Adresse.

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Quellen | Sources | string | `[]` | Liste mit Variable (`VariableID`, Standard `1` = keine Auswahl), Regel (`Rule`) und den Mustern `ComePattern`/`GoPattern`, siehe unten. |
| IP-Adresse oder Hostname | PingHost | string | | Eingebauter Ping. Leer = kein Ping. |
| Intervall | PingInterval | integer | `60` | Abstand der Pings in Sekunden (mindestens 10). |
| Abwesend ohne Lebenszeichen nach | AbsentTimeout | integer | `15` | Minuten. `0` = nie, dann nur über ein „geht“-Signal. |
| Abwesend nach Signal „geht“ | GoDelay | integer | `60` | Sekunden Karenzzeit ab der ersten ausdrücklichen Abmeldung. Weitere Abmeldungen verlängern sie nicht, ein Lebenszeichen in dieser Zeit hebt sie auf. |

Regeln für die Quellen:

| Wert | Regel | Bedeutung |
| --- | --- | --- |
| `0` | Aktualisierung = anwesend | Jede Aktualisierung der Variable ist ein Lebenszeichen, der Wert ist egal. Für Ereignis- und Zeitpunkt-Variablen. |
| `1` | Wert = Zustand | An/wahr bzw. größer 0 = anwesend, aus/falsch bzw. 0 = „geht“. Profile auf `.Reversed` werden berücksichtigt. |
| `2` | Text mit Mustern | Passt der Text auf das Muster „kommt“, ist das ein Lebenszeichen, passt er auf das Muster „geht“, eine Abmeldung. Reguläre Ausdrücke ohne Begrenzungszeichen, Groß- und Kleinschreibung egal. „kommt“ wird zuerst geprüft. |

> [!TIP]
> „connected“ steckt auch in „disconnected“. Muster daher eindeutig formulieren, z.B. `AA:BB:CC:DD:EE:FF connected` und `AA:BB:CC:DD:EE:FF disconnected` (je nach Text des Access Points) oder mit Wortgrenze `\bconnected`.

> [!NOTE]
> Eine Quelle mit Regel `1` meldet bei aus/falsch ein „geht“. Ein Lebenszeichen einer anderen Quelle innerhalb der Karenzzeit hebt es auf. Quellen, die dasselbe Gerät widersprüchlich bewerten (z.B. ein Ping auf eine veraltete IP-Adresse), besser weglassen.

Beispiel für ein Smartphone: DHCP Sniffer **Anfrage empfangen** mit Regel `0`, Ping auf die IP-Adresse des Smartphones, abwesend nach 15 Minuten ohne Lebenszeichen.

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 201 | Ungültiger regulärer Ausdruck in den Quellen |

Die Zusammenfassung zeigt die Anzahl der Quellen (Ping zählt mit).

## 5. Statusvariablen

| Ident | Name | Typ | Bedeutung |
| --- | --- | --- | --- |
| PRESENT | Anwesend | boolean | Anwesend bzw. abwesend. |
| LAST_SEEN | Zuletzt gesehen | integer | Zeitpunkt des letzten Lebenszeichens. |
| LAST_SOURCE | Letzte Quelle | string | Quelle des letzten Lebenszeichens bzw. der letzten Abmeldung, z.B. `DHCP Sniffer / Anfrage empfangen` oder `Ping 192.168.1.20`. |

## 6. Visualisierung

### Kachel Visualisierung

**Anwesend** erscheint grün bzw. grau mit Haus-Symbol.

### WebFront Visualisierung

Das klassische WebFront zeigt die Symbole (Font Awesome) der Statusvariablen nicht an.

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
