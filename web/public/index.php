<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/usuarios.php';

session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function entrada(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? $valor : '';
}

function escapar(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function volver(): never
{
    header('Location: /', true, 303);
    exit;
}

function iniciarEdicion(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['usuario_id'] = $id;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function validar(array $perfil, string $clave, bool $alta): array
{
    $errores = [];
    foreach (['nombre', 'apellido'] as $campo) {
        if (!preg_match('/\A[\p{L}\p{M} .’\'-]{1,80}\z/u', $perfil[$campo])
            || normalizarNombre($perfil[$campo]) === '') {
            $errores[] = "Escribe un $campo válido de hasta 80 caracteres.";
        }
    }

    $digitos = preg_replace('/\D/', '', $perfil['telefono']);
    if (!preg_match('/\A\+?[0-9 ()-]{6,30}\z/', $perfil['telefono']) || strlen($digitos) < 6) {
        $errores[] = 'Escribe un teléfono con al menos seis dígitos.';
    }

    if (strlen($perfil['email']) > 254 || !filter_var($perfil['email'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'Escribe un correo válido.';
    }

    if (($alta || $clave !== '') && !preg_match('/\A[^\p{C}]{8,128}\z/u', $clave)) {
        $errores[] = 'La contraseña debe tener entre 8 y 128 caracteres.';
    }

    return $errores;
}

$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);
$id = (int) ($_SESSION['usuario_id'] ?? 0);
$edicion = $id > 0;
$acceso = !$edicion && isset($_GET['editar']);
$datos = array_fill_keys(['nombre', 'apellido', 'telefono', 'email'], '');
$errores = [];
$username = '';
$accion = entrada('accion');
$conservarEntrada = false;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], entrada('csrf'))) {
            http_response_code(403);
            $errores[] = 'La sesión del formulario venció. Vuelve a intentarlo.';
        } elseif ($accion === 'salir') {
            $_SESSION = [];
            session_regenerate_id(true);
            volver();
        } elseif ($accion === 'acceder' && !$edicion) {
            $acceso = true;
            $username = strtolower(trim(entrada('username')));
            $consulta = conectar()->prepare('SELECT id, password_hash FROM usuarios WHERE username = ?');
            $consulta->execute([$username]);
            $usuario = $consulta->fetch(PDO::FETCH_ASSOC);
            if (!$usuario || !verificarClave(entrada('password'), $usuario['password_hash'])) {
                http_response_code(401);
                $errores[] = 'El usuario o la contraseña no coinciden.';
            } else {
                iniciarEdicion((int) $usuario['id']);
                volver();
            }
        } elseif ($accion === ($edicion ? 'editar' : 'crear')) {
            $conservarEntrada = true;
            foreach (array_keys($datos) as $campo) {
                $datos[$campo] = trim(entrada($campo));
            }
            $datos['email'] = strtolower($datos['email']);
            $clave = entrada('password');
            $errores = validar($datos, $clave, !$edicion);

            if ($errores) {
                http_response_code(422);
            } elseif ($edicion) {
                modificarUsuario(conectar(), $id, $datos, $clave);
                $_SESSION['mensaje'] = 'Cambios guardados.';
                volver();
            } else {
                $usuario = crearUsuario(conectar(), $datos, $clave);
                iniciarEdicion($usuario['id']);
                $_SESSION['mensaje'] = 'Registro guardado. Tu usuario es ' . $usuario['username'] . '.';
                volver();
            }
        } else {
            http_response_code(400);
            $errores[] = 'Abre el formulario correspondiente y vuelve a enviarlo.';
        }
    }
} catch (PDOException $error) {
    if (duplicado($error, 'uq_usuarios_email')) {
        http_response_code(409);
        $errores[] = 'Ese correo ya está registrado.';
    } else {
        http_response_code(503);
        error_log('No se pudo procesar el formulario. SQLSTATE: ' . $error->getCode());
        $errores[] = 'El servicio no pudo guardar o consultar el registro. Inténtalo de nuevo.';
    }
}

if ($edicion) {
    try {
        $consulta = conectar()->prepare('SELECT username, nombre, apellido, telefono, email FROM usuarios WHERE id = ?');
        $consulta->execute([$id]);
        $usuario = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($usuario === false) {
            unset($_SESSION['usuario_id']);
            volver();
        }
        $username = $usuario['username'];
        if (!$conservarEntrada) {
            $datos = array_intersect_key($usuario, $datos);
        }
    } catch (PDOException $error) {
        http_response_code(503);
        error_log('No se pudo recuperar el registro. SQLSTATE: ' . $error->getCode());
        if (!$errores) {
            $errores[] = 'El servicio no pudo recuperar el registro. Inténtalo de nuevo.';
        }
    }
}

$titulo = $edicion ? 'Edita tus datos' : ($acceso ? 'Accede a tu registro' : 'Crea tu registro');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escapar($titulo) ?> | Registro de usuarios</title>
    <link rel="stylesheet" href="/estilos.css">
</head>
<body>
    <main>
        <header>
            <a href="/" class="marca">Registro de usuarios</a>
            <?php if ($edicion): ?>
                <form method="post" action="/">
                    <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
                    <button class="enlace" type="submit" name="accion" value="salir">Cerrar sesión</button>
                </form>
            <?php elseif (!$acceso): ?>
                <a href="/?editar=1">Editar mi registro</a>
            <?php endif; ?>
        </header>

        <section class="tarjeta" aria-labelledby="titulo">
            <h1 id="titulo"><?= escapar($titulo) ?></h1>
            <?php if ($edicion && $username !== ''): ?>
                <p class="usuario">Usuario <strong><?= escapar($username) ?></strong></p>
            <?php endif; ?>
            <?php if ($mensaje !== ''): ?>
                <p class="aviso exito" role="status"><?= escapar($mensaje) ?></p>
            <?php endif; ?>
            <?php if ($errores): ?>
                <ul class="aviso errores" role="alert">
                    <?php foreach ($errores as $error): ?>
                        <li><?= escapar($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($acceso): ?>
                <form method="post" action="/?editar=1" class="campos">
                    <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
                    <label>Usuario <input name="username" value="<?= escapar($username) ?>" autocomplete="username" maxlength="180" required></label>
                    <label>Contraseña <input type="password" name="password" autocomplete="current-password" maxlength="128" required></label>
                    <button type="submit" name="accion" value="acceder">Acceder</button>
                </form>
                <a class="volver" href="/">Crear un registro</a>
            <?php elseif (!$edicion || $username !== ''): ?>
                <form method="post" action="/" class="campos">
                    <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
                    <div class="fila">
                        <label>Nombre <input name="nombre" value="<?= escapar($datos['nombre']) ?>" autocomplete="given-name" maxlength="80" required></label>
                        <label>Apellido <input name="apellido" value="<?= escapar($datos['apellido']) ?>" autocomplete="family-name" maxlength="80" required></label>
                    </div>
                    <label>Teléfono <input type="tel" name="telefono" value="<?= escapar($datos['telefono']) ?>" autocomplete="tel" minlength="6" maxlength="30" required></label>
                    <label>Correo <input type="email" name="email" value="<?= escapar($datos['email']) ?>" autocomplete="email" maxlength="254" required></label>
                    <label>
                        <?= $edicion ? 'Nueva contraseña (opcional)' : 'Contraseña' ?>
                        <input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="128" aria-describedby="ayuda-clave"<?= $edicion ? '' : ' required' ?>>
                        <span id="ayuda-clave" class="ayuda"><?= $edicion ? 'Déjala en blanco para conservar la actual.' : 'Usa al menos ocho caracteres.' ?></span>
                    </label>
                    <button type="submit" name="accion" value="<?= $edicion ? 'editar' : 'crear' ?>"><?= $edicion ? 'Guardar cambios' : 'Registrar' ?></button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
