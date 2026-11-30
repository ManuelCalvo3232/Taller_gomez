<?php                                                                 // abre el bloque de código PHP

const TIPOS_VEHICULO = ['auto', 'moto'];                            // tipos de vehículo válidos

// Mayúsculas y sin espacios ni guiones: "A 123 BCD" queda como "A123BCD"
function normalizar_patente(string $patente): string                // devuelve la patente normalizada
{                                                                   // inicio de normalizar_patente
    return strtoupper(preg_replace('/[\s\-]+/', '', $patente));     // quita espacios y guiones y pasa a mayúsculas
}                                                                   // fin de normalizar_patente

// Auto: AB123CD (nueva) o ABC123 (vieja)
// Moto: A123BCD (nueva) o 123BCD (vieja)
function patente_valida(string $tipo, string $patente): bool        // indica si la patente tiene el formato correcto según el tipo
{                                                                   // inicio de patente_valida
    $patron = $tipo === 'moto'                                      // elige la expresión según sea moto
        ? '/^([A-Z]\d{3}[A-Z]{3}|\d{3}[A-Z]{3})$/'                  // patrón de patente de moto (nueva o vieja)
        : '/^([A-Z]{2}\d{3}[A-Z]{2}|[A-Z]{3}\d{3})$/';              // patrón de patente de auto (nueva o vieja)

    return preg_match($patron, $patente) === 1;                     // verdadero si la patente coincide con el patrón
}                                                                   // fin de patente_valida

// Catálogo para el formulario: marcas y modelos (con su tipo), tomados de la base
function catalogo_vehiculos(PDO $pdo): array                        // arma el catálogo de marcas y modelos
{                                                                   // inicio de catalogo_vehiculos
    $marcas = $pdo->query('SELECT id_marca, nombre FROM marcas ORDER BY nombre')->fetchAll();      // trae todas las marcas ordenadas por nombre
    $modelos = $pdo->query('SELECT id_modelo, id_marca, tipo, nombre FROM modelos ORDER BY nombre')->fetchAll();  // trae todos los modelos ordenados por nombre

    return [                                                        // devuelve el catálogo con dos listas
        'marcas' => array_map(fn (array $m): array => [             // convierte cada marca al formato del formulario
            'id' => (int) $m['id_marca'],                           // id de la marca como número
            'nombre' => $m['nombre'],                               // nombre de la marca
        ], $marcas),                                                // cierra la conversión de marcas
        'modelos' => array_map(fn (array $m): array => [            // convierte cada modelo al formato del formulario
            'id' => (int) $m['id_modelo'],                          // id del modelo como número
            'marca' => (int) $m['id_marca'],                        // id de la marca a la que pertenece
            'tipo' => $m['tipo'],                                   // si es auto o moto
            'nombre' => $m['nombre'],                               // nombre del modelo
        ], $modelos),                                               // cierra la conversión de modelos
    ];                                                              // cierra el catálogo
}                                                                   // fin de catalogo_vehiculos

// Pasa una fila de vehiculos a los valores del formulario.
// Si no hay marca o modelo de la lista, el formulario muestra "Otra" con el texto guardado.
function valores_formulario_vehiculo(array $fila): array            // convierte una fila de la base a valores del formulario
{                                                                   // inicio de valores_formulario_vehiculo
    return [                                                        // devuelve los valores listos para el formulario
        'tipo' => $fila['tipo'],                                    // tipo del vehículo
        'patente' => $fila['patente'],                              // patente tal como está guardada
        'marca_id' => $fila['id_marca'] !== null ? (string) $fila['id_marca'] : 'otra',  // id de la marca, o "otra" si no está en la lista
        'marca_otra' => (string) ($fila['marca_otra'] ?? ''),       // texto de la marca escrita a mano (o vacío)
        'modelo_id' => $fila['id_modelo'] !== null ? (string) $fila['id_modelo'] : 'otro',  // id del modelo, o "otro" si no está en la lista
        'modelo_otro' => (string) ($fila['modelo_otro'] ?? ''),     // texto del modelo escrito a mano (o vacío)
        'anio' => (string) $fila['anio'],                           // año como texto
        'kilometros' => (string) $fila['kilometros'],               // kilómetros como texto
        'cilindrada' => (string) ($fila['cilindrada'] ?? ''),       // cilindrada como texto (o vacío)
    ];                                                              // cierra los valores del formulario
}                                                                   // fin de valores_formulario_vehiculo

// Valida los datos de un vehículo (alta o edición).
// Marca y modelo: de la lista, o "otra" / "otro" con texto libre.
// Devuelve [errores, datos normalizados]. Si hay errores, los datos no se usan.
function validar_vehiculo(PDO $pdo, array $v): array                // valida el vehículo y devuelve errores y datos limpios
{                                                                   // inicio de validar_vehiculo
    $errores = [];                                                  // lista de mensajes de error, vacía al principio
    $tipo = in_array($v['tipo'] ?? '', TIPOS_VEHICULO, true) ? $v['tipo'] : 'auto';  // usa el tipo recibido si es válido, si no auto
    $patente = normalizar_patente((string) ($v['patente'] ?? ''));  // normaliza la patente recibida
    $marcaId = (string) ($v['marca_id'] ?? '');                     // id de marca elegido en el formulario
    $modeloId = (string) ($v['modelo_id'] ?? '');                   // id de modelo elegido en el formulario
    $marcaOtra = trim((string) ($v['marca_otra'] ?? ''));           // marca escrita a mano, sin espacios sobrantes
    $modeloOtro = trim((string) ($v['modelo_otro'] ?? ''));         // modelo escrito a mano, sin espacios sobrantes

    $idMarca = null;                                                // id de la marca de la lista (nulo si es libre)
    $idModelo = null;                                               // id del modelo de la lista (nulo si es libre)
    $marcaOtraDato = null;                                          // texto de marca libre a guardar (nulo si no aplica)
    $modeloOtroDato = null;                                         // texto de modelo libre a guardar (nulo si no aplica)
    $nombreMarca = '';                                              // nombre final de la marca, para armar el modelo completo
    $nombreModelo = '';                                             // nombre final del modelo

    if ($marcaId === 'otra') {                                      // si eligió "Otra marca"
        if ($marcaOtra === '' || mb_strlen($marcaOtra) > 60) {      // si está vacía o es demasiado larga
            $errores[] = 'Escribí la marca (hasta 60 caracteres).'; // agrega el error
        }                                                           // fin del if
        $marcaOtraDato = $marcaOtra;                                // guarda el texto de la marca libre
        $nombreMarca = $marcaOtra;                                  // usa ese texto como nombre de la marca
    } else {                                                        // si eligió una marca de la lista
        $idMarca = filter_var($marcaId, FILTER_VALIDATE_INT) ?: null;  // valida que el id sea un entero, si no nulo
        $stmt = $pdo->prepare('SELECT nombre FROM marcas WHERE id_marca = ?');  // prepara la búsqueda de la marca
        $stmt->execute([$idMarca ?? 0]);                            // busca la marca (0 si no hay id válido)
        $nombreMarca = (string) $stmt->fetchColumn();               // toma el nombre (vacío si no existe)
        if ($nombreMarca === '') {                                  // si la marca no existe en la lista
            $errores[] = 'Elegí una marca de la lista o "Otra marca".';  // agrega el error
        }                                                           // fin del if
    }                                                               // fin del if de marca

    // Con marca "otra" el modelo también es libre
    if ($marcaId === 'otra' || $modeloId === 'otro') {              // si la marca o el modelo son libres
        if ($modeloOtro === '' || mb_strlen($modeloOtro) > 80) {    // si el modelo está vacío o es demasiado largo
            $errores[] = 'Escribí el modelo (hasta 80 caracteres).';  // agrega el error
        }                                                           // fin del if
        $modeloOtroDato = $modeloOtro;                              // guarda el texto del modelo libre
        $nombreModelo = $modeloOtro;                                // usa ese texto como nombre del modelo
    } else {                                                        // si eligió un modelo de la lista
        $idModelo = filter_var($modeloId, FILTER_VALIDATE_INT) ?: null;  // valida que el id sea un entero, si no nulo
        // El modelo tiene que ser de esa marca y del tipo elegido
        $stmt = $pdo->prepare('SELECT nombre FROM modelos WHERE id_modelo = ? AND id_marca = ? AND tipo = ?');  // busca el modelo con marca y tipo
        $stmt->execute([$idModelo ?? 0, $idMarca ?? 0, $tipo]);     // ejecuta la búsqueda con los ids y el tipo
        $nombreModelo = (string) $stmt->fetchColumn();              // toma el nombre (vacío si no coincide)
        if ($nombreModelo === '') {                                 // si el modelo no coincide con la marca y el tipo
            $errores[] = 'Elegí un modelo de la lista o "Otro modelo".';  // agrega el error
        }                                                           // fin del if
    }                                                               // fin del if de modelo

    $modelo = trim($nombreMarca . ' ' . $nombreModelo);             // arma el texto para mostrar: "Marca Modelo"

    if (!patente_valida($tipo, $patente)) {                         // si la patente no tiene el formato correcto
        $errores[] = $tipo === 'moto'                               // elige el mensaje según el tipo
            ? 'La patente de la moto no es válida. Ejemplos: A123BCD o 123BCD.'   // mensaje para motos
            : 'La patente del auto no es válida. Ejemplos: AB123CD o ABC123.';    // mensaje para autos
    }                                                               // fin del if

    $anioMax = (int) date('Y') + 1;                                 // el año máximo permitido es el próximo año
    $anio = filter_var($v['anio'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1950, 'max_range' => $anioMax]]);  // valida que el año sea entero entre 1950 y el máximo
    if ($anio === false) {                                          // si el año no es válido
        $errores[] = "El año debe estar entre 1950 y $anioMax.";    // agrega el error
    }                                                               // fin del if

    $km = filter_var($v['kilometros'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);  // valida que los kilómetros sean un entero mayor o igual a 0
    if ($km === false) {                                            // si los kilómetros no son válidos
        $errores[] = 'Los kilómetros tienen que ser un número mayor o igual a 0.';  // agrega el error
    }                                                               // fin del if

    $cilindrada = null;                                             // por defecto no hay cilindrada (solo aplica a motos)
    if ($tipo === 'moto') {                                         // si es una moto
        $cilindrada = filter_var($v['cilindrada'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 50, 'max_range' => 3000]]);  // valida que esté entre 50 y 3000 cc
        if ($cilindrada === false) {                                // si la cilindrada no es válida
            $errores[] = 'La cilindrada tiene que estar entre 50 y 3000 cc.';  // agrega el error
        }                                                           // fin del if
    }                                                               // fin del if de moto

    return [$errores, [                                             // devuelve la lista de errores y los datos limpios
        'tipo' => $tipo,                                            // tipo validado
        'patente' => $patente,                                      // patente normalizada
        'id_marca' => $idMarca,                                     // id de marca de la lista (o nulo)
        'id_modelo' => $idModelo,                                   // id de modelo de la lista (o nulo)
        'marca_otra' => $marcaOtraDato,                             // marca libre (o nulo)
        'modelo_otro' => $modeloOtroDato,                           // modelo libre (o nulo)
        'modelo' => $modelo,                                        // texto para mostrar "Marca Modelo"
        'anio' => $anio,                                            // año validado
        'kilometros' => $km,                                        // kilómetros validados
        'cilindrada' => $cilindrada,                                // cilindrada validada (o nulo si no es moto)
    ]];                                                             // cierra los datos y el arreglo de respuesta
}                                                                   // fin de validar_vehiculo
