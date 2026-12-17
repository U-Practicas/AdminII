# Proyecto Final — Administración de Sistemas II

## Arranque
  cp .env.example .env     # rellenar las 5 variables
  docker compose up -d --build

## Acceso
  Web .......... http://registro.proyecto.lan/  (o http://192.168.56.10:8080/index.php)
  Edición ...... http://registro.proyecto.lan/edicion.php\?id\=1
  DNS interno .. nslookup registro.proyecto.lan 172.20.0.10
  LDAP ......... cn=admin,dc=proyecto,dc=lan
  Bitácora ..... ./bitacora/usuarios.log (exportada por NFS en solo lectura)

## Servicios
  db (MariaDB 11.4) · web (PHP 8.2) · ldap (osixia/openldap 1.5.0)
  sync (Python 3.12) · dnsdhcp (dnsmasq)
  Red 172.20.0.0/16 · restart: always · volúmenes db_data, ldap_data, ldap_config
