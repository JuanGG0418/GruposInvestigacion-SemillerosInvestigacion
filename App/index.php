
<?php

session_start();

if (isset($_SESSION["login"])) {

} else {
    header("Location: login.php");
    exit;
}

include('conexion.php');

// $sql = "SELECT * FROM facultad";

// $resultado = $conexion->query($sql);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Investigacion UD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #C5DBFF;
            }

    </style>
</head>
<body>

<!-- <?php
// if ($resultado) {
//     while ($facultad = $resultado->fetch_assoc()) {
//         echo $facultad['nombre'] . "<br>";
//     }
// } else {
//     echo "Error en la consulta: " . $conexion->error;
// }
?> -->

<nav class="navbar navbar-expand-lg bg-body-tertiary">
  <div class="container-fluid">
    <a class="navbar-brand" href="#">InvestigacionUD</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarTogglerDemo02" aria-controls="navbarTogglerDemo02" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarTogglerDemo02">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link active" aria-current="page" href="#">Home</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="#">Dashboard</a>
        </li>
        <li class="nav-item">
          <a class="nav-link disabled" aria-disabled="true">Manual de usuario</a>
        </li>
      </ul>
      <form class="d-flex" role="search">
        <input class="form-control me-2" type="search" placeholder="Search" aria-label="Search"/>
        <button class="btn btn-outline-success" type="submit">Search</button>
      </form>
        <button type="button" onclick="window.location.href='logout.php'" class="btn btn-outline-danger logout">Cerrar sesion</button>
    </div>
  </div>
</nav>

</body>
</html>
