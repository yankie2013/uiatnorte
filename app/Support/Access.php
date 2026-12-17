<?php
declare(strict_types=1);
namespace App\Support;
use App\Database\Database;
use PDO;
use RuntimeException;

final class Access
{
    private const CATALOG_CREATE_PAGES = [
        'oficio_firmantes.php', 'oficio_entidad_nuevo.php', 'oficio_subentidad_nuevo.php', 'oficio_persona_entidad_nuevo.php',
        'oficio_asunto_nuevo.php', 'oficio_cargo_nuevo.php', 'oficio_oficial_ano_nuevo.php',
        'add_catalogo.php', 'involucrados_vehiculos_nuevo.php',
    ];
    public const ROLES = ['admin'=>'Administrador','jefe_emi'=>'JEFE EMI','adjunto'=>'ADJUNTO','secretaria'=>'Secretaría','administracion'=>'Administración','guardia'=>'Comandante de guardia','viewer'=>'Consulta (anterior)','editor'=>'Consulta (anterior)'];
    public static function actor(): array { Database::connection(); return $_SESSION['user'] ?? []; }
    public static function id(): int { return (int)(self::actor()['id'] ?? 0); }
    public static function role(): string { return (string)(self::actor()['rol'] ?? ''); }
    public static function admin(): bool { return self::role()==='admin'; }
    /** Personal workspace only; general consultation and edit permissions remain separate. */
    public static function workspacePredicate(string $alias = 'a'): string {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $alias)) {
            throw new \InvalidArgumentException('Alias SQL inválido.');
        }
        $actor = self::actor();
        $id = (int)($actor['id'] ?? 0);
        if ($id <= 0) return '1=0';
        return match ($actor['rol'] ?? '') {
            'admin' => '1=1',
            'jefe_emi' => "$alias.responsable_id = $id",
            'adjunto' => "EXISTS (SELECT 1 FROM expediente_colaboradores workspace_ec WHERE workspace_ec.accidente_id = $alias.id AND workspace_ec.usuario_id = $id AND workspace_ec.revocado_en IS NULL)",
            'guardia' => "EXISTS (SELECT 1 FROM comunicaciones_guardia workspace_cg WHERE workspace_cg.accidente_id = $alias.id AND workspace_cg.creado_por = $id AND workspace_cg.eliminado_en IS NULL)",
            'secretaria', 'administracion' => "EXISTS (SELECT 1 FROM expediente_transferencias workspace_archive WHERE workspace_archive.accidente_id = $alias.id AND workspace_archive.destino_id = $id AND workspace_archive.tipo = 'archivo' AND workspace_archive.estado = 'aceptada')",
            default => '1=0',
        };
    }
    public static function canViewWorkspaceCase(int $case): bool {
        $role = self::role();
        if ($role === 'admin' || in_array($role, ['viewer','editor'], true)) return true;
        // Archivo consulta solo sus expedientes aceptados; Guardia conserva sus tarjetas y registro guiado.
        if (!in_array($role, ['jefe_emi','adjunto','secretaria','administracion'], true)) return false;
        $predicate = self::workspacePredicate('a');
        $s = Database::connection()->prepare("SELECT 1 FROM accidentes_activos a WHERE a.id=? AND ($predicate) LIMIT 1");
        $s->execute([$case]);
        return (bool)$s->fetchColumn();
    }
    public static function requireWorkspaceCase(int $case): void {
        if ($case <= 0 || !self::canViewWorkspaceCase($case)) {
            http_response_code(403);
            exit(self::role()==='guardia' ? 'Guardia solo puede consultar las tarjetas de sus registros.' : 'No tienes autorización para abrir este expediente fuera de tu espacio de trabajo. Puedes consultarlo desde el buscador general.');
        }
    }
    public static function canOpenInvestigationCase(int $case): bool {
        return !in_array(self::role(), ['secretaria','administracion'], true) && self::canViewWorkspaceCase($case);
    }
    public static function requireInvestigationCase(int $case): void {
        if (!self::canOpenInvestigationCase($case)) {
            http_response_code(403);
            exit('Archivo permite consultar la ficha del expediente, sin abrir el espacio de edición.');
        }
    }
    public static function canEdit(int $case): bool {
        $s=Database::connection()->prepare('SELECT rbac_case(?)');$s->execute([$case]);return (bool)$s->fetchColumn();
    }
    public static function requireEdit(int $case): void { if(!self::canEdit($case)) throw new RuntimeException('Solo el responsable o un adjunto con colaboración activa puede editar este expediente.'); }
    public const PARTICIPANT_DELETE_TABLES = [
        'citacion_listar.php' => 'citacion',
        'citacion_rapida.php' => 'citacion',
        'involucrados_personas_eliminar.php' => 'involucrados_personas',
        'involucrados_vehiculos_eliminar.php' => 'involucrados_vehiculos',
        'familiar_fallecido_eliminar.php' => 'familiar_fallecido',
        'propietario_vehiculo_eliminar.php' => 'propietario_vehiculo',
        'abogado_eliminar.php' => 'abogados',
        'policial_interviniente_eliminar.php' => 'policial_interviniente',
    ];
    public const CASE_RECORD_DELETE_TABLES = [
        'itp_eliminar.php' => 'itp',
        'documento_occiso_eliminar.php' => 'documento_occiso',
        'oficios_eliminar.php' => 'oficios',
        'documento_recibido_eliminar.php' => 'documentos_recibidos',
        'acta_entrega_vehiculo_eliminar.php' => 'actas',
        'acta_visualizacion_eliminar.php' => 'actas_visualizacion',
    ];
    public static function caseRecordDeletionCase(string $script, int $id): int {
        $table = self::CASE_RECORD_DELETE_TABLES[$script] ?? null;
        if (!$table || $id <= 0) return 0;
        $stmt = Database::connection()->prepare("SELECT accidente_id FROM `$table` WHERE id=?");
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn();
    }
    public static function requireDeleteCaseRecord(int $case): void {
        if (!self::canDeleteCaseRecord($case)) throw new RuntimeException('Solo el administrador o el JEFE EMI responsable del expediente puede eliminar este registro.');
    }
    public static function participantDeletionCase(string $script, int $id, array $citationIds = []): int {
        $table = self::PARTICIPANT_DELETE_TABLES[$script] ?? null;
        if ($script === 'citacion_listar.php' && $citationIds !== []) {
            $ids = array_values(array_unique(array_map('intval', $citationIds)));
            if (count($ids) > 500 || min($ids) <= 0) return 0;
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $s = Database::connection()->prepare("SELECT id, accidente_id FROM citacion WHERE id IN ($marks)");
            $s->execute($ids);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
            $cases = array_unique(array_column($rows, 'accidente_id'));
            // Resolver desde los registros, nunca desde el expediente enviado por el cliente.
            return count($rows) === count($ids) && count($cases) === 1 ? (int) reset($cases) : 0;
        }
        if ($table === null || $id <= 0) return 0;
        $s = Database::connection()->prepare("SELECT accidente_id FROM `$table` WHERE id=?");
        $s->execute([$id]);
        return (int) $s->fetchColumn();
    }
    public static function canDeleteCaseRecord(int $case): bool {
        if (self::admin()) return true;
        if (self::role() !== 'jefe_emi' || $case <= 0) return false;
        $s = Database::connection()->prepare("SELECT 1 FROM accidentes_activos a JOIN usuarios u ON u.id=a.responsable_id WHERE a.id=? AND u.id=? AND u.activo=1 AND u.rol='jefe_emi'");
        $s->execute([$case, self::id()]);
        return (bool) $s->fetchColumn();
    }
    public static function canDeleteExpedienteRow(array $row): bool {
        if ((int)($row['id'] ?? 0) <= 0 || !empty($row['eliminado_en'])) return false;
        return self::admin() || (self::role()==='jefe_emi' && (int)($row['responsable_id'] ?? 0)===self::id() && self::id()>0);
    }
    public static function canDeleteExpediente(int $case): bool {
        $s=Database::connection()->prepare('SELECT id,responsable_id,eliminado_en FROM accidentes WHERE id=?');
        $s->execute([$case]);
        return self::canDeleteExpedienteRow($s->fetch(PDO::FETCH_ASSOC) ?: []);
    }
    public static function canDeletePendingTask(int $case): bool {
        if (self::admin()) return true;
        if (self::role() !== 'jefe_emi' || $case <= 0) return false;
        $s = Database::connection()->prepare('SELECT 1 FROM accidentes_activos WHERE id=? AND responsable_id=?');
        $s->execute([$case, self::id()]);
        return (bool) $s->fetchColumn();
    }
    public static function requireDeletePendingTask(int $case): void {
        if (!self::canDeletePendingTask($case)) throw new RuntimeException('Solo el administrador o el JEFE EMI encargado del expediente puede eliminar esta tarea pendiente.');
    }
    public static function csrf(): string {
        if(empty($_SESSION['rbac_csrf']))$_SESSION['rbac_csrf']=bin2hex(random_bytes(32));
        return $_SESSION['rbac_csrf'];
    }
    public static function checkCsrf(): void {
        $value=(string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if(!hash_equals(self::csrf(),$value)) throw new RuntimeException('La sesión del formulario venció. Recarga la página.');
    }
    public static function guardEditable(array $row, int $actor, string $role, ?int $now=null): bool {
        return empty($row['eliminado_en']) && ($role==='admin' || ($role==='guardia' && (int)$row['creado_por']===$actor && empty($row['eliminado_en']) && ($now ?? time()) < strtotime($row['registrado_en'])+43200));
    }
    public static function profile(int $case): array {
        $s=Database::connection()->prepare("SELECT COALESCE(investigador.nombre,u.nombre) nombre,COALESCE(investigador.grado,u.grado) grado,COALESCE(investigador.cip,u.cip) cip,COALESCE(investigador.cargo,u.cargo) cargo,COALESCE(investigador.unidad,u.unidad) unidad,COALESCE(investigador.telefono,u.telefono) telefono,COALESCE(investigador.email,u.email) email
            FROM accidentes a JOIN usuarios u ON u.id=a.responsable_id
            LEFT JOIN expediente_transferencias archivo ON archivo.id=(SELECT MAX(t.id) FROM expediente_transferencias t WHERE t.accidente_id=a.id AND t.destino_id=a.responsable_id AND t.tipo='archivo' AND t.estado='aceptada')
            LEFT JOIN usuarios investigador ON investigador.id=archivo.origen_id WHERE a.id=?");$s->execute([$case]);
        return $s->fetch() ?: ['nombre'=>'Responsable pendiente de asignación','grado'=>'','cip'=>'','cargo'=>'','unidad'=>'DEPIAT'];
    }
    public static function documentProfile(array $document): array {
        $snapshot = json_decode((string)($document['responsable_documento'] ?? ''), true);
        if (!empty($document['gestion']) && !is_array($snapshot)) return ['nombre'=>'','grado'=>'','cip'=>'','cargo'=>'','unidad'=>'','telefono'=>'','email'=>''];
        return is_array($snapshot) ? $snapshot : self::profile((int)($document['accidente_id'] ?? 0));
    }
    public static function greeting(int $case = 0): string {
        $user = self::actor();
        $grade = preg_replace('/[.\s]+/u', ' ', trim((string)($user['grado'] ?? ''))) ?? '';
        $name = trim((string)($user['nombre'] ?? 'Personal policial'));
        return CitacionWhatsApp::salutation().', le saluda '.trim($grade.' '.$name);
    }
    public static function requestGuard(): void {
        if(PHP_SAPI==='cli')return;
        $script=basename((string)($_SERVER['SCRIPT_NAME']??''));
        if(in_array($script,['login.php','logout.php','cambiar_clave.php','session_keepalive.php','session_resume.php'],true))return;
        if(!self::id()) { http_response_code(401); exit('Inicia sesión para continuar.'); }
        if (in_array($script, ['catalogos.php', 'oficio_entidad_editar.php'], true) && !self::admin()) {
            http_response_code(403);
            exit('La administración y edición de catálogos está reservada al administrador.');
        }
        if (!self::admin() && in_array($script, ['persona_listar.php','vehiculo_listar.php','comisarias_listar.php','comisarias_nuevo.php','comisarias_editar.php','comisarias_eliminar.php','oficio_entidades_listar.php'], true)) {
            http_response_code(403);
            exit('Este directorio está reservado al administrador.');
        }
        if (preg_match('/^word_oficio.*\.php$/D', $script) && (int)($_GET['oficio_id'] ?? 0) > 0) {
            $check = Database::connection()->prepare('SELECT accidente_id FROM oficios WHERE id = ?');
            $check->execute([(int)$_GET['oficio_id']]);
            $office = $check->fetch(PDO::FETCH_ASSOC);
            if ($office && empty($office['accidente_id'])) {
                http_response_code(403);
                exit('La descarga de Word requiere un caso relacionado con sus datos completos.');
            }
        }
        $action=implode(' ',array_filter([$_POST['action']??'',$_POST['accion']??'',$_POST['do']??'',$_GET['action']??'',$_GET['accion']??''], 'is_scalar'));
        $deleting=preg_match('/eliminar|delete|_delete|\bdel\b|\bborrar\b/i',$script.' '.$action);
        $caseDeletion = $deleting && ($script==='accidente_eliminar.php' || (in_array($script,['gestion_expedientes.php','expediente_estado.php'],true) && trim($action)==='eliminar'));
        if ($caseDeletion && !self::canDeleteExpediente((int)($_POST['id'] ?? $_GET['id'] ?? 0))) {
            http_response_code(403); exit('Solo el administrador o el JEFE EMI responsable puede eliminar este expediente.');
        }
        $pendingTaskDeletion = $deleting && in_array($script, ['diligenciapendiente_eliminar.php', 'diligenciapendiente_listar.php', 'diligenciapendiente_ver.php'], true);
        if ($pendingTaskDeletion && !self::admin()) {
            $taskId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
            $task = Database::connection()->prepare('SELECT accidente_id FROM diligencias_pendientes_activos WHERE id=?');
            $task->execute([$taskId]);
            if (!self::canDeletePendingTask((int) $task->fetchColumn())) { http_response_code(403); exit('Solo el encargado del expediente puede eliminar esta tarea pendiente.'); }
        }
        $participantDeletion = $deleting && isset(self::PARTICIPANT_DELETE_TABLES[$script]);
        if ($participantDeletion && !self::canDeleteCaseRecord(self::participantDeletionCase($script, (int) ($_GET['id'] ?? $_POST['id'] ?? 0), (array) ($_POST['citacion_ids'] ?? [])))) {
            http_response_code(403); exit('Solo el administrador o el JEFE EMI encargado del expediente puede eliminar este registro.');
        }
        $caseRecordDeletion = $deleting && isset(self::CASE_RECORD_DELETE_TABLES[$script]);
        if ($caseRecordDeletion && !self::canDeleteCaseRecord(self::caseRecordDeletionCase($script, (int) ($_GET['id'] ?? $_POST['id'] ?? $_GET['itp_id'] ?? $_POST['itp_id'] ?? 0)))) {
            http_response_code(403); exit('Solo el responsable del expediente o el administrador puede eliminar este registro.');
        }
        if($deleting && !self::admin() && !$pendingTaskDeletion && !$participantDeletion && !$caseRecordDeletion && !$caseDeletion) {http_response_code(403);exit('Solo el administrador puede eliminar registros.');}
        // Se bloquean también las rutas de diagnóstico que realizan escrituras sin un formulario.
        if(preg_match('/^(tmp_|test_|.*_diag\.php|.*_debug\.php)/',$script) && !self::admin()) {header('Location: index.php', true, 303);exit;}
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        if($post) {
            try {self::checkCsrf();} catch(\Throwable $e){
                http_response_code(419);
                if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
                    header('Content-Type: application/json; charset=utf-8');
                    exit(json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
                }
                exit($e->getMessage());
            }
        }
        if($deleting && !$post && $script!=='accidente_eliminar.php' && !$pendingTaskDeletion) {
            echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Confirmar eliminación</title><body><h1>Eliminar registro</h1><p>Confirme la eliminación del registro. El historial conservará el registro eliminado.</p><form method="post">';
            foreach($_GET as $key=>$value) if(is_scalar($value))echo '<input type="hidden" name="'.htmlspecialchars((string)$key,ENT_QUOTES).'" value="'.htmlspecialchars((string)$value,ENT_QUOTES).'">';
            echo '<input type="hidden" name="_csrf" value="'.self::csrf().'"><input type="hidden" name="confirm" value="1"><button>Confirmar eliminación</button></form></body></html>';exit;
        }

        $guardiaCreation = self::role()==='guardia' && in_array($script,['accidente_nuevo.php','involucrados_vehiculos_nuevo.php','involucrados_personas_nuevo.php','persona_nuevo.php','persona_identificar_nn.php','vehiculo_nuevo.php','involucrados_personas_editar.php','involucrados_vehiculos_editar.php','guardia_fallecimiento.php','doc_lc_nuevo.php','doc_lc_editar.php','documento_vehiculo_nuevo.php','documento_vehiculo_editar.php'],true);
        $newPage=in_array($script,['gestion_expedientes.php','guardia_registro.php','guardia.php','usuarios_gestion.php','estadisticas.php'],true);
        $catalogCreationPage = in_array($script, self::CATALOG_CREATE_PAGES, true);
        $catalogAjaxCreate = $script === 'involucrados_vehiculos_nuevo.php'
            && preg_match('/^crear_(categoria|tipo|carroceria|marca|modelo)$/', (string) ($_GET['ajax'] ?? '')) === 1;
        if($post && !$newPage && !in_array($script,['buscar_dni.php','buscar_placa.php','buscar_personas_nombre.php','documento_recibido_analizar_ia.php'],true)) {
            if(in_array(self::role(),['secretaria','administracion','viewer','editor','guardia'],true) && !$catalogCreationPage && !$catalogAjaxCreate && !$guardiaCreation && $script!=='expedientes_recepcion.php' && !in_array($script, ['oficios_nuevo.php','oficios_editar.php'], true)) {http_response_code(403);exit('Este perfil tiene acceso de consulta. Guardia registra y corrige desde Comunicaciones.');}
        }
    }
}
