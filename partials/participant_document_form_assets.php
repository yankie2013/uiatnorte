<?php
// Shared presentation for participant documents, in standalone pages and modal editors.
?>
<meta name="participant-retry-changes" content="<?= htmlspecialchars(json_encode((array)($_POST['changed_fields']??[])),ENT_QUOTES,'UTF-8') ?>">
<meta name="participant-document-scope" content="<?= \App\Support\Access::role()==='guardia'?'soat':'' ?>">
<meta name="participant-embedded" content="<?= \App\Support\CaseParticipantEmbed::active()?'1':'0' ?>">
<meta name="participant-csrf" content="<?= htmlspecialchars(\App\Support\Access::csrf(),ENT_QUOTES,'UTF-8') ?>">
<link rel="stylesheet" href="assets/css/participant-document-form.css?v=<?= filemtime(__DIR__.'/../assets/css/participant-document-form.css') ?>">
<script src="assets/js/participant-document-form.js?v=<?= filemtime(__DIR__.'/../assets/js/participant-document-form.js') ?>" defer></script>

<?php if(in_array(basename($_SERVER['SCRIPT_NAME']??''),['documento_occiso_nuevo.php','documento_occiso_editar.php'],true)): ?>
<link rel="stylesheet" href="assets/css/lesion-import.css?v=<?= filemtime(__DIR__.'/../assets/css/lesion-import.css') ?>">
<script src="assets/js/lesion-import.js?v=<?= filemtime(__DIR__.'/../assets/js/lesion-import.js') ?>" defer></script>
<?php endif; ?>
