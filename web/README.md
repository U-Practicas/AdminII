# Rol 1 · Web y MariaDB

El formulario crea usuarios y permite que cada persona edite su registro con su usuario y contraseña. La aplicación guarda el cambio y el evento de bitácora en la misma transacción. Una contraseña nueva se convierte a `{SSHA}` para que el sincronizador pueda usarla en OpenLDAP.

## Levantar el módulo en AlmaLinux

Desde la raíz del repositorio, crea `.env` si falta. Si el equipo ya preparó uno, usa sus credenciales y verifica que incluya las variables de `.env.example`.

```bash
if [ ! -e .env ]; then
  (
    umask 077
    db_password=$(openssl rand -hex 24) && root_password=$(openssl rand -hex 24) &&
      printf 'DB_NAME=proyecto\nDB_USER=proyecto_web\nDB_PASSWORD=%s\nDB_ROOT_PASSWORD=%s\n' \
        "$db_password" "$root_password" > .env
  )
fi

docker compose --env-file .env -f web/compose.dev.yaml up -d --build
docker compose --env-file .env -f web/compose.dev.yaml ps
```

Abre [el formulario](http://127.0.0.1:8080/) desde el servidor. Si trabajas por SSH, abre un túnel desde tu PC y luego abre esa misma dirección en tu navegador.

```bash
ssh -L 8080:127.0.0.1:8080 usuario@IP_DEL_SERVIDOR
```

Para una prueba desde la VM cliente, el Rol 4 puede configurar `WEB_BIND_IP=192.168.50.1` y `WEB_PORT=80` en `.env` si el servidor de integración ya tiene esa IP y el puerto está disponible. Usa credenciales ficticias para la demostración por HTTP.

## Prueba de alta y edición

1. Registra a Ana López con el correo `ana.lopez@example.test` y una contraseña de prueba.
2. En el formulario de edición, cambia su teléfono. Deja la contraseña en blanco para conservarla.
3. Comprueba el resultado en MariaDB. Introduce `DB_PASSWORD` cuando se solicite.

```bash
docker compose --env-file .env -f web/compose.dev.yaml exec db \
  sh -c 'exec mariadb -u"$MARIADB_USER" -p "$MARIADB_DATABASE"'
```

```sql
SELECT id, username, telefono, LEFT(password_hash, 6) AS formato, sincronizado
FROM usuarios
WHERE email = 'ana.lopez@example.test';

SELECT b.usuario_id, b.tipo, b.fecha_hora
FROM bitacora AS b
JOIN usuarios AS u ON u.id = b.usuario_id
WHERE u.email = 'ana.lopez@example.test'
ORDER BY b.id;
```

En la prueba aislada debe quedar `ana.lopez`, el teléfono actualizado, el prefijo `{SSHA}` y `sincronizado = 0`. En `bitacora` deben aparecer `creacion` y `modificacion` para el mismo ID.

## Integración con los roles 2 y 4

- En la red de Compose, la base está en `db:3306` y el esquema está en `db/init.sql`. La web inicia con `sincronizado = 0` y lo restablece al editar.
- `username` se genera en minúsculas y sin tildes. Los homónimos reciben un número y el usuario conserva su identificador al editar. Cada correo se puede registrar una vez.
- La tabla `bitacora` registra las operaciones de la web. El script del Rol 2 procesa los pendientes y escribe la bitácora que se comparte por NFS.
- Para marcar una fila sincronizada, el Rol 2 puede condicionar su `UPDATE` al `id` y al `actualizado_en` que leyó originalmente. Así no marca como aplicada una edición que llegó durante la sincronización.
- El Compose de prueba solo publica la web. Para integrarlo, el Rol 4 puede reutilizar `web` y `db` dentro de su Compose y montar el SQL con rutas relativas a ese proyecto.
- La imagen de MariaDB ejecuta `init.sql` durante la inicialización de un volumen vacío. Para aplicar cambios de esquema sobre una base con datos, usa una migración que conserve los registros.
