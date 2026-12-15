#!/usr/bin/env python3
import pymysql
import ldap3
import datetime
import time
import os

# --- CONFIGURACIÓN (usando nombres de servicios de Docker) ---
DB_HOST = "db"
DB_USER = "app"
DB_PASS = os.getenv("MYSQL_PASSWORD", "cambiar")
DB_NAME = "proyecto"

LDAP_SERVER = "ldap://ldap:389"
LDAP_ADMIN = "cn=admin,dc=proyecto,dc=lan"
LDAP_PASS = os.getenv("LDAP_ADMIN_PASSWORD", "cambiar")
BASE_DN = "dc=proyecto,dc=lan"
USERS_OU = f"ou=usuarios,{BASE_DN}"

BITACORA_DIR = "/srv/bitacora"
BITACORA_FILE = f"{BITACORA_DIR}/usuarios.log"

def log_accion(mensaje):
    timestamp = datetime.datetime.now().strftime('%Y-%m-%dT%H:%M:%S-04:00')
    print(f"[{timestamp}] {mensaje}")

def sincronizar():
    while True:
        try:
            # 1. Conectar a MariaDB
            conn_db = pymysql.connect(host=DB_HOST, user=DB_USER, password=DB_PASS, database=DB_NAME)
            cursor = conn_db.cursor(pymysql.cursors.DictCursor)
            
            # 2. Buscar usuarios no sincronizados
            cursor.execute("SELECT * FROM usuarios WHERE sincronizado = 0")
            usuarios = cursor.fetchall()
            
            if not usuarios:
                time.sleep(10)
                continue

            # 3. Conectar a LDAP
            server = ldap3.Server(LDAP_SERVER, get_info=ldap3.ALL)
            conn_ldap = ldap3.Connection(server, LDAP_ADMIN, LDAP_PASS, auto_bind=True)

            for u in usuarios:
                uid = f"{u['nombre'].lower()}.{u['apellido'].lower()}"
                dn = f"uid={uid},{USERS_OU}"
                
                # Atributos para LDAP
                attrs = {
                    'objectClass': ['top', 'person', 'organizationalPerson', 'inetOrgPerson'],
                    'uid': uid, 'cn': f"{u['nombre']} {u['apellido']}",
                    'sn': u['apellido'], 'givenName': u['nombre'],
                    'mail': u['email'], 'telephoneNumber': u['telefono'],
                    'userPassword': u['password_hash']
                }

                # Crear o Modificar en LDAP
                if conn_ldap.search(USERS_OU, f"(uid={uid})"):
                    # Si existe, modificamos
                    modificaciones = {
                        'sn': [(ldap3.MODIFY_REPLACE, [u['apellido']])],
                        'givenName': [(ldap3.MODIFY_REPLACE, [u['nombre']])],
                        'mail': [(ldap3.MODIFY_REPLACE, [u['email']])],
                        'telephoneNumber': [(ldap3.MODIFY_REPLACE, [u['telefono']])],
                        'userPassword': [(ldap3.MODIFY_REPLACE, [u['password_hash']])]
                    }
                    conn_ldap.modify(dn, modificaciones)
                    log_accion(f"Actualizado usuario {uid} en LDAP")
                else:
                    # Si no existe, lo creamos
                    conn_ldap.add(dn, attributes=attrs)
                    log_accion(f"Creado usuario {uid} en LDAP")

                # 4. Escribir en Bitácora (formato ISO 8601 con timezone -04:00)
                os.makedirs(BITACORA_DIR, exist_ok=True)
                with open(BITACORA_FILE, "a") as f:
                    linea = f"{datetime.datetime.now().strftime('%Y-%m-%dT%H:%M:%S-04:00')} | creacion | {uid} | {u['nombre']} {u['apellido']} | {u['email']} | {u['telefono']}\n"
                    f.write(linea)

                # 5. Marcar como sincronizado en BD
                cursor.execute("UPDATE usuarios SET sincronizado = 1 WHERE id = %s", (u['id'],))
                conn_db.commit()
                log_accion(f"Usuario {uid} marcado como sincronizado")

            conn_db.close()
            conn_ldap.unbind()
            time.sleep(10)

        except Exception as e:
            log_accion(f"ERROR: {str(e)}")
            time.sleep(10)

if __name__ == "__main__":
    sincronizar()