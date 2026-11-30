<?php                                                                 // abre el bloque de código PHP

require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (sesión y funciones CSRF)
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/dominio/vehiculos.php';                  // incluye la validación y el catálogo de vehículos
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página
require __DIR__ . '/../src/views/campos_vehiculo.php';              // incluye los campos del formulario de vehículo

requerir_rol('cliente');                                            // solo el cliente puede pedir turnos

$config = require __DIR__ . '/../config/config.php';                // carga la configuración (para la URL de la API)
$pdo = conectar();                                                  // abre la conexión a la base

// Horarios de turno: cada 30 minutos entre 08:00 y 17:30
$horarios = [];                                                     // lista de horarios válidos, vacía al principio
for ($min = 8 * 60; $min <= 17 * 60 + 30; $min += 30) {             // recorre los minutos del día desde las 8:00 hasta las 17:30, de 30 en 30
    $horarios[] = sprintf('%02d:%02d', intdiv($min, 60), $min % 60);  // convierte los minutos en texto HH:MM y lo agrega
}                                                                   // fin del ciclo

$anioMax = (int) date('Y') + 1;                                     // año máximo permitido: el próximo año
$errores = [];                                                      // lista de errores, vacía al principio
$camposVehiculo = [                                                 // nombres de los campos del vehículo en el formulario
    'tipo', 'patente', 'marca_id', 'marca_otra', 'modelo_id', 'modelo_otro',
    'anio', 'kilometros', 'cilindrada',
];                                                                  // cierra la lista de campos del vehículo
$v = array_fill_keys(array_merge($camposVehiculo, ['fecha', 'hora', 'motivo']), '');  // arma todos los campos del formulario, vacíos
$v['tipo'] = 'auto';                                                // por defecto el tipo es auto

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió el formulario de turno
    csrf_verificar();                                               // valida el token CSRF

    foreach (array_keys($v) as $campo) {                            // recorre cada campo del formulario
        $v[$campo] = trim((string) ($_POST[$campo] ?? ''));         // guarda el valor enviado sin espacios sobrantes
    }                                                               // fin del recorrido

    [$erroresVehiculo, $datos] = validar_vehiculo($pdo, $v);        // valida los datos del vehículo y guarda los errores y los datos limpios
    $errores = array_merge($errores, $erroresVehiculo);             // agrega los errores del vehículo a la lista

    if ($v['motivo'] === '' || mb_strlen($v['motivo']) > 255) {     // si el motivo está vacío o es muy largo
        $errores[] = 'Contanos el motivo (hasta 255 caracteres).';  // agrega el error
    }                                                               // fin del if

    $fecha = DateTime::createFromFormat('Y-m-d', $v['fecha']);      // intenta leer la fecha en formato AAAA-MM-DD
    $fechaValida = $fecha !== false && $fecha->format('Y-m-d') === $v['fecha'];  // válida si se pudo leer y coincide con el texto (evita fechas como 2026-02-31)
    if (!$fechaValida) {                                            // si la fecha no es válida
        $errores[] = 'Elegí una fecha válida.';                     // agrega el error
    }                                                               // fin del if

    if (!in_array($v['hora'], $horarios, true)) {                   // si la hora no está en la lista de horarios
        $errores[] = 'Elegí un horario de la lista.';               // agrega el error
    }                                                               // fin del if

    $fechaHora = $fechaValida && in_array($v['hora'], $horarios, true)  // solo arma la fecha y hora si ambas son válidas
        ? $v['fecha'] . ' ' . $v['hora'] . ':00'                    // arma el texto de fecha y hora completo con segundos
        : null;                                                     // si no, queda nulo

    if ($fechaHora !== null && $fechaHora <= date('Y-m-d H:i:s')) {  // si la fecha y hora ya pasaron
        $errores[] = 'Elegí un horario futuro.';                    // agrega el error
    }                                                               // fin del if

    if (!$errores) {                                                // si no hay ningún error
        try {                                                       // intenta guardar el turno y captura errores
            $pdo->beginTransaction();                               // inicia la transacción: vehículo, turno y trabajo se guardan juntos

            // Si el cliente ya tiene ese vehículo (misma patente), se actualizan sus datos
            $stmt = $pdo->prepare('SELECT id_vehiculo FROM vehiculos WHERE patente = ? AND id_cliente = ?');  // busca el vehículo del cliente por patente
            $stmt->execute([$datos['patente'], $_SESSION['usuario_id']]);  // ejecuta la búsqueda
            $idVehiculo = $stmt->fetchColumn();                     // toma el id del vehículo, o false si no existe

            $columnas = [$datos['tipo'], $datos['id_marca'], $datos['id_modelo'], $datos['marca_otra'],  // arma los valores del vehículo en orden
                $datos['modelo_otro'], $datos['modelo'], $datos['anio'], $datos['kilometros'], $datos['cilindrada']];   // fin de la lista de valores del vehículo

            if ($idVehiculo) {                                      // si el vehículo ya existía
                $pdo->prepare(                                      // prepara la actualización de sus datos
                    'UPDATE vehiculos SET tipo = ?, id_marca = ?, id_modelo = ?, marca_otra = ?, modelo_otro = ?,
                        modelo = ?, anio = ?, kilometros = ?, cilindrada = ?
                     WHERE id_vehiculo = ?'
                )->execute([...$columnas, $idVehiculo]);           // actualiza con los valores nuevos y el id
            } else {                                                // si el vehículo no existía
                $pdo->prepare(                                      // prepara el alta del vehículo
                    'INSERT INTO vehiculos (id_cliente, patente, tipo, id_marca, id_modelo, marca_otra, modelo_otro,
                        modelo, anio, kilometros, cilindrada)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$_SESSION['usuario_id'], $datos['patente'], ...$columnas]);  // inserta con el dueño, la patente y los valores
                $idVehiculo = $pdo->lastInsertId();                 // toma el id del vehículo recién creado
            }                                                       // fin del if de vehículo existente

            $pdo->prepare('INSERT INTO turnos (id_vehiculo, fecha_hora, motivo) VALUES (?, ?, ?)')  // prepara el alta del turno
                ->execute([$idVehiculo, $fechaHora, $v['motivo']]); // guarda el turno con el vehículo, la fecha y el motivo
            $idTurno = $pdo->lastInsertId();                        // toma el id del turno recién creado

            $pdo->prepare("INSERT INTO trabajos (id_turno, estado) VALUES (?, 'recibido')")  // crea el trabajo del turno en estado recibido
                ->execute([$idTurno]);                              // ejecuta el INSERT con el id del turno

            $pdo->commit();                                         // confirma todo: vehículo, turno y trabajo

            flash_set('Turno reservado. Te avisamos por mail cuando haya novedades.');  // guarda el aviso de éxito
            header('Location: panel');                              // redirige al panel
            exit;                                                   // corta la ejecución
        } catch (PDOException $e) {                                 // si falló la base
            if ($pdo->inTransaction()) {                            // si la transacción sigue abierta
                $pdo->rollBack();                                   // la deshace
            }                                                       // fin del if
            if ($e->getCode() === '23000') {                        // código 23000: horario ocupado o patente de otro cliente
                $errores[] = 'Ese horario ya está reservado o la patente figura con otro cliente. Elegí otro horario o consultá con el taller.';  // explica el motivo
            } else {                                                // cualquier otro error
                error_log('turno_nuevo: ' . $e->getMessage());      // registra el error técnico
                $errores[] = 'Ocurrió un error al guardar el turno. Intentá de nuevo.';  // mensaje genérico
            }                                                       // fin del if de código
        }                                                           // fin del try/catch
    }                                                               // fin del if de errores
}                                                                   // fin del if de POST

// Vehículos ya guardados del cliente, para completar el formulario con uno de ellos
$stmt = $pdo->prepare('SELECT * FROM vehiculos WHERE id_cliente = ? ORDER BY id_vehiculo');  // prepara la consulta de los vehículos del cliente
$stmt->execute([(int) $_SESSION['usuario_id']]);                    // ejecuta con el id del cliente
$vehiculosGuardados = array_map(function (array $fila): array {     // convierte cada vehículo al formato del formulario
    return valores_formulario_vehiculo($fila) + [                   // toma los valores del formulario y les suma el modelo
        'modelo' => $fila['modelo'],                                // agrega el texto del modelo para mostrarlo en el selector
    ];                                                              // cierra el arreglo extra
}, $stmt->fetchAll());                                              // aplica la conversión a todas las filas

// Valores iniciales del formulario de vehículo: lo que se envió, o vacío
$inicialVehiculo = array_intersect_key($v, array_flip($camposVehiculo));  // deja solo los campos del vehículo
$catalogo = catalogo_vehiculos($pdo);                               // arma el catálogo de marcas y modelos

$apiBase = htmlspecialchars($config['api_url'], ENT_QUOTES);        // URL de la API escapada para ponerla en una meta
inicio_html('Pedir turno', '<meta name="api-base" content="' . $apiBase . '">');  // dibuja el inicio de la página con la meta de la API
mostrar_mensajes('', $errores);                                     // muestra los errores de validación
?>

<section class="tarjeta">                                           <!-- tarjeta del formulario -->
    <h1>Pedir turno</h1>                                            <!-- título de la página -->

    <form method="post" action="turno_nuevo" id="form-turno" class="formulario" novalidate>  <!-- formulario sin validación nativa; la hace el servidor y el script -->
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->

        <?php if ($vehiculosGuardados): ?>                          <!-- si el cliente tiene vehículos guardados -->
        <label class="campo completo" id="bloque-guardado">Vehículo guardado  <!-- selector para cargar un vehículo guardado -->
            <select id="vehiculo-guardado">                         <!-- lista de vehículos guardados (la llena JavaScript) -->
                <option value="">Cargar uno nuevo</option>          <!-- opción por defecto: cargar uno nuevo -->
            </select>                                               <!-- cierra la lista -->
            <small>Elegí uno para completar los datos. Podés ajustarlos antes de reservar.</small>  <!-- ayuda para el usuario -->
        </label>                                                    <!-- cierra el selector -->
        <?php endif; ?>                                             <!-- fin del caso con vehículos guardados -->

        <?php campos_vehiculo($anioMax); ?>                         <!-- dibuja los campos del vehículo -->

        <label class="campo completo">                              <!-- campo del motivo del turno -->
            Motivo
            <input type="text" name="motivo" maxlength="255" value="<?= htmlspecialchars($v['motivo']) ?>">  <!-- motivo con el valor anterior -->
        </label>                                                    <!-- cierra el campo del motivo -->

        <label class="campo">                                       <!-- campo de la fecha; el selector no permite fechas pasadas -->
            Fecha
            <input type="date" name="fecha" id="fecha" min="<?= date('Y-m-d') ?>"                   value="<?= htmlspecialchars($v['fecha']) ?>">    <!-- fecha con el valor anterior -->
        </label>                                                    <!-- cierra el campo de fecha -->

        <div id="horarios" class="horarios completo"></div>         <!-- contenedor donde JavaScript muestra los horarios libres -->
        <input type="hidden" name="hora" id="hora" value="<?= htmlspecialchars($v['hora']) ?>">  <!-- hora elegida, escondida -->

        <button type="submit" class="btn btn-grande">Reservar turno</button>  <!-- botón para enviar el turno -->
    </form>                                                         <!-- cierra el formulario -->
</section>                                                          <!-- cierra la tarjeta -->

<script type="application/json" id="catalogo"><?= json_encode($catalogo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>  <!-- catálogo en JSON, escapado -->
<script type="application/json" id="inicial"><?= json_encode($inicialVehiculo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>  <!-- valores iniciales del vehículo en JSON -->
<script type="application/json" id="guardados"><?= json_encode($vehiculosGuardados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>  <!-- vehículos guardados en JSON -->
<script src="assets/vehiculo.js"></script>                          <!-- script que arma las listas de marca y modelo -->
<script>                                                            <!-- lógica de la página de turnos -->
(() => {                                                            // función que se ejecuta sola y no deja variables sueltas
    const API = document.querySelector('meta[name="api-base"]').content;  // URL de la API leída de la meta
    const form = document.getElementById('form-turno');             // formulario de turno
    const fecha = document.getElementById('fecha');                 // campo de fecha
    const hora = document.getElementById('hora');                   // campo escondido de la hora
    const contenedor = document.getElementById('horarios');         // lugar donde se muestran los horarios

    const vehiculo = Vehiculo.iniciar(                              // arranca el formulario de vehículo y guarda el control
        form,                                                       // formulario a controlar
        JSON.parse(document.getElementById('catalogo').textContent),  // lee el catálogo desde el JSON
        JSON.parse(document.getElementById('inicial').textContent)  // lee los valores iniciales desde el JSON
    );                                                              // fin de la llamada

    // Vehículos guardados: el selector muestra solo los del tipo elegido
    const guardados = JSON.parse(document.getElementById('guardados').textContent);  // lista de vehículos guardados
    const bloqueGuardado = document.getElementById('bloque-guardado');  // bloque del selector
    const selectorGuardado = document.getElementById('vehiculo-guardado');  // selector de vehículos guardados
    const tipoElegido = () => form.querySelector('input[name="tipo"]:checked').value;  // devuelve el tipo elegido (auto o moto)

    function llenarSelector() {                                     // llena el selector con los vehículos del tipo elegido
        if (!selectorGuardado) {                                    // si no hay selector (el cliente no tiene vehículos)
            return;                                                 // no hace nada
        }                                                           // fin del if
        const opciones = guardados                                  // filtra la lista de vehículos guardados
            .map((v, indice) => ({ v, indice }))                    // guarda cada vehículo junto con su posición
            .filter(({ v }) => v.tipo === tipoElegido());           // deja solo los del tipo elegido
        selectorGuardado.innerHTML = '';                            // vacía el selector
        const vacia = document.createElement('option');             // crea la opción "Cargar uno nuevo"
        vacia.value = '';                                           // sin valor
        vacia.textContent = 'Cargar uno nuevo';                     // texto de la opción
        selectorGuardado.appendChild(vacia);                        // la agrega al selector
        opciones.forEach(({ v, indice }) => {                       // recorre los vehículos filtrados
            const op = document.createElement('option');            // crea una opción
            op.value = String(indice);                              // el valor es la posición en la lista original
            op.textContent = v.modelo + ' · ' + v.patente;          // texto: modelo y patente
            selectorGuardado.appendChild(op);                       // la agrega al selector
        });                                                         // fin del recorrido
        bloqueGuardado.hidden = opciones.length === 0;              // oculta el bloque si no hay vehículos de ese tipo
    }                                                               // fin de llenarSelector

    if (selectorGuardado) {                                         // si existe el selector
        form.querySelectorAll('input[name="tipo"]').forEach((radio) => {  // recorre los botones de tipo
            radio.addEventListener('change', llenarSelector);       // al cambiar el tipo, vuelve a llenar el selector
        });                                                         // fin del recorrido
        selectorGuardado.addEventListener('change', () => {         // al elegir un vehículo guardado
            if (selectorGuardado.value !== '') {                    // si eligió uno (no "Cargar uno nuevo")
                vehiculo.aplicar(guardados[Number(selectorGuardado.value)]);  // completa el formulario con sus datos
            }                                                       // fin del if
        });                                                         // fin del listener
    }                                                               // fin del if de selector

    async function cargarHorarios(horaElegida = '') {               // pide los horarios libres del día elegido
        hora.value = horaElegida;                                   // guarda la hora elegida (o vacía)
        contenedor.innerHTML = '';                                  // vacía los horarios anteriores
        if (!fecha.value) {                                         // si no hay fecha elegida
            return;                                                 // no hace nada
        }                                                           // fin del if
        try {                                                       // intenta pedir los horarios y captura errores
            const respuesta = await fetch(`${API}/api/turnos/disponibles?fecha=${encodeURIComponent(fecha.value)}`);  // pide los horarios libres a la API
            const datos = await respuesta.json();                   // convierte la respuesta en objeto
            if (!respuesta.ok) {                                    // si la API respondió con error
                throw new Error(datos.error || 'Error');            // lanza error con el mensaje de la API
            }                                                       // fin del if
            if (datos.horarios_libres.length === 0) {               // si no quedan horarios libres
                contenedor.textContent = 'No hay horarios libres ese día.';  // avisa al usuario
                return;                                             // corta la función
            }                                                       // fin del if
            datos.horarios_libres.forEach((h) => {                  // recorre cada horario libre
                const boton = document.createElement('button');     // crea un botón para el horario
                boton.type = 'button';                              // no envía el formulario
                boton.className = 'chip' + (h === horaElegida ? ' seleccionado' : '');  // marca el horario si es el elegido
                boton.textContent = h;                              // texto del botón: la hora
                boton.addEventListener('click', () => {             // al hacer clic en el horario
                    contenedor.querySelectorAll('.chip').forEach((c) => c.classList.remove('seleccionado'));  // quita la marca de todos
                    boton.classList.add('seleccionado');            // marca el que se eligió
                    hora.value = h;                                 // guarda la hora en el campo escondido
                });                                                 // fin del listener
                contenedor.appendChild(boton);                      // agrega el botón al contenedor
            });                                                     // fin del recorrido
        } catch (e) {                                               // si falló la llamada o el procesamiento
            contenedor.textContent = 'No pudimos cargar los horarios. Probá de nuevo.';  // avisa al usuario
        }                                                           // fin del try/catch
    }                                                               // fin de cargarHorarios

    fecha.addEventListener('change', () => cargarHorarios(''));     // al cambiar la fecha, carga los horarios sin elegir ninguno

    llenarSelector();                                               // llena el selector al cargar la página
    if (fecha.value) {                                              // si ya había una fecha (por ejemplo, tras un error)
        cargarHorarios(hora.value);                                 // carga los horarios manteniendo la hora elegida
    }                                                               // fin del if
})();                                                               // fin de la función que se ejecuta sola
</script>

<?php fin_html(); ?>
