[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# Client Splitter <!-- omit in toc -->

Trennt die Daten eines einzelnen Clients (IP-Adresse) aus einem Server Socket oder WebSocket Server heraus.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
  - [Konfigurationsseite](#konfigurationsseite)
  - [Untergeordnete Instanzen](#untergeordnete-instanzen)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Splitter unter einem [Server Socket](https://www.symcon.de/de/service/dokumentation/modulreferenz/io/serversocket/) oder einem [WebSocket Server](../WebSocketServer/README.md) dieser Library.
- Leitet nur die Daten der eingestellten IP-Adresse an die untergeordneten Instanzen weiter.
- Antworten der untergeordneten Instanzen gehen nur an diesen Client, an alle seine offenen Verbindungen.
- Stellt die einfache Schnittstelle bereit, wie sie z.B. die Register Variable oder der JSON Decoder nutzen.

Damit lassen sich die Daten mehrerer Clients, die sich mit demselben Server verbinden, getrennt verarbeiten.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Ein Server Socket oder ein WebSocket Server

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` das Modul **Client Splitter** wählen und als übergeordnete Instanz den Server Socket oder WebSocket Server auswählen. Für jeden Client, dessen Daten getrennt verarbeitet werden sollen, wird eine eigene Instanz angelegt.

### Konfigurationsseite

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| IP-Adresse des Clients | ClientIP | string | | IPv4- oder IPv6-Adresse des Clients, z.B. `192.168.1.20` oder `fd00::20`. Es zählt nur genau diese Adresse. IPv6-Adressen dürfen in eckigen Klammern und in Langform eingetragen werden (`[fd00:0:0:0:0:0:0:20]`), der Splitter bringt sie in die Kurzform, in der Symcon sie meldet. |

Beispiel per PHP:

```php
IPS_SetProperty(12345, 'ClientIP', '192.168.1.20');
IPS_ApplyChanges(12345);
```

Statuscodes:

| Code | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 104 | Inaktiv, die übergeordnete Instanz ist nicht aktiv |
| 201 | Keine gültige IP-Adresse eingetragen |

Die Zusammenfassung der Instanz zeigt die eingestellte IP-Adresse.

### Untergeordnete Instanzen

Unter dem Client Splitter arbeiten alle Instanzen, die die einfache Schnittstelle nutzen, z.B. die Register Variable oder der [JSON Decoder](https://www.symcon.de/de/service/dokumentation/modulreferenz/logiken/json-decoder/). Sie erhalten nur die Nachrichten des eingestellten Clients. Die Meldungen `verbunden` und `getrennt` leitet der Splitter nicht weiter.

Senden die untergeordneten Instanzen Daten (z.B. per `RegVar_SendText`), gehen diese an alle offenen Verbindungen des Clients. Ist der Client nicht verbunden, meldet der Befehl den Fehler `Client nicht verbunden`.

> [!TIP]
> Hängen am WebSocket Server sowohl eine Register Variable als auch ein JSON Decoder, erhält die Register Variable jede Nachricht doppelt. Den JSON Decoder hinter einen Client Splitter setzen, dann erhält jede Instanz jede Nachricht genau einmal.

## 5. Statusvariablen

Das Modul legt keine Statusvariablen an.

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
