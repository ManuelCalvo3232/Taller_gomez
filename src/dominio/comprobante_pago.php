<?php                                                                 // abre el bloque de código PHP

require_once __DIR__ . '/../integraciones/brevo.php';               // incluye el envío de mails con Brevo (una sola vez)

// Mail al cliente con el detalle de un pago aprobado.
// Mercado Pago avisa del cobro, pero el detalle del presupuesto lo manda el taller.
function enviar_comprobante_pago(PDO $pdo, int $idPago, string $numeroOperacion): bool  // envía el comprobante de un pago (devuelve si salió bien)
{                                                                   // inicio de enviar_comprobante_pago
    // Trae el monto del pago y los datos del presupuesto, el auto y el cliente
    $stmt = $pdo->prepare(
        'SELECT pg.monto, p.id_presupuesto, p.id_trabajo, v.modelo, v.patente, u.nombre, u.email
         FROM pagos pg
         JOIN presupuestos p ON p.id_presupuesto = pg.id_presupuesto
         JOIN trabajos t ON t.id_trabajo = p.id_trabajo
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         JOIN usuarios u ON u.id_usuario = v.id_cliente
         WHERE pg.id_pago = ?'
    );                                                              // cierra la preparación de la consulta
    $stmt->execute([$idPago]);                                      // ejecuta la consulta con el id del pago
    $d = $stmt->fetch();                                            // toma la fila con los datos (o false)
    if (!$d) {                                                      // si no se encontró el pago
        return false;                                               // no hay nada que enviar
    }                                                               // fin del if

    $e = fn (string $texto): string => htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');  // función corta para escapar texto HTML
    $monto = '$ ' . number_format((float) $d['monto'], 2, ',', '.');  // da formato de pesos al monto (1.234,56)
    $fecha = date('d/m/Y H:i');                                     // fecha y hora actual en formato argentino

    // Arma el HTML del comprobante: encabezado, tabla con vehículo, presupuesto, operación, fecha y total pagado
    $html = '
<div style="font-family:Inter,Arial,sans-serif; max-width:560px; margin:0 auto; background:#F2F2F2; padding:24px;">
  <div style="background:#171717; color:#FFFFFF; padding:16px 20px; border-left:4px solid #E63946; font-weight:800; letter-spacing:.08em;">
    TALLER GÓMEZ
  </div>
  <div style="background:#FFFFFF; padding:24px 20px; color:#171717;">
    <h2 style="margin:0 0 12px;">Comprobante de pago</h2>
    <p>Hola ' . $e($d['nombre']) . ', recibimos tu pago. Este es el detalle:</p>
    <table style="width:100%; border-collapse:collapse; font-size:14px; margin:16px 0;">
      <tr><td style="padding:8px; border-bottom:1px solid #EDEDED;">Vehículo</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">' . $e($d['modelo']) . ' (' . $e($d['patente']) . ')</td></tr>
      <tr><td style="padding:8px; border-bottom:1px solid #EDEDED;">Presupuesto</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">#' . (int) $d['id_presupuesto'] . '</td></tr>
      <tr><td style="padding:8px; border-bottom:1px solid #EDEDED;">Operación de Mercado Pago</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">' . $e($numeroOperacion) . '</td></tr>
      <tr><td style="padding:8px; border-bottom:1px solid #EDEDED;">Fecha</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">' . $fecha . '</td></tr>
    </table>
    <p style="text-align:right; font-size:18px; font-weight:800; margin:8px 0 20px;">Total pagado: ' . $monto . '</p>
    <p style="color:#8A8A8A; font-size:13px; margin:0;">Trabajo #' . (int) $d['id_trabajo'] . '. Guardá este mail como comprobante.</p>
  </div>
</div>';   // cierra el fragmento HTML armado arriba

    return enviar_mail_brevo($d['email'], 'Comprobante de pago - Taller Gómez', $html);  // envía el comprobante al cliente y devuelve si salió bien
}                                                                   // fin de enviar_comprobante_pago

// Aviso al cliente cuando aprueba un presupuesto: le dice que ya puede pagarlo, online o en el taller
function enviar_aviso_pago_pendiente(PDO $pdo, int $idPresupuesto): bool  // envía el aviso de pago pendiente (devuelve si salió bien)
{                                                                   // inicio de enviar_aviso_pago_pendiente
    try {                                                           // intenta todo el proceso y captura errores de base de datos
        // Trae el total del presupuesto y los datos del auto y del cliente
        $stmt = $pdo->prepare(
            'SELECT p.total, v.modelo, v.patente, u.nombre, u.email
             FROM presupuestos p
             JOIN trabajos t ON t.id_trabajo = p.id_trabajo
             JOIN turnos tu ON tu.id_turno = t.id_turno
             JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
             JOIN usuarios u ON u.id_usuario = v.id_cliente
             WHERE p.id_presupuesto = ?'
        );                                                          // cierra la preparación de la consulta
        $stmt->execute([$idPresupuesto]);                           // ejecuta la consulta con el id del presupuesto
        $d = $stmt->fetch();                                        // toma la fila con los datos (o false)
        if (!$d) {                                                  // si no se encontró el presupuesto
            return false;                                           // no hay a quién avisar
        }                                                           // fin del if

        $e = fn (string $texto): string => htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');  // función corta para escapar texto HTML
        $monto = '$ ' . number_format((float) $d['total'], 2, ',', '.');  // da formato de pesos al total

        // Arma el HTML del aviso: encabezado, aprobación, total a pagar y formas de pago
        $html = '
<div style="font-family:Inter,Arial,sans-serif; max-width:560px; margin:0 auto; background:#F2F2F2; padding:24px;">
  <div style="background:#171717; color:#FFFFFF; padding:16px 20px; border-left:4px solid #E63946; font-weight:800; letter-spacing:.08em;">
    TALLER GÓMEZ
  </div>
  <div style="background:#FFFFFF; padding:24px 20px; color:#171717;">
    <h2 style="margin:0 0 12px;">Aprobaste el presupuesto</h2>
    <p>Hola ' . $e($d['nombre']) . ', recibimos tu aprobación para tu ' . $e($d['modelo']) . ' (' . $e($d['patente']) . '). El taller ya puede seguir con la reparación.</p>
    <p style="text-align:right; font-size:18px; font-weight:800;">Total a pagar: ' . $monto . '</p>
    <p>Podés pagarlo online desde <strong>Mis presupuestos</strong> en tu cuenta, o en el taller con efectivo o transferencia.</p>
    <p style="color:#8A8A8A; font-size:13px; margin:16px 0 0;">Presupuesto #' . (int) $idPresupuesto . '</p>
  </div>
</div>';   // cierra el fragmento HTML armado arriba

        return enviar_mail_brevo($d['email'], 'Presupuesto aprobado - podés pagarlo - Taller Gómez', $html);  // envía el aviso y devuelve si salió bien
    } catch (PDOException $e) {                                     // si falló la base de datos
        error_log('aviso_pago_pendiente: ' . $e->getMessage());     // registra el error en el log
        return false;                                               // devuelve falso sin cortar el flujo del taller
    }                                                               // fin del try/catch
}                                                                   // fin de enviar_aviso_pago_pendiente
