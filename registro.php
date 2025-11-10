<?php
session_start();
require 'db.php';

// Redirigir si ya está logueado
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if (empty($username) || empty($password) || empty($confirm)) {
        $error = 'Completa todos los campos.';
    } elseif ($password !== $confirm) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        // Verificar si el usuario ya existe
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() > 0) {
            $error = 'Usuario en uso.';
        } else {
            // Insertar nuevo usuario
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO usuarios (username, password_hash) VALUES (?, ?)');
            if ($stmt->execute([$username, $hash])) {
                $success = 'Registro exitoso. <a href="index.php" class="link">Inicia sesión</a>';
            } else {
                $error = 'Error al crear cuenta.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registro - TechStore</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container-auth">
    <div class="card">
        <h1 class="h1-auth">Crear Cuenta</h1>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <?php if (empty($success)): ?>
            <form action="registro.php" method="POST">
                <div class="form-group">
                    <label for="username">Usuario</label>
                    <input type="text" id="username" name="username" class="form-input" required>
                </div>
                <div class="form-group">
                    <label for="password">Contraseña</label>
                    <input type="password" id="password" name="password" class="form-input" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirmar Contraseña</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-input" required>
                </div>
                <button type="submit" class="btn btn-primary">Registrarse</button>
            </form>
        <?php endif; ?>

        <p class="text-center mt-4">
            ¿Ya tienes cuenta? <a href="index.php" class="link">Inicia sesión</a>
        </p>
    </div>
</div>
</body>
</html>
