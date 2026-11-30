<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de login
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

requerir_login();                                                   // exige sesión iniciada; si no, redirige al login

// Mercado Pago devuelve al cliente acá. El estado que se muestra sale de la base,
// que se actualiza con el webhook, no de lo que dice la URL.
$idPago = filter_var($_GET['external_reference'] ?? '', FILTER_VALIDATE_INT);  // toma el id del pago de la URL y valida que sea entero
$estado = null;                                                     // estado del pago, nulo hasta leerlo de la base

if ($idPago) {                                                      // si el id es válido
    $pdo = conectar();                                              // abre la conexión a la base
    $stmt = $pdo->prepare(                                          // prepara la consulta del estado del pago
        "SELECT pg.estado FROM pagos pg
         JOIN presupuestos p ON p.id_presupuesto = pg.id_presupuesto
         JOIN trabajos t ON t.id_trabajo = p.id_trabajo
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         WHERE pg.id_pago = ? AND v.id_cliente = ?"
    );                                                              // cierra la preparación: solo pagos del cliente logueado
    $stmt->execute([$idPago, (int) $_SESSION['usuario_id']]);       // ejecuta con el id del pago y el cliente logueado
    $estado = $stmt->fetchColumn() ?: null;                         // toma el estado, o nulo si no hay fila o está vacío
}                                                                   // fin del if

inicio_html('Resultado del pago');                                  // dibuja el inicio de la página con su título
?>
  <section class="tarjeta destacada">                               <!-- tarjeta con el resultado del pago -->
    <?php if ($estado === 'aprobado'): ?>                           <!-- si el pago fue aprobado -->
      <h1>¡Pago acreditado!</h1>                                    <!-- título de éxito -->
      <p>Gracias. El taller ya tiene registrado tu pago.</p>        <!-- mensaje de agradecimiento -->
    <?php elseif ($estado === 'rechazado'): ?>                      <!-- si el pago fue rechazado -->
      <h1>El pago no se completó</h1>                               <!-- título de error -->
      <p>Podés intentarlo de nuevo desde tus presupuestos.</p>      <!-- sugerencia para reintentar -->
    <?php elseif ($estado === 'pendiente'): ?>                      <!-- si el pago sigue pendiente -->
      <h1>Pago en proceso</h1>                                      <!-- título de espera -->
      <p>Mercado Pago todavía no confirmó el pago. Revisá tus presupuestos en unos minutos.</p>  <!-- aviso de espera -->
    <?php else: ?>                                                  <!-- si no se encontró el pago -->
      <h1>No encontramos ese pago</h1>                              <!-- título de no encontrado -->
      <p>Revisá tus presupuestos para ver el estado.</p>            <!-- sugerencia para revisar -->
    <?php endif; ?>                                                 <!-- fin de los casos de estado -->
    <p><a href="presupuestos">Ir a mis presupuestos</a></p>         <!-- enlace a la lista de presupuestos -->
  </section>                                                        <!-- cierra la tarjeta -->
<?php
fin_html();                                                         // cierra el documento HTML
