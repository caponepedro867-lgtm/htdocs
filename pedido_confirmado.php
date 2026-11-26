<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/pedidos_cliente.php';
require_once __DIR__ . '/configuracion_whatsapp.php';

$mpDisponible = is_file(__DIR__ . '/vendor/autoload.php');
if ($mpDisponible) {
    require_once __DIR__ . '/includes/mercadopago.php';
}

if (!cliente_autenticado()) {
    header('Location: login_cliente.php');
    exit;
}

$idPedido = isset($_GET['id']) && is_string($_GET['id'])
    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if ($idPedido === false) {
    http_response_code(404);
    exit('No se encontró el pedido.');
}

$consultaPedido = $conexion->prepare(
    'SELECT p.id, p.id_usuario, p.fecha, p.total, p.estado, u.nombre AS nombre_cliente
     FROM pedidos p
     INNER JOIN usuarios u ON u.id = p.id_usuario
     WHERE p.id = ? AND p.id_usuario = ?
     LIMIT 1'
);
if (!$consultaPedido) {
    throw new RuntimeException('No se pudo preparar la consulta del pedido.');
}
$clienteId = (int) $_SESSION['cliente_id'];
$consultaPedido->bind_param('ii', $idPedido, $clienteId);
$consultaPedido->execute();
$pedido = $consultaPedido->get_result()->fetch_assoc();
$consultaPedido->close();
if (!$pedido) {
    http_response_code(404);
    exit('No se encontró el pedido.');
}

$consultaDetalle = $conexion->prepare(
    'SELECT dp.cantidad, dp.precio, dp.subtotal, p.nombre
     FROM detalle_pedidos dp
     INNER JOIN productos p ON p.id = dp.id_producto
     WHERE dp.id_pedido = ?
     ORDER BY dp.id'
);
if (!$consultaDetalle) {
    throw new RuntimeException('No se pudo preparar la consulta del detalle.');
}
$consultaDetalle->bind_param('i', $idPedido);
$consultaDetalle->execute();
$resultadoDetalle = $consultaDetalle->get_result();
$productosPedido = [];
while ($producto = $resultadoDetalle->fetch_assoc()) {
    $productosPedido[] = $producto;
}
$consultaDetalle->close();

$mensajeWhatsApp = 'Hola, quiero dar seguimiento a mi pedido #' . $pedido['id'] . '.'
    . "\nCliente: " . $pedido['nombre_cliente']
    . "\nProductos:";
foreach ($productosPedido as $producto) {
    $mensajeWhatsApp .= "\n- " . $producto['nombre'] . ' x ' . $producto['cantidad'];
}
$totalCentavos = importe_pedido_en_centavos($pedido['total']);
$mensajeWhatsApp .= "\nTotal: " . formato_importe_pedido($totalCentavos);
$enlaceWhatsApp = enlace_whatsapp_publico($mensajeWhatsApp);
$numeroWhatsAppValido = $enlaceWhatsApp !== '';

$configuracionMp = $mpDisponible ? mp_configuracion() : ['enabled' => false];
$pagoMp = $mpDisponible ? mp_datos_pago_pedido($conexion, $idPedido) : [];
$puedePagarEnLinea = $configuracionMp['enabled']
    && in_array($pedido['estado'], ['pendiente', 'pago_rechazado'], true);
$retornoCheckout = isset($_GET['pago']) && $_GET['pago'] === 'retorno';
$mensajePago = '';
$tipoMensajePago = '';
if ($pedido['estado'] === 'pagado') {
    $mensajePago = 'Pago confirmado por Mercado Pago. ¡Gracias por tu compra!';
    $tipoMensajePago = 'exito-auth-cliente';
} elseif ($pedido['estado'] === 'pago_rechazado') {
    $mensajePago = 'El pago con Mercado Pago fue rechazado. Puedes intentar nuevamente o usar otra forma de pago.';
    $tipoMensajePago = 'error-auth-cliente';
} elseif ($retornoCheckout) {
    $mensajePago = 'Regresaste de Mercado Pago. Estamos verificando tu pago; el estado del pedido se actualizará cuando la operación sea confirmada.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedido confirmado | Chikita Mosha</title>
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
        <a class="boton boton-principal" href="index.php#productos">Seguir comprando</a>
    </header>

    <main class="carrito-contenedor">
        <p class="sobretitulo">Chikita Mosha</p>
        <h1 class="carrito-titulo">¡Pedido registrado!</h1>
        <section class="carrito-vacio">
            <p>Número de pedido: <strong>#<?= (int) $pedido['id'] ?></strong></p>
            <p>Estado: <?= escapar_cliente($pedido['estado']) ?></p>
            <?php if ($mensajePago !== ''): ?>
                <p class="mensaje-auth-cliente <?= $tipoMensajePago ?>"
                    role="<?= $tipoMensajePago === 'error-auth-cliente' ? 'alert' : 'status' ?>">
                    <?= escapar_cliente($mensajePago) ?>
                </p>
            <?php endif; ?>
            <?php if ($pagoMp): ?>
                <p>Pago de Mercado Pago: <?= escapar_cliente($pagoMp['estado']) ?>
                    (ID <?= (int) $pagoMp['payment_id'] ?>)</p>
            <?php endif; ?>
            <section class="carrito-lista" aria-label="Productos del pedido">
                <?php foreach ($productosPedido as $producto): ?>
                    <article class="carrito-articulo">
                        <div class="carrito-detalle">
                            <h2><?= escapar_cliente($producto['nombre']) ?></h2>
                            <p>Cantidad: <?= (int) $producto['cantidad'] ?></p>
                            <p>Precio unitario: <?= escapar_cliente($producto['precio']) ?></p>
                            <p>Subtotal: <strong><?= escapar_cliente($producto['subtotal']) ?></strong></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
            <p>Total del pedido <strong><?= formato_importe_pedido($totalCentavos) ?></strong></p>
            <?php if ($puedePagarEnLinea): ?>
                <a class="boton boton-principal"
                    href="pago_mercadopago.php?id=<?= (int) $pedido['id'] ?>">Pagar con Mercado Pago</a>
            <?php endif; ?>
            <?php if ($numeroWhatsAppValido): ?>
                <a class="boton boton-principal" href="<?= escapar_cliente($enlaceWhatsApp) ?>"
                    target="_blank" rel="noopener noreferrer">Continuar por WhatsApp</a>
                <p>Se abrirá WhatsApp con el mensaje preparado. Tú debes enviarlo desde la aplicación.</p>
            <?php else: ?>
                <p>El número de WhatsApp del negocio está pendiente de configurar en configuracion_whatsapp.php.</p>
            <?php endif; ?>
        </section>
    </main>

    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
