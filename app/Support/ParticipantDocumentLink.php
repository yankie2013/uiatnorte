<?php
declare(strict_types=1);
namespace App\Support;

/** Links report sections back to the authoritative participant document editor. */
final class ParticipantDocumentLink
{
    public static function forBlock(array $block, array $record): ?array
    {
        $title=$block['title'];
        if (($block['kind']??'')==='vehiculo') {
            $vehicle=(int)($record['vehiculo_id']??0);
            $invol=(int)($record['involucrado_id']??0);
            if ($vehicle>0 && in_array($title,['Características','Medidas'],true))
                return ['page'=>'vehiculo_editar.php','id'=>$vehicle,'persona_id'=>0,'section'=>$title==='Medidas'?'medidas':'caracteristicas','synchronized'=>true];
            if ($invol>0 && in_array($title,['Documentos','Peritaje técnico y constatación de daños'],true)) {
                $id=(int)($block['source']??0);
                return ['page'=>'documento_vehiculo'.($id>0?'_editar.php':'_nuevo.php'),'id'=>$id,'persona_id'=>0,'invol_id'=>$invol,'section'=>$title==='Documentos'?'propiedad':'peritaje','synchronized'=>true];
            }
        }
        $definition=match($title){
            'Licencia de conducir'=>['doc_lc',''],
            'Dosaje etílico'=>['documento_dosaje',''],
            'Certificado médico legal','Informe de Medicina Legal'=>['documento_rml',''],
            'Manifestación','Manifestación del familiar'=>['documento_manifestacion',''],
            'Acta de levantamiento de cadáver'=>['documento_occiso','levantamiento'],
            'Informe pericial de recepción de cadáver'=>['documento_occiso','pericial'],
            'Protocolo de necropsia'=>['documento_occiso','protocolo'],
            'Epicrisis'=>['documento_occiso','epicrisis'],
            default=>null,
        };
        if($definition===null)return null;
        $id=(int)($block['source']??0);
        $person=(int)($block['source_person_id']??0);
        if($person<=0)foreach(['persona_id','propietario_persona_id','representante_persona_id'] as $field){if((int)($record[$field]??0)>0){$person=(int)$record[$field];break;}}
        if($person<=0&&$id<=0)return null;
        return ['page'=>$definition[0].($id>0?'_editar.php':'_nuevo.php'),'id'=>$id,'persona_id'=>$person,'section'=>$definition[1]];
    }
}
