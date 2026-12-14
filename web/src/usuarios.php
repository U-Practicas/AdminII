<?php
declare(strict_types=1);

function conectar(): PDO
{
    $host = getenv('DB_HOST') ?: 'db';
    $puerto = getenv('DB_PORT') ?: '3306';
    $base = getenv('DB_NAME');

    return new PDO(
        "mysql:host=$host;port=$puerto;dbname=$base;charset=utf8mb4",
        getenv('DB_USER'),
        getenv('DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
}

function generarHash(string $clave): string
{
    $sal = random_bytes(16);
    return '{SSHA}' . base64_encode(sha1($clave . $sal, true) . $sal);
}

function verificarClave(string $clave, string $hash): bool
{
    if (!str_starts_with($hash, '{SSHA}')) {
        return false;
    }

    $datos = base64_decode(substr($hash, 6), true);
    if ($datos === false || strlen($datos) <= 20) {
        return false;
    }

    return hash_equals(substr($datos, 0, 20), sha1($clave . substr($datos, 20), true));
}

function normalizarNombre(string $valor): string
{
    $valor = strtr($valor, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
    ]);
    $valor = preg_replace('/\p{Mn}+/u', '', $valor) ?? '';
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($valor)), '-');
}

function registrarEvento(PDO $pdo, int $id, string $tipo): void
{
    $consulta = $pdo->prepare('INSERT INTO bitacora (usuario_id, tipo) VALUES (?, ?)');
    $consulta->execute([$id, $tipo]);
}

function duplicado(PDOException $error, string $indice): bool
{
    return (int) ($error->errorInfo[1] ?? 0) === 1062
        && preg_match("/(?:[.'])" . preg_quote($indice, '/') . "'$/D", $error->errorInfo[2] ?? '') === 1;
}

function crearUsuario(PDO $pdo, array $datos, string $clave): array
{
    $base = normalizarNombre($datos['nombre']) . '.' . normalizarNombre($datos['apellido']);
    $hash = generarHash($clave);
    $alta = $pdo->prepare(
        'INSERT INTO usuarios (username, nombre, apellido, password_hash, telefono, email)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $pdo->beginTransaction();
    try {
        for ($numero = 1; ; $numero++) {
            $username = $numero === 1 ? $base : $base . $numero;
            try {
                $alta->execute([$username, $datos['nombre'], $datos['apellido'], $hash, $datos['telefono'], $datos['email']]);
                break;
            } catch (PDOException $error) {
                if (!duplicado($error, 'uq_usuarios_username')) {
                    throw $error;
                }
            }
        }

        $id = (int) $pdo->lastInsertId();
        registrarEvento($pdo, $id, 'creacion');
        $pdo->commit();
        return ['id' => $id, 'username' => $username];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function modificarUsuario(PDO $pdo, int $id, array $datos, string $clave): void
{
    $hash = $clave === '' ? null : generarHash($clave);
    $cambio = $pdo->prepare(
        'UPDATE usuarios
         SET nombre = ?, apellido = ?, telefono = ?, email = ?,
             password_hash = COALESCE(?, password_hash), sincronizado = 0,
             actualizado_en = CURRENT_TIMESTAMP(6)
         WHERE id = ?'
    );

    $pdo->beginTransaction();
    try {
        $cambio->execute([$datos['nombre'], $datos['apellido'], $datos['telefono'], $datos['email'], $hash, $id]);
        registrarEvento($pdo, $id, 'modificacion');
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
