<?php                                                                 // abre el bloque de código PHP

// Máximo de fallos permitidos dentro de la ventana de tiempo
const MAX_INTENTOS_LOGIN = 5;                                       // cantidad máxima de fallos permitidos
const VENTANA_LOGIN_MINUTOS = 15;                                   // período en minutos en el que se cuentan los fallos

// IP real del cliente. Detrás de un proxy, la IP real viene en X-Forwarded-For.
// Solo confiamos en ese encabezado si TRUST_PROXY=1, porque si no, cualquiera puede falsearlo.
function ip_cliente(): string                                       // devuelve la IP del cliente como texto
{                                                                   // inicio de ip_cliente
    $config = require __DIR__ . '/../../config/config.php';         // carga la configuración para saber si confiar en el proxy

    if ($config['trust_proxy'] && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {  // si se confía en el proxy y el encabezado existe
        return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);  // toma la primera IP de la lista y quita espacios
    }                                                               // fin del if
    return $_SERVER['REMOTE_ADDR'];                                 // si no, usa la IP directa de la conexión
}                                                                   // fin de ip_cliente

// ¿Esta IP superó el límite de fallos recientes?
function login_bloqueado(PDO $pdo, string $ip): bool                // indica si la IP está bloqueada por demasiados fallos
{                                                                   // inicio de login_bloqueado
    // Calculamos la fecha con PHP para usar la misma zona horaria al guardar y al comparar
    $desde = (new DateTime())->modify('-' . VENTANA_LOGIN_MINUTOS . ' minutes')->format('Y-m-d H:i:s');  // fecha de inicio de la ventana: hace 15 minutos

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM intentos_login WHERE ip = ? AND creado_en > ?");  // prepara el conteo de fallos de esa IP en la ventana
    $stmt->execute([$ip, $desde]);                                  // ejecuta el conteo con la IP y la fecha de inicio

    return (int) $stmt->fetchColumn() >= MAX_INTENTOS_LOGIN;        // bloqueado si la cantidad de fallos llega al máximo
}                                                                   // fin de login_bloqueado

// Guarda un fallo de login para esta IP
function registrar_fallo_login(PDO $pdo, string $ip): void          // guarda un intento fallido (no devuelve nada)
{                                                                   // inicio de registrar_fallo_login
    $stmt = $pdo->prepare("INSERT INTO intentos_login (ip, creado_en) VALUES (?, ?)");  // prepara el INSERT del fallo
    $stmt->execute([$ip, (new DateTime())->format('Y-m-d H:i:s')]); // guarda la IP con la fecha y hora actual
}                                                                   // fin de registrar_fallo_login

// Un login correcto borra los fallos previos de esa IP
function limpiar_fallos_login(PDO $pdo, string $ip): void          // borra los fallos de esa IP (no devuelve nada)
{                                                                   // inicio de limpiar_fallos_login
    $stmt = $pdo->prepare("DELETE FROM intentos_login WHERE ip = ?");  // prepara el borrado de los fallos de la IP
    $stmt->execute([$ip]);                                          // ejecuta el borrado
}                                                                   // fin de limpiar_fallos_login
