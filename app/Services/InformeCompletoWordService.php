<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\InformeDocxMerger;
use PDO;
use RuntimeException;

final class InformeCompletoWordService
{
    public const ANALYSIS_ORDER=['descripcion','velocidad','danos-lesiones','evidencias','integral','causalidad','infracciones'];

    public function generate(PDO $pdo,int $case,string $output):array
    {
        require_once dirname(__DIR__).'/Support/DatosGeneralesInforme.php';
        $owner=!$pdo->inTransaction();if($owner)$pdo->beginTransaction();
        try{
            $general=\App\Support\DatosGeneralesInforme\load($pdo,$case);
            $units=(new UnidadesInformeService($pdo))->load($case);
            $analysis=[];foreach(self::ANALYSIS_ORDER as $section)$analysis[$section]=AnalisisWordService::load($pdo,$case,$section);
            if($owner)$pdo->commit();
        }catch(\Throwable $e){if($owner&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
        $this->compose($general,$units,$analysis,$output);
        return ['accident'=>$general['accidente'],'units'=>count($units['units'])];
    }

    /** Testable composition from a consistent snapshot of the saved report. */
    public function compose(array $general,array $units,array $analysis,string $output):void
    {
        require_once dirname(__DIR__).'/Support/DatosGeneralesInforme.php';
        $files=[];$parts=[];
        $temp=static function()use(&$files):string{$file=tempnam(sys_get_temp_dir(),'uiat_full_');if($file===false)throw new RuntimeException('No se pudo preparar el informe.');$files[]=$file;return $file;};
        try{
            $base=$temp();
            \App\Support\DatosGeneralesInforme\save_template_doc_dg(dirname(__DIR__,2).'/plantillas/word_informe_datos_generales.docx',$base,$general['markers'],$general['intervention']['wordData']);
            $parts[]=['path'=>$base,'kind'=>'general'];
            foreach($units['units'] as $unit){$file=$temp();(new UnidadesInformeWordService())->generate($units,$unit,$file);$parts[]=['path'=>$file,'kind'=>'unidad'];}
            foreach(self::ANALYSIS_ORDER as $section){if(!isset($analysis[$section]))throw new RuntimeException('Falta un apartado del análisis: '.$section);[$data,$context]=$analysis[$section];$file=$temp();(new AnalisisWordService())->generate($section,$data,$context,$file,$section==='infracciones');$parts[]=['path'=>$file,'kind'=>$section];}
            $closing=$temp();
            (new InformeCierreWordService())->generate($units['accident']['responsable_documento']??[], $closing);
            $parts[]=['path'=>$closing,'kind'=>'cierre'];
            (new InformeDocxMerger())->merge($parts,$output);
        }finally{foreach($files as $file)if(is_file($file))unlink($file);}
    }
}
