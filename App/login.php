
<?php
session_start();
include('conexion.php');

if (isset($_SESSION["login"])) {
    header("Location: /index.php");
    exit;
}

$sql = "SELECT *
        FROM usuarios
        WHERE Activo = 'S'
        ORDER BY id";

$usuarios = $conexion->query($sql);
$error = "";

if (isset($_POST['password'])) {

    $user = trim($_POST['user']);
    $password = $_POST['password'];

    // Se valida si los datos son correctos para todos los usuarios activos
    while ($usuario = $usuarios->fetch_assoc()) {

        if ($user == $usuario['usuario']) {

            if (password_verify($password, $usuario['password'])) {

                $sql = "SELECT
                            e.codigo AS codigo,
                            e.nombre AS nombre,
                            'estudiante' AS tipo
                        FROM estudiante e
                        WHERE e.codigo = '$user'

                        UNION ALL

                        SELECT
                            p.cedula AS codigo,
                            p.nombre AS nombre,
                            CASE
                                WHEN EXISTS (
                                    SELECT 1
                                    FROM facultad f
                                    WHERE f.cedula_profesor = p.cedula
                                )
                                THEN 'decano'
                                ELSE 'profesor'
                            END AS tipo
                        FROM profesor p
                        WHERE p.cedula = '$user'";

                $userData = $conexion->query($sql);
                $userData = $userData->fetch_assoc();

                // Aquí inicia sesión
                $_SESSION["login"] = true;
                $_SESSION["id"] = $usuario['id'];
                $_SESSION["usuario"] = $usuario['usuario'];
                $_SESSION["nomUser"] = $userData['nombre'];
                $_SESSION["rol"] = $userData['tipo'];

                header("Location: /index.php");
                exit;

            } else {
                $error = "Contraseña incorrecta.";
                break;
            }

        }
    }

    if (empty($error)) {
        $error = "Usuario incorrecto.";
    }

    echo $error;

}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Investigacion UD</title>
    <!-- <link rel="stylesheet" href="styles.css"> -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
      body {
          background-color: #C5DBFF;
      }

      .form {
          /* width: 40%; */
          margin-top: 100px;
      }
    </style>
</head>
<body>

  <section class="col-12 col-lg-7 d-flex align-items-center justify-content-center p-4">
      <div class="form">

          <h1 class="mb-2">Inicia sesión</h1>
          <p class="text-secondary mb-4">
              Docentes, estudiantes y decanos entran aquí.
              Cada quien ve solo lo que le corresponde.
          </p>

          <form method="POST" action="">

              <label for="user" class="form-label">Código o cédula</label>
              <input
                  type="text"
                  id="user"
                  name="user"
                  class="form-control mb-3"
                  placeholder="Ingresa tu usuario"
                  required=""
              >

              <label for="password" class="form-label">Contraseña</label>
              <input
                  type="password"
                  id="password"
                  name="password"
                  class="form-control mb-3"
                  placeholder="Ingresa tu contraseña"
                  required=""
              >

              <button type="submit" class="btn btn-primary w-100">
                  Entrar
              </button>

          </form>
      </div>
  </section>

</div>
</body>
</html>