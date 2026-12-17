#!/bin/bash
echo "── CONTENEDORES ──"; docker compose ps --format "table {{.Name}}\t{{.Status}}"
echo "── SYNC (últimas 6) ──"; docker compose logs --tail=6 sync 2>/dev/null
echo "── DB ──"; docker compose exec -T db mariadb -u proyecto_web -pproyecto123 \
  -e "USE proyecto; SELECT id,username,telefono,email,sincronizado,actualizado_en FROM usuarios ORDER BY id;" 2>/dev/null
echo "── BITÁCORA TABLA (últimas 4) ──"; docker compose exec -T db mariadb -u proyecto_web -pproyecto123 \
  -e "USE proyecto; SELECT * FROM bitacora ORDER BY id DESC LIMIT 4;" 2>/dev/null
echo "── usuarios.log (últimas 3) ──"; tail -3 bitacora/usuarios.log
echo "── debug.log (últimas 4) ──"; tail -4 bitacora/debug.log
echo "── LDAP uids ──"; docker compose exec -T ldap ldapsearch -x -H ldap://localhost \
  -b "dc=proyecto,dc=lan" -D "cn=admin,dc=proyecto,dc=lan" -w ldap123 2>/dev/null | grep '^uid:'
