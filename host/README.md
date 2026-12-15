- **Gateway / Servidor (AlmaLinux 9):**
  - `enp0s3` (Zona `external`): NAT hacia Internet (`masquerade: yes`).
  - `enp0s8` (Zona `internal`): Red interna aislada `192.168.50.1/24` (`intnet`).
- **Cliente interno:** `192.168.50.50/24` con puerta de enlace `192.168.50.1`.


- **Puertos abiertos en `internal`:** HTTP (`80`), DNS (`53`), DHCP (`67`), NFSv4 (`2049`) + `rpc-bind`,`mountd`).
- **Puertos bloqueados:** MariaDB (`3306`) y OpenLDAP (`389`) aislados en red interna de Docker (`backend_net`).
- **Bitácora compartida:** `/srv/bitacora` exportado en modo solo lectura (`ro`) hacia `192.168.50.0/24` (ver `host/exports``).

## 3. Despligue de Servicios (Docker Compose)
1. Copiar `.env.example` a `.env` y ajustar credenciales.
2. Etiquetar volumen NFS para SELinux:
	`sudo chcon -Rt svirt_sandbox_file_t /srv/bitacora`
3. Validar y levantar los 5 servicios:
	`docker compose config`
	`docker compose up -d`

