# Prueba de carga y rendimiento — Fase 14

La tienda se somete a una prueba de carga en **cada cambio del código** (GitHub Actions, job *Prueba de carga y escaneo OWASP ZAP*). Si no cumple las metas, el job falla y el cambio no se puede integrar.

## Cómo se prueba

- **Instalación:** la de producción completa con Docker (`compose.prod.yml`): PostgreSQL, PHP-FPM, worker, scheduler, Nginx y Next.js, igual que en un servidor real. Catálogo de demostración (`flux:demo`, 20 productos con variantes e imágenes), cargado solo para la prueba.
- **Herramienta:** [k6](https://k6.io), con el guion [`infra/carga/tienda.js`](../../infra/carga/tienda.js).
- **Visitantes simulados:** cada uno entra a la portada, recorre el catálogo (con y sin categoría), abre un producto y uno de cada tres lo agrega al carrito y mira el carrito, con 1 a 3 segundos entre pasos. Sube a 20 visitantes simultáneos, se mantiene, sube a 40 y se mantiene (3 minutos y 15 segundos en total).
- **Más exigente que la realidad:** cada visita consulta la API del backend directamente. En producción, la tienda guarda en caché las respuestas de catálogo y productos, así que el backend recibe bastante menos.

## Metas

| Medida | Meta |
|---|---|
| Respuestas con error | menos de 1 % |
| Tiempo de respuesta de la API, percentil 95 | menos de 800 ms |
| Tiempo de respuesta de las páginas de la tienda, percentil 95 | menos de 1,5 s |
| Comprobaciones (código de respuesta esperado) | más de 99 % |

El **percentil 95** significa que 95 de cada 100 respuestas tardan eso o menos.

## Resultados (29-12-2026)

Máquina de GitHub Actions: 4 CPU y 16 GB de memoria, con la tienda, la base de datos y k6 en la misma máquina.

**Prueba con metas (hasta 40 visitantes simultáneos):** 7.259 consultas, **0 errores**, 36,6 consultas por segundo.

| Pantalla o consulta | Promedio | Percentil 95 |
|---|---|---|
| Página: portada | 41 ms | 94 ms |
| Página: catálogo | 40 ms | 90 ms |
| Página: producto | 13 ms | 48 ms |
| API: portada | 105 ms | 190 ms |
| API: listado de productos | 69 ms | 142 ms |
| API: listado por categoría | 79 ms | 147 ms |
| API: producto | 74 ms | 136 ms |
| API: agregar al carrito | 67 ms | 122 ms |
| API: ver carrito | 55 ms | 110 ms |
| **Todas las páginas** | **31 ms** | **85 ms** |
| **Toda la API** | **79 ms** | **154 ms** |

Todas las metas se cumplen con amplio margen.

**Prueba de estrés (hasta 120 visitantes simultáneos, informativa):** busca el límite de la máquina; no tiene metas.

| | Antes de optimizar | Después de optimizar |
|---|---|---|
| Consultas por segundo | 47,4 | 62,7 |
| Errores | 0 % | 0 % |
| API, percentil 95 | 2,97 s | 1,99 s |
| Páginas, percentil 95 | 679 ms | 939 ms |

Con 120 visitantes la máquina está al límite de CPU (todas las consultas de la API tardan parecido, no hay una lenta en particular), pero no falla ninguna consulta: las visitas se ponen más lentas, no se caen. Las páginas suben un poco porque ahora el backend atiende más consultas a la vez y compite con Next.js por la CPU.

### Qué significa para la VPS

La VPS prevista tiene 2 CPU, la mitad que la máquina de la prueba, y comparte recursos con otros sitios. Como referencia aproximada, cuenta con la mitad: unos 20 visitantes navegando al mismo tiempo, sin pausas, con respuestas bajo 200 ms. Un visitante real se queda bastante más tiempo en cada página (lee, mira fotos), así que eso equivale a bastante más personas conectadas a la vez. Cuando la tienda esté instalada en la VPS, conviene repetir la prueba allí (ver abajo) y anotar los números en esta página.

## Optimizaciones de la Fase 14

1. **PHP-FPM atendía solo 5 consultas a la vez.** La imagen oficial de PHP trae `pm.max_children = 5`: con más consultas simultáneas, el resto esperaba en fila. Ahora son 12 por defecto ([`infra/docker/php/fpm-pool.conf`](../../infra/docker/php/fpm-pool.conf)), ajustable con `PHP_FPM_MAX_CHILDREN` en el `.env` de la raíz. Como estimación, cada proceso usa entre 40 y 80 MB (no está medido en la VPS: revísalo con `docker stats` cuando esté instalada). Con poca memoria libre, bájalo a 8.
2. **La tienda no podía guardar su caché.** Next.js guarda en `.next/cache` las páginas regeneradas y las imágenes optimizadas, pero la carpeta no tenía permiso de escritura para el usuario del contenedor: cada visita volvía a generarlas y el registro se llenaba de errores `EACCES`. Corregido en [`infra/docker/node.Dockerfile`](../../infra/docker/node.Dockerfile).
3. **Cachés de PHP y Laravel.** Caché de rutas de archivos más grande (`realpath_cache_size`) y más memoria para cadenas en OPcache. Las cachés de configuración, rutas, vistas y eventos de Laravel se generan al arrancar cada contenedor (antes se generaban después de levantarlo, y las primeras visitas llegaban sin ellas).

## Repetir la prueba en tu servidor

Con la tienda de producción corriendo y con productos cargados, desde la carpeta del proyecto:

```bash
set -a; . ./.env; set +a
docker run --rm --network host -v "$PWD/infra/carga:/carga:ro" \
  -e TIENDA=http://127.0.0.1:3000 -e API=http://127.0.0.1:8000 -e CLAVE_TIENDA="$REVALIDATE_SECRET" \
  grafana/k6:0.57.0 run /carga/tienda.js
```

- Para otra cantidad de visitantes agrega `-e MAX_VU=20` (por defecto 40).
- **Hazlo en un horario sin ventas:** la prueba agrega productos a carritos de prueba (se liberan solos cuando vencen) y carga el servidor durante unos 3 minutos.
- No uses `flux:demo` en producción (se niega): prueba con el catálogo real.

**Escaneo OWASP ZAP contra el dominio real** (cuando la tienda tenga HTTPS):

```bash
docker run --rm -v "$PWD:/zap/wrk" ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t https://www.mitienda.cl -r zap-tienda.html
```

El escaneo pasivo solo navega y revisa las respuestas: no intenta ataques ni modifica datos. Resultados y avisos aceptados en [docs/seguridad/revision-owasp.md](../seguridad/revision-owasp.md).
