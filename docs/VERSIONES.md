# Versiones y actualizaciones de Flux

Flux es un producto base que se instala una vez por cliente: cada tienda tiene su propio servidor, base de datos y dominio. Esta política dice cómo se numeran las versiones, qué promete cada número y cómo actualizar una tienda sin perder datos ni personalizaciones.

## 1. Cómo se numeran

Versionado semántico `MAYOR.MENOR.PARCHE`, guardado en el archivo `VERSION` de la raíz y visible en el panel (abajo del menú lateral). Cada versión publicada tiene una etiqueta de git `vMAYOR.MENOR.PARCHE`.

| Cambio | Ejemplo | Qué significa para una tienda |
| --- | --- | --- |
| **PARCHE** | 1.0.0 → 1.0.1 | Solo correcciones. Se actualiza sin pasos extra. |
| **MENOR** | 1.0.1 → 1.1.0 | Funciones nuevas, compatibles. Lo nuevo llega apagado o con valores que no cambian lo que ya funciona. Se actualiza sin pasos extra. |
| **MAYOR** | 1.4.2 → 2.0.0 | Puede pedir pasos manuales (por ejemplo, una variable nueva obligatoria o un cambio de servidor). El CHANGELOG los lista uno por uno. `deploy.sh` se detiene hasta que confirmes con `FLUX_ACEPTAR_VERSION_MAYOR=1`. |

Antes de la 1.0.0 (las fases de construcción) el número es `0.<fase>.0`.

## 2. Qué se promete en cada versión

- **Datos:** ninguna actualización borra datos del cliente. Las migraciones solo agregan tablas o columnas (con valor por defecto o que acepten vacío). Borrar o renombrar una columna se hace en dos versiones: en la primera el código deja de usarla, en la siguiente (mayor) se borra.
- **Sin cortes:** durante unos segundos conviven la versión anterior y la nueva sobre la misma base (sección 7.4 de la guía de instalación), así que cada migración debe funcionar con el código de la versión anterior.
- **Configuración:** una variable nueva de `backend/.env` siempre tiene un valor por defecto en versiones menores y parches. Si una versión mayor exige una nueva, el CHANGELOG lo dice.
- **Personalizaciones:** lo que se configura en el panel (marca, temas, textos, plantillas de correo) nunca se pisa al actualizar. Lo que está en `custom/` tampoco (ver [PERSONALIZACION.md](PERSONALIZACION.md)).
- **Probado:** cada versión pasa la CI completa: pruebas del backend en SQLite y PostgreSQL, tienda, instalación de punta a punta con el instalador, respaldo y restauración en un servidor limpio, actualización con tráfico continuo, prueba de carga y escaneo OWASP ZAP.

## 3. Publicar una versión (equipo de Flux)

1. Todos los cambios están en `main`, con la CI en verde y anotados en la sección `## [Sin publicar]` de `CHANGELOG.md`, agrupados por tema. Si hay pasos manuales, van en un apartado **Pasos al actualizar**.
2. Elegir el número según la tabla de la sección 1.
3. Revisar dependencias: `composer audit` y `npm audit --omit=dev` deben decir 0.
4. Ejecutar:

   ```bash
   ./infra/scripts/publicar-version.sh 1.1.0
   git push origin main v1.1.0
   ```

   El script comprueba que estés en `main` sin cambios pendientes, que la versión sea mayor que la actual y que el CHANGELOG tenga cambios; convierte `[Sin publicar]` en `[1.1.0] - fecha`, escribe `VERSION`, hace el commit y crea la etiqueta. No sube nada solo.

## 4. Actualizar la tienda de un cliente

```bash
cd ~/tienda
git fetch --tags
git tag --list | sort -V | tail -5      # versiones disponibles
# lee la sección de la versión en CHANGELOG.md, sobre todo "Pasos al actualizar"
git checkout v1.1.0
./infra/scripts/deploy.sh
```

`deploy.sh`:

1. Muestra de qué versión a cuál se actualiza (la instalada queda anotada en `.version-instalada`).
2. **Se detiene** si la versión es anterior a la instalada, o si cambia el número mayor sin `FLUX_ACEPTAR_VERSION_MAYOR=1`.
3. Avisa si alguien editó el código del núcleo en ese servidor (ver la sección 5).
4. Respalda la base, los archivos y la configuración.
5. Construye, migra y cambia los contenedores sin cortar las visitas. Si la versión nueva no arranca sana, sigue atendiendo la anterior.

Después: entra al panel y revisa que diga la versión nueva abajo del menú, haz una compra de prueba si cambió el pago o el checkout.

### Volver a la versión anterior

Bajar de versión con la base ya migrada puede dejar datos que el código anterior no entiende. Por eso `deploy.sh` no lo hace solo. El camino seguro:

```bash
./infra/scripts/restore.sh backups/<respaldo-previo-a-la-actualización>   # sección 7.3
git checkout v1.0.0
FLUX_PERMITIR_VERSION_ANTERIOR=1 ./infra/scripts/deploy.sh
```

Los pedidos hechos entre la actualización y la vuelta atrás quedan solo en el respaldo más reciente: anótalos antes de restaurar.

## 5. Cambios a medida de un cliente

No edites `backend/app`, `backend/database`, `backend/config` ni `storefront/src` en el servidor del cliente: la próxima actualización choca con esos cambios. `deploy.sh` avisa si los encuentra. Cómo hacerlo bien está en [PERSONALIZACION.md](PERSONALIZACION.md).

## 6. Varias tiendas

Lleva una planilla con cada cliente: dominio, servidor, versión instalada (la ves en el panel o en `.version-instalada`), fecha de la última actualización y del último respaldo copiado fuera del servidor. Actualiza primero una tienda de prueba (o la del cliente con menos movimiento), espera un día y luego las demás.
