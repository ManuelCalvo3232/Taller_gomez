<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

// Solo el administrador ve el dashboard
requerir_rol('admin');                                              // exige que el usuario sea administrador

$config = require __DIR__ . '/../config/config.php';                // carga la configuración (para la URL de la API)
$pdo = conectar();                                                  // abre la conexión a la base

// Lista de trabajos. $condicion es una constante interna, nunca viene del usuario
function listarTrabajos(PDO $pdo, string $condicion): array         // devuelve los trabajos que cumplen la condición
{                                                                   // inicio de listarTrabajos
    // Une trabajo, turno, vehículo, dueño, mecánico, diagnóstico y presupuesto aprobado; luego filtra con la condición
    return $pdo->query(
        "SELECT t.id_trabajo, t.estado, d.descripcion AS diagnostico,
                v.modelo, v.patente, u.nombre AS dueno,
                m.nombre AS mecanico, p.total AS precio
         FROM trabajos t
         JOIN turnos tu ON tu.id_turno = t.id_turno
         JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
         JOIN usuarios u ON u.id_usuario = v.id_cliente
         LEFT JOIN usuarios m ON m.id_usuario = t.id_mecanico
         LEFT JOIN diagnosticos d ON d.id_trabajo = t.id_trabajo
         LEFT JOIN presupuestos p ON p.id_trabajo = t.id_trabajo AND p.estado = 'aprobado'
         WHERE $condicion
         ORDER BY t.id_trabajo DESC"
    )->fetchAll();                                                  // ejecuta la consulta y devuelve todas las filas
}                                                                   // fin de listarTrabajos

$realizados = listarTrabajos($pdo, "t.estado = 'listo'");           // trabajos terminados
$activos = listarTrabajos($pdo, "t.estado NOT IN ('listo', 'rechazado')");  // trabajos en curso
$stock = $pdo->query("SELECT nombre, stock, precio FROM repuestos ORDER BY stock ASC")->fetchAll();  // repuestos ordenados de menor a mayor stock
// Cobrado: pagos aprobados (Mercado Pago y taller). Pendiente: aprobados sin ningún pago aprobado
$cobrado = $pdo->query("SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE estado = 'aprobado'")->fetchColumn();  // suma de todos los pagos aprobados
$cobradoEnTaller = $pdo->query(                                     // suma de los pagos aprobados que se hicieron en el taller
    "SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE estado = 'aprobado' AND metodo <> 'mercadopago'"
)->fetchColumn();                                                   // toma el valor de la suma
$pendienteCobro = $pdo->query(                                      // suma de presupuestos aprobados que todavía no tienen pago aprobado
    "SELECT COALESCE(SUM(p.total), 0) FROM presupuestos p
     WHERE p.estado = 'aprobado'
       AND NOT EXISTS (SELECT 1 FROM pagos pg WHERE pg.id_presupuesto = p.id_presupuesto AND pg.estado = 'aprobado')"
)->fetchColumn();                                                   // toma el valor de la suma

$stockBajo = count(array_filter($stock, fn($r) => (int) $r['stock'] < 5));  // cuenta los repuestos con menos de 5 unidades

// Tabla de trabajos (se usa para activos y realizados)
function tablaTrabajos(array $filas): void                          // imprime la tabla de trabajos (no devuelve nada)
{                                                                   // inicio de tablaTrabajos
    if (empty($filas)) {                                            // si no hay filas
        echo '<p class="vacio">No hay trabajos.</p>';              // imprime un mensaje de lista vacía
        return;                                                     // corta la función
    }                                                               // fin del if
    echo '<div class="tabla-wrap"><table class="tabla">';          // abre el contenedor y la tabla
    echo '<tr><th>N°</th><th>Estado</th><th>Diagnóstico</th><th>Auto</th><th>Dueño</th><th>Mecánico</th><th class="num">Precio</th></tr>';  // imprime los encabezados
    foreach ($filas as $f) {                                        // recorre cada trabajo
        echo '<tr>';                                                // abre la fila
        echo '<td>#' . (int) $f['id_trabajo'] . '</td>';            // número de trabajo
        echo '<td>' . badge_estado($f['estado']) . '</td>';         // badge del estado
        echo '<td>' . htmlspecialchars($f['diagnostico'] ?? '-') . '</td>';  // diagnóstico escapado, o guion
        echo '<td>' . htmlspecialchars($f['modelo']) . '<br><span class="vacio">' . htmlspecialchars($f['patente']) . '</span></td>';  // modelo y patente
        echo '<td>' . htmlspecialchars($f['dueno']) . '</td>';      // nombre del dueño escapado
        echo '<td>' . htmlspecialchars($f['mecanico'] ?? 'Sin asignar') . '</td>';  // mecánico, o "Sin asignar"
        echo '<td class="num">' . ($f['precio'] !== null ? '$ ' . number_format($f['precio'], 2, ',', '.') : '-') . '</td>';  // precio con formato, o guion
        echo '</tr>';                                               // cierra la fila
    }                                                               // fin del recorrido
    echo '</table></div>';                                          // cierra la tabla y el contenedor
}                                                                   // fin de tablaTrabajos

// Metas que necesita el script: token de la sesión y URL de la API
$extraHead = '<meta name="api-token" content="' . htmlspecialchars($_SESSION['api_token'] ?? '') . '">'  // meta con el token de la sesión
    . '<meta name="api-base" content="' . htmlspecialchars($config['api_url']) . '">';                      // meta con la URL de la API

inicio_html('Dashboard', $extraHead);                               // dibuja el inicio de la página con las metas extra
?>
  <h1>Dashboard</h1>                                                <!-- título de la página -->

  <div class="stats">                                               <!-- fila de tarjetas con números -->
    <div class="stat">                                              <!-- tarjeta de cobrado -->
      <div class="etiqueta">Cobrado</div>                           <!-- etiqueta -->
      <div class="valor">$ <?= number_format($cobrado, 2, ',', '.') ?></div>  <!-- total cobrado con formato -->
      <div class="detalle vacio">En el taller: $ <?= number_format($cobradoEnTaller, 2, ',', '.') ?></div>  <!-- parte cobrada en el taller -->
    </div>                                                          <!-- cierra la tarjeta -->
    <div class="stat">                                              <!-- tarjeta de pendiente -->
      <div class="etiqueta">Pendiente de cobro</div>                <!-- etiqueta -->
      <div class="valor">$ <?= number_format($pendienteCobro, 2, ',', '.') ?></div>  <!-- total pendiente con formato -->
    </div>                                                          <!-- cierra la tarjeta -->
    <div class="stat">                                              <!-- tarjeta de activos -->
      <div class="etiqueta">Trabajos activos</div>                  <!-- etiqueta -->
      <div class="valor"><?= count($activos) ?></div>               <!-- cantidad de trabajos activos -->
    </div>                                                          <!-- cierra la tarjeta -->
    <div class="stat">                                              <!-- tarjeta de realizados -->
      <div class="etiqueta">Trabajos realizados</div>               <!-- etiqueta -->
      <div class="valor"><?= count($realizados) ?></div>            <!-- cantidad de trabajos realizados -->
    </div>                                                          <!-- cierra la tarjeta -->
    <div class="stat">                                              <!-- tarjeta de stock bajo -->
      <div class="etiqueta">Repuestos con stock bajo</div>          <!-- etiqueta -->
      <div class="valor"><?= $stockBajo ?></div>                    <!-- cantidad de repuestos con stock bajo -->
    </div>                                                          <!-- cierra la tarjeta -->
  </div>                                                            <!-- cierra la fila de tarjetas -->

  <h2>Insights</h2>                                                 <!-- sección de gráficos -->
  <div class="tarjeta">                                             <!-- tarjeta contenedora -->
    <div id="insights" class="vacio">Cargando...</div>              <!-- lugar donde JavaScript dibuja los gráficos -->
  </div>                                                            <!-- cierra la tarjeta -->

  <h2>Trabajos activos</h2>                                         <!-- sección de trabajos en curso -->
  <?php tablaTrabajos($activos); ?>                                 <!-- dibuja la tabla de activos -->

  <h2>Trabajos realizados</h2>                                      <!-- sección de trabajos terminados -->
  <?php tablaTrabajos($realizados); ?>                              <!-- dibuja la tabla de realizados -->

  <h2>Stock de repuestos</h2>                                       <!-- sección de stock -->
  <div class="tabla-wrap">                                          <!-- contenedor de la tabla -->
    <table class="tabla">                                           <!-- tabla de stock -->
      <tr><th>Repuesto</th><th class="num">Stock</th><th class="num">Precio</th><th>Estado</th></tr>  <!-- encabezados -->
      <?php foreach ($stock as $r): ?>                              <!-- recorre cada repuesto -->
        <tr>                                                        <!-- fila del repuesto -->
          <td><?= htmlspecialchars($r['nombre']) ?></td>            <!-- nombre escapado -->
          <td class="num"><?= (int) $r['stock'] ?></td>             <!-- stock como número -->
          <td class="num">$ <?= number_format($r['precio'], 2, ',', '.') ?></td>  <!-- precio con formato -->
          <td><?= (int) $r['stock'] < 5 ? '<span class="badge badge-activo">Bajo</span>' : '<span class="badge badge-cerrado">OK</span>' ?></td>  <!-- "Bajo" si tiene menos de 5, si no "OK" -->
        </tr>                                                       <!-- cierra la fila -->
      <?php endforeach; ?>                                          <!-- fin del recorrido -->
    </table>                                                        <!-- cierra la tabla -->
  </div>                                                            <!-- cierra el contenedor -->

  <script>                                                          <!-- script que pide los insights a la API y los dibuja -->
    const API_BASE = document.querySelector('meta[name="api-base"]').content;  // URL de la API leída de la meta
    const token = document.querySelector('meta[name="api-token"]').content;    // token de la sesión leído de la meta
    const contenedor = document.getElementById('insights');         // lugar donde se dibuja todo

    // Crea una barra horizontal proporcional al valor máximo
    function barra(valor, maximo) {                                 // devuelve un elemento con la barra
      const pista = document.createElement('div');                  // contenedor gris de la barra
      pista.style.cssText = 'background:#DADADA; height:10px; border-radius:999px; overflow:hidden; margin:4px 0 14px';  // estilo de la pista
      const relleno = document.createElement('div');                // parte roja que marca el valor
      relleno.style.cssText = 'background:#E63946; height:100%; width:' + (valor / maximo * 100) + '%';  // ancho proporcional al valor
      pista.appendChild(relleno);                                   // mete el relleno dentro de la pista
      return pista;                                                 // devuelve la barra armada
    }                                                               // fin de barra

    fetch(API_BASE + '/api/dashboard/resumen', {                    // pide el resumen a la API
      headers: { Authorization: 'Bearer ' + token },                // envía el token en el encabezado
    })                                                              // cierra la llamada fetch
      .then((r) => {                                                // cuando llega la respuesta
        if (!r.ok) throw new Error('HTTP ' + r.status);             // si el código no es de éxito, lanza error
        return r.json();                                            // convierte la respuesta en objeto
      })                                                            // fin del primer then
      .then((datos) => {                                            // cuando tenemos los datos
        contenedor.textContent = '';                                // vacía el contenedor (saca "Cargando...")
        contenedor.className = '';                                  // quita la clase vacio

        const titulo1 = document.createElement('h3');               // título de la sección de facturación
        titulo1.textContent = 'Facturación por mes';                // texto del título
        contenedor.appendChild(titulo1);                            // lo agrega al contenedor

        if (datos.facturacion_mensual.length === 0) {               // si no hay facturación
          const v = document.createElement('p');                    // párrafo de aviso
          v.className = 'vacio';                                    // estilo de texto vacío
          v.textContent = 'Todavía no hay presupuestos aprobados.'; // texto del aviso
          contenedor.appendChild(v);                                // lo agrega
        }                                                           // fin del if

        const max = Math.max(1, ...datos.facturacion_mensual.map((f) => f.total));  // valor máximo para escalar las barras (mínimo 1)
        datos.facturacion_mensual.forEach((f) => {                  // recorre cada mes
          const fila = document.createElement('div');               // línea con el mes y el total
          fila.textContent = f.mes + ' · $ ' + f.total.toLocaleString('es-AR');  // texto del mes y su total
          contenedor.appendChild(fila);                             // lo agrega
          contenedor.appendChild(barra(f.total, max));              // agrega la barra proporcional
        });                                                         // fin del recorrido de meses

        const titulo2 = document.createElement('h3');               // título de la sección por mecánico
        titulo2.textContent = 'Trabajos realizados por mecánico';   // texto del título
        contenedor.appendChild(titulo2);                            // lo agrega

        const maxTrabajos = Math.max(1, ...datos.trabajos_por_mecanico.map((m) => m.trabajos));  // máximo de trabajos para escalar (mínimo 1)
        datos.trabajos_por_mecanico.forEach((m) => {                // recorre cada mecánico
          const fila = document.createElement('div');               // línea con el nombre y la cantidad
          fila.textContent = m.nombre + ': ' + m.trabajos;          // texto con nombre y cantidad
          contenedor.appendChild(fila);                             // lo agrega
          contenedor.appendChild(barra(m.trabajos, maxTrabajos));   // agrega la barra proporcional
        });                                                         // fin del recorrido de mecánicos
      })                                                            // fin del segundo then
      .catch(() => {                                                // si algo falló en la llamada o el dibujo
        contenedor.textContent = 'No se pudieron cargar los insights. Revisá que la API esté corriendo.';  // muestra un aviso
      });                                                           // fin del catch
  </script>                                                         <!-- cierra el script -->

<?php
link_panel();                                                       // dibuja el enlace de vuelta al panel
fin_html();                                                         // cierra el documento HTML
