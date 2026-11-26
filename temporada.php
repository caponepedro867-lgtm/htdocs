<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';
require_once __DIR__ . '/includes/contenido_tienda.php';

$idTemporada = isset($_GET['id']) && is_string($_GET['id'])
    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$temporada = $idTemporada === false
    ? null
    : cargar_temporada_publica($conexion, (int) $idTemporada);

if (!$temporada) {
    http_response_code(404);
    $productos = [];
    $tituloPagina = 'Temporada no disponible';
} else {
    $productos = cargar_productos_temporada_publicos($conexion, (int) $temporada['id']);
    $tituloPagina = $temporada['titulo'];
}

$categoriasTienda = cargar_categorias_tienda($conexion);
$paginaActual = 'temporada';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= escapar_cliente($temporada ? $temporada['descripcion'] : 'Esta temporada no está disponible.') ?>">
    <title><?= escapar_cliente($tituloPagina) ?> | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="catalogo-pagina temporada-pagina">
        <a class="enlace-secundario enlace-regresar-temporada" href="index.php">← Regresar a la tienda</a>
        <?php if ($temporada): ?>
            <p class="sobretitulo">Temporada</p>
            <h1><?= escapar_cliente($temporada['titulo']) ?></h1>
            <?php if (trim((string) $temporada['descripcion']) !== ''): ?>
                <p class="descripcion-temporada"><?= nl2br(escapar_cliente($temporada['descripcion'])) ?></p>
            <?php endif; ?>
            <p class="catalogo-cantidad"><?= count($productos) ?> productos</p>
            <?php if ($productos): ?>
                <?php require __DIR__ . '/includes/tarjetas_productos.php'; ?>
            <?php else: ?>
                <section class="catalogo-vacio">
                    <p>Aún no hay productos seleccionados. Próximamente te compartiremos productos de esta temporada.</p>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <p class="sobretitulo">Chikita Mosha</p>
            <h1>Temporada no disponible</h1>
            <p>Este banner no está activo o se encuentra fuera de su periodo de vigencia.</p>
        <?php endif; ?>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
