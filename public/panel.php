<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de login
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

requerir_login();                                                   // exige sesión iniciada

$nombre = $_SESSION['nombre'];                                      // nombre del usuario logueado
$rol = $_SESSION['rol'];                                            // rol del usuario logueado

// Opciones según el rol: cada una apunta a una vista que se protege sola
// Para el cliente: sin teléfono el taller no lo puede contactar
$sinTelefono = false;                                               // indica si el cliente no cargó teléfono
// Para el cliente: presupuestos aprobados que todavía no están pagados
$pagosPendientes = null;                                            // cantidad de presupuestos aprobados sin pagar
if ($rol === 'cliente') {                                           // si el usuario es cliente
    $stmt = conectar()->prepare('SELECT telefono FROM usuarios WHERE id_usuario = ?');  // prepara la consulta del teléfono
    $stmt->execute([(int) $_SESSION['usuario_id']]);                // ejecuta con el id del cliente
    $sinTelefono = trim((string) $stmt->fetchColumn()) === '';      // verdadero si el teléfono está vacío

    $stmt = conectar()->prepare(                                    // prepara la consulta de pagos pendientes
        "SELECT COUNT(*) FROM presupuestos p
         JOIN trabajos t ON t.id_trabajo = p.id_trabajo
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         WHERE v.id_cliente = ? AND p.estado = 'aprobado'
           AND NOT EXISTS (SELECT 1 FROM pagos pg WHERE pg.id_presupuesto = p.id_presupuesto AND pg.estado = 'aprobado')"
    );                                                              // cuenta presupuestos aprobados sin pago aprobado
    $stmt->execute([(int) $_SESSION['usuario_id']]);                // ejecuta con el id del cliente
    $pagosPendientes = (int) $stmt->fetchColumn();                  // guarda la cantidad como número
}                                                                   // fin del if de cliente

$opciones = [                                                       // menú de opciones agrupado por rol
    'cliente' => [                                                  // opciones del cliente
        ['Pedir turno', 'Reservá el horario para tu vehículo', 'turno_nuevo'],   // título, descripción y destino
        ['Mis presupuestos', 'Revisá y aprobá los presupuestos del taller', 'presupuestos'],  // opción de presupuestos
        ['Mis vehículos', 'Agregá, editá o quitá tus autos y motos', 'vehiculos'],  // opción de vehículos
        ['Historial', 'Todos tus trabajos, con diagnóstico y total', 'historial'],  // opción de historial
        ['Mi perfil', 'Tus datos, teléfono y clave', 'perfil'],     // opción de perfil
    ],                                                              // cierra las opciones del cliente
    'mecanico' => [                                                 // opciones del mecánico
        ['Trabajos', 'Asignate vehículos y cargá diagnósticos y presupuestos', 'trabajos'],  // opción de trabajos
        ['Repuestos del taller', 'Qué hay en stock y avisar si falta algo', 'stock'],  // opción de repuestos
    ],                                                              // cierra las opciones del mecánico
    'admin' => [                                                    // opciones del administrador
        ['Dashboard', 'Caja, trabajos, stock e insights del taller', 'dashboard'],  // opción de dashboard
        ['Stock y proveedores', 'Repuestos, compras, costos, ganancia y proveedores', 'stock'],  // opción de stock
    ],                                                              // cierra las opciones del admin
];                                                                  // cierra el menú de opciones

// Para el mecánico: cuántos repuestos están por debajo del mínimo
$repuestosBajos = null;                                             // cantidad de repuestos con stock bajo
if ($rol === 'mecanico') {                                          // si el usuario es mecánico
    require_once __DIR__ . '/../src/config/database.php';           // vuelve a incluir la conexión (solo una vez)
    $repuestosBajos = (int) conectar()->query('SELECT COUNT(*) FROM repuestos WHERE stock <= stock_minimo')->fetchColumn();  // cuenta los repuestos en o debajo del mínimo
}                                                                   // fin del if de mecánico

inicio_html('Panel');                                               // dibuja el inicio de la página con su título
?>
  <h1>Hola, <?= htmlspecialchars($nombre) ?></h1>                   <!-- saludo con el nombre escapado -->
  <?php if ($sinTelefono): ?>                                       <!-- si falta el teléfono -->
    <a href="perfil" class="alerta alerta-error" style="display:block; text-decoration:none;">  <!-- aviso que lleva al perfil -->
      Cargá tu teléfono en Mi perfil. Es la única forma en que el taller puede avisarte.  <!-- texto del aviso -->
    </a>                                                            <!-- cierra el aviso -->
  <?php endif; ?>                                                   <!-- fin del caso sin teléfono -->
  <?php if ($pagosPendientes > 0): ?>                               <!-- si hay presupuestos sin pagar -->
    <a href="presupuestos" class="alerta alerta-error" style="display:block; text-decoration:none;">  <!-- aviso que lleva a presupuestos -->
      Tenés <?= $pagosPendientes ?> presupuesto<?= $pagosPendientes === 1 ? '' : 's' ?> pendiente<?= $pagosPendientes === 1 ? '' : 's' ?> de pago · Ver presupuestos  <!-- singular o plural según la cantidad -->
    </a>                                                            <!-- cierra el aviso -->
  <?php endif; ?>                                                   <!-- fin del caso de pagos pendientes -->
  <?php if ($repuestosBajos > 0): ?>                                <!-- si hay repuestos con stock bajo -->
    <a href="stock" class="alerta alerta-error" style="display:block; text-decoration:none;">  <!-- aviso que lleva al stock -->
      <?= $repuestosBajos ?> repuesto<?= $repuestosBajos === 1 ? '' : 's' ?> con stock bajo · Ver stock  <!-- singular o plural según la cantidad -->
    </a>                                                            <!-- cierra el aviso -->
  <?php endif; ?>                                                   <!-- fin del caso de stock bajo -->

  <div class="lista">                                               <!-- contenedor de las opciones -->
    <?php foreach ($opciones[$rol] ?? [] as [$titulo, $detalle, $url]): ?>  <!-- recorre las opciones del rol; si no hay, lista vacía -->
      <a class="item" href="<?= htmlspecialchars($url) ?>" style="text-decoration:none; color:inherit;">  <!-- tarjeta que lleva a la vista -->
        <div>                                                       <!-- bloque de textos -->
          <div class="titulo"><?= htmlspecialchars($titulo) ?></div>      <!-- título de la opción escapado -->
          <div class="detalle"><?= htmlspecialchars($detalle) ?></div>    <!-- descripción de la opción escapada -->
        </div>                                                      <!-- cierra el bloque de textos -->
        <span class="flecha" aria-hidden="true">&rarr;</span>       <!-- flecha decorativa, oculta para lectores de pantalla -->
      </a>                                                          <!-- cierra la tarjeta -->
    <?php endforeach; ?>                                            <!-- fin del recorrido -->
  </div>                                                            <!-- cierra la lista -->
<?php
fin_html();                                                         // cierra el documento HTML
