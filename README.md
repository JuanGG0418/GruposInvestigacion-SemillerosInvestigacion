# Investigación UD — Grupos y Semilleros de Investigación

Aplicación web para gestionar **grupos de investigación, proyectos, profesores, estudiantes y facultades** de una universidad, con control de acceso por roles y énfasis en el diseño de la base de datos (vistas, triggers, procedimientos almacenados y roles de MariaDB/MySQL).

## Funcionalidades

- Inicio de sesión con código (estudiantes) o cédula (profesores y decanos).
- Modo visitante de solo lectura.
- Panel con resumen de proyectos, grupos de investigación y facultades.
- Creación y gestión de proyectos (iniciar, finalizar, extender, agregar o retirar participantes).
- Gestión de grupos de investigación y sus colaboradores.
- Permisos según el rol de cada usuario.

| Rol | Qué puede hacer |
|---|---|
| Visitante | Consultar información (solo lectura) |
| Estudiante | Consultar información |
| Profesor | Gestionar proyectos |
| Líder | Gestionar proyectos y grupos |
| Decano | Gestionar proyectos y grupos |
| Administrador | Acceso total |

Más detalle en [`App/manual_usuario.html`](App/manual_usuario.html).

## Tecnologías

PHP 8 · MySQL / MariaDB (`mysqli`, consultas preparadas) · Bootstrap 5 · HTML y CSS.

## Estructura

```
App/            Aplicación (login, panel, proyectos, grupos, funciones, conexión y vistas.php)
Bd/             Scripts de la base de datos
Documentacion/  Notas y pendientes del proyecto
index.php       Redirige a /App/
```

## Dos modos de ejecución

El proyecto se usa en dos entornos con la misma base de código:

| | Hosting (InfinityFree) | Local completo (XAMPP) |
|---|---|---|
| Base de datos | Solo tablas. El hosting no permite crear vistas, triggers, procedimientos ni usuarios extra | `Bd/ScriptBD.txt`: tablas, vistas, triggers, procedimientos y roles de MariaDB |
| Vistas (`vista_*`) | Se emulan con subconsultas (`App/vistas.php`) | Vistas nativas de la base de datos |
| Validaciones de los triggers | Hechas en PHP (`funciones.php`) | Hechas en PHP y también en los triggers |
| `config.local.php` | `'vistas_nativas' => false` | `'vistas_nativas' => true` (o `false`, también funciona) |

La versión de este repositorio es la que se despliega en el hosting.

## Instalación local (XAMPP)

1. Copia el proyecto en `C:\xampp\htdocs\`.
2. Inicia **Apache** y **MySQL** desde el panel de XAMPP.
3. En phpMyAdmin, ejecuta el script `Bd/ScriptBD.txt`: crea la base `proyecto_investigacion` con tablas, vistas, triggers, procedimientos y roles.
4. Crea tu configuración privada:
   - Copia `App/config.example.php` como `App/config.local.php`.
   - Completa host, usuario, clave y nombre de la base de datos.
5. Abre `http://localhost/GruposInvestigacion-SemillerosInvestigacion/`.

> `App/config.local.php` está en `.gitignore`. **Nunca lo subas a GitHub.**

## Despliegue (InfinityFree)

1. Sube el contenido por FTP/SFTP. Para VS Code, copia `sftp.example.json` como `.vscode/sftp.json` y completa tus datos (ese archivo está en `.gitignore`).
2. Sube `App/config.local.php` al servidor con los datos de tu base remota. Debe estar en el servidor **antes** que el nuevo `conexion.php`.

## Seguridad

- Las credenciales viven solo en `App/config.local.php` (fuera de Git).
- Las contraseñas de los usuarios se guardan con `password_hash` y se verifican con `password_verify`.
- Las consultas con datos del usuario usan sentencias preparadas o conversión de tipos.
- Los formularios `POST` llevan token CSRF y la sesión se regenera al iniciar sesión.
- `Bd/generar_usuarios.php` es solo una herramienta local para generar hashes: no la subas al servidor.

## Pendientes

Consulta [`Documentacion/Notas_faltantes.txt`](Documentacion/Notas_faltantes.txt).
