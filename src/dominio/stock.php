<?php                                                                 // abre el bloque de código PHP

const TIPOS_MOVIMIENTO = ['entrada', 'salida'];                     // tipos de movimiento válidos: entrada o salida de stock

// Registra una entrada o salida de stock.
// Entrada: suma stock y guarda el costo de esta compra como costo del repuesto.
// Salida: resta stock, pero nunca deja el stock en negativo.
// Si ya hay una transacción abierta, se usa esa; si no, esta función abre y cierra la suya.
function registrar_movimiento(                                      // registra el movimiento de stock (no devuelve nada)
    PDO $pdo,                                                       // conexión a la base
    int $idRepuesto,                                                // repuesto que se mueve
    string $tipo,                                                   // "entrada" o "salida"
    int $cantidad,                                                  // cantidad de unidades a mover
    ?float $costoUnitario,                                          // costo por unidad (obligatorio en entradas)
    ?int $idProveedor,                                              // proveedor de la compra (solo en entradas)
    string $motivo,                                                 // texto que explica el movimiento
    int $idUsuario                                                  // usuario que hace el movimiento
): void {                                                           // inicio de la función
    if (!in_array($tipo, TIPOS_MOVIMIENTO, true)) {                 // si el tipo no es entrada ni salida
        throw new DomainException('Tipo de movimiento inválido.');  // lanza error de negocio
    }                                                               // fin del if
    if ($cantidad <= 0) {                                           // si la cantidad no es mayor a cero
        throw new DomainException('La cantidad tiene que ser mayor a 0.');  // lanza error de negocio
    }                                                               // fin del if

    $propia = !$pdo->inTransaction();                               // true si no hay transacción abierta y esta función debe abrir la suya
    if ($propia) {                                                  // si esta función maneja la transacción
        $pdo->beginTransaction();                                   // abre la transacción
    }                                                               // fin del if

    try {                                                           // intenta hacer el movimiento y captura errores para deshacerlo
        // Bloquea la fila del repuesto para que dos movimientos no se pisen
        $stmt = $pdo->prepare('SELECT stock FROM repuestos WHERE id_repuesto = ? FOR UPDATE');  // consulta el stock y bloquea la fila
        $stmt->execute([$idRepuesto]);                              // ejecuta la consulta con el id del repuesto
        $stock = $stmt->fetchColumn();                              // toma el stock actual (o false si no existe)
        if ($stock === false) {                                     // si el repuesto no existe
            throw new DomainException('Repuesto no encontrado.');   // lanza error de negocio
        }                                                           // fin del if

        if ($tipo === 'entrada') {                                  // si es una entrada de stock
            if ($costoUnitario === null || $costoUnitario < 0) {    // si falta el costo o es negativo
                throw new DomainException('Indicá el costo unitario de la compra.');  // lanza error de negocio
            }                                                       // fin del if
            $pdo->prepare('UPDATE repuestos SET stock = stock + ?, costo = ? WHERE id_repuesto = ?')  // suma stock y actualiza el costo
                ->execute([$cantidad, $costoUnitario, $idRepuesto]);  // ejecuta el UPDATE con los valores
        } else {                                                    // si es una salida de stock
            if ((int) $stock < $cantidad) {                         // si no alcanza el stock para la salida
                throw new DomainException("No hay stock suficiente. Hay $stock unidades.");  // lanza error con la cantidad disponible
            }                                                       // fin del if
            $pdo->prepare('UPDATE repuestos SET stock = stock - ? WHERE id_repuesto = ?')  // resta stock del repuesto
                ->execute([$cantidad, $idRepuesto]);                // ejecuta el UPDATE con los valores
        }                                                           // fin del if de tipo

        // Registra el movimiento en el historial. El costo y el proveedor solo se guardan en entradas.
        $pdo->prepare(
            'INSERT INTO movimientos_stock (id_repuesto, tipo, cantidad, costo_unitario, id_proveedor, motivo, id_usuario)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([                                                // ejecuta el INSERT con los valores del movimiento
            $idRepuesto,                                            // repuesto afectado
            $tipo,                                                  // tipo de movimiento
            $cantidad,                                              // cantidad movida
            $tipo === 'entrada' ? $costoUnitario : null,            // costo solo si es entrada, si no NULL
            $tipo === 'entrada' ? $idProveedor : null,              // proveedor solo si es entrada, si no NULL
            $motivo,                                                // motivo del movimiento
            $idUsuario,                                             // usuario que lo registró
        ]);                                                         // cierra los valores del INSERT

        if ($propia) {                                              // si esta función abrió la transacción
            $pdo->commit();                                         // confirma los cambios
        }                                                           // fin del if
    } catch (Throwable $e) {                                        // si hubo cualquier error
        if ($propia && $pdo->inTransaction()) {                     // si la transacción es nuestra y sigue abierta
            $pdo->rollBack();                                       // deshace los cambios
        }                                                           // fin del if
        throw $e;                                                   // vuelve a lanzar el error para quien llamó
    }                                                               // fin del try/catch
}                                                                   // fin de registrar_movimiento
