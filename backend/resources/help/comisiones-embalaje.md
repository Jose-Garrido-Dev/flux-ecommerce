# Comisiones y embalaje

**Para qué sirve:** indicar cuánto cobra cada medio de pago y cuánto cuesta embalar un pedido, para estimar la utilidad. Está en *Inteligencia → Comisiones y embalaje*.

## Por qué se configura a mano
Ninguna pasarela informa su comisión por API: depende de tu contrato. Sin configurar, las comisiones valen **cero** y el panel financiero te lo advierte.

## Campos
- **Comisión (%)** por medio de pago (Webpay, transferencia bancaria), sin IVA. Ejemplo: 2,95.
- **Monto fijo por pedido**, sin IVA. Cero si no hay cargo fijo.
- **Costo de embalaje por pedido:** promedio sin IVA de caja, relleno y cinta.

La comisión estimada es: monto cobrado × porcentaje + monto fijo × pedidos, redondeado al peso.

## Modificar
Cambia los valores y presiona **Guardar cambios**. Los nuevos valores se aplican a cualquier período que consultes (también a los pasados). El cambio queda en auditoría.

## Errores frecuentes
- Usar el porcentaje con IVA: el panel trabaja sin IVA.
- La transferencia bancaria normalmente no tiene comisión: déjala en cero salvo que tu banco cobre.

## Relación con otros módulos
Panel financiero, informe *Costos* y Pagos.
