<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';
require_once __DIR__ . '/includes/contenido_tienda.php';

$paginaActual = 'nosotros';
$categoriasTienda = cargar_categorias_tienda($conexion);
$negocios = cargar_negocios_publicos($conexion);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Información de Chikita Mosha.">
    <title>Nosotros | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="pagina-informativa">
        <section class="tarjeta-informativa introduccion-informativa">
            <h1>Chikita Mosha</h1>
            <p>Venta de productos de novedad, maquillaje, perfumes y más.</p>
        </section>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
