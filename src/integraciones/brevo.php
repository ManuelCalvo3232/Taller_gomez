<?php                                                                 // abre el bloque de código PHP

// Envío de mails desde PHP con la API de Brevo.
// Usa las mismas variables que la API Node: BREVO_API_KEY y MAIL_FROM_EMAIL.
function enviar_mail_brevo(string $destino, string $asunto, string $html): bool  // envía un mail HTML y devuelve si salió bien
{                                                                   // inicio de enviar_mail_brevo
    $apiKey = getenv('BREVO_API_KEY') ?: '';                        // toma la clave de Brevo del entorno o texto vacío
    $remitenteEmail = getenv('MAIL_FROM_EMAIL') ?: '';              // toma el email del remitente del entorno
    $remitenteNombre = getenv('MAIL_FROM_NAME') ?: 'Taller Gómez';  // toma el nombre del remitente o usa Taller Gómez

    if ($apiKey === '' || $remitenteEmail === '') {                 // si falta la clave o el remitente
        error_log('Brevo: faltan BREVO_API_KEY o MAIL_FROM_EMAIL');  // registra el problema en el log
        return false;                                               // no envía y devuelve falso
    }                                                               // fin del if

    $cuerpo = json_encode([                                         // arma el cuerpo del pedido en formato JSON
        'sender' => ['email' => $remitenteEmail, 'name' => $remitenteNombre],  // datos del remitente
        'to' => [['email' => $destino]],                            // lista de destinatarios
        'subject' => $asunto,                                       // asunto del mail
        'htmlContent' => $html,                                     // contenido HTML del mail
    ]);                                                             // cierra el arreglo y lo convierte a JSON

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');         // crea el cliente cURL apuntando al endpoint de envío de Brevo
    curl_setopt_array($ch, [                                        // configura las opciones de cURL
        CURLOPT_POST => true,                                       // usa el método POST
        CURLOPT_RETURNTRANSFER => true,                             // devuelve la respuesta como texto
        CURLOPT_HTTPHEADER => [                                     // encabezados del pedido
            'api-key: ' . $apiKey,                                  // clave de autenticación de Brevo
            'Content-Type: application/json',                       // el cuerpo es JSON
            'Accept: application/json',                             // pide respuesta en JSON
        ],                                                          // cierra los encabezados
        CURLOPT_POSTFIELDS => $cuerpo,                              // el cuerpo del pedido
        CURLOPT_TIMEOUT => 10,                                      // corta si tarda más de 10 segundos
    ]);                                                             // cierra la configuración

    $respuesta = curl_exec($ch);                                    // ejecuta el envío y guarda la respuesta
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);                // obtiene el código HTTP
    curl_close($ch);                                                // cierra el cliente cURL

    if ($respuesta === false || $codigo < 200 || $codigo >= 300) {  // si hubo error de conexión o el código no es de éxito (2xx)
        error_log("Brevo HTTP $codigo: " . var_export($respuesta, true));  // registra el error en el log
        return false;                                               // devuelve falso
    }                                                               // fin del if

    return true;                                                    // el mail se envió correctamente
}                                                                   // fin de enviar_mail_brevo
