<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit;
}

require_once 'config/conexion.php';

include 'includes/header.php';
?>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <div class="bg-white border border-gray-200 rounded-xl p-8 md:p-12 shadow-sm flex flex-col items-center justify-center text-center min-h-[320px] space-y-3">
        <img src="icons/aviso.png" alt="Aviso" class="w-10 h-10 object-contain">

        <h3 class="text-sm md:text-base font-bold text-gray-800">
            ¡Upps! Módulo en desarrollo
        </h3>

        <p class="text-xs text-gray-500 max-w-md leading-relaxed">
            ¡Vaya! Esta sección aún se encuentra en desarrollo y estará disponible próximamente. ¡Gracias por tu paciencia!
        </p>
    </div>

</div>
</main>
</div>

</body>
</html>