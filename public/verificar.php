<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/auth/csrf.php';                          // incluye csrf.php (sesión y funciones CSRF)
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

// Página pública. El token llega en el enlace del mail.
$token = (string) ($_REQUEST['token'] ?? '');                       // toma el token de la URL o del formulario, como texto
$hash = preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : null;  // si el formato es válido, calcula su hash; si no, nulo
$error = null;                                                      // mensaje de error, nulo al principio
$pdo = null;                                                        // conexión a la base, nula hasta abrirla

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se confirmó el email con el botón
    csrf_verificar();                                               // valida el token CSRF
    try {                                                           // intenta verificar la cuenta y captura errores
        if ($hash === null) {                                       // si el token no tenía formato válido
            throw new DomainException('El enlace no es válido.');   // lanza error de negocio
        }                                                           // fin del if
        $pdo = conectar();                                          // abre la conexión a la base
        $pdo->beginTransaction();                                   // inicia una transacción para que los cambios vayan juntos

        // Bloquea el token mientras dura la transacción, para que no se use dos veces a la vez
        $stmt = $pdo->prepare(
            'SELECT id_usuario FROM tokens_verificacion
             WHERE token_hash = ? AND usado_en IS NULL AND expira_en > NOW()
             FOR UPDATE'
        );                                                          // busca el token vigente y lo bloquea
        $stmt->execute([$hash]);                                    // ejecuta la búsqueda con el hash
        $fila = $stmt->fetch();                                     // toma la fila del token (o false)
        if (!$fila) {                                               // si no hay token vigente
            throw new DomainException('El enlace venció o ya se usó.');  // lanza error de negocio
        }                                                           // fin del if

        $pdo->prepare('UPDATE usuarios SET email_verificado_en = NOW() WHERE id_usuario = ?')  // marca el email del usuario como verificado
            ->execute([$fila['id_usuario']]);                       // con el id del usuario del token
        $pdo->prepare('UPDATE tokens_verificacion SET usado_en = NOW() WHERE token_hash = ?')  // marca el token como usado
            ->execute([$hash]);                                     // para que no se pueda volver a usar

        $pdo->commit();                                             // confirma los dos cambios juntos

        flash_set('Cuenta verificada. Ya podés iniciar sesión.');   // guarda el aviso de éxito
        header('Location: login');                                  // redirige al login
        exit;                                                       // corta la ejecución
    } catch (DomainException $e) {                                  // si fue un error de negocio (token inválido o vencido)
        if ($pdo !== null && $pdo->inTransaction()) {               // si hay una transacción abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        $error = $e->getMessage();                                  // guarda el mensaje para mostrarlo
    } catch (Throwable $e) {                                        // si fue cualquier otro error
        if ($pdo !== null && $pdo->inTransaction()) {               // si hay una transacción abierta
            $pdo->rollBack();                                       // la deshace
        }                                                           // fin del if
        error_log('verificar: ' . $e->getMessage());                // registra el error técnico en el log
        $error = 'Error interno. Intentá de nuevo más tarde.';      // muestra un mensaje genérico
    }                                                               // fin del try/catch
}                                                                   // fin del if de POST

// GET: solo muestra la confirmación. El botón evita que un escáner de mail consuma el enlace.
$puedeConfirmar = false;                                            // indica si el token sirve para mostrar el botón
if ($error === null && $hash !== null && $_SERVER['REQUEST_METHOD'] === 'GET') {  // si no hubo error, hay token válido y es GET
    $pdo = conectar();                                              // abre la conexión a la base
    $stmt = $pdo->prepare(                                          // prepara la consulta que solo mira, no marca nada
        'SELECT 1 FROM tokens_verificacion
         WHERE token_hash = ? AND usado_en IS NULL AND expira_en > NOW()'
    );                                                              // cierra la preparación
    $stmt->execute([$hash]);                                        // ejecuta con el hash del token
    $puedeConfirmar = (bool) $stmt->fetchColumn();                  // verdadero si el token está vigente
}                                                                   // fin del if de GET

inicio_html('Verificar cuenta');                                    // dibuja el inicio de la página con su título
?>
  <div class="auth">                                                <!-- contenedor de la pantalla de acceso -->
    <div class="tarjeta destacada">                                 <!-- tarjeta central -->
      <?php if ($puedeConfirmar): ?>                                <!-- si el token sirve, muestra el botón -->
        <h1>Confirmá tu email</h1>                                  <!-- título de confirmación -->
        <p>Hacé clic en el botón para activar tu cuenta.</p>        <!-- instrucción para el usuario -->
        <form method="POST" action="verificar" class="formulario">  <!-- formulario que confirma por POST -->
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
          <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">      <!-- token escondido para enviarlo -->
          <div class="completo">                                    <!-- contenedor del botón -->
            <button type="submit" class="btn btn-grande">Confirmar mi email</button>  <!-- botón que confirma la cuenta -->
          </div>                                                    <!-- cierra el contenedor del botón -->
        </form>                                                     <!-- cierra el formulario -->
      <?php else: ?>                                                <!-- si el token no sirve -->
        <h1>Enlace no válido</h1>                                   <!-- título de error -->
        <?php mostrar_mensajes('', $error ? [$error] : ['El enlace venció o ya se usó.']); ?>  <!-- muestra el error o un aviso genérico -->
        <p><a href="reenviar_verificacion">Pedir un nuevo enlace</a></p>  <!-- enlace para pedir otro mail -->
      <?php endif; ?>                                               <!-- fin del caso de token válido o no -->
    </div>                                                          <!-- cierra la tarjeta -->
  </div>                                                            <!-- cierra el contenedor -->
<?php
fin_html();                                                         // cierra el documento HTML
