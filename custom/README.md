# Personalizaciones por cliente

Aquí van los cambios con código específicos de una tienda (integraciones a medida, reglas propias, comandos) sin modificar el núcleo en `backend/` ni `storefront/`. Ver [docs/PERSONALIZACION.md](../docs/PERSONALIZACION.md) y la regla 8 de [docs/arquitectura.md](../docs/arquitectura.md).

- `backend/src/`: clases con el espacio de nombres `Custom\`. Si existe `Custom\CustomServiceProvider`, Laravel lo carga solo.
- Cada cliente guarda su carpeta en su propia rama `cliente/<nombre>`; en `main` esta carpeta queda vacía.
