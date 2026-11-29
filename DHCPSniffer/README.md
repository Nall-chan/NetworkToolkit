[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetwork%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](../README.md#2-changelog)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetwork%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/Network/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/Network/actions)
[![Run Tests](https://github.com/Nall-chan/Network/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/Network/actions)

# DHCP Sniffer <!-- omit in toc -->

Reagiert auf Anfragen eines Geräts nach einer IP-Adresse (DHCP oder BOOTP), z.B. wenn sich ein Smartphone im WLAN anmeldet.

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

Geräte ohne feste IP-Adresse fragen beim Verbinden mit dem Netzwerk per [DHCP](https://de.wikipedia.org/wiki/Dynamic_Host_Configuration_Protocol) oder [BOOTP](https://de.wikipedia.org/wiki/Bootstrap_Protocol) nach einer Adresse. Diese Anfrage geht als Rundruf an alle Geräte im Netzwerk. Das Modul hört diese Anfragen mit, erkennt das Gerät an seiner MAC-Adresse und setzt eine Statusvariable. Darauf lassen sich Ereignisse und Ablaufpläne auslösen.

Beispiele: Ein Smartphone meldet sich im WLAN an (Anwesenheit), ein Gerät wird eingeschaltet.

Das Modul reagiert nur auf die Anfrage selbst. Wie oft ein Gerät fragt, bestimmt das Gerät: Viele Geräte fragen nur beim Verbinden und bei Ablauf der Adresszuteilung (Lease), Smartphones teils auch beim Aufwachen.

## 2. Voraussetzungen

- Symcon ab Version 8.2
- Symcon und das Gerät befinden sich im selben Netzwerksegment (Rundrufe werden von Routern nicht weitergeleitet).
- Das Gerät bezieht seine IP-Adresse per DHCP oder BOOTP.

> [!IMPORTANT]
> Viele Smartphones verwenden je WLAN eine zufällige MAC-Adresse (private WLAN-Adresse, randomisierte MAC). Für die Erkennung muss im Smartphone für dieses WLAN die feste Geräteadresse eingestellt sein oder die dort angezeigte WLAN-MAC-Adresse eingetragen werden.

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **DHCP Sniffer** zu finden. Für jedes Gerät wird eine eigene Instanz angelegt. Symcon legt beim ersten Mal automatisch einen UDP Socket auf Port 67 (Rundruf erlaubt, Adresse wiederverwendbar) als übergeordnete Instanz an, den alle DHCP Sniffer gemeinsam nutzen.

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| Protokoll | Protocol | integer | `2` | `0` = nur DHCP-Anfragen (DHCPREQUEST), `1` = nur BOOTP, `2` = DHCP und BOOTP |
| MAC-Adresse des Geräts | Address | string | | MAC-Adresse, z.B. `94:7B:AE:C5:66:46`. Trennzeichen `:`, `-` und Leerzeichen sind erlaubt, Groß- und Kleinschreibung egal. |
| Statusvariable | Action | integer | `0` | `0` = Ereignis (bei jeder Anfrage auf `true` gesetzt), `1` = Impuls (`true`, direkt danach `false`), `2` = Umschalten (wechselt bei jeder Anfrage) |

Ist keine gültige MAC-Adresse eingetragen, zeigt die Instanz Status 201.

Beispiel per PHP:

```php
IPS_SetProperty(12345, 'Address', '94:7B:AE:C5:66:46');
IPS_SetProperty(12345, 'Action', 0);
IPS_ApplyChanges(12345);
```

> [!TIP]
> Die MAC-Adresse eines Geräts steht meist in der Geräteliste des Routers (z.B. FRITZ!Box: Heimnetz, Netzwerk).

## 5. Statusvariablen

Je nach Einstellung **Statusvariable** legt die Instanz genau eine Variable an. Beim Wechsel der Einstellung wird die bisherige Variable gelöscht.

| Ident | Typ | Bedeutung |
| --- | --- | --- |
| EVENT | boolean | Wird bei jeder Anfrage des Geräts auf `true` gesetzt (Ereignis „bei Aktualisierung“ verwenden). |
| IMPULSE | boolean | Bei jeder Anfrage kurz `true`, danach wieder `false`. |
| TOGGLE | boolean | Wechselt bei jeder Anfrage den Wert. |

## 6. Visualisierung

Die Statusvariable wird als Wert ohne Bedienung angezeigt.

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
