<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de login
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/integraciones/mercadopago.php';          // incluye las funciones para hablar con Mercado Pago

requerir_rol('cliente');                                            // solo el cliente puede pagar

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {                        // si no llegó por POST
    header('Location: presupuestos');                               // redirige a presupuestos sin hacer nada
    exit;                                                           // corta la ejecución
}                                                                   // fin del if
csrf_verificar();                                                   // valida el token CSRF del formulario

$pdo = conectar();                                                  // abre la conexión a la base
$idPresupuesto = filter_var($_POST['id_presupuesto'] ?? '', FILTER_VALIDATE_INT);  // toma el id del presupuesto y valida que sea entero

// Solo se cobra un presupuesto aprobado, del cliente logueado, que todavía no esté pagado
$stmt = $pdo->prepare(
    "SELECT p.id_presupuesto, p.total, v.modelo, v.patente
     FROM presupuestos p
     JOIN trabajos t ON t.id_trabajo = p.id_trabajo
     JOIN turnos tu ON tu.id_turno = t.id_turno
     JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
     JOIN usuarios u ON u.id_usuario = v.id_cliente
     WHERE p.id_presupuesto = ? AND v.id_cliente = ? AND p.estado = 'aprobado'
       AND NOT EXISTS (
           SELECT 1 FROM pagos pg WHERE pg.id_presupuesto = p.id_presupuesto AND pg.estado = 'aprobado'
       )"
);                                                                  // cierra la preparación de la consulta
$stmt->execute([$idPresupuesto, (int) $_SESSION['usuario_id']]);   // ejecuta con el presupuesto y el cliente logueado
$presupuesto = $stmt->fetch();                                      // toma la fila (o false si no cumple las condiciones)

if (!$presupuesto) {                                                // si no se puede pagar
    flash_set('Este presupuesto no se puede pagar.');               // guarda el aviso para mostrarlo después
    header('Location: presupuestos');                               // redirige a presupuestos
    exit;                                                           // corta la ejecución
}                                                                   // fin del if

// El pago queda registrado antes de ir a Mercado Pago
$pdo->prepare("INSERT INTO pagos (id_presupuesto, monto, estado) VALUES (?, ?, 'pendiente')")  // crea el pago en estado pendiente
    ->execute([$presupuesto['id_presupuesto'], $presupuesto['total']]);  // guarda el presupuesto y el monto
$idPago = (int) $pdo->lastInsertId();                               // toma el id del pago recién creado

try {                                                               // intenta crear la preferencia en Mercado Pago
    $preferencia = mp_crear_preferencia(                            // crea la preferencia de cobro
        $idPago,                                                    // id del pago, para que el webhook sepa a cuál corresponde
        "Presupuesto #{$presupuesto['id_presupuesto']} · {$presupuesto['modelo']} {$presupuesto['patente']}",  // título que verá el cliente en el cobro
        (float) $presupuesto['total']                               // monto a cobrar
    );                                                              // cierra la creación de la preferencia
    $pdo->prepare('UPDATE pagos SET preference_id = ? WHERE id_pago = ?')  // guarda el id de la preferencia en el pago
        ->execute([$preferencia['id'], $idPago]);                   // ejecuta el UPDATE con los valores

    header('Location: ' . mp_url_pago($preferencia));               // redirige al cliente a la página de pago de Mercado Pago
    exit;                                                           // corta la ejecución
} catch (RuntimeException $e) {                                     // si Mercado Pago falló
    error_log('pagar: ' . $e->getMessage());                        // registra el error en el log
    flash_set('No pudimos iniciar el pago. Intentá de nuevo más tarde.');  // guarda un aviso amigable
    header('Location: presupuestos');                               // vuelve a presupuestos
    exit;                                                           // corta la ejecución
}                                                                   // fin del try/catch
