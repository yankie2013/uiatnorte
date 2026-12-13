# Personas no identificadas

En **Agregar persona**, marcar **Persona no identificada (NN)** permite guardar un participante sin documento, nombres o apellidos. Sexo y edad aproximada son opcionales; se mantienen las reglas del rol, vehículo, lesión y orden. La descripción se registra en Observaciones.

Cada guardado crea una persona con ID propio y documento `NULL`. `nn_accidente_id` y `nn_numero` conservan el expediente y número de origen, incluso después de identificarla. El bloqueo del expediente y el índice único evitan números repetidos en guardados simultáneos. No se reutilizan números de personas identificadas. El guardado es transaccional: un error no deja personas NN huérfanas.

La ficha del participante ofrece **Identificar persona NN**. Permite completar nombres y apellidos, con documento opcional, conservando el mismo ID y todas sus referencias. Si el documento ya existe, la opción explícita **Vincular con la persona ya registrada** traslada las referencias personales a esa ficha, conservando los IDs de participaciones, copias históricas y documentos. El NN original queda como antecedente con `nn_vinculada_id`, fecha e historial de auditoría. Una colisión (por ejemplo, el mismo rol duplicado en el mismo expediente) cancela toda la operación; requiere revisar los participantes antes de volver a vincular. No se fusionan documentos ni participaciones automáticamente.

Los permisos existentes de personas y documentos se siguen aplicando, incluyendo el plazo del borrador de guardia. La identidad de una persona que ya fue identificada vuelve a quedar protegida contra cambios. Las personas identificadas sin documento siguen siendo registros normales; no son NN.

## Instalación

Ejecutar la migración en cada base antes de usar el modo NN. No modifica registros existentes. El instalador compartido de identidad detecta las columnas NN para conservar estas reglas cuando se vuelva a ejecutar una migración anterior.

```sh
php docs/scripts/migrar_personas_nn.php --database=NOMBRE_REAL
php docs/scripts/migrar_personas_nn.php --database=NOMBRE_REAL --apply
```

## Validación

```sh
php tests/personas_nn.php
php tests/persona_datos_editables_regression.php
node tests/personas_nn_form.cjs
node tests/participant_document_modal.cjs
```

Las pruebas PHP utilizan datos de una base `_dev`/`_test` y revierten todos los registros de prueba. Las pruebas JavaScript usan `jsdom`, al igual que los otros tests del proyecto.
