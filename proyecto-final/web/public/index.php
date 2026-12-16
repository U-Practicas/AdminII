<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/usuarios.php';
session_start(['use_strict_mode'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Lax']);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
$mensaje = ''; $errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { 
        $errores[] = 'CSRF inválido'; 
    } else {
        $datos = [
            'nombre' => trim($_POST['nombre'] ?? ''), 
            'apellido' => trim($_POST['apellido'] ?? ''), 
            'telefono' => trim($_POST['telefono'] ?? ''), 
            'email' => strtolower(trim($_POST['email'] ?? ''))
        ];
        
        // ===== VALIDACIÓN COMPLETA (§5.1.4 Fase C punto 2) =====
        if (empty($datos['nombre']) || empty($datos['apellido'])) 
            $errores[] = 'Nombre y apellido son requeridos';
        if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) 
            $errores[] = 'Formato de email inválido';
        if (!ctype_digit($datos['telefono'])) 
            $errores[] = 'Teléfono debe contener solo números';
        if (strlen($_POST['password'] ?? '') < 8) 
            $errores[] = 'Contraseña debe tener al menos 8 caracteres';
        // =====================================================
        
        if (empty($errores)) {
            try { 
                crearUsuario(conectar(), $datos, $_POST['password'] ?? ''); 
                $mensaje = '¡Usuario registrado! Será sincronizado con LDAP en breve.'; 
            }
            catch (Exception $e) { $errores[] = 'Error: ' . e($e->getMessage()); }
        }
    }
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Registro</title>
<style>body{font-family:sans-serif;max-width:500px;margin:2rem auto;padding:1rem}input,button{width:100%;padding:.5rem;margin:.3rem 0}button{background:#086359;color:white;border:none;cursor:pointer}.ok{color:green}.err{color:red}</style>
</head><body>
<h1>Registro de Usuarios</h1>
<?php if ($mensaje): ?><p class="ok"><?= e($mensaje) ?></p><?php endif; ?>
<?php foreach ($errores as $err): ?><p class="err"><?= e($err) ?></p><?php endforeach; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<input name="nombre" placeholder="Nombre" required>
<input name="apellido" placeholder="Apellido" required>
<input name="telefono" placeholder="Teléfono (solo números)" required>
<input name="email" type="email" placeholder="Correo" required>
<input name="password" type="password" placeholder="Contraseña (mín. 8 caracteres)" minlength="8" required>
<button type="submit">Registrar</button>
</form></body></html>
