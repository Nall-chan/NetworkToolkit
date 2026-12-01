[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-network-toolkit-websocket-http-syslog-snmp-dhcp-wol-anwesenheit/43950)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FNetworkToolkit%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/NetworkToolkit/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)
[![Run Tests](https://github.com/Nall-chan/NetworkToolkit/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/NetworkToolkit/actions)

# Wake On LAN <!-- omit in toc -->

Weckt ein Gerät per Magic Packet (Wake-on-LAN), zeigt per Ping, ob es erreichbar ist, und erkennt, wann es eine IP-Adresse anfragt.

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

- Sendet das [Magic Packet](https://de.wikipedia.org/wiki/Wake_On_LAN) an die MAC-Adresse des Geräts, als Rundruf im eigenen Netzwerksegment oder als gerichteter Broadcast (z.B. `192.168.1.255`).
- Prüft per Ping, ob das Gerät erreichbar ist. Ohne eingetragene Adresse pingt die Instanz die IP-Adresse, die das Gerät zuletzt per DHCP angefragt hat.
- Nach dem Aufwecken pingt die Instanz zwei Minuten lang alle 5 Sekunden, bis das Gerät antwortet. So ist schnell sichtbar, ob das Hochfahren geklappt hat.
- Hört am UDP Socket (Port 67) mit, wann das Gerät per DHCP oder BOOTP eine IP-Adresse anfragt (wie der [DHCP Sniffer](../DHCPSniffer/README.md)), und zeigt Zeitpunkt und Adresse an.

Mithören und Senden laufen über denselben UDP Socket: Er empfängt die DHCP-Anfragen und sendet auch das Magic Packet. Ist der UDP Socket nicht aktiv, kann die Instanz nicht wecken und meldet einen Fehler.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Das Gerät unterstützt Wake-on-LAN, und die Funktion ist im BIOS/UEFI bzw. in den Einstellungen der Netzwerkkarte eingeschaltet.
- Symcon und das Gerät befinden sich im selben Netzwerksegment, oder der Router leitet gerichtete Broadcasts weiter.

> [!NOTE]
> Über WLAN funktioniert Wake-on-LAN meist nicht, da die Netzwerkkarte im ausgeschalteten Zustand nicht mit dem WLAN verbunden ist.

## 3. Software-Installation

Das Modul ist Bestandteil der Library **Network Toolkit**, siehe [Haupt-README](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul **Wake On LAN** zu finden. Für jedes Gerät wird eine eigene Instanz angelegt. Symcon verbindet sie mit dem UDP Socket auf Port 67 (Rundruf erlaubt, Adresse wiederverwendbar), den auch DHCP Sniffer und [DHCP Configurator](../DHCPConfigurator/README.md) nutzen.

![Konfiguration](imgs/config.png)

> [!TIP]
> Bequemer ist das Anlegen über den [DHCP Configurator](../DHCPConfigurator/README.md): Er listet alle Geräte, die eine IP-Adresse angefragt haben, mit MAC-Adresse und Hostname.

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| --- | --- | --- | --- | --- |
| MAC-Adresse des Geräts | Address | string | | MAC-Adresse, z.B. `02:11:22:33:44:55`. Trennzeichen `:`, `-` und Leerzeichen sind erlaubt. |
| Zieladresse (Broadcast) | Target | string | `255.255.255.255` | IPv4-Adresse, an die das Magic Packet geht. `255.255.255.255` erreicht das eigene Netzwerksegment, ein gerichteter Broadcast wie `192.168.1.255` ein bestimmtes Netz. |
| Port | Port | integer | `9` | UDP-Port des Magic Packet, üblich sind `9` und `7`. |
| Intervall (0 = aus) | PingInterval | integer | `60` | Abstand der Pings in Sekunden. `0` schaltet den Ping und die Variable **Erreichbar** ab. |
| Adresse für den Ping | PingHost | string | | IP-Adresse oder Hostname für den Ping. Leer = die zuletzt per DHCP angefragte IP-Adresse. |

| Status | Bedeutung |
| --- | --- |
| 102 | Aktiv |
| 104 | Inaktiv, keine MAC-Adresse eingetragen |
| 201 | Ungültige MAC-Adresse |
| 202 | Ungültige Zieladresse |

Beispiel per PHP:

```php
IPS_SetProperty(12345, 'Address', '02:11:22:33:44:55');
IPS_SetProperty(12345, 'PingHost', '192.168.1.20');
IPS_ApplyChanges(12345);
```

## 5. Statusvariablen

| Ident | Name | Typ | Bedeutung |
| --- | --- | --- | --- |
| WAKE | Aufwecken | integer | Schaltfläche, sendet das Magic Packet. |
| REACHABLE | Erreichbar | boolean | Ergebnis des letzten Pings (`Online`/`Offline`). Wird auch bei einer DHCP-Anfrage des Geräts auf `Online` gesetzt. Nur vorhanden, wenn der Ping eingeschaltet ist. |
| LAST_REQUEST | Letzte Adressanfrage | integer | Zeitpunkt der letzten DHCP- bzw. BOOTP-Anfrage des Geräts. |
| IP | IP-Adresse | string | IP-Adresse aus der letzten DHCP-Anfrage. |

> [!WARNING]
> Wird der Ping abgeschaltet (Intervall `0`), löscht die Instanz die Variable **Erreichbar**.

## 6. Visualisierung

### Kachel Visualisierung

**Aufwecken** erscheint als Schaltfläche, **Erreichbar** rot bzw. grün.

### WebFront Visualisierung

Das klassische WebFront zeigt die Symbole (Font Awesome) der Statusvariablen nicht an.

## 7. PHP-Befehlsreferenz

```php
bool WOL_Wake(integer $InstanzID);
```

Sendet das Magic Packet an die eingetragene MAC-Adresse. Der Rückgabewert `true` bedeutet nur, dass das Paket gesendet wurde, nicht, dass das Gerät aufgewacht ist. Das zeigt die Variable **Erreichbar** nach einigen Sekunden.

Beispiel:

```php
WOL_Wake(12345);
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Die Variable **Aufwecken** kann als Ziel einer Aktion verwendet werden.

## 9. Anhang

### 1. Changelog

Siehe [Changelog der Library](../README.md#2-changelog).

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)
