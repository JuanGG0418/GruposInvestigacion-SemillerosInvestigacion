<?php
include('conexion.php');
include('funciones.php');

// Solo roles con permiso de gestión de proyectos
if (!tienePermiso(ROLES_GESTION_PROYECTO)) {
    header("Location: index.php");
    exit;
}

$nombreProyecto = $_GET['nombre'] ?? '';
$proyecto = $nombreProyecto !== '' ? verProyecto($conexion, $nombreProyecto) : null;
if (!$proyecto) {
    flash(['ok' => false, 'mensaje' => 'El proyecto solicitado no existe.']);
    header("Location: index.php");
    exit;
}

// Procesar acciones (POST → redirect → GET para evitar reenvíos al recargar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    csrf_exigir();
    $res = null;
    switch ($_POST['accion']) {
        case 'iniciar':
        case 'finalizar':
            $res = cambiarEstadoProyecto($conexion, $nombreProyecto, $_POST['accion']);
            break;
        case 'extender':
            $res = cambiarEstadoProyecto($conexion, $nombreProyecto, 'extender', $_POST['nueva_fecha_fin'] ?? null);
            break;
        case 'agregar_profesor':
            $res = agregarProfesorProyecto(
                $conexion, $nombreProyecto,
                (int)($_POST['cedula_profesor'] ?? 0),
                $_POST['fecha_incorporacion'] ?? '',
                (int)($_POST['dedicacion'] ?? 0)
            );
            break;
        case 'retirar_profesor':
            $res = retirarProfesorProyecto(
                $conexion, $nombreProyecto,
                (int)($_POST['cedula_profesor'] ?? 0),
                $_POST['fecha_retiro'] ?? ''
            );
            break;
        case 'agregar_estudiante':
            $res = agregarEstudianteProyecto($conexion, $nombreProyecto, (int)($_POST['codigo_estudiante'] ?? 0));
            break;
        case 'quitar_estudiante':
            $res = quitarEstudianteProyecto($conexion, $nombreProyecto, (int)($_POST['codigo_estudiante'] ?? 0));
            break;
    }
    if ($res) flash($res);
    header("Location: proyecto.php?nombre=" . urlencode($nombreProyecto));
    exit;
}

$alerta        = flash();
$estado        = $proyecto['estado'];
$participantes = verParticipantesProyecto($conexion, $nombreProyecto);
$estudiantes   = verEstudiantesProyecto($conexion, $nombreProyecto);
$profesores    = listarProfesoresSimple($conexion);
$todosEst      = listarEstudiantesSimple($conexion);
$hoy           = hoy();

// Para los selectores: excluir a quienes ya están vinculados
$cedulasActivas = [];
foreach ($participantes as $pa) {
    if ($pa['fecha_retiro'] === null || $pa['fecha_retiro'] > $hoy) $cedulasActivas[] = (string)$pa['cedula_profesor'];
}
$codigosEst = array_map(fn($e) => (string)$e['codigo'], $estudiantes);

$rol    = $_SESSION['rol'] ?? 'invitado';
$nombre = $_SESSION['nombre'] ?? 'Visitante';
$h = fn($v) => htmlspecialchars((string)$v);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestionar proyecto - Investigación UD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background-color: #C5DBFF; }
        .card-dashboard { border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-primary shadow-sm mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-journal-bookmark-fill me-2"></i>Investigación UD</a>
        <span class="badge bg-light text-primary fs-6"><i class="bi bi-person-circle me-1"></i><?= $h($nombre) ?> — <?= strtoupper($rol) ?></span>
    </div>
</nav>

<div class="container pb-5">
    <a href="index.php" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> Volver</a>

    <?php if ($alerta): ?>
        <div class="alert alert-<?= $alerta['ok'] ? 'success' : 'danger' ?> alert-dismissible fade show">
            <?= $h($alerta['mensaje']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Encabezado del proyecto + estado -->
    <div class="card card-dashboard p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <small class="text-muted">Proyecto #<?= $h($proyecto['codigo']) ?></small>
                <h4 class="fw-bold mb-1"><?= $h($proyecto['nombre']) ?></h4>
                <div class="text-muted small">
                    <?= $h($proyecto['nombre_grupo_investigacion']) ?> · <?= $h($proyecto['nombre_facultad']) ?><br>
                    <?= $h($proyecto['fecha_inicio']) ?> al <?= $h($proyecto['fecha_fin']) ?> ·
                    $<?= number_format((float)$proyecto['valor_presupuesto'], 0, ',', '.') ?>
                </div>
            </div>
            <span class="badge fs-6 bg-<?= colorEstado($estado) ?>"><?= etiquetaEstado($estado) ?></span>
        </div>

        <hr>
        <h6 class="fw-semibold">Cambiar estado</h6>
        <p class="text-muted small">El estado se calcula con las fechas del proyecto, así que cambiarlo modifica la fecha de inicio o de fin.</p>
        <div class="d-flex flex-wrap gap-2 align-items-end">
            <?php if ($estado === ESTADO_PROGRAMADO): ?>
                <form method="POST" onsubmit="return confirm('¿Iniciar el proyecto hoy? Se cambiará la fecha de inicio a <?= $hoy ?>.');">
    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="iniciar">
                    <button class="btn btn-success btn-sm"><i class="bi bi-play-fill"></i> Iniciar hoy</button>
                </form>
            <?php endif; ?>

            <?php if ($estado === ESTADO_ACTIVO): ?>
                <form method="POST" onsubmit="return confirm('¿Finalizar el proyecto hoy? La fecha de fin pasará a <?= $hoy ?> y se registrará el retiro de los profesores que siguen vinculados.');">
    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="finalizar">
                    <button class="btn btn-danger btn-sm"><i class="bi bi-stop-fill"></i> Finalizar hoy</button>
                </form>
            <?php endif; ?>

            <form method="POST" class="d-flex gap-2 align-items-end">
    <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="extender">
                <div>
                    <label class="form-label small mb-0"><?= $estado === ESTADO_TERMINADO ? 'Reactivar hasta' : 'Cambiar fecha de fin a' ?></label>
                    <input type="date" name="nueva_fecha_fin" class="form-control form-control-sm"
                           min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                </div>
                <button class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-calendar-check"></i> <?= $estado === ESTADO_TERMINADO ? 'Reactivar' : 'Guardar fecha' ?>
                </button>
            </form>
        </div>
    </div>

    <div class="row g-4">
        <!-- Profesores -->
        <div class="col-lg-7">
            <div class="card card-dashboard p-4 h-100">
                <h5 class="mb-3"><i class="bi bi-person-workspace me-1"></i> Profesores del proyecto</h5>

                <form method="POST" class="row g-2 align-items-end mb-3">
    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="agregar_profesor">
                    <div class="col-md-5">
                        <label class="form-label small mb-0">Profesor</label>
                        <select name="cedula_profesor" class="form-select form-select-sm" required>
                            <option value="">Seleccione...</option>
                            <?php foreach ($profesores as $pf): if (in_array((string)$pf['cedula'], $cedulasActivas, true)) continue; ?>
                                <option value="<?= $h($pf['cedula']) ?>"><?= $h($pf['nombre']) ?> (<?= $h($pf['cedula']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-0">Incorporación</label>
                        <input type="date" name="fecha_incorporacion" class="form-control form-control-sm"
                               value="<?= max($hoy, $proyecto['fecha_inicio']) ?>"
                               min="<?= $h($proyecto['fecha_inicio']) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-0">Horas</label>
                        <input type="number" name="dedicacion" class="form-control form-control-sm" value="10" min="1" required>
                    </div>
                    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Agregar</button></div>
                </form>

                <?php if (empty($participantes)): ?>
                    <div class="alert alert-light mb-0">No hay profesores vinculados.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Profesor</th><th>Incorporación</th><th>Horas</th><th>Retiro</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($participantes as $pa):
                            $vigente = $pa['fecha_retiro'] === null || $pa['fecha_retiro'] > $hoy; ?>
                            <tr class="<?= $vigente ? '' : 'text-muted' ?>">
                                <td>
                                    <strong><?= $h($pa['nombre']) ?></strong><br>
                                    <small><?= $h($pa['cedula_profesor']) ?></small>
                                </td>
                                <td><?= $h($pa['fecha_incorporacion']) ?></td>
                                <td><?= $h($pa['dedicacion']) ?>h</td>
                                <td>
                                    <?php if ($pa['fecha_retiro'] === null): ?>
                                        <span class="badge bg-success">Vigente</span>
                                    <?php elseif ($vigente): ?>
                                        <span class="badge bg-warning text-dark">Sale el <?= $h($pa['fecha_retiro']) ?></span>
                                    <?php else: ?>
                                        <?= $h($pa['fecha_retiro']) ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($vigente): ?>
                                    <form method="POST" class="d-flex gap-1 justify-content-end"
                                          onsubmit="return confirm('¿Registrar el retiro de <?= $h(addslashes($pa['nombre'])) ?>?');">
    <?= csrf_campo() ?>
                                        <input type="hidden" name="accion" value="retirar_profesor">
                                        <input type="hidden" name="cedula_profesor" value="<?= $h($pa['cedula_profesor']) ?>">
                                        <input type="date" name="fecha_retiro" class="form-control form-control-sm" style="max-width:145px"
                                               value="<?= $hoy ?>" min="<?= date('Y-m-d', strtotime($pa['fecha_incorporacion'] . ' +1 day')) ?>" required>
                                        <button class="btn btn-outline-danger btn-sm" title="Retirar"><i class="bi bi-box-arrow-right"></i></button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Estudiantes -->
        <div class="col-lg-5">
            <div class="card card-dashboard p-4 h-100">
                <h5 class="mb-3"><i class="bi bi-mortarboard me-1"></i> Estudiantes del proyecto</h5>

                <?php if ($estado !== ESTADO_TERMINADO): ?>
                <form method="POST" class="row g-2 align-items-end mb-3">
    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="agregar_estudiante">
                    <div class="col-8">
                        <label class="form-label small mb-0">Estudiante</label>
                        <select name="codigo_estudiante" class="form-select form-select-sm" required>
                            <option value="">Seleccione...</option>
                            <?php foreach ($todosEst as $e): if (in_array((string)$e['codigo'], $codigosEst, true)) continue; ?>
                                <option value="<?= $h($e['codigo']) ?>"><?= $h($e['nombre']) ?> (<?= $h($e['codigo']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4"><button class="btn btn-primary btn-sm w-100">Agregar</button></div>
                </form>
                <?php else: ?>
                    <p class="text-muted small">El proyecto está terminado: no se pueden agregar estudiantes.</p>
                <?php endif; ?>

                <?php if (empty($estudiantes)): ?>
                    <div class="alert alert-light mb-0">No hay estudiantes vinculados.</div>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($estudiantes as $e): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                        <div>
                            <strong><?= $h($e['nombre']) ?></strong><br>
                            <small class="text-muted"><?= $h($e['codigo']) ?> · <?= $h($e['nombre_facultad']) ?></small>
                        </div>
                        <form method="POST" onsubmit="return confirm('¿Quitar a <?= $h(addslashes($e['nombre'])) ?> del proyecto?');">
    <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="quitar_estudiante">
                            <input type="hidden" name="codigo_estudiante" value="<?= $h($e['codigo']) ?>">
                            <button class="btn btn-outline-danger btn-sm" title="Quitar"><i class="bi bi-x-lg"></i></button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>