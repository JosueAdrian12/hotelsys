<?php
// 1. Iniciar sesión y conectar a la base de datos
session_start();
require_once 'config/conexion.php';

$mensaje = "";
$error = "";

// 2. Procesar el formulario al enviar cambios
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $texto = isset($_POST['texto']) ? trim($_POST['texto']) : '';
    $descripcion = isset($_POST['descripcion']) ? trim($_POST['descripcion']) : '';
    
    try {
        // Obtener la configuración actual para saber las rutas viejas si se reemplazan
        $stmt_actual = $pdo->query("SELECT * FROM config_login LIMIT 1");
        $config_actual = $stmt_actual->fetch();

        $ruta_img_login = $config_actual['img_login'] ?? '';
        $ruta_logotipo = $config_actual['img_logotipo'] ?? '';

        // Asegurar que la carpeta img_login exista
        if (!is_dir('img_login')) {
            mkdir('img_login', 0755, true);
        }

        // Procesar la imagen de fondo del login si se subió una nueva
        if (isset($_FILES['img_login']) && $_FILES['img_login']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['img_login']['tmp_name'];
            $fileName = $_FILES['img_login']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            if (in_array($fileExtension, $allowedExtensions)) {
                $newFileName = 'bg_login_' . time() . '.' . $fileExtension;
                $dest_path = 'img_login/' . $newFileName;

                if (move_uploaded_file($fileTmpPath, $dest_path)) {
                    if (!empty($ruta_img_login) && file_exists($ruta_img_login)) {
                        @unlink($ruta_img_login);
                    }
                    $ruta_img_login = $dest_path;
                }
            } else {
                $error = "Formato de imagen de fondo no válido. Usa JPG, PNG o WEBP.";
            }
        }

        // Procesar el logotipo si se subió uno nuevo
        if (isset($_FILES['img_logotipo']) && $_FILES['img_logotipo']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['img_logotipo']['tmp_name'];
            $fileName = $_FILES['img_logotipo']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            if (in_array($fileExtension, $allowedExtensions)) {
                $newFileName = 'logo_' . time() . '.' . $fileExtension;
                $dest_path = 'img_login/' . $newFileName;

                if (move_uploaded_file($fileTmpPath, $dest_path)) {
                    if (!empty($ruta_logotipo) && file_exists($ruta_logotipo)) {
                        @unlink($ruta_logotipo);
                    }
                    $ruta_logotipo = $dest_path;
                }
            } else {
                $error = "Formato de logotipo no válido. Usa JPG, PNG o WEBP.";
            }
        }

        if (empty($error)) {
            // Actualizar o insertar en la base de datos con ambos textos
            if ($config_actual) {
                $stmt = $pdo->prepare("UPDATE config_login SET img_login = :img_login, img_logotipo = :img_logotipo, texto = :texto, descripcion = :descripcion WHERE id_imagen = :id");
                $stmt->execute([
                    'img_login' => $ruta_img_login,
                    'img_logotipo' => $ruta_logotipo,
                    'texto' => $texto,
                    'descripcion' => $descripcion,
                    'id' => $config_actual['id_imagen']
                ]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO config_login (img_login, img_logotipo, texto, descripcion) VALUES (:img_login, :img_logotipo, :texto, :descripcion)");
                $stmt->execute([
                    'img_login' => $ruta_img_login,
                    'img_logotipo' => $ruta_logotipo,
                    'texto' => $texto,
                    'descripcion' => $descripcion
                ]);
            }
            $mensaje = "¡Configuración actualizada correctamente!";
        }

    } catch (PDOException $e) {
        $error = "Error en la base de datos: " . $e->getMessage();
    }
}

// 3. Obtener la configuración actual para mostrarla en el formulario
try {
    $stmt = $pdo->query("SELECT * FROM config_login LIMIT 1");
    $config = $stmt->fetch();
} catch (PDOException $e) {
    $config = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración - HotelSys</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col justify-between">

    <!-- Header superior -->
    <header class="bg-white shadow-sm px-8 py-4 flex justify-between items-center">
        <h1 class="text-lg font-bold text-gray-800">Panel de Configuración - Pantalla de Login</h1>
        <a href="dashboard.php" class="text-xs font-semibold text-[#014d4e] hover:underline">← Volver al Dashboard</a>
    </header>

    <!-- Contenido Principal -->
    <main class="max-w-3xl mx-auto p-6 w-full my-8">
        <div class="bg-white rounded-2xl shadow-xl p-8 space-y-6">
            
            <div>
                <h2 class="text-xl font-bold text-gray-900">Personalizar Apariencia del Login</h2>
                <p class="text-xs text-gray-500 mt-1">Modifica la imagen institucional, el logotipo y los textos del panel lateral.</p>
            </div>

            <!-- Mensajes de éxito o error -->
            <?php if (!empty($mensaje)): ?>
                <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-xs text-emerald-700 font-medium">
                    <?php echo htmlspecialchars($mensaje); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-xs text-red-600 font-medium">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <!-- Formulario de configuración -->
            <form action="config_login.php" method="POST" enctype="multipart/form-data" class="space-y-6 text-xs">
                
                <!-- Imagen de Fondo Login -->
                <div class="space-y-2">
                    <label class="block font-semibold text-gray-700 text-sm">Imagen de Fondo (Panel Izquierdo):</label>
                    <div class="flex items-center gap-4">
                        <?php if (!empty($config['img_login']) && file_exists($config['img_login'])): ?>
                            <img src="<?php echo htmlspecialchars($config['img_login']); ?>" alt="Fondo actual" class="w-24 h-16 object-cover rounded-lg border shadow-sm">
                        <?php else: ?>
                            <div class="w-24 h-16 bg-gray-100 rounded-lg border flex items-center justify-center text-gray-400 text-[10px]">Sin imagen</div>
                        <?php endif; ?>
                        <input type="file" name="img_login" accept="image/*"
                               class="w-full text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#014d4e]/10 file:text-[#014d4e] hover:file:bg-[#014d4e]/25 transition-all">
                    </div>
                </div>

                <!-- Logotipo -->
                <div class="space-y-2">
                    <label class="block font-semibold text-gray-700 text-sm">Logotipo del Sistema:</label>
                    <div class="flex items-center gap-4">
                        <?php if (!empty($config['img_logotipo']) && file_exists($config['img_logotipo'])): ?>
                            <img src="<?php echo htmlspecialchars($config['img_logotipo']); ?>" alt="Logotipo actual" class="w-20 h-16 object-contain rounded-lg border bg-gray-50 p-1 shadow-sm">
                        <?php else: ?>
                            <div class="w-20 h-16 bg-gray-100 rounded-lg border flex items-center justify-center text-gray-400 text-[10px]">Sin logotipo</div>
                        <?php endif; ?>
                        <input type="file" name="img_logotipo" accept="image/*"
                               class="w-full text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#014d4e]/10 file:text-[#014d4e] hover:file:bg-[#014d4e]/25 transition-all">
                    </div>
                </div>

                <!-- Texto Principal (Título) -->
                <div class="space-y-2">
                    <label for="texto" class="block font-semibold text-gray-700 text-sm">Título Principal (Panel Izquierdo):</label>
                    <input type="text" id="texto" name="texto" required
                           value="<?php echo htmlspecialchars($config['texto'] ?? ''); ?>"
                           class="w-full p-3 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all"
                           placeholder="Ej. Sistema de administración hotelero">
                </div>

                <!-- Descripción (Texto secundario de abajo) -->
                <div class="space-y-2">
                    <label for="descripcion" class="block font-semibold text-gray-700 text-sm">Descripción (Texto inferior):</label>
                    <textarea id="descripcion" name="descripcion" rows="3" required
                              class="w-full p-3 bg-gray-50 border border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#014d4e] focus:border-transparent transition-all"
                              placeholder="Escribe la descripción que aparece debajo del título..."><?php echo htmlspecialchars($config['descripcion'] ?? ''); ?></textarea>
                </div>

                <!-- Botón Guardar -->
                <button type="submit" 
                        class="w-full py-3 px-4 bg-[#014d4e] hover:bg-[#013b3c] text-white font-semibold rounded-xl shadow-md transition-colors cursor-pointer text-sm">
                    Guardar Cambios
                </button>

            </form>

        </div>
    </main>

    <footer class="text-center py-4 text-gray-400 text-xs">
        Datasys Lodging &copy; 2026
    </footer>

</body>
</html>