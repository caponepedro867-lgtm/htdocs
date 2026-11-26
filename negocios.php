<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';
require_once __DIR__ . '/includes/contenido_tienda.php';

$paginaActual = 'negocios';
$categoriasTienda = cargar_categorias_tienda($conexion);
$negocios = cargar_negocios_publicos($conexion);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Ubicación de Chikita Mosha.">
    <title>Nuestro negocio | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="js/navegacion.js" defer></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer></script>
    <script src="js/mapa_negocio.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="pagina-informativa">
        <section class="tarjeta-informativa introduccion-informativa">
            <h1>Nuestro negocio</h1>
        </section>
        <?php foreach ($negocios as $negocio): ?>
            <?php require __DIR__ . '/includes/ficha_negocio.php'; ?>
        <?php endforeach; ?>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
