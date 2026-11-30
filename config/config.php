<?php                                                                 // abre el bloque de código PHP

// Configuración leída del entorno. No contiene claves: en local van los valores por defecto
// y en Dokploy las variables se definen en el panel del servicio.
return [                                                                // devuelve el arreglo de configuración
    'host' => getenv('DB_HOST') ?: 'localhost',                         // servidor de la base; usa la variable DB_HOST o localhost
    'base' => getenv('DB_NAME') ?: 'taller_gomez',                      // nombre de la base; usa DB_NAME o taller_gomez
    'usuario' => getenv('DB_USER') ?: 'taller_app',                     // usuario de la base; usa DB_USER o taller_app
    'clave' => getenv('DB_PASS') ?: '',                                 // contraseña; usa DB_PASS o vacío

    // URL pública de la API de Node, sin barra final
    'api_url' => getenv('API_URL') ?: 'http://localhost:3000',          // dirección de la API; usa API_URL o localhost:3000

    // true cuando la app está detrás de un proxy (Traefik en Dokploy)
    'trust_proxy' => getenv('TRUST_PROXY') === '1',                     // verdadero solo si la variable TRUST_PROXY vale 1
];                                                                      // cierra el arreglo de configuración
