<?php
if (session_status() === PHP_SESSION_NONE) {
    // Cookie de sesión más segura: no accesible desde JavaScript y limitada al mismo sitio
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// ---------- Protección CSRF ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string {
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

function csrf_exigir(): void {
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
        http_response_code(403);
        die('Solicitud no válida (token de seguridad). Recarga la página e inténtalo de nuevo.');
    }
}
date_default_timezone_set('America/Bogota');

function tienePermiso(array $rolesPermitidos): bool {
    $rolActual = $_SESSION['rol'] ?? 'invitado';
    return in_array($rolActual, $rolesPermitidos, true);
}

// 1. LOGIN (Todos) - Carga toda la info en $_SESSION en una sola consulta
function login(mysqli $conexion, string $usuarioInput, string $clave): array {
    // 1. Consulta básica únicamente a la tabla usuarios
    $sql = "SELECT id, usuario, password, rol, codigo_estudiante, cedula_profesor 
            FROM usuarios 
            WHERE usuario = ? AND Activo = 'S' 
            LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("s", $usuarioInput);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Si no existe o la clave no coincide, salimos de inmediato
    if (!$user || !password_verify($clave, $user['password'])) {
        return ['ok' => false, 'mensaje' => 'Usuario o contraseña incorrectos.'];
    }

    // Valores por defecto en sesión
    $nombre   = 'Administrador';
    $facultad = null;
    $rol      = strtolower($user['rol']);

    // 2. Si es estudiante, consulta directa por llave primaria
    if (!empty($user['codigo_estudiante'])) {
        $cod = (int)$user['codigo_estudiante'];
        $est = $conexion->query("SELECT nombre, nombre_facultad FROM estudiante WHERE codigo = $cod")->fetch_assoc();
        if ($est) {
            $nombre   = $est['nombre'];
            $facultad = $est['nombre_facultad'];
        }
    }

    // 3. Si es profesor o decano, consulta directa por llave primaria
    if (!empty($user['cedula_profesor'])) {
        $ced = (int)$user['cedula_profesor'];
        $prof = $conexion->query("SELECT nombre FROM profesor WHERE cedula = $ced")->fetch_assoc();
        if ($prof) {
            $nombre = $prof['nombre'];
        }

        // Si es decano, buscamos qué facultad dirige
        if ($rol === 'decano') {
            $fac = $conexion->query("SELECT nombre FROM facultad WHERE cedula_profesor = $ced LIMIT 1")->fetch_assoc();
            $facultad = $fac['nombre'] ?? null;
        }
    }

    // Nuevo ID de sesión al autenticarse (evita la fijación de sesión) y nuevo token CSRF
    session_regenerate_id(true);
    unset($_SESSION['csrf']);

    // Guardamos todo en $_SESSION
    $_SESSION['logueado']          = true;
    $_SESSION['id_usuario']        = $user['id'];
    $_SESSION['usuario']           = $user['usuario'];
    $_SESSION['nombre']            = $nombre;
    $_SESSION['rol']               = $rol;
    $_SESSION['codigo_estudiante'] = $user['codigo_estudiante'];
    $_SESSION['cedula_profesor']   = $user['cedula_profesor'];
    $_SESSION['facultad']          = $facultad;

    return ['ok' => true, 'mensaje' => "Bienvenido, $nombre"];
}

// 2. VER PROYECTOS (Todos) - Todos o uno específico por nombre o código
function verProyectos(mysqli $conexion, ?string $filtro = null): array {
    // Usa vista_proyectos (proyecto + grupo + facultad + estado calculado)
    $sql = "SELECT proyecto AS nombre, codigo, presupuesto AS valor_presupuesto, fecha_inicio, fecha_fin,
                   grupo AS nombre_grupo_investigacion, facultad AS nombre_facultad, estado
            FROM vista_proyectos";

    if ($filtro !== null && trim($filtro) !== '') {
        $sql .= " WHERE proyecto LIKE ? OR codigo = ? ORDER BY codigo ASC";
        $stmt = $conexion->prepare($sql);
        $like = "%$filtro%";
        $codInt = is_numeric($filtro) ? (int)$filtro : -1;
        $stmt->bind_param("si", $like, $codInt);
        $stmt->execute();
        $proyectos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $sql .= " ORDER BY codigo ASC";
        $proyectos = $conexion->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    // Agregamos profesores y estudiantes con consultas simples de 2 tablas por cada proyecto
    foreach ($proyectos as &$p) {
        $nombreProy = $conexion->real_escape_string($p['nombre']);

        // Profesores del proyecto
        $resProf = $conexion->query("SELECT pr.nombre, pa.dedicacion 
                                     FROM participar pa 
                                     INNER JOIN profesor pr ON pa.cedula_profesor = pr.cedula 
                                     WHERE pa.nombre_proyecto = '$nombreProy'");
        $listaProf = [];
        while ($row = $resProf->fetch_assoc()) {
            $listaProf[] = $row['nombre'] . ' (' . $row['dedicacion'] . 'h)';
        }
        $p['profesores'] = implode(', ', $listaProf);

        // Estudiantes del proyecto
        $resEst = $conexion->query("SELECT e.nombre 
                                    FROM conformar c 
                                    INNER JOIN estudiante e ON c.codigo_estudiante = e.codigo 
                                    WHERE c.nombre_proyecto = '$nombreProy'");
        $listaEst = [];
        while ($row = $resEst->fetch_assoc()) {
            $listaEst[] = $row['nombre'];
        }
        $p['estudiantes'] = implode(', ', $listaEst);
    }

    return $proyectos;
}

// 3. VER FACULTADES (Todos) - Todas o una específica por nombre
function verFacultades(mysqli $conexion, ?string $nombre = null): array {
    // Usa vista_facultades (facultad + nombre de sede + nombre del decano)
    $sql = "SELECT facultad AS nombre, sede AS nombre_sede, decano AS nombre_decano
            FROM vista_facultades";

    if ($nombre !== null && trim($nombre) !== '') {
        $sql .= " WHERE facultad LIKE ? ORDER BY facultad ASC";
        $stmt = $conexion->prepare($sql);
        $like = "%$nombre%";
        $stmt->bind_param("s", $like);
        $stmt->execute();
        $facultades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $sql .= " ORDER BY facultad ASC";
        $facultades = $conexion->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    // Agregamos los teléfonos de cada facultad con una consulta simple de 1 tabla
    foreach ($facultades as &$f) {
        $stmtTel = $conexion->prepare("SELECT telefono FROM telefono_facultad WHERE nombre = ?");
        $stmtTel->bind_param("s", $f['nombre']);
        $stmtTel->execute();
        $resTel = $stmtTel->get_result();
        
        $telefonos = [];
        while ($row = $resTel->fetch_assoc()) {
            $telefonos[] = $row['telefono'];
        }
        $f['telefonos'] = implode(' / ', $telefonos);
    }

    return $facultades;
}

// 4. VER GRUPOS DE INVESTIGACIÓN (Todos) - Todos o uno específico por nombre o código
function verGruposInvestigación(mysqli $conexion, ?string $filtro = null): array {
    // Usa vista_grupos (grupo + código + facultad + nombre del líder)
    $sql = "SELECT grupo AS nombre, codigo, facultad AS nombre_facultad, lider AS nombre_lider
            FROM vista_grupos";

    if ($filtro !== null && trim($filtro) !== '') {
        $sql .= " WHERE grupo LIKE ? OR codigo = ? ORDER BY codigo ASC";
        $stmt = $conexion->prepare($sql);
        $like = "%$filtro%";
        $codInt = is_numeric($filtro) ? (int)$filtro : -1;
        $stmt->bind_param("si", $like, $codInt);
        $stmt->execute();
        $grupos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $sql .= " ORDER BY codigo ASC";
        $grupos = $conexion->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    // vista_grupos no incluye el área de interés: se complementa con una sola consulta
    $areas = [];
    $resArea = $conexion->query("SELECT g.nombre, a.area_interes
                                 FROM grupo_investigacion g
                                 INNER JOIN areai a ON g.cod_area_interes = a.codigo");
    while ($row = $resArea->fetch_assoc()) {
        $areas[$row['nombre']] = $row['area_interes'];
    }
    foreach ($grupos as &$g) {
        $g['area_interes'] = $areas[$g['nombre']] ?? '-';
    }
    unset($g);

    // Agregamos los profesores colaboradores con una consulta simple de 2 tablas
    foreach ($grupos as &$g) {
        $nombreGrupo = $conexion->real_escape_string($g['nombre']);
        $resCol = $conexion->query("SELECT pr.nombre 
                                    FROM colaborar col 
                                    INNER JOIN profesor pr ON col.cedula_profesor = pr.cedula 
                                    WHERE col.nombre_grupo_investigacion = '$nombreGrupo'");
        $colaboradores = [];
        while ($row = $resCol->fetch_assoc()) {
            $colaboradores[] = $row['nombre'];
        }
        $g['colaboradores'] = implode(', ', $colaboradores);
    }

    return $grupos;
}

// 5. VER PROFESORES (Decano, Admin) - Todos o uno específico por cédula o nombre
function verProfesores(mysqli $conexion, ?string $filtro = null): array {
    if (!tienePermiso(['decano', 'admin'])) {
        return [];
    }

    $sql = "SELECT cedula, nombre, anios_expe_inve FROM profesor";

    if ($filtro !== null && trim($filtro) !== '') {
        $sql .= " WHERE nombre LIKE ? OR cedula = ? ORDER BY nombre ASC";
        $stmt = $conexion->prepare($sql);
        $like = "%$filtro%";
        $cedInt = is_numeric($filtro) ? (int)$filtro : -1;
        $stmt->bind_param("si", $like, $cedInt);
        $stmt->execute();
        $profesores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $sql .= " ORDER BY nombre ASC";
        $profesores = $conexion->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    // Agregamos los títulos de cada profesor con un SELECT simple de 1 tabla
    foreach ($profesores as &$pr) {
        $ced = (int)$pr['cedula'];
        $resTit = $conexion->query("SELECT titulo FROM titulo_profesor WHERE cedula = $ced");
        
        $titulos = [];
        while ($row = $resTit->fetch_assoc()) {
            $titulos[] = $row['titulo'];
        }
        $pr['titulos'] = implode(' | ', $titulos);
    }

    return $profesores;
}

// 6. CREAR PROYECTOS (Profesor, Líder, Decano, Admin)
function crearProyectos(mysqli $conexion, string $nombre, int $codigo, float $presupuesto, string $fechaInicio, string $fechaFin, string $nombreGrupo, ?int $cedulaProfesor = null, int $dedicacion = 10): array {
    if (!tienePermiso(['profesor', 'lider', 'decano', 'admin'])) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para crear proyectos.'];
    }

    // Antes lo validaba el trigger trg_participar_insert; ahora se valida aquí (el hosting no permite triggers)
    if ($cedulaProfesor !== null && $cedulaProfesor > 0 && $dedicacion <= 0) {
        return ['ok' => false, 'mensaje' => 'La dedicación debe ser mayor a 0 horas.'];
    }

    $sql = "INSERT INTO proyecto (nombre, codigo, valor_presupuesto, fecha_inicio, fecha_fin, nombre_grupo_investigacion)
            VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("sidsss", $nombre, $codigo, $presupuesto, $fechaInicio, $fechaFin, $nombreGrupo);

    if ($stmt->execute()) {
        if ($cedulaProfesor !== null && $cedulaProfesor > 0) {
            $stmtPart = $conexion->prepare("INSERT INTO participar (nombre_proyecto, cedula_profesor, fecha_incorporacion, dedicacion) VALUES (?, ?, ?, ?)");
            $stmtPart->bind_param("sisi", $nombre, $cedulaProfesor, $fechaInicio, $dedicacion);
            $stmtPart->execute();
        }
        return ['ok' => true, 'mensaje' => "Proyecto '$nombre' creado correctamente."];
    }
    return ['ok' => false, 'mensaje' => 'Error al crear proyecto: ' . $conexion->error];
}

// 7. CREAR FACULTAD (Admin)
function crearFacultad(mysqli $conexion, string $nombre, int $codSede, int $cedulaDecano, ?int $telefono = null): array {
    if (!tienePermiso(['admin'])) {
        return ['ok' => false, 'mensaje' => 'Solo el Administrador puede crear facultades.'];
    }

    $sql = "INSERT INTO facultad (nombre, cod_sede, cedula_profesor) VALUES (?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("sii", $nombre, $codSede, $cedulaDecano);

    if ($stmt->execute()) {
        if ($telefono !== null && $telefono > 0) {
            $stmtTel = $conexion->prepare("INSERT INTO telefono_facultad (nombre, telefono) VALUES (?, ?)");
            $stmtTel->bind_param("si", $nombre, $telefono);
            $stmtTel->execute();
        }
        return ['ok' => true, 'mensaje' => "Facultad '$nombre' creada correctamente."];
    }
    return ['ok' => false, 'mensaje' => 'Error al crear facultad: ' . $conexion->error];
}

// 8. CREAR GRUPO DE INVESTIGACIÓN (Líder, Decano, Admin)
function crearGrupoInvestigación(mysqli $conexion, string $nombre, int $codigo, int $codAreaInteres, int $cedulaLider, string $nombreFacultad): array {
    if (!tienePermiso(['lider', 'decano', 'admin'])) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para crear grupos de investigación.'];
    }

    $sql = "INSERT INTO grupo_investigacion (nombre, codigo, cod_area_interes, cedula_profesor, nombre_facultad)
            VALUES (?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("siiis", $nombre, $codigo, $codAreaInteres, $cedulaLider, $nombreFacultad);

    [$ok, , $err] = ejecutar($stmt);
    return $ok
        ? ['ok' => true, 'mensaje' => "Grupo '$nombre' creado correctamente."]
        : ['ok' => false, 'mensaje' => 'Error al crear grupo: ' . $err];
}

// 9. CREAR PROFESORES (Decano, Admin)
function crearProfesores(mysqli $conexion, int $cedula, string $nombre, int $aniosExperiencia, ?string $titulo = null): array {
    if (!tienePermiso(['decano', 'admin'])) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para registrar profesores.'];
    }

    $sql = "INSERT INTO profesor (cedula, nombre, anios_expe_inve) VALUES (?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("isi", $cedula, $nombre, $aniosExperiencia);

    if ($stmt->execute()) {
        if ($titulo !== null && trim($titulo) !== '') {
            $stmtTit = $conexion->prepare("INSERT INTO titulo_profesor (titulo, cedula) VALUES (?, ?)");
            $stmtTit->bind_param("si", $titulo, $cedula);
            $stmtTit->execute();
        }
        return ['ok' => true, 'mensaje' => "Profesor '$nombre' registrado correctamente."];
    }
    return ['ok' => false, 'mensaje' => 'Error al registrar profesor: ' . $conexion->error];
}

// 10. VER ÁREAS DE INTERÉS (Todos)
function verAreasInteres(mysqli $conexion): array {
    return $conexion->query("SELECT codigo, area_interes FROM areai ORDER BY codigo ASC")->fetch_all(MYSQLI_ASSOC);
}

// 11. CREAR ÁREA DE INTERÉS (Profesor, Decano, Admin)
function crearAreaInteres(mysqli $conexion, int $codigo, string $areaInteres): array {
    if (!tienePermiso(['profesor', 'decano', 'admin'])) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para crear áreas de interés.'];
    }

    $sql = "INSERT INTO areai (codigo, area_interes) VALUES (?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("is", $codigo, $areaInteres);

    [$ok, , $err] = ejecutar($stmt);
    return $ok
        ? ['ok' => true, 'mensaje' => "Área de interés '$areaInteres' creada correctamente."]
        : ['ok' => false, 'mensaje' => 'Error al crear área de interés (verifica que el código no exista): ' . $err];
}

// 12. VER SEDES (Todos)
function verSedes(mysqli $conexion): array {
    return $conexion->query("SELECT codigo, sede FROM sede ORDER BY codigo ASC")->fetch_all(MYSQLI_ASSOC);
}

// 13. CREAR SEDE (Admin)
function crearSede(mysqli $conexion, int $codigo, string $sede): array {
    if (!tienePermiso(['admin'])) {
        return ['ok' => false, 'mensaje' => 'Solo el Administrador puede crear sedes.'];
    }

    $sql = "INSERT INTO sede (codigo, sede) VALUES (?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("is", $codigo, $sede);

    [$ok, , $err] = ejecutar($stmt);
    return $ok
        ? ['ok' => true, 'mensaje' => "Sede '$sede' creada correctamente."]
        : ['ok' => false, 'mensaje' => 'Error al crear sede (verifica que el código no exista): ' . $err];
}

// ============================================================
// CONSULTAS ESPECIALES (Todos)
// ============================================================

// Listado simple de profesores (cédula y nombre) para los selectores de consultas
function listarProfesoresSimple(mysqli $conexion): array {
    return $conexion->query("SELECT cedula, nombre FROM profesor ORDER BY nombre ASC")->fetch_all(MYSQLI_ASSOC);
}

// CE1. Proyectos en los que participa actualmente un profesor
function consultaProyectosProfesor(mysqli $conexion, int $cedula): array {
    $sql = "SELECT pa.cedula_profesor,
                   pr.nombre,
                   pr.codigo,
                   pr.fecha_inicio,
                   pr.fecha_fin,
                   pa.fecha_incorporacion,
                   pa.fecha_retiro
            FROM participar pa
            JOIN proyecto pr ON pr.nombre = pa.nombre_proyecto
            WHERE pa.cedula_profesor = ?
              AND pa.fecha_incorporacion <= CURDATE()
              AND (pa.fecha_retiro IS NULL OR pa.fecha_retiro > CURDATE())
            ORDER BY pr.fecha_inicio";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $cedula);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// CE2. Proyectos activos y terminados de cada facultad (opcionalmente de una sola)
function consultaProyectosPorFacultad(mysqli $conexion, ?string $facultad = null): array {
    // Usa vista_proyectos: el estado ya viene calculado
    $sql = "SELECT facultad, codigo AS codigo_proyecto, proyecto, fecha_inicio, fecha_fin, estado
            FROM vista_proyectos
            WHERE estado <> 'PROGRAMADO'";

    if ($facultad !== null && trim($facultad) !== '') {
        $sql .= " AND facultad = ? ORDER BY facultad, estado, proyecto";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("s", $facultad);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    $sql .= " ORDER BY facultad, estado, proyecto";
    return $conexion->query($sql)->fetch_all(MYSQLI_ASSOC);
}

// CE3. Profesores que pertenecen a un grupo (vista_profesores_grupo: líder y colaboradores sin repetir)
function consultaProfesoresGrupo(mysqli $conexion, string $grupo): array {
    $sql = "SELECT vpg.grupo,
                   vpg.profesor AS nombre,
                   CASE WHEN vg.lider = vpg.profesor THEN 'Líder' ELSE 'Colaborador' END AS rol_en_grupo
            FROM vista_profesores_grupo vpg
            LEFT JOIN vista_grupos vg ON vg.grupo = vpg.grupo
            WHERE vpg.grupo = ?
            ORDER BY rol_en_grupo DESC, vpg.profesor";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("s", $grupo);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// CE4. Presupuesto que requiere una facultad en un período (vista_proyectos)
//      Cuenta los proyectos cuyo rango de fechas se cruza con el período
function consultaPresupuestoFacultad(mysqli $conexion, string $facultad, string $desde, string $hasta): array {
    $sql = "SELECT COALESCE(SUM(presupuesto), 0.00) AS presupuesto_requerido,
                   COUNT(*) AS cantidad_proyectos
            FROM vista_proyectos
            WHERE facultad = ?
              AND fecha_inicio <= ?
              AND fecha_fin >= ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("sss", $facultad, $hasta, $desde);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    return ['facultad' => $facultad] + $res;
}


// ============================================================
// GESTIÓN DE PROYECTOS, PARTICIPANTES Y COLABORADORES
// (sin cambios en la estructura de la BD: el estado se deriva de las fechas)
// ============================================================

const ROLES_GESTION_PROYECTO = ['profesor', 'lider', 'decano', 'admin'];
const ROLES_GESTION_GRUPO    = ['lider', 'decano', 'admin'];

// Ejecuta un statement y devuelve [ok, errno, error] sin importar si mysqli lanza excepciones o no
function ejecutar(mysqli_stmt $stmt): array {
    try {
        $ok = $stmt->execute();
        return [$ok, $stmt->errno, $stmt->error];
    } catch (mysqli_sql_exception $e) {
        return [false, $e->getCode(), $e->getMessage()];
    }
}

function fechaValida(?string $fecha): bool {
    if (!$fecha || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) return false;
    [$a, $m, $d] = array_map('intval', explode('-', $fecha));
    return checkdate($m, $d, $a);
}

function hoy(): string {
    return date('Y-m-d');
}

// Estados tal como los devuelve vista_proyectos
const ESTADO_PROGRAMADO = 'PROGRAMADO';
const ESTADO_ACTIVO     = 'ACTIVO';
const ESTADO_TERMINADO  = 'TERMINADO';

function colorEstado(string $estado): string {
    return [ESTADO_ACTIVO => 'success', ESTADO_TERMINADO => 'secondary', ESTADO_PROGRAMADO => 'info'][$estado] ?? 'light';
}

// 'PROGRAMADO' -> 'Programado' (solo para mostrar)
function etiquetaEstado(string $estado): string {
    return mb_convert_case($estado, MB_CASE_TITLE, 'UTF-8');
}

// Un proyecto con su grupo y facultad
function verProyecto(mysqli $conexion, string $nombre): ?array {
    $stmt = $conexion->prepare("SELECT proyecto AS nombre, codigo, presupuesto AS valor_presupuesto, fecha_inicio, fecha_fin,
                                       grupo AS nombre_grupo_investigacion, facultad AS nombre_facultad, estado
                                FROM vista_proyectos
                                WHERE proyecto = ?");
    $stmt->bind_param("s", $nombre);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

// ---------- 1. Cambiar estado (moviendo fechas) ----------
// $accion: 'iniciar' | 'finalizar' | 'extender'
function cambiarEstadoProyecto(mysqli $conexion, string $nombre, string $accion, ?string $nuevaFechaFin = null): array {
    if (!tienePermiso(ROLES_GESTION_PROYECTO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para cambiar el estado del proyecto.'];
    }
    $p = verProyecto($conexion, $nombre);
    if (!$p) return ['ok' => false, 'mensaje' => 'El proyecto no existe.'];

    $hoy    = hoy();
    $estado = $p['estado'];

    switch ($accion) {
        case 'iniciar':
            if ($estado !== ESTADO_PROGRAMADO) {
                return ['ok' => false, 'mensaje' => 'Solo se puede iniciar un proyecto que aún no ha empezado.'];
            }
            $stmt = $conexion->prepare("UPDATE proyecto SET fecha_inicio = ? WHERE nombre = ?");
            $stmt->bind_param("ss", $hoy, $nombre);
            [$ok, , $err] = ejecutar($stmt);
            return $ok
                ? ['ok' => true, 'mensaje' => "Proyecto iniciado hoy ($hoy)."]
                : ['ok' => false, 'mensaje' => 'Error al iniciar: ' . $err];

        case 'finalizar':
            if ($estado !== ESTADO_ACTIVO) {
                return ['ok' => false, 'mensaje' => 'Solo se puede finalizar un proyecto activo.'];
            }
            // Se cierra el proyecto y las participaciones abiertas de profesores en una sola transacción
            $conexion->begin_transaction();
            $stmt = $conexion->prepare("UPDATE proyecto SET fecha_fin = ? WHERE nombre = ?");
            $stmt->bind_param("ss", $hoy, $nombre);
            [$ok1, , $err1] = ejecutar($stmt);

            // GREATEST evita un retiro anterior a la incorporación (lo rechazaría trg_participar_update)
            $stmt = $conexion->prepare("UPDATE participar
                                        SET fecha_retiro = GREATEST(fecha_incorporacion, ?)
                                        WHERE nombre_proyecto = ?
                                          AND (fecha_retiro IS NULL OR fecha_retiro > ?)");
            $stmt->bind_param("sss", $hoy, $nombre, $hoy);
            [$ok2, , $err2] = ejecutar($stmt);
            $cerradas = $stmt->affected_rows;

            if ($ok1 && $ok2) {
                $conexion->commit();
                return ['ok' => true, 'mensaje' => "Proyecto finalizado hoy ($hoy). Se cerraron $cerradas participación(es) de profesores."];
            }
            $conexion->rollback();
            return ['ok' => false, 'mensaje' => 'Error al finalizar: ' . ($err1 ?: $err2)];

        case 'extender':
            if (!fechaValida($nuevaFechaFin)) {
                return ['ok' => false, 'mensaje' => 'Indica una fecha de fin válida.'];
            }
            if ($nuevaFechaFin <= $hoy) {
                return ['ok' => false, 'mensaje' => 'La nueva fecha de fin debe ser posterior a hoy.'];
            }
            if ($nuevaFechaFin <= $p['fecha_inicio']) {
                return ['ok' => false, 'mensaje' => 'La nueva fecha de fin debe ser posterior a la fecha de inicio.'];
            }
            $stmt = $conexion->prepare("UPDATE proyecto SET fecha_fin = ? WHERE nombre = ?");
            $stmt->bind_param("ss", $nuevaFechaFin, $nombre);
            $msg = $estado === ESTADO_TERMINADO ? "Proyecto reactivado hasta $nuevaFechaFin." : "Fecha de fin cambiada a $nuevaFechaFin.";
            [$ok, , $err] = ejecutar($stmt);
            return $ok
                ? ['ok' => true, 'mensaje' => $msg]
                : ['ok' => false, 'mensaje' => 'Error al extender: ' . $err];
    }
    return ['ok' => false, 'mensaje' => 'Acción no reconocida.'];
}

// ---------- 4. Profesores en proyectos (tabla participar) ----------
function verParticipantesProyecto(mysqli $conexion, string $nombreProyecto): array {
    $stmt = $conexion->prepare("SELECT pa.cedula_profesor, pr.nombre, pa.fecha_incorporacion, pa.fecha_retiro, pa.dedicacion
                                FROM participar pa
                                INNER JOIN profesor pr ON pa.cedula_profesor = pr.cedula
                                WHERE pa.nombre_proyecto = ?
                                ORDER BY (pa.fecha_retiro IS NULL OR pa.fecha_retiro > CURDATE()) DESC, pr.nombre");
    $stmt->bind_param("s", $nombreProyecto);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function agregarProfesorProyecto(mysqli $conexion, string $nombreProyecto, int $cedula, string $fechaIncorporacion, int $dedicacion): array {
    if (!tienePermiso(ROLES_GESTION_PROYECTO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para vincular profesores.'];
    }
    $p = verProyecto($conexion, $nombreProyecto);
    if (!$p) return ['ok' => false, 'mensaje' => 'El proyecto no existe.'];
    if (!fechaValida($fechaIncorporacion)) return ['ok' => false, 'mensaje' => 'Fecha de incorporación inválida.'];
    if ($fechaIncorporacion < $p['fecha_inicio'] || $fechaIncorporacion >= $p['fecha_fin']) {
        return ['ok' => false, 'mensaje' => "La incorporación debe estar entre {$p['fecha_inicio']} y antes de {$p['fecha_fin']}."];
    }
    if ($dedicacion <= 0) return ['ok' => false, 'mensaje' => 'La dedicación debe ser mayor a 0 horas.'];

    // La PK es (nombre_proyecto, cedula_profesor): solo existe un registro por profesor y proyecto
    $stmt = $conexion->prepare("SELECT fecha_retiro FROM participar WHERE nombre_proyecto = ? AND cedula_profesor = ?");
    $stmt->bind_param("si", $nombreProyecto, $cedula);
    $stmt->execute();
    $existente = $stmt->get_result()->fetch_assoc();

    if ($existente) {
        if ($existente['fecha_retiro'] === null || $existente['fecha_retiro'] > hoy()) {
            return ['ok' => false, 'mensaje' => 'El profesor ya participa en este proyecto.'];
        }
        // Reincorporación: se reutiliza el registro existente
        $stmt = $conexion->prepare("UPDATE participar
                                    SET fecha_incorporacion = ?, fecha_retiro = NULL, dedicacion = ?
                                    WHERE nombre_proyecto = ? AND cedula_profesor = ?");
        $stmt->bind_param("sisi", $fechaIncorporacion, $dedicacion, $nombreProyecto, $cedula);
        [$ok, , $err] = ejecutar($stmt);
        return $ok
            ? ['ok' => true, 'mensaje' => 'Profesor reincorporado al proyecto.']
            : ['ok' => false, 'mensaje' => 'Error al reincorporar: ' . $err];
    }

    $stmt = $conexion->prepare("INSERT INTO participar (nombre_proyecto, cedula_profesor, fecha_incorporacion, dedicacion) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("sisi", $nombreProyecto, $cedula, $fechaIncorporacion, $dedicacion);
    [$ok, $errno, $err] = ejecutar($stmt);
    if ($ok) return ['ok' => true, 'mensaje' => 'Profesor vinculado al proyecto.'];
    return ['ok' => false, 'mensaje' => 'Error al vincular profesor (verifica la cédula): ' . $err];
}

function retirarProfesorProyecto(mysqli $conexion, string $nombreProyecto, int $cedula, string $fechaRetiro): array {
    if (!tienePermiso(ROLES_GESTION_PROYECTO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para retirar profesores.'];
    }
    if (!fechaValida($fechaRetiro)) return ['ok' => false, 'mensaje' => 'Fecha de retiro inválida.'];

    $stmt = $conexion->prepare("SELECT fecha_incorporacion, fecha_retiro FROM participar WHERE nombre_proyecto = ? AND cedula_profesor = ?");
    $stmt->bind_param("si", $nombreProyecto, $cedula);
    $stmt->execute();
    $part = $stmt->get_result()->fetch_assoc();

    if (!$part) return ['ok' => false, 'mensaje' => 'El profesor no está vinculado a este proyecto.'];
    if ($part['fecha_retiro'] !== null && $part['fecha_retiro'] <= hoy()) {
        return ['ok' => false, 'mensaje' => 'El profesor ya fue retirado de este proyecto.'];
    }
    if ($fechaRetiro <= $part['fecha_incorporacion']) {
        return ['ok' => false, 'mensaje' => "La fecha de retiro debe ser posterior a la incorporación ({$part['fecha_incorporacion']})."];
    }

    $stmt = $conexion->prepare("UPDATE participar SET fecha_retiro = ? WHERE nombre_proyecto = ? AND cedula_profesor = ?");
    $stmt->bind_param("ssi", $fechaRetiro, $nombreProyecto, $cedula);
    [$ok, , $err] = ejecutar($stmt);
    return $ok
        ? ['ok' => true, 'mensaje' => "Retiro registrado con fecha $fechaRetiro."]
        : ['ok' => false, 'mensaje' => 'Error al retirar: ' . $err];
}

// ---------- 6. Estudiantes en proyectos (tabla conformar) ----------
function listarEstudiantesSimple(mysqli $conexion): array {
    return $conexion->query("SELECT codigo, nombre, nombre_facultad FROM estudiante ORDER BY nombre ASC")->fetch_all(MYSQLI_ASSOC);
}

function verEstudiantesProyecto(mysqli $conexion, string $nombreProyecto): array {
    $stmt = $conexion->prepare("SELECT e.codigo, e.nombre, e.nombre_facultad
                                FROM conformar c
                                INNER JOIN estudiante e ON c.codigo_estudiante = e.codigo
                                WHERE c.nombre_proyecto = ?
                                ORDER BY e.nombre");
    $stmt->bind_param("s", $nombreProyecto);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function agregarEstudianteProyecto(mysqli $conexion, string $nombreProyecto, int $codigoEstudiante): array {
    if (!tienePermiso(ROLES_GESTION_PROYECTO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para vincular estudiantes.'];
    }
    $p = verProyecto($conexion, $nombreProyecto);
    if (!$p) return ['ok' => false, 'mensaje' => 'El proyecto no existe.'];
    if ($p['estado'] === ESTADO_TERMINADO) {
        return ['ok' => false, 'mensaje' => 'No se pueden vincular estudiantes a un proyecto terminado.'];
    }

    $stmt = $conexion->prepare("INSERT INTO conformar (codigo_estudiante, nombre_proyecto) VALUES (?, ?)");
    $stmt->bind_param("is", $codigoEstudiante, $nombreProyecto);
    [$ok, $errno, $err] = ejecutar($stmt);
    if ($ok) return ['ok' => true, 'mensaje' => 'Estudiante vinculado al proyecto.'];
    $msg = $errno === 1062 ? 'El estudiante ya está vinculado a este proyecto.' : 'Error al vincular estudiante: ' . $err;
    return ['ok' => false, 'mensaje' => $msg];
}

function quitarEstudianteProyecto(mysqli $conexion, string $nombreProyecto, int $codigoEstudiante): array {
    if (!tienePermiso(ROLES_GESTION_PROYECTO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para desvincular estudiantes.'];
    }
    $stmt = $conexion->prepare("DELETE FROM conformar WHERE codigo_estudiante = ? AND nombre_proyecto = ?");
    $stmt->bind_param("is", $codigoEstudiante, $nombreProyecto);
    [$ok, , $err] = ejecutar($stmt);
    if (!$ok) return ['ok' => false, 'mensaje' => 'Error: ' . $err];
    return $stmt->affected_rows > 0
        ? ['ok' => true, 'mensaje' => 'Estudiante desvinculado del proyecto.']
        : ['ok' => false, 'mensaje' => 'El estudiante no estaba vinculado a este proyecto.'];
}

// ---------- 5. Colaboradores de grupos (tabla colaborar) ----------
function verGrupo(mysqli $conexion, string $nombre): ?array {
    $stmt = $conexion->prepare("SELECT grupo AS nombre, codigo, facultad AS nombre_facultad, lider AS nombre_lider
                                FROM vista_grupos
                                WHERE grupo = ?");
    $stmt->bind_param("s", $nombre);
    $stmt->execute();
    $grupo = $stmt->get_result()->fetch_assoc();
    if (!$grupo) return null;

    // vista_grupos no trae el área ni la cédula del líder: se complementan
    $stmt = $conexion->prepare("SELECT g.cedula_profesor, a.area_interes
                                FROM grupo_investigacion g
                                INNER JOIN areai a ON g.cod_area_interes = a.codigo
                                WHERE g.nombre = ?");
    $stmt->bind_param("s", $nombre);
    $stmt->execute();
    $extra = $stmt->get_result()->fetch_assoc() ?: ['cedula_profesor' => null, 'area_interes' => '-'];

    return $grupo + $extra;
}

function verColaboradoresGrupo(mysqli $conexion, string $nombreGrupo): array {
    $stmt = $conexion->prepare("SELECT pr.cedula, pr.nombre
                                FROM colaborar c
                                INNER JOIN profesor pr ON c.cedula_profesor = pr.cedula
                                WHERE c.nombre_grupo_investigacion = ?
                                ORDER BY pr.nombre");
    $stmt->bind_param("s", $nombreGrupo);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function agregarColaboradorGrupo(mysqli $conexion, string $nombreGrupo, int $cedula): array {
    if (!tienePermiso(ROLES_GESTION_GRUPO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para gestionar colaboradores.'];
    }
    $stmt = $conexion->prepare("INSERT INTO colaborar (nombre_grupo_investigacion, cedula_profesor) VALUES (?, ?)");
    $stmt->bind_param("si", $nombreGrupo, $cedula);
    [$ok, $errno, $err] = ejecutar($stmt);
    if ($ok) return ['ok' => true, 'mensaje' => 'Colaborador agregado al grupo.'];
    $msg = $errno === 1062 ? 'El profesor ya es colaborador de este grupo.' : 'Error al agregar colaborador: ' . $err;
    return ['ok' => false, 'mensaje' => $msg];
}

function quitarColaboradorGrupo(mysqli $conexion, string $nombreGrupo, int $cedula): array {
    if (!tienePermiso(ROLES_GESTION_GRUPO)) {
        return ['ok' => false, 'mensaje' => 'No tienes permisos para gestionar colaboradores.'];
    }
    $stmt = $conexion->prepare("DELETE FROM colaborar WHERE nombre_grupo_investigacion = ? AND cedula_profesor = ?");
    $stmt->bind_param("si", $nombreGrupo, $cedula);
    [$ok, , $err] = ejecutar($stmt);
    if (!$ok) return ['ok' => false, 'mensaje' => 'Error: ' . $err];
    return $stmt->affected_rows > 0
        ? ['ok' => true, 'mensaje' => 'Colaborador retirado del grupo.']
        : ['ok' => false, 'mensaje' => 'El profesor no era colaborador de este grupo.'];
}

// Mensajes que sobreviven a una redirección (patrón POST → redirect → GET)
function flash(?array $alerta = null): ?array {
    if ($alerta !== null) {
        $_SESSION['flash'] = $alerta;
        return null;
    }
    $msg = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $msg;
}