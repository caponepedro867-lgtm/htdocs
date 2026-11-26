<?php
// Rellenar el número definitivo directamente en el servidor.
// Si se deja vacío, el enlace público de WhatsApp permanece oculto.
const WHATSAPP_NEGOCIO = '';

function enlace_whatsapp_publico($mensaje = '')
{
    if (preg_match('/^[0-9]{8,15}$/D', WHATSAPP_NEGOCIO) !== 1) {
        return '';
    }

    $enlace = 'https://wa.me/' . WHATSAPP_NEGOCIO;
    if (is_string($mensaje) && $mensaje !== '') {
        $enlace .= '?text=' . rawurlencode($mensaje);
    }

    return $enlace;
}
