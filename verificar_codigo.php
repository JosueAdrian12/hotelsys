<?php
// Incluir tu conexión a la base de datos
include_once 'config/conexion.php'; 

$feedback = "";
$correo_precargado = isset($_GET['email']) ? htmlspecialchars($_GET['email']) : '';

// Capturar mensajes o estados mediante URL
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'expired') {$feedback = "El código ha expirado. Solicita uno nuevo.";
    } elseif ($_GET['status'] == 'invalid') {$feedback = "El código ingresado es incorrecto.";
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $correo = filter_var(trim($_POST["email"]), FILTER_VALIDATE_EMAIL);
    $codigo_ingresado = trim($_POST["codigo"]);

    if (!$correo || empty($codigo_ingresado)) {$feedback = "Por favor ingresa tu correo y el código de verificación.";
    } else {
        try {
            // Verificar si el código coincide y si aún está dentro del tiempo de expiración (NOW())
            $stmt =$pdo->prepare("SELECT id_camarista FROM camaristas WHERE correo = :correo AND codigo_reset = :codigo AND expiracion_codigo >= NOW() LIMIT 1");
            $stmt->execute(['correo' => $correo, 'codigo' =>$codigo_ingresado]);
            $camarista =$stmt->fetch(PDO::FETCH_ASSOC);

            if ($camarista) {
                // Código correcto y vigente -> Redirigir a cambiar_pass.php
                header("Location: cambiar_pass.php?email=" . urlencode($correo));
                exit();
            } else {
                // Verificar si el correo existe pero el código expiró o es incorrecto
                $stmt_check =$pdo->prepare("SELECT expiracion_codigo FROM camaristas WHERE correo = :correo LIMIT 1");
                $stmt_check->execute(['correo' =>$correo]);
                $row =$stmt_check->fetch(PDO::FETCH_ASSOC);

                if ($row) {
                    header("Location: verificar_codigo.php?email=" . urlencode($correo) . "&status=expired");
                    exit();
                } else {
                    header("Location: verificar_codigo.php?email=" . urlencode($correo) . "&status=invalid");
                    exit();
                }
            }

        } catch (PDOException $e) {$feedback = "Error de base de datos en el servidor.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verificar Código - HotelSys</title>
</head>
<body>

  <h2>Verificar Código de Recuperación</h2>
  <p>Ingresa el código de 6 dígitos que enviamos a tu bandeja.</p>

  <!-- Contador regresivo en tiempo real ajustado a 3 minutos -->
  <div style="margin-bottom: 20px; font-weight: bold; color: #d9534f;">
    Tiempo restante para ingresar el código: <span id="contador">03:00</span>
  </div>
  
  <form action="verificar_codigo.php" method="post">
    <label for="email">Correo electrónico:</label><br>
    <!-- El correo se rellena automáticamente y se bloquea para evitar errores -->
    <input type="email" name="email" id="email" value="<?= $correo_precargado; ?>" placeholder="ejemplo@correo.com" required readonly style="background-color: #e9ecef;"><br><br>

    <label for="codigo">Código de Verificación (6 dígitos):</label><br>
    <input type="text" name="codigo" id="codigo" placeholder="123456" maxlength="6" required autofocus><br><br>

    <button type="submit">Verificar Código</button>
    <a href="recuperar_pass.php">Solicitar nuevo código</a>
  </form>

  <?php if (!empty($feedback)) : ?>
    <p><strong><?= $feedback; ?></strong></p>
  <?php endif; ?>

  <!-- Script JavaScript para el contador regresivo de 3 minutos (180 segundos) -->
  <script>
    let tiempoRestante = 180; // 180 segundos = 3 minutos
    const elementoContador = document.getElementById('contador');

    const cuentaRegresiva = setInterval(() => {
        let minutos = Math.floor(tiempoRestante / 60);
        let segundos = tiempoRestante % 60;

        // Formatear para que siempre se vea con dos dígitos (ej. 01:09)
        minutos = minutos < 10 ? '0' + minutos : minutos;
        segundos = segundos < 10 ? '0' + segundos : segundos;

        elementoContador.textContent = `${minutos}:${segundos}`;

        if (tiempoRestante <= 0) {
            clearInterval(cuentaRegresiva);
            elementoContador.textContent = "00:00 (Expirado)";
            elementoContador.style.color = "red";
        } else {
            tiempoRestante--;
        }
    }, 1000);
  </script>

</body>
</html>