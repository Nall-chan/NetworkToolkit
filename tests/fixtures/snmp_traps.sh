#!/bin/sh
# Erzeugt Referenz-Traps mit net-snmp und fängt sie per Python ab (eine Zeile je Paket: Name Hex).
PORT=16200
OUT=/tmp/traps.txt
: > $OUT
cap() {
  python3 -c "
import socket,sys
s=socket.socket(socket.AF_INET,socket.SOCK_DGRAM)
s.bind(('127.0.0.1',$PORT)); s.settimeout(5)
d,a=s.recvfrom(65535)
print('$1', d.hex())
" >> $OUT &
  sleep 0.5
}
E=0x8000000001020304
VB="1.3.6.1.2.1.2.2.1.1.2 i 2 1.3.6.1.2.1.2.2.1.2.2 s eth1 1.3.6.1.2.1.2.2.1.8.2 i 2"
cap v1;        snmptrap -v1 -c public 127.0.0.1:$PORT 1.3.6.1.4.1.8072.2.3 192.0.2.1 6 17 1234 1.3.6.1.2.1.1.5.0 s "test v1"; wait
cap v1cold;    snmptrap -v1 -c public 127.0.0.1:$PORT 1.3.6.1.4.1.8072.2.3 192.0.2.1 0 0 55; wait
cap v2c;       snmptrap -v2c -c public 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3none;    snmptrap -v3 -e $E -u noauth -l noAuthNoPriv 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3md5;     snmptrap -v3 -e $E -u usermd5 -l authNoPriv -a MD5 -A authpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3sha;     snmptrap -v3 -e $E -u usersha -l authNoPriv -a SHA -A authpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3sha256;  snmptrap -v3 -e $E -u usersha256 -l authNoPriv -a SHA-256 -A authpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3sha512;  snmptrap -v3 -e $E -u usersha512 -l authNoPriv -a SHA-512 -A authpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3shades;  snmptrap -v3 -e $E -u usershades -l authPriv -a SHA -A authpass123 -x DES -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3md5des;  snmptrap -v3 -e $E -u usermd5des -l authPriv -a MD5 -A authpass123 -x DES -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3shaaes;  snmptrap -v3 -e $E -u usershaaes -l authPriv -a SHA -A authpass123 -x AES -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3shaaes192; snmptrap -v3 -e $E -u usershaaes192 -l authPriv -a SHA -A authpass123 -x AES192 -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3shaaes256; snmptrap -v3 -e $E -u usershaaes256 -l authPriv -a SHA -A authpass123 -x AES256 -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3sha256aes256; snmptrap -v3 -e $E -u usersha256aes256 -l authPriv -a SHA-256 -A authpass123 -x AES256 -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cap v3shaaes256c; snmptrap -v3 -e $E -u usershaaes256c -l authPriv -a SHA -A authpass123 -x AES256C -X privpass123 127.0.0.1:$PORT 4711 1.3.6.1.6.3.1.1.5.3 $VB; wait
cat $OUT | cut -c1-60
wc -l < $OUT
