<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (inicia la sesión y las funciones CSRF)

// Cerrar sesión solo por POST con token CSRF: un enlace de otra página no debería poder cerrarla
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {                        // si la petición no es POST
    header('Location: panel');                                      // redirige al panel sin cerrar nada
    exit;                                                           // corta la ejecución
}                                                                   // fin del if
csrf_verificar();                                                   // valida el token CSRF del formulario

// 1. Invalidar el token de la API en la base (solo guardamos su hash)
if (!empty($_SESSION['api_token'])) {                               // si hay un token de API guardado en la sesión
    try {                                                           // intenta borrarlo de la base
        $pdo = conectar();                                          // abre la conexión a la base
        $stmt = $pdo->prepare("DELETE FROM tokens_api WHERE token_hash = ?");  // prepara el borrado del token por su hash
        $stmt->execute([hash('sha256', $_SESSION['api_token'])]);   // calcula el hash SHA-256 del token y ejecuta el borrado
    } catch (PDOException $e) {                                     // si falla la base
        error_log($e->getMessage());                                // registra el error en el log del servidor sin cortar el logout
    }                                                               // fin del try/catch
}                                                                   // fin del if

// 2. Vaciar la sesión y borrar la cookie del navegador
$_SESSION = [];                                                     // vacía todos los datos de la sesión
$params = session_get_cookie_params();                              // obtiene los parámetros actuales de la cookie de sesión
setcookie(session_name(), '', [                                     // envía una cookie vacía con fecha pasada para borrarla
    'expires' => time() - 42000,                                    // fecha en el pasado: el navegador la elimina
    'path' => $params['path'],                                      // misma ruta que la cookie original
    'domain' => $params['domain'],                                  // mismo dominio que la cookie original
    'secure' => $params['secure'],                                  // misma regla de HTTPS que la cookie original
    'httponly' => $params['httponly'],                              // misma protección httponly que la cookie original
    'samesite' => $params['samesite'] ?? 'Lax',                     // misma regla samesite, o Lax si no está definida
]);                                                                 // cierra la llamada a setcookie
session_destroy();                                                  // destruye la sesión en el servidor

header('Location: login');                                          // redirige a la página de login
exit;                                                               // corta la ejecución
