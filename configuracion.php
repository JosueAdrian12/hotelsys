<?php
// Incluimos la conexión apuntando a la carpeta config
require_once 'config/conexion.php';

// Iniciar sesión si no se ha iniciado antes
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Filtro de seguridad: Si no ha iniciado sesión, redirigir al login
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

$id_usuario = (int)$_SESSION['id_usuario'];

function validarContrasenaSegura(string $password): ?string
{
    if (mb_strlen($password) < 8) {
        return "La nueva contraseña debe tener al menos 8 caracteres.";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return "La nueva contraseña debe incluir al menos una letra mayúscula.";
    }
    if (!preg_match('/[a-z]/', $password)) {
        return "La nueva contraseña debe incluir al menos una letra minúscula.";
    }
    if (!preg_match('/[0-9]/', $password)) {
        return "La nueva contraseña debe incluir al menos un número.";
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return "La nueva contraseña debe incluir al menos un carácter especial.";
    }
    return null;
}

// Procesar formularios (Post / Redirect / Get)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion     = $_POST['accion'] ?? 'actualizar_cuenta';
    $error_post = null;

    if ($accion === 'actualizar_login') {
        $texto       = trim($_POST['texto'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');

        if ($texto === '' || $descripcion === '') {
            $error_post = "El título principal y la descripción del login son obligatorios.";
        } else {
            try {
                $stmt_actual = $pdo->query("SELECT * FROM config_login LIMIT 1");
                $config_actual = $stmt_actual->fetch(PDO::FETCH_ASSOC);

                $ruta_img_login = $config_actual['img_login'] ?? '';
                $ruta_logotipo  = $config_actual['img_logotipo'] ?? '';

                if (!is_dir('img_login')) {
                    mkdir('img_login', 0755, true);
                }

                // Procesar imagen de fondo del login si se subió una nueva
                if (isset($_FILES['img_login']) && $_FILES['img_login']['error'] === UPLOAD_ERR_OK) {
                    $fileTmpPath   = $_FILES['img_login']['tmp_name'];
                    $fileName      = $_FILES['img_login']['name'];
                    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

                    if (!in_array($fileExtension, $allowedExtensions, true)) {
                        $error_post = "Formato de imagen de fondo no válido. Usa JPG, PNG o WEBP.";
                    } else {
                        $newFileName = 'bg_login_' . time() . '.' . $fileExtension;
                        $dest_path   = 'img_login/' . $newFileName;

                        if (move_uploaded_file($fileTmpPath, $dest_path)) {
                            if (!empty($ruta_img_login) && file_exists($ruta_img_login)) {
                                @unlink($ruta_img_login);
                            }
                            $ruta_img_login = $dest_path;
                        } else {
                            $error_post = "No se pudo guardar la imagen de fondo.";
                        }
                    }
                }

                // Procesar logotipo si se subió uno nuevo
                if (!$error_post && isset($_FILES['img_logotipo']) && $_FILES['img_logotipo']['error'] === UPLOAD_ERR_OK) {
                    $fileTmpPath   = $_FILES['img_logotipo']['tmp_name'];
                    $fileName      = $_FILES['img_logotipo']['name'];
                    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

                    if (!in_array($fileExtension, $allowedExtensions, true)) {
                        $error_post = "Formato de logotipo no válido. Usa JPG, PNG o WEBP.";
                    } else {
                        $newFileName = 'logo_' . time() . '.' . $fileExtension;
                        $dest_path   = 'img_login/' . $newFileName;

                        if (move_uploaded_file($fileTmpPath, $dest_path)) {
                            if (!empty($ruta_logotipo) && file_exists($ruta_logotipo)) {
                                @unlink($ruta_logotipo);
                            }
                            $ruta_logotipo = $dest_path;
                        } else {
                            $error_post = "No se pudo guardar el logotipo.";
                        }
                    }
                }

                if (!$error_post) {
                    if ($config_actual) {
                        $stmt = $pdo->prepare("UPDATE config_login SET img_login = :img_login, img_logotipo = :img_logotipo, texto = :texto, descripcion = :descripcion WHERE id_imagen = :id");
                        $stmt->execute([
                            'img_login'    => $ruta_img_login,
                            'img_logotipo' => $ruta_logotipo,
                            'texto'        => $texto,
                            'descripcion'  => $descripcion,
                            'id'           => $config_actual['id_imagen']
                        ]);
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO config_login (img_login, img_logotipo, texto, descripcion) VALUES (:img_login, :img_logotipo, :texto, :descripcion)");
                        $stmt->execute([
                            'img_login'    => $ruta_img_login,
                            'img_logotipo' => $ruta_logotipo,
                            'texto'        => $texto,
                            'descripcion'  => $descripcion
                        ]);
                    }

                    $_SESSION['flash_config_msg'] = [
                        'tipo'    => 'success',
                        'mensaje' => "¡Configuración del login actualizada correctamente!"
                    ];
                }
            } catch (PDOException $e) {
                $error_post = "Error en la base de datos: " . $e->getMessage();
            }
        }
    } else {
        // Actualizar datos de la cuenta
        $nombre_completo = trim($_POST['nombre_completo'] ?? '');
        $usuario         = trim($_POST['usuario'] ?? '');
        $telefono        = trim($_POST['telefono'] ?? '');
        $correo          = trim($_POST['correo'] ?? '');
        $contrasena_new  = $_POST['contrasena'] ?? '';

        if ($nombre_completo === '' || $usuario === '') {
            $error_post = "El nombre completo y el nombre de usuario son obligatorios.";
        } elseif ($contrasena_new !== '') {
            $error_post = validarContrasenaSegura($contrasena_new);
        }

        if (!$error_post) {
            try {
                $stmtActual = $pdo->prepare("SELECT foto FROM usuarios WHERE id_usuario = :id LIMIT 1");
                $stmtActual->execute([':id' => $id_usuario]);
                $actual = $stmtActual->fetch(PDO::FETCH_ASSOC);

                if (!$actual) {
                    $error_post = "No se encontró la cuenta del usuario.";
                } else {
                    $ruta_foto = $actual['foto'] ?? null;

                    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                        $tmp_name = $_FILES['foto']['tmp_name'];
                        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                        $permitidas = ['jpg', 'jpeg', 'png', 'webp'];

                        if (!in_array($ext, $permitidas, true)) {
                            $error_post = "Formato de imagen no permitido. Usa JPG, JPEG, PNG o WEBP.";
                        } else {
                            $carpeta_destino = 'img_empleados';
                            if (!is_dir($carpeta_destino)) {
                                mkdir($carpeta_destino, 0775, true);
                            }
                            $nombre_archivo = 'emp_' . uniqid() . '.' . $ext;
                            $destino = $carpeta_destino . '/' . $nombre_archivo;

                            if (move_uploaded_file($tmp_name, $destino)) {
                                $ruta_foto = $destino;
                            } else {
                                $error_post = "No se pudo guardar la nueva foto de perfil.";
                            }
                        }
                    }

                    if (!$error_post) {
                        $stmtDup = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE usuario = :usuario AND id_usuario != :id LIMIT 1");
                        $stmtDup->execute([
                            ':usuario' => $usuario,
                            ':id'      => $id_usuario
                        ]);

                        if ($stmtDup->fetch()) {
                            $error_post = "Ese nombre de usuario ya está en uso por otra cuenta.";
                        } else {
                            if ($contrasena_new !== '') {
                                $hash_password = hash('sha256', $contrasena_new);
                                $sql = "UPDATE usuarios
                                        SET nombre_completo = :nombre_completo,
                                            usuario = :usuario,
                                            telefono = :telefono,
                                            correo = :correo,
                                            foto = :foto,
                                            `contraseña` = :contrasena
                                        WHERE id_usuario = :id";
                                $params = [
                                    ':nombre_completo' => $nombre_completo,
                                    ':usuario'         => $usuario,
                                    ':telefono'        => $telefono !== '' ? $telefono : null,
                                    ':correo'          => $correo !== '' ? $correo : null,
                                    ':foto'            => $ruta_foto,
                                    ':contrasena'      => $hash_password,
                                    ':id'              => $id_usuario
                                ];
                            } else {
                                $sql = "UPDATE usuarios
                                        SET nombre_completo = :nombre_completo,
                                            usuario = :usuario,
                                            telefono = :telefono,
                                            correo = :correo,
                                            foto = :foto
                                        WHERE id_usuario = :id";
                                $params = [
                                    ':nombre_completo' => $nombre_completo,
                                    ':usuario'         => $usuario,
                                    ':telefono'        => $telefono !== '' ? $telefono : null,
                                    ':correo'          => $correo !== '' ? $correo : null,
                                    ':foto'            => $ruta_foto,
                                    ':id'              => $id_usuario
                                ];
                            }

                            $stmtUpdate = $pdo->prepare($sql);
                            $stmtUpdate->execute($params);

                            $_SESSION['nombre_completo'] = $nombre_completo;
                            $_SESSION['usuario'] = $usuario;

                            $_SESSION['flash_config_msg'] = [
                                'tipo'    => 'success',
                                'mensaje' => "¡Datos de la cuenta actualizados con éxito!"
                            ];
                        }
                    }
                }
            } catch (PDOException $e) {
                $error_post = "Error al actualizar la cuenta: " . $e->getMessage();
            }
        }
    }

    if ($error_post) {
        $_SESSION['flash_config_msg'] = [
            'tipo'    => 'error',
            'mensaje' => $error_post
        ];
    }

    header("Location: configuracion.php");
    exit;
}

// Recuperar y eliminar de inmediato el mensaje flash para que solo se muestre una vez
$alertaTipo = null;
$alertaTexto = null;

if (isset($_SESSION['flash_config_msg'])) {
    if (is_array($_SESSION['flash_config_msg'])) {
        $alertaTipo  = $_SESSION['flash_config_msg']['tipo'] ?? null;
        $alertaTexto = $_SESSION['flash_config_msg']['mensaje'] ?? null;
    }
    unset($_SESSION['flash_config_msg']);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

// Consultar datos actuales del usuario en sesión
$cuenta = null;
$error_consulta = null;

try {
    $stmt = $pdo->prepare("SELECT id_usuario, identificador, usuario, nombre_completo, telefono, correo, rol, foto FROM usuarios WHERE id_usuario = :id LIMIT 1");
    $stmt->execute([':id' => $id_usuario]);
    $cuenta = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_consulta = "Error al cargar los datos de la cuenta: " . $e->getMessage();
}

// Consultar configuración actual del login
$config_login = [];
try {
    $stmt_login = $pdo->query("SELECT * FROM config_login LIMIT 1");
    $config_login = $stmt_login->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $config_login = [];
}

if (!$alertaTexto && $error_consulta) {
    $alertaTipo = 'error';
    $alertaTexto = $error_consulta;
}

include 'includes/header.php';

$fotoActual = (!empty($cuenta['foto']) && file_exists($cuenta['foto'])) ? $cuenta['foto'] : '';
$identificadorActual = $cuenta['identificador'] ?? '';
?>

<style>
    body,
    main,
    div,
    h2,
    h3,
    h4,
    p,
    ul,
    li,
    a,
    button,
    span {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }

    input,
    textarea,
    [contenteditable="true"] {
        -webkit-user-select: text;
        -moz-user-select: text;
        -ms-user-select: text;
        user-select: text;
    }

    @keyframes fadeInOut {
        0% { opacity: 0; transform: translateY(-20px); }
        5% { opacity: 1; transform: translateY(0); }
        95% { opacity: 1; transform: translateY(0); }
        100% { opacity: 0; transform: translateY(-20px); }
    }

    .animate-toast-8s {
        animation: fadeInOut 8s ease-in-out forwards;
    }
</style>

<!-- CONTENEDOR PARA NOTIFICACIONES FLOTANTES (TOASTS) -->
<div id="contenedorNotificaciones" class="fixed top-5 right-5 z-[9999] flex flex-col gap-2 pointer-events-none"></div>

<!-- MODAL FLOTANTE DE REQUISITOS DE CONTRASEÑA -->
<div id="modalRequisitosPass" class="hidden fixed z-[9990] w-72 bg-white border border-gray-200 rounded-xl shadow-2xl p-3.5 text-xs pointer-events-none transition-opacity duration-150">
    <div class="font-semibold text-gray-800 mb-2 pb-1.5 border-b border-gray-100">Requisitos de contraseña</div>
    <ul id="requisitosContrasena" class="space-y-1 text-[11px]">
        <li data-req="length" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos 8 caracteres</span></li>
        <li data-req="upper" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos una mayúscula (A-Z)</span></li>
        <li data-req="lower" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos una minúscula (a-z)</span></li>
        <li data-req="number" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos un número (0-9)</span></li>
        <li data-req="special" class="flex items-center gap-1.5 text-red-600"><span>✗</span><span>Al menos un carácter especial (ej. - @ # $)</span></li>
    </ul>
</div>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado con botón Regresar y descripción del apartado -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex flex-col">
            <h2 class="text-sm md:text-[15px] font-medium text-gray-700 tracking-normal">Configuración del Sistema y Cuenta</h2>
            <p class="text-[11px] text-gray-500 mt-0.5">Edita tus datos personales, cambia tu foto de perfil, actualiza tu contraseña y personaliza la configuración del inicio de sesión.</p>
        </div>

        <button type="button" onclick="regresarPaginaAnterior()" class="px-3 py-1.5 bg-[#014d4e] hover:bg-[#013b3c] text-white text-xs font-semibold rounded-xl transition-colors shadow-sm flex items-center gap-2 cursor-pointer">
            <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
            <span>Regresar</span>
        </button>
    </div>

    <?php if ($cuenta): ?>
        <div class="space-y-3">
            <div class="flex items-center gap-2">
                <img src="icons/ajustes.png" alt="Ajustes" class="w-4 h-4 object-contain">
                <h3 class="text-xs md:text-sm font-medium text-gray-800 tracking-wide">Configuración y datos de la cuenta</h3>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-stretch">

                <!-- Tarjeta izquierda: Resumen de la cuenta -->
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex flex-col items-center text-center space-y-3 h-full">
                    <?php if ($fotoActual): ?>
                        <img src="<?php echo htmlspecialchars($fotoActual); ?>" alt="Foto de perfil"
                             class="w-24 h-24 rounded-full object-cover border border-gray-200 shadow-sm">
                    <?php else: ?>
                        <div class="w-24 h-24 rounded-full bg-gray-100 border border-gray-200 flex items-center justify-center text-xs font-semibold text-gray-400">
                            Sin foto
                        </div>
                    <?php endif; ?>

                    <div class="space-y-1">
                        <h3 class="text-sm font-bold text-gray-900"><?php echo htmlspecialchars($cuenta['nombre_completo']); ?></h3>
                        <p class="text-xs font-mono text-gray-500">@<?php echo htmlspecialchars($cuenta['usuario']); ?></p>
                    </div>

                    <span class="inline-block px-3 py-1 bg-teal-50 text-teal-800 border border-teal-200 font-semibold rounded-md text-[11px]">
                        <?php echo htmlspecialchars($cuenta['rol']); ?>
                    </span>

                    <div class="w-full pt-3 mt-2 border-t border-gray-100 text-left space-y-2 text-xs text-gray-600">
                        <div class="flex justify-between gap-2">
                            <span class="font-medium text-gray-500">Identificador:</span>
                            <span class="font-mono text-gray-800"><?php echo htmlspecialchars($identificadorActual !== '' ? $identificadorActual : 'N/A'); ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="font-medium text-gray-500">Usuario:</span>
                            <span class="font-mono text-gray-800"><?php echo htmlspecialchars($cuenta['usuario'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="font-medium text-gray-500">Rol:</span>
                            <span class="text-gray-800"><?php echo htmlspecialchars($cuenta['rol'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="font-medium text-gray-500">Teléfono:</span>
                            <span class="text-gray-800"><?php echo htmlspecialchars($cuenta['telefono'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="font-medium text-gray-500">Correo electrónico:</span>
                            <span class="text-gray-800 truncate"><?php echo htmlspecialchars($cuenta['correo'] ?? 'N/A'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Tarjeta derecha: Datos y edición de la cuenta -->
                <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl p-5 shadow-sm text-xs text-gray-600 h-full">
                    <div class="border-b border-gray-100 pb-3 mb-4">
                        <h3 class="text-xs md:text-sm font-semibold text-gray-800">Datos de la cuenta</h3>
                    </div>

                    <form method="POST" enctype="multipart/form-data" class="space-y-4 js-form-cambios js-form-cuenta">
                        <input type="hidden" name="accion" value="actualizar_cuenta">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label class="font-medium text-gray-700 block">Identificador:</label>
                                <div class="relative flex items-center">
                                    <input type="text" id="inputIdentificador" value="<?php echo htmlspecialchars($identificadorActual !== '' ? $identificadorActual : 'N/A'); ?>" readonly
                                           class="w-full pl-3 pr-9 py-2 bg-gray-50 border border-gray-200 rounded-lg font-mono text-gray-600 select-all focus:outline-none">
                                    <?php if ($identificadorActual !== ''): ?>
                                        <button type="button" onclick="copiarIdentificador(<?php echo htmlspecialchars(json_encode($identificadorActual)); ?>)"
                                                title="Copiar identificador" aria-label="Copiar identificador"
                                                class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-gray-400 hover:text-gray-800 transition-colors cursor-pointer">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                            </svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <label class="font-medium text-gray-700 block">Rol:</label>
                                <input type="text" value="<?php echo htmlspecialchars($cuenta['rol']); ?>" readonly
                                       class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-gray-500 cursor-not-allowed">
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label for="nombre_completo" class="font-medium text-gray-700 block">Nombre Completo:</label>
                            <input type="text" id="nombre_completo" name="nombre_completo" required
                                   value="<?php echo htmlspecialchars($cuenta['nombre_completo']); ?>"
                                   class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label for="usuario" class="font-medium text-gray-700 block">Usuario:</label>
                                <input type="text" id="usuario" name="usuario" required autocomplete="off"
                                       value="<?php echo htmlspecialchars($cuenta['usuario']); ?>"
                                       class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600">
                            </div>

                            <div class="space-y-1">
                                <label for="contrasena" class="font-medium text-gray-700 block">Nueva Contraseña (opcional):</label>
                                <input type="text" id="contrasena" name="contrasena" minlength="8" autocomplete="new-password"
                                       placeholder="Dejar en blanco para conservar actual"
                                       class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label for="telefono" class="font-medium text-gray-700 block">Teléfono:</label>
                                <input type="text" id="telefono" name="telefono"
                                       value="<?php echo htmlspecialchars($cuenta['telefono'] ?? ''); ?>"
                                       class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600">
                            </div>

                            <div class="space-y-1">
                                <label for="correo" class="font-medium text-gray-700 block">Correo Electrónico:</label>
                                <input type="email" id="correo" name="correo"
                                       value="<?php echo htmlspecialchars($cuenta['correo'] ?? ''); ?>"
                                       class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600">
                            </div>
                        </div>

                        <div class="flex flex-wrap items-end justify-between gap-3 pt-1">
                            <div class="space-y-1 min-w-0 flex-1">
                                <label for="foto" class="font-medium text-gray-700 block">Cambiar Foto de Perfil:</label>
                                <input type="file" id="foto" name="foto" accept="image/png, image/jpeg, image/webp"
                                       class="w-full text-xs text-gray-700 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                            </div>

                            <button type="submit" disabled
                                    class="js-btn-guardar px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-all opacity-50 cursor-not-allowed shrink-0">
                                Guardar
                            </button>
                        </div>
                    </form>
                </div>

            </div>
        </div>
    <?php endif; ?>

    <div class="space-y-3 pt-1">
        <div class="flex items-center gap-2">
            <img src="icons/puerta.png" alt="Pantalla de inicio de sesión" class="w-4 h-4 object-contain">
            <h3 class="text-xs md:text-sm font-medium text-gray-800 tracking-wide">Configuración de la Pantalla de Inicio de sesión</h3>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

            <!-- Tarjeta izquierda: Configuración de la Pantalla de Login -->
            <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl p-5 shadow-sm text-xs text-gray-600">
                <div class="border-b border-gray-100 pb-3 mb-4">
                    <h3 class="text-xs md:text-sm font-semibold text-gray-800">Personaliza tu inicio de sesion</h3>
                </div>

                <form method="POST" enctype="multipart/form-data" class="space-y-4 js-form-cambios">
                    <input type="hidden" name="accion" value="actualizar_login">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Imagen de Fondo Login -->
                        <div class="space-y-1.5">
                            <label for="img_login" class="font-medium text-gray-700 block">Imagen de Fondo (Panel Izquierdo):</label>
                            <div class="flex items-center gap-3">
                                <?php if (!empty($config_login['img_login']) && file_exists($config_login['img_login'])): ?>
                                    <img src="<?php echo htmlspecialchars($config_login['img_login']); ?>" alt="Fondo actual"
                                         class="w-20 h-14 object-cover rounded-lg border border-gray-200 shrink-0">
                                <?php else: ?>
                                    <div class="w-20 h-14 bg-gray-100 rounded-lg border border-gray-200 flex items-center justify-center text-gray-400 text-[10px] shrink-0">
                                        Sin imagen
                                    </div>
                                <?php endif; ?>
                                <input type="file" id="img_login" name="img_login" accept="image/png, image/jpeg, image/webp"
                                       class="w-full text-xs text-gray-700 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                            </div>
                        </div>

                        <!-- Logotipo -->
                        <div class="space-y-1.5">
                            <label for="img_logotipo" class="font-medium text-gray-700 block">Logotipo:</label>
                            <div class="flex items-center gap-3">
                                <?php if (!empty($config_login['img_logotipo']) && file_exists($config_login['img_logotipo'])): ?>
                                    <img src="<?php echo htmlspecialchars($config_login['img_logotipo']); ?>" alt="Logotipo actual"
                                         class="w-20 h-14 object-contain rounded-lg border border-gray-200 bg-gray-50 p-1 shrink-0">
                                <?php else: ?>
                                    <div class="w-20 h-14 bg-gray-100 rounded-lg border border-gray-200 flex items-center justify-center text-gray-400 text-[10px] shrink-0">
                                        Sin logo
                                    </div>
                                <?php endif; ?>
                                <input type="file" id="img_logotipo" name="img_logotipo" accept="image/png, image/jpeg, image/webp"
                                       class="w-full text-xs text-gray-700 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-gray-300 file:text-xs file:font-semibold file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label for="texto" class="font-medium text-gray-700 block">Título Principal (Panel Izquierdo):</label>
                        <input type="text" id="texto" name="texto" required
                               value="<?php echo htmlspecialchars($config_login['texto'] ?? ''); ?>"
                               placeholder="Ej. Sistema de administración hotelero"
                               class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600">
                    </div>

                    <div class="space-y-1">
                        <label for="descripcion" class="font-medium text-gray-700 block">Slogan (Texto inferior):</label>
                        <textarea id="descripcion" name="descripcion" rows="3" required
                                  placeholder="Escribe la descripción que aparece debajo del título..."
                                  class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-gray-800 focus:outline-none focus:border-gray-600"><?php echo htmlspecialchars($config_login['descripcion'] ?? ''); ?></textarea>
                    </div>

                    <div class="pt-3 flex justify-end border-t border-gray-100">
                        <button type="submit" disabled
                                class="js-btn-guardar px-4 py-2 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-xs font-medium transition-all opacity-50 cursor-not-allowed">
                            Guardar
                        </button>
                    </div>
                </form>
            </div>

            <!-- Tarjeta derecha: Acerca de -->
            <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm text-xs text-gray-600 flex flex-col space-y-4">
                <div class="border-b border-gray-100 pb-3">
                    <h3 class="text-xs md:text-sm font-semibold text-gray-800 inline-flex items-center gap-1.5">
                        <img src="icons/acerca.png" alt="Acerca de" class="w-4 h-4 object-contain">
                        <span>Acerca de</span>
                    </h3>
                </div>

                <div class="space-y-2.5 text-xs text-gray-600">
                    <div class="flex justify-between gap-2">
                        <span class="font-medium text-gray-500">Sistema:</span>
                        <span class="font-semibold text-gray-800">HotelSys</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="font-medium text-gray-500">Versión:</span>
                        <span class="font-mono text-gray-800">2.0</span>
                    </div>
                </div>

                <div class="pt-4 border-t border-gray-100 space-y-3 text-xs text-gray-600">
                    <div class="flex justify-between gap-2">
                        <span class="font-medium text-gray-500">Desarrollado por:</span>
                        <span class="text-gray-800">Equipo UTS</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="font-medium text-gray-500">Soporte técnico:</span>
                        <button type="button" onclick="copiarCorreo('oficial.hotelsys@gmail.com')"
                                title="Copiar correo electrónico"
                                class="text-gray-900 hover:underline truncate cursor-pointer text-right">
                            oficial.hotelsys@gmail.com
                        </button>
                    </div>
                    <div class="space-y-2 pt-1">
                        <span class="font-medium text-gray-500 block">Redes Sociales:</span>
                        <div class="flex flex-wrap items-center justify-center gap-4">
                            <a href="https://www.facebook.com/share/1DjgNtvQF2/" target="_blank" rel="noopener noreferrer"
                               title="Facebook" aria-label="Facebook"
                               class="inline-flex items-center gap-1.5 text-gray-700 hover:text-teal-800 transition-colors">
                                <img src="icons/facebook.png" alt="Facebook" class="w-4 h-4 object-contain">
                                <span>HotelSys</span>
                            </a>
                            <a href="https://www.instagram.com/oficial.hotelsys?bqrl=MTVscmYyNTEzOHl0aw==" target="_blank" rel="noopener noreferrer"
                               title="Instagram" aria-label="Instagram"
                               class="inline-flex items-center gap-1.5 text-gray-700 hover:text-teal-800 transition-colors">
                                <img src="icons/instagram.png" alt="Instagram" class="w-4 h-4 object-contain">
                                <span>oficial.hotelsys</span>
                            </a>
                            <a href="https://whatsapp.com/channel/0029VbEMlMjFMqra9mKEde2q" target="_blank" rel="noopener noreferrer"
                               title="Canal de WhatsApp" aria-label="Canal de WhatsApp"
                               class="inline-flex items-center gap-1.5 text-gray-700 hover:text-teal-800 transition-colors">
                                <img src="icons/whatsapp.png" alt="WhatsApp" class="w-4 h-4 object-contain">
                                <span>Canal de Whatsapp</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="mt-auto pt-4 border-t border-gray-100 space-y-4 text-[11px] text-center">
                    <div class="flex items-center justify-between gap-3 text-left">
                        <div class="space-y-0.5">
                            <div class="font-semibold text-gray-800">Descarga nuestra App movil para camaristas: </div>
                            <div class="text-gray-600">Haz clic en el botón descargar para continuar la des...</div>
                        </div>
                        <a href="descarga_apk/hotelsys.apk" download="hotelsys.apk"
                           class="px-3 py-1.5 bg-[#014d4e] hover:bg-[#013b3c] text-white rounded-lg text-[11px] font-medium transition-colors shrink-0">
                            Descargar
                        </a>
                    </div>
                    <div class="pt-4 border-t border-gray-100 space-y-1">
                        <div class="text-gray-900">
                            <a href="avisoprivacidad.php" class="hover:underline">Políticas de Privacidad</a>
                            <span>•</span>
                            <a href="terminos.php" class="hover:underline">Términos de Uso</a>
                        </div>
                        <div class="text-gray-400">© 2026 HotelSys. Todos los derechos reservados.</div>
                    </div>
                </div>
            </div>

        </div>
    </div>

</div>
</main>
</div>

<script>
    document.addEventListener('selectstart', function(e) {
        const tag = e.target && e.target.tagName ? e.target.tagName.toUpperCase() : '';
        const esEditable = e.target && (tag === 'INPUT' || tag === 'TEXTAREA' || e.target.isContentEditable);
        if (!esEditable) {
            e.preventDefault();
        }
    });

    function mostrarNotificacion(mensaje, tipo = 'success') {
        const contenedor = document.getElementById('contenedorNotificaciones');
        const toast = document.createElement('div');

        let bgColor = '';
        if (tipo === 'success') {
            bgColor = 'bg-emerald-600 text-white border-emerald-700 shadow-emerald-950/20';
        } else if (tipo === 'error' || tipo === 'danger') {
            bgColor = 'bg-red-600 text-white border-red-700 shadow-red-950/20';
        } else {
            bgColor = 'bg-gray-900 text-white border-gray-800';
        }

        toast.className = `pointer-events-auto px-4 py-3 rounded-xl shadow-xl text-xs font-semibold border flex items-center gap-2 animate-toast-8s ${bgColor}`;
        toast.innerHTML = `<span>${mensaje}</span>`;

        contenedor.appendChild(toast);

        setTimeout(() => {
            toast.remove();
        }, 8000);
    }

    function evaluarRequisitosContrasena(password) {
        return {
            length: password.length >= 8,
            upper: /[A-Z]/.test(password),
            lower: /[a-z]/.test(password),
            number: /[0-9]/.test(password),
            special: /[^A-Za-z0-9]/.test(password)
        };
    }

    function contrasenaCumpleTodo(password) {
        if (password === '') return true;
        const estado = evaluarRequisitosContrasena(password);
        return estado.length && estado.upper && estado.lower && estado.number && estado.special;
    }

    function validarContrasenaCliente(password) {
        const estado = evaluarRequisitosContrasena(password);
        if (!estado.length) return 'La nueva contraseña debe tener al menos 8 caracteres.';
        if (!estado.upper) return 'La nueva contraseña debe incluir al menos una letra mayúscula.';
        if (!estado.lower) return 'La nueva contraseña debe incluir al menos una letra minúscula.';
        if (!estado.number) return 'La nueva contraseña debe incluir al menos un número.';
        if (!estado.special) return 'La nueva contraseña debe incluir al menos un carácter especial.';
        return null;
    }

    const inputPass = document.getElementById('contrasena');
    const modalReqPass = document.getElementById('modalRequisitosPass');
    const listaReq = document.getElementById('requisitosContrasena');

    if (inputPass && modalReqPass && listaReq) {
        const posicionarModalPass = () => {
            const rect = inputPass.getBoundingClientRect();
            const anchoModal = 288; // w-72
            let left = rect.left;
            if (left + anchoModal > window.innerWidth - 12) {
                left = Math.max(12, window.innerWidth - anchoModal - 12);
            }
            const top = rect.bottom + 8;
            modalReqPass.style.left = `${left}px`;
            modalReqPass.style.top = `${top}px`;
        };

        const actualizarModalPass = () => {
            const val = inputPass.value;
            if (val === '') {
                modalReqPass.classList.add('hidden');
                return;
            }

            const estado = evaluarRequisitosContrasena(val);
            Object.entries(estado).forEach(([clave, cumplido]) => {
                const item = listaReq.querySelector(`[data-req="${clave}"]`);
                if (!item) return;
                const icono = item.querySelector('span:first-child');
                if (cumplido) {
                    item.classList.remove('text-red-600');
                    item.classList.add('text-emerald-600');
                    if (icono) icono.textContent = '✓';
                } else {
                    item.classList.remove('text-emerald-600');
                    item.classList.add('text-red-600');
                    if (icono) icono.textContent = '✗';
                }
            });

            posicionarModalPass();
            modalReqPass.classList.remove('hidden');
        };

        inputPass.addEventListener('input', actualizarModalPass);
        inputPass.addEventListener('focus', () => {
            if (inputPass.value !== '') {
                actualizarModalPass();
            }
        });
        inputPass.addEventListener('blur', () => {
            modalReqPass.classList.add('hidden');
        });
        window.addEventListener('resize', () => {
            if (!modalReqPass.classList.contains('hidden')) {
                posicionarModalPass();
            }
        });
        window.addEventListener('scroll', () => {
            if (!modalReqPass.classList.contains('hidden')) {
                posicionarModalPass();
            }
        }, true);
    }

    const formCuenta = document.querySelector('.js-form-cuenta');
    if (formCuenta && inputPass) {
        formCuenta.addEventListener('submit', (e) => {
            const passVal = inputPass.value;
            if (passVal !== '') {
                const errorPass = validarContrasenaCliente(passVal);
                if (errorPass) {
                    e.preventDefault();
                    mostrarNotificacion(errorPass, 'error');
                    inputPass.focus();
                }
            }
        });
    }

    function copiarTexto(valor, mensajeExito, mensajeError) {
        if (!valor) return;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(valor).then(() => {
                mostrarNotificacion(mensajeExito, 'success');
            }).catch(() => {
                copiarFallback(valor, mensajeExito, mensajeError);
            });
        } else {
            copiarFallback(valor, mensajeExito, mensajeError);
        }
    }

    function copiarFallback(valor, mensajeExito, mensajeError) {
        const temp = document.createElement('textarea');
        temp.value = valor;
        temp.setAttribute('readonly', '');
        temp.style.position = 'absolute';
        temp.style.left = '-9999px';
        document.body.appendChild(temp);
        temp.select();
        try {
            document.execCommand('copy');
            mostrarNotificacion(mensajeExito, 'success');
        } catch (e) {
            mostrarNotificacion(mensajeError, 'error');
        }
        temp.remove();
    }

    function copiarIdentificador(valor) {
        copiarTexto(valor, 'Identificador copiado al portapapeles', 'No se pudo copiar el identificador');
    }

    function regresarPaginaAnterior() {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            window.location.href = 'index.php';
        }
    }

    function copiarCorreo(valor) {
        copiarTexto(valor, 'Correo electrónico copiado al portapapeles', 'No se pudo copiar el correo electrónico');
    }

    // Control de estado de botones: deshabilitados y medio oscurecidos hasta detectar cambios reales y válidos
    document.querySelectorAll('.js-form-cambios').forEach((form) => {
        const btn = form.querySelector('.js-btn-guardar');
        if (!btn) return;

        const campoPass = form.querySelector('#contrasena');

        const campos = Array.from(form.querySelectorAll('input, textarea, select')).filter((el) => {
            if (el.type === 'hidden') return false;
            if (el.readOnly || el.disabled) return false;
            return true;
        });

        const valoresIniciales = new Map();
        campos.forEach((el) => {
            if (el.type === 'file') {
                valoresIniciales.set(el, 0);
            } else {
                valoresIniciales.set(el, el.value);
            }
        });

        const actualizarEstadoBoton = () => {
            let hayCambios = false;

            for (const el of campos) {
                if (el.type === 'file') {
                    if (el.files && el.files.length > 0) {
                        hayCambios = true;
                        break;
                    }
                } else {
                    if (el.value !== valoresIniciales.get(el)) {
                        hayCambios = true;
                        break;
                    }
                }
            }

            const passValida = campoPass ? contrasenaCumpleTodo(campoPass.value) : true;
            const habilitar = hayCambios && passValida;

            btn.disabled = !habilitar;
            if (habilitar) {
                btn.classList.remove('opacity-50', 'cursor-not-allowed');
                btn.classList.add('cursor-pointer');
            } else {
                btn.classList.add('opacity-50', 'cursor-not-allowed');
                btn.classList.remove('cursor-pointer');
            }
        };

        actualizarEstadoBoton();

        campos.forEach((el) => {
            el.addEventListener('input', actualizarEstadoBoton);
            el.addEventListener('change', actualizarEstadoBoton);
        });
    });

    <?php if ($alertaTipo && $alertaTexto): ?>
    mostrarNotificacion(<?php echo json_encode($alertaTexto); ?>, <?php echo json_encode($alertaTipo); ?>);
    <?php endif; ?>
</script>

</body>
</html>