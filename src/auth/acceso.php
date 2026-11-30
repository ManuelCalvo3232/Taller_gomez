<?php                                                                 // abre el bloque de código PHP

// Carga la sesión y las funciones CSRF
require_once __DIR__ . '/csrf.php';                                 // incluye csrf.php una sola vez (inicia la sesión)

// Cualquier página protegida empieza con requerir_login() o requerir_rol()

function requerir_login(): void                                     // exige que haya un usuario logueado (no devuelve nada)
{                                                                   // inicio de requerir_login
    if (!isset($_SESSION['usuario_id'])) {                          // si no hay usuario_id guardado en la sesión
        header('Location: login');                                  // redirige a la página de login
        exit;                                                       // corta la ejecución
    }                                                               // fin del if
}                                                                   // fin de requerir_login

function requerir_rol(string ...$roles): void                       // exige que el usuario tenga alguno de los roles recibidos
{                                                                   // inicio de requerir_rol
    requerir_login();                                               // primero verifica que haya sesión iniciada

    // strict = true: compara tipos además de valores
    if (!in_array($_SESSION['rol'], $roles, true)) {                // si el rol del usuario no está en la lista permitida
        http_response_code(403);                                    // responde con código 403 (prohibido)
        exit('No tenés permiso para ver esta página.');             // muestra el mensaje y corta la ejecución
    }                                                               // fin del if
}                                                                   // fin de requerir_rol
