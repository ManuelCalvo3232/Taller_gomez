import 'dotenv/config';                                  // carga las variables del archivo .env en process.env
import mysql from 'mysql2/promise';                       // importa el cliente MySQL con soporte de promesas

// Pool de conexiones: reutiliza conexiones en vez de abrir una por cada pedido
export const pool = mysql.createPool({                    // crea el pool y lo exporta para usarlo en otros archivos
  host: process.env.DB_HOST ?? 'localhost',               // servidor de la base; si no hay variable, usa localhost
  database: process.env.DB_NAME ?? 'taller_gomez',        // nombre de la base; por defecto taller_gomez
  user: process.env.DB_USER,                              // usuario de la base, tomado del entorno
  password: process.env.DB_PASS,                          // contraseña de la base, tomada del entorno
  charset: 'utf8mb4',                                     // codificación que permite acentos y emojis
  waitForConnections: true,                               // si no hay conexiones libres, espera en vez de fallar
  connectionLimit: 10,                                    // máximo de 10 conexiones abiertas a la vez
  dateStrings: true                                       // devuelve las fechas como texto, no como objetos Date
});                                                       // cierra la configuración del pool
