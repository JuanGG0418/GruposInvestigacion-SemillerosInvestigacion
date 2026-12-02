<?php
include('conexion.php');
include('funciones.php');

// Solo roles con permiso de gestión de grupos
if (!tienePermiso(ROLES_GESTION_GRUPO)) {
    header("Location: index.php");
    exit;
}

$nombreGrupo = $_GET['nombre'] ?? '';
$grupo = $nombreGrupo !== '' ? verGrupo($conexion, $nombreGrupo) : null;
if (!$grupo) {
    flash(['ok' => false, 'mensaje' => 'El grupo solicitado no existe.']);
    header("Location: index.php");
    exit;
}

// Procesar acciones (POST → redirect → GET)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    csrf_exigir();
    $ced = (int)($_POST['cedula_profesor'] ?? 0);
    $res = match ($_POST['accion']) {
        'agregar_colaborador' => agregarColaboradorGrupo($conexion, $nombreGrupo, $ced),
        'quitar_colaborador'  => quitarColaboradorGrupo($conexion, $nombreGrupo, $ced),
        default               => null,
    };
    if ($res) flash($res);
    header("Location: grupo.php?nombre=" . urlencode($nombreGrupo));
    exit;
}

$alerta        = flash();
$colaboradores = verColaboradoresGrupo($conexion, $nombreGrupo);
$profesores    = listarProfesoresSimple($conexion);
$cedulasCol    = array_map(fn($c) => (string)$c['cedula'], $colaboradores);

$rol    = $_SESSION['rol'] ?? 'invitado';
$nombre = $_SESSION['nombre'] ?? 'Visitante';
$h = fn($v) => htmlspecialchars((string)$v);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestionar grupo - Investigación UD</title>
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

<div class="container pb-5" style="max-width: 860px">
    <a href="index.php" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> Volver</a>

    <?php if ($alerta): ?>
        <div class="alert alert-<?= $alerta['ok'] ? 'success' : 'danger' ?> alert-dismissible fade show">
            <?= $h($alerta['mensaje']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card card-dashboard p-4 mb-4">
        <small class="text-muted">Grupo #<?= $h($grupo['codigo']) ?></small>
        <h4 class="fw-bold mb-1"><?= $h($grupo['nombre']) ?></h4>
        <div class="text-muted small">
            <?= $h($grupo['area_interes']) ?> · <?= $h($grupo['nombre_facultad']) ?><br>
            <strong>Líder:</strong> <?= $h($grupo['nombre_lider'] ?? '-') ?> (<?= $h($grupo['cedula_profesor']) ?>)
        </div>
    </div>

    <div class="card card-dashboard p-4">
        <h5 class="mb-3"><i class="bi bi-people me-1"></i> Colaboradores</h5>

        <form method="POST" class="row g-2 align-items-end mb-3">
    <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="agregar_colaborador">
            <div class="col-md-9">
                <label class="form-label small mb-0">Profesor</label>
                <select name="cedula_profesor" class="form-select form-select-sm" required>
                    <option value="">Seleccione...</option>
                    <?php foreach ($profesores as $pf): if (in_array((string)$pf['cedula'], $cedulasCol, true)) continue; ?>
                        <option value="<?= $h($pf['cedula']) ?>">
                            <?= $h($pf['nombre']) ?> (<?= $h($pf['cedula']) ?>)<?= (string)$pf['cedula'] === (string)$grupo['cedula_profesor'] ? ' — líder' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-success btn-sm w-100">Agregar colaborador</button></div>
        </form>

        <?php if (empty($colaboradores)): ?>
            <div class="alert alert-light mb-0">El grupo no tiene colaboradores.</div>
        <?php else: ?>
        <ul class="list-group list-group-flush">
            <?php foreach ($colaboradores as $c): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                <div>
                    <strong><?= $h($c['nombre']) ?></strong>
                    <small class="text-muted ms-2"><?= $h($c['cedula']) ?></small>
                    <?php if ((string)$c['cedula'] === (string)$grupo['cedula_profesor']): ?>
                        <span class="badge bg-warning text-dark ms-1">Líder</span>
                    <?php endif; ?>
                </div>
                <form method="POST" onsubmit="return confirm('¿Quitar a <?= $h(addslashes($c['nombre'])) ?> como colaborador?');">
    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="quitar_colaborador">
                    <input type="hidden" name="cedula_profesor" value="<?= $h($c['cedula']) ?>">
                    <button class="btn btn-outline-danger btn-sm" title="Quitar"><i class="bi bi-x-lg"></i></button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>