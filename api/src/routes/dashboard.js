import { Router } from 'express';                                 // importa Router de Express para crear rutas
import { pool } from '../db.js';                                   // importa el pool de conexiones a la base
import { requerirRol } from '../middleware/auth.js';               // importa el middleware que valida token y rol

const router = Router();                                           // crea un router para las rutas del dashboard

// GET /api/dashboard/resumen: métricas de caja, facturación y trabajo por mecánico
// Solo para administradores. Hace tres consultas: facturación por mes, trabajos terminados por mecánico y total de caja.
router.get('/resumen', requerirRol('admin'), async (req, res, next) => {  // ruta GET /resumen, solo para administradores
  try {                                                            // intenta armar el resumen y captura errores
    // Facturación: suma los presupuestos aprobados agrupados por mes de respuesta
    const [facturacion] = await pool.execute(
      `SELECT DATE_FORMAT(fecha_respuesta, '%Y-%m') AS mes, SUM(total) AS total
       FROM presupuestos
       WHERE estado = 'aprobado'
       GROUP BY mes
       ORDER BY mes`
    );                                                             // cierra la consulta de facturación

    // Trabajos por mecánico: cuenta los trabajos listos de cada mecánico
    const [porMecanico] = await pool.execute(
      `SELECT u.nombre, COUNT(*) AS trabajos
       FROM trabajos t
       JOIN usuarios u ON u.id_usuario = t.id_mecanico
       WHERE t.estado = 'listo'
       GROUP BY u.id_usuario, u.nombre
       ORDER BY trabajos DESC`
    );                                                             // cierra la consulta por mecánico

    // Caja: total de presupuestos aprobados (0 si no hay ninguno)
    const [[caja]] = await pool.execute(
      "SELECT COALESCE(SUM(total), 0) AS total FROM presupuestos WHERE estado = 'aprobado'"
    );                                                             // cierra la consulta de caja

    // mysql2 devuelve DECIMAL como texto: lo convertimos a número para el JSON
    res.json({                                                     // responde con el resumen en formato JSON
      caja: Number(caja.total),                                    // total de caja convertido a número
      facturacion_mensual: facturacion.map((f) => ({               // transforma cada mes de facturación
        mes: f.mes,                                                // mantiene el mes
        total: Number(f.total),                                    // convierte el total a número
      })),                                                         // cierra la transformación de facturación
      trabajos_por_mecanico: porMecanico.map((m) => ({             // transforma cada mecánico
        nombre: m.nombre,                                          // mantiene el nombre
        trabajos: Number(m.trabajos),                              // convierte la cantidad a número
      })),                                                         // cierra la transformación de mecánicos
    });                                                            // cierra la respuesta
  } catch (err) {                                                  // si algo falló
    next(err);                                                     // pasa el error al manejador de Express
  }                                                                // fin del try/catch
});                                                                // fin de la ruta

export default router;                                             // exporta el router
