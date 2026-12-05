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
            <img src="icons/acerca.png" alt="Aviso de Privacidad" class="w-4 h-4 object-contain">
            <h2 class="text-sm md:text-base font-bold text-gray-800 tracking-wide">Políticas de Privacidad</h2>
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
            <h3 class="text-sm font-bold text-gray-900">Aviso de Privacidad Integral — HotelSys</h3>
            <p class="text-[11px] text-gray-400">Última actualización: Noviembre 2026</p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">1. Responsable del tratamiento de los datos</h4>
            <p>
                <strong>HotelSys</strong> (desarrollado por <strong>Equipo UTS</strong>) es responsable del tratamiento de los datos personales y operativos recabados dentro del sistema de administración hotelera y su aplicación móvil para camaristas, conforme a la normativa aplicable en materia de protección de datos personales en México.
            </p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">2. Datos personales que se recaban</h4>
            <p>Para el funcionamiento del sistema, se pueden registrar y administrar los siguientes datos:</p>
            <ul class="list-disc pl-5 space-y-1 text-gray-600">
                <li><strong>Personal administrativo y operativo (usuarios y camaristas):</strong> nombre completo, nombre de usuario, contraseña cifrada, teléfono, correo electrónico, rol o estatus laboral y fotografía de perfil.</li>
                <li><strong>Huéspedes durante el check-in:</strong> nombre completo, número de teléfono, correo electrónico y nacionalidad.</li>
                <li><strong>Operación hotelera:</strong> registros de estancia, check-in y check-out, asignación de habitaciones, limpieza, servicios y movimientos internos del sistema.</li>
            </ul>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">3. Finalidades del tratamiento</h4>
            <p>Los datos recabados se utilizan exclusivamente para:</p>
            <ul class="list-disc pl-5 space-y-1 text-gray-600">
                <li>Autenticar el acceso de usuarios y gestionar permisos o roles dentro de <strong>HotelSys</strong>.</li>
                <li>Coordinar la operación diaria del hotel, disponibilidad de habitaciones, reportes y atención al servicio.</li>
                <li>Mantener la seguridad, trazabilidad y buen funcionamiento de la plataforma y la app móvil para camaristas.</li>
            </ul>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">4. Medidas de seguridad y confidencialidad</h4>
            <p>
                Se implementan medidas administrativas, técnicas y de control de acceso para proteger la información contra daño, pérdida, alteración o uso no autorizado, incluyendo el control de sesiones y el cifrado de contraseñas.
            </p>
        </div>

        <div class="space-y-2">
            <h4 class="text-xs font-bold text-gray-800">5. Derechos ARCO y contacto</h4>
            <p>
                Como titular de tus datos personales, tienes derecho a acceder, rectificar, cancelar u oponerte a su tratamiento (derechos ARCO), así como a revocar tu consentimiento. Para cualquier duda o solicitud relacionada con este aviso, puedes comunicarte a:
            </p>
            <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 space-y-1 text-[11px]">
                <div><strong class="text-gray-800">Soporte técnico:</strong> <span class="font-mono text-gray-900">oficial.hotelsys@gmail.com</span></div>
                <div><strong class="text-gray-800">Sistema:</strong> HotelSys v2.0</div>
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100 text-center space-y-1 text-[11px]">
            <div>
                <a href="terminos.php" class="text-gray-700 hover:underline">Términos de Uso</a>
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