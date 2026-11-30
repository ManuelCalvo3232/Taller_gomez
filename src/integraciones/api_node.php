<?php                                                                 // abre el bloque de código PHP

// Llama a un endpoint POST de la API de Node con el token de la sesión.
// Devuelve el campo "enviado" de la respuesta, o false si la llamada falló.
// Un fallo no interrumpe el flujo del taller: solo queda registrado en el log.
function llamar_api_enviar(string $ruta, string $token, string $apiUrl): bool  // hace la llamada POST a la API y devuelve si se envió
{                                                                   // inicio de llamar_api_enviar
    if ($token === '') {                                            // si no hay token para autenticarse
        return false;                                               // no se puede llamar: devuelve falso
    }                                                               // fin del if

    $ch = curl_init($apiUrl . $ruta);                               // crea el cliente cURL apuntando a la URL completa
    curl_setopt_array($ch, [                                        // configura varias opciones de cURL a la vez
        CURLOPT_POST => true,                                       // usa el método POST
        CURLOPT_RETURNTRANSFER => true,                             // devuelve la respuesta como texto en vez de imprimirla
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],  // envía el token como encabezado de autorización
        CURLOPT_TIMEOUT => 10,                                      // corta si tarda más de 10 segundos
    ]);                                                             // cierra la configuración

    $respuesta = curl_exec($ch);                                    // ejecuta la llamada y guarda la respuesta
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);                // obtiene el código HTTP de la respuesta
    curl_close($ch);                                                // cierra el cliente cURL

    if ($respuesta === false || $codigo !== 200) {                  // si hubo error de conexión o el código no es 200
        error_log("Llamada a $ruta falló (HTTP $codigo)");          // registra el fallo en el log del servidor
        return false;                                               // devuelve falso
    }                                                               // fin del if

    $datos = json_decode($respuesta, true);                         // convierte la respuesta JSON en arreglo
    return ($datos['enviado'] ?? false) === true;                   // devuelve verdadero solo si el campo enviado es true
}                                                                   // fin de llamar_api_enviar

// Aviso al cliente de que el auto está listo
function notificar_listo_api(int $idTrabajo, string $token, string $apiUrl): bool  // pide a la API que avise que el trabajo está listo
{                                                                   // inicio de notificar_listo_api
    return llamar_api_enviar("/api/trabajos/$idTrabajo/notificar-listo", $token, $apiUrl);  // llama al endpoint de notificación del trabajo
}                                                                   // fin de notificar_listo_api

// Aviso al cliente con el detalle del presupuesto
function notificar_presupuesto_api(int $idPresupuesto, string $token, string $apiUrl): bool  // pide a la API que envíe el presupuesto
{                                                                   // inicio de notificar_presupuesto_api
    return llamar_api_enviar("/api/presupuestos/$idPresupuesto/notificar", $token, $apiUrl);  // llama al endpoint de notificación del presupuesto
}                                                                   // fin de notificar_presupuesto_api
