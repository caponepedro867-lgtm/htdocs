<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';

$paginaActual = 'catalogo';
$categoriasTienda = cargar_categorias_tienda($conexion);
$producto = null;

$idSolicitado = isset($_GET['id']) && is_string($_GET['id'])
    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($idSolicitado !== false) {
    $consultaProducto = $conexion->prepare(
        'SELECT p.id, p.nombre, p.descripcion, p.precio, p.imagen, p.existencia,
                c.nombre AS categoria
         FROM productos p
         INNER JOIN categorias c ON p.id_categoria = c.id
         WHERE p.id = ?
         LIMIT 1'
    );
    if (!$consultaProducto) {
        throw new RuntimeException('No se pudo preparar la consulta del producto.');
    }
    $consultaProducto->bind_param('i', $idSolicitado);
    $consultaProducto->execute();
    $producto = $consultaProducto->get_result()->fetch_assoc();
    $consultaProducto->close();
}

if (!$producto) {
    http_response_code(404);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Detalles del producto en Chikita Mosha.">
    <title>Detalle del producto | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="catalogo-pagina detalle-producto-pagina">
        <a class="enlace-regresar-temporada" href="catalogo.php">← Volver al catálogo</a>
        <?php if (!$producto): ?>
            <h1>Producto no disponible</h1>
            <section class="catalogo-vacio">
                <p>Este producto no existe o ya no está disponible en la tienda.</p>
                <a class="boton boton-principal" href="catalogo.php">Ver todos los productos</a>
            </section>
        <?php else: ?>
            <?php
            $existencia = (int) $producto['existencia'];
            $descripcion = trim((string) $producto['descripcion']);
            ?>
            <p class="sobretitulo"><?= escapar_cliente($producto['categoria']) ?></p>
            <h1><?= escapar_cliente($producto['nombre']) ?></h1>
            <section class="detalle-producto">
                <div class="detalle-producto-imagen">
                    <?php if (!empty($producto['imagen'])): ?>
                        <img src="<?= escapar_cliente($producto['imagen']) ?>"
                            alt="<?= escapar_cliente($producto['nombre']) ?>">
                    <?php else: ?>
                        <div class="detalle-producto-sin-imagen">
                            <span aria-hidden="true">♡</span>
                            <p>Imagen no disponible</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="detalle-producto-info">
                    <p class="detalle-producto-precio">$<?= number_format((float) $producto['precio'], 2, '.', ',') ?></p>
                    <p class="producto-existencia">
                        <?= $existencia > 0
                            ? 'Disponible: ' . $existencia . ' unidades'
                            : 'Sin existencias' ?>
                    </p>
                    <h2>Descripción</h2>
                    <?php if ($descripcion !== ''): ?>
                        <p class="detalle-producto-descripcion"><?= nl2br(escapar_cliente($descripcion)) ?></p>
                    <?php else: ?>
                        <p class="detalle-producto-descripcion">Este producto aún no tiene una descripción registrada.</p>
                    <?php endif; ?>
                    <form class="producto-agregar detalle-producto-agregar" method="post" action="carrito.php">
                        <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                        <input type="hidden" name="accion" value="agregar">
                        <input type="hidden" name="id_producto" value="<?= (int) $producto['id'] ?>">
                        <label class="solo-lectores" for="cantidad-detalle">
                            Cantidad de <?= escapar_cliente($producto['nombre']) ?>
                        </label>
                        <input id="cantidad-detalle" name="cantidad" type="number" min="1"
                            max="<?= $existencia ?>" value="1" required
                            <?= $existencia === 0 ? 'disabled' : '' ?>>
                        <button class="boton-agregar-carrito" type="submit"
                            <?= $existencia === 0 ? 'disabled' : '' ?>>
                            <?= $existencia > 0 ? 'Agregar al carrito' : 'No disponible' ?>
                        </button>
                    </form>
                    <p class="detalle-producto-nota">La disponibilidad se basa en las existencias registradas.</p>
                </div>
            </section>
        <?php endif; ?>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
