<?php
// Incluir tu conexión a la base de datos
include_once 'config/conexion.php'; 

$feedback = "";
$correo = isset($_GET['email']) ? filter_var(trim($_GET['email']), FILTER_VALIDATE_EMAIL) : '';

if (!$correo) {
    $feedback = " Enlace inválido o correo no especificado.";
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $nueva_password = $_POST["nueva_password"];
    $confirmar_password = $_POST["confirmar_password"];
    $correo_post = filter_var(trim($_POST["email"]), FILTER_VALIDATE_EMAIL);

    if (empty($nueva_password) || empty($confirmar_password)) {
        $feedback = "Por favor llena ambos campos.";
    } elseif ($nueva_password !== $confirmar_password) {
        $feedback = " Las contraseñas no coinciden.";
    } elseif (strlen($nueva_password) < 6) {
        $feedback = " La contraseña debe tener al menos 6 caracteres.";
    } else {
        try {
            // Actualización segura de la columna 'contrasena'
            $stmt = $pdo->prepare("UPDATE camaristas SET contrasena = :contrasena WHERE correo = :correo");
            $stmt->execute([
                'contrasena' => $nueva_password,
                'correo' => $correo_post
            ]);

            $feedback = " ¡Contraseña actualizada con éxito! Ya puedes iniciar sesión.";
            $exito = true;

        } catch (PDOException $e) {
            // Muestra el mensaje de error exacto de MySQL para saber la causa exacta
            $feedback = " Error SQL real: " . $e->getMessage();
            $exito = false;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cambiar Contraseña - HotelSys</title>
</head>
<body>

  <h2>Restablecer Contraseña</h2>

  <?php if (empty($correo) && empty($feedback)): ?>
    <p style="color: red;"><strong> No se ha proporcionado un correo válido para el cambio de contraseña.</strong></p>
  <?php else: ?>

    <?php if (isset($exito) && $exito): ?>
      <p style="color: green;"><strong><?= $feedback; ?></strong></p>
      <br>
      <a href="login_camaristas.php">Ir a Iniciar Sesión</a>
    <?php else: ?>
      
      <form action="cambiar_pass.php?email=<?= urlencode($correo); ?>" method="post">
        <!-- Campo oculto para conservar el correo -->
        <input type="hidden" name="email" value="<?= htmlspecialchars($correo); ?>">

        <label for="nueva_password">Nueva contraseña:</label><br>
        <input type="password" name="nueva_password" id="nueva_password" placeholder="Mínimo 6 caracteres" required><br><br>

        <label for="confirmar_password">Confirmar nueva contraseña:</label><br>
        <input type="password" name="confirmar_password" id="confirmar_password" placeholder="Repite la contraseña" required><br><br>

        <button type="submit">Actualizar Contraseña</button>
      </form>

      <?php if (!empty($feedback)) : ?>
        <p style="color: red;"><strong><?= $feedback; ?></strong></p>
      <?php endif; ?>

    <?php endif; ?>

  <?php endif; ?>

</body>
</html>