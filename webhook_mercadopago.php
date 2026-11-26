<?php
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/mercadopago.php';

function responder_webhook(int $codigo, string $texto): void
{
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    echo $texto;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_webhook(405, 'Solo se aceptan notificaciones POST.');
}

$configuracion = mp_configuracion();
if (!$configuracion['webhook_listo']) {
    error_log('Se recibió un webhook de Mercado Pago sin credenciales o firma configurada.');
    responder_webhook(503, 'Webhook no configurado.');
}

$firma = isset($_SERVER['HTTP_X_SIGNATURE']) && is_string($_SERVER['HTTP_X_SIGNATURE'])
    ? $_SERVER['HTTP_X_SIGNATURE']
    : '';
$requestId = isset($_SERVER['HTTP_X_REQUEST_ID']) && is_string($_SERVER['HTTP_X_REQUEST_ID'])
    ? $_SERVER['HTTP_X_REQUEST_ID']
    : '';
// PHP convierte los puntos en guiones bajos dentro de los nombres de parámetros GET:
// Mercado Pago envía "data.id", que llega como $_GET['data_id'].
$dataId = isset($_GET['data_id']) && is_string($_GET['data_id'])
    ? $_GET['data_id']
    : '';
if ($dataId === '' && isset($_GET['data']) && is_array($_GET['data']) && isset($_GET['data']['id'])
    && is_string($_GET['data']['id'])
) {
    $dataId = $_GET['data']['id'];
}

// Sin estos tres valores no se puede reconstruir el manifiesto firmado.
// Se responde de forma genérica para no revelar qué dato faltó.
if (trim($firma) === '' || trim($requestId) === '' || trim($dataId) === '') {
    responder_webhook(400, 'Notificación incompleta.');
}

if (!mp_validar_firma_webhook($firma, $requestId, $dataId)) {
    responder_webhook(401, 'Firma no válida.');
}

$cuerpo = json_decode((string) file_get_contents('php://input'), true);
$cuerpo = is_array($cuerpo) ? $cuerpo : [];
$tipo = isset($cuerpo['type']) && is_string($cuerpo['type']) ? $cuerpo['type'] : '';
if ($tipo === '' && isset($_GET['type']) && is_string($_GET['type'])) {
    $tipo = $_GET['type'];
}
if ($tipo === '' && isset($cuerpo['action']) && is_string($cuerpo['action'])
    && str_starts_with($cuerpo['action'], 'payment')
) {
    $tipo = 'payment';
}

$idRecurso = isset($cuerpo['data']) && is_array($cuerpo['data']) && isset($cuerpo['data']['id'])
    && (is_string($cuerpo['data']['id']) || is_int($cuerpo['data']['id']))
    ? (string) $cuerpo['data']['id']
    : $dataId;
if ($idRecurso !== '' && $idRecurso !== $dataId) {
    responder_webhook(400, 'El identificador notificado no coincide con la firma.');
}
if ($tipo !== 'payment') {
    responder_webhook(200, 'Notificación ignorada.');
}

$idPago = filter_var($idRecurso, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($idPago === false) {
    responder_webhook(400, 'Identificador de pago no válido.');
}
$idPago = (int) $idPago;

if (!mp_tabla_disponible($conexion, 'mercadopago_notificaciones')) {
    error_log('Falta la tabla mercadopago_notificaciones para procesar webhooks.');
    responder_webhook(503, 'Registro de notificaciones no disponible.');
}

$idNotificacion = hash('sha256', $requestId . '|payment|' . $idPago);
$conexion->begin_transaction();
try {
    $consulta = $conexion->prepare(
        'SELECT estado, actualizado_en, intentos
         FROM mercadopago_notificaciones
         WHERE notification_id = ?
         LIMIT 1
         FOR UPDATE'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo consultar la notificación.');
    }
    $consulta->bind_param('s', $idNotificacion);
    $consulta->execute();
    $notificacion = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    if (is_array($notificacion)) {
        if ($notificacion['estado'] === 'procesada') {
            $conexion->commit();
            responder_webhook(200, 'ok');
        }
        $antiguedad = time() - strtotime((string) $notificacion['actualizado_en']);
        if ($notificacion['estado'] === 'procesando' && $antiguedad < 60) {
            $conexion->commit();
            responder_webhook(202, 'Notificación en proceso.');
        }
        $actualizar = $conexion->prepare(
            "UPDATE mercadopago_notificaciones
             SET estado = 'procesando', intentos = intentos + 1, payment_id = ?
             WHERE notification_id = ?"
        );
        if (!$actualizar) {
            throw new RuntimeException('No se pudo actualizar la notificación.');
        }
        $actualizar->bind_param('is', $idPago, $idNotificacion);
        $actualizar->execute();
        $actualizar->close();
    } else {
        $insertar = $conexion->prepare(
            "INSERT INTO mercadopago_notificaciones
                (notification_id, topic, payment_id, estado, intentos)
             VALUES (?, 'payment', ?, 'procesando', 1)"
        );
        if (!$insertar) {
            throw new RuntimeException('No se pudo registrar la notificación.');
        }
        $insertar->bind_param('si', $idNotificacion, $idPago);
        $insertar->execute();
        $insertar->close();
    }
    $conexion->commit();
} catch (Throwable $error) {
    $conexion->rollback();
    error_log('Error al registrar la notificación de Mercado Pago: ' . $error->getMessage());
    responder_webhook(500, 'No se pudo registrar la notificación.');
}

try {
    $resultado = mp_procesar_pago_notificado($conexion, $idPago);
    $finalizar = $conexion->prepare(
        "UPDATE mercadopago_notificaciones SET estado = 'procesada' WHERE notification_id = ?"
    );
    if ($finalizar) {
        $finalizar->bind_param('s', $idNotificacion);
        $finalizar->execute();
        $finalizar->close();
    }
    error_log(
        'Webhook de Mercado Pago procesado: pago ' . $idPago
        . ', resultado ' . (string) ($resultado['resultado'] ?? 'desconocido')
    );
    responder_webhook(200, 'ok');
} catch (Throwable $error) {
    $marcarError = $conexion->prepare(
        "UPDATE mercadopago_notificaciones SET estado = 'error' WHERE notification_id = ?"
    );
    if ($marcarError) {
        $marcarError->bind_param('s', $idNotificacion);
        $marcarError->execute();
        $marcarError->close();
    }
    error_log('Error al verificar el pago notificado ' . $idPago . ': ' . $error->getMessage());
    responder_webhook(500, 'No se pudo verificar el pago.');
}
