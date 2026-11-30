<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/dominio/stock.php';                      // incluye las reglas de movimientos de stock
require __DIR__ . '/../src/integraciones/brevo.php';                // incluye el envío de mails con Brevo
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

requerir_rol('admin', 'mecanico');                                  // admin y mecánico pueden entrar a esta página

$esAdmin = $_SESSION['rol'] === 'admin';                            // verdadero si el usuario es administrador

$pdo = conectar();                                                  // abre la conexión a la base
$idUsuario = (int) $_SESSION['usuario_id'];                         // id del usuario logueado, como número
$errores = [];                                                      // lista de errores, vacía al principio
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay

// Mail con los repuestos que están por debajo del mínimo
function html_alerta_stock(array $bajos, string $quien): string     // arma el HTML del mail de alerta de stock
{                                                                   // inicio de la función
    $celda = 'padding:8px;border-bottom:1px solid #EDEDED;';        // estilo común de las celdas de la tabla del mail
    $filas = '';                                                    // filas de la tabla, vacías al principio
    foreach ($bajos as $r) {                                        // recorre cada repuesto bajo
        $filas .= '<tr>'                                            // empieza una fila nueva
            . '<td style="' . $celda . '">' . htmlspecialchars($r['nombre']) . '</td>'  // celda con el nombre escapado
            . '<td style="' . $celda . '">' . htmlspecialchars($r['marca_vehiculo'] ?? '—') . '</td>'  // celda con la marca, o guion
            . '<td style="' . $celda . 'text-align:right;">' . (int) $r['stock'] . '</td>'  // celda con el stock actual
            . '<td style="' . $celda . 'text-align:right;">' . (int) $r['stock_minimo'] . '</td>'  // celda con el stock mínimo
            . '</tr>';                                              // cierra la fila
    }                                                               // fin del recorrido

    return '<div style="font-family:Inter,Arial,sans-serif;max-width:560px;margin:0 auto;background:#F2F2F2;padding:24px;">'  // devuelve el HTML: contenedor externo
        . '<div style="background:#171717;color:#FFFFFF;padding:16px 20px;border-left:4px solid #E63946;font-weight:800;letter-spacing:.08em;">TALLER GÓMEZ</div>'  // encabezado con el nombre del taller
        . '<div style="background:#FFFFFF;padding:24px 20px;color:#171717;">'  // bloque blanco del contenido
        . '<h2 style="margin:0 0 12px;">Alerta de stock bajo</h2>'  // título del mail
        . '<p>' . htmlspecialchars($quien) . ' avisó que estos repuestos están en el mínimo o por debajo:</p>'  // quién avisó, escapado
        . '<table style="width:100%;border-collapse:collapse;font-size:14px;">'  // tabla de repuestos
        . '<tr style="background:#171717;color:#FFFFFF;">'          // fila de encabezados
        . '<th style="padding:10px 8px;text-align:left;">Repuesto</th>'  // encabezado: repuesto
        . '<th style="padding:10px 8px;text-align:left;">Vehículo</th>'  // encabezado: vehículo
        . '<th style="padding:10px 8px;text-align:right;">Stock</th>'  // encabezado: stock
        . '<th style="padding:10px 8px;text-align:right;">Mínimo</th></tr>'  // encabezado: mínimo, y cierra la fila
        . $filas . '</table>'                                       // agrega las filas y cierra la tabla
        . '</div></div>';                                           // cierra el bloque blanco y el contenedor
}                                                                   // fin de html_alerta_stock

// Valida los campos comunes de un repuesto (alta o edición)
function datos_repuesto(array $p, array &$errores): array           // valida y limpia los datos de un repuesto; guarda errores en la lista recibida
{                                                                   // inicio de la función
    $nombre = trim($p['nombre'] ?? '');                             // nombre sin espacios sobrantes
    $marca = trim($p['marca_vehiculo'] ?? '');                      // marca de vehículo sin espacios sobrantes
    $categoria = trim($p['categoria'] ?? '');                       // categoría sin espacios sobrantes
    $precio = filter_var($p['precio'] ?? '', FILTER_VALIDATE_FLOAT);  // precio de venta validado como número decimal
    $minimo = filter_var($p['stock_minimo'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);  // stock mínimo validado como entero mayor o igual a 0

    if ($nombre === '' || mb_strlen($nombre) > 120) {               // si el nombre está vacío o es demasiado largo
        $errores[] = 'El nombre es obligatorio (hasta 120 caracteres).';  // agrega el error a la lista
    }                                                               // fin del if
    if (mb_strlen($marca) > 50 || mb_strlen($categoria) > 50) {     // si la marca o la categoría son demasiado largas
        $errores[] = 'La marca y la categoría pueden tener hasta 50 caracteres.';  // agrega el error
    }                                                               // fin del if
    if ($precio === false || $precio < 0) {                         // si el precio no es un número o es negativo
        $errores[] = 'El precio de venta tiene que ser un número mayor o igual a 0.';  // agrega el error
    }                                                               // fin del if
    if ($minimo === false) {                                        // si el stock mínimo no es válido
        $errores[] = 'El stock mínimo tiene que ser un número mayor o igual a 0.';  // agrega el error
    }                                                               // fin del if

    return [                                                        // devuelve los datos ya limpios
        'nombre' => $nombre,                                        // nombre
        'marca_vehiculo' => $marca !== '' ? $marca : null,          // marca, o nulo si quedó vacía
        'categoria' => $categoria !== '' ? $categoria : null,       // categoría, o nula si quedó vacía
        'precio' => $precio,                                        // precio de venta
        'stock_minimo' => $minimo,                                  // stock mínimo
    ];                                                              // fin de los datos devueltos
}                                                                   // fin de datos_repuesto

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió algún formulario de esta página
    csrf_verificar();                                               // valida el token CSRF
    $accion = $_POST['accion'] ?? '';                               // qué acción pidió el formulario

    // Solo el admin modifica stock y proveedores. El mecánico solo puede pedir la alerta.
    if (!$esAdmin && $accion !== 'alerta_stock') {                  // si no es admin y la acción no es la alerta
        http_response_code(403);                                    // responde con código 403: prohibido
        exit('No tenés permiso para esta acción.');                 // corta la ejecución con un mensaje
    }                                                               // fin del if

    try {                                                           // intenta la operación y captura errores
        if ($accion === 'alta') {                                   // si el formulario es dar de alta un repuesto
            $datos = datos_repuesto($_POST, $errores);              // valida los datos del repuesto
            $stockInicial = filter_var($_POST['stock_inicial'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);  // valida el stock inicial, entero mayor o igual a 0
            if ($stockInicial === false) {                          // si el stock inicial no es válido
                $errores[] = 'El stock inicial tiene que ser un número mayor o igual a 0.';  // agrega el error
            }                                                       // fin del if

            if (!$errores) {                                        // si no hay ningún error
                $pdo->beginTransaction();                           // inicia la transacción: repuesto y stock inicial juntos
                $pdo->prepare(                                      // prepara el alta del repuesto
                    'INSERT INTO repuestos (nombre, marca_vehiculo, categoria, precio, costo, stock, stock_minimo)
                     VALUES (?, ?, ?, ?, 0, 0, ?)'
                )->execute([$datos['nombre'], $datos['marca_vehiculo'], $datos['categoria'], $datos['precio'], $datos['stock_minimo']]);  // inserta el repuesto con stock y costo en cero; el stock inicial se carga como movimiento
                $idNuevo = (int) $pdo->lastInsertId();              // toma el id del repuesto recién creado

                if ($stockInicial > 0) {                            // si hay stock inicial para cargar
                    $costoInicial = filter_var($_POST['costo_inicial'] ?? '', FILTER_VALIDATE_FLOAT);  // valida el costo unitario del stock inicial
                    if ($costoInicial === false || $costoInicial < 0) {  // si el costo falta o es negativo
                        throw new DomainException('Indicá el costo unitario del stock inicial.');  // lanza error de negocio
                    }                                               // fin del if
                    registrar_movimiento($pdo, $idNuevo, 'entrada', $stockInicial, $costoInicial,  // registra la entrada del stock inicial
                        ($_POST['id_proveedor_inicial'] ?? '') !== '' ? (int) $_POST['id_proveedor_inicial'] : null,  // proveedor elegido, o nulo si no hay
                        'Stock inicial', $idUsuario);               // motivo y usuario que lo cargó
                }                                                   // fin del if de stock inicial

                $pdo->commit();                                     // confirma todos los cambios
                flash_set('Repuesto agregado.');                    // guarda el mensaje de éxito
                header('Location: stock?id=' . $idNuevo);           // redirige al detalle del repuesto nuevo (PRG)
                exit;                                               // corta la ejecución
            }                                                       // fin del if de no errores
        }                                                           // fin del if de alta

        if ($accion === 'editar') {                                 // si el formulario es editar un repuesto
            $id = (int) ($_POST['id_repuesto'] ?? 0);               // id del repuesto a editar, como número
            $datos = datos_repuesto($_POST, $errores);              // valida los datos nuevos

            if (!$errores) {                                        // si no hay errores
                $pdo->prepare(                                      // prepara la actualización del repuesto
                    'UPDATE repuestos SET nombre = ?, marca_vehiculo = ?, categoria = ?, precio = ?, stock_minimo = ?
                     WHERE id_repuesto = ?'
                )->execute([$datos['nombre'], $datos['marca_vehiculo'], $datos['categoria'], $datos['precio'], $datos['stock_minimo'], $id]);  // guarda los datos nuevos; el stock no se toca acá
                flash_set('Repuesto actualizado.');                 // guarda el mensaje de éxito
                header('Location: stock?id=' . $id);                // redirige al detalle del repuesto (PRG)
                exit;                                               // corta la ejecución
            }                                                       // fin del if de no errores
        }                                                           // fin del if de editar

        if ($accion === 'alerta_stock') {                           // si el formulario pide enviar la alerta de stock bajo
            $bajos = $pdo->query('SELECT nombre, marca_vehiculo, stock, stock_minimo FROM repuestos WHERE stock <= stock_minimo ORDER BY nombre')->fetchAll();  // trae los repuestos en el mínimo o por debajo

            if (!$bajos) {                                          // si no hay repuestos con stock bajo
                flash_set('No hay repuestos con stock bajo.');      // guarda el aviso
                header('Location: stock');                          // vuelve al listado
                exit;                                               // corta la ejecución
            }                                                       // fin del if

            $reciente = $pdo->query('SELECT COUNT(*) FROM alertas_stock WHERE creado_en > NOW() - INTERVAL 6 HOUR')->fetchColumn();  // cuenta las alertas enviadas en las últimas 6 horas
            if ((int) $reciente > 0) {                              // si ya se envió una alerta hace poco
                $errores[] = 'Ya se envió una alerta en las últimas 6 horas. Esperá un poco antes de volver a enviarla.';  // agrega el error para no spamear
            } else {                                                // si no se envió ninguna alerta reciente
                $admins = $pdo->query("SELECT email FROM usuarios WHERE rol = 'admin' AND email_verificado_en IS NOT NULL")  // consulta los mails de los admins con email verificado
                    ->fetchAll(PDO::FETCH_COLUMN);                  // devuelve solo la columna de mails, como lista
                if (!$admins) {                                     // si no hay administradores con email verificado
                    throw new DomainException('No hay administradores con email verificado.');  // lanza error de negocio
                }                                                   // fin del if

                $html = html_alerta_stock($bajos, $_SESSION['nombre']);  // arma el HTML del mail con la lista y el nombre de quien avisa
                $enviados = 0;                                      // cantidad de mails enviados, en cero al principio
                foreach ($admins as $mailAdmin) {                   // recorre cada admin
                    if (enviar_mail_brevo($mailAdmin, 'Alerta de stock bajo en el taller', $html)) {  // envía el mail a ese admin
                        $enviados++;                                // suma uno si salió
                    }                                               // fin del if
                }                                                   // fin del recorrido
                if ($enviados === 0) {                              // si ningún mail salió
                    throw new DomainException('No pudimos enviar la alerta. Revisá la configuración de mails.');  // lanza error de negocio
                }                                                   // fin del if

                $pdo->prepare('INSERT INTO alertas_stock (id_usuario, cantidad_repuestos) VALUES (?, ?)')  // prepara el registro de la alerta enviada
                    ->execute([$idUsuario, count($bajos)]);         // guarda quién la envió y cuántos repuestos tenían stock bajo
                flash_set('Alerta enviada al administrador.');      // guarda el mensaje de éxito
                header('Location: stock');                          // redirige al listado (PRG)
                exit;                                               // corta la ejecución
            }                                                       // fin del if de alerta reciente
        }                                                           // fin del if de alerta

        if ($accion === 'alta_proveedor') {                         // si el formulario es dar de alta un proveedor
            $nombre = trim($_POST['nombre'] ?? '');                 // nombre del proveedor sin espacios sobrantes
            $telefono = trim($_POST['telefono'] ?? '');             // teléfono sin espacios sobrantes
            $email = trim($_POST['email'] ?? '');                   // email sin espacios sobrantes
            $cuit = trim($_POST['cuit'] ?? '');                     // CUIT sin espacios sobrantes

            if ($nombre === '' || mb_strlen($nombre) > 120) {       // si el nombre está vacío o es demasiado largo
                $errores[] = 'El nombre del proveedor es obligatorio (hasta 120 caracteres).';  // agrega el error
            }                                                       // fin del if
            if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 150)) {  // si hay email y no es válido o es muy largo
                $errores[] = 'El email no es válido.';              // agrega el error
            }                                                       // fin del if
            if ($cuit !== '' && preg_match('/^\d{2}-?\d{8}-?\d$/', $cuit) !== 1) {  // si hay CUIT y no tiene el formato de 11 dígitos con guiones opcionales
                $errores[] = 'El CUIT no es válido. Ejemplo: 30-12345678-9.';  // agrega el error
            }                                                       // fin del if

            if (!$errores) {                                        // si no hay errores
                $pdo->prepare('INSERT INTO proveedores (nombre, telefono, email, cuit) VALUES (?, ?, ?, ?)')  // prepara el alta del proveedor
                    ->execute([$nombre, $telefono ?: null, $email ?: null, $cuit ?: null]);  // guarda el proveedor; los vacíos quedan como nulos
                flash_set('Proveedor agregado.');                   // guarda el mensaje de éxito
                header('Location: stock?vista=proveedores');        // redirige a la lista de proveedores (PRG)
                exit;                                               // corta la ejecución
            }                                                       // fin del if de no errores
        }                                                           // fin del if de alta de proveedor

        if ($accion === 'eliminar_proveedor') {                     // si el formulario es eliminar un proveedor
            try {                                                   // intenta borrarlo y captura el error de clave
                $pdo->prepare('DELETE FROM proveedores WHERE id_proveedor = ?')  // prepara el borrado del proveedor
                    ->execute([(int) ($_POST['id_proveedor'] ?? 0)]);  // lo borra por su id, como número
                flash_set('Proveedor eliminado.');                  // guarda el mensaje de éxito
                header('Location: stock?vista=proveedores');        // redirige a la lista de proveedores (PRG)
                exit;                                               // corta la ejecución
            } catch (PDOException $e) {                             // si el borrado falló
                // Con compras registradas no se borra, para no perder el historial
                if ($e->getCode() !== '23000') {                    // si el error no es de clave foránea
                    throw $e;                                       // lo vuelve a lanzar para que lo maneje el catch general
                }                                                   // fin del if
                $errores[] = 'No podés eliminar un proveedor con compras registradas.';  // avisa que el proveedor tiene compras
            }                                                       // fin del try/catch
        }                                                           // fin del if de eliminar proveedor

        if ($accion === 'movimiento') {                             // si el formulario registra un movimiento de stock
            $id = (int) ($_POST['id_repuesto'] ?? 0);               // id del repuesto, como número
            $tipo = $_POST['tipo'] ?? '';                           // tipo del movimiento: entrada o salida
            $cantidad = filter_var($_POST['cantidad'] ?? '', FILTER_VALIDATE_INT);  // cantidad validada como entero
            $costo = $tipo === 'entrada' ? filter_var($_POST['costo_unitario'] ?? '', FILTER_VALIDATE_FLOAT) : null;  // costo solo si es entrada; si no, nulo
            $idProveedor = ($tipo === 'entrada' && ($_POST['id_proveedor'] ?? '') !== '') ? (int) $_POST['id_proveedor'] : null;  // proveedor solo si es entrada y eligió uno
            $motivo = trim($_POST['motivo'] ?? '');                 // motivo sin espacios sobrantes

            if ($cantidad === false || $cantidad <= 0) {            // si la cantidad no es válida o no es mayor a cero
                $errores[] = 'La cantidad tiene que ser mayor a 0.';  // agrega el error
            }                                                       // fin del if
            if ($motivo === '' || mb_strlen($motivo) > 255) {       // si el motivo está vacío o es demasiado largo
                $errores[] = 'El motivo es obligatorio (hasta 255 caracteres).';  // agrega el error
            }                                                       // fin del if

            if (!$errores) {                                        // si no hay errores
                registrar_movimiento($pdo, $id, $tipo, (int) $cantidad, $costo === false ? null : $costo, $idProveedor, $motivo, $idUsuario);  // registra el movimiento; si el costo no es válido, queda nulo
                flash_set('Movimiento registrado.');                // guarda el mensaje de éxito
                header('Location: stock?id=' . $id);                // redirige al detalle del repuesto (PRG)
                exit;                                               // corta la ejecución
            }                                                       // fin del if de no errores
        }                                                           // fin del if de movimiento
    } catch (DomainException $e) {                                  // si fue un error de negocio
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $errores[] = $e->getMessage();                              // guarda el mensaje para mostrarlo
    } catch (PDOException $e) {                                     // si falló la base
        if ($pdo->inTransaction()) {                                // si la transacción sigue abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        error_log('stock: ' . $e->getMessage());                    // registra el error técnico
        $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
    }                                                               // fin del try/catch
}                                                                   // fin del if de POST

// Detalle de un repuesto (si se eligió uno)
$idDetalle = (int) ($_GET['id'] ?? ($_POST['id_repuesto'] ?? 0));  // id del repuesto a ver, de la URL o del formulario, como número
$detalle = null;                                                    // datos del repuesto, nulos al principio
$movimientos = [];                                                  // movimientos del repuesto, vacíos al principio
if ($idDetalle > 0) {                                               // si se pidió un repuesto concreto
    $stmt = $pdo->prepare('SELECT * FROM repuestos WHERE id_repuesto = ?');  // prepara la consulta del repuesto
    $stmt->execute([$idDetalle]);                                   // ejecuta con el id
    $detalle = $stmt->fetch() ?: null;                              // guarda la fila, o nulo si no existe

    if ($detalle) {                                                 // si el repuesto existe
        $stmt = $pdo->prepare(                                      // prepara la consulta de los últimos movimientos
            'SELECT m.tipo, m.cantidad, m.costo_unitario, m.motivo, m.creado_en,
                    p.nombre AS proveedor, u.nombre AS usuario
             FROM movimientos_stock m
             LEFT JOIN proveedores p ON p.id_proveedor = m.id_proveedor
             JOIN usuarios u ON u.id_usuario = m.id_usuario
             WHERE m.id_repuesto = ?
             ORDER BY m.creado_en DESC, m.id_movimiento DESC
             LIMIT 50'
        );                                                          // trae hasta 50 movimientos, del más nuevo al más viejo
        $stmt->execute([$idDetalle]);                               // ejecuta con el id del repuesto
        $movimientos = $stmt->fetchAll();                           // guarda la lista de movimientos
    }                                                               // fin del if de existencia
}                                                                   // fin del if de detalle

// Listado con búsqueda por nombre o marca
$busqueda = trim($_GET['q'] ?? '');                                 // texto de búsqueda sin espacios sobrantes
$stmt = $pdo->prepare(                                              // prepara el listado: si la búsqueda está vacía trae todo
    "SELECT * FROM repuestos
     WHERE ? = '' OR nombre LIKE ? OR marca_vehiculo LIKE ?
     ORDER BY nombre"
);                                                                  // ordena por nombre
$like = '%' . $busqueda . '%';                                      // patrón LIKE con comodines a ambos lados
$stmt->execute([$busqueda, $like, $like]);                          // ejecuta con la búsqueda y el patrón
$listado = $stmt->fetchAll();                                       // guarda la lista de repuestos

$proveedores = $pdo->query('SELECT * FROM proveedores ORDER BY nombre')->fetchAll();  // trae todos los proveedores ordenados por nombre

// Ganancia por unidad y margen sobre el precio de venta
function ganancia_texto(array $r): array                            // calcula la ganancia por unidad y el margen; devuelve pesos y porcentaje
{                                                                   // inicio de la función
    $venta = (float) $r['precio'];                                  // precio de venta como decimal
    $costo = (float) $r['costo'];                                   // costo como decimal
    $pesos = $venta - $costo;                                       // ganancia en pesos por unidad
    $margen = $venta > 0 ? ($pesos / $venta) * 100 : 0;             // margen en porcentaje sobre la venta; cero si el precio es cero
    return [$pesos, $margen];                                       // devuelve la ganancia y el margen
}                                                                   // fin de ganancia_texto

function pesos_fmt(float $v): string                                // da formato de pesos a un número
{                                                                   // inicio de la función
    return '$ ' . number_format($v, 2, ',', '.');                   // devuelve el número con signo, coma decimal y punto de miles
}                                                                   // fin de pesos_fmt

$vista = $esAdmin && (($_GET['vista'] ?? '') === 'proveedores' || in_array($_POST['accion'] ?? '', ['alta_proveedor', 'eliminar_proveedor'], true))  // solo el admin ve proveedores, por la URL o por la acción
    ? 'proveedores'                                                 // si se cumple, la vista es proveedores
    : 'repuestos';                                                  // si no, la vista es repuestos

inicio_html('Stock de repuestos');                                  // dibuja el inicio de la página con su título
?>
<h1>Stock de repuestos</h1>                                         <!-- título de la página -->
<?php mostrar_mensajes($mensaje, $errores); ?>                      <!-- muestra mensajes de éxito y error -->

<p style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:20px">  <!-- fila con las pestañas de vista -->
  <a class="btn <?= $vista === 'repuestos' ? 'btn-oscuro' : 'btn-outline' ?>" href="stock">Repuestos</a>  <!-- pestaña repuestos, resaltada si es la vista activa -->
  <?php if ($esAdmin): ?>                                           <!-- la pestaña de proveedores es solo para el admin -->
    <a class="btn <?= $vista === 'proveedores' ? 'btn-oscuro' : 'btn-outline' ?>" href="stock?vista=proveedores">Proveedores</a>  <!-- pestaña proveedores, resaltada si es la vista activa -->
  <?php endif; ?>                                                   <!-- fin del caso admin -->
</p>                                                                <!-- cierra la fila de pestañas -->

<?php if ($vista === 'proveedores'): ?>                             <!-- si la vista es proveedores -->
  <div class="lista">                                               <!-- lista de proveedores -->
    <?php if (!$proveedores): ?>                                    <!-- si no hay proveedores -->
      <p class="vacio">Todavía no cargaste proveedores.</p>         <!-- mensaje de lista vacía -->
    <?php endif; ?>                                                 <!-- fin del caso vacío -->
    <?php foreach ($proveedores as $pr): ?>                         <!-- recorre cada proveedor -->
      <div class="item">                                            <!-- fila del proveedor -->
        <div>                                                       <!-- bloque de datos -->
          <div class="titulo"><?= htmlspecialchars($pr['nombre']) ?></div>  <!-- nombre escapado -->
          <div class="detalle">                                     <!-- detalle de contacto -->
            <?= htmlspecialchars($pr['telefono'] ?? 'Sin teléfono') ?>  <!-- teléfono escapado, o aviso -->
            · <?= htmlspecialchars($pr['email'] ?? 'Sin email') ?>  <!-- email escapado, o aviso -->
            · CUIT <?= htmlspecialchars($pr['cuit'] ?? '—') ?>      <!-- CUIT escapado, o guion -->
          </div>                                                    <!-- cierra el detalle -->
        </div>                                                      <!-- cierra el bloque de datos -->
        <form method="POST" action="stock" onsubmit="return confirm('¿Eliminar este proveedor?');">  <!-- formulario para eliminar, con confirmación previa -->
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
          <input type="hidden" name="accion" value="eliminar_proveedor">  <!-- acción: eliminar proveedor -->
          <input type="hidden" name="id_proveedor" value="<?= (int) $pr['id_proveedor'] ?>">  <!-- id del proveedor escondido -->
          <button type="submit" class="btn btn-outline">Eliminar</button>  <!-- botón para eliminar -->
        </form>                                                     <!-- cierra el formulario -->
      </div>                                                        <!-- cierra la fila del proveedor -->
    <?php endforeach; ?>                                            <!-- fin de los proveedores -->
  </div>                                                            <!-- cierra la lista -->

  <section class="tarjeta" style="margin-top:24px">                 <!-- tarjeta para agregar proveedor -->
    <h2>Agregar proveedor</h2>                                      <!-- título de la tarjeta -->
    <form method="POST" action="stock" class="formulario">          <!-- formulario para agregar proveedor -->
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
      <input type="hidden" name="accion" value="alta_proveedor">    <!-- acción: alta de proveedor -->

      <label class="campo completo">Nombre                         <!-- campo del nombre -->
        <input type="text" name="nombre" maxlength="120" required>  <!-- nombre, obligatorio, hasta 120 caracteres -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Teléfono                                 <!-- campo del teléfono -->
        <input type="tel" name="telefono" maxlength="30">           <!-- teléfono, hasta 30 caracteres -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Email                                    <!-- campo del email -->
        <input type="email" name="email" maxlength="150">           <!-- email, hasta 150 caracteres -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo completo">CUIT (opcional)                 <!-- campo del CUIT -->
        <input type="text" name="cuit" maxlength="13" placeholder="30-12345678-9">  <!-- CUIT, con ejemplo en el hint -->
      </label>                                                      <!-- cierra el campo -->
      <div class="completo">                                        <!-- contenedor del botón -->
        <button type="submit" class="btn btn-grande">Agregar proveedor</button>  <!-- botón para enviar -->
      </div>                                                        <!-- cierra el contenedor -->
    </form>                                                         <!-- cierra el formulario -->
  </section>                                                        <!-- cierra la tarjeta -->

<?php elseif ($detalle): ?>                                         <!-- si hay un repuesto elegido: muestra el detalle -->
  <p><a href="stock">← Volver al listado</a></p>                    <!-- enlace de vuelta al listado -->

  <?php [$gananciaPesos, $gananciaMargen] = ganancia_texto($detalle); ?>  <!-- calcula la ganancia y el margen del repuesto -->
  <section class="tarjeta destacada">                               <!-- tarjeta con los datos del repuesto -->
    <h2><?= htmlspecialchars($detalle['nombre']) ?></h2>            <!-- nombre escapado -->
    <p class="detalle">                                             <!-- datos resumidos -->
      Stock: <strong><?= (int) $detalle['stock'] ?></strong> ·      <!-- stock actual como número -->
      Mínimo: <?= (int) $detalle['stock_minimo'] ?> ·               <!-- stock mínimo como número -->
      Venta: <?= pesos_fmt((float) $detalle['precio']) ?>           <!-- precio de venta con formato -->
      <?php if ($esAdmin): ?>                                       <!-- costo y ganancia solo para el admin -->
        · Costo: <?= pesos_fmt((float) $detalle['costo']) ?>        <!-- costo con formato -->
        · Ganancia: <?= pesos_fmt($gananciaPesos) ?> (<?= number_format($gananciaMargen, 1, ',', '.') ?>%)  <!-- ganancia y margen con formato -->
      <?php endif; ?>                                               <!-- fin del caso admin -->
    </p>                                                            <!-- cierra el detalle -->
  </section>                                                        <!-- cierra la tarjeta -->

  <?php if ($esAdmin): ?>                                           <!-- los movimientos y la edición son solo para el admin -->
  <section class="tarjeta" style="margin-top:20px">                 <!-- tarjeta para registrar un movimiento -->
    <h2>Registrar movimiento</h2>                                   <!-- título de la tarjeta -->
    <form method="POST" action="stock" class="formulario" id="form-mov">  <!-- formulario de movimiento, con id para el script -->
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
      <input type="hidden" name="accion" value="movimiento">        <!-- acción: movimiento -->
      <input type="hidden" name="id_repuesto" value="<?= (int) $detalle['id_repuesto'] ?>">  <!-- id del repuesto escondido -->

      <fieldset class="tipo completo">                              <!-- grupo de botones para elegir el tipo -->
        <legend>Tipo</legend>                                       <!-- título del grupo -->
        <label><input type="radio" name="tipo" value="entrada" checked> Entrada (compra)</label>  <!-- opción entrada, marcada por defecto -->
        <label><input type="radio" name="tipo" value="salida"> Salida (uso o descarte)</label>  <!-- opción salida -->
      </fieldset>                                                   <!-- cierra el grupo -->

      <label class="campo">Cantidad                                 <!-- campo de la cantidad -->
        <input type="number" name="cantidad" min="1" required>      <!-- cantidad, mínimo 1, obligatoria -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo" data-entrada>Costo unitario              <!-- campo del costo, solo para entradas -->
        <input type="number" name="costo_unitario" min="0" step="0.01">  <!-- costo unitario con decimales -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo" data-entrada>Proveedor                   <!-- campo del proveedor, solo para entradas -->
        <select name="id_proveedor">                                <!-- selector de proveedor -->
          <option value="">Sin proveedor</option>                   <!-- opción vacía -->
          <?php foreach ($proveedores as $pr): ?>                   <!-- recorre los proveedores -->
            <option value="<?= (int) $pr['id_proveedor'] ?>"><?= htmlspecialchars($pr['nombre']) ?></option>  <!-- opción con el nombre escapado -->
          <?php endforeach; ?>                                      <!-- fin de los proveedores -->
        </select>                                                   <!-- cierra el selector -->
        <?php if (!$proveedores): ?><small>Todavía no hay proveedores. Cargalos en la pestaña Proveedores.</small><?php endif; ?>  <!-- aviso si no hay proveedores -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo completo">Motivo                          <!-- campo del motivo -->
        <input type="text" name="motivo" maxlength="255" required placeholder="Compra factura 0001-123">  <!-- motivo obligatorio, hasta 255 caracteres -->
      </label>                                                      <!-- cierra el campo -->
      <div class="completo">                                        <!-- contenedor del botón -->
        <button type="submit" class="btn btn-grande">Registrar</button>  <!-- botón para registrar -->
      </div>                                                        <!-- cierra el contenedor -->
    </form>                                                         <!-- cierra el formulario -->
  </section>                                                        <!-- cierra la tarjeta -->

  <section class="tarjeta" style="margin-top:20px">                 <!-- tarjeta para editar los datos -->
    <h2>Editar datos</h2>                                           <!-- título de la tarjeta -->
    <form method="POST" action="stock" class="formulario">          <!-- formulario de edición -->
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
      <input type="hidden" name="accion" value="editar">            <!-- acción: editar -->
      <input type="hidden" name="id_repuesto" value="<?= (int) $detalle['id_repuesto'] ?>">  <!-- id del repuesto escondido -->

      <label class="campo completo">Nombre                          <!-- campo del nombre -->
        <input type="text" name="nombre" maxlength="120" value="<?= htmlspecialchars($detalle['nombre']) ?>" required>  <!-- nombre actual, escapado -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Marca de vehículo                        <!-- campo de la marca -->
        <input type="text" name="marca_vehiculo" maxlength="50" value="<?= htmlspecialchars($detalle['marca_vehiculo'] ?? '') ?>" placeholder="Volkswagen">  <!-- marca actual, escapada -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Categoría                                <!-- campo de la categoría -->
        <input type="text" name="categoria" maxlength="50" value="<?= htmlspecialchars($detalle['categoria'] ?? '') ?>" placeholder="Filtros">  <!-- categoría actual, escapada -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Precio de venta                          <!-- campo del precio -->
        <input type="number" name="precio" min="0" step="0.01" value="<?= htmlspecialchars((string) $detalle['precio']) ?>" required>  <!-- precio actual como texto escapado -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Stock mínimo                             <!-- campo del stock mínimo -->
        <input type="number" name="stock_minimo" min="0" value="<?= (int) $detalle['stock_minimo'] ?>" required>  <!-- mínimo actual como número -->
      </label>                                                      <!-- cierra el campo -->
      <div class="completo">                                        <!-- contenedor del botón -->
        <button type="submit" class="btn btn-outline">Guardar cambios</button>  <!-- botón para guardar -->
      </div>                                                        <!-- cierra el contenedor -->
    </form>                                                         <!-- cierra el formulario -->
  </section>                                                        <!-- cierra la tarjeta -->

  <section style="margin-top:20px">                                 <!-- sección con el historial de movimientos -->
    <h2>Movimientos</h2>                                            <!-- título de la sección -->
    <div class="tabla-wrap">                                        <!-- contenedor con scroll horizontal -->
      <table class="tabla">                                         <!-- tabla de movimientos -->
        <thead>                                                     <!-- encabezado de la tabla -->
          <tr><th>Fecha</th><th>Tipo</th><th class="num">Cant.</th><th class="num">Costo</th><th>Proveedor</th><th>Motivo</th><th>Usuario</th></tr>  <!-- columnas de la tabla -->
        </thead>                                                    <!-- cierra el encabezado -->
        <tbody>                                                     <!-- cuerpo de la tabla -->
          <?php foreach ($movimientos as $m): ?>                    <!-- recorre cada movimiento -->
            <tr>                                                    <!-- fila del movimiento -->
              <td><?= date('d/m/Y H:i', strtotime($m['creado_en'])) ?></td>  <!-- fecha y hora con formato argentino -->
              <td><?= htmlspecialchars($m['tipo']) ?></td>          <!-- tipo escapado -->
              <td class="num"><?= (int) $m['cantidad'] ?></td>      <!-- cantidad como número -->
              <td class="num"><?= $m['costo_unitario'] !== null ? pesos_fmt((float) $m['costo_unitario']) : '—' ?></td>  <!-- costo con formato, o guion si no hay -->
              <td><?= htmlspecialchars($m['proveedor'] ?? '—') ?></td>  <!-- proveedor escapado, o guion -->
              <td><?= htmlspecialchars($m['motivo']) ?></td>        <!-- motivo escapado -->
              <td><?= htmlspecialchars($m['usuario']) ?></td>       <!-- usuario escapado -->
            </tr>                                                   <!-- cierra la fila -->
          <?php endforeach; ?>                                      <!-- fin de los movimientos -->
          <?php if (!$movimientos): ?>                              <!-- si no hay movimientos -->
            <tr><td colspan="7" class="vacio">Sin movimientos todavía.</td></tr>  <!-- fila de aviso que ocupa las 7 columnas -->
          <?php endif; ?>                                           <!-- fin del caso vacío -->
        </tbody>                                                    <!-- cierra el cuerpo -->
      </table>                                                      <!-- cierra la tabla -->
    </div>                                                          <!-- cierra el contenedor -->
  </section>                                                        <!-- cierra la sección -->

  <script>                                                          <!-- script que muestra u oculta los campos de entrada -->
  (() => {                                                          // función que se ejecuta sola y no deja variables sueltas
      const form = document.getElementById('form-mov');             // formulario de movimiento
      function mostrarCamposEntrada() {                             // muestra los campos de entrada solo si el tipo es entrada
          const entrada = form.querySelector('input[name="tipo"]:checked').value === 'entrada';  // verdadero si el tipo elegido es entrada
          form.querySelectorAll('[data-entrada]').forEach((campo) => {  // recorre los campos que solo son de entrada
              campo.hidden = !entrada;                              // los oculta si no es entrada
              campo.querySelectorAll('input, select').forEach((i) => { i.disabled = !entrada; });  // deshabilita sus inputs si no es entrada, para que no se envíen
          });                                                       // fin del recorrido
      }                                                             // fin de mostrarCamposEntrada
      form.querySelectorAll('input[name="tipo"]').forEach((r) => r.addEventListener('change', mostrarCamposEntrada));  // al cambiar el tipo, vuelve a mostrar u ocultar
      mostrarCamposEntrada();                                       // aplica la regla al cargar la página
  })();                                                             // fin de la función que se ejecuta sola
  </script>                                                         <!-- cierra el script -->

  <?php endif; ?>                                                   <!-- fin del caso admin del detalle -->
<?php else: ?>                                                      <!-- si no hay repuesto elegido: muestra el listado -->
  <form method="GET" action="stock" class="formulario" style="margin-bottom:16px">  <!-- formulario de búsqueda por GET -->
    <label class="campo completo">Buscar                            <!-- campo de búsqueda -->
      <input type="search" name="q" value="<?= htmlspecialchars($busqueda) ?>" placeholder="Nombre o marca de vehículo">  <!-- búsqueda actual, escapada -->
    </label>                                                        <!-- cierra el campo -->
  </form>                                                           <!-- cierra el formulario -->

  <?php $cantBajos = count(array_filter($listado, fn ($r) => (int) $r['stock'] <= (int) $r['stock_minimo'])); ?>  <!-- cuenta los repuestos del listado con stock en el mínimo o por debajo -->

  <form method="POST" action="stock" style="margin-bottom:16px">    <!-- formulario para pedir el aviso de stock bajo -->
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
    <input type="hidden" name="accion" value="alerta_stock">        <!-- acción: alerta de stock -->
    <button type="submit" class="btn btn-outline" <?= $cantBajos ? '' : 'disabled' ?>>  <!-- botón; deshabilitado si no hay stock bajo -->
      Avisar al administrador<?= $cantBajos ? " ($cantBajos con stock bajo)" : ' (no hay stock bajo)' ?>  <!-- texto con la cantidad de repuestos bajos -->
    </button>                                                       <!-- cierra el botón -->
  </form>                                                           <!-- cierra el formulario -->

  <div class="tabla-wrap">                                          <!-- contenedor de la tabla del listado -->
    <table class="tabla">                                           <!-- tabla del listado -->
      <thead>                                                       <!-- encabezado de la tabla -->
        <tr>                                                        <!-- fila de encabezados -->
          <th>Repuesto</th><th>Vehículo</th><th class="num">Stock</th>  <!-- columnas comunes -->
          <?php if ($esAdmin): ?><th class="num">Costo</th><?php endif; ?>  <!-- columna de costo solo para el admin -->
          <th class="num">Venta</th>                                <!-- columna de precio de venta -->
          <?php if ($esAdmin): ?><th class="num">Ganancia</th><?php endif; ?>  <!-- columna de ganancia solo para el admin -->
          <th></th>                                                 <!-- columna vacía para el enlace Ver -->
        </tr>                                                       <!-- cierra la fila -->
      </thead>                                                      <!-- cierra el encabezado -->
      <tbody>                                                       <!-- cuerpo de la tabla -->
        <?php foreach ($listado as $r): ?>                          <!-- recorre cada repuesto del listado -->
          <?php [$gPesos, $gMargen] = ganancia_texto($r); ?>        <!-- calcula la ganancia y el margen de la fila -->
          <tr>                                                      <!-- fila del repuesto -->
            <td><?= htmlspecialchars($r['nombre']) ?></td>          <!-- nombre escapado -->
            <td><?= htmlspecialchars($r['marca_vehiculo'] ?? '—') ?></td>  <!-- marca escapada, o guion -->
            <td class="num">                                        <!-- celda del stock -->
              <?= (int) $r['stock'] ?>                              <!-- stock actual como número -->
              <!-- si está en el mínimo o por debajo, muestra el badge Bajo -->
              <?= (int) $r['stock'] <= (int) $r['stock_minimo']
                  ? '<span class="badge badge-rechazado">Bajo</span>'
                  : '' ?>                                           <!-- si no, nada -->
            </td>                                                   <!-- cierra la celda -->
            <?php if ($esAdmin): ?><td class="num"><?= pesos_fmt((float) $r['costo']) ?></td><?php endif; ?>  <!-- costo solo para el admin -->
            <td class="num"><?= pesos_fmt((float) $r['precio']) ?></td>  <!-- precio de venta con formato -->
            <?php if ($esAdmin): ?>                                 <!-- ganancia solo para el admin -->
              <td class="num"><?= pesos_fmt($gPesos) ?> <span class="detalle">(<?= number_format($gMargen, 0, ',', '.') ?>%)</span></td>  <!-- ganancia con formato y margen entre paréntesis -->
            <?php endif; ?>                                         <!-- fin del caso admin -->
            <td><a href="stock?id=<?= (int) $r['id_repuesto'] ?>">Ver</a></td>  <!-- enlace al detalle del repuesto -->
          </tr>                                                     <!-- cierra la fila -->
        <?php endforeach; ?>                                        <!-- fin de los repuestos -->
        <?php if (!$listado): ?>                                    <!-- si el listado está vacío -->
          <tr><td colspan="<?= $esAdmin ? 7 : 5 ?>" class="vacio">No hay repuestos para mostrar.</td></tr>  <!-- fila de aviso con las columnas que correspondan -->
        <?php endif; ?>                                             <!-- fin del caso vacío -->
      </tbody>                                                      <!-- cierra el cuerpo -->
    </table>                                                        <!-- cierra la tabla -->
  </div>                                                            <!-- cierra el contenedor -->

  <?php if ($esAdmin): ?>                                           <!-- el alta de repuestos es solo para el admin -->
  <section class="tarjeta" style="margin-top:24px">                 <!-- tarjeta para agregar repuesto -->
    <h2>Agregar repuesto</h2>                                       <!-- título de la tarjeta -->
    <form method="POST" action="stock" class="formulario">          <!-- formulario de alta de repuesto -->
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
      <input type="hidden" name="accion" value="alta">              <!-- acción: alta -->

      <label class="campo completo">Nombre                          <!-- campo del nombre -->
        <input type="text" name="nombre" maxlength="120" required placeholder="Filtro de aceite">  <!-- nombre obligatorio, con ejemplo -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Marca de vehículo                        <!-- campo de la marca -->
        <input type="text" name="marca_vehiculo" maxlength="50" placeholder="Volkswagen">  <!-- marca, con ejemplo -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Categoría                                <!-- campo de la categoría -->
        <input type="text" name="categoria" maxlength="50" placeholder="Filtros">  <!-- categoría, con ejemplo -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Precio de venta                          <!-- campo del precio -->
        <input type="number" name="precio" min="0" step="0.01" required>  <!-- precio obligatorio, mayor o igual a 0 -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Stock mínimo                             <!-- campo del stock mínimo -->
        <input type="number" name="stock_minimo" min="0" value="0" required>  <!-- mínimo obligatorio, por defecto 0 -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Stock inicial                            <!-- campo del stock inicial -->
        <input type="number" name="stock_inicial" min="0" value="0">  <!-- stock inicial, por defecto 0 -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Proveedor del stock inicial              <!-- campo del proveedor del stock inicial -->
        <select name="id_proveedor_inicial">                        <!-- selector de proveedor -->
          <option value="">Sin proveedor</option>                   <!-- opción vacía -->
          <?php foreach ($proveedores as $pr): ?>                   <!-- recorre los proveedores -->
            <option value="<?= (int) $pr['id_proveedor'] ?>"><?= htmlspecialchars($pr['nombre']) ?></option>  <!-- opción con el nombre escapado -->
          <?php endforeach; ?>                                      <!-- fin de los proveedores -->
        </select>                                                   <!-- cierra el selector -->
        <?php if (!$proveedores): ?><small>Todavía no hay proveedores. Cargalos en la pestaña Proveedores.</small><?php endif; ?>  <!-- aviso si no hay proveedores -->
      </label>                                                      <!-- cierra el campo -->
      <label class="campo">Costo unitario del stock inicial         <!-- campo del costo del stock inicial -->
        <input type="number" name="costo_inicial" min="0" step="0.01">  <!-- costo unitario, con decimales -->
        <small>Obligatorio si el stock inicial es mayor a 0.</small>  <!-- aclara cuándo es obligatorio -->
      </label>                                                      <!-- cierra el campo -->
      <div class="completo">                                        <!-- contenedor del botón -->
        <button type="submit" class="btn btn-grande">Agregar repuesto</button>  <!-- botón para enviar -->
      </div>                                                        <!-- cierra el contenedor -->
    </form>                                                         <!-- cierra el formulario -->
  </section>                                                        <!-- cierra la tarjeta -->
  <?php endif; ?>                                                   <!-- fin del caso admin del listado -->
<?php endif; ?>                                                     <!-- fin de la elección entre proveedores, detalle y listado -->
<?php
fin_html();                                                         // cierra el documento HTML
