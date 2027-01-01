[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)

# Network Toolkit <!-- omit in toc -->

Module für Netzwerkdienste, die Symcon nicht oder nur eingeschränkt mitbringt: WebSocket-Server im Datenfluss, Aufteilung nach Clients, Bereitstellung von Dateien über WebHooks und Erkennung von Geräten an ihren DHCP-Anfragen.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
  - [WebSocket Server](#websocket-server)
  - [WebSocket Interface Test](#websocket-interface-test)
  - [Client Splitter](#client-splitter)
  - [WebHook Reverse Proxy](#webhook-reverse-proxy)
  - [DHCP Sniffer](#dhcp-sniffer)
  - [Wake On LAN](#wake-on-lan)
  - [DHCP Configurator](#dhcp-configurator)
  - [Syslog Server](#syslog-server)
  - [Syslog Device](#syslog-device)
  - [Syslog Configurator](#syslog-configurator)
  - [WebHook Receiver](#webhook-receiver)
  - [HTTP Server](#http-server)
  - [HTTP Request Splitter](#http-request-splitter)
  - [SNMP Trap Server](#snmp-trap-server)
  - [SNMP Trap Device](#snmp-trap-device)
  - [SNMP Trap Configurator](#snmp-trap-configurator)
  - [Network Presence](#network-presence)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)

## 1. Funktionsumfang

- WebSocket-Server (RFC 6455) über dem Server Socket von Symcon, mit Verschlüsselung (`wss://`), Authentifizierung, Subprotokollen und Anbindung beliebiger Instanzen im Datenfluss (z.B. JSON Decoder, Register Variable, MQTT Server).
- Aufteilung der Daten eines Server Socket oder WebSocket Server nach der IP-Adresse der Clients.
- Bereitstellung von Dateien aus dem Datenverzeichnis von Symcon und von Inhalten anderer Server über WebHooks, als Ersatz für den alten `user`-Ordner, mit optionaler Authentifizierung.
- Erkennung von Geräten an ihren DHCP- bzw. BOOTP-Anfragen, z.B. für die Anwesenheit von Smartphones.
- Wecken von Geräten per Wake-on-LAN, mit Anzeige der Erreichbarkeit.
- Empfang von Syslog-Meldungen (UDP und TCP) von Routern, NAS und anderen Geräten, mit Statusvariablen, Meldungsprotokoll und Aktionen.
- Empfang von HTTP-Anfragen (Webhooks) über einen WebHook von Symcon oder einen eigenen HTTP-Server auf freiem Port, Verteilung nach Pfad und Query-Parameter und Weitergabe in den Datenfluss, z.B. an einen JSON Decoder.
- Empfang von SNMP-Traps (v1, v2c und v3 mit Authentifizierung und Verschlüsselung), mit Statusvariablen, Meldungsprotokoll und Aktionen.
- Anwesenheitserkennung aus mehreren Quellen (DHCP, Ping, Syslog, SNMP, beliebige Variablen).

## 2. Voraussetzungen

- Symcon ab Version 9.0

## 3. Software-Installation

Über den Module Store die Library **Network Toolkit** installieren. Version 5.0 erscheint dort zunächst als Beta-Version.

Alternativ in der Konsole unter `Kern Instanzen` → `Modules` die Adresse `https://github.com/Nall-chan/NetworkToolkit` hinzufügen.

## 4. Enthaltene Module

### [WebSocket Server](WebSocketServer/README.md)

Stellt einen WebSocket-Server im Datenfluss bereit. Die Verbindung nimmt ein Server Socket von Symcon an, der auch die Verschlüsselung übernimmt. Untergeordnete Instanzen erhalten die Nachrichten wie von einem Server Socket, über die einfache Schnittstelle oder über eine eigene Schnittstelle mit allen Möglichkeiten des Protokolls.

### [WebSocket Interface Test](WebSocketServerIfTest/README.md)

Beispielmodul für Entwickler, die eigene Module an den WebSocket Server anbinden.

### [Client Splitter](ClientSplitter/README.md)

Leitet nur die Daten eines Clients (IP-Adresse) eines Server Socket oder WebSocket Server an die untergeordneten Instanzen weiter und sendet deren Antworten nur an diesen Client.

### [WebHook Reverse Proxy](HookReverseProxy/README.md)

Liefert Dateien aus den Ordnern `user` und `HookProxy` im Datenverzeichnis von Symcon und Inhalte anderer Server über WebHooks aus. Je Hook ohne Authentifizierung, mit Benutzername und Passwort oder mit einem geheimen Pfadteil (Token).

### [DHCP Sniffer](DHCPSniffer/README.md)

Setzt eine Statusvariable, sobald ein Gerät mit der eingetragenen MAC-Adresse per DHCP oder BOOTP nach einer IP-Adresse fragt.

### [Wake On LAN](WakeOnLan/README.md)

Weckt ein Gerät per Magic Packet, zeigt per Ping, ob es erreichbar ist, und erkennt, wann es eine IP-Adresse anfragt.

### [DHCP Configurator](DHCPConfigurator/README.md)

Listet alle Geräte, die per DHCP oder BOOTP eine IP-Adresse angefragt haben, und legt dafür Wake-On-LAN-, DHCP-Sniffer- und verknüpfte Network-Presence-Instanzen an.

### [Syslog Server](SyslogServer/README.md)

Empfängt Syslog-Meldungen (RFC 3164 und RFC 5424) per UDP oder TCP und verteilt sie an Syslog Devices.

### [Syslog Device](SyslogDevice/README.md)

Wertet die Meldungen eines Absenders aus: Statusvariablen, Meldungsprotokoll von Symcon und eine Liste von Aktionen, denen die Meldung mitgegeben wird.

### [Syslog Configurator](SyslogConfigurator/README.md)

Zeigt die Absender eines Syslog Server und legt dafür Syslog Devices an.

### [WebHook Receiver](WebHookReceiver/README.md)

Nimmt Anfragen an einem WebHook an und gibt sie an untergeordnete Instanzen weiter (z.B. JSON Decoder, Register Variable). Mit Methoden- und IP-Filter, Basic-, Token- oder Bearer-Authentifizierung, HMAC-Signaturprüfung und einstellbarer Antwort.

### [HTTP Server](HTTPServer/README.md)

Eigener HTTP-Server auf einem frei wählbaren Port über einen Server Socket (auch HTTPS), mit denselben Schnittstellen, derselben Absicherung und Antwort wie der WebHook Receiver.

### [HTTP Request Splitter](HTTPRequestSplitter/README.md)

Gibt nur Anfragen mit passendem Pfad und/oder Query-Parameter an seine untergeordneten Instanzen weiter, unter dem HTTP Server oder dem WebHook Receiver.

### [SNMP Trap Server](SNMPTrapServer/README.md)

Empfängt SNMP-Traps und -Informs (v1, v2c, v3 mit MD5/SHA-1/SHA-2 und DES/AES) über einen UDP Socket und verteilt sie an SNMP Trap Devices.

### [SNMP Trap Device](SNMPTrapDevice/README.md)

Wertet die Traps eines Absenders aus, optional gefiltert nach Trap-OID: Statusvariablen, Meldungsprotokoll und eine Liste von Aktionen, denen der Trap mitgegeben wird.

### [SNMP Trap Configurator](SNMPTrapConfigurator/README.md)

Zeigt die Absender eines SNMP Trap Server und legt dafür SNMP Trap Devices an.

### [Network Presence](NetworkPresence/README.md)

Anwesenheit eines Geräts bzw. einer Person aus mehreren Quellen: beobachtete Variablen anderer Instanzen (z.B. DHCP Sniffer, Wake On LAN, Syslog, SNMP) und ein eingebauter Ping. Kommen sofort, Gehen nach Zeit ohne Lebenszeichen oder nach einer Abmeldung mit Karenzzeit.

## 5. Anhang

### 1. GUID der Module

| Modul | Typ | Präfix | GUID |
| --- | --- | --- | --- |
| WebSocket Server | Splitter | WSS | `{7869923C-6E1D-4E66-A0BD-627FAD1679C2}` |
| WebSocket Interface Test | Splitter | WSTEST | `{FC11DB7C-4999-4EA7-B57A-82A878ADD273}` |
| Client Splitter | Splitter | WSC | `{7A107D38-75ED-47CB-83F9-F41228CAEEFA}` |
| WebHook Reverse Proxy | Kern | HOOKPROXY | `{26E5D8BC-8117-4DFB-9E85-66BB30F1CF95}` |
| DHCP Sniffer | Gerät | DHCP | `{E93BCE5E-BA95-424E-8C3A-BF6AEE6CB976}` |
| Wake On LAN | Gerät | WOL | `{69028A70-E4E3-44C3-8285-E66D4DCBCD46}` |
| DHCP Configurator | Konfigurator | DHCPCONF | `{AD2213EC-C851-4588-A89B-55016B23E167}` |
| Syslog Server | Splitter | SYSLOGSRV | `{3B9D11E1-5D9E-422E-8B87-A6D17A748977}` |
| Syslog Device | Gerät | SYSLOGDEV | `{78A26FF2-629E-41DB-8276-838CD8E81A04}` |
| Syslog Configurator | Konfigurator | SYSLOGCONF | `{8EA77FEF-0CAB-42F8-9EF6-3001111D103C}` |
| WebHook Receiver | I/O | WHR | `{0563CA7F-C90A-41DC-9F18-9F1D5DA1D00C}` |
| HTTP Server | Splitter | HTTPSRV | `{E8121497-E0CE-4932-9B9E-F9712854199F}` |
| HTTP Request Splitter | Splitter | HTTPREQ | `{3D651BD4-1C81-4828-90C1-0CBB47B8B2BE}` |
| SNMP Trap Server | Splitter | SNMPTRAPSRV | `{1DCECA75-1DEE-4A83-A904-C6D932B09969}` |
| SNMP Trap Device | Gerät | SNMPTRAPDEV | `{D9DEDACB-F23A-4221-85AB-4C2537FDE026}` |
| SNMP Trap Configurator | Konfigurator | SNMPTRAPCONF | `{51435FFD-7090-44AD-B805-E249D194C265}` |
| Network Presence | Gerät | NPRESENCE | `{04BC5422-374A-4569-9443-4298E922E802}` |

### 2. Changelog

**Version 5.12:**

- DHCP Sniffer: Die Statusvariable zeigt „Ja“/„Nein“ bzw. „An“/„Aus“ an.
- WebHook Reverse Proxy: Audio- und Videodateien über 1 MB lassen sich abspielen. Andere Inhalte über 1 MB beantwortet das Modul mit einer Fehlerseite und einer Warnung im Meldungsprotokoll, bisher kam statt der Datei nur ein kurzer Fehlertext an. Die Grenze lässt sich erhöhen, siehe [Große Dateien](HookReverseProxy/README.md#große-dateien).
- Interne Verbesserungen.

**Version 5.11:**

**Fehlerbehebungen**

- Network Presence: Meldet eine Quelle die Abwesenheit wiederholt (z.B. eine Variable, die bei jeder Abfrage neu geschrieben wird), startete die Karenzzeit jedes Mal von vorn. „Abwesend“ wurde dadurch verspätet oder nie erreicht. Die Karenzzeit läuft jetzt ab der ersten Abmeldung.

**Version 5.1:**

> [!IMPORTANT]
> **Vor dem Update beachten:**
>
> - Voraussetzung ist jetzt Symcon ab Version 9.0.
> - Das Repository heißt jetzt `https://github.com/Nall-chan/NetworkToolkit`. Wer die Library über `Kern Instanzen` → `Modules` mit der alten Adresse eingebunden hat, sollte die Adresse anpassen.

**Neue Module**

- [Wake On LAN](WakeOnLan/README.md): Gerät per Magic Packet wecken, Erreichbarkeit per Ping, Erkennung der DHCP-Anfragen.
- [DHCP Configurator](DHCPConfigurator/README.md): Geräte aus ihren DHCP-Anfragen erkennen und Wake-On-LAN-, DHCP-Sniffer- und verknüpfte Network-Presence-Instanzen anlegen.
- [Syslog Server](SyslogServer/README.md): Syslog-Meldungen per UDP oder TCP empfangen (RFC 3164, RFC 5424, RFC 6587).
- [Syslog Device](SyslogDevice/README.md): Meldungen eines Absenders als Statusvariablen, im Meldungsprotokoll und als Auslöser für Aktionen.
- [Syslog Configurator](SyslogConfigurator/README.md): Absender anzeigen und Syslog Devices anlegen.
- [WebHook Receiver](WebHookReceiver/README.md): HTTP-Anfragen über einen WebHook annehmen und in den Datenfluss weitergeben.
- [HTTP Server](HTTPServer/README.md): eigener HTTP-Server auf freiem Port (auch HTTPS) mit Weitergabe in den Datenfluss.
- [HTTP Request Splitter](HTTPRequestSplitter/README.md): HTTP-Anfragen nach Pfad und Query-Parameter verteilen.
- [SNMP Trap Server](SNMPTrapServer/README.md): SNMP-Traps v1, v2c und v3 empfangen, Informs (v1/v2c) beantworten.
- [SNMP Trap Device](SNMPTrapDevice/README.md): Traps eines Absenders als Statusvariablen, im Meldungsprotokoll und als Auslöser für Aktionen.
- [SNMP Trap Configurator](SNMPTrapConfigurator/README.md): Absender anzeigen und SNMP Trap Devices anlegen.
- [Network Presence](NetworkPresence/README.md): Anwesenheit aus mehreren Quellen (DHCP, Ping, Syslog, SNMP, beliebige Variablen).

**Neue Funktionen und Aktionen**

- Wake On LAN: `WOL_Wake`.

**Geändertes Verhalten**

- Der WebSocket Server heißt in der Modulliste jetzt korrekt **WebSocket Server**.
- DHCP Sniffer: Neben DHCPREQUEST werden auch DHCPDISCOVER und DHCPINFORM gewertet.
- DHCP Sniffer: Alle Pakete einer Anmeldung zählen nur einmal. Im Modus „Umschalten“ wechselte die Variable bisher bei Wiederholungen mehrfach.
- DHCP Sniffer: Ohne eingetragene MAC-Adresse zeigt die Instanz Status 104 (inaktiv) statt 102. Die Zusammenfassung zeigt die MAC-Adresse.
- DHCP Sniffer: Neu angelegte Statusvariablen erhalten übersetzte Namen (`Anfrage empfangen`, `Anfrage-Impuls`, `Anfrage-Wechsel`). Bestehende Variablen behalten ihren Namen.
- DHCP Sniffer: Das Formular weist darauf hin, dass ein Wechsel der Statusvariable die bisherige Variable löscht.
- DHCP Sniffer: Weitere Instanzen nutzen den vorhandenen UDP Socket auf Port 67, bisher bot die Konsole dafür nur einen neuen Socket an.

**Fehlerbehebungen**

- DHCP Sniffer: Geräte, die den DHCP-Nachrichtentyp nicht als erste Option senden, wurden nicht erkannt.
- DHCP Sniffer: Die MAC-Adresse wird nur noch im Feld der Client-Adresse gesucht, nicht irgendwo im Paket.

**Version 5.0:**

> [!IMPORTANT]
> **Vor dem Update beachten:**
>
> - Voraussetzung ist jetzt Symcon ab Version 8.2.
> - Die Library heißt jetzt **Network Toolkit**.
> - Der WebSocket Client entfällt. Symcon bringt einen eigenen WebSocket Client mit, bestehende Instanzen darauf umstellen.
> - Der WebSocket Server verschlüsselt nicht mehr selbst. Für `wss://` im übergeordneten Server Socket SSL/TLS mit Zertifikat aktivieren.
> - `WSS_KeepAlive` entfällt, der Ping läuft über die Einstellung „Ping-Intervall“.
> - Der WebSocket Server nimmt jetzt auch Unterpfade der eingestellten URI an (z.B. `/ws/kueche` bei `/ws`), bisher wurden sie mit `404` abgelehnt.
> - WebHook Reverse Proxy: Die Konfiguration wird übernommen. Einträge mit einzelnen lokalen Dateien werden nicht mehr unterstützt, sie werden deaktiviert (Warnung im Meldungsprotokoll) und müssen auf einen Ordner umgestellt werden. Lokale Dateien werden nur noch aus den Ordnern `user` und `HookProxy` im Datenverzeichnis von Symcon ausgeliefert.

**Neue Funktionen und Aktionen**

- WebSocket Server: `WSS_SendText`, `WSS_SendBinary`, `WSS_SendPing`, `WSS_DisconnectClient`, `WSS_GetClients`.
- WebSocket Interface Test: `WSTEST_SendFrameToURI`.

**Geändertes Verhalten**

- WebSocket Server: Liste erlaubter Origins, Subprotokolle (z.B. MQTT über WebSocket), Liste der Verbindungen im Formular, einfache Schnittstelle für Instanzen wie JSON Decoder und Register Variable.
- WebSocket Server: Mehrere untergeordnete Instanzen können unterschiedliche URIs bedienen. Die WebSocket-Schnittstelle liefert die angeforderte URI mit und kann beim Senden an alle Clients auf eine URI beschränkt werden.
- WebSocket Server: Abgelehnte Verbindungsaufbauten (mit Grund), Protokollfehler, fehlender Verbindungsaufbau und fehlende Antwort auf den Ping stehen als Fehler im Meldungsprotokoll. Neue und getrennte Verbindungen meldet weiterhin der Server Socket (Einstellung „Verbindungsereignisse protokollieren“).
- Client Splitter: Status (aktiv, inaktiv, keine gültige IP-Adresse) und IP-Adresse als Zusammenfassung. Antworten gehen an alle offenen Verbindungen des Clients statt nur an die zuletzt aktive. Ohne Verbindung meldet das Senden den Fehler „Client nicht verbunden“. IPv6-Adressen dürfen in eckigen Klammern und in Langform eingetragen werden.
- WebHook Reverse Proxy: Ordner statt einzelner Dateien (mit Unterordnern, `index.html`, Spulen in Audio und Video, Browser-Cache), je Hook Authentifizierung ohne, mit Benutzername und Passwort oder mit Token im Pfad, optional Anfragen aus der Visualisierung ohne Authentifizierung. Liste der Adressen mit Popup für Token und Links. Abgewiesene Zugriffe stehen als Warnung im Meldungsprotokoll.

**Fehlerbehebungen**

- WebSocket Server: Nachrichten in mehreren Teilen (Fragmente), Verbindungsaufbau mit Firefox, Senden an alle Clients, Status und Ping funktionierten nicht zuverlässig.
- Client Splitter: Der IP-Filter passte auch auf ähnliche Adressen (z.B. `192.168.1.5` auf `192.168.105`). Die Meldungen „verbunden“ und „getrennt“ kamen als leere Nachrichten bei den untergeordneten Instanzen an.
- WebHook Reverse Proxy: Die Hooks waren unter falscher Adresse registriert (`/hook//hook/…`) und nach einem Neustart von Symcon nicht mehr erreichbar.
- DHCP Sniffer: Jedes empfangene Paket wurde ins Meldungsprotokoll geschrieben.

**Version 2.4:**

- Fix: WebSocketClient hat TLS-Pakete falsch zerlegt.

**Version 2.3:**

- Fix: DHCP-Sniffer hat während des Symcon Systemstart auf falsche DHCP Requests reagiert.

**Version 2.21:**

- Fix: Sec-WebSocket-Key hatte die falsche Länge.

**Version 2.20:**

- Neu: WebHook Reverse Proxy

**Version 2.01:**

- Doku ergänzt

**Version 2.0:**

- WebSocket-Module in Network überführt

**Version 1.0:**

- Erstes offizielles Release

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 6. Lizenz

[Custom NC-SA](LICENSE)
