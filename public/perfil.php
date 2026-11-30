<?php                                                                 // abre el bloque de código PHP
require __DIR__ . '/../src/auth/acceso.php';                        // incluye acceso.php: sesión y control de roles
require __DIR__ . '/../src/auth/flash.php';                         // incluye los mensajes de un solo uso
require __DIR__ . '/../src/config/database.php';                    // incluye la función de conexión a la base
require __DIR__ . '/../src/dominio/cuentas.php';                    // incluye la lógica de claves
require __DIR__ . '/../src/views/layout.php';                       // incluye las funciones de diseño de la página

requerir_rol('cliente');                                            // solo el cliente tiene perfil en esta página

$pdo = conectar();                                                  // abre la conexión a la base
$idUsuario = (int) $_SESSION['usuario_id'];                         // id del cliente logueado, como número
$errores = [];                                                      // lista de errores, vacía al principio
$mensaje = flash_get();                                             // toma el mensaje de un solo uso, si lo hay

$stmt = $pdo->prepare('SELECT nombre, apellido, email, telefono FROM usuarios WHERE id_usuario = ?');  // prepara la consulta de los datos del usuario
$stmt->execute([$idUsuario]);                                       // ejecuta con el id del usuario
$usuario = $stmt->fetch();                                          // guarda los datos del usuario

// Teléfono: opcional. Acepta +, números, espacios, guiones y paréntesis (6 a 30 caracteres)
function telefono_valido(string $telefono): bool                    // indica si el teléfono tiene un formato aceptable
{                                                                   // inicio de telefono_valido
    return preg_match('/^\+?[0-9 ()\-]{6,30}$/', $telefono) === 1   // verifica los caracteres permitidos y el largo
        && preg_match_all('/\d/', $telefono) >= 6;                  // y que tenga al menos 6 dígitos
}                                                                   // fin de telefono_valido

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                        // si se envió un formulario
    csrf_verificar();                                               // valida el token CSRF
    $accion = $_POST['accion'] ?? '';                               // qué formulario se envió: "datos" o "clave"

    if ($accion === 'datos') {                                      // si se enviaron los datos personales
        $nombre = trim($_POST['nombre'] ?? '');                     // toma el nombre sin espacios sobrantes
        $apellido = trim($_POST['apellido'] ?? '');                 // toma el apellido sin espacios sobrantes
        $telefono = trim($_POST['telefono'] ?? '');                 // toma el teléfono sin espacios sobrantes

        if ($nombre === '' || mb_strlen($nombre) > 100) {           // si el nombre está vacío o es muy largo
            $errores[] = 'El nombre es obligatorio (máximo 100 caracteres).';  // agrega el error
        }                                                           // fin del if
        if ($apellido === '' || mb_strlen($apellido) > 100) {       // si el apellido está vacío o es muy largo
            $errores[] = 'El apellido es obligatorio (máximo 100 caracteres).';  // agrega el error
        }                                                           // fin del if
        if ($telefono !== '' && !telefono_valido($telefono)) {      // si cargó un teléfono y no es válido
            $errores[] = 'El teléfono no es válido. Ejemplo: +54 11 2345-6789.';  // agrega el error
        }                                                           // fin del if

        if (!$errores) {                                            // si no hay errores
            $pdo->prepare('UPDATE usuarios SET nombre = ?, apellido = ?, telefono = ? WHERE id_usuario = ?')  // actualiza los datos del usuario
                ->execute([$nombre, $apellido, $telefono === '' ? null : $telefono, $idUsuario]);  // guarda el teléfono como NULL si quedó vacío
            $_SESSION['nombre'] = $nombre;                          // actualiza el nombre guardado en la sesión

            flash_set('Datos actualizados.');                       // guarda el aviso de éxito
            header('Location: perfil');                             // recarga el perfil con GET (PRG)
            exit;                                                   // corta la ejecución
        }                                                           // fin del if de errores

        // Si hay error, se muestran los valores que cargó el usuario
        $usuario['nombre'] = $nombre;                               // muestra el nombre escrito
        $usuario['apellido'] = $apellido;                           // muestra el apellido escrito
        $usuario['telefono'] = $telefono;                           // muestra el teléfono escrito
    }                                                               // fin del if de datos

    if ($accion === 'clave') {                                      // si se envió el cambio de clave
        $actual = $_POST['clave_actual'] ?? '';                     // clave actual escrita
        $nueva = $_POST['clave_nueva'] ?? '';                       // clave nueva escrita
        $repetir = $_POST['clave_repetir'] ?? '';                   // repetición de la clave nueva

        $stmt = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id_usuario = ?');  // prepara la consulta del hash actual
        $stmt->execute([$idUsuario]);                               // ejecuta con el id del usuario
        $hashActual = $stmt->fetchColumn();                         // guarda el hash de la clave actual

        if (!password_verify($actual, $hashActual)) {               // si la clave actual no coincide
            $errores[] = 'La clave actual no es correcta.';         // agrega el error
        } elseif (!clave_valida($nueva)) {                          // si la clave nueva no cumple las reglas
            $errores[] = 'La clave nueva debe tener al menos 8 caracteres, con una mayúscula, una minúscula, un número y un carácter especial.';  // agrega el error
        } elseif ($nueva !== $repetir) {                            // si la repetición no coincide
            $errores[] = 'La clave nueva y su repetición no coinciden.';  // agrega el error
        } else {                                                    // si todo está bien
            $pdo->beginTransaction();                               // inicia la transacción: clave y token se cambian juntos
            $pdo->prepare('UPDATE usuarios SET password_hash = ? WHERE id_usuario = ?')  // actualiza la clave
                ->execute([password_hash($nueva, PASSWORD_DEFAULT), $idUsuario]);  // guarda el hash de la clave nueva

            // Se cierran las sesiones de la API abiertas con la clave anterior y se abre una nueva para esta sesión
            $pdo->prepare('DELETE FROM tokens_api WHERE id_usuario = ?')->execute([$idUsuario]);  // borra los tokens de API anteriores
            $tokenApi = bin2hex(random_bytes(32));                  // genera un token nuevo para esta sesión
            $pdo->prepare('INSERT INTO tokens_api (token_hash, id_usuario, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 8 HOUR))')  // guarda el hash del token nuevo, vence en 8 horas
                ->execute([hash('sha256', $tokenApi), $idUsuario]);  // ejecuta el INSERT con el hash
            $pdo->commit();                                         // confirma los cambios

            $_SESSION['api_token'] = $tokenApi;                     // guarda el token nuevo en la sesión
            flash_set('Clave actualizada.');                        // guarda el aviso de éxito
            header('Location: perfil');                             // recarga el perfil con GET (PRG)
            exit;                                                   // corta la ejecución
        }                                                           // fin del if de validación de clave
    }                                                               // fin del if de clave
}                                                                   // fin del if de POST

inicio_html('Mi perfil');                                           // dibuja el inicio de la página con su título
?>
<h1>Mi perfil</h1>                                                  <!-- título de la página -->
<?php mostrar_mensajes($mensaje, $errores); ?>                      <!-- muestra mensajes de éxito y error -->

<section class="tarjeta">                                           <!-- tarjeta de datos personales -->
  <h2>Mis datos</h2>                                                <!-- título de la sección -->
  <form method="POST" action="perfil" class="formulario">           <!-- formulario de datos personales -->
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
    <input type="hidden" name="accion" value="datos">               <!-- indica qué formulario es -->

    <label class="campo">                                           <!-- campo de nombre -->
      Nombre
      <input type="text" name="nombre" maxlength="100" value="<?= htmlspecialchars($usuario['nombre']) ?>" required>  <!-- nombre actual, obligatorio -->
    </label>                                                        <!-- cierra el campo de nombre -->
    <label class="campo">                                           <!-- campo de apellido -->
      Apellido
      <input type="text" name="apellido" maxlength="100" value="<?= htmlspecialchars($usuario['apellido']) ?>" required>  <!-- apellido actual, obligatorio -->
    </label>                                                        <!-- cierra el campo de apellido -->
    <label class="campo completo">                                  <!-- campo de teléfono -->
      Teléfono
      <input type="tel" name="telefono" maxlength="30" value="<?= htmlspecialchars($usuario['telefono'] ?? '') ?>" placeholder="+54 11 2345-6789">  <!-- teléfono actual, opcional -->
    </label>                                                        <!-- cierra el campo de teléfono -->
    <label class="campo completo">                                  <!-- campo de email, solo lectura -->
      Email
      <input type="email" value="<?= htmlspecialchars($usuario['email']) ?>" disabled>  <!-- email deshabilitado: no se puede editar -->
      <small>El email no se puede cambiar por ahora.</small>        <!-- aviso sobre el email -->
    </label>                                                        <!-- cierra el campo de email -->
    <div class="completo">                                          <!-- contenedor del botón -->
      <button type="submit" class="btn btn-grande">Guardar datos</button>  <!-- botón para guardar los datos -->
    </div>                                                          <!-- cierra el contenedor del botón -->
  </form>                                                           <!-- cierra el formulario -->
</section>                                                          <!-- cierra la tarjeta de datos -->

<section class="tarjeta" style="margin-top:24px">                   <!-- tarjeta de cambio de clave -->
  <h2>Cambiar clave</h2>                                            <!-- título de la sección -->
  <form method="POST" action="perfil" class="formulario">           <!-- formulario de cambio de clave -->
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">  <!-- token CSRF escondido -->
    <input type="hidden" name="accion" value="clave">               <!-- indica qué formulario es -->

    <label class="campo completo">                                  <!-- campo de clave actual -->
      Clave actual
      <input type="password" name="clave_actual" required>          <!-- entrada oculta obligatoria -->
    </label>                                                        <!-- cierra el campo -->
    <label class="campo">                                           <!-- campo de clave nueva -->
      Clave nueva
      <input type="password" name="clave_nueva" required>           <!-- entrada oculta obligatoria -->
      <small>Mínimo 8 caracteres, con mayúscula, minúscula, número y símbolo.</small>  <!-- requisitos de la clave -->
    </label>                                                        <!-- cierra el campo -->
    <label class="campo">                                           <!-- campo para repetir la clave nueva -->
      Repetir clave nueva
      <input type="password" name="clave_repetir" required>         <!-- entrada oculta obligatoria -->
    </label>                                                        <!-- cierra el campo -->
    <div class="completo">                                          <!-- contenedor del botón -->
      <button type="submit" class="btn btn-grande">Cambiar clave</button>  <!-- botón para cambiar la clave -->
    </div>                                                          <!-- cierra el contenedor del botón -->
  </form>                                                           <!-- cierra el formulario -->
</section>                                                          <!-- cierra la tarjeta de clave -->
<?php
fin_html();                                                         // cierra el documento HTML
