<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (inicia la sesión y las funciones CSRF)
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/dominio/cuentas.php';                    // incluye la lógica de tokens y mails de verificación
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

$email = '';                                                        // email escrito en el formulario, vacío al principio

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si el formulario se envió
    csrf_verificar();                                               // valida el token CSRF
    $email = trim($_POST['email'] ?? '');                           // toma el email enviado sin espacios sobrantes

    if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {      // si el email tiene un formato válido
        try {                                                       // intenta buscar el usuario y enviar el mail
            $pdo = conectar();                                      // abre la conexión a la base
            // Busca solo cuentas que todavía no verificaron el email
            $stmt = $pdo->prepare(
                'SELECT id_usuario, nombre, email FROM usuarios
                 WHERE email = ? AND email_verificado_en IS NULL'
            );                                                      // cierra la preparación
            $stmt->execute([$email]);                               // ejecuta la búsqueda con el email
            $usuario = $stmt->fetch();                              // toma el usuario encontrado (o false)

            if ($usuario) {                                         // si existe una cuenta sin verificar
                $token = crear_token_verificacion($pdo, (int) $usuario['id_usuario']);  // crea un token nuevo para esa cuenta
                enviar_verificacion_mail($usuario['nombre'], $usuario['email'], $token);  // manda el mail con el enlace
            }                                                       // fin del if de usuario
        } catch (PDOException $e) {                                 // si falló la base de datos
            error_log('reenviar_verificacion: ' . $e->getMessage()); // registra el error sin mostrarlo al usuario
        }                                                           // fin del try/catch
    }                                                               // fin del if de formato

    // Misma respuesta exista o no el email, para no revelar qué cuentas hay
    flash_set('Si el email está registrado y sin verificar, te enviamos un nuevo enlace.');  // guarda el mensaje genérico
    header('Location: login');                                      // redirige al login
    exit;                                                           // corta la ejecución
}                                                                   // fin del if de POST

inicio_html('Reenviar verificación');                               // dibuja el inicio de la página con su título
?>
  <div class="auth">                                                <!-- contenedor de la pantalla de acceso -->
    <div class="tarjeta destacada">                                 <!-- tarjeta central -->
      <h1>Reenviar verificación</h1>                                <!-- título de la página -->
      <p>Ingresá el email de tu cuenta y te enviamos un nuevo enlace.</p>  <!-- explicación para el usuario -->
      <form method="POST" action="reenviar_verificacion" class="formulario">  <!-- formulario que se envía por POST a esta misma página -->
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
        <label class="campo completo">Email                        <!-- campo de email -->
          <input type="email" name="email" maxlength="150" value="<?= htmlspecialchars($email) ?>" required>  <!-- entrada de email obligatoria, con el valor anterior -->
        </label>                                                    <!-- cierra el campo de email -->
        <div class="completo">                                      <!-- contenedor del botón -->
          <button type="submit" class="btn btn-grande">Enviar enlace</button>  <!-- botón para enviar el formulario -->
        </div>                                                      <!-- cierra el contenedor del botón -->
      </form>                                                       <!-- cierra el formulario -->
    </div>                                                          <!-- cierra la tarjeta -->
  </div>                                                            <!-- cierra el contenedor -->
<?php
fin_html();                                                         // cierra el documento HTML
