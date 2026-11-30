<?php                                                                 // abre el bloque de código PHP

require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (sesión y funciones CSRF)
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/dominio/trabajos.php';                   // incluye las reglas de estados de trabajo
require __DIR__ . '/../src/dominio/comprobante_pago.php';           // incluye el envío del aviso de pago pendiente
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

// Página pública: no pide login. El acceso lo da el token del link del mail.

$pdo = conectar();                                                  // abre la conexión a la base
$token = (string) ($_REQUEST['token'] ?? '');                       // toma el token de la URL o del formulario, como texto
$error = null;                                                      // mensaje de error, nulo al principio
$resultado = $_GET['resultado'] ?? null;                            // resultado a mostrar después de decidir ("aprobado" o "rechazado")

// El token llega en claro; en la base solo está su hash
$hash = preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : null;  // si el formato es válido, calcula el hash; si no, nulo

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si el cliente pulsó aprobar o rechazar desde el mail
    csrf_verificar();                                               // valida el token CSRF
    $accion = $_POST['accion'] ?? '';                               // qué pulsó: aprobar o rechazar

    try {                                                           // intenta la operación y captura errores
        if ($hash === null || !in_array($accion, ['aprobar', 'rechazar'], true)) {  // si el token o la acción no son válidos
            throw new DomainException('El link no es válido.');     // lanza error de negocio
        }                                                           // fin del if
        $nuevo = $accion === 'aprobar' ? 'aprobado' : 'rechazado';  // traduce la acción al estado nuevo

        $pdo->beginTransaction();                                   // inicia la transacción: todos los cambios juntos

        // Bloquea el token para que no se pueda usar dos veces al mismo tiempo
        $stmt = $pdo->prepare(
            'SELECT id_presupuesto FROM tokens_presupuesto
             WHERE token_hash = ? AND usado_en IS NULL AND expira_en > NOW()
             FOR UPDATE'
        );                                                          // busca el token vigente y lo bloquea
        $stmt->execute([$hash]);                                    // ejecuta con el hash del token
        $filaToken = $stmt->fetch();                                // toma la fila del token (o false)
        if (!$filaToken) {                                          // si el token no está vigente
            throw new DomainException('Este link ya no es válido. Consultá con el taller.');  // lanza error de negocio
        }                                                           // fin del if
        $idPresupuesto = (int) $filaToken['id_presupuesto'];        // id del presupuesto al que pertenece el token

        // Bloquea el presupuesto y trae el estado del trabajo
        $stmt = $pdo->prepare(
            'SELECT p.id_trabajo, p.estado, t.estado AS estado_trabajo
             FROM presupuestos p
             JOIN trabajos t ON t.id_trabajo = p.id_trabajo
             WHERE p.id_presupuesto = ?
             FOR UPDATE'
        );                                                          // consulta el presupuesto y su trabajo, bloqueando las filas
        $stmt->execute([$idPresupuesto]);                           // ejecuta con el id del presupuesto
        $presupuesto = $stmt->fetch();                              // toma la fila del presupuesto

        if ($presupuesto['estado'] !== 'enviado') {                 // si el presupuesto ya fue respondido
            throw new DomainException('Este presupuesto ya fue respondido.');  // lanza error de negocio
        }                                                           // fin del if
        if (!puede_pasar($presupuesto['estado_trabajo'], $nuevo)) { // si el mapa de estados no permite ese cambio
            throw new DomainException('No se puede cambiar el estado del trabajo. Consultá con el taller.');  // lanza error de negocio
        }                                                           // fin del if

        // Al aprobar, se descuenta el stock de cada repuesto. Si alguno no alcanza, se cancela todo.
        if ($nuevo === 'aprobado') {                                // si aprueba, hay que descontar repuestos
            $stmt = $pdo->prepare(
                'SELECT id_repuesto, cantidad, descripcion
                 FROM items_presupuesto
                 WHERE id_presupuesto = ? AND id_repuesto IS NOT NULL'
            );                                                      // trae los ítems que son repuestos
            $stmt->execute([$idPresupuesto]);                       // ejecuta con el id del presupuesto
            $descuento = $pdo->prepare(
                'UPDATE repuestos SET stock = stock - ? WHERE id_repuesto = ? AND stock >= ?'
            );                                                      // prepara el descuento que solo se hace si alcanza el stock
            foreach ($stmt->fetchAll() as $item) {                  // recorre cada repuesto del presupuesto
                $descuento->execute([$item['cantidad'], $item['id_repuesto'], $item['cantidad']]);  // intenta descontar la cantidad
                if ($descuento->rowCount() === 0) {                 // si no alcanzó el stock
                    throw new DomainException("No hay stock suficiente de {$item['descripcion']}. Consultá con el taller.");  // lanza error de negocio
                }                                                   // fin del if
            }                                                       // fin del recorrido
        }                                                           // fin del if de aprobación

        $pdo->prepare('UPDATE presupuestos SET estado = ?, fecha_respuesta = NOW() WHERE id_presupuesto = ?')  // actualiza el presupuesto con la respuesta
            ->execute([$nuevo, $idPresupuesto]);                    // guarda el nuevo estado
        $pdo->prepare('UPDATE trabajos SET estado = ? WHERE id_trabajo = ?')  // actualiza el trabajo
            ->execute([$nuevo, $presupuesto['id_trabajo']]);        // guarda el nuevo estado del trabajo
        $pdo->prepare('UPDATE tokens_presupuesto SET usado_en = NOW() WHERE token_hash = ?')  // marca el token como usado
            ->execute([$hash]);                                     // para que el link no sirva de nuevo

        $pdo->commit();                                             // confirma todos los cambios

        // Al aprobar, el cliente recibe el aviso de que ya puede pagar
        if ($nuevo === 'aprobado') {                                // si fue aprobado
            enviar_aviso_pago_pendiente($pdo, $idPresupuesto);      // envía el aviso de pago (fuera de la transacción)
        }                                                           // fin del if

        // PRG: después de decidir, el token deja de estar en la URL
        header('Location: presupuesto_aprobar?resultado=' . $nuevo);  // redirige mostrando el resultado
        exit;                                                       // corta la ejecución
    } catch (DomainException $e) {                                  // si fue un error de negocio
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $error = $e->getMessage();                                  // guarda el mensaje para mostrarlo
    } catch (Throwable $e) {                                        // si fue cualquier otro error
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        error_log('presupuesto_aprobar: ' . $e->getMessage());      // registra el error técnico
        $error = 'Ocurrió un error. Intentá de nuevo o consultá con el taller.';  // mensaje genérico
    }                                                               // fin del try/catch
}                                                                   // fin del if de POST

// Datos para mostrar el presupuesto, solo si el token sigue vigente
$datos = null;                                                      // datos del presupuesto a mostrar, nulos al principio
$items = [];                                                        // ítems del presupuesto a mostrar
if (!in_array($resultado, ['aprobado', 'rechazado'], true) && $hash !== null) {  // si no hay resultado ya decidido y el token tiene formato válido
    $stmt = $pdo->prepare(
        'SELECT p.id_presupuesto, p.total, t.id_trabajo, v.modelo, v.patente, u.nombre
         FROM tokens_presupuesto tp
         JOIN presupuestos p ON p.id_presupuesto = tp.id_presupuesto
         JOIN trabajos t ON t.id_trabajo = p.id_trabajo
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         JOIN usuarios u ON u.id_usuario = v.id_cliente
         WHERE tp.token_hash = ? AND tp.usado_en IS NULL AND tp.expira_en > NOW()'
    );                                                              // busca el presupuesto del token, solo si está vigente
    $stmt->execute([$hash]);                                        // ejecuta con el hash del token
    $datos = $stmt->fetch() ?: null;                                // guarda los datos, o nulo si el token no sirve

    if ($datos) {                                                   // si el token sirve
        $stmt = $pdo->prepare(
            'SELECT descripcion, cantidad, precio_unitario
             FROM items_presupuesto
             WHERE id_presupuesto = ?
             ORDER BY id_item'
        );                                                          // prepara la consulta de ítems en el orden de carga
        $stmt->execute([$datos['id_presupuesto']]);                 // ejecuta con el id del presupuesto
        $items = $stmt->fetchAll();                                 // guarda los ítems
    }                                                               // fin del if de datos
}                                                                   // fin del if de mostrar

inicio_html('Presupuesto');                                         // dibuja el inicio de la página con su título
mostrar_mensajes('', $error ? [$error] : []);                       // muestra el error si lo hubo
?>

<?php if ($resultado === 'aprobado'): ?>                            <!-- si acaba de aprobar -->
    <section class="tarjeta destacada">                             <!-- tarjeta de confirmación -->
        <h1>¡Presupuesto aprobado!</h1>                             <!-- título de éxito -->
        <p>Gracias. El taller va a seguir con tu vehículo.</p>      <!-- agradecimiento -->
        <p>Podés pagarlo online desde <a href="presupuestos">Mis presupuestos</a> (te pide iniciar sesión), o en el taller con efectivo o transferencia.</p>  <!-- formas de pago -->
        <p><a class="btn btn-grande" href="presupuestos">Ir a pagar</a></p>  <!-- botón para ir a pagar -->
    </section>                                                      <!-- cierra la tarjeta -->

<?php elseif ($resultado === 'rechazado'): ?>                       <!-- si acaba de rechazar -->
    <section class="tarjeta destacada">                             <!-- tarjeta de confirmación -->
        <h1>Presupuesto rechazado</h1>                              <!-- título de rechazo -->
        <p>Recibimos tu respuesta. Si querés, comunicate con el taller.</p>  <!-- aviso para el cliente -->
    </section>                                                      <!-- cierra la tarjeta -->

<?php elseif ($datos === null): ?>                                  <!-- si el token no sirve -->
    <section class="tarjeta destacada">                             <!-- tarjeta de aviso -->
        <h1>Link no disponible</h1>                                 <!-- título de link inválido -->
        <p>El link venció, ya se usó o no es válido. Consultá con el taller.</p>  <!-- explicación -->
    </section>                                                      <!-- cierra la tarjeta -->

<?php else: ?>                                                      <!-- si el token sirve: muestra el presupuesto -->
    <section class="tarjeta destacada">                             <!-- tarjeta con el presupuesto -->
        <h1>Presupuesto para tu vehículo</h1>                       <!-- título del presupuesto -->
        <p>Hola <?= htmlspecialchars($datos['nombre']) ?>. Este es el detalle para tu   <!-- saludo con el nombre escapado -->
            <?= htmlspecialchars($datos['modelo']) ?> (<?= htmlspecialchars($datos['patente']) ?>).</p>  <!-- modelo y patente escapados -->

        <table>                                                     <!-- tabla de ítems -->
            <thead>                                                 <!-- encabezado de la tabla -->
                <tr>                                                <!-- fila de encabezados -->
                    <th>Descripción</th>                            <!-- columna de descripción -->
                    <th>Cant.</th>                                  <!-- columna de cantidad -->
                    <th>Precio</th>                                 <!-- columna de precio -->
                    <th>Subtotal</th>                               <!-- columna de subtotal -->
                </tr>                                               <!-- cierra la fila -->
            </thead>                                                <!-- cierra el encabezado -->
            <tbody>                                                 <!-- cuerpo de la tabla -->
                <?php foreach ($items as $item): ?>                 <!-- recorre los ítems -->
                    <tr>                                            <!-- fila del ítem -->
                        <td><?= htmlspecialchars($item['descripcion']) ?></td>  <!-- descripción escapada -->
                        <td><?= (int) $item['cantidad'] ?></td>     <!-- cantidad como número -->
                        <td>$ <?= number_format((float) $item['precio_unitario'], 2, ',', '.') ?></td>  <!-- precio unitario con formato -->
                        <td>$ <?= number_format($item['cantidad'] * (float) $item['precio_unitario'], 2, ',', '.') ?></td>  <!-- subtotal con formato -->
                    </tr>                                           <!-- cierra la fila -->
                <?php endforeach; ?>                                <!-- fin de los ítems -->
            </tbody>                                                <!-- cierra el cuerpo -->
        </table>                                                    <!-- cierra la tabla -->

        <p class="total">Total: $ <?= number_format((float) $datos['total'], 2, ',', '.') ?></p>  <!-- total con formato -->

        <form method="post" action="presupuesto_aprobar" class="acciones">  <!-- formulario para aprobar o rechazar -->
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">      <!-- token del link escondido -->
            <button type="submit" name="accion" value="aprobar" class="btn btn-grande">Aprobar</button>  <!-- botón para aprobar -->
            <button type="submit" name="accion" value="rechazar" class="btn btn-outline">Rechazar</button>  <!-- botón para rechazar -->
        </form>                                                     <!-- cierra el formulario -->
    </section>                                                      <!-- cierra la tarjeta -->
<?php endif; ?>                                                     <!-- fin de los casos de la página -->

<?php fin_html(); ?>
