import { Router } from 'express';                                 // importa Router de Express para crear rutas
import { pool } from '../db.js';                                   // importa el pool de conexiones a la base
import { requerirRol } from '../middleware/auth.js';               // importa el middleware que valida token y rol
import { enviarMail, plantillaListo } from '../lib/email.js';      // importa el envío de mails y la plantilla de "vehículo listo"

const router = Router();                                           // crea un router para las rutas de trabajos

// GET /api/trabajos/mios: trabajos activos asignados al mecánico logueado
// La consulta trae el trabajo, la fecha y motivo del turno, y los datos del vehículo.
// Filtra por el mecánico logueado y excluye los trabajos listos o rechazados. Se ordena por fecha del turno.
router.get('/mios', requerirRol('mecanico'), async (req, res, next) => {  // ruta GET /mios, solo para mecánicos
  try {                                                            // intenta consultar y captura errores
    const [trabajos] = await pool.execute(                         // consulta los trabajos activos del mecánico
      `SELECT t.id_trabajo, t.estado, tu.fecha_hora, tu.motivo,
              v.patente, v.modelo, v.anio, v.kilometros
       FROM trabajos t
       JOIN turnos tu ON tu.id_turno = t.id_turno
       JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
       WHERE t.id_mecanico = ? AND t.estado NOT IN ('listo', 'rechazado')
       ORDER BY tu.fecha_hora`,
      [req.usuario.id_usuario]                                     // reemplaza el ? por el id del mecánico logueado
    );                                                             // cierra la consulta
    res.json({ trabajos });                                        // responde con la lista de trabajos
  } catch (err) {                                                  // si algo falló
    next(err);                                                     // pasa el error al manejador de Express
  }                                                                // fin del try/catch
});                                                                // fin de la ruta /mios

// POST /api/trabajos/:id/notificar-listo: manda el mail al cliente cuando el auto está listo
// Solo el mecánico asignado al trabajo puede disparar el aviso. La consulta trae el estado del trabajo
// y los datos del vehículo y del cliente dueño, que se necesitan para armar el mail.
router.post('/:id/notificar-listo', requerirRol('mecanico'), async (req, res, next) => {  // ruta POST que avisa al cliente, solo mecánicos
  try {                                                            // intenta procesar y captura errores
    const idTrabajo = Number(req.params.id);                       // convierte el id de la URL a número
    if (!Number.isInteger(idTrabajo) || idTrabajo <= 0) {          // si no es un entero positivo
      return res.status(400).json({ error: 'Trabajo inválido' });  // responde 400 con el error
    }                                                              // fin del if

    const [filas] = await pool.execute(                            // busca el trabajo y los datos del cliente
      `SELECT t.estado, v.modelo, v.patente, u.nombre, u.email
       FROM trabajos t
       JOIN turnos tu ON tu.id_turno = t.id_turno
       JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
       JOIN usuarios u ON u.id_usuario = v.id_cliente
       WHERE t.id_trabajo = ? AND t.id_mecanico = ?`,
      [idTrabajo, req.usuario.id_usuario]                          // reemplaza los ? por el id del trabajo y del mecánico
    );                                                             // cierra la consulta

    if (filas.length === 0) {                                      // si no se encontró el trabajo para ese mecánico
      return res.status(404).json({ error: 'Trabajo no encontrado o no asignado a vos' });  // responde 404
    }                                                              // fin del if

    const trabajo = filas[0];                                      // toma la primera (única) fila encontrada
    if (trabajo.estado !== 'listo') {                              // si el trabajo todavía no está listo
      return res.status(409).json({ error: 'El trabajo todavía no está listo' });  // responde 409 (conflicto de estado)
    }                                                              // fin del if

    const enviado = await enviarMail({                             // envía el mail y espera si salió bien
      idTrabajo,                                                   // id del trabajo para registrar la notificación
      destino: trabajo.email,                                      // mail del cliente
      asunto: 'Tu vehículo está listo',                            // asunto del mail
      html: plantillaListo({                                       // arma el HTML con la plantilla de vehículo listo
        nombre: trabajo.nombre,                                    // nombre del cliente
        modelo: trabajo.modelo,                                    // modelo del auto
        patente: trabajo.patente,                                  // patente del auto
        idTrabajo,                                                 // número de trabajo que se muestra en el mail
      }),                                                          // cierra la plantilla
    });                                                            // cierra el envío

    res.json({ enviado });                                         // responde si el mail se envió
  } catch (err) {                                                  // si algo falló
    next(err);                                                     // pasa el error al manejador de Express
  }                                                                // fin del try/catch
});                                                                // fin de la ruta notificar-listo

export default router;                                             // exporta el router
