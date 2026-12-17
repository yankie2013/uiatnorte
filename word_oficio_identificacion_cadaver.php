<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';require_once __DIR__.'/vendor/autoload.php';
use App\Support\IdentificacionCadaver;
use App\Support\ResponsibleTemplateProcessor;
use App\Support\Access;
use App\Repositories\OficioRepository;

try{
    $id=(int)($_GET['oficio_id']??0);if($id<=0)throw new InvalidArgumentException('Falta oficio_id.');
    $repository=new OficioRepository($pdo);$record=$repository->find($id);
    if(!$record){http_response_code(404);exit('Oficio no encontrado.');}
    $case=(int)($record['accidente_id']??0);Access::requireWorkspaceCase($case);
    if(!$repository->fallecidoBelongsAccidente($case,(int)($record['involucrado_persona_id']??0)))throw new InvalidArgumentException('Selecciona la persona fallecida del expediente para generar el oficio.');
    $st=$pdo->prepare('SELECT o.*,e.nombre AS entidad_nombre,a.nombre AS asunto_nombre,a.detalle AS asunto_detalle,a.tipo AS asunto_tipo,
        ac.lugar,ac.fecha_accidente,ac.cod_dep,ac.cod_prov,ac.cod_dist,
        ao.nombre AS nombre_oficial_ano,gc.nombre AS grado_cargo_nombre,
        p.nombres AS fall_nombres,p.apellido_paterno AS fall_ap,p.apellido_materno AS fall_am,
        pd.nombres AS dest_nombres,pd.apellido_paterno AS dest_ap,pd.apellido_materno AS dest_am
        FROM oficios_activos o LEFT JOIN oficio_entidad e ON e.id=o.entidad_id_destino
        LEFT JOIN oficio_asunto a ON a.id=o.asunto_id LEFT JOIN accidentes_activos ac ON ac.id=o.accidente_id
        LEFT JOIN oficio_oficial_ano ao ON ao.id=o.oficial_ano_id LEFT JOIN grado_cargo gc ON gc.id=o.grado_cargo_id
        JOIN involucrados_personas_activos ip ON ip.id=o.involucrado_persona_id AND ip.accidente_id=o.accidente_id
        JOIN personas p ON p.id=ip.persona_id LEFT JOIN oficio_persona_entidad pd ON pd.id=o.persona_destino_id WHERE o.id=?');
    $st->execute([$id]);$oficio=$st->fetch(PDO::FETCH_ASSOC);
    if(!$oficio||!IdentificacionCadaver::matches($oficio['asunto_nombre'].' '.$oficio['asunto_detalle'])||$oficio['asunto_tipo']!=='SOLICITAR')throw new InvalidArgumentException('Este oficio no corresponde a Solicitar / Identificación de cadáver.');
    $values=IdentificacionCadaver::values($oficio,$repository->identificacionCadaverDatos($id),Access::documentProfile($oficio));
    $template=new ResponsibleTemplateProcessor(__DIR__.'/plantillas/identificacion_cadaver_UTANFOR.docx',Access::documentProfile($oficio));
    foreach($template->getVariables() as $key){if(!array_key_exists($key,$values))throw new RuntimeException('Campo de plantilla no configurado: '.$key);$template->setValue($key,htmlspecialchars((string)$values[$key],ENT_XML1|ENT_QUOTES,'UTF-8'));}
    $tmp=tempnam(sys_get_temp_dir(),'ident_cadaver_');if(!$tmp)throw new RuntimeException('No se pudo generar el documento.');
    try{
        $template->saveAs($tmp);while(ob_get_level())ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="Identificacion_Cadaver_'.(int)$oficio['numero'].'-'.(int)$oficio['anio'].'.docx"');
        header('Cache-Control: private, no-store');readfile($tmp);
    }finally{if(is_file($tmp))unlink($tmp);}
}catch(InvalidArgumentException $error){http_response_code(422);echo htmlspecialchars($error->getMessage(),ENT_QUOTES,'UTF-8');}
