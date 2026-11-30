# Exportación Word de unidades participantes

La descarga usa `UnidadesInformeWordService` y patrones derivados de los Word originales del usuario, almacenados en `plantillas/unidades`. No reconstruye el documento con un estilo genérico.

`modelos.json` registra los archivos originales, sus hashes y los párrafos utilizados como patrones. Los documentos originales permanecen intactos. Para regenerar los modelos:

```sh
php docs/scripts/preparar_plantillas_unidades.php '/ruta/Componentes del Informe'
```

Se conservan estilos, tema, geometría de sección, encabezado, sello, marca de agua, pie, tablas y propiedades de párrafo. La numeración utiliza una instancia de lista nativa compartida entre niveles; los números de la interfaz no se escriben como texto en el DOCX. La instancia se coloca antes de `numIdMacAtCleanup`, conforme al orden del paquete Word.

El contenido sigue el esquema común `UnidadesInformeOutline`, incluidos los cambios guardados para el informe y los apartados que corresponden al estado de cada persona. Los modelos distinguen vehículo, conductor fallecido y peatón. Los campos sin información conservan los indicadores de pendiente.

Verificación: `php tests/unidades_informe_regression.php` y `php tests/analisis_word_regression.php`. La primera verifica además estilos y elementos de página intactos, márgenes, listas nativas compartidas y orden de las definiciones de numeración. La revisión visual final en Microsoft Word debe repetirse: el servicio de automatización dejó de responder durante esa comprobación.
