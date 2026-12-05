#!/bin/bash
echo "PASO 3: Generando paquete de despliegue"
rsync -av --exclude='.git' --exclude='.github' --exclude='scripts' --exclude='build_release' . build_release/
echo "¡Paquete de despliegue generado con éxito en build_release/!"