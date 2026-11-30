import { pool } from '../db.js';                                  // importa el pool de conexiones para registrar las notificaciones

// Envío de mails con la API transaccional de Brevo
const BREVO_URL = 'https://api.brevo.com/v3/smtp/email';          // URL del endpoint de envío de Brevo
const apiKey = process.env.BREVO_API_KEY;                          // clave de Brevo tomada del entorno

// Remitente. Su dirección tiene que estar verificada en Brevo (Senders)
const remitente = {                                                // objeto con los datos del remitente
  email: process.env.MAIL_FROM_EMAIL,                              // email del remitente, tomado del entorno
  name: process.env.MAIL_FROM_NAME ?? 'Taller Gómez',              // nombre del remitente o Taller Gómez por defecto
};                                                                 // cierra el objeto remitente

// Escapa los datos del usuario antes de meterlos en el HTML del mail
function escapar(texto) {                                          // función que neutraliza caracteres especiales de HTML
  return String(texto).replace(/[&<>"']/g, (c) => ({               // convierte el texto y reemplaza cada carácter especial
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',  // tabla de reemplazos para escapar HTML
  })[c]);                                                          // devuelve el reemplazo correspondiente al carácter
}                                                                  // fin de escapar

function pesos(valor) {                                            // da formato de pesos argentinos a un número
  return '$ ' + Number(valor).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });  // formatea con separadores y 2 decimales
}                                                                  // fin de pesos

// Encabezado y pie comunes a todos los mails del taller.
// Devuelve el HTML del contenedor externo: encabezado oscuro con "TALLER GÓMEZ" y un bloque blanco que recibe el contenido.
function envoltorio(contenido) {                                   // envuelve el contenido en el diseño común del mail
  return `
  <div style="font-family:Inter,Arial,sans-serif; max-width:560px; margin:0 auto; background:#F2F2F2; padding:24px;">
    <div style="background:#171717; color:#FFFFFF; padding:16px 20px; border-left:4px solid #E63946; font-weight:800; letter-spacing:.08em;">
      TALLER GÓMEZ
    </div>
    <div style="background:#FFFFFF; padding:24px 20px;">
      ${contenido}
    </div>
  </div>`;                                                         // cierra el HTML del contenedor externo
}                                                                  // fin de envoltorio

// Mail que avisa al cliente que su vehículo está listo para retirar (exportada)
export function plantillaListo({ nombre, modelo, patente, idTrabajo }) {  // recibe los datos del aviso
  return envoltorio(`
      <h2 style="margin:0 0 12px; color:#171717;">Tu vehículo está listo</h2>
      <p style="color:#171717;">Hola ${escapar(nombre)}, tu ${escapar(modelo)} (${escapar(patente)}) ya está listo para retirar.</p>
      <p style="color:#8A8A8A; font-size:13px; margin-bottom:0;">Trabajo #${Number(idTrabajo)}</p>
  `);                                                              // contenido del mail: título, saludo con datos escapados y número de trabajo
}                                                                  // fin de plantillaListo

// Mail con el presupuesto: tabla de ítems, total y botón para aprobar o rechazar (exportada)
export function plantillaPresupuesto({ nombre, modelo, patente, idTrabajo, idPresupuesto, total, items, urlAprobar }) {  // recibe los datos del presupuesto
  // Convierte cada ítem en una fila de tabla HTML
  const filas = items.map((it) => `
        <tr>
          <td style="padding:8px; border-bottom:1px solid #EDEDED;">${escapar(it.descripcion)}</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">${Number(it.cantidad)}</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">${pesos(it.precio_unitario)}</td>
          <td style="padding:8px; border-bottom:1px solid #EDEDED; text-align:right;">${pesos(it.cantidad * it.precio_unitario)}</td>
        </tr>`).join('');                                          // une todas las filas en un solo texto

  return envoltorio(`
      <h2 style="margin:0 0 12px; color:#171717;">Presupuesto para tu vehículo</h2>
      <p style="color:#171717;">Hola ${escapar(nombre)}, te enviamos el presupuesto para tu ${escapar(modelo)} (${escapar(patente)}).</p>

      <table style="width:100%; border-collapse:collapse; margin:16px 0; font-size:14px; color:#171717;">
        <tr style="background:#171717; color:#FFFFFF;">
          <th style="padding:10px 8px; text-align:left;">Descripción</th>
          <th style="padding:10px 8px; text-align:right;">Cant.</th>
          <th style="padding:10px 8px; text-align:right;">Precio</th>
          <th style="padding:10px 8px; text-align:right;">Subtotal</th>
        </tr>${filas}
      </table>

      <p style="text-align:right; font-size:18px; font-weight:800; color:#171717; margin:8px 0 20px;">
        Total: ${pesos(total)}
      </p>

      <a href="${escapar(urlAprobar)}"
         style="display:block; text-align:center; background:#E63946; color:#FFFFFF; text-decoration:none; font-weight:700; padding:14px; border-radius:8px;">
        Revisar y aprobar
      </a>

      <p style="color:#8A8A8A; font-size:13px; margin:16px 0 0;">
        El link vence en 7 días y solo se puede usar una vez. Trabajo #${Number(idTrabajo)} · Presupuesto #${Number(idPresupuesto)}
      </p>
  `);                                                              // contenido del mail: encabezado, tabla, total, botón y aviso de vencimiento
}                                                                  // fin de plantillaPresupuesto

// Envía el mail con Brevo y deja registro en la tabla notificaciones. Devuelve true si salió bien
export async function enviarMail({ idTrabajo, destino, asunto, html }) {  // envía el mail y registra el resultado (exportada)
  let estado = 'enviado';                                          // por defecto se supone que el envío sale bien
  let detalle = null;                                              // mensaje de error, si lo hubiera

  try {                                                            // intenta enviar y captura cualquier fallo
    if (!apiKey || !remitente.email) {                             // si falta la clave o el remitente
      throw new Error('Falta BREVO_API_KEY o MAIL_FROM_EMAIL');    // lanza error para pasar al catch
    }                                                              // fin del if

    const respuesta = await fetch(BREVO_URL, {                     // hace el pedido POST a Brevo y espera la respuesta
      method: 'POST',                                              // usa el método POST
      headers: {                                                   // encabezados del pedido
        'api-key': apiKey,                                         // clave de autenticación de Brevo
        'Content-Type': 'application/json',                        // el cuerpo es JSON
        Accept: 'application/json',                                // pide respuesta en JSON
      },                                                           // cierra los encabezados
      body: JSON.stringify({                                       // convierte los datos del mail a JSON
        sender: remitente,                                         // datos del remitente
        to: [{ email: destino }],                                  // lista de destinatarios
        subject: asunto,                                           // asunto del mail
        htmlContent: html,                                         // contenido HTML del mail
      }),                                                          // cierra el cuerpo
      signal: AbortSignal.timeout(10000),                          // corta el pedido si tarda más de 10 segundos
    });                                                            // cierra el fetch

    if (!respuesta.ok) {                                           // si Brevo respondió con error (fuera de 2xx)
      const cuerpo = await respuesta.json().catch(() => ({}));     // intenta leer el cuerpo del error, o un objeto vacío
      throw new Error(`Brevo HTTP ${respuesta.status}: ${cuerpo.message ?? 'sin detalle'}`);  // lanza error con el código y el mensaje
    }                                                              // fin del if
  } catch (err) {                                                  // si hubo cualquier error en el bloque try
    estado = 'fallido';                                            // marca el envío como fallido
    detalle = err.message.slice(0, 255);                           // guarda el mensaje de error, recortado a 255 caracteres
    console.error('Mail no enviado:', err.message);                // muestra el error en el log del servidor
  }                                                                // fin del try/catch

  // Registra la notificación en la base: guarda el envío con la fecha actual (el asunto se recorta a 150 caracteres)
  await pool.execute(                                              // ejecuta el INSERT en la tabla notificaciones
    'INSERT INTO notificaciones (id_trabajo, destino, asunto, estado, detalle, creado_en) VALUES (?, ?, ?, ?, ?, NOW())',
    [idTrabajo, destino, asunto.slice(0, 150), estado, detalle]    // valores que reemplazan los ?
  );                                                               // cierra el registro

  return estado === 'enviado';                                     // devuelve verdadero solo si el mail salió bien
}                                                                  // fin de enviarMail
