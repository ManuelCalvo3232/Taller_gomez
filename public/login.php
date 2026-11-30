<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (sesión y funciones CSRF)
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/auth/limite_login.php';                  // incluye el control de intentos fallidos
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

// La sesión ya se inicia dentro de csrf.php
if (isset($_SESSION['usuario_id'])) {                               // si ya hay un usuario logueado
    header('Location: panel');                                      // lo manda directo al panel
    exit;                                                           // corta la ejecución
}                                                                   // fin del if

$errores = [];                                                      // lista de errores, vacía al principio
$email = '';                                                        // email escrito en el formulario
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay (por ejemplo, "cuenta verificada")

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió el formulario
    csrf_verificar();                                               // valida el token CSRF

    $email = trim($_POST['email'] ?? '');                           // toma el email sin espacios sobrantes
    $clave = $_POST['clave'] ?? '';                                 // toma la clave tal cual
    $ip = ip_cliente();                                             // obtiene la IP del cliente para el control de intentos

    if ($email === '' || $clave === '') {                           // si falta el email o la clave
        $errores[] = 'Completá el email y la clave.';               // agrega el error
    } else {                                                        // si ambos campos tienen algo
        try {                                                       // intenta el login y captura errores de base de datos
            $pdo = conectar();                                      // abre la conexión a la base

            if (login_bloqueado($pdo, $ip)) {                       // si la IP superó el límite de fallos
                $errores[] = 'Demasiados intentos fallidos. Esperá ' . VENTANA_LOGIN_MINUTOS . ' minutos y probá de nuevo.';  // avisa cuánto esperar
            } else {                                                // si la IP todavía puede intentar
                $stmt = $pdo->prepare(                              // prepara la búsqueda del usuario por email
                    "SELECT id_usuario, nombre, password_hash, rol, email_verificado_en
                     FROM usuarios WHERE email = ?"
                );                                                  // cierra la preparación
                $stmt->execute([$email]);                           // ejecuta la búsqueda con el email
                $usuario = $stmt->fetch();                          // toma el usuario encontrado (o false)

                if ($usuario && password_verify($clave, $usuario['password_hash'])) {  // si el usuario existe y la clave coincide
                    if ($usuario['email_verificado_en'] === null) { // si el email todavía no fue verificado
                        // Clave correcta pero sin verificar: no inicia sesión ni cuenta como fallo
                        $errores[] = 'Tu cuenta todavía no está verificada. Revisá tu mail o pedí un nuevo enlace.';  // avisa que debe verificar
                    } else {                                        // si el email está verificado
                        limpiar_fallos_login($pdo, $ip);            // borra los fallos previos de esta IP

                        // Cambiar el id de sesión evita la fijación de sesión
                        session_regenerate_id(true);                // genera un id de sesión nuevo y borra el viejo

                        $_SESSION['usuario_id'] = $usuario['id_usuario'];  // guarda el id del usuario en la sesión
                        $_SESSION['nombre'] = $usuario['nombre'];          // guarda el nombre en la sesión
                        $_SESSION['rol'] = $usuario['rol'];                // guarda el rol en la sesión

                        // Token para la API de Node: se guarda solo su hash en la base
                        $tokenApi = bin2hex(random_bytes(32));      // genera un token aleatorio para la API
                        $stmt = $pdo->prepare(                      // prepara el INSERT del token de la API
                            "INSERT INTO tokens_api (token_hash, id_usuario, expira_en)
                             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 8 HOUR))"
                        );                                          // el token vence en 8 horas
                        $stmt->execute([hash('sha256', $tokenApi), $usuario['id_usuario']]);  // guarda solo el hash del token
                        $_SESSION['api_token'] = $tokenApi;         // guarda el token en claro en la sesión, para usarlo con la API

                        header('Location: panel');                  // redirige al panel
                        exit;                                       // corta la ejecución
                    }                                               // fin del if de verificado
                } else {                                            // si el usuario no existe o la clave no coincide
                    // Fallo: lo registramos para el límite. Mismo mensaje si el email no existe
                    registrar_fallo_login($pdo, $ip);               // suma un fallo para esta IP
                    $errores[] = 'Email o clave incorrectos.';      // mensaje genérico, no revela si el email existe
                }                                                   // fin del if de credenciales
            }                                                       // fin del if de bloqueo
        } catch (PDOException $e) {                                 // si falló la base de datos
            $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
            error_log($e->getMessage());                            // registra el error técnico en el log
        }                                                           // fin del try/catch
    }                                                               // fin del if de campos vacíos
}                                                                   // fin del if de POST

inicio_html('Iniciar sesión');                                      // dibuja el inicio de la página con su título
?>
  <div class="auth">                                                <!-- contenedor de la pantalla de acceso -->
    <div class="tarjeta destacada">                                 <!-- tarjeta central -->
      <h1>Iniciar sesión</h1>                                       <!-- título de la página -->
      <?php mostrar_mensajes($mensaje, $errores); ?>                <!-- muestra el mensaje de éxito y los errores -->

      <form method="POST" action="login" class="formulario">        <!-- formulario de login por POST -->
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
        <label class="campo completo">Email                         <!-- campo de email -->
          <input type="email" name="email" value="<?= htmlspecialchars($email) ?>" required>  <!-- entrada obligatoria con el valor anterior -->
        </label>                                                    <!-- cierra el campo de email -->
        <label class="campo completo">Clave                         <!-- campo de clave -->
          <input type="password" name="clave" required>             <!-- entrada oculta obligatoria -->
        </label>                                                    <!-- cierra el campo de clave -->
        <div class="completo">                                      <!-- contenedor del botón -->
          <button type="submit" class="btn btn-grande">Entrar</button>  <!-- botón para enviar el login -->
        </div>                                                      <!-- cierra el contenedor del botón -->
      </form>                                                       <!-- cierra el formulario -->

      <p style="margin-top:16px">¿No tenés cuenta? <a href="registro">Registrate</a></p>  <!-- enlace al registro -->
      <p style="margin-top:8px">¿No te llegó el mail? <a href="reenviar_verificacion">Reenviar verificación</a></p>  <!-- enlace para reenviar el mail -->
    </div>                                                          <!-- cierra la tarjeta -->
  </div>                                                            <!-- cierra el contenedor -->
<?php
fin_html();                                                         // cierra el documento HTML
