<?php                                                                 // abre el bloque de código PHP

// Mensajes de un solo uso: se guardan en la sesión antes de redirigir y se muestran una vez.
// Requiere que la sesión ya esté iniciada (csrf.php o acceso.php la inician).

function flash_set(string $mensaje): void                          // guarda un mensaje para mostrarlo después (no devuelve nada)
{                                                                  // inicio de la función flash_set
    $_SESSION['flash'] = $mensaje;                                 // guarda el mensaje en la sesión bajo la clave flash
}                                                                  // fin de flash_set

function flash_get(): string                                       // lee el mensaje guardado y devuelve texto
{                                                                  // inicio de la función flash_get
    $mensaje = $_SESSION['flash'] ?? '';                           // toma el mensaje de la sesión o texto vacío si no hay
    unset($_SESSION['flash']);                                     // borra el mensaje para que se muestre una sola vez
    return $mensaje;                                               // devuelve el mensaje leído
}                                                                  // fin de flash_get
