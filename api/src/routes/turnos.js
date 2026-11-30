import { Router } from 'express';                                 // importa Router de Express para crear rutas
import { pool } from '../db.js';                                   // importa el pool de conexiones a la base
import { HORARIOS, fechaValida } from '../lib/fechas.js';          // importa la lista de horarios y la validación de fechas

const router = Router();                                           // crea un router para agrupar las rutas de turnos

// GET /api/turnos/disponibles?fecha=2026-11-16
router.get('/disponibles', async (req, res, next) => {             // define la ruta GET /disponibles; async porque consulta la base
  try {                                                            // intenta ejecutar el bloque y captura errores
    const { fecha } = req.query;                                   // toma el parámetro fecha de la URL

    if (!fechaValida(fecha)) {                                     // si la fecha no tiene formato o no existe
      return res.status(400).json({ error: 'La fecha debe tener formato AAAA-MM-DD y ser válida' });  // responde 400 con el error
    }                                                              // fin del if de validación

    // Consulta parametrizada: la fecha nunca se concatena en el SQL
    const [ocupados] = await pool.execute(                         // ejecuta la consulta y espera el resultado
      "SELECT DATE_FORMAT(fecha_hora, '%H:%i') AS hora FROM turnos WHERE DATE(fecha_hora) = ?",  // busca las horas ya reservadas ese día
      [fecha]                                                      // reemplaza el ? por la fecha recibida
    );                                                             // cierra la consulta

    const ocupadosSet = new Set(ocupados.map((fila) => fila.hora)); // convierte las horas ocupadas en un conjunto para buscar rápido
    const libres = HORARIOS.filter((hora) => !ocupadosSet.has(hora));  // deja solo los horarios que no están ocupados

    res.json({ fecha, horarios_libres: libres });                  // responde con la fecha y la lista de horarios libres
  } catch (err) {                                                  // si algo falló en el bloque try
    next(err);                                                     // pasa el error al manejador de errores de Express
  }                                                                // fin del try/catch
});                                                                // fin de la ruta

export default router;                                             // exporta el router para usarlo en el servidor
