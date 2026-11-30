<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/integraciones/mercadopago.php';          // incluye las funciones para consultar Mercado Pago
require __DIR__ . '/../src/dominio/comprobante_pago.php';           // incluye el envío del comprobante por mail

// Mercado Pago avisa acá cuando cambia un pago. El aviso solo dice qué pago cambió:
// el estado real se consulta a la API, así que nadie puede marcar un pago como aprobado a mano.

$tipo = $_GET['type'] ?? $_GET['topic'] ?? null;                    // toma el tipo de aviso de la URL (type o topic)
$idPago = $_GET['data_id'] ?? $_GET['id'] ?? null;                  // toma el id del pago de la URL

$cuerpo = json_decode(file_get_contents('php://input') ?: '', true);  // lee el cuerpo JSON del aviso y lo convierte en arreglo
if (is_array($cuerpo)) {                                            // si el cuerpo se pudo leer como arreglo
    $tipo = $tipo ?? ($cuerpo['type'] ?? $cuerpo['topic'] ?? null);   // si no vino el tipo por URL, lo toma del cuerpo
    $idPago = $idPago ?? ($cuerpo['data']['id'] ?? null);           // si no vino el id por URL, lo toma del cuerpo
}                                                                   // fin del if

// Avisos que no son de pagos se ignoran
if ($tipo !== 'payment' || !$idPago) {                              // si no es un aviso de pago o falta el id
    http_response_code(200);                                        // responde 200 para que Mercado Pago no reintente
    exit;                                                           // corta la ejecución
}                                                                   // fin del if

try {                                                               // intenta procesar el aviso y captura errores
    $pago = mp_obtener_pago((string) $idPago);                      // consulta el pago real en la API de Mercado Pago
    $idLocal = (int) ($pago['external_reference'] ?? 0);            // toma el id del pago en nuestra base

    $nuevoEstado = match ($pago['status'] ?? '') {                  // traduce el estado de Mercado Pago al nuestro
        'approved' => 'aprobado',                                   // aprobado en Mercado Pago: aprobado
        'rejected', 'cancelled' => 'rechazado',                     // rechazado o cancelado: rechazado
        default => 'pendiente',                                     // cualquier otro estado: pendiente
    };                                                              // cierra la traducción

    if ($idLocal > 0) {                                             // si el pago existe en nuestra base
        $pdo = conectar();                                          // abre la conexión a la base
        $stmt = $pdo->prepare('SELECT monto FROM pagos WHERE id_pago = ?');  // prepara la consulta del monto guardado
        $stmt->execute([$idLocal]);                                 // ejecuta con el id local
        $monto = $stmt->fetchColumn();                              // toma el monto guardado (o false)

        // Si el monto cobrado no coincide con el del presupuesto, no se marca como aprobado
        $montoCoincide = $monto !== false && abs((float) ($pago['transaction_amount'] ?? 0) - (float) $monto) < 0.01;  // compara los montos con una tolerancia de un centavo
        if ($nuevoEstado === 'aprobado' && !$montoCoincide) {       // si dice aprobado pero el monto no coincide
            error_log("webhook_pagos: monto no coincide para pago $idLocal");  // registra la diferencia en el log
            $nuevoEstado = 'pendiente';                             // lo deja pendiente hasta revisarlo
        }                                                           // fin del if

        // Un pago aprobado no vuelve a cambiar. Si Mercado Pago reenvía el aviso, no se cuenta de nuevo
        $stmt = $pdo->prepare(
            "UPDATE pagos SET estado = ?, mp_payment_id = ? WHERE id_pago = ? AND estado <> 'aprobado'"
        );                                                          // prepara la actualización que no toca pagos ya aprobados
        $stmt->execute([$nuevoEstado, (string) $idPago, $idLocal]); // guarda el nuevo estado y el id de Mercado Pago

        // El mail solo sale en el paso a aprobado (rowCount = 1 significa que la fila cambió)
        if ($nuevoEstado === 'aprobado' && $stmt->rowCount() === 1) {  // si recién pasó a aprobado
            enviar_comprobante_pago($pdo, $idLocal, (string) $idPago);  // envía el comprobante al cliente
        }                                                           // fin del if
    }                                                               // fin del if de id local

    http_response_code(200);                                        // responde 200: el aviso se procesó bien
} catch (Throwable $e) {                                            // si algo falló en el proceso
    error_log('webhook_pagos: ' . $e->getMessage());                // registra el error en el log
    // 500 hace que Mercado Pago vuelva a intentar el aviso más tarde
    http_response_code(500);                                        // responde 500 para que Mercado Pago reintente
}                                                                   // fin del try/catch
