<?php
require_once __DIR__ . '/cliente_auth.php';

if (!cliente_autenticado()) {
    header('Location: login_cliente.php');
    exit;
}

$error = '';
$tipo = '';
$contenido = '';
$aviso = '';

if (isset($_SESSION['aviso_queja_cliente']) && is_string($_SESSION['aviso_queja_cliente'])) {
    $aviso = $_SESSION['aviso_queja_cliente'];
    unset($_SESSION['aviso_queja_cliente']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo = campo_post_cliente('tipo');
    $contenido = trim(campo_post_cliente('mensaje'));
    $token = campo_post_cliente('csrf_token');

    if (!token_csrf_cliente_valido($token)) {
        http_response_code(403);
        $error = 'El formulario venció o la solicitud no es válida. Recarga la página e inténtalo nuevamente.';
    } elseif (!in_array($tipo, ['queja', 'sugerencia'], true)) {
        $error = 'Selecciona si deseas enviar una queja o una sugerencia.';
    } elseif ($contenido === '') {
        $error = 'Escribe el mensaje que deseas enviar.';
    } elseif (mb_strlen($contenido, 'UTF-8') > 4000) {
        $error = 'El mensaje no puede superar los 4,000 caracteres.';
    } else {
        try {
            $consulta = $conexion->prepare(
                'INSERT INTO quejas (id_usuario, tipo, mensaje, fecha, estado)
                 VALUES (?, ?, ?, NOW(), ?)'
            );
            if (!$consulta) {
                throw new RuntimeException('No se pudo preparar el registro del mensaje.');
            }

            $idUsuario = (int) $_SESSION['cliente_id'];
            $estadoInicial = 'pendiente';
            $consulta->bind_param('isss', $idUsuario, $tipo, $contenido, $estadoInicial);
            $consulta->execute();
            $consulta->close();

            $_SESSION['aviso_queja_cliente'] = 'Tu mensaje se registró correctamente. Gracias por compartirlo con nosotros.';
            header('Location: quejas_cliente.php');
            exit;
        } catch (mysqli_sql_exception $exception) {
            error_log('Error al registrar un mensaje de cliente: ' . $exception->getMessage());
            $error = 'No se pudo registrar tu mensaje en este momento. Inténtalo nuevamente.';
        } catch (RuntimeException $exception) {
            error_log('Error al preparar el mensaje de cliente: ' . $exception->getMessage());
            $error = 'No se pudo registrar tu mensaje en este momento. Inténtalo nuevamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quejas y sugerencias | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body class="pagina-auth-cliente">
    <main class="contenedor-auth-cliente">
        <section class="tarjeta-auth-cliente" aria-labelledby="titulo-queja">
            <a class="marca" href="index.php" aria-label="Volver a Chikita Mosha">
                <span class="marca-icono" aria-hidden="true">♡</span>
                <span>Chikita <strong>Mosha</strong></span>
            </a>
            <p class="sobretitulo">Tu opinión nos importa</p>
            <h1 id="titulo-queja">Quejas y sugerencias</h1>
            <p class="intro-auth-cliente">Cuéntanos cómo podemos mejorar tu experiencia.</p>

            <?php if ($aviso !== ''): ?>
                <p class="mensaje-auth-cliente exito-auth-cliente" role="status"><?= escapar_cliente($aviso) ?></p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="mensaje-auth-cliente error-auth-cliente" role="alert"><?= escapar_cliente($error) ?></p>
            <?php endif; ?>

            <form class="formulario-auth-cliente formulario-queja-cliente" method="post" action="quejas_cliente.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">

                <label for="tipo-queja">Tipo de mensaje</label>
                <select id="tipo-queja" name="tipo" required>
                    <option value="">Selecciona una opción</option>
                    <option value="queja" <?= $tipo === 'queja' ? 'selected' : '' ?>>Queja</option>
                    <option value="sugerencia" <?= $tipo === 'sugerencia' ? 'selected' : '' ?>>Sugerencia</option>
                </select>

                <label for="mensaje-queja">Mensaje</label>
                <textarea id="mensaje-queja" name="mensaje" rows="7" maxlength="4000" required><?= escapar_cliente($contenido) ?></textarea>
                <small class="ayuda-auth-cliente">Máximo 4,000 caracteres.</small>

                <button class="boton boton-principal boton-auth-cliente" type="submit">Enviar mensaje</button>
            </form>

            <a class="volver-auth-cliente" href="index.php">← Volver a la tienda</a>
        </section>
    </main>
</body>
</html>
