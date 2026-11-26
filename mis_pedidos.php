<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/pedidos_cliente.php';
require_once __DIR__ . '/includes/tienda.php';

if (!cliente_autenticado()) {
    header('Location: login_cliente.php?next=mis_pedidos.php');
    exit;
}

$paginaActual = 'pedidos';
$categoriasTienda = cargar_categorias_tienda($conexion);
$idCliente = (int) $_SESSION['cliente_id'];
$pedidos = [];
$mensaje = '';

try {
    $consultaPedidos = $conexion->prepare(
        'SELECT p.id, p.fecha, p.total, p.estado,
                (SELECT COUNT(*) FROM detalle_pedidos dp WHERE dp.id_pedido = p.id) AS articulos
         FROM pedidos p
         WHERE p.id_usuario = ?
         ORDER BY p.id DESC'
    );
    if (!$consultaPedidos) {
        throw new RuntimeException('No se pudo preparar la consulta de pedidos.');
    }
    $consultaPedidos->bind_param('i', $idCliente);
    $consultaPedidos->execute();
    $resultadoPedidos = $consultaPedidos->get_result();
    while ($pedido = $resultadoPedidos->fetch_assoc()) {
        $pedidos[] = $pedido;
    }
    $consultaPedidos->close();
} catch (Throwable $error) {
    error_log('Error al consultar los pedidos del cliente: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar tus pedidos. Inténtalo nuevamente.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis pedidos | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="catalogo-pagina">
        <p class="sobretitulo">Chikita Mosha</p>
        <h1>Mis pedidos</h1>
        <?php if ($mensaje !== ''): ?>
            <p class="mensaje-auth-cliente error-auth-cliente" role="alert"><?= escapar_cliente($mensaje) ?></p>
        <?php endif; ?>
        <?php if (!$pedidos && $mensaje === ''): ?>
            <section class="catalogo-vacio">
                <p>Aún no tienes pedidos registrados.</p>
                <a class="boton boton-principal" href="catalogo.php">Explorar productos</a>
            </section>
        <?php elseif ($pedidos): ?>
            <section class="carrito-lista" aria-label="Pedidos del cliente">
                <?php foreach ($pedidos as $pedido): ?>
                    <?php
                    $totalCentavos = importe_pedido_en_centavos($pedido['total']);
                    ?>
                    <article class="carrito-articulo">
                        <div class="carrito-detalle">
                            <h2>Pedido #<?= (int) $pedido['id'] ?></h2>
                            <p>Fecha: <?= escapar_cliente($pedido['fecha']) ?></p>
                            <p>Estado: <?= escapar_cliente($pedido['estado']) ?></p>
                            <p>Productos: <?= (int) $pedido['articulos'] ?></p>
                            <p>Total: <strong><?= formato_importe_pedido($totalCentavos) ?></strong></p>
                            <a class="boton boton-principal"
                                href="pedido_confirmado.php?id=<?= (int) $pedido['id'] ?>">Ver detalle</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
