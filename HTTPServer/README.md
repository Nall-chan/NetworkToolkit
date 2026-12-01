[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# HTTP Server <!-- omit in toc -->

Eigener HTTP-Server auf einem frei wählbaren Port (über einen Server Socket, mit HTTPS), der Anfragen in den Datenfluss weitergibt.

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

Manche Geräte senden nur an einen festen Port oder Pfad (z.B. `http://<IP>:8080/` oder `/api/push`) und lassen sich nicht auf einen WebHook von Symcon (`:3777/hook/…`) umstellen. Der HTTP Server nimmt solche Anfragen auf einem eigenen Port an, unabhängig vom Webserver von Symcon.

- Eigener Port über einen Server Socket, HTTPS über dessen SSL/TLS-Einstellungen mit eigenem Zertifikat.
- HTTP/1.0 und 1.1: Body per `Content-Length` oder `Transfer-Encoding: chunked`, `Expect: 100-continue`. Jede Antwort schließt die Verbindung.
- Gibt die Anfragen wie der [WebHook Receiver](../WebHookReceiver/README.md) an die untergeordneten Instanzen weiter: einfache Kinder (z.B. JSON Decoder, Register Variable) erhalten Body bzw. Query als JSON, eigene Module die ganze Anfrage.
- Dieselbe Absicherung wie der WebHook Receiver: erlaubte Methoden, erlaubte Absender, Basic, Token im Pfad oder Bearer-Token, HMAC-Signatur.
- Mit dem [HTTP Request Splitter](../HTTPRequestSplitter/README.md) lassen sich Anfragen nach Pfad oder Query-Parameter auf verschiedene Instanzen verteilen.

Grenzen: Kopf höchstens 16 KB, Body höchstens 1 MB; größere Anfragen erhalten `431` bzw. `413`, ungültige `400`.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Ein freier TCP-Port.

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **HTTP Server** zu finden. Beim Anlegen schlägt die Konsole einen Server Socket auf Port 8080 vor. Port und SSL/TLS werden im Server Socket eingestellt.

![Konfiguration](imgs/config.png)

Die Eigenschaften sind dieselben wie beim [WebHook Receiver](../WebHookReceiver/README.md#4-einrichten-der-instanzen-in-symcon), ohne den Namen des Hooks: Daten für einfache Kinder (`Payload`), erlaubte Methoden, erlaubte Absender, Authentifizierung, HMAC-Signatur und Antwort. Der Pfad der Anfrage (z.B. `/wetter/garten`) wird an die Kinder weitergegeben; bei Token im Pfad steht das Token vor dem Pfad (`/<Token>/wetter`).

![Datenfluss des HTTP Servers](imgs/dataflow_overview.svg)

Der HTTP Server hängt an einem Server Socket und gibt jede Anfrage an alle untergeordneten Instanzen weiter, nach denselben Regeln wie der [WebHook Receiver](../WebHookReceiver/README.md#datenfluss). Die Schnittstelle für eigene Module steht dort unter [Eigene Schnittstelle für Entwickler](../WebHookReceiver/README.md#eigene-schnittstelle-für-entwickler).

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 104 | Inaktiv, der Server Socket ist nicht geöffnet |
| 202 | Ungültiger Eintrag bei den erlaubten Absendern |
| 203 | Benutzername für die Basic-Authentifizierung fehlt |

Die Zusammenfassung zeigt Protokoll und Port, z.B. `HTTP 8080`. Die Liste **Adressen** zeigt die Adressen des Servers.

> [!IMPORTANT]
> Über Symcon Connect ist der HTTP Server nicht erreichbar. Für einen Zugriff von außen ist eine Portfreigabe im Router nötig; dann unbedingt Authentifizierung und HTTPS verwenden.

## 5. Statusvariablen

Das Modul hat keine Statusvariablen. Die Daten verarbeiten die untergeordneten Instanzen.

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
