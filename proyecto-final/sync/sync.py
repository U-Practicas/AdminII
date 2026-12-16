#!/usr/bin/env python3
"""
sync.py — Sincronización MariaDB → OpenLDAP
Autor: Mijail Roman Mamani Lima
Fecha: 16 de diciembre de 2026
Proyecto: proyecto-final (SOII)
"""

import pymysql
import ldap3
import time
import os
import datetime

# ─── Configuración ────────────────────────────────────────────────────────────
DB_HOST = os.getenv('DB_HOST', 'db')
DB_USER = os.getenv('DB_USER', 'proyecto_web')
DB_PASS = os.getenv('DB_PASSWORD', 'proyecto123')
DB_NAME = os.getenv('DB_NAME', 'proyecto')

LDAP_HOST = os.getenv('LDAP_HOST', 'ldap')
LDAP_USER = 'cn=admin,dc=proyecto,dc=lan'
LDAP_PASS = os.getenv('LDAP_ADMIN_PASSWORD', 'ldap123')
BASE_DN = 'dc=proyecto,dc=lan'

LOG_FILE = '/srv/bitacora/usuarios.log'
DEBUG_FILE = '/srv/bitacora/debug.log'

# ─── Funciones de bitácora ────────────────────────────────────────────────────
def log_debug(msg):
    """Log de depuración técnica (solo para administrador, NO es la bitácora del §3.5)"""
    os.makedirs(os.path.dirname(DEBUG_FILE), exist_ok=True)
    with open(DEBUG_FILE, 'a', encoding='utf-8') as f:
        f.write(f"{datetime.datetime.now().isoformat()} - {msg}\n")
    print(msg, flush=True)


def log_operacion(tipo, uid, nombre, email, telefono):
    """
    Bitácora de operaciones con formato exacto del §3.5 del contrato:
    fecha_iso_con_zona | tipo | uid | nombre_completo | email | telefono
    Ejemplo: 2026-12-16T03:44:34-04:00 | modificacion | mijail.mamani | Mijail Mamani | mijail@proyecto.lan | 99999999
    """
    # Zona horaria explícita (Bolivia -04:00)
    ts = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=-4))).strftime('%Y-%m-%dT%H:%M:%S%z')
    linea = f"{ts} | {tipo} | {uid} | {nombre} | {email} | {telefono}\n"
    os.makedirs(os.path.dirname(LOG_FILE), exist_ok=True)
    with open(LOG_FILE, 'a', encoding='utf-8') as f:
        f.write(linea)


# ─── Bucle principal ──────────────────────────────────────────────────────────
print("=== SYNC INICIADO ===", flush=True)

while True:
    conn = None
    ldap_conn = None

    try:
        # ── 1. Conectar a MariaDB ──────────────────────────────────────────
        conn = pymysql.connect(
            host=DB_HOST, user=DB_USER, password=DB_PASS, database=DB_NAME,
            charset='utf8mb4', cursorclass=pymysql.cursors.DictCursor
        )
        cur = conn.cursor()
        cur.execute("SELECT * FROM usuarios WHERE sincronizado = 0")
        users = cur.fetchall()

        if not users:
            time.sleep(10)
            continue

        log_debug(f"Encontrados {len(users)} usuarios pendientes")

        # ── 2. Conectar a LDAP (con reintentos) ───────────────────────────
        for intento in range(5):
            try:
                server = ldap3.Server(f'ldap://{LDAP_HOST}:389', get_info=None, connect_timeout=5)
                ldap_conn = ldap3.Connection(server, LDAP_USER, LDAP_PASS, auto_bind=True)
                log_debug("Conectado a LDAP exitosamente")
                break
            except Exception as e:
                log_debug(f"Intento LDAP {intento+1}/5 falló: {e}")
                time.sleep(5)

        if not ldap_conn or not ldap_conn.bound:
            log_debug("ERROR: No se pudo conectar a LDAP después de 5 intentos")
            time.sleep(10)
            continue

        # ── 3. Crear ou=people si no existe (verificando resultado) ────────
        ou_dn = f"ou=people,{BASE_DN}"
        if not ldap_conn.search(ou_dn, '(objectClass=*)', search_scope=ldap3.BASE):
            ldap_conn.add(ou_dn, attributes={'objectClass': ['organizationalUnit', 'top'], 'ou': 'people'})
            if ldap_conn.result['result'] == 0:
                log_debug("Creado ou=people")
            elif ldap_conn.result['result'] != 68:  # 68 = entryAlreadyExists (puede darse por carrera)
                log_debug(f"Advertencia creando ou=people: {ldap_conn.result['description']}")

        # ── 4. Procesar usuarios pendientes ────────────────────────────────
        for u in users:
            uid = u['username']
            dn = f"uid={uid},ou=people,{BASE_DN}"
            nombre_completo = f"{u['nombre']} {u['apellido']}"

            # Buscar si ya existe en LDAP
            existe = ldap_conn.search(f"ou=people,{BASE_DN}", f"(uid={uid})", search_scope=ldap3.SUBTREE)

            try:
                if existe and ldap_conn.entries:
                    # ── MODIFICACIÓN ──────────────────────────────────────
                    ldap_conn.modify(dn, {
                        'userPassword':    [(ldap3.MODIFY_REPLACE, [u['password_hash']])],
                        'telephoneNumber': [(ldap3.MODIFY_REPLACE, [u['telefono']])],
                        'cn':              [(ldap3.MODIFY_REPLACE, [nombre_completo])],
                        'sn':              [(ldap3.MODIFY_REPLACE, [u['apellido']])],
                        'givenName':       [(ldap3.MODIFY_REPLACE, [u['nombre']])],
                        'mail':            [(ldap3.MODIFY_REPLACE, [u['email']])]
                    })

                    # ✅ VERIFICACIÓN CRÍTICA: ¿el modify() realmente funcionó?
                    if ldap_conn.result['result'] != 0:
                        raise Exception(f"LDAP modify falló: {ldap_conn.result['description']}")

                    tipo_op = 'modificacion'
                    log_debug(f"MODIFICADO en LDAP: {uid}")

                else:
                    # ── CREACIÓN ──────────────────────────────────────────
                    attrs = {
                        'objectClass':      ['inetOrgPerson', 'top'],
                        'uid':              uid,
                        'cn':               nombre_completo,
                        'sn':               u['apellido'],
                        'givenName':        u['nombre'],
                        'mail':             u['email'],
                        'telephoneNumber':  u['telefono'],
                        'userPassword':     u['password_hash']
                    }
                    ldap_conn.add(dn, attributes=attrs)

                    # ✅ VERIFICACIÓN CRÍTICA: ¿el add() realmente funcionó?
                    if ldap_conn.result['result'] != 0:
                        raise Exception(f"LDAP add falló: {ldap_conn.result['description']}")

                    tipo_op = 'creacion'
                    log_debug(f"CREADO en LDAP: {uid}")

                # ── 5. Bitácora de operaciones (solo si LDAP tuvo éxito) ──
                log_operacion(tipo_op, uid, nombre_completo, u['email'], u['telefono'])

                # ── 6. Marcar como sincronizado en DB ─────────────────────
                # Solo actualiza si sigue en 0 (evita condición de carrera)
                filas = cur.execute(
                    "UPDATE usuarios SET sincronizado = 1 WHERE id = %s AND sincronizado = 0",
                    (u['id'],)
                )
                conn.commit()

                if filas == 0:
                    log_debug(f"ADVERTENCIA: Usuario {uid} (id={u['id']}) ya había sido sincronizado por otro proceso")
                else:
                    log_debug(f"Usuario {uid} marcado como sincronizado en DB")

            except Exception as e:
                log_debug(f"ERROR procesando {uid}: {e}")
                # NO marca sincronizado=1 → se reintentará en el siguiente ciclo

    except Exception as e:
        print(f"ERROR GENERAL: {e}", flush=True)

    finally:
        # ── 7. Cerrar conexiones siempre ───────────────────────────────────
        try:
            if ldap_conn and ldap_conn.bound:
                ldap_conn.unbind()
        except Exception:
            pass
        try:
            if conn:
                conn.close()
        except Exception:
            pass

    time.sleep(10)
