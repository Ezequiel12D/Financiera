<?php

session_start();

require_once __DIR__ . '/../includes/db.php';

$errors = [];
$mensajeExito = '';

if (!isset($_SESSION['csrf_recuperar'])) {
    $_SESSION['csrf_recuperar'] = bin2hex(random_bytes(32));
}

if (
    isset($_SESSION['recuperacion_expira']) &&
    time() > $_SESSION['recuperacion_expira']
) {
    unset(
        $_SESSION['recuperacion_usuario_id'],
        $_SESSION['recuperacion_expira']
    );

    $errors[] = 'La sesión de recuperación venció. Volvé a verificar tus datos.';
}

// Procesar formularios

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_recuperar'], $token)) {

        $errors[] = 'Solicitud inválida. Actualizá la página e intentá nuevamente.';

    } else {

        $accion = $_POST['accion'] ?? '';

        // PASO 1: Verificar identidad

        if ($accion === 'verificar') {

            $email = trim($_POST['email'] ?? '');
            $dni = trim($_POST['dni'] ?? '');
            $fechaNacimiento = $_POST['fecha_nacimiento'] ?? '';

            if ($email === '' || $dni === '' || $fechaNacimiento === '') {

                $errors[] = 'Todos los campos son obligatorios.';

            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

                $errors[] = 'Ingresá un correo electrónico válido.';

            } else {

                $stmt = $conn->prepare("
                    SELECT id
                    FROM usuarios
                    WHERE email = ?
                    AND dni = ?
                    AND fecha_nacimiento = ?
                    LIMIT 1
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        'sss',
                        $email,
                        $dni,
                        $fechaNacimiento
                    );

                    $stmt->execute();

                    $stmt->bind_result($usuarioId);

                    if ($stmt->fetch()) {

                        session_regenerate_id(true);

                        $_SESSION['recuperacion_usuario_id'] = $usuarioId;
                        $_SESSION['recuperacion_expira'] = time() + 600;

                    } else {

                        $errors[] = 'Los datos ingresados no coinciden con nuestros registros.';

                    }

                    $stmt->close();

                } else {

                    $errors[] = 'Ocurrió un error al verificar los datos.';

                }
            }
        }

        // PASO 2: Cambiar contraseña
        elseif ($accion === 'cambiar') {

            if (
                !isset($_SESSION['recuperacion_usuario_id']) ||
                !isset($_SESSION['recuperacion_expira']) ||
                time() > $_SESSION['recuperacion_expira']
            ) {

                $errors[] = 'La sesión de recuperación venció. Volvé a empezar.';

            } else {

                $nuevaContrasena = $_POST['nueva_contrasena'] ?? '';
                $confirmarContrasena = $_POST['confirmar_contrasena'] ?? '';

                if ($nuevaContrasena === '' || $confirmarContrasena === '') {

                    $errors[] = 'Completá todos los campos.';

                } elseif (strlen($nuevaContrasena) < 6) {

                    $errors[] = 'La contraseña debe tener al menos 6 caracteres.';

                } elseif ($nuevaContrasena !== $confirmarContrasena) {

                    $errors[] = 'Las contraseñas no coinciden.';

                } else {

                    // Encriptar nueva contraseña

                    $contrasenaHash = password_hash(
                        $nuevaContrasena,
                        PASSWORD_DEFAULT
                    );

                    $usuarioId = $_SESSION['recuperacion_usuario_id'];

                    $stmt = $conn->prepare("
                        UPDATE usuarios
                        SET contrasena = ?
                        WHERE id = ?
                    ");

                    if ($stmt) {

                        $stmt->bind_param(
                            'si',
                            $contrasenaHash,
                            $usuarioId
                        );

                        if ($stmt->execute()) {

                            unset(
                                $_SESSION['recuperacion_usuario_id'],
                                $_SESSION['recuperacion_expira']
                            );

                            $_SESSION['csrf_recuperar'] = bin2hex(random_bytes(32));

                            session_regenerate_id(true);

                            $mensajeExito = 'Tu contraseña fue cambiada correctamente.';

                        } else {

                            $errors[] = 'No se pudo actualizar la contraseña.';

                        }

                        $stmt->close();

                    } else {

                        $errors[] = 'Ocurrió un error al actualizar la contraseña.';

                    }
                }
            }
        }
    }
}

$pasoDos = isset($_SESSION['recuperacion_usuario_id']) &&
    isset($_SESSION['recuperacion_expira']) &&
    time() <= $_SESSION['recuperacion_expira'];

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Recuperar Contraseña - FinancieraYA</title>

    <link href="../css/bootstrap.css" rel="stylesheet">

    <link rel="stylesheet" href="../css/style_recuperar_password.css">

</head>

<body>

    <div class="card">

        <div class="card-body">

            <h2>Recuperar Contraseña</h2>

            <?php if ($mensajeExito !== ''): ?>

                <div class="alert alert-success">
                    <?= htmlspecialchars($mensajeExito) ?>
                </div>

                <a href="login.php" class="btn btn-primary">
                    Volver al Inicio de Sesión
                </a>

            <?php else: ?>

                <?php if (!$pasoDos): ?>

                    <p class="descripcion">
                        Para recuperar tu cuenta, ingresá los datos
                        con los que te registraste.
                    </p>

                    <form method="POST" action="recuperar_password.php">

                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_recuperar']) ?>">

                        <input type="hidden" name="accion" value="verificar">

                        <div class="mb-3">

                            <label for="email" class="form-label">
                                Correo electrónico:
                            </label>

                            <input type="email" name="email" id="email" class="form-control" placeholder="Ingresá tu correo"
                                autocomplete="email" required>

                        </div>

                        <div class="mb-3">

                            <label for="dni" class="form-label">
                                DNI:
                            </label>

                            <input type="text" name="dni" id="dni" class="form-control" placeholder="Ingresá tu DNI"
                                inputmode="numeric" required>

                        </div>

                        <div class="mb-3">

                            <label for="fecha_nacimiento" class="form-label">
                                Fecha de nacimiento:
                            </label>

                            <input type="date" name="fecha_nacimiento" id="fecha_nacimiento" class="form-control" required>

                        </div>

                        <button type="submit" class="btn btn-primary">
                            Verificar mis datos
                        </button>

                    </form>

                <?php else: ?>

                    <p class="descripcion">
                        Tus datos fueron verificados.
                        Ahora podés establecer una nueva contraseña.
                    </p>

                    <form method="POST" action="recuperar_password.php">

                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_recuperar']) ?>">

                        <input type="hidden" name="accion" value="cambiar">

                        <div class="mb-3">

                            <label for="nueva_contrasena" class="form-label">
                                Nueva contraseña:
                            </label>

                            <input type="password" name="nueva_contrasena" id="nueva_contrasena" class="form-control"
                                minlength="6" autocomplete="new-password" required>

                        </div>

                        <div class="mb-3">

                            <label for="confirmar_contrasena" class="form-label">
                                Confirmar contraseña:
                            </label>

                            <input type="password" name="confirmar_contrasena" id="confirmar_contrasena" class="form-control"
                                minlength="6" autocomplete="new-password" required>

                        </div>

                        <button type="submit" class="btn btn-primary">
                            Cambiar contraseña
                        </button>

                    </form>

                <?php endif; ?>

                <?php if (!empty($errors)): ?>

                    <div class="alert alert-danger">

                        <?php foreach ($errors as $error): ?>

                            <p><?= htmlspecialchars($error) ?></p>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

                <div class="volver">

                    <a href="login.php">
                        Volver al Inicio de Sesión
                    </a>

                </div>

            <?php endif; ?>

        </div>

    </div>

</body>

</html>