[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# DHCP Configurator <!-- omit in toc -->

Listet alle Geräte, die per DHCP oder BOOTP eine IP-Adresse angefragt haben, und legt dafür Wake-On-LAN-, DHCP-Sniffer- und Network-Presence-Instanzen an.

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

- Hört am UDP Socket (Port 67) alle Anfragen nach einer IP-Adresse mit und merkt sich je Gerät MAC-Adresse, IP-Adresse, Hostname, Herstellerkennung (z.B. `android-dhcp-14`) und den Zeitpunkt.
- Legt für ein Gerät eine [Wake On LAN](../WakeOnLan/README.md)- und/oder eine [DHCP Sniffer](../DHCPSniffer/README.md)-Instanz an.
- Legt eine [Network Presence](../NetworkPresence/README.md)-Instanz (Anwesenheit) an, die bereits mit dem DHCP Sniffer bzw. Wake On LAN des Geräts verknüpft ist.
- Zeigt vorhandene Instanzen beider Module am selben UDP Socket an, auch wenn ihr Gerät noch nichts gesendet hat.

Der Konfigurator sucht nicht aktiv, er hört nur mit. Ein Gerät erscheint erst, wenn es eine IP-Adresse anfragt, z.B. beim Verbinden mit dem Netzwerk. Die Liste bleibt auch nach einem Neustart erhalten (höchstens 500 Geräte, die ältesten fallen heraus).

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Symcon und die Geräte befinden sich im selben Netzwerksegment (Rundrufe werden von Routern nicht weitergeleitet).

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **DHCP Configurator** zu finden. Symcon verbindet es mit dem UDP Socket auf Port 67, den auch DHCP Sniffer und Wake On LAN nutzen.

![Konfiguration](imgs/config.png)

Der Konfigurator hat keine Eigenschaften. Im Formular steht je erkanntem Gerät eine Zeile mit MAC-Adresse, IP-Adresse, Herstellerkennung und Zeitpunkt. Darunter liegen drei Zeilen, **Wake On LAN**, **DHCP Sniffer** und **Network Presence**, über die sich die Instanzen unabhängig voneinander anlegen lassen.

Network Presence ist erst anlegbar, wenn es für das Gerät einen DHCP Sniffer oder ein Wake On LAN gibt (danach das Formular neu öffnen): Deren Variablen **Anfrage empfangen** bzw. **Letzte Adressanfrage** werden als Quellen eingetragen, der Ping auf die zuletzt angefragte IP-Adresse. Weitere Quellen (z.B. Syslog vom Access Point) werden danach in der Instanz ergänzt; der Konfigurator zeigt die Zeile dann grau, weil die Konfiguration vom Vorschlag abweicht. Eine vorhandene Network-Presence-Instanz wird erkannt, wenn sie eine dieser Variablen beobachtet. **Liste leeren** löscht die gemerkten Geräte, vorhandene Instanzen bleiben in der Liste.

## 5. Statusvariablen

Der Konfigurator hat keine Statusvariablen.

## 6. Visualisierung

Der Konfigurator hat keine Darstellung in der Visualisierung.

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
