<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/dominio/vehiculos.php';                  // incluye la validación y el catálogo de vehículos
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página
require __DIR__ . '/../src/views/campos_vehiculo.php';              // incluye los campos del formulario de vehículo

requerir_rol('cliente');                                            // solo el cliente gestiona sus vehículos

$pdo = conectar();                                                  // abre la conexión a la base
$idUsuario = (int) $_SESSION['usuario_id'];                         // id del cliente logueado, como número
$errores = [];                                                      // lista de errores, vacía al principio
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay

// Trae un vehículo solo si pertenece al cliente logueado
function vehiculo_propio(PDO $pdo, int $id, int $idUsuario): ?array  // devuelve el vehículo o nulo si no es del usuario
{                                                                   // inicio de vehiculo_propio
    $stmt = $pdo->prepare('SELECT * FROM vehiculos WHERE id_vehiculo = ? AND id_cliente = ?');  // busca el vehículo filtrando por dueño
    $stmt->execute([$id, $idUsuario]);                              // ejecuta con el id del vehículo y del usuario
    return $stmt->fetch() ?: null;                                  // devuelve la fila, o nulo si no existe
}                                                                   // fin de vehiculo_propio

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió un formulario
    csrf_verificar();                                               // valida el token CSRF
    $accion = $_POST['accion'] ?? '';                               // qué acción pidió: "eliminar" o "guardar"
    $idPost = (int) ($_POST['id_vehiculo'] ?? 0);                   // id del vehículo enviado, 0 si es un alta

    if ($accion === 'eliminar') {                                   // si pidió eliminar
        if ($idPost === 0 || vehiculo_propio($pdo, $idPost, $idUsuario) === null) {  // si no hay id o el vehículo no es suyo
            $errores[] = 'Vehículo no encontrado.';                 // agrega el error
        } else {                                                    // si el vehículo es suyo
            try {                                                   // intenta borrarlo y captura errores
                $pdo->prepare('DELETE FROM vehiculos WHERE id_vehiculo = ? AND id_cliente = ?')  // prepara el borrado filtrando por dueño
                    ->execute([$idPost, $idUsuario]);               // ejecuta el borrado
                flash_set('Vehículo eliminado.');                   // guarda el aviso de éxito
                header('Location: vehiculos');                      // redirige a la lista
                exit;                                               // corta la ejecución
            } catch (PDOException $e) {                             // si falló el borrado
                if ($e->getCode() === '23000') {                    // código 23000: el vehículo tiene turnos asociados
                    $errores[] = 'No podés eliminar un vehículo que tiene turnos. Podés editarlo.';  // explica el motivo
                } else {                                            // cualquier otro error
                    error_log('vehiculos eliminar: ' . $e->getMessage());  // registra el error técnico
                    $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
                }                                                   // fin del if de código
            }                                                       // fin del try/catch
        }                                                           // fin del if de propiedad
    }                                                               // fin del if de eliminar

    if ($accion === 'guardar') {                                    // si pidió guardar (alta o edición)
        [$errores, $datos] = validar_vehiculo($pdo, $_POST);        // valida los datos y guarda los errores y los datos limpios

        if (!$errores) {                                            // si no hay errores de validación
            try {                                                   // intenta guardar y captura errores
                $columnas = [$datos['tipo'], $datos['patente'], $datos['id_marca'], $datos['id_modelo'],  // arma la lista de valores en el orden de las columnas
                    $datos['marca_otra'], $datos['modelo_otro'], $datos['modelo'], $datos['anio'],
                    $datos['kilometros'], $datos['cilindrada']];   // fin de la lista de valores del vehículo

                if ($idPost > 0) {                                  // si hay id, es una edición
                    if (vehiculo_propio($pdo, $idPost, $idUsuario) === null) {  // si el vehículo no es del usuario
                        throw new DomainException('Vehículo no encontrado.');  // lanza error de negocio
                    }                                               // fin del if de propiedad
                    $pdo->prepare(                                  // prepara el UPDATE del vehículo
                        'UPDATE vehiculos SET tipo = ?, patente = ?, id_marca = ?, id_modelo = ?, marca_otra = ?,
                            modelo_otro = ?, modelo = ?, anio = ?, kilometros = ?, cilindrada = ?
                         WHERE id_vehiculo = ? AND id_cliente = ?'  // actualiza solo si el vehículo es del usuario
                    )->execute([...$columnas, $idPost, $idUsuario]);  // ejecuta con los valores y los ids
                    flash_set('Vehículo actualizado.');             // guarda el aviso de éxito
                } else {                                            // si no hay id, es un alta
                    $pdo->prepare(                                  // prepara el INSERT del vehículo
                        'INSERT INTO vehiculos (id_cliente, tipo, patente, id_marca, id_modelo, marca_otra,
                            modelo_otro, modelo, anio, kilometros, cilindrada)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'  // inserta con el dueño primero y después los datos
                    )->execute([$idUsuario, ...$columnas]);         // ejecuta con el id del usuario y los valores
                    flash_set('Vehículo agregado.');                // guarda el aviso de éxito
                }                                                   // fin del if de edición o alta
                header('Location: vehiculos');                      // redirige a la lista
                exit;                                               // corta la ejecución
            } catch (DomainException $e) {                          // si fue un error de negocio
                $errores[] = $e->getMessage();                      // agrega el mensaje
            } catch (PDOException $e) {                             // si falló la base
                if ($e->getCode() === '23000') {                    // código 23000: patente repetida
                    $errores[] = 'Esa patente ya está registrada en el taller.';  // explica el motivo
                } else {                                            // cualquier otro error
                    error_log('vehiculos guardar: ' . $e->getMessage());  // registra el error técnico
                    $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
                }                                                   // fin del if de código
            }                                                       // fin del try/catch
        }                                                           // fin del if de errores
    }                                                               // fin del if de guardar
}                                                                   // fin del if de POST

// Qué vehículo se está editando (GET para cargarlo, POST para mantenerlo si hubo error)
$idEdicion = $_SERVER['REQUEST_METHOD'] === 'POST'                  // si es POST toma el id enviado, si es GET toma el de la URL
    ? (int) ($_POST['id_vehiculo'] ?? 0)                            // id enviado en el formulario
    : (int) ($_GET['id'] ?? 0);                                     // id de la URL

$valores = [                                                        // valores del formulario, vacíos por defecto
    'tipo' => 'auto', 'patente' => '', 'marca_id' => '', 'marca_otra' => '', 'modelo_id' => '',  // tipo auto por defecto y campos vacíos
    'modelo_otro' => '', 'anio' => '', 'kilometros' => '', 'cilindrada' => '',                     // resto de campos vacíos
];                                                                  // cierra los valores iniciales

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si es POST, conserva lo que escribió el usuario
    foreach (array_keys($valores) as $campo) {                      // recorre cada campo del formulario
        $valores[$campo] = trim((string) ($_POST[$campo] ?? ''));   // guarda el valor enviado sin espacios sobrantes
    }                                                               // fin del recorrido
} elseif ($idEdicion > 0) {                                         // si es GET con id, carga el vehículo para editar
    $actual = vehiculo_propio($pdo, $idEdicion, $idUsuario);        // busca el vehículo si es del usuario
    if ($actual === null) {                                         // si no existe o no es suyo
        $errores[] = 'Vehículo no encontrado.';                     // agrega el error
        $idEdicion = 0;                                             // vuelve al modo de alta
    } else {                                                        // si lo encontró
        $valores = valores_formulario_vehiculo($actual);            // convierte la fila en valores para el formulario
    }                                                               // fin del if de encontrado
}                                                                   // fin del if de POST o GET

$stmt = $pdo->prepare('SELECT * FROM vehiculos WHERE id_cliente = ? ORDER BY id_vehiculo');  // prepara la consulta de los vehículos del usuario
$stmt->execute([$idUsuario]);                                       // ejecuta con el id del usuario
$misVehiculos = $stmt->fetchAll();                                  // guarda la lista de vehículos

$anioMax = (int) date('Y') + 1;                                     // año máximo permitido: el próximo año
$catalogo = catalogo_vehiculos($pdo);                               // arma el catálogo de marcas y modelos para el formulario

inicio_html('Mis vehículos');                                       // dibuja el inicio de la página con su título
?>
<h1>Mis vehículos</h1>                                              <!-- título de la página -->
<?php mostrar_mensajes($mensaje, $errores); ?>                      <!-- muestra mensajes de éxito y error -->

<div class="lista">                                                 <!-- lista de vehículos del usuario -->
  <?php if (!$misVehiculos): ?>                                     <!-- si no tiene vehículos -->
    <p class="vacio">Todavía no tenés vehículos cargados.</p>       <!-- mensaje de lista vacía -->
  <?php endif; ?>                                                   <!-- fin del caso vacío -->
  <?php foreach ($misVehiculos as $vehiculo): ?>                    <!-- recorre cada vehículo -->
    <div class="item <?= $idEdicion === (int) $vehiculo['id_vehiculo'] ? 'asignado' : '' ?>">  <!-- tarjeta; resaltada si es el que se está editando -->
      <div>                                                         <!-- bloque de textos -->
        <div class="titulo"><?= htmlspecialchars($vehiculo['modelo']) ?>    <!-- modelo del vehículo -->
          <span class="badge badge-cerrado"><?= htmlspecialchars($vehiculo['tipo']) ?></span></div>  <!-- tipo: auto o moto -->
        <div class="detalle">                                       <!-- datos técnicos -->
          Patente <?= htmlspecialchars($vehiculo['patente']) ?> · Año <?= (int) $vehiculo['anio'] ?>  <!-- patente y año -->
          · <?= number_format((int) $vehiculo['kilometros'], 0, ',', '.') ?> km                      <!-- kilómetros con separador de miles -->
          <?= $vehiculo['cilindrada'] ? ' · ' . (int) $vehiculo['cilindrada'] . ' cc' : '' ?>        <!-- cilindrada solo si tiene -->
        </div>                                                      <!-- cierra los datos técnicos -->
      </div>                                                        <!-- cierra el bloque de textos -->
      <div class="acciones">                                        <!-- botones de la tarjeta -->
        <a class="btn btn-outline" href="vehiculos?id=<?= (int) $vehiculo['id_vehiculo'] ?>">Editar</a>  <!-- enlace para editar -->
        <form method="POST" action="vehiculos" onsubmit="return confirm('¿Eliminar este vehículo?');">  <!-- formulario de borrado con confirmación -->
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
          <input type="hidden" name="accion" value="eliminar">      <!-- acción de borrado -->
          <input type="hidden" name="id_vehiculo" value="<?= (int) $vehiculo['id_vehiculo'] ?>">  <!-- id del vehículo a borrar -->
          <button type="submit" class="btn btn-outline">Eliminar</button>  <!-- botón para borrar -->
        </form>                                                     <!-- cierra el formulario de borrado -->
      </div>                                                        <!-- cierra los botones -->
    </div>                                                          <!-- cierra la tarjeta -->
  <?php endforeach; ?>                                              <!-- fin del recorrido -->
</div>                                                              <!-- cierra la lista -->

<section class="tarjeta" style="margin-top:24px">                   <!-- tarjeta del formulario de alta o edición -->
  <h2><?= $idEdicion > 0 ? 'Editar vehículo' : 'Agregar vehículo' ?></h2>  <!-- título según la acción -->

  <form method="post" action="vehiculos" id="form-vehiculo" class="formulario" novalidate>  <!-- formulario; sin validación nativa, la hace el servidor -->
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
    <input type="hidden" name="accion" value="guardar">             <!-- acción de guardar -->
    <input type="hidden" name="id_vehiculo" value="<?= $idEdicion ?>">  <!-- id del vehículo en edición, 0 si es alta -->

    <?php campos_vehiculo($anioMax); ?>                             <!-- dibuja los campos del vehículo -->

    <div class="completo" style="display:flex; gap:12px; flex-wrap:wrap;">  <!-- botones en fila -->
      <button type="submit" class="btn btn-grande"><?= $idEdicion > 0 ? 'Guardar cambios' : 'Agregar vehículo' ?></button>  <!-- texto según la acción -->
      <?php if ($idEdicion > 0): ?>                                 <!-- si está editando -->
        <a class="btn btn-outline" href="vehiculos">Cancelar</a>    <!-- enlace para salir de la edición -->
      <?php endif; ?>                                               <!-- fin del caso de edición -->
    </div>                                                          <!-- cierra los botones -->
  </form>                                                           <!-- cierra el formulario -->
</section>                                                          <!-- cierra la tarjeta -->

<script type="application/json" id="catalogo"><?= json_encode($catalogo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>  <!-- catálogo en JSON, escapado para ir dentro del script -->
<script type="application/json" id="inicial"><?= json_encode($valores, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>    <!-- valores iniciales del formulario en JSON -->
<script src="assets/vehiculo.js"></script>                          <!-- script que arma las listas de marca y modelo -->
<script>                                                            <!-- arranca el formulario con los datos -->
    Vehiculo.iniciar(                                               // llama a la función del script anterior
        document.getElementById('form-vehiculo'),                   // formulario a controlar
        JSON.parse(document.getElementById('catalogo').textContent),  // lee el catálogo desde el JSON
        JSON.parse(document.getElementById('inicial').textContent)  // lee los valores iniciales desde el JSON
    );                                                              // fin de la llamada
</script>
<?php
fin_html();                                                         // cierra el documento HTML
