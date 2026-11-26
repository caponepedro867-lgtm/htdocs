<?php
require_once __DIR__ . '/cliente_auth.php';

$destinoSesion = '';
$destinosPermitidos = [
    'carrito.php',
    'catalogo.php',
    'finalizar_pedido.php',
    'pago_mercadopago.php',
    'mis_pedidos.php',
];
if (isset($_GET['next']) && is_string($_GET['next'])
    && in_array($_GET['next'], $destinosPermitidos, true)
) {
    $destinoSesion = $_GET['next'];
}
$accionLogin = 'login_cliente.php' . ($destinoSesion !== '' ? '?next=' . rawurlencode($destinoSesion) : '');

if (cliente_autenticado()) {
    header('Location: ' . ($destinoSesion !== '' ? $destinoSesion : 'index.php'));
    exit;
}

$error = '';
$aviso = '';
$correo = '';

if (isset($_SESSION['aviso_login_cliente']) && is_string($_SESSION['aviso_login_cliente'])) {
    $aviso = $_SESSION['aviso_login_cliente'];
    unset($_SESSION['aviso_login_cliente']);
}
if (isset($_GET['cerrado']) && $_GET['cerrado'] === '1') {
    $aviso = 'Cerraste tu sesión correctamente.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = mb_strtolower(trim(campo_post_cliente('correo')), 'UTF-8');
    $contrasena = campo_post_cliente('contrasena');
    $token = campo_post_cliente('csrf_token');

    if (!token_csrf_cliente_valido($token)) {
        http_response_code(403);
        $error = 'El formulario venció o la solicitud no es válida. Recarga la página e inténtalo nuevamente.';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $contrasena === '') {
        $error = 'El correo o la contraseña no son correctos.';
    } else {
        try {
            $consulta = $conexion->prepare(
                'SELECT id, nombre, contrasena
                 FROM usuarios
                 WHERE correo = ? AND rol = ?
                 LIMIT 1'
            );
            if (!$consulta) {
                throw new RuntimeException('No se pudo preparar el inicio de sesión.');
            }

            $rolCliente = 'cliente';
            $consulta->bind_param('ss', $correo, $rolCliente);
            $consulta->execute();
            $cliente = $consulta->get_result()->fetch_assoc();
            $consulta->close();

            if ($cliente && password_verify($contrasena, $cliente['contrasena'])) {
                if (!session_regenerate_id(true)) {
                    $error = 'No se pudo iniciar sesión. Inténtalo nuevamente.';
                } else {
                    unset($_SESSION['csrf_cliente']);
                    $_SESSION['cliente_id'] = (int) $cliente['id'];
                    $_SESSION['cliente_nombre'] = $cliente['nombre'];
                    header('Location: ' . ($destinoSesion !== '' ? $destinoSesion : 'index.php'));
                    exit;
                }
            } else {
                $error = 'El correo o la contraseña no son correctos.';
            }
        } catch (mysqli_sql_exception $exception) {
            error_log('Error al iniciar sesión de cliente: ' . $exception->getMessage());
            $error = 'No se pudo iniciar sesión en este momento. Inténtalo nuevamente.';
        } catch (RuntimeException $exception) {
            error_log('Error al preparar el inicio de sesión de cliente: ' . $exception->getMessage());
            $error = 'No se pudo iniciar sesión en este momento. Inténtalo nuevamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body class="pagina-auth-cliente">
    <main class="contenedor-auth-cliente">
        <section class="tarjeta-auth-cliente" aria-labelledby="titulo-login">
            <a class="marca" href="index.php" aria-label="Volver a Chikita Mosha">
                <span class="marca-icono" aria-hidden="true">♡</span>
                <span>Chikita <strong>Mosha</strong></span>
            </a>
            <p class="sobretitulo">Cuenta de cliente</p>
            <h1 id="titulo-login">Iniciar sesión</h1>
            <p class="intro-auth-cliente">Qué gusto tenerte de vuelta.</p>

            <?php if ($aviso !== ''): ?>
                <p class="mensaje-auth-cliente exito-auth-cliente" role="status"><?= escapar_cliente($aviso) ?></p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="mensaje-auth-cliente error-auth-cliente" role="alert"><?= escapar_cliente($error) ?></p>
            <?php endif; ?>

            <form class="formulario-auth-cliente" method="post" action="<?= escapar_cliente($accionLogin) ?>">
                <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">

                <label for="correo">Correo electrónico</label>
                <input id="correo" name="correo" type="email" maxlength="200" autocomplete="username" required
                    value="<?= escapar_cliente($correo) ?>">

                <label for="contrasena">Contraseña</label>
                <input id="contrasena" name="contrasena" type="password" autocomplete="current-password" required>

                <button class="boton boton-principal boton-auth-cliente" type="submit">Iniciar sesión</button>
            </form>

            <p class="enlace-cambio-auth">¿Aún no tienes cuenta? <a href="registro.php">Regístrate</a></p>
            <a class="volver-auth-cliente" href="index.php">← Volver a la tienda</a>
        </section>
    </main>
</body>
</html>
