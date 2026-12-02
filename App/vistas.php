<?php
/**
 * Compatibilidad con hostings que NO permiten CREATE VIEW (p. ej. InfinityFree).
 *
 * El código de la aplicación consulta las vistas vista_proyectos, vista_facultades,
 * vista_grupos y vista_profesores_grupo. Aquí se guarda la definición de cada una y
 * la clase ConexionHosting las reemplaza al vuelo por una subconsulta equivalente.
 * Así el mismo código funciona con o sin las vistas creadas en la base de datos.
 *
 * Si tu base de datos SÍ tiene las vistas (XAMPP con Bd/ScriptBD.txt), puedes usarlas
 * poniendo 'vistas_nativas' => true en config.local.php.
 *
 * IMPORTANTE: si cambias una vista en Bd/ScriptBD.txt, actualiza también su definición aquí.
 */

const VISTAS_SQL = [
    'vista_proyectos' => "
        SELECT p.nombre AS proyecto,
               p.codigo,
               p.valor_presupuesto AS presupuesto,
               p.fecha_inicio,
               p.fecha_fin,
               g.nombre AS grupo,
               g.nombre_facultad AS facultad,
               CASE
                   WHEN p.fecha_inicio > CURDATE() THEN 'PROGRAMADO'
                   WHEN p.fecha_fin > CURDATE() THEN 'ACTIVO'
                   ELSE 'TERMINADO'
               END AS estado
        FROM proyecto p
        JOIN grupo_investigacion g ON g.nombre = p.nombre_grupo_investigacion",

    'vista_facultades' => "
        SELECT f.nombre AS facultad,
               s.sede,
               d.nombre AS decano
        FROM facultad f
        JOIN sede s ON s.codigo = f.cod_sede
        JOIN profesor d ON d.cedula = f.cedula_profesor",

    'vista_grupos' => "
        SELECT g.nombre AS grupo,
               g.codigo,
               g.nombre_facultad AS facultad,
               p.nombre AS lider
        FROM grupo_investigacion g
        JOIN profesor p ON p.cedula = g.cedula_profesor",

    'vista_profesores_grupo' => "
        SELECT g.nombre AS grupo,
               p.nombre AS profesor
        FROM grupo_investigacion g
        JOIN profesor p ON p.cedula = g.cedula_profesor
        UNION
        SELECT c.nombre_grupo_investigacion,
               p.nombre
        FROM colaborar c
        JOIN profesor p ON p.cedula = c.cedula_profesor",
];

/**
 * Reemplaza cada vista por "(definición) alias". Conserva el alias que ya tenga la consulta
 * (FROM vista_grupos vg) y, si no tiene, usa el nombre de la vista como alias.
 */
function sql_sin_vistas(string $sql): string {
    if (stripos($sql, 'vista_') === false) {
        return $sql;
    }
    $nombres = implode('|', array_map('preg_quote', array_keys(VISTAS_SQL)));
    $palabrasSql = 'WHERE|ON|JOIN|LEFT|RIGHT|INNER|OUTER|CROSS|GROUP|ORDER|LIMIT|UNION|HAVING|USING|SET|AND|OR';

    return preg_replace_callback(
        "/\\b($nombres)\\b(\\s+(?:AS\\s+)?(?!(?:$palabrasSql)\\b)[A-Za-z_]\\w*)?/i",
        function (array $m): string {
            $def   = '(' . trim(VISTAS_SQL[strtolower($m[1])]) . ')';
            $alias = (isset($m[2]) && $m[2] !== '') ? $m[2] : ' AS ' . $m[1];
            return $def . $alias;
        },
        $sql
    );
}

/** Conexión que traduce las vistas a subconsultas antes de enviar cada sentencia. */
class ConexionHosting extends mysqli {
    #[\ReturnTypeWillChange]
    public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT) {
        return parent::query(sql_sin_vistas($query), $result_mode);
    }

    #[\ReturnTypeWillChange]
    public function prepare(string $query) {
        return parent::prepare(sql_sin_vistas($query));
    }
}
