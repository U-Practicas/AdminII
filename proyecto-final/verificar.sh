#!/usr/bin/env bash
cd ~/proyecto-final || exit 1
P=0; F=0
ok(){ echo "✅ $1"; P=$((P+1)); }
ko(){ echo "❌ $1"; F=$((F+1)); }

echo "── VERIFICACIÓN: $(date '+%Y-%m-%d %H:%M:%S %Z') ──"

echo "[ configuración ]"
docker compose config -q 2>/dev/null && ok "compose + .env válidos" || ko "compose + .env"
n=$(docker compose ps --format '{{.Name}}' | grep -c .)
[ "$n" -eq 5 ] && ok "5 contenedores arriba" || ko "5 contenedores (hay $n)"
docker compose ps --format '{{.Name}} {{.Status}}' | grep '^db '   | grep -q healthy && ok "db healthy"   || ko "db healthy"
docker compose ps --format '{{.Name}} {{.Status}}' | grep '^ldap ' | grep -q healthy && ok "ldap healthy" || ko "ldap healthy"

echo "[ servicios del host ]"
for s in docker nfs-server dnsmasq proyecto-firewall; do
  systemctl is-enabled "$s" 2>/dev/null | grep -q enabled && ok "$s enabled" || ko "$s enabled"
  a=$(systemctl is-active "$s" 2>/dev/null)
  [ "$a" = active ] || [ "$a" = "active (exited)" ] && ok "$s activo" || ko "$s activo ($a)"
done
systemctl is-enabled iptables 2>/dev/null | grep -q enabled && ok "iptables.service enabled (respaldo)" || ko "iptables.service enabled"
for s in httpd dhcpd4 dhcpd6 ufw; do
  systemctl is-enabled "$s" 2>/dev/null | grep -q enabled && ko "$s DEBERÍA estar disabled" || ok "$s disabled"
done

echo "[ puertos ]"
sudo ss -tulpn 2>/dev/null | grep -q ':8080' && ok "8080 escuchando" || ko "8080"
sudo ss -tulpn 2>/dev/null | grep -q ':80 '  && ok "80 publicado"    || ko "80"
sudo ss -tulpn 2>/dev/null | grep -q ':53'  && ok "dnsmasq host en :53" || ko ":53"
if sudo ss -tulpn 2>/dev/null | grep ':67' | grep -q dnsmasq && ! sudo ss -tulpn 2>/dev/null | grep ':67' | grep -q dhcpd; then
  ok ":67 solo dnsmasq"
else ko ":67 solo dnsmasq"; fi

echo "[ firewall ]"
sudo iptables -S INPUT | grep -q -- '-P INPUT DROP' && ok "INPUT DROP"    || ko "INPUT DROP"
sudo iptables -S INPUT | grep -q -- '--dport 80'    && ok "regla 80 en vivo" || ko "regla 80"
sudo iptables -S INPUT | grep -q 'ufw-'             && ko "ufw en INPUT"  || ok "INPUT sin ufw"
grep -q -- ':INPUT DROP' /etc/iptables/iptables.rules && grep -q -- '--dport 80' /etc/iptables/iptables.rules \
  && ok "reglas guardadas en iptables.rules" || ko "reglas guardadas"

echo "[ red ]"
getent hosts registro.proyecto.lan | grep -q '192.168.56.10' && ok "/etc/hosts resuelve" || ko "/etc/hosts"
nslookup registro.proyecto.lan 172.20.0.10 2>/dev/null | grep -q '172.20.0.3' && ok "DNS → 172.20.0.3" || ko "DNS interno"
nslookup google.com 172.20.0.10 2>/dev/null | grep -q 'google.com' && ok "DNS sale a internet" || ko "DNS internet"
docker compose logs dnsdhcp 2>/dev/null | grep -q 'DHCP, IP range' && ok "rango DHCP activo" || ko "rango DHCP"

echo "[ web ]"
c1=$(curl -s -o /dev/null -w '%{http_code}' --connect-timeout 5 'http://registro.proyecto.lan/')
[ "$c1" = 200 ] && ok "registro.proyecto.lan/ -> 200" || ko "registro.proyecto.lan/ -> $c1"
c2=$(curl -s -o /dev/null -w '%{http_code}' --connect-timeout 5 'http://registro.proyecto.lan:8080/index.php')
[ "$c2" = 200 ] && ok "registro.proyecto.lan:8080/ -> 200" || ko ":8080 -> $c2"
curl -s 'http://registro.proyecto.lan/' | grep -q '<h1>Registro de Usuarios</h1>' \
  && ok "es TU PHP (no httpd del host)" || ko "PHP propio"

echo "[ datos ]"
u=$(docker compose exec -T db mariadb -u proyecto_web -pproyecto123 -N -e 'SELECT COUNT(*) FROM proyecto.usuarios;' 2>/dev/null)
[ "$u" -ge 11 ] 2>/dev/null && ok "DB: $u usuarios" || ko "DB usuarios ($u)"
p=$(docker compose exec -T db mariadb -u proyecto_web -pproyecto123 -N -e 'SELECT COUNT(*) FROM proyecto.usuarios WHERE sincronizado=0;' 2>/dev/null)
[ "$p" = 0 ] && ok "0 pendientes (todos sincronizado=1)" || ko "hay $p pendientes"
l=$(docker compose exec -T ldap ldapsearch -x -H ldap://localhost -b 'dc=proyecto,dc=lan' \
    -D 'cn=admin,dc=proyecto,dc=lan' -w ldap123 2>/dev/null | grep -c '^uid:')
[ "$l" -ge 14 ] && ok "LDAP: $l uids" || ko "LDAP uids ($l)"
b=$(docker compose exec -T db mariadb -u proyecto_web -pproyecto123 -N -e 'SELECT COUNT(*) FROM proyecto.bitacora;' 2>/dev/null)
[ "$b" -ge 17 ] 2>/dev/null && ok "bitacora tabla: $b filas" || ko "bitacora tabla ($b)"
grep -q -- '-0400' bitacora/usuarios.log && ok "usuarios.log con zona -0400" || ko "usuarios.log"
docker compose logs --tail=40 sync 2>/dev/null | grep -q 'SYNC INICIADO' && ok "sync vivo" || ko "sync"

echo "[ NFS ]"
showmount -e localhost 2>/dev/null | grep -q '/home/aker/proyecto-final/bitacora' && ok "NFS exportado" || ko "NFS exportado"
mkdir -p /tmp/nfs_test
sudo umount -f /tmp/nfs_test 2>/dev/null
if sudo mount -t nfs localhost:/home/aker/proyecto-final/bitacora /tmp/nfs_test 2>/dev/null; then
  touch /tmp/nfs_test/prueba.txt 2>/dev/null && ko "NFS debería ser solo lectura" || ok "NFS solo lectura (Read-only)"
  sudo umount /tmp/nfs_test 2>/dev/null
else ko "montaje NFS"; fi

echo "[ limpieza ]"
[ "$(grep -c 'test.final.proyecto.lan' dnsmasq/dnsmasq.conf)" = 0 ] && ok "dnsmasq.conf limpio" || ko "duplicados"
for f in .env .env.example .gitignore README.md observar.sh sync/requirements.txt k8s-web.yaml; do
  [ -f "$f" ] && ok "$f" || ko "$f"
done
[ ! -e ldap/Dockerfile ] && ok "Dockerfile huérfano eliminado" || ko "huérfano"

echo "── RESULTADO: $P OK / $F FALLOS ──"
[ "$F" -eq 0 ] && echo "🎉 100% FUNCIONAL" || echo "⚠️ revisar los ❌"
