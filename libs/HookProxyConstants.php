<?php

declare(strict_types=1);

/**
 * Konstanten des WebHook Reverse Proxy.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 *
 * @version       5.0
 */

namespace NetworkToolkit\HookProxy;

/**
 * Namen der Eigenschaften.
 */
class Property
{
    /** Liste der Hooks (JSON) */
    public const Hooks = 'Hooks';
    /** Benutzername der Basic-Authentifizierung */
    public const Username = 'Username';
    /** Passwort der Basic-Authentifizierung */
    public const Password = 'Password';
}

/**
 * Spalten eines Eintrags der Hook-Liste.
 */
class Column
{
    public const Active = 'Active';
    public const Hook = 'Hook';
    public const Type = 'Type';
    public const Root = 'Root';
    public const Source = 'Source';
    public const Auth = 'Auth';
    public const AllowVisu = 'AllowVisu';
    public const ForceDownload = 'ForceDownload';
    public const AllowQuery = 'AllowQuery';
    public const NoSSLCheck = 'NoSSLCheck';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** Geheimnis, aus dem die Token der Hooks berechnet werden */
    public const TokenSecret = 'TokenSecret';
}

/**
 * Art eines Hooks.
 */
class HookType
{
    /** Dateien aus einem Ordner */
    public const Folder = 0;
    /** Entfernte URL (http, https, ftp) */
    public const Url = 1;
}

/**
 * Erlaubte Wurzelordner im Datenverzeichnis von Symcon.
 */
class Root
{
    /** Ordner user (Ersatz für den alten user-Ordner des WebServers) */
    public const User = 0;
    /** Ordner HookProxy */
    public const HookProxy = 1;

    /** @var array<int,string> Ordnernamen im Datenverzeichnis */
    public const Folders = [
        self::User      => 'user',
        self::HookProxy => 'HookProxy'
    ];
}

/**
 * Authentifizierung eines Hooks.
 */
class AuthMode
{
    /** Ohne Authentifizierung */
    public const None = 0;
    /** HTTP-Basic-Authentifizierung mit Benutzername und Passwort der Instanz */
    public const Basic = 1;
    /** Geheimer Pfadteil (Token) nach dem Hook */
    public const Token = 2;
}

/**
 * Aktionen (RequestAction).
 */
class Action
{
    /** Neues Geheimnis erzeugen, alle Token ändern sich */
    public const RenewTokens = 'RenewTokens';
    /** Felder der Bearbeitungsmaske passend zu Art und Authentifizierung ein- und ausblenden */
    public const UpdateEditForm = 'UpdateEditForm';
    /** Popup mit Token und Links eines Hooks öffnen */
    public const ShowAddress = 'ShowAddress';
}

/**
 * Statuscodes der Instanz.
 */
class Status
{
    /** Mindestens ein Eintrag der Liste ist ungültig */
    public const InvalidEntries = 201;
}
