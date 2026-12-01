<?php
// Shared presentation for participant documents, in standalone pages and modal editors.
?>
<meta name="participant-embedded" content="<?= \App\Support\CaseParticipantEmbed::active()?'1':'0' ?>">
<meta name="participant-csrf" content="<?= htmlspecialchars(\App\Support\Access::csrf(),ENT_QUOTES,'UTF-8') ?>">
<link rel="stylesheet" href="assets/css/participant-document-form.css?v=<?= filemtime(__DIR__.'/../assets/css/participant-document-form.css') ?>">
<script src="assets/js/participant-document-form.js?v=<?= filemtime(__DIR__.'/../assets/js/participant-document-form.js') ?>" defer></script>
