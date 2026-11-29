@.claude-rules/symcon-module-rules.md
@STATUS.md

# Diese Library: Network  

- Diese Library dient zur Ergänzung bestimmer Funktionen von der Software Symcon, welche aktuell nicht oder unvollständig implementiert sind.
- Hierzu gehört ein WebSocketServer, welcher die Kommunikation mit externen Geräten und Software ermöglicht und über den Datenfluss, anstatt über Webhook (Symcon WebSocketServer) angebunden wird.
- Außerdem ein Client-Splitter, welcher anhand des Filters im Datenfluss Pakete nach IP-Adressen an andere Childs weiterleitet.
- Ein DHCP-Sniffer ist ebenfalls enthalten, welcher bei Empfang einer konfigurierten MAC Adresse eine Statusvariable steuert.
- Quellen:
  - Symcon Doku  
  