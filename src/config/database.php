<?php                                                                 // abre el bloque de código PHP

function conectar(): PDO                                            // función que abre y devuelve la conexión PDO a la base
{                                                                   // inicio de conectar
    // 1. Leer la configuración (desde el entorno)
    $config = require __DIR__ . '/../../config/config.php';         // carga el arreglo de configuración

    // 2. Armar el DSN
    $dsn = "mysql:host={$config['host']};dbname={$config['base']};charset=utf8mb4";  // arma el texto de conexión con servidor, base y codificación

    // 3. Crear la conexión con las opciones
    $pdo = new PDO($dsn, $config['usuario'], $config['clave'], [    // crea la conexión con DSN, usuario y clave
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,                // los errores se lanzan como excepciones
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,           // los resultados vienen como arreglos asociativos
        // Preparadas reales del lado del servidor, no emuladas por PHP
        PDO::ATTR_EMULATE_PREPARES => false,                        // desactiva la emulación de consultas preparadas
    ]);                                                             // cierra la creación de la conexión

    // 4. Devolver la conexión
    return $pdo;                                                    // entrega la conexión a quien la pidió
}                                                                   // fin de conectar
