# Usuarios y roles

**Para qué sirve:** administrar quién entra al panel y qué puede hacer cada persona.

## Secciones
- **Listado:** nombre, correo, roles, si tiene la verificación en dos pasos activa, estado y último ingreso. Filtra por estado o rol.
- **Formulario:** datos de la persona, contraseña, estado y roles.

## Campos
| Campo | Explicación |
| --- | --- |
| Nombre | Nombre visible en la auditoría |
| Correo | Con él se ingresa al panel; debe ser único |
| Contraseña | Mínimo 12 caracteres, con letras y números. Al editar, déjala vacía para no cambiarla |
| Estado | *Activo* puede entrar; *Desactivado* no |
| Roles | Definen los permisos. Sin rol no se puede entrar |

## Crear
1. Pulsa **Nuevo usuario**.
2. Completa nombre, correo y contraseña.
3. Elige uno o más roles y guarda.

## Modificar
Pulsa **Editar** en la fila. Para cambiar la contraseña escribe la nueva; si no, déjala vacía.

## Desactivar
Edita al usuario y cambia el estado a **Desactivado**. Los usuarios no se eliminan para conservar la auditoría.

## Verificación en dos pasos
Además de la contraseña, el panel pide un código de 6 dígitos de una app de autenticación en el teléfono (Google Authenticator, Microsoft Authenticator, 1Password u otra).

- **Es obligatoria** para quien puede ver finanzas o informes, confirmar pagos, hacer reembolsos, cambiar la configuración o administrar usuarios: Superadministrador, Administrador de tienda y Finanzas. La primera vez que entran, el panel les pide configurarla antes de seguir.
- Los demás roles pueden activarla igual desde **Mi perfil** (menú del usuario, arriba a la derecha). Se recomienda.
- Al activarla se muestran **8 códigos de recuperación**. Guárdalos en un lugar seguro: sirven si se pierde el teléfono, y cada uno funciona una sola vez.
- **Restablecer dos pasos** (en la fila del usuario) borra la app y los códigos de otra persona que perdió ambos. Antes, confirma su identidad por otro medio. Queda en Auditoría.
- En `backend/.env`, `FLUX_ADMIN_MFA` cambia la regla: `sensitive` (por defecto), `all` (todos los usuarios) u `off` (solo para desarrollo).

## Reglas de protección
- Nadie puede cambiar su propio estado ni sus propios roles.
- Solo un Superadministrador puede asignar el rol de Superadministrador o modificar a otro Superadministrador.
- La sesión se cierra tras 2 horas sin actividad (`SESSION_LIFETIME`). Al cambiar la contraseña se cierran las demás sesiones abiertas de ese usuario.
- Los ingresos, salidas e intentos fallidos quedan en **Auditoría**. Tras 5 intentos fallidos seguidos el ingreso se bloquea un momento.

## Ejemplos
- Una persona de bodega: rol **Inventario**.
- Contabilidad: rol **Finanzas** (puede confirmar pagos y procesar reembolsos).

## Errores frecuentes
- *El correo ya está en uso:* ya existe un usuario con ese correo; edítalo en vez de crear otro.
- *No puede entrar al panel:* revisa que esté **Activo** y tenga al menos un rol.

## Recomendaciones
- Da a cada persona solo los roles que necesita.
- Usa un usuario por persona; nunca compartas cuentas.

## Advertencias
- El rol **Superadministrador técnico** tiene todos los permisos, incluidos sistema y roles. Asígnalo solo a quien administra la instalación.

## Relaciones con otros módulos
- **Auditoría:** cada cambio de usuario, ingreso e intento fallido queda registrado, sin contraseñas ni códigos.
