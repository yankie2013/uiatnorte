<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\CondicionPersona;
use PDO;
use RuntimeException;
use InvalidArgumentException;

/** Case-scoped source for the on-screen traffic-unit report and its Word export. */
final class UnidadesInformeService
{
    public const NARRATIVES = [
        'vehiculo' => ['sentido'=>'Sentido de circulación', 'recorrido'=>'Lugar y destino del recorrido efectuado'],
        'propietario' => [],
        'persona' => ['desplazamiento'=>'Sentido de desplazamiento', 'actividad'=>'Actividad que desarrollaba en el lugar', 'record'=>'Récord del conductor', 'sanciones'=>'Datos de sanciones', 'papeletas'=>'Detalles de papeletas impuestas', 'antecedentes'=>'Antecedentes policiales', 'requisitorias'=>'Requisitorias'],
    ];
    public function __construct(private PDO $pdo) {}
    private function rows(string $sql, array $params): array {
        $s=$this->pdo->prepare($sql); $s->execute($params); return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function load(int $case): array
    {
        $accident=$this->rows("SELECT a.*, fa.nombre AS fiscalia_nombre,
            CONCAT(fi.nombres,' ',fi.apellido_paterno,' ',fi.apellido_materno) AS fiscal_nombre, fi.cargo AS fiscal_cargo
            FROM accidentes_activos a LEFT JOIN fiscalia fa ON fa.id=a.fiscalia_id
            LEFT JOIN fiscales fi ON fi.id=a.fiscal_id WHERE a.id=?",[$case])[0]??null;
        if (!$accident) throw new RuntimeException('Expediente no disponible.');
        $accident['responsable_documento']=\App\Support\Access::profile($case);
        $vehicles=$this->rows("SELECT iv.id AS involucrado_id,iv.vehiculo_id,iv.orden_participacion,iv.tipo AS participacion_tipo,iv.observaciones AS participacion_observaciones,
            v.*,tv.nombre AS tipo_nombre,cv.descripcion AS categoria_nombre,cv.codigo AS categoria_codigo,
            car.nombre AS carroceria_nombre,mar.nombre AS marca_nombre,mo.nombre AS modelo_nombre
            FROM involucrados_vehiculos_activos iv JOIN vehiculos v ON v.id=iv.vehiculo_id
            LEFT JOIN tipos_vehiculo tv ON tv.id=v.tipo_id LEFT JOIN categoria_vehiculos cv ON cv.id=v.categoria_id
            LEFT JOIN carroceria_vehiculo car ON car.id=v.carroceria_id LEFT JOIN marcas_vehiculo mar ON mar.id=v.marca_id
            LEFT JOIN modelos_vehiculo mo ON mo.id=v.modelo_id WHERE iv.accidente_id=? ORDER BY iv.orden_participacion,iv.id",[$case]);
        $people=$this->rows("SELECT ip.*,p.*,ip.id AS involucrado_id,ip.observaciones AS participacion_observaciones,pr.Nombre AS rol_nombre
            FROM involucrados_personas_activos ip JOIN personas p ON p.id=ip.persona_id
            LEFT JOIN participacion_persona pr ON pr.Id=ip.rol_id WHERE ip.accidente_id=? ORDER BY ip.orden_persona,ip.id",[$case]);
        $docs=[];
        foreach (['rml'=>'documento_rml_activos','occiso'=>'documento_occiso_activos','manifestacion'=>'Manifestacion_activos','abogados'=>'abogados_activos'] as $key=>$table) {
            $docs[$key]=$this->rows("SELECT * FROM $table WHERE accidente_id=? ORDER BY id DESC",[$case]);
        }
        foreach (['lc'=>'documento_lc','dosaje'=>'documento_dosaje'] as $key=>$table) {
            $docs[$key]=$this->rows("SELECT d.* FROM $table d WHERE EXISTS (SELECT 1 FROM involucrados_personas_activos ip WHERE ip.accidente_id=? AND ip.persona_id=d.persona_id) ORDER BY d.id DESC",[$case]);
        }
        $vehicleDocs=$this->rows('SELECT d.* FROM documento_vehiculo_activos d WHERE EXISTS (SELECT 1 FROM involucrados_vehiculos_activos iv WHERE iv.accidente_id=? AND (d.involucrado_vehiculo_id=iv.id OR (d.involucrado_vehiculo_id IS NULL AND d.vehiculo_id=iv.vehiculo_id))) ORDER BY d.id DESC',[$case]);
        $owners=$this->rows("SELECT pv.*,pn.nombres AS nat_nombres,pn.apellido_paterno AS nat_apellido_paterno,pn.apellido_materno AS nat_apellido_materno,
            pn.tipo_doc AS nat_tipo_doc,pn.num_doc AS nat_num_doc,pn.domicilio AS nat_domicilio,pn.celular AS nat_celular,pn.email AS nat_email,
            pr.nombres AS rep_nombres,pr.apellido_paterno AS rep_apellido_paterno,pr.apellido_materno AS rep_apellido_materno,
            pr.tipo_doc AS rep_tipo_doc,pr.num_doc AS rep_num_doc,pr.domicilio AS rep_domicilio,pr.celular AS rep_celular,pr.email AS rep_email
            FROM propietario_vehiculo_activos pv LEFT JOIN personas pn ON pn.id=pv.propietario_persona_id
            LEFT JOIN personas pr ON pr.id=pv.representante_persona_id WHERE pv.accidente_id=? ORDER BY pv.id",[$case]);
        $families=$this->rows('SELECT ff.*,p.*,ff.id AS familiar_id FROM familiar_fallecido_activos ff JOIN personas p ON p.id=ff.familiar_persona_id WHERE ff.accidente_id=? ORDER BY ff.id',[$case]);
        $saved=$this->saved($case);
        return self::assemble($accident,$vehicles,$people,$docs,$vehicleDocs,$owners,$families,$saved);
    }
    public function saved(int $case): array {
        $row=$this->rows("SELECT contenido,version FROM accidente_analisis_informe WHERE accidente_id=? AND seccion='unidades'",[$case])[0]??[];
        $data=json_decode((string)($row['contenido']??'{}'),true,32,JSON_THROW_ON_ERROR);
        return ['version'=>(int)($row['version']??0),'data'=>is_array($data)?$data:[]];
    }
    public static function dashLines(string $text): array {
        $lines=array_map(static fn($line)=>trim(preg_replace('/^\s*[-–—•]\s*/u','',$line)),preg_split('/\R/',$text));
        return array_values(array_filter($lines,static fn($line)=>$line!==''));
    }
    public static function name(array $p, string $prefix=''): string {
        return trim(implode(' ',array_filter([$p[$prefix.'nombres']??'', $p[$prefix.'apellido_paterno']??'', $p[$prefix.'apellido_materno']??''])));
    }
    public static function role(array $p): string {return mb_strtolower(trim((string)($p['rol_nombre']??'')),'UTF-8');}
    public static function condition(array $p): string {
        $v=$p['lesion']??null;
        return CondicionPersona::esFallecido($v)?'Fallecido / Occiso':(CondicionPersona::esHerido($v)?'Lesionado':(CondicionPersona::esIleso($v)?'Ileso':'Sin condición registrada'));
    }
    public static function assemble(array $accident,array $vehicles,array $people,array $docs,array $vehicleDocs,array $owners,array $families,array $saved): array {
        $units=[]; $vehicleUnits=[];
        foreach ($vehicles as $v) {
            $combined=str_starts_with((string)($v['participacion_tipo']??''),'Combinado vehicular');
            $key=$combined?'combinado-'.($v['orden_participacion']??''):'vehiculo-'.$v['involucrado_id'];
            if (!isset($units[$key])) $units[$key]=['key'=>$key,'label'=>$v['orden_participacion']??'Unidad','combined'=>$combined,'vehicles'=>[],'people'=>[],'owners'=>[]];
            $v['docs']=array_values(array_filter($vehicleDocs,static fn($d)=>(int)($d['involucrado_vehiculo_id']??0)===(int)$v['involucrado_id'] || (empty($d['involucrado_vehiculo_id']) && (int)($d['vehiculo_id']??0)===(int)$v['vehiculo_id'])));
            $v['narrative']=$saved['data']['vehiculo'][(string)$v['involucrado_id']]??[];
            $units[$key]['vehicles'][]=$v;
            $vehicleUnits[(int)$v['vehiculo_id']]=$key;
            foreach ($owners as $o) if ((int)($o['vehiculo_inv_id']??0)===(int)$v['involucrado_id']) {
                $o['report_context']=$accident;
                $o['vehicle_plate']=$v['placa']??'';
                $o['narrative']=$saved['data']['propietario'][(string)($o['id']??0)]??[];
                $o['manifestaciones']=array_values(array_filter($docs['manifestacion']??[],static fn($d)=>in_array((int)($d['persona_id']??0),array_filter([(int)($o['propietario_persona_id']??0),(int)($o['representante_persona_id']??0)]),true)));
                $o['abogados']=array_values(array_filter($docs['abogados']??[],static fn($d)=>in_array((int)($d['persona_id']??0),array_filter([(int)($o['propietario_persona_id']??0),(int)($o['representante_persona_id']??0)]),true)));
                $units[$key]['owners'][]=$o;
            }
        }
        foreach ($people as $p) {
            $p['report_context']=$accident;
            $role=self::role($p); if (str_contains($role,'testig')) continue;
            if (!empty($p['snapshot_guardado'])) foreach ($p as $field=>$value) if (str_ends_with((string)$field,'_snapshot')) $p[substr($field,0,-9)]=$value;
            foreach ($docs as $kind=>$records) $p['docs'][$kind]=array_values(array_filter($records,static fn($d)=>(int)($d['persona_id']??0)===(int)$p['persona_id']));
            $p['families']=array_values(array_filter($families,static fn($f)=>(int)($f['fallecido_inv_id']??0)===(int)$p['involucrado_id']));
            foreach ($p['families'] as &$family) {
                $family['report_context']=$accident;
                $family['manifestaciones']=array_values(array_filter($docs['manifestacion']??[],static fn($d)=>(int)($d['persona_id']??0)===(int)$family['familiar_persona_id']));
                $family['abogados']=array_values(array_filter($docs['abogados']??[],static fn($d)=>(int)($d['persona_id']??0)===(int)$family['familiar_persona_id']));
            }
            unset($family);
            $p['narrative']=$saved['data']['persona'][(string)$p['involucrado_id']]??[];
            $key=$vehicleUnits[(int)($p['vehiculo_id']??0)]??'persona-'.$p['involucrado_id'];
            if (!isset($units[$key])) $units[$key]=['key'=>$key,'label'=>($p['rol_nombre']??'Involucrado').' · '.self::name($p),'combined'=>false,'vehicles'=>[],'people'=>[],'owners'=>[]];
            $units[$key]['people'][(int)$p['involucrado_id']]=$p;
        }
        foreach ($units as &$unit) {
            $unit['people']=array_values($unit['people']);
            usort($unit['people'],static fn($a,$b)=>(str_contains(self::role($a),'conduc')||str_contains(self::role($a),'chofer')?0:1)<=>(str_contains(self::role($b),'conduc')||str_contains(self::role($b),'chofer')?0:1));
            $unit['plates']=implode(' / ',array_map(static fn($v)=>self::plate($v),$unit['vehicles']));
            $unit['title']=$unit['vehicles']?($unit['combined']?'Combinado vehicular':($unit['vehicles'][0]['tipo_nombre']??'Vehículo')).' · '.$unit['plates']:$unit['label'];
        }
        unset($unit);
        return ['caseId'=>(int)$accident['id'],'accident'=>$accident,'units'=>array_values($units),'version'=>$saved['version'],'saved'=>$saved['data']];
    }
    public static function plate(array $v): string {
        $plate=trim((string)($v['placa']??'')); return $plate===''||str_starts_with($plate,'SPLACA')?'SIN PLACA':$plate;
    }
    public static function pairs(string $title,array $row,array $fields): array {
        $pairs=[];foreach ($fields as $label=>$key) $pairs[$label]=is_callable($key)?$key($row):($row[$key]??'');
        return ['type'=>'pairs','title'=>$title,'pairs'=>$pairs,'source'=>(string)($row['id']??'base'),'source_person_id'=>(int)($row['persona_id']??0)];
    }
    private static function text(string $title,string $text): array {return ['type'=>'text','title'=>$title,'text'=>$text];}
    public static function vehicleSections(array $v): array {
        $sections=[self::pairs('Características',$v,['Categoría'=>static fn($r)=>trim(($r['categoria_codigo']??'').' '.($r['categoria_nombre']??'')),'Marca'=>'marca_nombre','Modelo'=>'modelo_nombre','Color'=>'color','Año de fabricación'=>'anio','Carrocería'=>'carroceria_nombre','Serie / VIN'=>'serie_vin','Motor'=>'nro_motor']),
            self::pairs('Medidas',$v,['Longitud (m)'=>'largo_mm','Ancho (m)'=>'ancho_mm','Altura (m)'=>'alto_mm']),
            self::text('Sentido de circulación',(string)($v['narrative']['sentido']??'')),self::text('Lugar y destino del recorrido efectuado',(string)($v['narrative']['recorrido']??''))];
        foreach ($v['docs'] ?: [[]] as $doc) {
            $sections[]=self::pairs('Documentos',$doc,['Tarjeta de propiedad N.º'=>'numero_propiedad','Oficina registral'=>'sede_propiedad','Partida registral'=>'partida_propiedad','Título'=>'titulo_propiedad','SOAT N.º'=>'numero_soat','Aseguradora'=>'aseguradora_soat','Vigente desde'=>'vigente_soat','Vigente hasta'=>'vencimiento_soat','CITV N.º'=>'numero_revision','Certificadora'=>'certificadora_revision','CITV desde'=>'vigente_revision','CITV hasta'=>'vencimiento_revision']);
            $sections[]=self::pairs('Peritaje técnico y constatación de daños',$doc,['Certificado N.º'=>'numero_peritaje','Fecha'=>'fecha_peritaje','Perito'=>'perito_peritaje','Sistema eléctrico'=>'sistema_electrico_peritaje','Sistema de frenos'=>'sistema_frenos_peritaje','Sistema de dirección'=>'sistema_direccion_peritaje','Sistema de transmisión'=>'sistema_transmision_peritaje','Sistema de suspensión'=>'sistema_suspension_peritaje','Planta motriz'=>'planta_motriz_peritaje','Otros'=>'otros_peritaje','Daños constatados'=>'danos_peritaje']);
        }
        return $sections;
    }
    public static function lawSection(array $p,string $title='Generales de ley'): array {
        return self::pairs($title,$p,['Nombres y apellidos'=>static fn($r)=>self::name($r),'Documento'=>static fn($r)=>trim(($r['tipo_doc']??'').' '.($r['num_doc']??'')),'Edad'=>'edad','Fecha de nacimiento'=>'fecha_nacimiento','Natural de'=>static fn($r)=>implode(' / ',array_filter([$r['departamento_nac']??'',$r['provincia_nac']??'',$r['distrito_nac']??''])),'Nacionalidad'=>'nacionalidad','Estado civil'=>'estado_civil','Ocupación'=>'ocupacion','Grado de instrucción'=>'grado_instruccion','Domicilio'=>'domicilio','Celular'=>'celular','Correo electrónico'=>'email']);
    }
    public static function manifestation(array $rows,array $lawyers=[],array $context=[]): array {
        if (!$rows) return [self::text('Manifestación','')];
        return array_map(static function($row)use($lawyers,$context){
            $block=self::pairs('Manifestación',$row,['Fecha'=>'fecha','Hora de inicio'=>'horario_inicio','Hora de término'=>'hora_termino','Modalidad'=>'modalidad']);
            $block['context']=$context;
            $block['lawyers']=array_values(array_filter($lawyers,static fn($lawyer)=>(int)($lawyer['persona_id']??0)===(int)($row['persona_id']??0)));
            return $block;
        },$rows);
    }
    public static function personSections(array $p): array {
        $sections=[self::lawSection($p)]; $driver=str_contains(self::role($p),'conduc')||str_contains(self::role($p),'chofer');
        $passenger=str_contains(self::role($p),'pasaj')||str_contains(self::role($p),'ocup');
        if($passenger&&!CondicionPersona::esFallecido($p['lesion']??null)){
            $sections=array_merge($sections,self::manifestation($p['docs']['manifestacion']??[],$p['docs']['abogados']??[],$p['report_context']??[]));
            if(CondicionPersona::esHerido($p['lesion']??null)){
                foreach(($p['docs']['rml']??[]) ?: [[]] as $r){
                    $medical=self::pairs('Informe de Medicina Legal',$r,[
                        'Número del informe'=>'numero','Fecha'=>'fecha','Atención facultativa'=>'atencion_facultativo',
                        'Incapacidad médico legal'=>'incapacidad_medico','Lesiones ocasionadas'=>'lesiones',
                        'Oficio que solicitó el informe médico'=>'oficio_solicitud','Nosocomio donde fue atendido'=>'nosocomio',
                        'Observaciones'=>'observaciones',
                    ]);
                    $medical['key']='certificado-medico-legal-'.($r['id']??'base');
                    $sections[]=$medical;
                }
            }
            return $sections;
        }

        if (str_contains(self::role($p),'peat')) foreach (['desplazamiento','actividad'] as $key) $sections[]=self::text(self::NARRATIVES['persona'][$key],(string)($p['narrative'][$key]??''));
        if (!CondicionPersona::esFallecido($p['lesion']??null)) $sections=array_merge($sections,self::manifestation($p['docs']['manifestacion']??[],$p['docs']['abogados']??[],$p['report_context']??[]));
        foreach ($p['docs']['abogados']??[] as $lawyer) {
            $included=!CondicionPersona::esFallecido($p['lesion']??null)&&array_filter($p['docs']['manifestacion']??[],static fn($row)=>(int)($row['persona_id']??0)===(int)($lawyer['persona_id']??0));
            if($included)continue;
            $sections[]=self::pairs('Abogado defensor',$lawyer,['Nombre'=>static fn($r)=>self::name($r),'Colegiatura'=>'colegiatura','Registro'=>'registro','Domicilio procesal'=>'domicilio_procesal','Celular'=>'celular','Correo'=>'email']);
        }
        if ($driver) {
            if (empty($p['docs']['lc'])) $sections[]=self::text('Licencia de conducir','');
            foreach ($p['docs']['lc']??[] as $lc) $sections[]=self::pairs('Licencia de conducir',$lc,['Número'=>'numero','Clase'=>'clase','Categoría'=>'categoria','Expedido por'=>'expedido_por','Vigente desde'=>'vigente_desde','Vigente hasta'=>'vigente_hasta','Restricciones'=>'restricciones']);
        }
        if (empty($p['docs']['dosaje'])) $sections[]=self::text('Dosaje etílico','');
        foreach ($p['docs']['dosaje']??[] as $d) $sections[]=self::pairs('Dosaje etílico',$d,['Certificado N.º'=>'numero','Registro'=>'numero_registro','Fecha de extracción'=>'fecha_extraccion','Resultado cualitativo'=>'resultado_cualitativo','Resultado cuantitativo'=>'resultado_cuantitativo','Lectura'=>'leer_cuantitativo','Observaciones'=>'observaciones']);
        if (!CondicionPersona::esFallecido($p['lesion']??null)) {
            if (empty($p['docs']['rml'])) $sections[]=self::text('Certificado médico legal','');
            foreach ($p['docs']['rml']??[] as $r) $sections[]=self::pairs('Certificado médico legal',$r,['Número'=>'numero','Fecha'=>'fecha','Atención facultativa'=>'atencion_facultativo','Incapacidad médico legal'=>'incapacidad_medico','Observaciones'=>'observaciones']);
        } else {
            foreach ($p['families']??[] as $f) {
                $sections[]=self::lawSection($f,'Familiar más cercano · '.($f['parentesco']??''));
                foreach(self::manifestation($f['manifestaciones']??[],$f['abogados']??[],$f['report_context']??[]) as $manifest){$manifest['title']='Manifestación del familiar';$manifest['source_person_id']=(int)($f['familiar_persona_id']??0);$sections[]=$manifest;}
            }
            if (empty($p['families'])) $sections[]=self::text('Familiar más cercano','');
            foreach (($p['docs']['occiso']??[]) ?: [[]] as $o) {
                $sections[]=self::pairs('Acta de levantamiento de cadáver',$o,['Fecha'=>'fecha_levantamiento','Hora'=>'hora_levantamiento','Lugar'=>'lugar_levantamiento','Posición del cuerpo'=>'posicion_cuerpo_levantamiento','Médico legista'=>'legista_levantamiento','CMP'=>'cmp_legista','Descripción de lesiones'=>'lesiones_levantamiento','Diagnóstico presuntivo de muerte'=>'presuntivo_levantamiento','Observaciones'=>'observaciones_levantamiento']);
                $sections[array_key_last($sections)]['context']=$p['report_context']??[];
                $sections[]=self::pairs('Informe pericial de recepción de cadáver',$o,['Número'=>'numero_pericial','Fecha'=>'fecha_pericial','Observaciones'=>'observaciones_pericial']);
                $sections[array_key_last($sections)]['deceased_name']=self::name($p);
                $sections[]=self::pairs('Protocolo de necropsia',$o,['Número'=>'numero_protocolo','Fecha'=>'fecha_protocolo','Lesiones'=>'lesiones_protocolo','Diagnóstico'=>'presuntivo_protocolo','Alcohol etílico en sangre'=>static fn($r)=>\App\Support\DosajeNecropsia::fields((string)($r['dosaje_protocolo']??''))['dosaje_sangre_protocolo'],'Alcohol etílico en humor vítreo'=>static fn($r)=>\App\Support\DosajeNecropsia::fields((string)($r['dosaje_protocolo']??''))['dosaje_humor_vitreo_protocolo'],'Alcohol etílico en orina'=>static fn($r)=>\App\Support\DosajeNecropsia::fields((string)($r['dosaje_protocolo']??''))['dosaje_orina_protocolo'],'Dosaje sin muestra especificada'=>static fn($r)=>\App\Support\DosajeNecropsia::fields((string)($r['dosaje_protocolo']??''))['dosaje_sin_muestra_protocolo'],'Toxicológico'=>'toxicologico_protocolo']);
                $sections[]=self::pairs('Epicrisis',$o,['Nosocomio'=>'nosocomio_epicrisis','Historia clínica'=>'numero_historia_epicrisis','Tratamiento'=>'tratamiento_epicrisis','Fecha de fallecimiento'=>'fecha_fallecimiento_epicrisis','Hora de alta o fallecimiento'=>'hora_alta_epicrisis']);
            }
        }
        if ($driver) foreach (['record','sanciones','papeletas'] as $key) $sections[]=self::text(self::NARRATIVES['persona'][$key],(string)($p['narrative'][$key]??''));
        if(!$passenger) foreach (['antecedentes','requisitorias'] as $key) $sections[]=self::text(self::NARRATIVES['persona'][$key],(string)($p['narrative'][$key]??''));
        return $sections;
    }
    public static function ownerSections(array $o): array {
        $sections=[self::pairs('Propietario del vehículo · '.($o['vehicle_plate']??''),$o,['Tipo de propietario'=>'tipo_propietario','Nombre'=>static fn($r)=>($r['tipo_propietario']??'')==='JURIDICA'?($r['razon_social']??''):self::name($r,'nat_'),'Documento'=>static fn($r)=>($r['tipo_propietario']??'')==='JURIDICA'?($r['ruc']??''):trim(($r['nat_tipo_doc']??'').' '.($r['nat_num_doc']??'')),'Domicilio'=>static fn($r)=>($r['tipo_propietario']??'')==='JURIDICA'?($r['domicilio_fiscal']??''):($r['nat_domicilio']??''),'Celular'=>'nat_celular','Correo'=>'nat_email','Representante legal'=>static fn($r)=>self::name($r,'rep_'),'Documento del representante'=>static fn($r)=>trim(($r['rep_tipo_doc']??'').' '.($r['rep_num_doc']??'')),'Domicilio del representante'=>'rep_domicilio','Celular del representante'=>'rep_celular','Correo del representante'=>'rep_email'])];
        $sections=array_merge($sections,self::manifestation($o['manifestaciones']??[],$o['abogados']??[],$o['report_context']??[]));
        foreach ($o['abogados']??[] as $a) {
            if(array_filter($o['manifestaciones']??[],static fn($row)=>(int)($row['persona_id']??0)===(int)($a['persona_id']??0)))continue;
            $sections[]=self::pairs('Abogado del propietario o representante',$a,['Nombre'=>static fn($r)=>self::name($r),'Colegiatura'=>'colegiatura','Registro'=>'registro','Domicilio procesal'=>'domicilio_procesal','Celular'=>'celular','Correo'=>'email']);
        }
        return $sections;
    }
    public function save(int $case,string $kind,int $id,int $version,array $input): int {
        if (!isset(self::NARRATIVES[$kind]) || $id<=0 || $version<0) throw new InvalidArgumentException('Apartado no válido.');
        $table=match($kind){'vehiculo'=>'involucrados_vehiculos_activos','propietario'=>'propietario_vehiculo_activos',default=>'involucrados_personas_activos'};
        $row=$this->rows("SELECT * FROM $table WHERE accidente_id=? AND id=?",[$case,$id])[0]??null;
        if (!$row) throw new InvalidArgumentException('El registro no pertenece a este expediente.');
        $drafts=$input['apartados']??[];unset($input['apartados']);
        $drafts=self::validateDrafts($drafts);
        $clean=[];
        foreach ($input as $key=>$value) {
            if (!isset(self::NARRATIVES[$kind][$key])) throw new InvalidArgumentException('Campo no válido.');
            if (!is_string($value)||mb_strlen($value)>20000) throw new InvalidArgumentException('Cada texto admite hasta 20 000 caracteres.');
            $clean[$key]=trim($value);
        }
        if (array_diff(array_keys($input),array_keys($clean))) throw new InvalidArgumentException('Campo no válido.');
        $saved=$this->saved($case);
        if ($saved['version']!==$version) throw new RuntimeException('Estos textos cambiaron. Copia tus cambios y recarga la página antes de guardar.',409);
        $saved['data'][$kind][(string)$id]=array_replace($saved['data'][$kind][(string)$id]??[],$clean);
        foreach($drafts as $key=>$draft){
            if($draft===null)unset($saved['data'][$kind][(string)$id]['apartados'][$key]);
            else $saved['data'][$kind][(string)$id]['apartados'][$key]=$draft;
        }
        $json=json_encode($saved['data'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if ($version===0) {
            try {$stmt=$this->pdo->prepare("INSERT INTO accidente_analisis_informe (accidente_id,seccion,contenido) VALUES (?,'unidades',?)");$stmt->execute([$case,$json]);}
            catch (\PDOException $e) {if ($e->getCode()==='23000') throw new RuntimeException('Otro usuario guardó estos textos. Copia tus cambios y recarga la página.',409);throw $e;}
        } else {
            $stmt=$this->pdo->prepare("UPDATE accidente_analisis_informe SET contenido=?,version=version+1 WHERE accidente_id=? AND seccion='unidades' AND version=?");$stmt->execute([$json,$case,$version]);
            if (!$stmt->rowCount()) throw new RuntimeException('Estos textos cambiaron. Copia tus cambios y recarga la página.',409);
        }
        return $version+1;
    }
    public static function validateDrafts(mixed $drafts): array {
        if(!is_array($drafts)||count($drafts)>100)throw new InvalidArgumentException('Apartados no válidos.');
        foreach($drafts as $key=>$draft){
            if(!is_string($key)||!preg_match('/^[a-z0-9-]{1,180}$/D',$key))throw new InvalidArgumentException('Apartado no válido.');
            if($draft===null)continue;
            if(!is_array($draft)||count($draft)!==1)throw new InvalidArgumentException('Contenido del apartado no válido.');
            if(isset($draft['texto'])){
                if(!is_string($draft['texto'])||mb_strlen($draft['texto'])>20000)throw new InvalidArgumentException('El texto admite hasta 20 000 caracteres.');
                $drafts[$key]['texto']=trim($draft['texto']);
            }elseif(isset($draft['campos'])){
                if(!is_array($draft['campos'])||count($draft['campos'])>40)throw new InvalidArgumentException('Campos no válidos.');
                foreach($draft['campos'] as $label=>$value){
                    if(!is_string($label)||mb_strlen($label)>160||!is_string($value)||mb_strlen($value)>20000)throw new InvalidArgumentException('Campo no válido.');
                    $drafts[$key]['campos'][$label]=trim($value);
                }
            }elseif(isset($draft['filas'])){
                if(!is_array($draft['filas'])||!array_is_list($draft['filas'])||count($draft['filas'])>200)throw new InvalidArgumentException('La tabla admite hasta 200 filas.');
                foreach($draft['filas'] as $index=>$row){
                    if(!is_array($row)||array_diff(array_keys($row),['Entidad','Papeleta','Fecha PIT','Falta']))throw new InvalidArgumentException('Fila no válida.');
                    foreach(['Entidad','Papeleta','Fecha PIT','Falta'] as $field){
                        $value=$row[$field]??'';
                        if(!is_string($value)||mb_strlen($value)>2000)throw new InvalidArgumentException('Campo de papeleta no válido.');
                        $drafts[$key]['filas'][$index][$field]=trim($value);
                    }
                }
            }else throw new InvalidArgumentException('Contenido del apartado no válido.');
        }
        if(strlen(json_encode($drafts,JSON_THROW_ON_ERROR))>500000)throw new InvalidArgumentException('El apartado es demasiado extenso.');
        return $drafts;
    }
    public static function imagePath(string $relative): ?string {
        if ($relative===''||preg_match('~^(?:[a-z]+:|/|\\\\)~i',$relative)) return null;
        $root=dirname(__DIR__,2);$path=realpath($root.'/'.$relative);$uploads=realpath($root.'/uploads');
        if (!$path||!$uploads||!str_starts_with($path,$uploads.DIRECTORY_SEPARATOR)||!is_file($path)) return null;
        $info=@getimagesize($path);return $info && in_array($info['mime'],['image/jpeg','image/png','image/gif','image/webp'],true)?$path:null;
    }
}
