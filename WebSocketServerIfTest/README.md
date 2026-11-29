[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# WebSocket Interface Test <!-- omit in toc -->

Beispielmodul für Entwickler, die eigene Module an den [WebSocket Server](../WebSocketServer/README.md) anbinden.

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

- Zeigt alle Pakete der WebSocket-Schnittstelle im Debug der Instanz (verbunden, Nachrichten, Pong, getrennt).
- Sendet Frames mit frei wählbarem FrameTyp über den WebSocket Server.
- Der Quelltext (`module.php`) dient als Vorlage für eigene Module.

Für den Einsatz ohne eigene Programmierung ist das Modul nicht gedacht.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Eine Instanz [WebSocket Server](../WebSocketServer/README.md)

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` das Modul **WebSocket Interface Test** wählen und als übergeordnete Instanz einen WebSocket Server auswählen. Das Modul hat keine Einstellungen. Die empfangenen Pakete erscheinen im Debug der Instanz.

Aufbau der Pakete: siehe [Schnittstellen für Entwickler](../WebSocketServer/README.md#schnittstellen-für-entwickler) in der README des WebSocket Servers.

## 5. Statusvariablen

Das Modul legt keine Statusvariablen an.

## 6. Visualisierung

Das Modul hat keine Darstellung in der Visualisierung.

## 7. PHP-Befehlsreferenz

```php
bool WSTEST_SendFrame(integer $InstanzID, string $ClientIP, integer $ClientPort, integer $FrameTyp, string $Data, bool $Fin);
```

Sendet `$Data` über den WebSocket Server. `$ClientIP` leer = alle Clients, `$ClientPort` = `0` = alle Verbindungen der IP-Adresse. `$FrameTyp`: `0` = Fortsetzung, `1` = Text, `2` = binär, `8` = Verbindung trennen, `9` = Ping. `$Fin` = `false`, wenn weitere Fragmente mit FrameTyp `0` folgen.

```php
WSTEST_SendFrame(12345, '', 0, 1, 'Hallo', true);
```

```php
bool WSTEST_SendFrameToURI(integer $InstanzID, string $URI, integer $FrameTyp, string $Data, bool $Fin);
```

Sendet `$Data` an alle Clients, die sich unter `$URI` verbunden haben. `$URI` ist der Pfad ab der im WebSocket Server eingestellten URI, ohne Query-String: Ist dort `/ws` eingestellt, erreicht `/kueche` alle Clients auf `/ws/kueche`. `$FrameTyp` und `$Fin` wie bei `WSTEST_SendFrame`.

```php
WSTEST_SendFrameToURI(12345, '/kueche', 1, 'Hallo Küche', true);
```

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
