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

include 'includes/header.php';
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
</style>

<div class="px-4 md:px-8 py-4 space-y-5 max-w-7xl mx-auto w-full text-gray-700">

    <!-- Encabezado de sección -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-200">
        <div class="flex items-center gap-2">
            <img src="icons/acerca.png" alt="Términos de Uso" class="w-4 h-4 object-contain">
            <h2 class="text-sm md:text-base font-bold text-gray-800 tracking-wide">Términos de Uso</h2>
        </div>

        <a href="javascript:history.back()"
           class="px-3 py-1.5 bg-[#014d4e] hover:bg-[#013b3c] text-white text-xs font-medium rounded-xl transition-colors shadow-sm inline-flex items-center gap-1.5 cursor-pointer shrink-0">
            <img src="icons/regresar.png" alt="Regresar" class="w-3.5 h-3.5 object-contain brightness-0 invert">
            <span>Regresar</span>
        </a>
    </div>

    <!-- Tarjeta principal -->
    <div class="bg-white border border-gray-200 rounded-xl p-5 md:p-6 shadow-sm space-y-5 text-xs text-gray-600 leading-relaxed">

        <div class="border-b border-gray-100 pb-3 space-y-1">
            <h3 class="text-sm font-bold text-gray-900">Términos y Condiciones de Uso — HotelSys</h3>
            <p class="text-[11px] text-gray-400">Última actualización: Noviembre 2026</p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">1. Aceptación de los términos</h4>
            <p>
                Al acceder y utilizar <strong>HotelSys</strong> (versión 2.0, desarrollado por <strong>Equipo UTS</strong>) y su aplicación móvil para camaristas, el usuario acepta cumplir con los presentes Términos de Uso, así como con las políticas operativas y de seguridad establecidas para la administración del establecimiento.
            </p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">2. Cuentas de acceso y responsabilidades</h4>
            <p>Cada usuario o miembro del personal autorizado es responsable de:</p>
            <ul class="list-disc pl-5 space-y-1 text-gray-600">
                <li>Mantener la confidencialidad de sus credenciales de acceso y utilizar una contraseña segura.</li>
                <li>No compartir su sesión ni realizar operaciones a nombre de terceros sin autorización.</li>
                <li>Reportar de inmediato cualquier uso no autorizado, incidencia o fallo detectado en el sistema.</li>
            </ul>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">3. Uso adecuado de la plataforma y la app móvil</h4>
            <p>
                El sistema está destinado exclusivamente a la gestión interna y operativa del hotel, incluyendo el registro de check-in y check-out, control de habitaciones, servicios, personal, camaristas y configuraciones autorizadas. Queda prohibido alterar registros de forma indebida, vulnerar la seguridad del sistema o darle un uso ajeno a su finalidad operativa.
            </p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">4. Propiedad intelectual</h4>
            <p>
                El diseño, código, estructura, logotipos y demás elementos desarrollados para <strong>HotelSys</strong> pertenecen a sus respectivos autores y titulares. Su reproducción, distribución o modificación no autorizada queda sujeta a las disposiciones aplicables.
            </p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">5. Disponibilidad y soporte técnico</h4>
            <p>
                Se procura mantener la continuidad y correcto funcionamiento de <strong>HotelSys</strong>, sin perjuicio de pausas por mantenimiento, actualizaciones o ajustes técnicos. Para soporte técnico o consultas relacionadas con estos términos, puedes escribir a:
            </p>
            <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 space-y-1 text-[11px]">
                <div><strong class="text-gray-800">Soporte técnico:</strong> <span class="font-mono text-gray-900">oficial.hotelsys@gmail.com</span></div>
                <div><strong class="text-gray-800">Desarrollado por:</strong> Equipo UTS</div>
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100 text-center space-y-1 text-[11px]">
            <div>
                <a href="avisoprivacidad.php" class="text-gray-700 hover:underline">Políticas de Privacidad</a>
            </div>
            <div class="text-gray-400">© 2026 HotelSys. Todos los derechos reservados.</div>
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
</script>

</body>
</html>