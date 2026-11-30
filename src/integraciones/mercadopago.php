<?php                                                                 // abre el bloque de código PHP

// Mercado Pago (Checkout Pro). Usa MP_ACCESS_TOKEN: en sandbox es el token de prueba (TEST-...).

// Llamada a la API de Mercado Pago. Devuelve los datos o lanza RuntimeException si falla.
function mp_request(string $metodo, string $ruta, ?array $cuerpo = null): array  // hace un pedido a Mercado Pago y devuelve un arreglo
{                                                                   // inicio de mp_request
    $token = getenv('MP_ACCESS_TOKEN') ?: '';                       // toma el token de Mercado Pago del entorno
    if ($token === '') {                                            // si no está configurado
        throw new RuntimeException('Falta MP_ACCESS_TOKEN');        // lanza error explicando que falta el token
    }                                                               // fin del if

    $ch = curl_init('https://api.mercadopago.com' . $ruta);         // crea el cliente cURL con la URL base y la ruta pedida
    $opciones = [                                                   // arma las opciones básicas de la llamada
        CURLOPT_CUSTOMREQUEST => $metodo,                           // usa el método HTTP recibido (GET, POST, etc.)
        CURLOPT_RETURNTRANSFER => true,                             // devuelve la respuesta como texto
        CURLOPT_TIMEOUT => 15,                                      // corta si tarda más de 15 segundos
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],  // encabezados de autenticación y tipo JSON
    ];                                                              // cierra el arreglo de opciones
    if ($cuerpo !== null) {                                         // si se mandó un cuerpo para enviar
        $opciones[CURLOPT_POSTFIELDS] = json_encode($cuerpo);       // lo convierte a JSON y lo agrega a las opciones
    }                                                               // fin del if
    curl_setopt_array($ch, $opciones);                              // aplica todas las opciones a cURL

    $respuesta = curl_exec($ch);                                    // ejecuta la llamada y guarda la respuesta
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);                // obtiene el código HTTP
    curl_close($ch);                                                // cierra el cliente cURL

    if ($respuesta === false) {                                     // si no hubo respuesta (error de conexión)
        throw new RuntimeException('No se pudo conectar con Mercado Pago');  // lanza error de conexión
    }                                                               // fin del if
    $datos = json_decode($respuesta, true) ?? [];                   // convierte la respuesta JSON en arreglo, o arreglo vacío si no se puede
    if ($codigo < 200 || $codigo >= 300) {                          // si el código HTTP no es de éxito
        throw new RuntimeException("Mercado Pago respondió $codigo: " . ($datos['message'] ?? 'error'));  // lanza error con el mensaje que mandó Mercado Pago
    }                                                               // fin del if
    return $datos;                                                  // devuelve los datos de la respuesta
}                                                                   // fin de mp_request

// Crea la preferencia de pago. external_reference es el id del pago en nuestra base,
// así el webhook sabe a qué cobro corresponde.
function mp_crear_preferencia(int $idPago, string $titulo, float $monto): array  // crea la preferencia de cobro en Mercado Pago
{                                                                   // inicio de mp_crear_preferencia
    $appUrl = rtrim(getenv('APP_URL') ?: 'http://localhost:8000', '/');  // toma la URL de la app sin barra final

    return mp_request('POST', '/checkout/preferences', [            // envía el pedido POST para crear la preferencia
        'items' => [[                                               // lista de productos a cobrar
            'title' => $titulo,                                     // nombre que verá el cliente en el cobro
            'quantity' => 1,                                        // cantidad: siempre 1
            'currency_id' => 'ARS',                                 // moneda: pesos argentinos
            'unit_price' => round($monto, 2),                       // precio redondeado a 2 decimales
        ]],                                                         // cierra el ítem
        'external_reference' => (string) $idPago,                   // id del pago en nuestra base, como texto
        'back_urls' => [                                            // a dónde vuelve el cliente según el resultado
            'success' => "$appUrl/pago_retorno",                    // pago aprobado
            'failure' => "$appUrl/pago_retorno",                    // pago rechazado
            'pending' => "$appUrl/pago_retorno",                    // pago pendiente
        ],                                                          // cierra las URLs de retorno
        'auto_return' => 'approved',                                // vuelve automáticamente cuando el pago es aprobado
        'notification_url' => "$appUrl/webhook_pagos",              // URL que Mercado Pago llama con los avisos del pago
    ]);                                                             // cierra la llamada y devuelve la preferencia
}                                                                   // fin de mp_crear_preferencia

// Consulta un pago directamente a la API. Así no hace falta confiar en el aviso del webhook.
function mp_obtener_pago(string $idPago): array                     // consulta los datos de un pago en Mercado Pago
{                                                                   // inicio de mp_obtener_pago
    return mp_request('GET', '/v1/payments/' . rawurlencode($idPago));  // pide el pago por su id, escapando el texto
}                                                                   // fin de mp_obtener_pago

// En sandbox se usa la URL de prueba. Con MP_SANDBOX=0 se usa la de producción.
function mp_url_pago(array $preferencia): string                    // devuelve la URL de pago según el entorno
{                                                                   // inicio de mp_url_pago
    return getenv('MP_SANDBOX') === '0' ? $preferencia['init_point'] : $preferencia['sandbox_init_point'];  // producción si MP_SANDBOX es 0, si no sandbox
}                                                                   // fin de mp_url_pago
