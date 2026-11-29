[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-server-client-splitter-hook-reverse-proxy-dhcp-sniffer/)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# WebSocket Server <!-- omit in toc -->

Stellt einen WebSocket-Server (RFC 6455) im Datenfluss von Symcon bereit.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
  - [Konfigurationsseite](#konfigurationsseite)
  - [Verschlüsselung (wss://)](#verschlüsselung-wss)
  - [Untergeordnete Instanzen](#untergeordnete-instanzen)
  - [Schnittstellen für Entwickler](#schnittstellen-für-entwickler)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- WebSocket-Server als Splitter über einem [Server Socket](https://www.symcon.de/de/service/dokumentation/modulreferenz/io/serversocket/).
- Unverschlüsselt (`ws://`) oder verschlüsselt (`wss://`), die Verschlüsselung übernimmt der Server Socket.
- Mehrere Clients gleichzeitig, auch mehrere Verbindungen von derselben IP-Adresse.
- Text- und Binärnachrichten, auch in mehreren Teilen (Fragmente) gesendete Nachrichten.
- Optionaler Ping, um tote Verbindungen zu erkennen und zu trennen.
- Optionale HTTP-Basic-Authentifizierung, Liste erlaubter Origins und Subprotokolle.
- Untergeordnete Instanzen können wie an einem Server Socket angebunden werden. Zusätzlich gibt es eine eigene Schnittstelle mit allen Möglichkeiten des Protokolls.
- Senden an einzelne oder alle Clients per PHP-Befehl.

Der Server ist kein HTTP-Server. Er beantwortet nur den Verbindungsaufbau (Upgrade) zu WebSocket.

## 2. Voraussetzungen

- Symcon ab Version 9.0

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **Websocket Server** zu finden. Symcon legt dazu automatisch einen Server Socket als übergeordnete Instanz an.

> [!IMPORTANT]
> Im Server Socket den Port eintragen und die Instanz aktivieren. Ohne aktiven Server Socket bleibt der WebSocket Server im Status `inaktiv`.

### Konfigurationsseite

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| URI | URI | string | `/` | Pfad, unter dem Verbindungen angenommen werden, z.B. `/ws`. Unterpfade werden ebenfalls angenommen (`/ws/kueche`, nicht aber `/wsx`), ein abschließender `/` und ein Query-String (`?token=1`) werden beim Vergleich ignoriert. Andere Pfade werden mit `404` abgelehnt. Den Teil ab der eingestellten URI erhalten untergeordnete Instanzen mit der WebSocket-Schnittstelle im Feld `URI`, siehe [Schnittstellen für Entwickler](#schnittstellen-für-entwickler). |
| Ping-Intervall (0 = aus, min. 5) | Interval | integer | `0` | Sekunden ohne empfangene Daten, nach denen der Server einen Ping sendet. Antwortet der Client nicht innerhalb von 5 Sekunden, wird die Verbindung getrennt. `0` schaltet den Ping ab, Werte von `1` bis `4` sind ungültig (Status 204). |
| HTTP-Basic-Authentifizierung verwenden | BasisAuth | boolean | `false` | `true` verlangt Benutzername und Passwort beim Verbindungsaufbau, sonst Antwort `401`. |
| Benutzername | Username | string | | Benutzername der Basic-Authentifizierung. |
| Passwort | Password | string | | Passwort der Basic-Authentifizierung. |
| Erlaubte Origins | Origins | string | | Kommagetrennte Liste, z.B. `https://meine.seite.de, http://192.168.1.10`. Leer = alle. Browser senden den Origin der Seite mit, andere Clients oft keinen; diese werden bei gefüllter Liste abgelehnt (`403`). |
| Subprotokolle | Protocols | string | | Kommagetrennte Liste der angebotenen Subprotokolle, z.B. `json, chat`. Leer = keine. Ist die Liste gefüllt und fordert der Client nur andere Subprotokolle an, wird die Verbindung abgelehnt (`400`). Clients ohne Subprotokoll werden angenommen. |

> [!IMPORTANT]
> Die Basic-Authentifizierung nur zusammen mit Verschlüsselung (`wss://`) verwenden. Ohne Verschlüsselung werden Benutzername und Passwort lesbar übertragen.

Beispiel per PHP:

```php
IPS_SetProperty(12345, 'URI', '/ws');
IPS_SetProperty(12345, 'Interval', 30);
IPS_ApplyChanges(12345);
```

Beim Übernehmen der Einstellungen trennt der Server alle bestehenden Verbindungen (Close mit Code 1001), damit neue Einstellungen für alle Clients gelten.

Im Aktionsbereich zeigt die Liste **Verbindungen** alle Clients mit IP-Adresse, Port, Zustand, Zeitpunkt des Verbindungsaufbaus, letzter Aktivität, URI (ab der eingestellten URI) und Subprotokoll. `Aktualisieren` liest die Liste neu.

| Status | Bedeutung |
| --- | --- |
| 102 | Server Socket aktiv, Verbindungen werden angenommen. |
| 104 | Server Socket inaktiv oder nicht vorhanden. |
| 204 | Ping-Intervall zu klein (min. 5 Sekunden). |

Verbindungs- und Protokollfehler schreibt der WebSocket Server als Fehler mit IP-Adresse, Port und Grund ins Meldungsprotokoll, z.B. `[192.168.1.20:50123] Verbindung abgelehnt (404 Not Found): Falsche URI (/falsch)`. Gemeldet werden abgelehnte Verbindungsaufbauten (falsche URI, fehlende oder falsche Zugangsdaten, nicht erlaubter Origin, kein passendes Subprotokoll, ungültige Anfrage), Protokollfehler des Clients sowie Verbindungen ohne Verbindungsaufbau innerhalb von 10 Sekunden oder ohne Antwort auf den Ping. Neue und getrennte Verbindungen meldet der Server Socket selbst, wenn dort `Verbindungsereignisse protokollieren` aktiviert ist.

### Verschlüsselung (wss://)

Die Verschlüsselung erfolgt im Server Socket: dort SSL/TLS aktivieren (Eigenschaft `UseSSL`) und Zertifikat sowie privaten Schlüssel hinterlegen. Der WebSocket Server erhält die Daten bereits entschlüsselt, an seiner Konfiguration ändert sich nichts.

> [!NOTE]
> Clients prüfen das Zertifikat. Ein selbst signiertes Zertifikat lehnen Browser und die meisten Bibliotheken ab, solange es nicht als vertrauenswürdig hinterlegt oder die Prüfung im Client abgeschaltet ist.

### Untergeordnete Instanzen

Der WebSocket Server reicht empfangene Nachrichten an alle untergeordneten Instanzen weiter. Pings, Pongs und Close beantwortet er selbst.

![Datenfluss des WebSocket Servers](imgs/dataflow_overview.svg)

- **Instanzen, die einen Server Socket erwarten** (z.B. der [Client Splitter](../ClientSplitter/README.md) dieser Library, der MQTT Server oder die Register Variable), erhalten jede Nachricht wie Daten eines Server Socket, mit IP-Adresse und Port des Clients sowie die Meldungen `verbunden` und `getrennt`. Ihre Antworten gehen an den jeweiligen Client und werden im selben Typ (Text oder binär) gesendet wie die letzte Nachricht dieses Clients.
- **Instanzen mit der einfachen Schnittstelle** (z.B. JSON Decoder) erhalten nur den Inhalt der Nachrichten, ohne Absender. Was sie senden, geht an alle verbundenen Clients.

Der WebSocket Server prüft, welche Schnittstellen seine untergeordneten Instanzen kennen, und sendet nur über die benötigten. Kennt eine Instanz mehrere (z.B. Register Variable), erhält sie die Nachrichten über die Server-Socket-Schnittstelle, also mit Absender.

> [!NOTE]
> Hängen eine Instanz, die nur die einfache Schnittstelle kennt (z.B. JSON Decoder), und eine Register Variable gemeinsam direkt am WebSocket Server, erhält die Register Variable jede Nachricht doppelt (mit und ohne Absender). Abhilfe: Den JSON Decoder hinter einen [Client Splitter](../ClientSplitter/README.md) setzen.

#### Register Variable

Die [Register Variable](https://www.symcon.de/en/service/documentation/module-reference/registervariable/) kann direkt unter dem WebSocket Server angelegt werden. Ihr Zielskript erhält jede Nachricht mit IP-Adresse und Port des Clients sowie die Meldungen `verbunden` und `getrennt`, genau wie an einem Server Socket.

#### JSON Decoder

Der [JSON Decoder](https://www.symcon.de/de/service/dokumentation/modulreferenz/logiken/json-decoder/) von Symcon kann direkt unter dem WebSocket Server angelegt werden (`Gateway ändern`). Jede vom Client gesendete JSON-Nachricht wird zerlegt, der JSON Decoder legt die Variablen selbst unter sich an, auch für verschachtelte Objekte und Arrays.

Aus der Nachricht `{"temperatur":21.5,"fenster":{"offen":true,"name":"Küche"},"werte":[1,2,3]}` entstehen z.B. die Variable `temperatur` sowie die Instanzen `fenster` (mit `offen` und `name`) und `werte` (mit `Index (1)` bis `Index (3)`).

> [!NOTE]
> Der JSON Decoder erhält die Nachrichten **aller** verbundenen Clients. Nachrichten, die kein JSON sind (z.B. MQTT-Daten eines anderen Clients), ignoriert er. Sollen nur die Nachrichten eines bestimmten Clients ausgewertet werden, den [Client Splitter](../ClientSplitter/README.md) mit dessen IP-Adresse dazwischen setzen.

#### MQTT über WebSocket

Der [MQTT Server](https://www.symcon.de/en/service/documentation/module-reference/mqtt/) von Symcon kann unter dem WebSocket Server angelegt werden. MQTT-Clients verbinden sich dann per `ws://` bzw. `wss://` statt direkt per TCP, z.B. Webseiten mit MQTT.js oder ein Symcon MQTT Client über einen WebSocket-Client.

![MQTT über WebSocket](imgs/dataflow_mqtt.svg)

1. Im WebSocket Server unter **Subprotokolle** `mqtt` eintragen.
2. Den MQTT Server mit dem WebSocket Server als übergeordneter Instanz anlegen.
3. Auf der Gegenseite (z.B. ein anderes Symcon-System): MQTT Client → WebSocket-Client mit der URL `wss://<Host>:<Port>/`, **Typ `Binär`** und dem Header `Sec-WebSocket-Protocol` = `mqtt`.

> [!IMPORTANT]
> Im WebSocket-Client von Symcon den Typ `Binär` wählen. MQTT überträgt Binärdaten; mit Typ `Text` verwirft der WebSocket-Client Pakete, die kein gültiges UTF-8 sind (z.B. SUBSCRIBE), und die Verbindung funktioniert nur teilweise.

### Schnittstellen für Entwickler

Eigene Module können die WebSocket-Schnittstelle nutzen, die alle Möglichkeiten des Protokolls bietet. Der Inhalt in `Buffer` ist wie bei allen Modulen auf Basis von `IPSModuleStrict` HEX-kodiert (`bin2hex`/`hex2bin`).

![WebSocket-Schnittstelle](imgs/dataflow_websocket.svg)

**Empfang** (WebSocket Server an untergeordnete Instanz, `ReceiveData`):

| Parameter | Typ | Beschreibung |
| --- | --- | --- |
| DataID | string | `{8F1F6C32-B1AD-4B7F-8DFB-1244A96FCACF}` |
| ClientIP | string | IP-Adresse des Clients |
| ClientPort | integer | Port des Clients |
| Type | integer | `0` = Daten, `1` = verbunden, `2` = getrennt |
| FrameTyp | integer | `0` = verbunden, `1` = Text, `2` = binär, `8` = getrennt, `10` = Pong |
| Buffer | string | Inhalt der Nachricht bzw. des Pong, sonst leer |
| URI | string | Vom Client angeforderte URI ab der eingestellten URI, samt Query-String. Eingestellt `/ws`: Client auf `/ws` → `/`, auf `/ws/kueche?token=1` → `/kueche?token=1` |

Nachrichten aus mehreren Fragmenten werden erst vollständig weitergegeben.

Mehrere untergeordnete Instanzen können so unterschiedliche URIs bedienen: Jede filtert per `SetReceiveDataFilter` auf ihren Pfad, z.B. `.*"URI":"/kueche["?].*`. Schrägstriche in `URI` sind nicht maskiert (`/`, nicht `\/`).

**Senden** (untergeordnete Instanz an WebSocket Server, `SendDataToParent`):

| Parameter | Typ | Beschreibung |
| --- | --- | --- |
| DataID | string | `{714B71FB-3D11-41D1-AFAC-E06F1E983E09}` |
| ClientIP | string | IP-Adresse des Clients, leer = alle Clients |
| ClientPort | integer | Port des Clients, `0` = alle Verbindungen der IP-Adresse |
| FrameTyp | integer | `0` = Fortsetzung (Fragment), `1` = Text, `2` = binär, `8` = Verbindung trennen, `9` = Ping (max. 125 Byte) |
| Fin | boolean | `true` = letztes Fragment der Nachricht, `false` = weitere Fragmente folgen (dann mit FrameTyp `0`) |
| Buffer | string | Inhalt, bei FrameTyp `8` leer |
| URI | string | Optional: nur an Clients unter diesem Pfad senden bzw. diese trennen, z.B. `/kueche` (ohne Query-String, ab der eingestellten URI). Fehlt das Feld oder ist es leer, gilt die Auswahl über `ClientIP` und `ClientPort` allein. |

Ist der Client nicht verbunden, meldet `SendDataToParent` einen Fehler.

Kompatibel zum Server Socket (Datenpakete „Erweitert (Socket)“):

![Server-Socket-Schnittstelle](imgs/dataflow_socket.svg)

| Richtung | DataID | Felder |
| --- | --- | --- |
| Empfang | `{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}` | `ClientIP`, `ClientPort`, `Type` (`0` = Daten, `1` = verbunden, `2` = getrennt), `Buffer` |
| Senden | `{C8792760-65CF-4C53-B5C7-A30FCC84FEFE}` | `ClientIP`, `ClientPort` (`0` = alle Verbindungen der IP-Adresse), `Type` (`0` = Daten, `2` = Verbindung trennen), `Buffer` |

Einfache Schnittstelle:

![Einfache Schnittstelle](imgs/dataflow_simple.svg)

| Richtung | DataID | Felder |
| --- | --- | --- |
| Empfang | `{018EF6B5-AB94-40C6-AA53-46943E824ACF}` | `Buffer` |
| Senden | `{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}` | `Buffer`, geht an alle verbundenen Clients |

Ein Beispielmodul für die WebSocket-Schnittstelle ist der [WebSocket Interface Test](../WebSocketServerIfTest/README.md).

## 5. Statusvariablen

Das Modul legt keine Statusvariablen an.

## 6. Visualisierung

Das Modul hat keine Darstellung in der Visualisierung.

## 7. PHP-Befehlsreferenz

`ClientIP` und `ClientPort` stehen in der Liste **Verbindungen** der Instanz oder im Ergebnis von `WSS_GetClients`. Alle Funktionen melden Fehler (z.B. Client nicht verbunden) als Fehlermeldung an den Aufrufer und liefern dann `false`.

```php
bool WSS_SendText(integer $InstanzID, string $ClientIP, integer $ClientPort, string $Text);
```

Sendet `$Text` als Textnachricht. `$Text` muss gültiges UTF-8 sein. `$ClientIP` leer sendet an alle verbundenen Clients, `$ClientPort` = `0` an alle Verbindungen der IP-Adresse. Liefert `true`, wenn die Nachricht an alle Ziele übergeben wurde. Ohne verbundene Clients liefert der Versand an alle ebenfalls `true`.

```php
WSS_SendText(12345, '127.0.0.1', 0, 'Antwort von Symcon');
```

```php
bool WSS_SendBinary(integer $InstanzID, string $ClientIP, integer $ClientPort, string $Data);
```

Wie `WSS_SendText`, sendet `$Data` aber als Binärnachricht.

```php
WSS_SendBinary(12345, '', 0, 'binary broadcast');
```

```php
bool WSS_SendPing(integer $InstanzID, string $ClientIP, integer $ClientPort, string $Text);
```

Sendet einen Ping mit `$Text` (max. 125 Byte) an genau eine Verbindung und wartet bis zu 2,5 Sekunden auf das Pong. Liefert `true`, wenn der Client mit demselben Inhalt antwortet.

```php
var_dump(WSS_SendPing(12345, '127.0.0.1', 19850, 'ping-test'));
```

```php
bool WSS_DisconnectClient(integer $InstanzID, string $ClientIP, integer $ClientPort);
```

Trennt die Verbindung mit Close (Code 1000). `$ClientPort` = `0` trennt alle Verbindungen der IP-Adresse. Antwortet der Client nicht innerhalb von 2 Sekunden, wird die TCP-Verbindung getrennt.

```php
WSS_DisconnectClient(12345, '127.0.0.1', 17104);
```

```php
array WSS_GetClients(integer $InstanzID);
```

Liefert alle Verbindungen. Je Verbindung: `IP`, `Port`, `State` (`Handshake`, `Connected`, `Closing`), `ConnectedSince` und `LastActivity` (Unix-Zeitstempel), `Protocol` (ausgehandeltes Subprotokoll, sonst leer), `URI` (angeforderte URI ab der eingestellten URI samt Query-String, z.B. `/kueche?token=1`, mindestens `/`).

```php
print_r(WSS_GetClients(12345));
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
