<?php
require_once __DIR__ . '/cliente_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!token_csrf_cliente_valido(campo_post_cliente('csrf_token'))) {
    http_response_code(403);
    exit('La solicitud para cerrar sesión no es válida. Vuelve a la tienda e inténtalo nuevamente.');
}

destruir_sesion_cliente();

header('Location: login_cliente.php?cerrado=1');
exit;
