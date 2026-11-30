<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página
require __DIR__ . '/../src/dominio/trabajos.php';                   // incluye las reglas de estados de trabajo

// Solo mecánicos ven esta página
requerir_rol('mecanico');                                           // exige que el usuario sea mecánico

$idMecanico = (int) $_SESSION['usuario_id'];                        // id del mecánico logueado, como número
$errores = [];                                                      // lista de errores, vacía al principio
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se pidió asignarse un trabajo
    csrf_verificar();                                               // valida el token CSRF

    $idTrabajo = filter_var($_POST['id_trabajo'] ?? '', FILTER_VALIDATE_INT);  // valida que el id del trabajo sea entero
    if ($idTrabajo === false) {                                     // si el id no es válido
        $errores[] = 'Trabajo inválido.';                           // agrega el error
    } else {                                                        // si el id es válido
        try {                                                       // intenta la asignación y captura errores
            $pdo = conectar();                                      // abre la conexión a la base

            // "id_mecanico IS NULL" evita que dos mecánicos tomen el mismo trabajo.
            // La transición recibido -> en_diagnostico sale del mapa de estados
            $stmt = $pdo->prepare(                                  // prepara la asignación condicional
                "UPDATE trabajos
                 SET id_mecanico = ?, estado = ?
                 WHERE id_trabajo = ? AND id_mecanico IS NULL AND estado = ?"
            );                                                      // cierra la preparación
            $stmt->execute([$idMecanico, 'en_diagnostico', $idTrabajo, 'recibido']);  // asigna el mecánico y pasa a en diagnóstico, solo si estaba libre y recibido

            if ($stmt->rowCount() === 1) {                          // si se actualizó una fila, la asignación funcionó
                $mensaje = 'Trabajo asignado. Ya podés cargar el diagnóstico.';  // prepara el mensaje de éxito
            } else {                                                // si no se actualizó nada
                $errores[] = 'Ese trabajo ya fue tomado por otro mecánico o ya no está disponible.';  // otro mecánico llegó primero
            }                                                       // fin del if de filas
        } catch (PDOException $e) {                                 // si falló la base de datos
            $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
            error_log($e->getMessage());                            // registra el error técnico
        }                                                           // fin del try/catch
    }                                                               // fin del if de id válido

    // PRG: si todo salió bien, redirigir para que recargar no repita la acción
    if ($mensaje !== '' && empty($errores)) {                       // si hubo éxito y no hay errores
        flash_set($mensaje);                                        // guarda el mensaje para mostrarlo después de redirigir
        header('Location: trabajos');                               // redirige a la misma página con GET
        exit;                                                       // corta la ejecución
    }                                                               // fin del if de éxito
}                                                                   // fin del if de POST

// Trabajos activos: los que no están asignados y los que son míos
try {                                                               // intenta cargar la lista y captura errores
    $pdo = conectar();                                              // abre la conexión a la base
    $stmt = $pdo->prepare(                                          // prepara la consulta de trabajos activos
        "SELECT t.id_trabajo, t.estado, t.id_mecanico,
                tu.fecha_hora, tu.motivo,
                v.patente, v.modelo, v.anio, v.kilometros,
                u.nombre AS cliente, u.telefono
         FROM trabajos t
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         JOIN usuarios u ON u.id_usuario = v.id_cliente
         WHERE t.estado NOT IN ('listo', 'rechazado')
           AND (t.id_mecanico IS NULL OR t.id_mecanico = ?)
         ORDER BY tu.fecha_hora"
    );                                                              // trae los trabajos sin asignar y los del mecánico, ordenados por turno
    $stmt->execute([$idMecanico]);                                  // ejecuta con el id del mecánico logueado
    $trabajos = $stmt->fetchAll();                                  // guarda todas las filas
} catch (PDOException $e) {                                         // si falló la carga
    $trabajos = [];                                                 // deja la lista vacía
    $errores[] = 'No se pudieron cargar los trabajos.';             // agrega el error para mostrarlo
    error_log($e->getMessage());                                    // registra el error técnico
}                                                                   // fin del try/catch

$sinAsignar = array_filter($trabajos, fn($t) => $t['id_mecanico'] === null);  // separa los trabajos sin mecánico asignado
$misTrabajos = array_filter($trabajos, fn($t) => $t['id_mecanico'] !== null); // separa los trabajos que tienen mecánico (los míos, por la consulta)

inicio_html('Trabajos');                                            // dibuja el inicio de la página con su título
?>
  <h1>Trabajos</h1>                                                 <!-- título de la página -->
  <?php mostrar_mensajes($mensaje, $errores); ?>                    <!-- muestra mensajes de éxito y error -->

  <h2>Sin asignar</h2>                                              <!-- sección de trabajos libres -->
  <?php if (empty($sinAsignar)): ?>                                 <!-- si no hay trabajos libres -->
    <p class="vacio">No hay trabajos sin asignar.</p>               <!-- mensaje de lista vacía -->
  <?php endif; ?>                                                   <!-- fin del caso vacío -->
  <div class="lista">                                               <!-- lista de trabajos libres -->
    <?php foreach ($sinAsignar as $t): ?>                           <!-- recorre cada trabajo libre -->
      <div class="item">                                            <!-- tarjeta del trabajo -->
        <div>                                                       <!-- bloque de textos -->
          <div class="titulo">#<?= (int) $t['id_trabajo'] ?> · <?= htmlspecialchars($t['modelo']) ?> (<?= (int) $t['anio'] ?>) · <?= htmlspecialchars($t['patente']) ?></div>  <!-- número, modelo, año y patente -->
          <div class="detalle">                                     <!-- detalles del trabajo -->
            Motivo: <?= htmlspecialchars($t['motivo']) ?> · <?= (int) $t['kilometros'] ?> km<br>  <!-- motivo y kilometraje -->
            Dueño: <?= htmlspecialchars($t['cliente']) ?> · Tel: <?= htmlspecialchars($t['telefono'] ?? '-') ?><br>  <!-- cliente y teléfono, o guion si no tiene -->
            Turno: <?= htmlspecialchars($t['fecha_hora']) ?>        <!-- fecha y hora del turno -->
          </div>                                                    <!-- cierra los detalles -->
        </div>                                                      <!-- cierra el bloque de textos -->
        <form method="POST" action="trabajos">                      <!-- formulario para asignarse el trabajo -->
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
          <input type="hidden" name="id_trabajo" value="<?= (int) $t['id_trabajo'] ?>">    <!-- id del trabajo escondido -->
          <button type="submit" class="btn">Asignarme</button>      <!-- botón para asignarse el trabajo -->
        </form>                                                     <!-- cierra el formulario -->
      </div>                                                        <!-- cierra la tarjeta -->
    <?php endforeach; ?>                                            <!-- fin del recorrido de libres -->
  </div>                                                            <!-- cierra la lista de libres -->

  <h2>Mis trabajos</h2>                                             <!-- sección de trabajos asignados al mecánico -->
  <?php if (empty($misTrabajos)): ?>                                <!-- si no tiene trabajos asignados -->
    <p class="vacio">No tenés trabajos asignados.</p>               <!-- mensaje de lista vacía -->
  <?php endif; ?>                                                   <!-- fin del caso vacío -->
  <div class="lista">                                               <!-- lista de trabajos propios -->
    <?php foreach ($misTrabajos as $t): ?>                          <!-- recorre cada trabajo propio -->
      <div class="item asignado">                                   <!-- tarjeta marcada como asignada -->
        <div>                                                       <!-- bloque de textos -->
          <div class="titulo">#<?= (int) $t['id_trabajo'] ?> · <?= htmlspecialchars($t['modelo']) ?> · <?= htmlspecialchars($t['patente']) ?></div>  <!-- número, modelo y patente -->
          <div class="detalle">Dueño: <?= htmlspecialchars($t['cliente']) ?></div>  <!-- nombre del cliente -->
          <div style="margin-top:6px"><?= badge_estado($t['estado']) ?></div>       <!-- badge con el estado -->
        </div>                                                      <!-- cierra el bloque de textos -->
        <a class="btn btn-outline" href="trabajo?id=<?= (int) $t['id_trabajo'] ?>">Ver trabajo</a>  <!-- enlace al detalle del trabajo -->
      </div>                                                        <!-- cierra la tarjeta -->
    <?php endforeach; ?>                                            <!-- fin del recorrido de propios -->
  </div>                                                            <!-- cierra la lista de propios -->

<?php
link_panel();                                                       // dibuja el enlace de vuelta al panel
fin_html();                                                         // cierra el documento HTML
