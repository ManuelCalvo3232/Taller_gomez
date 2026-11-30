<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página
require __DIR__ . '/../src/dominio/trabajos.php';                   // incluye las reglas de estados de trabajo

// Solo clientes ven esta página
requerir_rol('cliente');                                            // exige que el usuario sea cliente

$idCliente = (int) $_SESSION['usuario_id'];                         // id del cliente logueado, como número
$pdo = conectar();                                                  // abre la conexión a la base
$errores = [];                                                      // lista de errores, vacía al principio
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si el cliente pulsó aprobar o rechazar
    csrf_verificar();                                               // valida el token CSRF

    $idPresupuesto = filter_var($_POST['id_presupuesto'] ?? '', FILTER_VALIDATE_INT);  // valida que el id del presupuesto sea entero
    $accion = $_POST['accion'] ?? '';                               // qué quiere hacer: aprobar o rechazar

    try {                                                           // intenta la operación y captura errores
        if ($idPresupuesto === false || !in_array($accion, ['aprobar', 'rechazar'], true)) {  // si el id o la acción no son válidos
            throw new DomainException('Solicitud inválida.');       // lanza error de negocio
        }                                                           // fin del if

        // El presupuesto tiene que ser de un vehículo de este cliente y estar pendiente
        $stmt = $pdo->prepare(
            "SELECT p.id_presupuesto, p.id_trabajo, t.estado
             FROM presupuestos p
             JOIN trabajos t ON t.id_trabajo = p.id_trabajo
             JOIN turnos tu ON tu.id_turno = t.id_turno
             JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
             WHERE p.id_presupuesto = ? AND v.id_cliente = ? AND p.estado = 'enviado'"
        );                                                          // busca el presupuesto del cliente que todavía esté pendiente
        $stmt->execute([$idPresupuesto, $idCliente]);              // ejecuta con el presupuesto y el cliente logueado
        $presupuesto = $stmt->fetch();                              // toma la fila (o false)

        if (!$presupuesto) {                                        // si no existe o ya fue respondido
            throw new DomainException('El presupuesto no existe o ya fue respondido.');  // lanza error de negocio
        }                                                           // fin del if

        // El nuevo estado del trabajo lo dicta el mapa de transiciones
        $nuevoEstado = $accion === 'aprobar' ? 'aprobado' : 'rechazado';  // traduce la acción al estado nuevo
        if (!puede_pasar($presupuesto['estado'], $nuevoEstado)) {   // si el mapa de estados no permite ese cambio
            throw new DomainException('Ese cambio no está permitido para este trabajo.');  // lanza error de negocio
        }                                                           // fin del if

        $pdo->beginTransaction();                                   // inicia la transacción: todos los cambios juntos

        if ($accion === 'aprobar') {                                // si aprueba, hay que descontar el stock
            // Descontar el stock de cada repuesto del presupuesto
            $stmt = $pdo->prepare(
                "SELECT i.id_repuesto, i.cantidad, r.nombre
                 FROM items_presupuesto i
                 JOIN repuestos r ON r.id_repuesto = i.id_repuesto
                 WHERE i.id_presupuesto = ?"
            );                                                      // trae los repuestos del presupuesto con su nombre
            $stmt->execute([$idPresupuesto]);                       // ejecuta con el id del presupuesto
            $repuestos = $stmt->fetchAll();                         // guarda la lista de repuestos

            // "stock >= ?" evita dejar el stock en negativo; si falla, se revierte todo
            $stmtStock = $pdo->prepare(
                "UPDATE repuestos SET stock = stock - ? WHERE id_repuesto = ? AND stock >= ?"
            );                                                      // prepara el descuento que solo se hace si alcanza el stock
            foreach ($repuestos as $r) {                            // recorre cada repuesto
                $stmtStock->execute([$r['cantidad'], $r['id_repuesto'], $r['cantidad']]);  // intenta descontar la cantidad
                if ($stmtStock->rowCount() === 0) {                 // si no se descontó nada, no alcanza el stock
                    throw new DomainException("No hay stock suficiente de {$r['nombre']}. Consultá con el taller.");  // lanza error de negocio
                }                                                   // fin del if
            }                                                       // fin del recorrido

            $mensaje = 'Presupuesto aprobado. El taller ya puede empezar la reparación.';  // mensaje de éxito
        } else {                                                    // si rechaza
            $mensaje = 'Presupuesto rechazado.';                    // mensaje de rechazo
        }                                                           // fin del if de acción

        $pdo->prepare("UPDATE presupuestos SET estado = ?, fecha_respuesta = NOW() WHERE id_presupuesto = ?")  // actualiza el presupuesto con la respuesta y la fecha
            ->execute([$nuevoEstado === 'aprobado' ? 'aprobado' : 'rechazado', $idPresupuesto]);  // guarda el nuevo estado
        $pdo->prepare("UPDATE trabajos SET estado = ? WHERE id_trabajo = ?")  // actualiza el estado del trabajo
            ->execute([$nuevoEstado, $presupuesto['id_trabajo']]);  // guarda el nuevo estado del trabajo

        $pdo->commit();                                             // confirma todos los cambios

    } catch (DomainException $e) {                                  // si fue un error de negocio
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $errores[] = $e->getMessage();                              // agrega el mensaje de error
    } catch (PDOException $e) {                                     // si falló la base
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
        error_log($e->getMessage());                                // registra el error técnico
    }                                                               // fin del try/catch

    // PRG: si todo salió bien, redirigir para que recargar no repita la acción
    if ($mensaje !== '' && empty($errores)) {                       // si hubo éxito y no hay errores
        flash_set($mensaje);                                        // guarda el mensaje para después de redirigir
        header('Location: presupuestos');                           // redirige con GET
        exit;                                                       // corta la ejecución
    }                                                               // fin del if de éxito
}                                                                   // fin del if de POST

// Presupuestos de los vehículos de este cliente
// Trae también el estado del último pago y el método del pago aprobado, con subconsultas
$stmt = $pdo->prepare(
    "SELECT p.id_presupuesto, p.total, p.estado, p.fecha_envio, p.fecha_respuesta,
            v.patente, v.modelo,
            (SELECT pg.estado FROM pagos pg WHERE pg.id_presupuesto = p.id_presupuesto
             ORDER BY pg.id_pago DESC LIMIT 1) AS estado_pago,
            (SELECT pg.metodo FROM pagos pg WHERE pg.id_presupuesto = p.id_presupuesto AND pg.estado = 'aprobado'
             LIMIT 1) AS metodo_pago
     FROM presupuestos p
     JOIN trabajos t ON t.id_trabajo = p.id_trabajo
     JOIN turnos tu ON tu.id_turno = t.id_turno
     JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
     WHERE v.id_cliente = ?
     ORDER BY p.fecha_envio DESC"
);                                                                  // prepara la consulta de presupuestos del cliente, del más nuevo al más viejo
$stmt->execute([$idCliente]);                                       // ejecuta con el id del cliente
$presupuestos = $stmt->fetchAll();                                  // guarda la lista de presupuestos

// Trae los ítems de cada presupuesto, reutilizando la misma consulta preparada
$stmtItems = $pdo->prepare(
    "SELECT descripcion, cantidad, precio_unitario FROM items_presupuesto WHERE id_presupuesto = ?"
);                                                                  // prepara la consulta de ítems una sola vez
foreach ($presupuestos as &$p) {                                    // recorre cada presupuesto por referencia para agregarle sus ítems
    $stmtItems->execute([$p['id_presupuesto']]);                    // ejecuta la consulta de ítems de ese presupuesto
    $p['items'] = $stmtItems->fetchAll();                           // guarda los ítems dentro del presupuesto
}                                                                   // fin del recorrido
unset($p);                                                          // quita la referencia del último elemento

inicio_html('Mis presupuestos');                                    // dibuja el inicio de la página con su título
?>
  <h1>Mis presupuestos</h1>                                         <!-- título de la página -->
  <?php mostrar_mensajes($mensaje, $errores); ?>                    <!-- muestra mensajes de éxito y error -->

  <?php if (empty($presupuestos)): ?>                               <!-- si no hay presupuestos -->
    <p class="vacio">Todavía no tenés presupuestos.</p>             <!-- mensaje de lista vacía -->
  <?php endif; ?>                                                   <!-- fin del caso vacío -->

  <?php foreach ($presupuestos as $p): ?>                           <!-- recorre cada presupuesto -->
    <div class="tarjeta <?= $p['estado'] === 'enviado' ? 'destacada' : '' ?>">  <!-- tarjeta; destacada si está pendiente de respuesta -->
      <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">  <!-- encabezado en fila -->
        <div>                                                       <!-- bloque de título y fecha -->
          <h3 style="margin:0">Presupuesto #<?= (int) $p['id_presupuesto'] ?> · <?= htmlspecialchars($p['modelo']) ?> · <?= htmlspecialchars($p['patente']) ?></h3>  <!-- número, modelo y patente -->
          <div class="detalle vacio">Enviado: <?= htmlspecialchars($p['fecha_envio']) ?></div>  <!-- fecha de envío -->
        </div>                                                      <!-- cierra el bloque de título -->
        <?= badge_estado($p['estado']) ?>                           <!-- badge con el estado del presupuesto -->
      </div>                                                        <!-- cierra el encabezado -->

      <div class="tabla-wrap" style="margin:14px 0;">               <!-- contenedor de la tabla de ítems -->
        <table class="tabla">                                       <!-- tabla de ítems -->
          <tr><th>Descripción</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Subtotal</th></tr>  <!-- encabezados de la tabla -->
          <?php foreach ($p['items'] as $it): ?>                    <!-- recorre los ítems del presupuesto -->
            <tr>                                                    <!-- fila del ítem -->
              <td><?= htmlspecialchars($it['descripcion']) ?></td>  <!-- descripción escapada -->
              <td class="num"><?= (int) $it['cantidad'] ?></td>     <!-- cantidad como número -->
              <td class="num">$ <?= number_format($it['precio_unitario'], 2, ',', '.') ?></td>  <!-- precio unitario con formato -->
              <td class="num">$ <?= number_format($it['cantidad'] * $it['precio_unitario'], 2, ',', '.') ?></td>  <!-- subtotal con formato -->
            </tr>                                                   <!-- cierra la fila -->
          <?php endforeach; ?>                                      <!-- fin de los ítems -->
        </table>                                                    <!-- cierra la tabla -->
      </div>                                                        <!-- cierra el contenedor de la tabla -->

      <h2 style="margin:0 0 4px; text-align:right;">Total: $ <?= number_format($p['total'], 2, ',', '.') ?></h2>  <!-- total del presupuesto -->

      <?php if ($p['estado'] === 'enviado'): ?>                     <!-- si todavía no respondió: muestra aprobar y rechazar -->
        <div class="acciones">                                      <!-- contenedor de los botones -->
          <form method="POST" action="presupuestos">                <!-- formulario para aprobar -->
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
            <input type="hidden" name="id_presupuesto" value="<?= (int) $p['id_presupuesto'] ?>">  <!-- id del presupuesto escondido -->
            <input type="hidden" name="accion" value="aprobar">     <!-- acción: aprobar -->
            <button type="submit" class="btn btn-grande">Aprobar</button>  <!-- botón para aprobar -->
          </form>                                                   <!-- cierra el formulario de aprobar -->
          <form method="POST" action="presupuestos">                <!-- formulario para rechazar -->
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
            <input type="hidden" name="id_presupuesto" value="<?= (int) $p['id_presupuesto'] ?>">  <!-- id del presupuesto escondido -->
            <input type="hidden" name="accion" value="rechazar">    <!-- acción: rechazar -->
            <button type="submit" class="btn btn-outline btn-grande">Rechazar</button>  <!-- botón para rechazar -->
          </form>                                                   <!-- cierra el formulario de rechazar -->
        </div>                                                      <!-- cierra los botones -->
      <?php endif; ?>                                               <!-- fin del caso pendiente -->

      <?php if ($p['estado'] === 'aprobado'): ?>                    <!-- si fue aprobado: muestra el estado del pago -->
        <div class="acciones" style="justify-content:flex-end;">    <!-- contenedor alineado a la derecha -->
          <?php if ($p['estado_pago'] === 'aprobado'): ?>           <!-- si ya está pagado -->
            <span class="badge badge-cerrado">Pagado</span>         <!-- badge de pagado -->
            <?php if ($p['metodo_pago'] !== 'mercadopago'): ?>      <!-- si no fue por Mercado Pago, fue en el taller -->
              <span class="detalle vacio">en el taller</span>       <!-- aclara que se pagó en el taller -->
            <?php endif; ?>                                         <!-- fin del caso en el taller -->
          <?php else: ?>                                            <!-- si todavía no está pagado -->
            <span class="detalle vacio">Podés pagarlo acá o en el taller con efectivo o transferencia.</span>  <!-- explica las opciones -->
            <form method="POST" action="pagar">                     <!-- formulario que lleva a Mercado Pago -->
              <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
              <input type="hidden" name="id_presupuesto" value="<?= (int) $p['id_presupuesto'] ?>">  <!-- id del presupuesto escondido -->
              <button type="submit" class="btn btn-grande">Pagar</button>  <!-- botón para pagar -->
            </form>                                                 <!-- cierra el formulario de pago -->
          <?php endif; ?>                                           <!-- fin del caso pagado o pendiente -->
        </div>                                                      <!-- cierra el contenedor -->
      <?php endif; ?>                                               <!-- fin del caso aprobado -->
    </div>                                                          <!-- cierra la tarjeta del presupuesto -->
  <?php endforeach; ?>                                              <!-- fin del recorrido de presupuestos -->

<?php
link_panel();                                                       // dibuja el enlace de vuelta al panel
fin_html();                                                         // cierra el documento HTML
