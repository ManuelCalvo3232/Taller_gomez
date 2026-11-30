<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (sesión y funciones CSRF)
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/dominio/cuentas.php';                    // incluye la lógica de claves, tokens y mails
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

$errores = [];                                                      // lista de errores de validación, vacía al principio
$nombre = '';                                                       // nombre escrito en el formulario
$apellido = '';                                                     // apellido escrito en el formulario
$email = '';                                                        // email escrito en el formulario
$pdo = null;                                                        // conexión a la base, nula hasta abrirla

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió el formulario
    csrf_verificar();                                               // valida el token CSRF

    $nombre = trim($_POST['nombre'] ?? '');                         // toma el nombre sin espacios sobrantes
    $apellido = trim($_POST['apellido'] ?? '');                     // toma el apellido sin espacios sobrantes
    $email = trim($_POST['email'] ?? '');                           // toma el email sin espacios sobrantes
    $clave = $_POST['clave'] ?? '';                                 // toma la clave tal cual

    if ($nombre === '' || mb_strlen($nombre) > 100) {               // si el nombre está vacío o es muy largo
        $errores[] = 'El nombre es obligatorio (máximo 100 caracteres).';  // agrega el error
    }                                                               // fin del if
    if ($apellido === '' || mb_strlen($apellido) > 100) {           // si el apellido está vacío o es muy largo
        $errores[] = 'El apellido es obligatorio (máximo 100 caracteres).';  // agrega el error
    }                                                               // fin del if
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 150) {  // si el email no es válido o es muy largo
        $errores[] = 'El email no es válido.';                      // agrega el error
    }                                                               // fin del if
    if (!clave_valida($clave)) {                                    // si la clave no cumple las reglas
        $errores[] = 'La clave debe tener al menos 8 caracteres, con una mayúscula, una minúscula, un número y un carácter especial.';  // agrega el error
    }                                                               // fin del if

    if (!$errores) {                                                // si no hubo errores de validación
        try {                                                       // intenta crear la cuenta y captura errores
            $pdo = conectar();                                      // abre la conexión a la base
            $pdo->beginTransaction();                               // inicia la transacción: usuario y token se guardan juntos

            // El rol lo fija el servidor, no el formulario
            $stmt = $pdo->prepare(
                "INSERT INTO usuarios (email, password_hash, nombre, apellido, rol) VALUES (?, ?, ?, ?, 'cliente')"
            );                                                      // crea el usuario con rol cliente
            $stmt->execute([$email, password_hash($clave, PASSWORD_DEFAULT), $nombre, $apellido]);  // guarda el hash de la clave, nunca la clave en texto plano
            $idUsuario = (int) $pdo->lastInsertId();                // toma el id del usuario recién creado

            $token = crear_token_verificacion($pdo, $idUsuario);    // crea el token de verificación para ese usuario
            $pdo->commit();                                         // confirma la cuenta y el token

            // El mail sale después de guardar: si falla, la cuenta igual queda creada
            $enviado = enviar_verificacion_mail($nombre, $email, $token);  // envía el mail y guarda si salió bien

            flash_set($enviado                                      // guarda el mensaje según si el mail salió
                ? 'Cuenta creada. Te enviamos un mail para confirmar tu dirección.'  // mensaje si el mail se envió
                : 'Cuenta creada, pero no pudimos enviar el mail de confirmación. Pedí uno nuevo desde "Reenviar verificación".');  // mensaje si falló el mail
            header('Location: login');                              // redirige al login
            exit;                                                   // corta la ejecución
        } catch (PDOException $e) {                                 // si falló la base de datos
            if ($pdo !== null && $pdo->inTransaction()) {           // si la transacción sigue abierta
                $pdo->rollBack();                                   // la deshace
            }                                                       // fin del if
            if ($e->getCode() === '23000') {                        // código 23000: violación de un valor único (email repetido)
                $errores[] = 'Ya existe una cuenta con ese email.'; // agrega el error de email repetido
            } else {                                                // cualquier otro error
                $errores[] = 'Error interno. Intentá de nuevo más tarde.';  // mensaje genérico
                error_log($e->getMessage());                        // registra el error técnico en el log
            }                                                       // fin del if de código de error
        }                                                           // fin del try/catch
    }                                                               // fin del if de errores
}                                                                   // fin del if de POST

inicio_html('Crear cuenta');                                        // dibuja el inicio de la página con su título
?>
  <div class="auth">                                                <!-- contenedor de la pantalla de acceso -->
    <div class="tarjeta destacada">                                 <!-- tarjeta central -->
      <h1>Crear cuenta</h1>                                         <!-- título de la página -->
      <?php mostrar_mensajes('', $errores); ?>                      <!-- muestra los errores de validación -->

      <form method="POST" action="registro" class="formulario">     <!-- formulario de registro por POST -->
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
        <label class="campo">Nombre(s)                              <!-- campo de nombre -->
          <input type="text" name="nombre" maxlength="100" value="<?= htmlspecialchars($nombre) ?>" required>  <!-- entrada obligatoria con el valor anterior -->
        </label>                                                    <!-- cierra el campo de nombre -->
        <label class="campo">Apellido(s)                            <!-- campo de apellido -->
          <input type="text" name="apellido" maxlength="100" value="<?= htmlspecialchars($apellido) ?>" required>  <!-- entrada obligatoria con el valor anterior -->
        </label>                                                    <!-- cierra el campo de apellido -->
        <label class="campo completo">Email                         <!-- campo de email -->
          <input type="email" name="email" maxlength="150" value="<?= htmlspecialchars($email) ?>" required>  <!-- entrada de email obligatoria con el valor anterior -->
        </label>                                                    <!-- cierra el campo de email -->
        <label class="campo completo">Clave                         <!-- campo de clave -->
          <input type="password" name="clave" required>             <!-- entrada oculta obligatoria -->
          <small>Mínimo 8 caracteres, con mayúscula, minúscula, número y símbolo.</small>  <!-- requisitos de la clave -->
        </label>                                                    <!-- cierra el campo de clave -->
        <div class="completo">                                      <!-- contenedor del botón -->
          <button type="submit" class="btn btn-grande">Registrarme</button>  <!-- botón para enviar el registro -->
        </div>                                                      <!-- cierra el contenedor del botón -->
      </form>                                                       <!-- cierra el formulario -->

      <p style="margin-top:16px">¿Ya tenés cuenta? <a href="login">Iniciar sesión</a></p>  <!-- enlace para quien ya tiene cuenta -->
    </div>                                                          <!-- cierra la tarjeta -->
  </div>                                                            <!-- cierra el contenedor -->
<?php
fin_html();                                                         // cierra el documento HTML
