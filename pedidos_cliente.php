<?php
function importe_pedido_en_centavos($precio)
{
    $precio = (string) $precio;
    if (!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', $precio)) {
        throw new RuntimeException('El precio de un producto no tiene un formato válido.');
    }

    $partes = explode('.', $precio, 2);
    $centavos = isset($partes[1]) ? str_pad($partes[1], 2, '0') : '00';

    return ((int) $partes[0] * 100) + (int) $centavos;
}

function formato_importe_pedido($centavos)
{
    return '$' . number_format(intdiv($centavos, 100), 0, '.', ',') . '.'
        . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
}

function tabla_checkout_pedidos_disponible($conexion)
{
    static $disponible = null;
    if ($disponible !== null) {
        return $disponible;
    }

    $resultado = $conexion->query("SHOW TABLES LIKE 'checkout_pedidos'");
    $disponible = $resultado instanceof mysqli_result && $resultado->num_rows > 0;
    if ($resultado instanceof mysqli_result) {
        $resultado->close();
    }
    if (!$disponible) {
        error_log('La tabla checkout_pedidos no existe; se omitirá el enlace de pago en línea.');
    }

    return $disponible;
}

function registrar_pedido_cliente($conexion, $clienteId, $carrito, $checkoutToken = '')
{
    if (!is_int($clienteId) || $clienteId < 1 || !is_array($carrito) || !$carrito) {
        throw new DomainException('El carrito está vacío o la sesión de cliente no es válida.');
    }
    if (!is_string($checkoutToken)) {
        throw new DomainException('El token de confirmación del pedido no es válido.');
    }
    if ($checkoutToken !== '' && preg_match('/^[a-f0-9]{64}$/D', $checkoutToken) !== 1) {
        throw new DomainException('El token de confirmación del pedido no es válido.');
    }

    $cantidades = [];
    foreach ($carrito as $idProducto => $cantidad) {
        if ((!is_int($idProducto) && !is_string($idProducto))
            || (!is_int($cantidad) && !is_string($cantidad))
            || !preg_match('/^[0-9]+$/D', (string) $idProducto)
            || !preg_match('/^[0-9]+$/D', (string) $cantidad)
        ) {
            throw new DomainException('El carrito contiene un producto o una cantidad no válidos.');
        }

        $idProducto = filter_var($idProducto, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $cantidad = filter_var($cantidad, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($idProducto === false || $cantidad === false) {
            throw new DomainException('El carrito contiene un producto o una cantidad no válidos.');
        }

        $cantidades[(int) $idProducto] = (int) $cantidad;
    }
    ksort($cantidades, SORT_NUMERIC);

    $conexion->begin_transaction();
    try {
        $consultaCliente = $conexion->prepare(
            'SELECT nombre FROM usuarios WHERE id = ? AND rol = ? LIMIT 1 FOR UPDATE'
        );
        if (!$consultaCliente) {
            throw new RuntimeException('No se pudo preparar la validación del cliente.');
        }
        $rolCliente = 'cliente';
        $consultaCliente->bind_param('is', $clienteId, $rolCliente);
        $consultaCliente->execute();
        $cliente = $consultaCliente->get_result()->fetch_assoc();
        $consultaCliente->close();
        if (!$cliente) {
            throw new DomainException('La cuenta de cliente ya no está disponible. Inicia sesión nuevamente.');
        }

        $consultaProducto = $conexion->prepare(
            'SELECT id, nombre, precio, existencia
             FROM productos
             WHERE id = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$consultaProducto) {
            throw new RuntimeException('No se pudo preparar la validación de los productos.');
        }

        $productos = [];
        $totalCentavos = 0;
        foreach ($cantidades as $idProducto => $cantidad) {
            $consultaProducto->bind_param('i', $idProducto);
            $consultaProducto->execute();
            $producto = $consultaProducto->get_result()->fetch_assoc();
            if (!$producto) {
                throw new DomainException('Uno de los productos ya no está disponible. Revisa tu carrito.');
            }

            $precioCentavos = importe_pedido_en_centavos($producto['precio']);
            if ($cantidad > 0 && $precioCentavos > intdiv(PHP_INT_MAX, $cantidad)) {
                throw new DomainException('El importe del pedido excede el límite permitido.');
            }
            $subtotalCentavos = $precioCentavos * $cantidad;
            if ($subtotalCentavos > 9999999999 - $totalCentavos) {
                throw new DomainException('El importe del pedido excede el límite permitido.');
            }
            $totalCentavos += $subtotalCentavos;

            $productos[] = [
                'id' => (int) $producto['id'],
                'nombre' => $producto['nombre'],
                'cantidad' => $cantidad,
                'precio_centavos' => $precioCentavos,
                'subtotal_centavos' => $subtotalCentavos,
            ];
        }
        $consultaProducto->close();

        $total = intdiv($totalCentavos, 100) . '.'
            . str_pad((string) ($totalCentavos % 100), 2, '0', STR_PAD_LEFT);
        $insertarPedido = $conexion->prepare(
            "INSERT INTO pedidos (id_usuario, fecha, total, estado)
             VALUES (?, NOW(), ?, 'pendiente')"
        );
        if (!$insertarPedido) {
            throw new RuntimeException('No se pudo preparar el registro del pedido.');
        }
        $insertarPedido->bind_param('is', $clienteId, $total);
        $insertarPedido->execute();
        $idPedido = (int) $conexion->insert_id;
        $insertarPedido->close();

        $insertarDetalle = $conexion->prepare(
            'INSERT INTO detalle_pedidos (id_pedido, id_producto, cantidad, precio, subtotal)
             VALUES (?, ?, ?, ?, ?)'
        );
        $insertarMovimiento = $conexion->prepare(
            'INSERT INTO movimientos_inventario (id_producto, tipo, cantidad, fecha, motivo)
             VALUES (?, ?, ?, NOW(), ?)'
        );
        if (!$insertarDetalle || !$insertarMovimiento) {
            throw new RuntimeException('No se pudieron preparar las operaciones del pedido.');
        }

        $insertarCheckout = null;
        if ($checkoutToken !== '' && tabla_checkout_pedidos_disponible($conexion)) {
            $insertarCheckout = $conexion->prepare(
                'INSERT INTO checkout_pedidos (checkout_token, id_usuario, id_pedido)
                 VALUES (?, ?, ?)'
            );
            if (!$insertarCheckout) {
                throw new RuntimeException('No se pudo preparar el registro del checkout.');
            }
        }

        foreach ($productos as $producto) {
            $idProducto = $producto['id'];
            $cantidad = $producto['cantidad'];
            $precio = intdiv($producto['precio_centavos'], 100) . '.'
                . str_pad((string) ($producto['precio_centavos'] % 100), 2, '0', STR_PAD_LEFT);
            $subtotal = intdiv($producto['subtotal_centavos'], 100) . '.'
                . str_pad((string) ($producto['subtotal_centavos'] % 100), 2, '0', STR_PAD_LEFT);

            $insertarDetalle->bind_param(
                'iiiss',
                $idPedido,
                $idProducto,
                $cantidad,
                $precio,
                $subtotal
            );
            $insertarDetalle->execute();

            $consultaReserva = $conexion->prepare(
                "SELECT id, cantidad
                 FROM reservas_carrito
                 WHERE id_usuario = ? AND id_producto = ? AND estado = 'activa'
                 LIMIT 1 FOR UPDATE"
            );
            if (!$consultaReserva) {
                throw new RuntimeException('No se pudo validar la reserva confirmada.');
            }
            $consultaReserva->bind_param('ii', $clienteId, $idProducto);
            $consultaReserva->execute();
            $reserva = $consultaReserva->get_result()->fetch_assoc();
            $consultaReserva->close();
            if (!$reserva || (int) $reserva['cantidad'] !== $cantidad) {
                throw new DomainException(
                    'La reserva venció o cambió antes de confirmar el pedido. Revisa tu carrito.'
                );
            }

            $estadoConsumida = 'consumida';
            $consumirReserva = $conexion->prepare(
                'UPDATE reservas_carrito
                 SET estado = ?, actualizada_en = NOW()
                 WHERE id = ? AND estado = ?'
            );
            if (!$consumirReserva) {
                throw new RuntimeException('No se pudo finalizar la reserva confirmada.');
            }
            $estadoActiva = 'activa';
            $idReserva = (int) $reserva['id'];
            $consumirReserva->bind_param('sis', $estadoConsumida, $idReserva, $estadoActiva);
            $consumirReserva->execute();
            if ($consumirReserva->affected_rows !== 1) {
                $consumirReserva->close();
                throw new DomainException('La reserva ya fue procesada. Revisa tu pedido.');
            }
            $consumirReserva->close();

            $tipoMovimiento = 'salida';
            $motivoMovimiento = 'Venta por pedido #' . $idPedido;
            $insertarMovimiento->bind_param(
                'isis',
                $idProducto,
                $tipoMovimiento,
                $cantidad,
                $motivoMovimiento
            );
            $insertarMovimiento->execute();
        }

        $insertarDetalle->close();
        $insertarMovimiento->close();
        if ($insertarCheckout) {
            $insertarCheckout->bind_param('sii', $checkoutToken, $clienteId, $idPedido);
            $insertarCheckout->execute();
            if ($insertarCheckout->affected_rows !== 1) {
                $insertarCheckout->close();
                throw new DomainException('Esta confirmación ya fue utilizada. Revisa tus pedidos.');
            }
            $insertarCheckout->close();
        }
        $conexion->commit();

        return [
            'id' => $idPedido,
            'nombre_cliente' => $cliente['nombre'],
            'total_centavos' => $totalCentavos,
            'productos' => $productos,
        ];
    } catch (Throwable $error) {
        $conexion->rollback();
        throw $error;
    }
}
