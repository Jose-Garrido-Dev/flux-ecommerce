# Guía de instalación y configuración — Flux E-commerce

Esta guía explica qué hay que instalar, qué hay que configurar y cómo dejar funcionando una tienda Flux, primero en tu computador (desarrollo) y luego en un servidor (producción). Cada instalación es **una tienda independiente**: su propia base de datos, sus propias credenciales y su propio dominio.

> **¿Instalas una tienda nueva para un cliente?** Ve directo a la [sección 12](#12-tienda-nueva-para-un-cliente): es una lista paso a paso, con el instalador guiado, para dejar una tienda con otra marca funcionando en menos de un día. El avance real de cada módulo está en [module-status.md](module-status.md); las versiones y cómo actualizar, en [VERSIONES.md](VERSIONES.md).

## Índice

1. [Qué piezas tiene el sistema](#1-qué-piezas-tiene-el-sistema)
2. [Requisitos](#2-requisitos)
3. [Instalación de desarrollo con Docker (recomendada)](#3-instalación-de-desarrollo-con-docker-recomendada)
4. [Instalación de desarrollo sin Docker](#4-instalación-de-desarrollo-sin-docker)
5. [Variables de entorno explicadas](#5-variables-de-entorno-explicadas)
6. [Instalación en producción](#6-instalación-en-producción)
7. [Operación diaria: colas, respaldos, restauración, actualizaciones sin cortes y monitoreo](#7-operación-diaria)
8. [Servicios externos: qué contratar y dónde configurarlo](#8-servicios-externos)
9. [Primer ingreso al panel y configuración inicial de la tienda](#9-primer-ingreso-al-panel)
10. [Pruebas y calidad](#10-pruebas-y-calidad)
11. [Problemas frecuentes](#11-problemas-frecuentes)
12. [Tienda nueva para un cliente (instalador y lista paso a paso)](#12-tienda-nueva-para-un-cliente)

---

## 1. Qué piezas tiene el sistema

| Pieza | Tecnología | Para qué sirve | Carpeta |
| --- | --- | --- | --- |
| Backend | Laravel 13 (PHP 8.3+) | Reglas de negocio, API, pagos, stock, pedidos, permisos | `backend/` |
| Panel administrativo | Filament 5 (dentro de Laravel) | Administración de la tienda en `/admin` | `backend/app/Filament/` |
| Storefront | Next.js 15 (React 19, Tailwind 4) | La tienda pública que ven los compradores | `storefront/` |
| Base de datos | PostgreSQL 16 | Toda la información de la tienda | servicio `postgres` |
| Colas, caché y sesiones | La misma base PostgreSQL (tablas `jobs`, `cache`, `sessions`) | Correos, webhooks, tareas en segundo plano | — |
| Búsqueda | La misma base PostgreSQL | Buscador del catálogo | — |
| Archivos | Disco del servidor (`backend/storage`) | Imágenes, etiquetas, comprobantes | volumen `storage` |
| Correo de desarrollo | Mailpit | Ver los correos que envía el sistema sin enviarlos de verdad | servicio `mailpit` |
| Worker | `php artisan queue:work` | Procesa las colas | servicio `worker` |
| Scheduler | `php artisan schedule:work` | Tareas programadas (reservas vencidas, informes, respaldos) | servicio `scheduler` |

**Todo corre en tu propio servidor.** La configuración por defecto no necesita contratar ningún servicio externo: ni Redis, ni S3, ni buscadores pagados. Redis, Meilisearch y S3 existen solo como opciones para tiendas muy grandes (sección 8.5). Los únicos servicios externos son los que el negocio necesita por naturaleza: pasarela de pago, courier y correo (sección 8).

La arquitectura completa, el esquema de base de datos y los flujos están en el documento de diseño técnico (ver [docs/arquitectura.md](arquitectura.md)).

## 2. Requisitos

### Para desarrollo con Docker (opción recomendada)

| Programa | Versión mínima | Cómo instalarlo |
| --- | --- | --- |
| Git | 2.40 | <https://git-scm.com/downloads> |
| Docker Desktop (Windows/macOS) o Docker Engine (Linux) | Docker 24 con Compose v2 | <https://docs.docker.com/get-docker/> |
| Editor | — | VS Code recomendado, con extensiones PHP Intelephense, ESLint y Tailwind CSS |

En **Windows** usa Docker Desktop con WSL 2 y clona el repositorio **dentro de WSL** (por ejemplo en `~/proyectos`), no en `C:\`; es mucho más rápido.

Recursos sugeridos para Docker: 4 CPU, 6 GB de RAM, 20 GB de disco.

### Para desarrollo sin Docker

| Programa | Versión | Notas |
| --- | --- | --- |
| PHP | 8.3 o superior | Extensiones: `pdo_pgsql`, `pgsql`, `intl`, `zip`, `gd`, `bcmath`, `mbstring`, `xml`, `curl`, `pcntl` (Linux/macOS); `redis` solo si activas Redis |
| Composer | 2.7 o superior | <https://getcomposer.org/download/> |
| Node.js | 22 LTS | <https://nodejs.org/> (incluye npm) |
| PostgreSQL | 16 | <https://www.postgresql.org/download/> |

### Para producción

| Recurso | Mínimo | Recomendado |
| --- | --- | --- |
| Servidor (VPS) | 2 vCPU, 4 GB RAM, 40 GB SSD | 4 vCPU, 8 GB RAM, 80 GB SSD |
| Sistema operativo | Ubuntu Server 24.04 LTS | igual |
| Dominio | uno, con acceso a su DNS | `mitienda.cl` para la tienda y `api.mitienda.cl` para backend y panel |
| Certificado HTTPS | Let's Encrypt, gratuito (lo emite Caddy, o Webuzo si el servidor lo usa) | igual |
| Correo transaccional | Proveedor SMTP o API (ver sección 8) | igual |

## 3. Instalación de desarrollo con Docker (recomendada)

### 3.1 Clonar el repositorio

```bash
git clone https://github.com/Jose-Garrido-Dev/flux-ecommerce.git
cd flux-ecommerce
```

### 3.2 Instalación automática

```bash
./infra/scripts/install-dev.sh
```

El script hace, en orden:

1. Verifica que Docker y Compose estén instalados.
2. Crea `backend/.env` a partir de `backend/.env.docker.example`.
3. Construye la imagen PHP y levanta PostgreSQL y Mailpit.
4. Instala las dependencias PHP con Composer.
5. Genera la clave de la aplicación (`APP_KEY`).
6. Ejecuta las migraciones y carga los datos base: las 16 regiones de Chile, los roles iniciales y el tablero de módulos.
7. Levanta todo el resto: backend, worker, scheduler y storefront.

### 3.3 Crear tu usuario administrador

```bash
docker compose exec app php artisan flux:admin
```

Te pedirá nombre, correo y contraseña (mínimo 12 caracteres) y le asignará el rol **Superadministrador técnico**.

### 3.4 Catálogo de demostración (opcional, solo desarrollo)

Para ver la tienda con productos mientras desarrollas:

```bash
docker compose exec app php artisan flux:demo          # crea 28 productos de varios rubros, categorías, marcas, fotos y una portada de ejemplo
docker compose exec app php artisan flux:demo --remove # los borra, sin tocar los datos reales
```

Todo lo que crea queda marcado (SKU `DEMO-…`, direcciones `demo-…`, imágenes en `storage/app/public/demo/`). El comando **se niega a correr en producción**: una tienda real nunca muestra datos de ejemplo. Las fotos de ejemplo vienen dentro del repositorio (`backend/database/demo/images`, ~20 MB) y el comando solo las copia al disco público, sin descargar nada. Son fotografías reales de Amazon Berkeley Objects con licencia libre CC BY 4.0: se pueden usar, pero hay que mantener el archivo `backend/database/demo/LICENCIA-IMAGENES.md`. Los productos, textos y fotos se definen en `backend/database/demo/catalogo.json`; si cambias las fotos ahí, vuelve a prepararlas con:

```bash
pip install pillow && python3 infra/demo-fotos/construir.py   # descarga las fotos originales y escribe images/
```

Si ya tenías cargado el catálogo de ejemplo anterior, bórralo con `--remove` y créalo de nuevo. La portada de ejemplo solo se crea si la tienda no tiene una propia, y se edita en **Contenido → Páginas**.

### 3.5 Direcciones útiles en desarrollo

| Qué | Dirección |
| --- | --- |
| Tienda (storefront) | <http://localhost:3000> (catálogo en `/catalogo`, búsqueda en `/buscar`) |
| API pública del catálogo | <http://localhost:8000/api/storefront/v1/catalog/products> |
| Panel administrativo | <http://localhost:8000/admin> |
| Estado del backend | <http://localhost:8000/api/health> y <http://localhost:8000/api/health/ready> |
| Correos enviados (Mailpit) | <http://localhost:8025> |
| PostgreSQL desde tu equipo | `localhost:5432`, base `flux`, usuario `flux`, clave `flux` |

### 3.6 Comandos del día a día

```bash
docker compose up -d                 # levantar todo
docker compose down                  # detener todo (los datos se conservan)
docker compose logs -f app worker    # ver registros
docker compose exec app php artisan migrate      # aplicar migraciones nuevas
docker compose exec app php artisan test         # pruebas del backend
docker compose exec app composer require paquete # agregar dependencia PHP
docker compose exec storefront npm run lint      # revisar el storefront
docker compose down -v               # BORRA la base de datos local y empieza de cero
```

## 4. Instalación de desarrollo sin Docker

Úsala solo si no puedes usar Docker.

### 4.1 Base de datos

```sql
-- en psql como superusuario
CREATE USER flux WITH PASSWORD 'flux';
CREATE DATABASE flux OWNER flux;
```

### 4.2 Backend

```bash
cd backend
cp .env.example .env
# edita .env: DB_HOST=127.0.0.1, DB_DATABASE=flux, DB_USERNAME=flux, DB_PASSWORD=flux
composer install
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan flux:admin
```

Luego, en tres terminales distintas:

```bash
php artisan serve --port=8000      # API y panel
php artisan queue:work              # colas
php artisan schedule:work           # tareas programadas
```

### 4.3 Storefront

```bash
cd storefront
cp .env.example .env.local
npm install
npm run dev
```

## 5. Variables de entorno explicadas

Nunca subas archivos `.env` al repositorio: contienen claves. El `.gitignore` ya los excluye.

### 5.1 `backend/.env`

| Variable | Ejemplo | Qué hace |
| --- | --- | --- |
| `APP_NAME` | `"Mi Tienda"` | Nombre que aparece en el panel y en los correos |
| `APP_ENV` | `local` / `production` | Entorno. En producción siempre `production` |
| `APP_KEY` | generado | Clave de cifrado. Se genera con `php artisan key:generate`. **Si se pierde, no se pueden leer las credenciales cifradas guardadas desde el panel.** Respáldala fuera del servidor |
| `APP_DEBUG` | `true` / `false` | Muestra errores detallados. En producción **siempre `false`** |
| `APP_URL` | `https://api.mitienda.cl` | URL pública del backend y del panel |
| `APP_TIMEZONE` | `America/Santiago` | Zona horaria de la tienda |
| `APP_LOCALE` | `es` | Idioma |
| `FLUX_STOREFRONT_URL` | `https://www.mitienda.cl` | URL de la tienda; se usa para enlaces en correos y CORS |
| `FLUX_STOREFRONT_INTERNAL_URL` | `http://storefront:3000` (Docker) | Dirección de la tienda vista desde el servidor. Laravel la usa para avisarle que refresque su caché al publicar páginas, menús o temas. Sin ella la tienda igual se actualiza sola en pocos minutos |
| `FLUX_AI_TIMEOUT` | `60` | Segundos máximos de espera por cada llamada al proveedor de IA (Fase 12) |
| `FLUX_REVALIDATE_SECRET` | texto largo aleatorio | Secreto compartido con Next.js. Sirve para dos cosas: refrescar páginas cuando cambian productos, y que el servidor de la tienda no quede limitado por `FLUX_STOREFRONT_RATE_LIMIT` (todas las visitas le llegan a Laravel desde la misma IP) |
| `FLUX_STOREFRONT_RATE_LIMIT` | `120` | Consultas por minuto a la API pública permitidas a cada IP que **no** sea el servidor de la tienda |
| `DB_CONNECTION` | `pgsql` | Motor de base de datos |
| `DB_HOST` / `DB_PORT` | `postgres` / `5432` | En Docker el host es el nombre del servicio |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | | Credenciales de la base |
| `CACHE_STORE` / `QUEUE_CONNECTION` / `SESSION_DRIVER` | `database` | Caché, colas y sesiones en la base de datos (sin servicios extra). `redis` solo si activas Redis (sección 8.5) |
| `SESSION_DOMAIN` | vacío | Vacío deja la cookie del panel solo en el dominio del backend. La tienda no la necesita: los clientes usan su propio token |
| `SESSION_SECURE_COOKIE` | `true` en producción | La cookie de sesión solo viaja por HTTPS. Si no se define, se activa sola cuando `APP_URL` empieza con `https://` |
| `SESSION_LIFETIME` | `120` | Minutos sin actividad antes de cerrar la sesión del panel |
| `FLUX_ADMIN_MFA` | `sensitive` | Verificación en dos pasos del panel: `sensitive` (obligatoria para quien ve finanzas, mueve pagos, configura o administra usuarios), `all` (todos) u `off` (solo desarrollo). Ver sección 9.9 |
| `FLUX_HSTS` | `true` | Envía la cabecera HSTS por HTTPS: el navegador no vuelve a abrir el sitio por HTTP durante un año. Desactívala solo si el dominio aún no tiene certificado |
| `SANCTUM_STATEFUL_DOMAINS` | `www.mitienda.cl,mitienda.cl` | Dominios del storefront que pueden iniciar sesión de clientes |
| `MAIL_MAILER` | `smtp` | Forma de envío de correo |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_ENCRYPTION` | | Datos del proveedor SMTP (en desarrollo: `mailpit`, `1025`) |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | `ventas@mitienda.cl` | Remitente de los correos |
| `SCOUT_DRIVER` | `database` | Motor de búsqueda. `meilisearch` solo si lo activas (sección 8.5) |
| `FILESYSTEM_DISK` | `local` | Archivos en el disco del servidor. `s3` es opcional |
| `REDIS_*`, `MEILISEARCH_*`, `AWS_*` | vacías | Solo si activas esos servicios opcionales |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stack` / `warning` | Registros. En producción `warning` o `error` |

Las credenciales de pasarelas de pago, couriers e IA **no van en el `.env`**: se ingresan desde el panel (Configuración → Pagos / Envíos / Inteligencia artificial) y se guardan cifradas con `APP_KEY`.

### 5.2 `storefront/.env.local` (desarrollo) o `.env` raíz (producción)

| Variable | Ejemplo | Qué hace |
| --- | --- | --- |
| `FLUX_API_INTERNAL_URL` | `http://localhost:8000` | URL del backend que usa el servidor de Next.js. En Docker: `http://nginx` (dev) o `http://web` (prod) |
| `NEXT_PUBLIC_SITE_URL` | `https://www.mitienda.cl` | URL pública de la tienda (SEO, enlaces) |
| `REVALIDATE_SECRET` | igual a `FLUX_REVALIDATE_SECRET` | Valida que las peticiones de revalidación vengan del backend, y la tienda lo envía a Laravel para identificarse. **Si no coinciden, la tienda puede recibir errores 429 con mucho tráfico** |

Solo las variables que empiezan con `NEXT_PUBLIC_` llegan al navegador. **Nunca** pongas claves con ese prefijo.

**Carrito y sesión de clientes.** El navegador nunca habla directo con Laravel ni ve tokens:

- El navegador llama a `/api/tienda/...` en el propio dominio de la tienda. Ese puente (en Next.js) solo deja pasar las rutas del carrito, el checkout y Mi cuenta, y rechaza escrituras que no vengan de la misma tienda (cabecera `Origin`).
- El token del carrito y el de la sesión del cliente se guardan en cookies `httpOnly` (`flux_carrito`, 60 días; `flux_sesion`, 30 días). El servidor de la tienda los reenvía a Laravel junto con la IP real del comprador.
- Las cookies se marcan `Secure` cuando `NEXT_PUBLIC_SITE_URL` empieza con `https://`. Por eso en producción esa variable debe tener la URL real con `https`.
- El proxy de entrada (Apache de Webuzo, Caddy o Nginx) debe enviar `X-Forwarded-For` y mantener la cabecera `Host` original. Las configuraciones de la sección 6 ya lo hacen.

### 5.3 `.env` de la raíz (solo producción)

Lo usa `compose.prod.yml`. Ver comentarios en [`.env.example`](../.env.example).

## 6. Instalación en producción

Hay dos caminos según tu servidor:

- **Servidor limpio** (sin panel de hosting): secciones 6.1 a 6.6, con Caddy como proxy y HTTPS automático.
- **Servidor con Webuzo** (u otro panel que ya usa los puertos 80 y 443): secciones 6.1 a 6.4 **sin instalar Caddy**, y luego la sección [6.7](#67-servidor-con-webuzo) para publicar el dominio desde Webuzo.

### 6.1 Preparar el DNS

En el proveedor de tu dominio crea registros **A** apuntando a la IP del servidor:

| Nombre | Tipo | Valor |
| --- | --- | --- |
| `mitienda.cl` | A | IP del servidor |
| `www.mitienda.cl` | A | IP del servidor |
| `api.mitienda.cl` | A | IP del servidor |

### 6.2 Preparar el servidor

```bash
# como root, la primera vez
adduser flux && usermod -aG sudo flux
apt update && apt upgrade -y
apt install -y git ufw fail2ban
ufw allow OpenSSH && ufw allow 80 && ufw allow 443 && ufw enable

# Docker (método oficial)
curl -fsSL https://get.docker.com | sh
usermod -aG docker flux

# Caddy: SOLO en un servidor sin Webuzo ni otro panel (proxy con HTTPS automático)
apt install -y debian-keyring debian-archive-keyring apt-transport-https curl
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' > /etc/apt/sources.list.d/caddy-stable.list
apt update && apt install -y caddy
```

Desactiva el ingreso por contraseña en SSH y usa llaves (`PasswordAuthentication no` en `/etc/ssh/sshd_config`).

### 6.3 Descargar el código e instalar

```bash
su - flux
git clone https://github.com/Jose-Garrido-Dev/flux-ecommerce.git tienda
cd tienda
git checkout v1.0.0        # una versión publicada (git tag --list); ver docs/VERSIONES.md
./infra/scripts/instalar.sh
```

El **instalador guiado** (Fase 15) pregunta el nombre de la tienda, los dominios, el primer usuario del panel y el correo SMTP, y hace todo lo demás: revisa Docker, disco, memoria y puertos; crea `.env` y `backend/.env` con claves al azar (permisos 600); construye las imágenes; genera la `APP_KEY`; hace el primer despliegue; carga los datos base; deja el nombre y el correo de la tienda en el panel y crea el usuario. Al final muestra (y guarda en `instalacion-pasos-siguientes.txt`) el Caddyfile con tus dominios, las líneas del cron y lo que falta. Se niega a correr si la carpeta ya tiene una tienda instalada.

Las opciones para usarlo sin preguntas están en `./infra/scripts/instalar.sh --ayuda`. Es el mismo instalador que usa GitHub Actions en cada cambio del código, así que la instalación está probada de punta a punta en una máquina limpia.

**Instalación a mano (sin el instalador).** Solo si necesitas controlar cada paso:

```bash
cp .env.example .env                        # variables de compose (claves largas)
cp backend/.env.production.example backend/.env
nano .env backend/.env                      # completar todo lo marcado CAMBIAR
docker compose -f compose.prod.yml --env-file .env build
docker compose -f compose.prod.yml --env-file .env run --rm app php artisan key:generate --show
# copia el valor mostrado en APP_KEY de backend/.env
```

Para generar claves largas: `openssl rand -base64 48`. `REVALIDATE_SECRET` (raíz) y `FLUX_REVALIDATE_SECRET` (backend) deben ser iguales, y lo mismo `DB_PASSWORD` en los dos archivos.

### 6.4 Primer despliegue (solo instalación a mano)

```bash
./infra/scripts/deploy.sh
docker compose -f compose.prod.yml --env-file .env exec app php artisan db:seed --force
docker compose -f compose.prod.yml --env-file .env exec app php artisan flux:instalar --tienda="Mi Tienda" --correo-contacto=ventas@mitienda.cl
docker compose -f compose.prod.yml --env-file .env exec app php artisan flux:admin
```

`db:seed` en producción carga **solo datos reales** (regiones, roles, módulos). Nunca carga productos ni pedidos de ejemplo.

### 6.5 Configurar Caddy (HTTPS) — solo servidor sin panel

`/etc/caddy/Caddyfile`:

```caddy
mitienda.cl {
    redir https://www.mitienda.cl{uri} permanent
}

www.mitienda.cl {
    encode zstd gzip
    reverse_proxy 127.0.0.1:3000
}

api.mitienda.cl {
    encode zstd gzip
    reverse_proxy 127.0.0.1:8000
}
```

```bash
sudo systemctl reload caddy
```

Caddy obtiene y renueva los certificados automáticamente.

### 6.6 Verificar

- <https://api.mitienda.cl/api/health/ready> debe responder `"status":"ok"`.
- <https://api.mitienda.cl/admin> muestra el ingreso al panel.
- <https://www.mitienda.cl> muestra la tienda.
- <https://www.mitienda.cl/catalogo> muestra el catálogo (vacío hasta que cargues productos).

**Imágenes del catálogo:** se guardan en el disco del servidor (volumen `storage`). Nginx las publica en `https://api.mitienda.cl/storage/...` y la tienda las entrega optimizadas (AVIF/WebP, tamaño según pantalla) en `https://www.mitienda.cl/media/...`. No se necesita S3 ni CDN.

### 6.7 Servidor con Webuzo

Si la VPS ya tiene Webuzo con otros sitios y MySQL, Flux convive sin problemas:

- **PostgreSQL** corre dentro de su contenedor Docker, no se instala en el sistema y **no abre ningún puerto** hacia afuera. No toca el MySQL de Webuzo ni tus otros proyectos.
- **La tienda y el backend** escuchan solo en `127.0.0.1:3000` y `127.0.0.1:8000` (no accesibles desde internet).
- **Webuzo** sigue siendo dueño de los puertos 80 y 443 y del certificado HTTPS; se configura para reenviar (proxy) el dominio a esos puertos internos.

> Esta sección se escribió a partir de la documentación oficial de Webuzo y **todavía no se ha probado en un servidor real**. Los nombres de menú pueden variar según la versión de Webuzo. Si algo no coincide, avísalo para corregir la guía.

**Paso 1: recursos.** Revisa la memoria libre con `free -h`. Flux usa alrededor de 1 a 1,5 GB (PostgreSQL, PHP, worker, scheduler y Next.js). Con menos de 2 GB libres conviene ampliar la VPS.

**Paso 2: puertos libres.** Comprueba que nada use los puertos 3000 y 8000:

```bash
sudo ss -ltnp | grep -E ':(3000|8000)\b' || echo "libres"
```

Si están ocupados, cambia `STOREFRONT_PORT` y `BACKEND_PORT` en el `.env` de la raíz.

**Paso 3: instalar Docker y Flux.** Sigue las secciones 6.2 (sin la parte de Caddy ni `ufw`, porque Webuzo ya administra el firewall), 6.3 y 6.4.

**Paso 4: agregar los dominios en Webuzo.** En el panel de Webuzo agrega el dominio de la tienda (por ejemplo `mitienda.cl` con `www`) y el subdominio del backend (`api.mitienda.cl`). Los registros DNS de la sección 6.1 deben apuntar a la IP de la VPS.

**Paso 5: certificado HTTPS.** En el panel de usuario de Webuzo: **SSL → Automatic SSL**, y pulsa **install** en la fila de cada dominio. Webuzo emite y renueva el certificado.

**Paso 6: reenviar el dominio a Flux (proxy).** Webuzo permite agregar configuración propia por dominio. Primero averigua qué servidor web usa tu Webuzo (Apache, Nginx u OpenLiteSpeed); se ve en el panel de administración, en la configuración del servidor web. Luego crea un archivo por dominio (las carpetas se crean a mano si no existen):

*Si usa Apache* (`/var/webuzo-data/apache2/custom/domains/www.mitienda.cl.conf`):

```apache
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:3000/
ProxyPassReverse / http://127.0.0.1:3000/
RequestHeader set X-Forwarded-Proto "https"
```

y `/var/webuzo-data/apache2/custom/domains/api.mitienda.cl.conf` igual, pero con el puerto `8000`.

*Si usa Nginx* (`/var/webuzo-data/nginx/custom/domains/www.mitienda.cl.conf`):

```nginx
location / {
    proxy_pass http://127.0.0.1:3000;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto https;
}
```

y el de `api.mitienda.cl` con el puerto `8000` y además `client_max_body_size 25M;` para permitir subir imágenes.

Después reinicia el servidor web desde el panel de Webuzo. En Apache, el módulo `mod_proxy` debe estar activo (si no lo está, el soporte de tu VPS o Webuzo lo puede habilitar).

**Paso 7: verificar.** Las mismas comprobaciones de la sección 6.6.

**Paso 8: respaldos.** Los respaldos de Webuzo cubren tus otros sitios, pero **no** la base PostgreSQL de Flux, que vive en Docker. Programa `infra/scripts/backup.sh` con cron (sección 7.2) y copia los respaldos fuera de la VPS.

## 7. Operación diaria

### 7.1 Colas y tareas programadas

En producción ya corren como servicios (`worker` y `scheduler`) y se reinician solos. Para revisarlos:

```bash
docker compose -f compose.prod.yml --env-file .env ps
docker compose -f compose.prod.yml --env-file .env logs -f worker scheduler
```

El panel muestra una alerta y llega un correo si el worker o el scheduler dejan de reportar actividad (sección 7.5).

**Reservas de stock.** El scheduler ejecuta cada minuto `inventory:expire-reservations`, que libera las reservas de carritos y pagos que vencieron. Si el scheduler no corre, ese stock queda apartado y no se puede vender: la tarjeta *Reservas vencidas sin liberar* del panel lo avisa. En desarrollo sin Docker, ábrelo en otra terminal con `php artisan schedule:work`, o libera a mano con `php artisan inventory:expire-reservations`.

**Pedidos por transferencia sin pagar.** Cada minuto el scheduler ejecuta `orders:expire-unpaid`: anula los pedidos cuyo plazo de pago venció (48 horas por defecto, se cambia en *Configuración → Pagos*) y devuelve su stock a la venta. Sin scheduler, esos productos siguen apartados.

**Pagos con Webpay pendientes.** El mismo comando `orders:expire-unpaid` consulta primero a Transbank los pagos que quedaron sin respuesta (el cliente pagó y cerró el navegador antes de volver a la tienda) y los confirma o los da por no completados. Sin scheduler, esos pedidos quedan pendientes hasta que alguien pulse *Consultar en Webpay* en el pedido.

**Correos de la tienda.** Todos los correos (pedido, pago, cancelación, reembolso, despachos, devoluciones y cuenta del cliente) se envían por la cola. Cada uno queda en *Correos → Historial* con su estado: si fallan, la cola los reintenta al minuto y a los 5 minutos; después de 3 intentos quedan como *Falló* y se pueden reenviar desde ahí. Si quedan en *En cola*, el worker no está corriendo.

**Campañas y correos automáticos (Fase 10).** El scheduler ejecuta cada minuto `marketing:send-due-campaigns` (inicia las campañas programadas) y cada 10 minutos `marketing:run-automations` (bienvenida, carrito abandonado y después de la compra). Las campañas salen por el worker en lotes de 50 cada 30 segundos (unas 6.000 por hora). Sin scheduler no salen las programadas; sin worker quedan *En cola*. Para probar a mano: `php artisan marketing:send-due-campaigns` y `php artisan marketing:run-automations`.

**Importaciones de productos.** Las importaciones de CSV o Excel corren en el worker de colas. Si una importación se queda en "En cola" más de un minuto, el worker no está corriendo. En desarrollo sin Docker, ábrelo en otra terminal con `php artisan queue:work`.

Una importación grande puede tardar hasta 15 minutos. Por eso `DB_QUEUE_RETRY_AFTER` (en `backend/.env`) debe ser mayor que eso: el valor por defecto es `960` segundos. Si lo bajas, el worker podría repetir una importación que todavía está en curso.

**Informes exportados (Fase 11).** *Inteligencia → Informes → Exportar* genera el Excel, CSV o PDF en el worker de colas y lo guarda en `backend/storage/app/private/reports` (disco del servidor, no se publica). Si un informe se queda *En cola*, el worker no está corriendo. Los archivos no se borran solos: si ocupan mucho espacio, puedes eliminar los antiguos de esa carpeta.

### 7.2 Respaldos

Programa un respaldo diario a las 03:00 con `crontab -e` (usuario `flux`):

```cron
0 3 * * * cd /home/flux/tienda && ./infra/scripts/backup.sh >> backups/backup.log 2>&1
```

Cada respaldo queda en `backups/AAAAMMDD-HHMMSS/` con:

| Archivo | Contenido |
|---|---|
| `db.dump` | Base de datos completa (PostgreSQL). |
| `storage.tar.gz` | Archivos subidos: imágenes, informes exportados, importaciones. |
| `configuracion.tar.gz` | `.env` y `backend/.env`, incluida la `APP_KEY`. |
| `SHA256SUMS` | Sumas para comprobar que nada se dañó al copiarlo. |

El script comprueba que la base se pueda leer, conserva los últimos 14 (cámbialo con `FLUX_BACKUP_KEEP=30`) y registra el resultado en la tienda.

**Por qué se respalda la configuración.** Las claves de las pasarelas de pago, de los couriers, de la IA y la verificación en dos pasos del panel se guardan cifradas con la `APP_KEY`. Un respaldo de la base sin esa clave no sirve: esos datos no se pueden leer. Por eso el respaldo la incluye.

> **Cuida la carpeta `backups/`: contiene las claves de la tienda.** El script la deja con permisos solo para el dueño (`700`). Cuando la copies fuera del servidor, guárdala en un lugar privado (tu computador, un disco externo u otro servidor tuyo), nunca en una carpeta compartida o pública.

**Copia fuera del servidor.** Un respaldo que solo vive en el mismo servidor se pierde junto con él. Sin contratar servicios externos, bájalo a tu computador o a otro servidor tuyo, por ejemplo cada mañana:

```bash
# desde tu computador (o desde otro servidor)
rsync -a --delete flux@IP-DEL-SERVIDOR:/home/flux/tienda/backups/ ~/respaldos-tienda/
```

**Avisos.** Si un respaldo falla, o pasan más de 26 horas sin uno exitoso (`FLUX_BACKUP_MAX_HOURS`), el escritorio del panel muestra la alerta y llega un correo a los usuarios con permiso de sistema (sección 7.5).

### 7.3 Restaurar un respaldo

**En el mismo servidor** (por ejemplo, después de un error que borró datos):

```bash
./infra/scripts/restore.sh backups/20261119-030000
```

Pide escribir `RESTAURAR`, detiene la tienda, reemplaza la base y los archivos subidos, aplica migraciones pendientes y vuelve a levantar todo. Si la `APP_KEY` del servidor no es la del respaldo, avisa antes de seguir.

**En un servidor nuevo** (el servidor anterior se perdió o cambias de proveedor). Este procedimiento se prueba automáticamente en cada cambio del código (GitHub Actions, job *Docker*): instala, respalda, borra todo y restaura en una copia limpia, y comprueba que las cuentas, las claves cifradas y los archivos vuelvan intactos.

1. Prepara el servidor y descarga el código (secciones 6.2 y 6.3, **sin** crear los `.env`).
2. Copia la carpeta del respaldo a `backups/` dentro del proyecto.
3. Recupera la configuración del respaldo (trae la `APP_KEY` correcta):
   ```bash
   tar -xzf backups/20261119-030000/configuracion.tar.gz && chmod 600 .env backend/.env
   ```
   Si el dominio o la IP cambiaron, ajusta `APP_URL`, `FLUX_STOREFRONT_URL` y `NEXT_PUBLIC_SITE_URL` ahora.
4. Instala: `./infra/scripts/deploy.sh` (crea una base vacía).
5. Restaura: `./infra/scripts/restore.sh backups/20261119-030000`
6. Verifica (sección 6.6) y entra al panel con tu usuario de siempre.

Opciones de `restore.sh`: `--si` no pide confirmación (para scripts) y `--con-configuracion` también reemplaza `.env` y `backend/.env` por los del respaldo (guarda los actuales como `.env.antes-de-restaurar`).

**Prueba una restauración al menos una vez al mes**, idealmente en otra máquina con Docker siguiendo los pasos de arriba.

### 7.4 Actualizar a una nueva versión (sin cortes)

```bash
git fetch --tags
git checkout v1.1.0          # la versión nueva; lee antes su sección en CHANGELOG.md
./infra/scripts/deploy.sh
```

Antes de empezar, `deploy.sh` muestra de qué versión a cuál se actualiza, **se detiene si la versión es anterior a la instalada** (bajar de versión con la base ya migrada puede romper datos) o si es un cambio de versión mayor (que puede pedir pasos manuales), y avisa si alguien editó el código del núcleo en ese servidor. La política completa está en [VERSIONES.md](VERSIONES.md).

`deploy.sh` respalda primero, construye las imágenes nuevas, aplica las migraciones y cambia el backend y la tienda **sin cortar las visitas**:

1. Levanta un contenedor nuevo junto al antiguo.
2. Espera a que el nuevo responda sano (Docker lo revisa cada 5 segundos).
3. Nginx empieza a repartir las visitas entre ambos; si uno no responde, reintenta en el otro.
4. Apaga el antiguo: termina las peticiones en curso antes de salir.

Si el contenedor nuevo no queda sano, se descarta y **sigue atendiendo la versión anterior**. El worker y el scheduler se reinician al final: terminan la tarea en curso y las demás esperan en la cola, sin perderse.

Esto también se prueba en cada cambio del código: mientras corre una actualización, un script visita sin parar la tienda, la API y el panel, y el job falla si alguna respuesta no es correcta. En una prueba con contenedores de ensayo, el método anterior (recrear los contenedores) dejó 10 de 366 visitas con error 502; el nuevo, 0 de 1.639 en tres cambios seguidos.

**Para quien programa nuevas versiones.** Durante unos segundos conviven la versión antigua y la nueva sobre la misma base, y las migraciones corren antes del cambio. Por eso una migración debe ser compatible con la versión anterior: agregar tablas o columnas (con valor por defecto o que acepten vacío) está bien; borrar o renombrar una columna se hace en dos versiones (primero dejar de usarla, después borrarla).

**Primera actualización desde una versión anterior a la Fase 14.** La tienda ahora se publica a través de Nginx (el puerto 3000 lo abre el contenedor `web`). Esa primera vez hay un corte de pocos segundos mientras el puerto pasa de un contenedor al otro; las siguientes ya son sin cortes.

**Si algo sale mal después de actualizar:** restaura el respaldo que `deploy.sh` hizo antes de empezar (sección 7.3), vuelve al código anterior con `git checkout v1.0.0` y despliega con `FLUX_PERMITIR_VERSION_ANTERIOR=1 ./infra/scripts/deploy.sh`. El orden importa: primero la base, después el código.

**Avisos de seguridad de las dependencias.** Antes de publicar una versión nueva, revisa que no haya paquetes con fallas conocidas (los dos deben decir 0):

```bash
cd backend && composer audit
cd ../storefront && npm audit --omit=dev
```

### 7.5 Monitoreo y avisos

La tienda se vigila a sí misma, sin servicios externos. Cada 5 minutos el scheduler ejecuta `flux:monitorear`, que revisa:

| Revisión | Avisa cuando |
|---|---|
| Worker y scheduler | No reportan actividad hace más de 3 minutos. |
| Respaldos | El último falló, nunca se ha hecho uno o el último exitoso tiene más de 26 horas. |
| Disco | Queda menos de 10 % o menos de 2 GB libres. |
| Cola de tareas | Hay tareas esperando hace más de 10 minutos. |
| Tareas fallidas | Falló alguna en las últimas 24 horas. |

Cada problema aparece en el **escritorio del panel** (para usuarios con permiso de sistema) y llega por **correo** a esos mismos usuarios y a `FLUX_ALERT_EMAIL` si lo configuras. El mismo aviso no se repite más de una vez cada 6 horas mientras siga sin resolverse. El correo se envía al instante, sin pasar por la cola, para que llegue aunque el worker esté detenido.

Para revisar a mano: `docker compose -f compose.prod.yml --env-file .env exec app php artisan flux:monitorear --sin-correo`

**Recomendado: una segunda revisión desde el cron del servidor.** Si el contenedor del scheduler se detiene, el monitoreo interno también se detiene. Agrega esta línea al `crontab -e` del usuario `flux` (junto a la del respaldo) para que el aviso salga igual:

```cron
*/15 * * * * cd /home/flux/tienda && docker compose -f compose.prod.yml --env-file .env exec -T app php artisan flux:monitorear >> backups/monitoreo.log 2>&1
```

Variables en `backend/.env` (todas opcionales): `FLUX_ALERT_EMAIL`, `FLUX_ALERT_REPEAT_HOURS` (6), `FLUX_BACKUP_MAX_HOURS` (26), `FLUX_DISK_MIN_FREE_PERCENT` (10), `FLUX_DISK_MIN_FREE_GB` (2) y `FLUX_QUEUE_MAX_WAIT_MINUTES` (10).

**Si el servidor entero se cae**, no puede avisar por sí mismo. Como complemento opcional, cualquier monitor de disponibilidad (gratuito o el que ya uses) puede revisar `https://api.mitienda.cl/api/health/ready` cada pocos minutos: responde `"status":"ok"` cuando la base, la caché, el worker y el scheduler están bien, y un código 503 si la base o la caché fallan.

**Registros del servidor:** `docker compose -f compose.prod.yml --env-file .env logs -f app worker scheduler` (los del backend también quedan en el volumen `storage`, en `logs/laravel.log`).

### 7.6 Rendimiento

La tienda se somete a una prueba de carga en cada cambio del código (GitHub Actions, job *Prueba de carga y escaneo OWASP ZAP*). Las metas, los resultados y cómo repetirla en tu servidor están en [docs/rendimiento/prueba-de-carga.md](rendimiento/prueba-de-carga.md).

El backend atiende hasta 12 consultas a la vez (`PHP_FPM_MAX_CHILDREN` en el `.env` de la raíz). Si la VPS tiene poca memoria libre, bájalo a 8; si tiene memoria de sobra y mucho tráfico, puedes subirlo. El cambio se aplica con `./infra/scripts/deploy.sh`.

## 8. Servicios externos

Ninguna integración se considera operativa hasta que se prueba con credenciales reales de prueba (sandbox). El panel mostrará cada una como **No verificada** hasta entonces.

| Servicio | Para qué | Qué conseguir | Dónde se configurará | Estado |
| --- | --- | --- | --- | --- |
| Transbank Webpay Plus | Pago con tarjetas | Código de comercio y API Key secret (Transbank entrega credenciales de integración públicas para pruebas y las de producción tras el proceso de afiliación) | Panel → Configuración → Pagos | Disponible (Fase 6). Verificada en el ambiente de integración: ver sección 8.2 |
| Mercado Pago | Pagos | Access token y public key de una cuenta de vendedor; usuarios de prueba | Panel → Configuración → Pagos | Pendiente: requiere una cuenta de prueba propia. No verificada |
| Flow | Pagos | API Key y Secret Key (sandbox en sandbox.flow.cl) | Panel → Configuración → Pagos | Pendiente: requiere una cuenta de prueba propia. No verificada |
| Khipu | Transferencia simplificada | ID de cobrador y llave secreta | Panel → Configuración → Pagos | Pendiente: requiere una cuenta de prueba propia. No verificada |
| Transferencia bancaria | Pago manual | Datos de la cuenta bancaria de la empresa | Panel → Configuración → Pagos | Disponible (Fase 5). No usa servicios externos: el pago se confirma a mano en el panel |
| Chilexpress / Starken / Blue Express | Cotizar, generar etiquetas y tracking | Contrato comercial y credenciales de API con cada courier | Panel → Logística → Couriers | Modo manual disponible (Fase 7): tarifas propias por zona y peso, número de seguimiento ingresado a mano y enlace al sitio del courier. Conexión por API: No verificada (faltan credenciales de prueba). Ver sección 8.3 |
| Correo transaccional | Pedidos, pagos, despachos, devoluciones y cuenta del cliente | Cuenta SMTP (la de tu hosting sirve) o un proveedor (Resend, Postmark, Amazon SES, Brevo) y registros SPF, DKIM y DMARC en el DNS | Servidor en `backend/.env`; textos en *Correos → Plantillas* | Configurable vía `.env`; textos editables y prueba de envío desde el panel |
| Proveedor de IA | Asistente de compradores, textos, SEO y lectura del análisis comercial | Clave de API de Anthropic (Claude), de OpenAI u otro servicio compatible, o un Ollama propio en la VPS (sin servicio externo) | Panel → Inteligencia → Configuración de IA | Disponible (Fase 12), apagado por defecto. **No verificada** hasta que pulses *Probar conexión* con tu clave. Ver sección 8.4 |
| Facturación electrónica SII | Boletas y facturas | Proveedor certificado (Bsale, OpenFactura, Nubox, etc.) | Interfaz preparada | Fuera de alcance inicial |

Los pasos exactos de cada integración se documentarán en `docs/integraciones/` cuando se implementen y verifiquen.

### 8.1 Correo: registros DNS obligatorios

Para que los correos no lleguen a spam, el proveedor de correo te dará valores para:

- **SPF** (registro TXT en `mitienda.cl`)
- **DKIM** (uno o más registros TXT o CNAME)
- **DMARC** (TXT en `_dmarc.mitienda.cl`, por ejemplo `v=DMARC1; p=quarantine; rua=mailto:dmarc@mitienda.cl`)

### 8.2 Webpay Plus (Transbank)

No hay que instalar nada: Flux habla directo con la API REST de Transbank (v1.2) desde el servidor.

**Requisitos del servidor**
- Salida a internet por HTTPS hacia `webpay3gint.transbank.cl` (integración) y `webpay3g.transbank.cl` (producción).
- `APP_URL` en `backend/.env` con la dirección pública del backend. Transbank devuelve al cliente a `APP_URL/api/pagos/webpay_plus/retorno`; en producción debe ser HTTPS.
- `FLUX_STOREFRONT_URL` con la dirección pública de la tienda: después de confirmar el pago, el cliente llega a `/pedido/...` en la tienda.
- El scheduler corriendo (sección 7.1) para recuperar pagos sin regreso.

**Probar en el ambiente de integración (sin cobrar)**
1. Panel → *Configuración → Pagos* → **Cargar credenciales de prueba** y **Probar conexión con Webpay**. O desde el servidor:
   ```bash
   docker compose -f compose.prod.yml --env-file .env exec app php artisan payments:verify webpay_plus --integration --enable
   ```
2. Compra en la tienda y paga con las tarjetas de prueba públicas de Transbank:
   - Aprobada: Visa `4051 8856 0044 6623`, CVV `123`, cualquier fecha futura.
   - Rechazada: Mastercard `5186 0595 5959 0568`, CVV `123`.
   - En el simulador del banco: RUT `11.111.111-1`, clave `123`, y elige *Aceptar* o *Rechazar*.

**Pasar a producción:** ver el manual *Medios de pago* del panel (afiliación, validación con Transbank, credenciales de producción y nueva prueba de conexión).

**Prueba automática real.** El flujo `.github/workflows/pasarelas.yml` corre en GitHub Actions contra el ambiente de integración: compra, pago rechazado, reintento aprobado, anulación, regreso duplicado y reembolso parcial. Deja capturas y un resumen como artefacto *evidencia-webpay*. Corre cuando cambia el código de pagos, cada lunes y a pedido (*Actions → Pasarelas (prueba real) → Run workflow*).

### 8.3 Envíos y couriers

No hay que instalar nada. Los envíos funcionan sin servicios externos:

1. **Logística → Zonas de envío**: agrupa regiones y comunas que cobran lo mismo (ej.: "Santiago urbano" y "Regiones").
2. **Logística → Métodos de envío**: crea un método *Tarifas por zona y peso* con su tabla de precios por zona y rango de peso, o *Tarifa fija*. Opcional: factor volumétrico, peso máximo, envío gratis desde un monto, cadena de frío. Activa *Retiro en tienda* si tienes local.
3. **Catálogo → Productos**: carga el peso (y las medidas si usas factor volumétrico) de cada variante. Sin peso cuentan como 0 kg.
4. **Logística → Couriers**: marca con cuáles trabajas y pega el enlace de seguimiento de su sitio con `{numero}` donde va el número.
5. **Logística → Simulador de tarifas**: comprueba qué ve el cliente para una comuna y un paquete.

Después, en cada pedido pagado: **Crear despacho** → número de seguimiento → **Cambiar estado** a *Despachado* (el cliente recibe un correo con el enlace). La página pública `/seguimiento/<enlace>` muestra el avance sin datos personales.

**Conexión por API con los couriers.** Cotizar en línea, generar etiquetas y leer el seguimiento automáticamente necesita las credenciales de prueba de cada courier (requieren contrato de empresa). Hasta que exista una prueba real, el panel muestra la conexión como **No verificada** y la tienda usa las tarifas propias. Cuando tengas las credenciales, guárdalas como secretos de GitHub Actions (no por chat) para implementar y probar la conexión.

### 8.4 Inteligencia artificial (Fase 12)

La IA es **opcional y parte apagada**. Sin activarla la tienda funciona completa; el análisis comercial y la revisión SEO tampoco la necesitan.

**Opción A: Claude (Anthropic), recomendada**
1. Crea una cuenta en la consola de Anthropic (platform.claude.com), carga saldo y crea una clave de API. Fija también un límite de gasto allá.
2. Panel → *Inteligencia → Configuración de IA*: proveedor *Claude (Anthropic)*, modelo `claude-opus-5-6` (el más capaz) o `claude-haiku-5-5` (el más económico), pega la clave, copia los precios por millón de tokens de la página de precios de Anthropic, el valor del dólar y un presupuesto mensual en pesos.
3. Guarda y pulsa **Probar conexión**. Debe quedar *Verificada*.

**Opción B: un modelo propio en tu VPS (Ollama), sin servicio externo**
```bash
docker run -d --name ollama --restart unless-stopped --network flux_default -v ollama:/root/.ollama ollama/ollama
docker exec ollama ollama pull qwen2.5:7b
```
En el panel: proveedor *Compatible con OpenAI*, dirección `http://ollama:11434/v1`, modelo `qwen2.5:7b`, sin clave y precios en 0. Necesita al menos 8 GB de RAM libres y responde lento sin GPU: sirve para textos del panel, pero para el asistente de la tienda conviene la opción A. *No verificada en un servidor real.*

**Opción C: OpenAI u otro compatible**: proveedor *Compatible con OpenAI*, dirección `https://api.openai.com/v1` (o la del servicio), modelo y clave.

**Servidor**
- Salida HTTPS hacia `api.anthropic.com` (opción A) o el servicio elegido.
- `FLUX_AI_TIMEOUT` en `backend/.env`: segundos máximos por llamada (60 por defecto).
- El scheduler ejecuta cada noche a las 03:30 `ai:purge`: borra conversaciones del asistente sin actividad por más días que los configurados (90 por defecto) y el historial de uso de más de 13 meses.

**Seguridad.** La clave se guarda cifrada con `APP_KEY` y nunca vuelve a mostrarse. El asistente de la tienda solo consulta datos (productos, stock, envíos, políticas y el pedido del propio cliente): no puede crear pedidos, cambiar precios ni aplicar descuentos. Las sugerencias de textos nunca se guardan sin que alguien las revise y aplique. El presupuesto mensual detiene toda la IA al alcanzarse.

### 8.5 Servicios opcionales (no necesarios para empezar)

Por defecto Flux no usa ninguno de estos servicios. Solo valen la pena en tiendas con mucho tráfico o catálogos muy grandes, y los tres **pueden correr en tu misma VPS** sin contratar nada:

| Servicio | Cuándo considerarlo | Cómo activarlo |
| --- | --- | --- |
| Redis | Muchos pedidos por minuto o colas lentas | `docker compose ... --profile redis up -d` y en `backend/.env`: `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`, `REDIS_HOST=redis` |
| Meilisearch | Catálogos de miles de productos con búsqueda tolerante a errores | `--profile search` y `SCOUT_DRIVER=meilisearch` con su clave (disponible desde la fase de catálogo) |
| S3, Cloudflare R2 o MinIO | Muchas imágenes o varios servidores | `FILESYSTEM_DISK=s3` y variables `AWS_*`. MinIO puede correr en la misma VPS |

## 9. Primer ingreso al panel

1. Entra a `/admin` con el usuario creado por el instalador (o por `php artisan flux:admin`).
2. Configura la verificación en dos pasos: el panel la pide a los usuarios con permisos de finanzas, pagos, configuración o usuarios.
3. Completa **Configuración → Datos del negocio** y **Configuración → Marca** (logo, logo para modo oscuro, ícono y color del panel; ver el manual de la pantalla).
4. Revisa el **Tablero de avance** (Sistema → Módulos) para ver qué está disponible.

### 9.1 Barra de anuncios, titular y redes de la tienda

En **Configuración → Datos del negocio**:

- **Frase breve**: es el titular grande de la portada.
- **Barra de anuncios**: mensajes que corren en la franja superior de la tienda. Separa cada mensaje con `|`, por ejemplo `Despacho a todo Chile | Precios con IVA incluido`. Vacío = sin barra.
- **Instagram / Facebook / TikTok**: aparecen en el pie de página solo los que completes.

Los cambios se ven en la tienda en hasta 5 minutos (o al instante si la revalidación está configurada).

### 9.2 Tipografía y colores de la tienda

- La tipografía (Mona Sans, licencia libre OFL) está dentro del proyecto en `storefront/src/app/fonts` y la sirve el propio servidor: no se usa Google Fonts ni otro servicio externo.
- Desde la Fase 9 el tema se elige en **Contenido → Temas**: Estudio (el de siempre), Lapislázuli, Minimalista, Fashion, Streetwear, Tecnología, Lujo y Hogar, cada uno con modo oscuro. Ahí también se ajustan el color principal y el del titular de la portada; al guardar se revisa que el texto se lea bien (contraste 4,5 a 1). Los temas con serifa usan fuentes del sistema del cliente: no se descarga nada de servicios externos.
- Las variables al inicio de `storefront/src/app/globals.css` son el tema por defecto y el respaldo si la API no responde.

### 9.3 Cargar el catálogo

Orden recomendado la primera vez:

1. **Catálogo → Atributos**: crea Color, Talla y las demás opciones. Marca "Se usa para variantes" en las que el cliente elige al comprar.
2. **Catálogo → Categorías** y **Catálogo → Marcas**.
3. **Catálogo → Productos → Nuevo producto**. Después de guardar aparecen las pestañas *Variantes* (con **Generar combinaciones**), *Imágenes* y *Relacionados*.
4. Para cargar muchos productos usa **Catálogo → Importar productos**:
   - Descarga la plantilla Excel. Trae una hoja de instrucciones con cada columna.
   - Completa una fila por variante. Las columnas obligatorias son `sku`, `nombre` y `precio`.
   - Sube el archivo y revisa el análisis. Hasta ese paso no se cambia nada del catálogo.
   - Confirma la importación. Al terminar puedes descargar el CSV con los errores de cada fila.
   - Para actualizar precios en masa: exporta desde el listado de productos, edita el archivo en Excel y vuelve a importarlo. Las celdas vacías no borran los datos que ya existen.

5. **Inventario → Bodegas**: cambia el nombre y la dirección de la *Bodega principal* que viene creada, y agrega otras si tienes más de una (por ejemplo, una tienda física).
6. **Configuración → Inventario**: duración de la reserva (30 minutos por defecto) y si los productos nuevos controlan stock.
7. Carga el stock: en el formulario de producto (*Stock inicial*), con la columna `stock` de la importación, o en **Inventario → Existencias → Registrar movimiento**. Cada cambio queda en *Inventario → Movimientos*.

8. **Configuración → Pagos**: activa *Transferencia bancaria* y completa banco, tipo y número de cuenta, titular, RUT y correo para comprobantes. Sin esto el checkout muestra que no hay medios de pago activos.
9. **Logística → Métodos de envío**: crea al menos uno. *Tarifa fija* cobra un monto (opcionalmente gratis desde cierto subtotal) en todas las regiones o solo en las que elijas. *Retiro en tienda* viene creado e inactivo: actívalo si corresponde y completa la dirección en *Datos del negocio*.
10. **Comunas**: la tienda trae las 16 regiones. Las comunas se cargan desde el listado oficial de códigos territoriales (CUT) de la SUBDERE, para no inventar datos. Mientras no se carguen, el cliente escribe la comuna a mano.

    ```bash
    # Descarga el CSV oficial de comunas (CUT) y deja dos columnas: codigo,nombre
    # Ejemplo de filas:  13101,Santiago   05101,Valparaíso
    docker compose exec app php artisan geo:import-communes /ruta/comunas.csv --dry-run   # revisa sin guardar
    docker compose exec app php artisan geo:import-communes /ruta/comunas.csv
    ```

    Los dos primeros dígitos del código indican la región. Cuando las comunas están cargadas, el checkout muestra una lista y rechaza comunas que no pertenezcan a la región elegida.

**Cómo se vende (Fase 5).** El cliente compra como invitado o con cuenta. Al confirmar el pedido se reserva el stock por el plazo de pago y se le muestran los datos de la transferencia (también le llegan por correo, con un enlace privado de seguimiento). Cuando el dinero llegue a tu cuenta, entra a **Ventas → Pedidos**, abre el pedido y usa **Confirmar pago** con el monto y el número de la transferencia: el stock se descuenta y el cliente recibe el aviso. Si no paga a tiempo, el pedido se anula solo.

Al actualizar desde la Fase 3: los productos que ya existían quedan con **Controlar stock apagado** (se siguen vendiendo sin límite, como antes). Actívalo por producto en la pestaña *Inventario*, o importa un archivo con las columnas `sku` y `stock` (al informar stock se activa solo).

Las imágenes se guardan en el disco del servidor, en `backend/storage/app/public/catalog`. Cada imagen se reduce a 2400 px como máximo y se le genera una miniatura. Inclúyelas en los respaldos (sección 7.2). Cada pantalla del panel tiene su botón **Manual de uso**.

### 9.4 Correos y devoluciones

1. **Correos → Plantillas**: revisa el asunto, el título y el texto inicial de los 16 correos. Usa **Vista previa** y **Enviarme una prueba** para comprobar que tu servidor SMTP funciona (si falla, el mensaje dice por qué).
2. **Configuración → Devoluciones**: define si los clientes piden devoluciones en línea, el plazo (10 días por defecto, desde la entrega), si ofreces cambios, y escribe las instrucciones para enviar el producto y tu política.
3. **Configuración → Datos del negocio → Correo de contacto**: ahí llegan los avisos de pedidos nuevos y de solicitudes de devolución.

El detalle de cada pantalla está en el manual del panel (botón **Manual** en cada página): *Correos* y *Devoluciones y cambios*.

### 9.5 Portada, páginas y menús (Fase 9)

1. **Contenido → Páginas → Crear portada editable**: crea un borrador con los mismos bloques de la portada fija. Cambia textos e imágenes, usa **Vista previa** y luego **Publicar**. Mientras no publiques una portada, la tienda muestra la fija.
2. Crea las páginas institucionales (Quiénes somos, Términos y condiciones, Cambios y devoluciones). Quedan en `https://tu-tienda.cl/nombre-de-la-pagina`.
3. **Contenido → Menús**: arma el menú del encabezado (si lo dejas vacío se muestran las categorías) y el del pie (por ejemplo, enlaces a las páginas institucionales).
4. **Contenido → Biblioteca**: todas las imágenes de la tienda, con carpetas, texto alternativo y *Dónde se usa*. Se guardan en `backend/storage/app/public` (inclúyelo en los respaldos).

**Cambios al instante.** Al publicar una página, guardar un menú o cambiar el tema, Laravel avisa a la tienda para que refresque su caché. Para eso necesita:
- `FLUX_STOREFRONT_INTERNAL_URL` y `FLUX_REVALIDATE_SECRET` en el `.env` del backend, y el mismo secreto en `REVALIDATE_SECRET` de la tienda (sección 5);
- el *worker* de colas funcionando (sección 7.1), porque el aviso se envía en segundo plano con 3 intentos.

Sin eso, los cambios igual aparecen solos en 5 a 10 minutos.

**Vista previa.** El botón *Vista previa* abre `/vista-previa/...` en la tienda con un enlace firmado que vence en 2 horas. Requiere que `FLUX_STOREFRONT_URL` apunte a la dirección pública de la tienda.

### 9.6 Cupones, boletín, blog y SEO (Fase 10)

1. **Marketing → Cupones** y **Marketing → Promociones**: descuentos con código o automáticos (por monto, por cantidad, por categoría/marca y "lleva X paga menos"). El carrito y el pago muestran el descuento; el pedido guarda cuánto se descontó en cada producto.
2. **Marketing → Boletín**: suscriptores con doble confirmación. Se suscriben en el pie de la tienda, al comprar o en Mi cuenta. Nadie recibe campañas sin confirmar su correo, y todos los correos llevan **Darme de baja** y la baja en un clic de Gmail y Outlook.
3. **Marketing → Campañas**: escribe el correo, **Enviar prueba** y **Programar envío**. **Marketing → Automatizaciones**: activa la bienvenida, el carrito abandonado y el correo después de la compra (vienen desactivadas).
4. **Marketing → WhatsApp**: botón flotante con tu número (enlace wa.me, sin contratar WhatsApp Business).
5. **Contenido → Blog** y **Contenido → SEO y redirecciones**. El mapa del sitio queda en `https://tu-tienda.cl/sitemap.xml` y `robots.txt` lo anuncia. Envíalo una vez en [Google Search Console](https://search.google.com/search-console) (*Sitemaps → Agregar*). `NEXT_PUBLIC_SITE_URL` debe tener tu dominio real: con él se arman las direcciones del mapa del sitio.

**Antes de enviar campañas:**
- Revisa el límite diario de envío de tu proveedor SMTP (muchos planes de hosting permiten entre 100 y 500 correos por hora). Si tu lista es más grande, usa un SMTP con más cupo; no hace falta cambiar código, solo el `.env` (sección 5.1).
- Los registros SPF, DKIM y DMARC de la sección 8.1 son obligatorios: sin ellos Gmail manda las campañas a spam o las rechaza.
- Los rebotes (correos inexistentes) **no se procesan automáticamente** (*No verificada*): depende del proveedor SMTP. Si un correo falla al enviarse queda *Fallido* en la campaña y se puede reintentar.

El detalle de cada pantalla está en los manuales del panel: *Cupones*, *Promociones automáticas*, *Boletín*, *Campañas*, *Automatizaciones*, *Botón de WhatsApp*, *Blog* y *SEO y redirecciones*.

### 9.7 Tablero, finanzas e informes (Fase 11)

1. **Inicio → Tablero**: ventas confirmadas (solo pedidos con pago confirmado; los pendientes, vencidos y anulados no cuentan), pedidos, stock, gráficos, alertas y actividad. **Personalizar** guarda por usuario qué secciones ver, en qué orden y los indicadores favoritos.
2. **Inteligencia → Comisiones y embalaje**: ingresa la comisión de Webpay según tu contrato con Transbank (porcentaje y monto fijo, sin IVA) y el costo promedio de embalaje por pedido. Ninguna pasarela informa su comisión por API: sin este paso las comisiones se calculan en cero.
3. Registra el **costo** de cada producto (pestaña *Precios*): el pedido guarda el costo del momento de la compra y el margen se calcula con él. Registra también el *Costo del courier* en cada despacho.
4. **Inteligencia → Costos operativos**: arriendo, publicidad, software y otros, sin IVA.
5. **Inteligencia → Panel financiero** e **Informes** (Excel, CSV y PDF).

Las fechas del tablero y los informes usan la zona horaria de `FLUX_DISPLAY_TIMEZONE` (por defecto `America/Santiago`). Las cifras son de gestión: no reemplazan la contabilidad ni las declaraciones al SII, y la tienda **no emite boletas ni facturas electrónicas** (queda una interfaz preparada para conectar un emisor certificado más adelante).

### 9.8 Inteligencia artificial (Fase 12)

1. Configura el proveedor como en la sección 8.4 y pulsa **Probar conexión**.
2. Marca las funciones que quieras: asistente de compradores, textos de catálogo y blog, SEO y lectura del análisis comercial.
3. Para el asistente revisa nombre, bienvenida, indicaciones y las fuentes de conocimiento (guía de tallas, envíos, cambios y preguntas frecuentes). Sin ellas el asistente dirá que la tienda no publicó esa información.
4. **Inteligencia → Centro de IA** muestra el gasto del mes, el uso y lo pendiente. **Sugerencias de IA** guarda lo propuesto para revisar. **Conversaciones del asistente** muestra quién pidió hablar con una persona: revísalo a diario, porque el asistente entrega tus datos de contacto pero no avisa por su cuenta.
5. **Inteligencia → Análisis comercial** y **Revisión SEO** funcionan sin IA.


```bash
# Backend
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint            # formato de código

# Storefront
docker compose exec storefront npm run lint
docker compose exec storefront npx tsc --noEmit
```

Cada push a GitHub ejecuta automáticamente estas verificaciones (`.github/workflows/ci.yml`), además de dos pruebas de Docker en una máquina limpia:

- **Docker (instalación de producción de punta a punta):** instala con el mismo instalador guiado de la sección 12 (`instalar.sh`, sin preguntas), revisa los permisos de los `.env`, el nombre de la tienda en la API y la versión, comprueba que no se pueda reinstalar encima, verifica la API, el panel, la tienda y que el worker y el scheduler estén vivos (`/api/health/ready` en `ok`), hace un respaldo y luego un segundo despliegue como si fuera una actualización.
- **Docker (entorno de desarrollo):** ejecuta `./infra/scripts/install-dev.sh` y verifica que la API y la tienda respondan.

Si ambas pasan, la tienda se construye y arranca en cualquier equipo con Docker, sin depender de nada instalado en la máquina.

### 10.1 Todo en español

Regla del proyecto: todo lo que ve una persona está en español, sin mezclar inglés. Eso incluye el panel, la tienda, las notificaciones, los mensajes de error y los correos. Hay tres revisiones automáticas:

- `tests/Feature/Language/SpanishOnlyAdminTest.php` abre cada pantalla del panel con datos reales y falla si encuentra texto visible en inglés. Esto atrapa, por ejemplo, etiquetas que Filament genera a partir del nombre de un campo.
- `SpanishOnlyModalsTest.php` abre los formularios de las acciones y envía formularios vacíos para revisar los mensajes de validación. `SpanishOnlyEmailsTest.php` revisa los correos y las páginas de error.
- En la CI, `packages/qa/check-spanish.mjs` revisa las páginas de la tienda ya generadas: portada, catálogo, categoría, ficha, búsqueda y 404.

La lista de palabras está en `packages/qa/palabras-ingles.json`. Si una palabra es válida en español (por ejemplo "stock"), se agrega a `permitidas`. Los textos fijos de Laravel, como los correos y las páginas de error, se traducen en `backend/lang/es.json`.

## 11. Problemas frecuentes

| Síntoma | Causa probable | Solución |
| --- | --- | --- |
| `SQLSTATE[08006] could not connect` | PostgreSQL aún no arranca o datos de conexión erróneos | `docker compose ps`; revisar `DB_*` en `backend/.env` |
| Error 500 sin detalle en producción | `APP_DEBUG=false` (correcto) | Ver `docker compose -f compose.prod.yml logs app` |
| `No application encryption key has been specified` | Falta `APP_KEY` | `php artisan key:generate` |
| Los correos no llegan en desarrollo | Es lo esperado | Revisarlos en <http://localhost:8025> |
| Los correos no llegan en producción | SMTP mal configurado o DNS sin SPF/DKIM | Revisar `MAIL_*` y el registro de errores del worker |
| El panel se ve sin estilos | Assets de Filament no publicados | `php artisan filament:assets` |
| Cambios en productos no se ven en la tienda | Revalidación de Next.js | Verificar `FLUX_REVALIDATE_SECRET` = `REVALIDATE_SECRET` |
| Permisos de archivos en `storage/` (Linux) | UID distinto entre tu usuario y el contenedor | `UID=$(id -u) GID=$(id -g) docker compose build app` |
| Puerto 5432, 3000 u 8000 ocupado | Otro servicio local | Cambiar `DB_FORWARD_PORT`, `STOREFRONT_PORT` o `BACKEND_PORT` al ejecutar compose |
| Con Webuzo, el dominio muestra la página por defecto de Webuzo | Falta el archivo de proxy del dominio o no se reinició el servidor web | Revisar el paso 6 de la sección 6.7 |
| Error 502 en la API justo después de actualizar | Nginx apuntaba a la IP antigua del contenedor `app` (corregido en la configuración incluida) o PHP aún está arrancando | Esperar unos segundos; si sigue, `docker compose -f compose.prod.yml --env-file .env restart web` |
| Con Webuzo, error 502/503 en el dominio | Los contenedores de Flux no están corriendo | `docker compose -f compose.prod.yml --env-file .env ps` |
| Un correo aparece como *Falló* en *Correos → Historial* | El servidor SMTP rechazó la conexión o el remitente | Ver el error en el historial, corregir `MAIL_*` en `backend/.env`, reiniciar el worker y pulsar **Reenviar** |
| Los correos quedan *En cola* | El worker no está corriendo | Sección 7.1 |
| El cliente no ve el botón para pedir una devolución | El pedido no está entregado, venció el plazo o las devoluciones en línea están desactivadas | El pedido muestra el motivo; *Configuración → Devoluciones* |
| La tienda muestra "Agotado" aunque hay stock | Stock reservado por carritos que no se liberan porque el scheduler no corre, o la bodega está inactiva | Revisar *Inventario → Reservas* y la sección 7.1; revisar el estado de la bodega |
| No se puede cargar stock en un producto | El rol del usuario no tiene permiso de inventario | Asignar el rol *Inventario* o *Administrador de tienda* en Usuarios |
| El checkout dice que no hay medios de pago activos | La transferencia no está activada o le faltan datos | *Configuración → Pagos* |
| El checkout no muestra métodos de despacho para una región | No hay métodos activos que cubran esa región | *Logística → Métodos de envío* |
| El carrito se vacía al recargar o la sesión del cliente no se mantiene | Cookies `Secure` en un sitio sin https, o `NEXT_PUBLIC_SITE_URL` distinta del dominio real | Revisar `NEXT_PUBLIC_SITE_URL` (sección 5.2) |
| Al agregar al carrito aparece "Solicitud no permitida" | El proxy cambia la cabecera `Host` y no coincide con el origen | Mantener el `Host` original en el proxy (`ProxyPreserveHost On` en Apache) |
| Con Webuzo, error al subir imágenes grandes | Límite de tamaño del proxy | Aumentar `client_max_body_size` (Nginx) o `LimitRequestBody` (Apache) |

## 12. Tienda nueva para un cliente

Lista para dejar funcionando una tienda Flux con la marca de otro cliente **en menos de un día**, siguiendo solo esta guía. Cada paso dice cuánto tarda en una VPS normal y qué revisar antes de pasar al siguiente. Lo que pide al cliente está en el paso 0: conviene pedirlo con anticipación, porque es lo que más demora.

| Paso | Qué | Tiempo aproximado |
| --- | --- | --- |
| 0 | Pedir al cliente los datos y archivos | (antes del día) |
| 1 | DNS | 10 min (más la propagación) |
| 2 | Preparar el servidor | 20 min |
| 3 | Instalador guiado | 20 a 30 min |
| 4 | Proxy y HTTPS | 20 min |
| 5 | Respaldos y monitoreo | 10 min |
| 6 | Marca y datos del negocio | 30 min |
| 7 | Pagos, envíos y correos | 1 a 2 h |
| 8 | Catálogo | 1 a 3 h (según el tamaño) |
| 9 | Portada, páginas y menús | 1 h |
| 10 | Cuentas del cliente y entrega | 30 min |
| 11 | Lista de revisión final | 30 min |

### Paso 0: qué pedirle al cliente

- Nombre comercial, razón social, RUT, giro, dirección y teléfono.
- Dominio (y acceso a su DNS, o que lo apunte él con la tabla de la sección 6.1).
- **Logo** en PNG con fondo transparente o en WebP (mínimo 600 px de ancho; no se aceptan SVG), una versión clara para el modo oscuro si la tiene, y un **ícono cuadrado** de 512 × 512 px.
- Color principal de la marca (código hexadecimal, por ejemplo `#0f766e`).
- Correo de la tienda y sus datos SMTP (servidor, puerto, usuario y contraseña) o acceso a su hosting de correo.
- Credenciales de Webpay Plus de producción (código de comercio y llave secreta) si ya las tiene; si no, la tienda parte con transferencia bancaria (sección 8.2).
- Datos de la cuenta bancaria para transferencias, zonas y tarifas de despacho, y la política de cambios y devoluciones.
- El catálogo: planilla con productos, precios con IVA, stock e imágenes (sección 9.3).
- Quién va a administrar la tienda: nombre y correo de cada persona y qué hará (ventas, inventario, despachos, marketing, atención, finanzas).

> Las claves del cliente (SMTP, Webpay, couriers, IA) se cargan directamente en el servidor o en el panel. No se envían por chat ni por correo sin cifrar, y no se guardan en el repositorio.

### Paso 1: DNS

Crea los registros A de la sección 6.1 apuntando a la IP del servidor. Mientras se propagan, sigue con los pasos 2 y 3. Revisa con `dig +short www.dominio.cl` que ya muestre la IP antes del paso 4.

### Paso 2: preparar el servidor

Sección 6.2 (servidor limpio) o pasos 1 a 3 de la sección 6.7 (servidor con Webuzo). Revisa: `docker compose version` funciona con el usuario `flux` sin `sudo`.

### Paso 3: instalador guiado

```bash
git clone https://github.com/Jose-Garrido-Dev/flux-ecommerce.git tienda && cd tienda
git checkout v1.0.0            # la última versión publicada: git tag --list | sort -V | tail -1
./infra/scripts/instalar.sh
```

Responde: nombre de la tienda, dominio (`www.dominio.cl`), subdominio del panel (`api.dominio.cl`), el primer usuario (la cuenta técnica de tu equipo, como **Superadministrador**), el correo de contacto de la tienda y el SMTP. Al final:

- Anota la contraseña si la generó el instalador: no se vuelve a mostrar.
- Lee `instalacion-pasos-siguientes.txt`: trae el Caddyfile y las líneas del cron ya con tus dominios y tu carpeta.
- Guarda una copia de `.env` y `backend/.env` en un lugar privado (gestor de contraseñas). Sin la `APP_KEY` no se pueden leer las claves de pasarelas ni la verificación en dos pasos.

Si algo falla, el instalador dice en qué paso se detuvo. Para empezar de cero: `docker compose -f compose.prod.yml --env-file .env down -v && rm .env backend/.env`.

### Paso 4: proxy y HTTPS

Sin panel: copia el Caddyfile del archivo de pasos siguientes en `/etc/caddy/Caddyfile` y `systemctl reload caddy` (sección 6.5). Con Webuzo: pasos 4 a 6 de la sección 6.7. Revisa: `https://www.dominio.cl` abre la tienda con candado y `https://api.dominio.cl/admin` abre el panel.

### Paso 5: respaldos y monitoreo

Agrega las dos líneas del archivo de pasos siguientes a `crontab -e` (secciones 7.2 y 7.5). Ejecuta una vez `./infra/scripts/backup.sh` y revisa que aparezca una carpeta en `backups/`. Planifica la copia de los respaldos fuera del servidor (sección 7.2).

### Paso 6: marca y datos del negocio

Entra al panel, configura la verificación en dos pasos y completa:

- **Configuración → Datos del negocio:** razón social, RUT, giro, dirección, teléfono, redes, frase de la portada y barra de anuncios.
- **Configuración → Marca:** logo, logo para modo oscuro, ícono y color del panel. El logo aparece en la tienda, el panel y los correos; el ícono, en la pestaña del navegador. Revisa con la tienda abierta en otra pestaña (puede tardar hasta 5 minutos en verse).
- **Contenido → Temas:** elige el tema que mejor calce con la marca y ajusta el color principal (se revisa el contraste al guardar).

Todo esto se hace desde el panel. **No hay que tocar el código** para cambiar de marca; si el cliente pide algo que el panel no permite, sigue [PERSONALIZACION.md](PERSONALIZACION.md).

### Paso 7: pagos, envíos y correos

- **Pagos:** datos de transferencia y Webpay Plus (sección 8.2). Haz una compra real de bajo monto y anúlala.
- **Envíos:** en **Logística**, zonas, tarifas por peso y retiro en tienda (sección 8.3). Carga las comunas con `geo:import-communes` si el despacho depende de la comuna.
- **Correos:** registros SPF, DKIM y DMARC del dominio (sección 8.1). En **Correos → Plantillas** revisa los textos y envía una prueba a tu correo.

### Paso 8: catálogo

Importa la planilla del cliente (sección 9.3) y revisa 3 o 4 productos en la tienda: precio con IVA, stock, variantes e imágenes.

### Paso 9: portada, páginas y menús

En **Contenido** arma la portada, las páginas legales (términos, privacidad, cambios y devoluciones con el texto del cliente) y los menús del encabezado y el pie (sección 9.5).

### Paso 10: cuentas del cliente y entrega

Crea en **Configuración → Usuarios y roles** una cuenta para cada persona del cliente con el rol que le corresponde (el dueño, **Administrador de tienda**; los demás, por ejemplo Ventas, Inventario, Logística, Marketing, Atención al cliente o Finanzas). También se puede desde el servidor:

```bash
docker compose -f compose.prod.yml --env-file .env exec app php artisan flux:admin --rol=store-admin
```

Entrega al cliente la [guía del dueño de la tienda](entrega/guia-del-dueno.md) con sus direcciones y quién le da soporte. Tu cuenta de Superadministrador queda para soporte y actualizaciones.

### Paso 11: lista de revisión final

Recorre la [lista de revisión](entrega/lista-de-revision.md) y no entregues la tienda hasta que todos los puntos estén marcados.

### Después de la entrega: actualizaciones

Cada tienda se actualiza a una versión nueva con `git fetch --tags && git checkout vX.Y.Z && ./infra/scripts/deploy.sh` (sección 7.4). Qué cambia en cada versión y cuándo hay que hacer algo a mano está en [VERSIONES.md](VERSIONES.md) y en [CHANGELOG.md](../CHANGELOG.md).
