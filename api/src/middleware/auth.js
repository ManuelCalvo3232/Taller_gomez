import crypto from 'node:crypto';                                 // importa el módulo de criptografía de Node (para el hash)
import { pool } from '../db.js';                                   // importa el pool de conexiones a la base

// Verifica el token del header "Authorization: Bearer <token>" y, opcionalmente, el rol.
// Uso: router.get('/ruta', requerirRol('mecanico'), handler)
export function requerirRol(...roles) {                            // función que crea el middleware; recibe los roles permitidos
  return async (req, res, next) => {                               // devuelve el middleware real que Express va a ejecutar
    try {                                                          // intenta validar y captura errores
      const header = req.get('Authorization') ?? '';               // toma el encabezado Authorization o texto vacío
      const token = header.startsWith('Bearer ') ? header.slice(7) : '';  // extrae el token si el encabezado empieza con "Bearer "

      if (!token) {                                                // si no llegó ningún token
        return res.status(401).json({ error: 'Falta el token' });  // responde 401 (no autenticado)
      }                                                            // fin del if

      // Mismo hash que en PHP: sha256 en hexadecimal
      const hash = crypto.createHash('sha256').update(token).digest('hex');  // calcula el SHA-256 del token en hexadecimal

      // El rol se lee de usuarios, no del token: si cambia, rige al instante
      const [filas] = await pool.execute(                          // busca el token vigente y el usuario dueño
        `SELECT u.id_usuario, u.nombre, u.rol
         FROM tokens_api t
         JOIN usuarios u ON u.id_usuario = t.id_usuario
         WHERE t.token_hash = ? AND t.expira_en > NOW()`,          // solo tokens cuyo hash coincide y que no vencieron
        [hash]                                                     // reemplaza el ? por el hash calculado
      );                                                           // cierra la consulta

      if (filas.length === 0) {                                    // si no se encontró ningún token válido
        return res.status(401).json({ error: 'Token inválido o vencido' });  // responde 401
      }                                                            // fin del if

      const usuario = filas[0];                                    // toma el primer (único) usuario encontrado

      if (roles.length > 0 && !roles.includes(usuario.rol)) {      // si se pidieron roles y el del usuario no está entre ellos
        return res.status(403).json({ error: 'No tenés permiso para esta acción' });  // responde 403 (prohibido)
      }                                                            // fin del if

      req.usuario = usuario;                                       // guarda el usuario en la petición para que lo use la ruta
      next();                                                      // deja pasar la petición a la siguiente función
    } catch (err) {                                                // si algo falló durante la validación
      next(err);                                                   // pasa el error al manejador de errores de Express
    }                                                              // fin del try/catch
  };                                                               // fin del middleware
}                                                                  // fin de requerirRol
