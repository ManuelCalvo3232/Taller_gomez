import { Router } from 'express';                                 // importa Router de Express para crear rutas
import { createHash, randomBytes } from 'node:crypto';             // importa funciones de criptografía: hash y bytes aleatorios
import { pool } from '../db.js';                                   // importa el pool de conexiones a la base
import { requerirRol } from '../middleware/auth.js';               // importa el middleware que valida token y rol
import { enviarMail, plantillaPresupuesto } from '../lib/email.js';  // importa el envío de mails y la plantilla de presupuesto

const router = Router();                                           // crea un router para las rutas de presupuestos

const appUrl = (process.env.APP_URL ?? 'http://localhost:8000').replace(/\/$/, '');  // URL de la app sin barra final, o localhost por defecto
const DIAS_VALIDEZ = 7;                                            // cantidad de días que el link del presupuesto sigue válido

// POST /api/presupuestos/:id/notificar: manda al cliente el detalle y un link para aprobar o rechazar
// Solo el mecánico asignado al trabajo puede avisar. Genera un token de un solo uso y arma el mail con los ítems.
router.post('/:id/notificar', requerirRol('mecanico'), async (req, res, next) => {  // ruta POST de notificación, solo mecánicos
  try {                                                            // intenta procesar y captura errores
    const idPresupuesto = Number(req.params.id);                   // convierte el id de la URL a número
    if (!Number.isInteger(idPresupuesto) || idPresupuesto <= 0) {  // si no es un entero positivo
      return res.status(400).json({ error: 'Presupuesto inválido' });  // responde 400 con el error
    }                                                              // fin del if

    // Busca el presupuesto con los datos del auto y del cliente. Solo si el trabajo es del mecánico logueado.
    const [filas] = await pool.execute(
      `SELECT p.id_presupuesto, p.id_trabajo, p.total, p.estado,
              v.modelo, v.patente, u.nombre, u.email
       FROM presupuestos p
       JOIN trabajos t ON t.id_trabajo = p.id_trabajo
       JOIN turnos tu ON tu.id_turno = t.id_turno
       JOIN vehiculos v ON v.id_vehiculo = tu.id_vehiculo
       JOIN usuarios u ON u.id_usuario = v.id_cliente
       WHERE p.id_presupuesto = ? AND t.id_mecanico = ?`,
      [idPresupuesto, req.usuario.id_usuario]                      // reemplaza los ? por el id del presupuesto y del mecánico
    );                                                             // cierra la consulta

    if (filas.length === 0) {                                      // si no se encontró para ese mecánico
      return res.status(404).json({ error: 'Presupuesto no encontrado o no asignado a vos' });  // responde 404
    }                                                              // fin del if
    const presupuesto = filas[0];                                  // toma la primera (única) fila

    if (presupuesto.estado !== 'enviado') {                        // si el cliente ya respondió (aprobado o rechazado)
      return res.status(409).json({ error: 'El presupuesto ya fue respondido por el cliente' });  // responde 409 (conflicto)
    }                                                              // fin del if

    // Trae los ítems del presupuesto en el orden en que se cargaron
    const [items] = await pool.execute(
      `SELECT descripcion, cantidad, precio_unitario
       FROM items_presupuesto
       WHERE id_presupuesto = ?
       ORDER BY id_item`,
      [idPresupuesto]                                              // reemplaza el ? por el id del presupuesto
    );                                                             // cierra la consulta

    // Token de un solo uso. En la base solo se guarda su hash.
    // Al reenviar, se invalidan los links anteriores que no se usaron.
    const token = randomBytes(32).toString('hex');                 // genera 32 bytes aleatorios en hexadecimal (el token en claro)
    const hash = createHash('sha256').update(token).digest('hex'); // calcula el SHA-256 del token para guardarlo

    await pool.execute(                                            // borra los tokens anteriores sin usar de este presupuesto
      'DELETE FROM tokens_presupuesto WHERE id_presupuesto = ? AND usado_en IS NULL',  // condición: mismo presupuesto y no usados
      [idPresupuesto]                                              // reemplaza el ? por el id del presupuesto
    );                                                             // cierra el borrado
    await pool.execute(                                            // guarda el hash del token nuevo
      'INSERT INTO tokens_presupuesto (token_hash, id_presupuesto, creado_en, expira_en) VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))',  // vence en la cantidad de días configurada
      [hash, idPresupuesto, DIAS_VALIDEZ]                          // valores: hash, presupuesto y días de validez
    );                                                             // cierra el INSERT

    const urlAprobar = `${appUrl}/presupuesto_aprobar?token=${token}`;  // arma el link de aprobación con el token en claro

    const enviado = await enviarMail({                             // envía el mail y espera el resultado
      idTrabajo: presupuesto.id_trabajo,                           // id del trabajo para registrar la notificación
      destino: presupuesto.email,                                  // mail del cliente
      asunto: `Presupuesto para tu ${presupuesto.modelo}`,         // asunto con el modelo del auto
      html: plantillaPresupuesto({                                 // arma el HTML con la plantilla de presupuesto
        nombre: presupuesto.nombre,                                // nombre del cliente
        modelo: presupuesto.modelo,                                // modelo del auto
        patente: presupuesto.patente,                              // patente del auto
        idTrabajo: presupuesto.id_trabajo,                         // número de trabajo para mostrar
        idPresupuesto,                                             // número de presupuesto para mostrar
        total: presupuesto.total,                                  // total del presupuesto
        items,                                                     // lista de ítems para la tabla
        urlAprobar,                                                // link para aprobar o rechazar
      }),                                                          // cierra la plantilla
    });                                                            // cierra el envío

    res.json({ enviado });                                         // responde si el mail se envió
  } catch (err) {                                                  // si algo falló
    next(err);                                                     // pasa el error al manejador de Express
  }                                                                // fin del try/catch
});                                                                // fin de la ruta notificar

export default router;                                             // exporta el router
