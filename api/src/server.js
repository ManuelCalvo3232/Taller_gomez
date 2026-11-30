import 'dotenv/config';                                           // carga las variables del archivo .env
import express from 'express';                                     // importa Express, el framework del servidor
import helmet from 'helmet';                                       // importa helmet, que agrega cabeceras de seguridad
import rateLimit from 'express-rate-limit';                        // importa el limitador de pedidos por IP
import turnosRouter from './routes/turnos.js';                     // importa las rutas de turnos
import trabajosRouter from './routes/trabajos.js';                 // importa las rutas de trabajos
import dashboardRouter from './routes/dashboard.js';               // importa las rutas del dashboard
import presupuestosRouter from './routes/presupuestos.js';         // importa las rutas de presupuestos

const app = express();                                             // crea la aplicación de Express

// Detrás de un proxy (Traefik en Dokploy), la IP real llega en X-Forwarded-For
if (process.env.TRUST_PROXY === '1') {                             // si la variable TRUST_PROXY vale 1
  app.set('trust proxy', 1);                                       // confía en el primer proxy para leer la IP real
}                                                                  // fin del if

// Cabeceras de seguridad. CORP en "cross-origin" para que el frontend en otro puerto pueda leer las respuestas
app.use(                                                           // registra el middleware de seguridad para todas las rutas
  helmet({                                                         // configura helmet
    crossOriginResourcePolicy: { policy: 'cross-origin' },         // permite que otro origen lea las respuestas
  })                                                               // cierra la configuración de helmet
);                                                                 // cierra app.use

// Límite general: 100 pedidos por IP cada 15 minutos
app.use(                                                           // registra el limitador para todas las rutas
  rateLimit({                                                      // configura el limitador
    windowMs: 15 * 60 * 1000,                                      // ventana de 15 minutos (en milisegundos)
    limit: 100,                                                    // máximo 100 pedidos por ventana
    standardHeaders: 'draft-7',                                    // envía las cabeceras de límite en el formato estándar nuevo
    legacyHeaders: false,                                          // no envía las cabeceras de límite del formato viejo
  })                                                               // cierra la configuración del limitador
);                                                                 // cierra app.use

// CORS: solo los orígenes listados en CORS_ORIGENES (separados por coma)
const origenesPermitidos = (process.env.CORS_ORIGENES ?? 'http://localhost:8000')  // toma la lista de orígenes del entorno o localhost por defecto
  .split(',')                                                      // separa la lista por comas
  .map((o) => o.trim());                                           // quita los espacios de cada origen

app.use((req, res, next) => {                                      // middleware que aplica las reglas de CORS
  const origen = req.get('Origin');                                // toma el origen de la petición
  if (origenesPermitidos.includes(origen)) {                       // si el origen está en la lista permitida
    res.set('Access-Control-Allow-Origin', origen);                // permite que ese origen lea la respuesta
    res.set('Access-Control-Allow-Headers', 'Authorization, Content-Type');  // encabezados que el origen puede enviar
    res.set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE');  // métodos HTTP permitidos
  }                                                                // fin del if
  if (req.method === 'OPTIONS') {                                  // si es una consulta previa (preflight) del navegador
    return res.sendStatus(204);                                    // responde sin contenido y corta acá
  }                                                                // fin del if
  next();                                                          // pasa a la siguiente función
});                                                                // fin del middleware de CORS

// Límite de tamaño para el cuerpo de los pedidos JSON
app.use(express.json({ limit: '10kb' }));                          // convierte el JSON del cuerpo y rechaza los mayores a 10 KB

app.use('/api/turnos', turnosRouter);                              // las rutas que empiezan con /api/turnos van al router de turnos
app.use('/api/trabajos', trabajosRouter);                          // las de /api/trabajos van al router de trabajos
app.use('/api/dashboard', dashboardRouter);                        // las de /api/dashboard van al router del dashboard
app.use('/api/presupuestos', presupuestosRouter);                  // las de /api/presupuestos van al router de presupuestos

// Ruta que no existe
app.use((req, res) => {                                            // se ejecuta si ninguna ruta anterior respondió
  res.status(404).json({ error: 'Ruta no encontrada' });           // responde 404 con un mensaje
});                                                                // fin del middleware 404

// Manejo de errores: el detalle queda en el log del servidor, no en la respuesta
app.use((err, req, res, next) => {                                 // middleware de errores (Express lo reconoce por tener 4 parámetros)
  console.error(err);                                              // muestra el error completo en el log del servidor
  res.status(500).json({ error: 'Error interno' });                // responde 500 sin dar detalles al cliente
});                                                                // fin del manejador de errores

const port = Number(process.env.PORT) || 3000;                     // toma el puerto del entorno o usa 3000
app.listen(port, () => {                                           // inicia el servidor en ese puerto
  console.log(`API escuchando en el puerto ${port}`);              // avisa en consola que el servidor está listo
});                                                                // fin de listen
