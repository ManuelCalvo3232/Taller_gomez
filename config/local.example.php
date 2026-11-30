<?php                                                                 // abre el bloque de código PHP
// Copiá este archivo a config/local.php y completá tus datos.
// config/local.php NO se sube al repo (está en .gitignore).
return [                                                                // devuelve el arreglo de configuración
    'host' => 'localhost',                                              // servidor de la base de datos
    'base' => 'taller_gomez',                                           // nombre de la base de datos
    'usuario' => 'taller_app',                                          // usuario de la base de datos
    'clave' => 'la_clave_que_elegiste',                                 // contraseña del usuario (reemplazar por la real)

    // URL pública de la API de Node, sin barra final
    'api_url' => 'http://localhost:3000',                               // dirección donde corre la API de Node
];                                                                      // cierra el arreglo de configuración
