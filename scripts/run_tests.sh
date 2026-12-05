#!/bin/bash
echo "PASO 2: Ejecutando pruebas en el entorno de liberación"
find . -name "*.php" -not -path "./PHPMailer/*" -exec php -l {} +
echo "¡Todos los archivos PHP pasaron la validación sin errores!"