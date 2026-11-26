<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/mercadopago.php';

if (!cliente_autenticado()) {
    header('Location: login_cliente.php?next=pago_mercadopago.php');
    exit;
}

$idPedido = isset($_GET['id']) && is_string($_GET['id'])
    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if ($idPedido === false) {
    http_response_code(404);
    exit('No se encontró el pedido.');
}

$idCliente = (int) $_SESSION['cliente_id'];
$consultaPedido = $conexion->prepare(
    'SELECT p.id, p.id_usuario, p.estado, p.total
     FROM pedidos p
     WHERE p.id = ? AND p.id_usuario = ?
     LIMIT 1'
);
if (!$consultaPedido) {
    throw new RuntimeException('No se pudo preparar la consulta del pedido.');
}
$consultaPedido->bind_param('ii', $idPedido, $idCliente);
$consultaPedido->execute();
$pedido = $consultaPedido->get_result()->fetch_assoc();
$consultaPedido->close();
if (!$pedido) {
    http_response_code(404);
    exit('No se encontró el pedido.');
}

if ($pedido['estado'] === 'pagado') {
    header('Location: pedido_confirmado.php?id=' . $idPedido . '&pago=ya', true, 303);
    exit;
}

$configuracion = mp_configuracion();
$mensaje = '';
if (!$configuracion['enabled']) {
    $mensaje = 'El pago en línea con Mercado Pago todavía no está habilitado. Puedes continuar con las formas de pago disponibles.';
} elseif (!in_array($pedido['estado'], ['pendiente', 'pago_rechazado'], true)) {
    $mensaje = 'Este pedido ya no admite pago en línea. Revisa el estado de tu pedido.';
} else {
    try {
        $checkout = mp_crear_preferencia_mercadopago($conexion, $idPedido, $idCliente);
        header('Location: ' . $checkout['url'], true, 303);
        exit;
    } catch (DomainException $error) {
        $mensaje = $error->getMessage();
    } catch (RuntimeException $error) {
        error_log('No se pudo iniciar Checkout Pro: ' . $error->getMessage());
        $mensaje = 'No se pudo iniciar el pago con Mercado Pago. Inténtalo nuevamente o usa otra forma de pago.';
    } catch (Throwable $error) {
        error_log('Error inesperado al iniciar Checkout Pro: ' . $error->getMessage());
        $mensaje = 'No se pudo iniciar el pago con Mercado Pago. Inténtalo nuevamente o usa otra forma de pago.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pagar con Mercado Pago | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body class="pagina-carrito">
    <div class="barra-superior">
        <span>✦ &nbsp; ¡Bienvenida a Chikita Mosha! &nbsp;♡&nbsp; Compra fácil, bonita y segura &nbsp;♡</span>
    </div>
    <header class="encabezado encabezado-carrito">
        <a class="marca" href="index.php" aria-label="Volver a Chikita Mosha">
            <span class="marca-icono" aria-hidden="true">♡</span>
            <span class="marca-nombre">Chikita<br><strong>Mosha</strong></span>
        </a>
        <a class="boton boton-principal" href="pedido_confirmado.php?id=<?= (int) $idPedido ?>">Volver a mi pedido</a>
    </header>

    <main class="carrito-contenedor">
        <p class="sobretitulo">Chikita Mosha</p>
        <h1 class="carrito-titulo">Pagar pedido #<?= (int) $idPedido ?></h1>
        <section class="carrito-vacio">
            <p class="mensaje-auth-cliente error-auth-cliente" role="alert"><?= escapar_cliente($mensaje) ?></p>
            <a class="boton boton-principal" href="pedido_confirmado.php?id=<?= (int) $idPedido ?>">Ver mi pedido</a>
            <a class="boton boton-principal" href="formas_pago.php">Ver formas de pago</a>
        </section>
    </main>

    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
