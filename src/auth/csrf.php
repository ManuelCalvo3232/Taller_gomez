<?php                                                                 // abre el bloque de código PHP

// ¿La conexión es HTTPS? Directo, o detrás de un proxy como Traefik en Dokploy
$esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')  // true si el servidor reporta HTTPS activo
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');        // o si el proxy avisa que el original fue https

// Cookie de sesión endurecida. Tiene que configurarse antes de session_start()
if (session_status() === PHP_SESSION_NONE) {                        // si todavía no hay sesión iniciada
    ini_set('session.use_strict_mode', '1');                        // no acepta ids de sesión que no hayan sido creados por el servidor
    session_set_cookie_params([                                     // configura la cookie de sesión
        'lifetime' => 0,                                            // dura solo mientras el navegador esté abierto
        'path' => '/',                                              // válida para todo el sitio
        'secure' => $esHttps,      // solo se envía por HTTPS cuando está disponible
        'httponly' => true,        // JavaScript no puede leerla
        'samesite' => 'Lax',       // otros sitios no la mandan en POST cruzados
    ]);                                                             // cierra la configuración de la cookie
    session_start();                                                // inicia la sesión
}                                                                   // fin del if de sesión

function csrf_token(): string                                       // devuelve el token CSRF de la sesión (texto)
{                                                                   // inicio de csrf_token
    if (empty($_SESSION['csrf'])) {                                 // si todavía no hay token guardado
        $_SESSION['csrf'] = bin2hex(random_bytes(32));              // genera 32 bytes aleatorios y los guarda en hexadecimal
    }                                                               // fin del if
    return $_SESSION['csrf'];                                       // devuelve el token
}                                                                   // fin de csrf_token

function csrf_verificar(): void                                     // revisa que el formulario enviado traiga el token correcto
{                                                                   // inicio de csrf_verificar
    $enviado = $_POST['csrf'] ?? '';                                // toma el token enviado por el formulario o texto vacío
    if (!hash_equals($_SESSION['csrf'] ?? '', $enviado)) {          // compara sin revelar diferencias por tiempo; si no coinciden
        http_response_code(403);                                    // responde 403 (prohibido)
        exit('Solicitud inválida. Volvé a cargar la página.');      // muestra el error y corta la ejecución
    }                                                               // fin del if
}                                                                   // fin de csrf_verificar
