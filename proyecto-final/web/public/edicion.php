<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

require '/var/www/src/usuarios.php';

session_start(['use_strict_mode'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Lax']);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function e(string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$mensaje = ''; $errores = [];

try {
    $pdo = conectar();
} catch (Throwable $e) {
    die('<p style="color:red">Error DB: ' . e($e->getMessage()) . '</p>');
}

$usuario = null;
if (isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$usuario) $errores[] = 'Usuario ID ' . (int)$_GET['id'] . ' no existe';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { $errores[] = 'CSRF inválido'; }
    else {
        $id = (int)($_POST['id'] ?? 0);
        $datos = ['nombre'=>trim($_POST['nombre']??''), 'apellido'=>trim($_POST['apellido']??''), 'telefono'=>trim($_POST['telefono']??''), 'email'=>strtolower(trim($_POST['email']??''))];
        $clave = $_POST['password'] ?? '';
        if (empty($datos['nombre']) || empty($datos['apellido'])) $errores[] = 'Nombre y apellido requeridos';
        if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) $errores[] = 'Email inválido';
        if (!ctype_digit($datos['telefono'])) $errores[] = 'Teléfono solo números';
        if (!empty($clave) && strlen($clave) < 8) $errores[] = 'Password mín 8 caracteres';
        if (empty($errores)) {
            try {
                modificarUsuario($pdo, $id, $datos, $clave);
                $mensaje = '¡Modificado! Se sincronizará con LDAP en breve.';
                $stmt->execute([$id]); $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $e) { $errores[] = 'Error: ' . e($e->getMessage()); }
        }
    }
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Editar Usuario</title>
<style>body{font-family:sans-serif;max-width:500px;margin:2rem auto;padding:1rem}input,button{width:100%;padding:.5rem;margin:.3rem 0}button{background:#086359;color:white;border:none;cursor:pointer}.ok{color:green}.err{color:red;background:#fee;padding:.5rem;margin:.3rem 0}</style>
</head><body>
<h1>Editar Usuario</h1>
<p><a href="index.php">← Volver</a></p>
<?php if($mensaje):?><p class="ok"><?=e($mensaje)?></p><?php endif;?>
<?php foreach($errores as $err):?><p class="err"><?=e($err)?></p><?php endforeach;?>
<?php if($usuario):?>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="id" value="<?=(int)$usuario['id']?>">
<input name="nombre" placeholder="Nombre" value="<?=e($usuario['nombre'])?>" required>
<input name="apellido" placeholder="Apellido" value="<?=e($usuario['apellido'])?>" required>
<input name="telefono" placeholder="Teléfono" value="<?=e($usuario['telefono'])?>" required>
<input name="email" type="email" placeholder="Correo" value="<?=e($usuario['email'])?>" required>
<input name="password" type="password" placeholder="Nueva contraseña (vacío = no cambiar)">
<button type="submit">Guardar cambios</button>
</form>
<?php endif;?>
</body></html>
