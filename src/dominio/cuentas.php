<?php                                                                 // abre el bloque de código PHP

require_once __DIR__ . '/../integraciones/brevo.php';               // incluye el envío de mails con Brevo (una sola vez)

// Clave: 8 caracteres o más, con al menos una minúscula, una mayúscula, un número y un símbolo
function clave_valida(string $clave): bool                          // indica si la clave cumple las reglas de seguridad
{                                                                   // inicio de clave_valida
    return preg_match('/^(?=.*\p{Ll})(?=.*\p{Lu})(?=.*\p{N})(?=.*[^\p{L}\p{N}]).{8,}$/su', $clave) === 1;  // verifica con una expresión regular que tenga minúscula, mayúscula, número, símbolo y 8+ caracteres
}                                                                   // fin de clave_valida

// Crea un token de verificación de un solo uso (vence en 24 horas) y devuelve el token en claro.
// Un nuevo token invalida los anteriores que no se usaron.
function crear_token_verificacion(PDO $pdo, int $idUsuario): string  // crea el token de verificación y lo devuelve como texto
{                                                                   // inicio de crear_token_verificacion
    $token = bin2hex(random_bytes(32));                             // genera un token aleatorio de 64 caracteres hexadecimales

    $pdo->prepare('DELETE FROM tokens_verificacion WHERE id_usuario = ? AND usado_en IS NULL')  // prepara el borrado de tokens viejos sin usar
        ->execute([$idUsuario]);                                    // ejecuta el borrado para ese usuario
    // Inserta el token nuevo: guarda el hash, la fecha actual y vence en 24 horas
    $pdo->prepare(
        'INSERT INTO tokens_verificacion (token_hash, id_usuario, creado_en, expira_en) ' .  // columnas del token
        'VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR))'  // valores: vencimiento a 24 horas desde ahora
    )->execute([hash('sha256', $token), $idUsuario]);               // ejecuta el INSERT guardando solo el hash del token

    return $token;                                                  // devuelve el token en claro para mandarlo por mail
}                                                                   // fin de crear_token_verificacion

function enviar_verificacion_mail(string $nombre, string $email, string $token): bool  // arma y envía el mail de verificación
{                                                                   // inicio de enviar_verificacion_mail
    $appUrl = rtrim(getenv('APP_URL') ?: 'http://localhost:8000', '/');  // toma la URL de la app sin barra final, o localhost por defecto
    $enlace = htmlspecialchars($appUrl . '/verificar?token=' . $token, ENT_QUOTES);  // arma el enlace de verificación escapado para HTML
    $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES);          // escapa el nombre para evitar inyección de HTML

    // Arma el HTML del mail: contenedor, encabezado con el nombre del taller, bloque blanco con saludo y botón de verificación
    $html = '<div style="font-family:Inter,Arial,sans-serif;max-width:560px;margin:0 auto;background:#F2F2F2;padding:24px;">'  // contenedor externo del mail
        . '<div style="background:#171717;color:#FFFFFF;padding:16px 20px;border-left:4px solid #E63946;font-weight:800;letter-spacing:.08em;">TALLER GÓMEZ</div>'  // encabezado con el nombre del taller
        . '<div style="background:#FFFFFF;padding:24px 20px;color:#171717;">'  // bloque blanco con el contenido
        . '<h2 style="margin:0 0 12px;">Confirmá tu email</h2>'     // título del mail
        . '<p>Hola ' . $nombreSeguro . ', para activar tu cuenta hacé clic en el botón. El enlace vence en 24 horas.</p>'  // saludo con el nombre y aviso de vencimiento
        . '<a href="' . $enlace . '" style="display:block;text-align:center;background:#E63946;color:#FFFFFF;text-decoration:none;font-weight:700;padding:14px;border-radius:8px;">Verificar mi cuenta</a>'  // botón con el enlace de verificación
        . '</div></div>';                                           // cierra los contenedores del mail

    return enviar_mail_brevo($email, 'Confirmá tu cuenta', $html);  // envía el mail a la dirección del usuario y devuelve si salió bien
}                                                                   // fin de enviar_verificacion_mail
