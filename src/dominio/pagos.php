<?php                                                                 // abre el bloque de código PHP

const METODOS_PRESENCIALES = ['efectivo', 'transferencia'];         // constante con los métodos de pago hechos en el taller

// Registra un cobro hecho en el taller. Solo se puede cobrar un presupuesto aprobado que todavía no esté pagado.
function registrar_pago_presencial(PDO $pdo, int $idPresupuesto, string $metodo, int $idUsuario): void  // registra el pago (no devuelve nada)
{                                                                   // inicio de la función
    if (!in_array($metodo, METODOS_PRESENCIALES, true)) {           // si el método no es efectivo ni transferencia
        throw new DomainException('Elegí efectivo o transferencia.'); // lanza error de negocio con el mensaje
    }                                                               // fin del if

    $stmt = $pdo->prepare("SELECT total, estado FROM presupuestos WHERE id_presupuesto = ? FOR UPDATE");  // prepara la consulta y bloquea la fila mientras dura la transacción
    $stmt->execute([$idPresupuesto]);                               // ejecuta la consulta con el id del presupuesto
    $presupuesto = $stmt->fetch();                                  // obtiene la fila (o false si no existe)

    if (!$presupuesto || $presupuesto['estado'] !== 'aprobado') {   // si no existe o no está aprobado
        throw new DomainException('Solo se puede cobrar un presupuesto aprobado por el cliente.'); // lanza error de negocio
    }                                                               // fin del if

    $stmt = $pdo->prepare(                                          // prepara una consulta para buscar pagos ya aprobados
        "SELECT 1 FROM pagos WHERE id_presupuesto = ? AND estado = 'aprobado'"  // busca si ya existe un pago aprobado para ese presupuesto
    );                                                              // cierra la preparación
    $stmt->execute([$idPresupuesto]);                               // ejecuta la búsqueda
    if ($stmt->fetch()) {                                           // si encontró un pago aprobado
        throw new DomainException('Este presupuesto ya está pagado.');  // lanza error: ya está cobrado
    }                                                               // fin del if

    // Inserta el pago nuevo. Nace aprobado, con el monto del presupuesto.
    $pdo->prepare(
        "INSERT INTO pagos (id_presupuesto, monto, estado, metodo, id_registrador) " .  // columnas que se completan
        "VALUES (?, ?, 'aprobado', ?, ?)"                           // valores: presupuesto, monto del presupuesto, método y usuario que registró
    )->execute([$idPresupuesto, $presupuesto['total'], $metodo, $idUsuario]);  // ejecuta el INSERT con los valores
}                                                                   // fin de registrar_pago_presencial
