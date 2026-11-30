<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de login
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/dominio/trabajos.php';                   // incluye las reglas de estados de trabajo
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

requerir_rol('cliente');                                            // solo el cliente puede ver su historial

$pdo = conectar();                                                  // abre la conexión a la base
// Trae los trabajos del cliente con su turno, vehículo y diagnóstico.
// El total aprobado sale de una subconsulta: el último presupuesto aprobado del trabajo (LIMIT 1).
$stmt = $pdo->prepare(
    "SELECT t.id_trabajo, t.estado, tu.fecha_hora, tu.motivo, v.patente, v.modelo,
            d.descripcion AS diagnostico,
            (SELECT p.total FROM presupuestos p
             WHERE p.id_trabajo = t.id_trabajo AND p.estado = 'aprobado'
             ORDER BY p.id_presupuesto DESC LIMIT 1) AS total_aprobado
     FROM trabajos t
     JOIN turnos tu ON tu.id_turno = t.id_turno
     JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
     LEFT JOIN diagnosticos d ON d.id_trabajo = t.id_trabajo
     WHERE v.id_cliente = ?
     ORDER BY tu.fecha_hora DESC"
);                                                                  // cierra la preparación de la consulta
$stmt->execute([(int) $_SESSION['usuario_id']]);                    // ejecuta con el id del cliente logueado
$trabajos = $stmt->fetchAll();                                      // guarda todas las filas en un arreglo

inicio_html('Historial de trabajos');                               // dibuja el inicio de la página con su título
?>
<h1>Historial de trabajos</h1>                                      <!-- título de la página -->

<div class="lista">                                                 <!-- contenedor de la lista de trabajos -->
  <?php if (!$trabajos): ?>                                         <!-- si no hay trabajos -->
    <p class="vacio">Todavía no tenés trabajos registrados.</p>     <!-- mensaje de lista vacía -->
  <?php endif; ?>                                                   <!-- fin del caso vacío -->
  <?php foreach ($trabajos as $t): ?>                               <!-- recorre cada trabajo -->
    <div class="item <?= $t['estado'] === 'listo' ? '' : 'asignado' ?>">  <!-- tarjeta del trabajo; "asignado" si todavía no está listo -->
      <div>                                                         <!-- bloque de textos -->
        <div class="titulo"><?= htmlspecialchars($t['modelo']) ?> · <?= htmlspecialchars($t['patente']) ?></div>  <!-- modelo y patente escapados -->
        <div class="detalle">                                       <!-- fecha del turno y motivo -->
          <?= date('d/m/Y H:i', strtotime($t['fecha_hora'])) ?> · <?= htmlspecialchars($t['motivo']) ?>  <!-- fecha formateada y motivo escapado -->
        </div>                                                      <!-- cierra el detalle -->
        <?php if (!empty($t['diagnostico'])): ?>                    <!-- si hay diagnóstico cargado -->
          <div class="detalle">Diagnóstico: <?= htmlspecialchars($t['diagnostico']) ?></div>  <!-- muestra el diagnóstico escapado -->
        <?php endif; ?>                                             <!-- fin del caso de diagnóstico -->
        <?php if ($t['total_aprobado'] !== null): ?>                <!-- si hay un presupuesto aprobado -->
          <div class="detalle">Total aprobado: $ <?= number_format((float) $t['total_aprobado'], 2, ',', '.') ?></div>  <!-- total con formato argentino -->
        <?php endif; ?>                                             <!-- fin del caso de total -->
      </div>                                                        <!-- cierra el bloque de textos -->
      <div><?= badge_estado($t['estado']) ?></div>                  <!-- badge con el estado del trabajo -->
    </div>                                                          <!-- cierra la tarjeta del trabajo -->
  <?php endforeach; ?>                                              <!-- fin del recorrido -->
</div>                                                              <!-- cierra la lista -->

<?php
fin_html();                                                         // cierra el documento HTML
