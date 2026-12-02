<?php
// PLANTILLA PÚBLICA. Copia este archivo como config.local.php y pon tus datos reales.
// config.local.php está en .gitignore y nunca debe subirse a GitHub.
return [
    'host'    => 'localhost',            // en InfinityFree: el host que muestra tu panel (sqlXXX.infinityfree.com)
    'usuario' => 'TU_USUARIO_BD',
    'clave'   => 'TU_CLAVE_BD',
    'bd'      => 'proyecto_investigacion', // en InfinityFree: if0_XXXXXXXX_nombre
    'puerto'  => 3306,
    'vistas_nativas' => false,   // false = funciona sin CREATE VIEW (hosting). true = usar las vistas de la BD (XAMPP con ScriptBD.txt).
];
