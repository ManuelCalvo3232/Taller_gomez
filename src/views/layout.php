<?php                                                                 // abre el bloque de código PHP

// Inicio de página HTML común a todas las vistas.
// $extraHead permite agregar metas o scripts específicos de una página.
function inicio_html(string $titulo, string $extraHead = ''): void  // dibuja el inicio del documento HTML (no devuelve nada)
{                                                                   // inicio de inicio_html
    $logueado = isset($_SESSION['usuario_id']);                     // true si hay un usuario logueado
    $rol = $_SESSION['rol'] ?? null;                                // rol del usuario logueado, o null si no hay
    ?>
<!DOCTYPE html>                                                     <!-- declaración de documento HTML5 -->
<html lang="es">                                                    <!-- raíz del documento, en español -->
<head>                                                              <!-- cabecera con metadatos -->
  <meta charset="UTF-8">                                            <!-- codificación UTF-8 para acentos -->
  <meta name="viewport" content="width=device-width, initial-scale=1.0">  <!-- ajusta la página al ancho del celular -->
  <title><?= htmlspecialchars($titulo) ?> · Taller Gómez</title>    <!-- título de la pestaña: la página más el nombre del taller -->
  <link rel="stylesheet" href="assets/app.css">                     <!-- hoja de estilos general -->
  <?= $extraHead ?>                                                 <!-- metas o scripts extra que mande cada página -->
</head>                                                             <!-- cierra la cabecera -->
<body>                                                              <!-- inicio del contenido visible -->
  <header class="barra">                                            <!-- barra superior -->
    <a class="marca" href="<?= $logueado ? 'panel' : 'login' ?>">TALLER GÓMEZ</a>  <!-- logo: lleva al panel si hay sesión, si no al login -->

    <?php if ($logueado): ?>                                        <!-- si hay usuario logueado, muestra el menú -->
      <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="menu-principal" aria-label="Abrir menú">  <!-- botón hamburguesa para celular -->
        <span></span><span></span><span></span>                     <!-- las tres líneas del ícono -->
      </button>                                                     <!-- cierra el botón hamburguesa -->
      <nav class="menu" id="menu-principal">                        <!-- menú de navegación -->
        <a href="panel">Inicio</a>                                  <!-- enlace común a todos los roles -->
        <?php if ($rol === 'cliente'): ?>                           <!-- opciones para el cliente -->
          <a href="turno_nuevo">Pedir turno</a>                     <!-- enlace para pedir un turno -->
          <a href="presupuestos">Presupuestos</a>                   <!-- enlace a sus presupuestos -->
          <a href="vehiculos">Vehículos</a>                         <!-- enlace a sus vehículos -->
          <a href="historial">Historial</a>                         <!-- enlace a su historial -->
          <a href="perfil">Mi perfil</a>                            <!-- enlace a su perfil -->
        <?php elseif ($rol === 'mecanico'): ?>                      <!-- opciones para el mecánico -->
          <a href="trabajos">Trabajos</a>                           <!-- enlace a los trabajos asignados -->
          <a href="stock">Repuestos</a>                             <!-- enlace al stock de repuestos -->
        <?php elseif ($rol === 'admin'): ?>                         <!-- opciones para el administrador -->
          <a href="dashboard">Dashboard</a>                         <!-- enlace al dashboard -->
          <a href="stock">Stock</a>                                 <!-- enlace al stock -->
        <?php endif; ?>                                             <!-- fin de las opciones por rol -->
      </nav>                                                        <!-- cierra el menú -->

      <form method="POST" action="logout" class="salir">            <!-- formulario para cerrar sesión, por POST -->
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF para validar el pedido -->
        <button type="submit" class="btn-link">Salir</button>       <!-- botón que envía el formulario -->
      </form>                                                       <!-- cierra el formulario de salida -->
    <?php endif; ?>                                                 <!-- fin del bloque de usuario logueado -->
  </header>                                                         <!-- cierra la barra superior -->
  <script>                                                          <!-- script del menú para celular -->
    // Menú para teléfonos: abre y cierra la lista de opciones
    document.querySelectorAll('.menu-toggle').forEach((boton) => {  // busca los botones hamburguesa y recorre cada uno
      boton.addEventListener('click', () => {                       // al hacer clic en el botón
        const barra = boton.closest('.barra');                      // busca la barra contenedora
        const abierta = barra.classList.toggle('abierta');          // agrega o quita la clase abierta y guarda si quedó abierta
        boton.setAttribute('aria-expanded', String(abierta));       // avisa a los lectores de pantalla si el menú está abierto
        boton.setAttribute('aria-label', abierta ? 'Cerrar menú' : 'Abrir menú');  // cambia el texto accesible del botón
      });                                                           // fin del listener de clic
    });                                                             // fin del recorrido de botones
  </script>                                                         <!-- cierra el script -->

  <main class="contenedor">                                         <!-- área principal de contenido -->
    <?php
}                                                                   // fin de inicio_html

function fin_html(): void                                           // cierra el documento HTML (no devuelve nada)
{                                                                   // inicio de fin_html
    ?>
  </main>                                                           <!-- cierra el área principal -->
</body>                                                             <!-- cierra el cuerpo -->
</html>                                                             <!-- cierra el documento -->
    <?php
}                                                                   // fin de fin_html

// Muestra el mensaje de éxito (si hay) y la lista de errores
function mostrar_mensajes(string $mensaje, array $errores): void    // imprime los mensajes de éxito y error (no devuelve nada)
{                                                                   // inicio de mostrar_mensajes
    if ($mensaje !== '') {                                          // si hay un mensaje de éxito
        echo '<div class="alerta alerta-ok">' . htmlspecialchars($mensaje) . '</div>';  // lo muestra en una alerta verde, escapado
    }                                                               // fin del if
    foreach ($errores as $error) {                                  // recorre cada error
        echo '<div class="alerta alerta-error">' . htmlspecialchars($error) . '</div>';  // muestra cada error en una alerta roja, escapado
    }                                                               // fin del recorrido
}                                                                   // fin de mostrar_mensajes

// Enlace de vuelta al panel
function link_panel(): void                                         // imprime un enlace para volver al panel
{                                                                   // inicio de link_panel
    echo '<p><a href="panel">← Volver al panel</a></p>';            // imprime el párrafo con el enlace
}                                                                   // fin de link_panel

// Badge con color según el estado del trabajo:
// gris = pendiente, rojo = en curso, blanco con borde = terminado, negro con rojo = rechazado
function badge_estado(string $estado): string                       // devuelve el HTML del badge del estado
{                                                                   // inicio de badge_estado
    $clase = match ($estado) {                                      // elige la clase CSS según el estado
        'recibido' => 'badge-pendiente',                            // recibido: gris
        'listo' => 'badge-cerrado',                                 // listo: blanco con borde
        'rechazado' => 'badge-rechazado',                           // rechazado: negro con rojo
        default => 'badge-activo',                                  // cualquier otro estado en curso: rojo
    };                                                              // cierra la elección de clase
    $texto = str_replace('_', ' ', $estado);                        // reemplaza guiones bajos por espacios para mostrarlo
    return '<span class="badge ' . $clase . '">' . htmlspecialchars($texto) . '</span>';  // devuelve el badge escapado
}                                                                   // fin de badge_estado
