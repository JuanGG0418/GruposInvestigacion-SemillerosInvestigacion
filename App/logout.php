<?php  
session_start();

// Se borran los datos de la sesion
$_SESSION = [];

//se destruye la sesion
session_destroy();

// Se envia a iniciar sesion
header("Location: login.php");
exit;

?>