# Flujo guiado de oficios

`oficios_nuevo.php` carga `oficio-flow.css` y `oficio-flow.js` para los oficios nuevos, de diligencias y de Gestión que utilizan este formulario. Los campos, consultas, validaciones del servidor y guardado existentes se mantienen.

La presentación usa Inter, fondos neutros y un acento verde oscuro. Los pasos son Expediente (cuando corresponda), Datos, Destino, Contenido, Caso (solo si el asunto necesita vínculos) y Firma. El nombre oficial del año permanece arriba a la derecha, fuera del panel de datos. El botón final abre el resumen de revisión existente antes del guardado.

La navegación conserva los mismos controles del formulario: no duplica campos ni deshabilita controles para cambiar de paso. Continuar comprueba los campos visibles del paso actual; un error de validación nativa revela el paso que necesita corrección. Retroceder conserva los valores. El saludo y selector de plantilla existentes siguen funcionando. Sin la mejora JavaScript, queda disponible el formulario original con el nuevo estilo.

El CSS está limitado a `office-premium`; los ajustes móviles corrigen únicamente este formulario y no cambian los estilos generales. Se contempla reducción de movimiento, foco de teclado, navegación accesible y desplazamiento horizontal del selector de pasos en pantallas pequeñas.

Verificación: `tests/oficio_flow.cjs` (Node con jsdom disponible) comprueba validaciones, retroceso, FormData/CSRF/vínculos intactos, campos únicos, pasos condicionales y acceso al paso incorrecto desde la validación nativa. La comprobación visual con Playwright usa una sesión aislada, un servidor local de desarrollo que rechaza guardados y tamaños de 1280×900 y 390×844. Los artefactos de navegador se guardan en `output/playwright/` y están excluidos de Git. No se requiere migración de base de datos.
