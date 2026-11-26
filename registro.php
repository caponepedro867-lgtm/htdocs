<?php
require_once __DIR__ . '/cliente_auth.php';

if (cliente_autenticado()) {
    header('Location: index.php');
    exit;
}

$error = '';
$nombre = '';
$correo = '';
$telefono = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim(campo_post_cliente('nombre'));
    $correo = mb_strtolower(trim(campo_post_cliente('correo')), 'UTF-8');
    $telefono = trim(campo_post_cliente('telefono'));
    $contrasena = campo_post_cliente('contrasena');
    $token = campo_post_cliente('csrf_token');

    if (!token_csrf_cliente_valido($token)) {
        http_response_code(403);
        $error = 'El formulario venció o la solicitud no es válida. Recarga la página e inténtalo nuevamente.';
    } elseif ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 280) {
        $error = 'Escribe tu nombre (máximo 280 caracteres).';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo, 'UTF-8') > 200) {
        $error = 'Escribe un correo electrónico válido (máximo 200 caracteres).';
    } elseif (!preg_match('/^[0-9]{10}$/D', $telefono)) {
        $error = 'Escribe un número celular válido de 10 dígitos.';
    } elseif (mb_strlen($contrasena, 'UTF-8') < 8 || strlen($contrasena) > 72) {
        $error = 'La contraseña debe tener al menos 8 caracteres y no superar 72 bytes.';
    } else {
        try {
            $consultaCorreo = $conexion->prepare(
                'SELECT id FROM usuarios WHERE correo = ? LIMIT 1'
            );
            if (!$consultaCorreo) {
                throw new RuntimeException('No se pudo preparar la verificación del correo.');
            }

            $consultaCorreo->bind_param('s', $correo);
            $consultaCorreo->execute();
            $correoExistente = $consultaCorreo->get_result()->fetch_assoc();
            $consultaCorreo->close();

            if ($correoExistente) {
                $error = 'Ese correo ya tiene una cuenta. Inicia sesión o usa otro correo.';
            } else {
                $hashContrasena = password_hash($contrasena, PASSWORD_DEFAULT);
                $telefonoGuardado = $telefono;
                $rolCliente = 'cliente';

                $consultaRegistro = $conexion->prepare(
                    'INSERT INTO usuarios (nombre, correo, contrasena, telefono, rol)
                     VALUES (?, ?, ?, ?, ?)'
                );
                if (!$consultaRegistro) {
                    throw new RuntimeException('No se pudo preparar el registro de la cuenta.');
                }

                $consultaRegistro->bind_param(
                    'sssss',
                    $nombre,
                    $correo,
                    $hashContrasena,
                    $telefonoGuardado,
                    $rolCliente
                );
                $consultaRegistro->execute();
                $consultaRegistro->close();

                $_SESSION['aviso_login_cliente'] = 'Tu cuenta se creó correctamente. Ya puedes iniciar sesión.';
                header('Location: login_cliente.php');
                exit;
            }
        } catch (mysqli_sql_exception $exception) {
            if ((int) $exception->getCode() === 1062) {
                $error = 'Ese correo ya tiene una cuenta. Inicia sesión o usa otro correo.';
            } else {
                error_log('Error al registrar un cliente: ' . $exception->getMessage());
                $error = 'No se pudo crear tu cuenta en este momento. Inténtalo nuevamente.';
            }
        } catch (RuntimeException $exception) {
            error_log('Error al preparar el registro de cliente: ' . $exception->getMessage());
            $error = 'No se pudo crear tu cuenta en este momento. Inténtalo nuevamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear cuenta | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body class="pagina-auth-cliente">
    <main class="contenedor-auth-cliente">
        <section class="tarjeta-auth-cliente" aria-labelledby="titulo-registro">
            <a class="marca" href="index.php" aria-label="Volver a Chikita Mosha">
                <span class="marca-icono" aria-hidden="true">♡</span>
                <span>Chikita <strong>Mosha</strong></span>
            </a>
            <p class="sobretitulo">Cuenta de cliente</p>
            <h1 id="titulo-registro">Crear cuenta</h1>
            <p class="intro-auth-cliente">Regístrate para disfrutar de Chikita Mosha.</p>

            <?php if ($error !== ''): ?>
                <p class="mensaje-auth-cliente error-auth-cliente" role="alert"><?= escapar_cliente($error) ?></p>
            <?php endif; ?>

            <form class="formulario-auth-cliente" method="post" action="registro.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">

                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" type="text" maxlength="280" autocomplete="name" required
                    value="<?= escapar_cliente($nombre) ?>">

                <label for="correo">Correo electrónico</label>
                <input id="correo" name="correo" type="email" maxlength="200" autocomplete="email" required
                    value="<?= escapar_cliente($correo) ?>">

                <label for="telefono">Número de celular</label>
                <input id="telefono" name="telefono" type="tel" maxlength="10" minlength="10"
                    inputmode="numeric" pattern="[0-9]{10}" autocomplete="tel" required
                    value="<?= escapar_cliente($telefono) ?>">
                <small class="ayuda-auth-cliente">Lo usaremos únicamente para coordinar tu pedido.</small>

                <label for="contrasena">Contraseña</label>
                <input id="contrasena" name="contrasena" type="password" minlength="8" maxlength="72"
                    autocomplete="new-password" required>
                <small class="ayuda-auth-cliente">Usa al menos 8 caracteres.</small>

                <button class="boton boton-principal boton-auth-cliente" type="submit">Crear cuenta</button>
            </form>

            <p class="enlace-cambio-auth">¿Ya tienes una cuenta? <a href="login_cliente.php">Inicia sesión</a></p>
            <a class="volver-auth-cliente" href="index.php">← Volver a la tienda</a>
        </section>
    </main>
</body>
</html>
