<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página
require __DIR__ . '/../src/dominio/trabajos.php';                   // incluye las reglas de estados de trabajo
require __DIR__ . '/../src/dominio/pagos.php';                      // incluye el registro de pagos en el taller
require __DIR__ . '/../src/integraciones/api_node.php';             // incluye los avisos que se piden a la API de Node
$config = require __DIR__ . '/../config/config.php';                // carga la configuración (URL de la API, etc.)

requerir_rol('mecanico');                                           // solo un mecánico puede ver esta página

$idMecanico = (int) $_SESSION['usuario_id'];                        // id del mecánico logueado, como número
$idTrabajo = filter_var($_GET['id'] ?? $_POST['id_trabajo'] ?? '', FILTER_VALIDATE_INT);  // toma el id del trabajo de la URL o del formulario y valida que sea entero
if ($idTrabajo === false) {                                         // si el id no es un número válido
    http_response_code(400);                                        // responde con código 400: solicitud incorrecta
    exit('Trabajo inválido.');                                      // corta la ejecución con un mensaje
}                                                                   // fin del if

$pdo = conectar();                                                  // abre la conexión a la base

// Traer el trabajo solo si está asignado a este mecánico (control de acceso por dato)
function cargar_trabajo(PDO $pdo, int $idTrabajo, int $idMecanico): array|false  // devuelve los datos del trabajo, o false si no es de este mecánico
{                                                                   // inicio de la función
    $stmt = $pdo->prepare(                                          // prepara la consulta con los datos del trabajo, el turno, el vehículo y el cliente
        "SELECT t.id_trabajo, t.estado, tu.fecha_hora, tu.motivo,
                v.patente, v.modelo, v.anio, v.kilometros,
                u.nombre AS cliente, u.telefono
         FROM trabajos t
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         JOIN usuarios u ON u.id_usuario = v.id_cliente
         WHERE t.id_trabajo = ? AND t.id_mecanico = ?"
    );                                                              // fin de la consulta preparada
    $stmt->execute([$idTrabajo, $idMecanico]);                      // ejecuta con el id del trabajo y el del mecánico
    return $stmt->fetch();                                          // devuelve la fila, o false si no existe
}                                                                   // fin de la función

$trabajo = cargar_trabajo($pdo, $idTrabajo, $idMecanico);           // carga el trabajo de este mecánico
if (!$trabajo) {                                                    // si no existe o no está asignado a este mecánico
    http_response_code(404);                                        // responde con código 404: no encontrado
    exit('Trabajo no encontrado o no asignado a vos.');             // corta la ejecución con un mensaje
}                                                                   // fin del if

$errores = [];                                                      // lista de errores, vacía al principio
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió algún formulario de esta página
    csrf_verificar();                                               // valida el token CSRF

    $accion = $_POST['accion'] ?? '';                               // qué acción pidió el formulario

    try {                                                           // intenta la operación y captura errores
        if ($accion === 'diagnostico') {                            // si el formulario es el diagnóstico
            $descripcion = trim($_POST['descripcion'] ?? '');       // toma la descripción sin espacios sobrantes
            if ($descripcion === '' || strlen($descripcion) > 2000) {  // si está vacía o es demasiado larga
                throw new DomainException('El diagnóstico es obligatorio (máximo 2000 caracteres).');  // lanza error de negocio
            }                                                       // fin del if

            $stmt = $pdo->prepare(                                  // prepara el guardado del diagnóstico
                "INSERT INTO diagnosticos (id_trabajo, descripcion) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion)"
            );                                                      // si ya hay diagnóstico para el trabajo, lo reemplaza
            $stmt->execute([$idTrabajo, $descripcion]);             // ejecuta con el id del trabajo y la descripción
            $mensaje = 'Diagnóstico guardado.';                     // mensaje de éxito

        } elseif ($accion === 'presupuesto') {                      // si el formulario es un presupuesto nuevo
            if (!admite_presupuesto($trabajo['estado'])) {          // si el estado actual del trabajo no admite presupuestos nuevos
                throw new DomainException('Este trabajo ya no admite presupuestos nuevos.');  // lanza error de negocio
            }                                                       // fin del if

            $stmt = $pdo->prepare("SELECT 1 FROM diagnosticos WHERE id_trabajo = ?");  // busca si el trabajo tiene diagnóstico
            $stmt->execute([$idTrabajo]);                           // ejecuta con el id del trabajo
            if (!$stmt->fetch()) {                                  // si no encontró diagnóstico
                throw new DomainException('Primero cargá el diagnóstico.');  // lanza error de negocio
            }                                                       // fin del if

            $idsRepuesto = $_POST['id_repuesto'] ?? [];             // lista de repuestos elegidos, uno por línea
            $descripciones = $_POST['descripcion'] ?? [];           // lista de descripciones, una por línea
            $cantidades = $_POST['cantidad'] ?? [];                 // lista de cantidades, una por línea
            $precios = $_POST['precio'] ?? [];                      // lista de precios de mano de obra, una por línea

            $items = [];                                            // ítems ya validados, vacío al principio
            $total = 0.0;                                           // total del presupuesto, en cero al principio

            foreach ($descripciones as $i => $descripcionItem) {    // recorre cada línea del formulario por su posición
                $descripcionItem = trim($descripcionItem);          // quita espacios sobrantes de la descripción
                $idRepuesto = filter_var($idsRepuesto[$i] ?? '', FILTER_VALIDATE_INT);  // valida el id del repuesto de esa línea

                if ($descripcionItem === '' && $idRepuesto === false) {  // si la línea está vacía
                    continue;                                       // la salta y pasa a la siguiente
                }                                                   // fin del if

                $cantidad = filter_var($cantidades[$i] ?? '', FILTER_VALIDATE_INT, [  // valida la cantidad de la línea
                    'options' => ['min_range' => 1],                // la cantidad tiene que ser al menos 1
                ]);                                                 // fin de la validación
                if ($cantidad === false) {                          // si la cantidad no es válida
                    throw new DomainException('La cantidad de cada ítem tiene que ser al menos 1.');  // lanza error de negocio
                }                                                   // fin del if

                if ($idRepuesto !== false) {                        // si la línea tiene un repuesto elegido
                    // Repuesto: el precio sale de la base, nunca del formulario
                    $stmt = $pdo->prepare("SELECT nombre, precio FROM repuestos WHERE id_repuesto = ?");  // busca el repuesto en la base
                    $stmt->execute([$idRepuesto]);                  // ejecuta con el id del repuesto
                    $repuesto = $stmt->fetch();                     // toma el repuesto (o false)
                    if (!$repuesto) {                               // si el repuesto no existe
                        throw new DomainException('Un repuesto seleccionado no existe.');  // lanza error de negocio
                    }                                               // fin del if
                    $tipo = 'repuesto';                             // marca el ítem como repuesto
                    $descripcionFinal = $descripcionItem !== '' ? $descripcionItem : $repuesto['nombre'];  // usa la descripción escrita, o el nombre del repuesto si quedó vacía
                    $precio = (float) $repuesto['precio'];          // precio unitario tomado de la base
                } else {                                            // si la línea es mano de obra
                    $precio = filter_var($precios[$i] ?? '', FILTER_VALIDATE_FLOAT);  // valida el precio escrito
                    if ($precio === false || $precio < 0) {         // si el precio no es un número o es negativo
                        throw new DomainException('El precio de mano de obra no es válido.');  // lanza error de negocio
                    }                                               // fin del if
                    $tipo = 'mano_obra';                            // marca el ítem como mano de obra
                    $descripcionFinal = $descripcionItem;           // la descripción es la escrita
                    $idRepuesto = null;                             // no hay repuesto asociado
                }                                                   // fin del if de repuesto o mano de obra

                if ($descripcionFinal === '') {                     // si el ítem quedó sin descripción
                    throw new DomainException('Cada ítem necesita una descripción.');  // lanza error de negocio
                }                                                   // fin del if
                if (strlen($descripcionFinal) > 150) {              // si la descripción es demasiado larga
                    throw new DomainException('Una descripción supera los 150 caracteres.');  // lanza error de negocio
                }                                                   // fin del if

                $items[] = [                                        // agrega el ítem validado a la lista
                    'id_repuesto' => $idRepuesto,                   // id del repuesto, o nulo
                    'tipo' => $tipo,                                // tipo: repuesto o mano de obra
                    'descripcion' => $descripcionFinal,             // descripción final del ítem
                    'cantidad' => $cantidad,                        // cantidad
                    'precio' => $precio,                            // precio unitario
                ];                                                  // cierra el ítem
                $total += $cantidad * $precio;                      // suma el subtotal del ítem al total
            }                                                       // fin del recorrido de líneas

            if (empty($items)) {                                    // si no quedó ningún ítem válido
                throw new DomainException('Agregá al menos un ítem al presupuesto.');  // lanza error de negocio
            }                                                       // fin del if

            $pdo->beginTransaction();                               // inicia la transacción: presupuesto, ítems y estado se guardan juntos

            $stmt = $pdo->prepare(                                  // prepara el alta del presupuesto
                "INSERT INTO presupuestos (id_trabajo, total, estado) VALUES (?, ?, 'enviado')"
            );                                                      // el presupuesto nace en estado enviado
            $stmt->execute([$idTrabajo, round($total, 2)]);         // guarda el presupuesto con el total redondeado a 2 decimales
            $idPresupuesto = (int) $pdo->lastInsertId();            // toma el id del presupuesto recién creado

            $stmtItem = $pdo->prepare(                              // prepara el alta de cada ítem
                "INSERT INTO items_presupuesto
                 (id_presupuesto, id_repuesto, tipo, descripcion, cantidad, precio_unitario)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );                                                      // fin de la consulta preparada
            foreach ($items as $it) {                               // recorre cada ítem validado
                $stmtItem->execute([                                // guarda el ítem
                    $idPresupuesto,                                 // presupuesto al que pertenece
                    $it['id_repuesto'],                             // id del repuesto, o nulo
                    $it['tipo'],                                    // tipo del ítem
                    $it['descripcion'],                             // descripción del ítem
                    $it['cantidad'],                                // cantidad
                    $it['precio'],                                  // precio unitario
                ]);                                                 // fin de la ejecución
            }                                                       // fin del recorrido de ítems

            if (puede_pasar($trabajo['estado'], 'presupuestado')) { // si el mapa de estados permite pasar a presupuestado
                $pdo->prepare("UPDATE trabajos SET estado = 'presupuestado' WHERE id_trabajo = ?")  // prepara el cambio de estado del trabajo
                    ->execute([$idTrabajo]);                        // lo ejecuta con el id del trabajo
            }                                                       // fin del if

            $pdo->commit();                                         // confirma todos los cambios
            $enviado = notificar_presupuesto_api($idPresupuesto, $_SESSION['api_token'] ?? '', $config['api_url']);  // pide a la API que envíe el aviso al cliente (fuera de la transacción)
            $mensaje = 'Presupuesto cargado por $ ' . number_format($total, 2, ',', '.') . '. '  // arma el mensaje con el total con formato
                     . ($enviado ? 'Se envió el aviso al cliente.' : 'No se pudo enviar el aviso por mail.');  // agrega si el aviso salió o no

        } elseif ($accion === 'pago_presencial') {                  // si el formulario es un pago en el taller
            // Cobro en el taller: efectivo o transferencia, sobre el presupuesto aprobado del trabajo
            $idPresupuestoCobro = filter_var($_POST['id_presupuesto'] ?? '', FILTER_VALIDATE_INT);  // valida el id del presupuesto a cobrar
            if ($idPresupuestoCobro === false) {                    // si el id no es válido
                throw new DomainException('Presupuesto inválido.'); // lanza error de negocio
            }                                                       // fin del if
            $pdo->beginTransaction();                               // inicia la transacción del cobro
            registrar_pago_presencial($pdo, $idPresupuestoCobro, $_POST['metodo'] ?? '', $idMecanico);  // registra el pago con el método y el mecánico
            $pdo->commit();                                         // confirma el pago
            $mensaje = 'Pago registrado. Queda reflejado en el dashboard del administrador.';  // mensaje de éxito

        } elseif ($accion === 'listo') {                            // si el formulario marca el vehículo como listo
            if (!puede_pasar($trabajo['estado'], 'listo')) {        // si el mapa de estados no permite pasar a listo
                throw new DomainException('Solo se puede marcar listo un trabajo aprobado por el cliente.');  // lanza error de negocio
    }                                                               // fin del if (sangría original)
            $pdo->prepare("UPDATE trabajos SET estado = 'listo' WHERE id_trabajo = ?")  // prepara el cambio a listo
                ->execute([$idTrabajo]);                            // lo ejecuta con el id del trabajo

        $config = require __DIR__ . '/../config/config.php';        // vuelve a cargar la configuración (la deja tal cual estaba)
        $avisado = notificar_listo_api($idTrabajo, $_SESSION['api_token'] ?? '', $config['api_url']);  // pide a la API que avise al cliente que está listo
        $mensaje = $avisado                                         // arma el mensaje según si el aviso salió
            ? 'Vehículo marcado como listo. Se envió el aviso al cliente.'  // mensaje si el aviso salió
            : 'Vehículo marcado como listo. No se pudo enviar el aviso por mail.';  // mensaje si no salió

        } else {                                                    // si la acción no es ninguna de las conocidas
            throw new DomainException('Acción no válida.');         // lanza error de negocio
        }                                                           // fin del if de acciones

    } catch (DomainException $e) {                                  // si fue un error de negocio
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $errores[] = $e->getMessage();                              // guarda el mensaje para mostrarlo
    } catch (PDOException $e) {                                     // si falló la base
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
        error_log($e->getMessage());                                // registra el error técnico
    }                                                               // fin del try/catch

    if ($mensaje !== '' && empty($errores)) {                       // si hubo éxito y no hay errores
        flash_set($mensaje);                                        // guarda el mensaje para después de redirigir
        header('Location: trabajo?id=' . $idTrabajo);               // redirige a la misma página con GET (PRG)
        exit;                                                       // corta la ejecución
    }                                                               // fin del if

    $trabajo = cargar_trabajo($pdo, $idTrabajo, $idMecanico);       // vuelve a cargar el trabajo, porque pudo cambiar de estado
}                                                                   // fin del if de POST

$stmt = $pdo->prepare("SELECT descripcion FROM diagnosticos WHERE id_trabajo = ?");  // busca el diagnóstico del trabajo
$stmt->execute([$idTrabajo]);                                       // ejecuta con el id del trabajo
$diagnostico = $stmt->fetchColumn();                                // toma el texto del diagnóstico, o false si no hay

$stmt = $pdo->prepare("SELECT id_presupuesto, total, estado, fecha_envio FROM presupuestos WHERE id_trabajo = ? ORDER BY fecha_envio DESC");  // prepara la lista de presupuestos del trabajo, del más nuevo al más viejo
$stmt->execute([$idTrabajo]);                                       // ejecuta con el id del trabajo
$presupuestos = $stmt->fetchAll();                                  // guarda la lista de presupuestos

// Presupuesto aprobado del trabajo y si ya fue cobrado (online o en el taller)
$stmt = $pdo->prepare(                                              // prepara la consulta del presupuesto aprobado
    "SELECT p.id_presupuesto, p.total,
            (SELECT pg.metodo FROM pagos pg WHERE pg.id_presupuesto = p.id_presupuesto AND pg.estado = 'aprobado'
             LIMIT 1) AS metodo_cobro
     FROM presupuestos p
     WHERE p.id_trabajo = ? AND p.estado = 'aprobado'
     ORDER BY p.fecha_respuesta DESC
     LIMIT 1"
);                                                                  // trae el más reciente aprobado y, si hay, el método de cobro
$stmt->execute([$idTrabajo]);                                       // ejecuta con el id del trabajo
$presupuestoAprobado = $stmt->fetch();                              // toma la fila (o false si no hay aprobado)

$repuestos = $pdo->query("SELECT id_repuesto, nombre, precio FROM repuestos ORDER BY nombre")->fetchAll();  // trae todos los repuestos ordenados por nombre, para el selector

// Etapas para la barra de progreso. Índice del estado actual dentro de la secuencia
$etapas = ['Recibido', 'Diagnóstico', 'Presupuesto', 'Aprobado', 'Listo'];  // nombres de las etapas, en orden
$indiceEstado = match ($trabajo['estado']) {                        // devuelve la posición del estado actual dentro de las etapas
    'recibido' => 0,                                                // recibido: primera etapa
    'en_diagnostico' => 1,                                          // en diagnóstico: segunda etapa
    'presupuestado' => 2,                                           // presupuestado: tercera etapa
    'aprobado', 'en_reparacion' => 3,                               // aprobado o en reparación: cuarta etapa
    'listo' => 4,                                                   // listo: última etapa
    default => -1,                                                  // rechazado u otro: -1, no se muestra progreso
};                                                                  // fin del match

inicio_html('Trabajo #' . $idTrabajo);                              // dibuja el inicio de la página con su título
?>
  <h1>Trabajo #<?= (int) $idTrabajo ?> · <?= htmlspecialchars($trabajo['modelo']) ?> · <?= htmlspecialchars($trabajo['patente']) ?></h1>  <!-- título con número, modelo y patente -->
  <?php mostrar_mensajes($mensaje, $errores); ?>                    <!-- muestra mensajes de éxito y error -->

  <?php if ($indiceEstado >= 0): ?>                                 <!-- si el estado tiene etapa: muestra la barra -->
    <ol class="etapas">                                             <!-- lista ordenada de etapas -->
      <?php foreach ($etapas as $i => $etapa): ?>                   <!-- recorre cada etapa con su posición -->
        <li class="<?= $i < $indiceEstado ? 'hecha' : ($i === $indiceEstado ? 'activa' : '') ?>"><?= $etapa ?></li>  <!-- marca la etapa como hecha, activa o sin marcar -->
      <?php endforeach; ?>                                          <!-- fin de las etapas -->
    </ol>                                                           <!-- cierra la lista de etapas -->
  <?php else: ?>                                                    <!-- si no hay etapa (rechazado): muestra solo el badge -->
    <p><?= badge_estado($trabajo['estado']) ?></p>                  <!-- badge con el estado -->
  <?php endif; ?>                                                   <!-- fin del caso con o sin etapas -->

  <div class="tarjeta">                                             <!-- tarjeta con los datos del vehículo y del cliente -->
    <h3>Vehículo y cliente</h3>                                     <!-- título de la tarjeta -->
    <div class="detalle">                                           <!-- bloque de detalles -->
      Dueño: <strong><?= htmlspecialchars($trabajo['cliente']) ?></strong> · Tel: <?= htmlspecialchars($trabajo['telefono'] ?? '-') ?><br>  <!-- nombre y teléfono del cliente, escapados -->
      Año <?= (int) $trabajo['anio'] ?> · <?= (int) $trabajo['kilometros'] ?> km<br>  <!-- año y kilómetros como números -->
      Motivo del ingreso: <?= htmlspecialchars($trabajo['motivo']) ?>  <!-- motivo con el que ingresó el vehículo, escapado -->
    </div>                                                          <!-- cierra el bloque de detalles -->
  </div>                                                            <!-- cierra la tarjeta -->

  <div class="tarjeta <?= $diagnostico ? '' : 'destacada' ?>">     <!-- tarjeta del diagnóstico; destacada si todavía no hay -->
    <h3>Diagnóstico</h3>                                            <!-- título de la tarjeta -->
    <?php if ($diagnostico): ?>                                     <!-- si ya hay diagnóstico -->
      <p><?= nl2br(htmlspecialchars($diagnostico)) ?></p>           <!-- lo muestra, escapado, con saltos de línea -->
    <?php endif; ?>                                                 <!-- fin del caso con diagnóstico -->
    <form method="POST" action="trabajo?id=<?= (int) $idTrabajo ?>" class="formulario">  <!-- formulario para guardar o editar el diagnóstico -->
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
      <input type="hidden" name="accion" value="diagnostico">       <!-- acción: diagnóstico -->
      <input type="hidden" name="id_trabajo" value="<?= (int) $idTrabajo ?>">  <!-- id del trabajo escondido -->
      <label class="campo completo">Descripción del problema        <!-- campo de texto del diagnóstico -->
        <textarea name="descripcion" rows="3" maxlength="2000" required><?= htmlspecialchars($diagnostico ?: '') ?></textarea>  <!-- área de texto con el diagnóstico actual, escapado -->
      </label>                                                      <!-- cierra el campo -->
      <div class="completo"><button type="submit" class="btn">Guardar diagnóstico</button></div>  <!-- botón para guardar -->
    </form>                                                         <!-- cierra el formulario -->
  </div>                                                            <!-- cierra la tarjeta -->

  <?php if ($diagnostico && admite_presupuesto($trabajo['estado'])): ?>  <!-- si hay diagnóstico y el estado admite presupuesto: muestra el formulario -->
  <div class="tarjeta destacada">                                   <!-- tarjeta del presupuesto -->
    <h3>Presupuesto</h3>                                            <!-- título de la tarjeta -->
    <p class="detalle">Completá hasta 5 ítems. Para repuestos elegí el producto (el precio sale del stock); para mano de obra, dejá el repuesto en "Mano de obra" y escribí el precio.</p>  <!-- instrucciones para cargar los ítems -->
    <form method="POST" action="trabajo?id=<?= (int) $idTrabajo ?>">  <!-- formulario para cargar el presupuesto -->
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
      <input type="hidden" name="accion" value="presupuesto">       <!-- acción: presupuesto -->
      <input type="hidden" name="id_trabajo" value="<?= (int) $idTrabajo ?>">  <!-- id del trabajo escondido -->

      <?php for ($i = 0; $i < 5; $i++): ?>                          <!-- repite 5 veces: hasta 5 líneas de ítems -->
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:8px; margin-bottom:10px;">  <!-- fila con las 4 columnas de una línea -->
          <select name="id_repuesto[]">                             <!-- selector de repuesto o mano de obra -->
            <option value="">Mano de obra</option>                  <!-- opción vacía: mano de obra -->
            <?php foreach ($repuestos as $r): ?>                    <!-- recorre los repuestos -->
              <option value="<?= (int) $r['id_repuesto'] ?>"><?= htmlspecialchars($r['nombre']) ?> ($<?= number_format($r['precio'], 2, ',', '.') ?>)</option>  <!-- opción con nombre y precio -->
            <?php endforeach; ?>                                    <!-- fin de los repuestos -->
          </select>                                                 <!-- cierra el selector -->
          <input type="text" name="descripcion[]" maxlength="150" placeholder="Descripción">  <!-- descripción del ítem -->
          <input type="number" name="cantidad[]" min="1" value="1"> <!-- cantidad, mínimo 1, por defecto 1 -->
          <input type="number" name="precio[]" min="0" step="0.01" placeholder="Precio (mano de obra)">  <!-- precio para mano de obra -->
        </div>                                                      <!-- cierra la fila -->
      <?php endfor; ?>                                              <!-- fin de las 5 líneas -->

      <button type="submit" class="btn btn-grande">Cargar presupuesto</button>  <!-- botón para enviar el presupuesto -->
    </form>                                                         <!-- cierra el formulario -->
  </div>                                                            <!-- cierra la tarjeta -->
  <?php endif; ?>                                                   <!-- fin del caso de presupuesto -->

  <?php if (!empty($presupuestos)): ?>                              <!-- si hay presupuestos anteriores -->
    <div class="tarjeta">                                           <!-- tarjeta de la lista -->
      <h3>Presupuestos anteriores</h3>                              <!-- título de la lista -->
      <div class="lista">                                           <!-- contenedor de la lista -->
        <?php foreach ($presupuestos as $p): ?>                     <!-- recorre cada presupuesto -->
          <div class="item">                                        <!-- fila del presupuesto -->
            <div>                                                   <!-- bloque de número, total y fecha -->
              <div class="titulo">Presupuesto #<?= (int) $p['id_presupuesto'] ?> · $ <?= number_format($p['total'], 2, ',', '.') ?></div>  <!-- número y total con formato -->
              <div class="detalle"><?= htmlspecialchars($p['fecha_envio']) ?></div>  <!-- fecha de envío escapada -->
            </div>                                                  <!-- cierra el bloque -->
            <?= badge_estado($p['estado']) ?>                       <!-- badge con el estado del presupuesto -->
          </div>                                                    <!-- cierra la fila -->
        <?php endforeach; ?>                                        <!-- fin de los presupuestos -->
      </div>                                                        <!-- cierra la lista -->
    </div>                                                          <!-- cierra la tarjeta -->
  <?php endif; ?>                                                   <!-- fin del caso con presupuestos -->

  <?php if ($presupuestoAprobado): ?>                               <!-- si hay un presupuesto aprobado: muestra el cobro -->
    <div class="tarjeta <?= $presupuestoAprobado['metodo_cobro'] ? '' : 'destacada' ?>">  <!-- tarjeta de cobro; destacada si todavía no se cobró -->
      <h3>Cobro</h3>                                                <!-- título de la tarjeta -->
      <?php if ($presupuestoAprobado['metodo_cobro']): ?>           <!-- si ya tiene método de cobro: ya está pagado -->
        <p>                                                         <!-- párrafo del estado de pago -->
          <span class="badge badge-cerrado">Pagado</span>           <!-- badge de pagado -->
          <span class="detalle">                                    <!-- detalle del método -->
            <?= $presupuestoAprobado['metodo_cobro'] === 'mercadopago' ? 'con Mercado Pago' : 'en el taller (' . htmlspecialchars($presupuestoAprobado['metodo_cobro']) . ')' ?>  <!-- Mercado Pago, o taller con el método escapado -->
          </span>                                                   <!-- cierra el detalle -->
        </p>                                                        <!-- cierra el párrafo -->
      <?php else: ?>                                                <!-- si todavía no se cobró -->
        <p class="detalle">Total a cobrar: <strong>$ <?= number_format($presupuestoAprobado['total'], 2, ',', '.') ?></strong>.  <!-- total a cobrar con formato -->
          Si el cliente paga en el taller, registralo acá. Si paga online, se marca solo.</p>  <!-- aclara cómo se cobra -->
        <form method="POST" action="trabajo?id=<?= (int) $idTrabajo ?>" class="formulario">  <!-- formulario para registrar el pago en el taller -->
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
          <input type="hidden" name="accion" value="pago_presencial">  <!-- acción: pago en el taller -->
          <input type="hidden" name="id_trabajo" value="<?= (int) $idTrabajo ?>">  <!-- id del trabajo escondido -->
          <input type="hidden" name="id_presupuesto" value="<?= (int) $presupuestoAprobado['id_presupuesto'] ?>">  <!-- id del presupuesto a cobrar, escondido -->
          <label class="campo">Forma de pago                        <!-- campo de la forma de pago -->
            <select name="metodo" required>                         <!-- selector del método -->
              <option value="efectivo">Efectivo</option>            <!-- opción: efectivo -->
              <option value="transferencia">Transferencia</option>  <!-- opción: transferencia -->
            </select>                                               <!-- cierra el selector -->
          </label>                                                  <!-- cierra el campo -->
          <div class="completo"><button type="submit" class="btn">Registrar pago en el taller</button></div>  <!-- botón para registrar el pago -->
        </form>                                                     <!-- cierra el formulario -->
      <?php endif; ?>                                               <!-- fin del caso pagado o pendiente -->
    </div>                                                          <!-- cierra la tarjeta de cobro -->
  <?php endif; ?>                                                   <!-- fin del caso con presupuesto aprobado -->

  <?php if (puede_pasar($trabajo['estado'], 'listo')): ?>           <!-- si el trabajo puede pasar a listo: muestra la entrega -->
    <div class="tarjeta destacada">                                 <!-- tarjeta de entrega -->
      <h3>Entrega</h3>                                              <!-- título de la tarjeta -->
      <p class="detalle">El cliente aprobó el presupuesto. Cuando el vehículo esté terminado, marcalo como listo.</p>  <!-- explica el paso -->
      <form method="POST" action="trabajo?id=<?= (int) $idTrabajo ?>">  <!-- formulario para marcar como listo -->
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
        <input type="hidden" name="accion" value="listo">           <!-- acción: listo -->
        <input type="hidden" name="id_trabajo" value="<?= (int) $idTrabajo ?>">  <!-- id del trabajo escondido -->
        <button type="submit" class="btn btn-grande">Marcar como listo</button>  <!-- botón para marcar como listo -->
      </form>                                                       <!-- cierra el formulario -->
    </div>                                                          <!-- cierra la tarjeta -->
  <?php endif; ?>                                                   <!-- fin del caso de entrega -->

  <p><a href="trabajos">← Volver a trabajos</a></p>                 <!-- enlace de vuelta a la lista de trabajos -->
<?php
fin_html();                                                         // cierra el documento HTML
