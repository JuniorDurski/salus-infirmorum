#!/usr/bin/env bash
# =====================================================================
#  SALUS INFIRMORUM - Levantar el sistema
#  1) Inicia MySQL y Apache (XAMPP), corrigiendo errores comunes. Si MySQL esta
#     colgado lo cierra, copia los datos, repara sus tablas internas y lo reinicia.
#     Pide permiso de administrador solo si Windows no deja cerrar un proceso.
#  2) Intenta publicarlo en Internet con el tunel de Cloudflare.
#  3) Si el tunel no funciona, deja el sistema en modo LOCAL / WiFi.
#  Al final indica en que direccion quedo activo.
#
#  Uso (Git Bash):   ./iniciar_sistema.sh
#  Solo local:       ./iniciar_sistema.sh --local
# =====================================================================

XAMPP="/c/xampp"
PROYECTO="salus-infirmorum"
CLOUDFLARED="/c/Program Files (x86)/cloudflared/cloudflared.exe"
CF_DIR="$HOME/.cloudflared"
CF_CONFIG="$CF_DIR/config.yml"
CF_LOG="$CF_DIR/salus-tunel.log"
TUNEL="salus"
URL_PUBLICA="https://salus.isidorustech.com"
PUERTO_TUNEL=8090          # sitio interno que usa cloudflared
PUERTO_LOCAL=8080          # sitio para el WiFi / red local
NOMBRE_PC=$(hostname | tr '[:upper:]' '[:lower:]')

if ! command -v cygpath >/dev/null 2>&1; then
    echo "Este script necesita Git Bash (no el bash de WSL)."
    echo "Ejecute con doble clic: iniciar_sistema.bat"
    read -rp "Enter para salir" _ || true
    exit 1
fi

SOLO_LOCAL=0
[ "$1" = "--local" ] && SOLO_LOCAL=1

# ---------- utilidades ----------
verde()    { printf '\033[32m%s\033[0m\n' "$*"; }
amarillo() { printf '\033[33m%s\033[0m\n' "$*"; }
rojo()     { printf '\033[31m%s\033[0m\n' "$*"; }
titulo()   { printf '\n\033[1;36m== %s ==\033[0m\n' "$*"; }

win() { cygpath -w "$1"; }

# PID que escucha en un puerto (vacio si nadie)
pid_en_puerto() {
    netstat -ano 2>/dev/null | tr -d '\r' \
      | awk -v p=":$1" '$1=="TCP" && $4=="LISTENING" && substr($2, length($2)-length(p)+1)==p {print $5; exit}'
}
nombre_proceso() {
    tasklist //FI "PID eq $1" //FO CSV //NH 2>/dev/null | tr -d '\r' | head -1 | cut -d'"' -f2
}
proceso_corriendo() {
    tasklist //FI "IMAGENAME eq $1" //NH 2>/dev/null | grep -qi "$1"
}
ruta_proceso() { # vacio si el proceso es de otro usuario o de administrador
    powershell.exe -NoProfile -Command "(Get-Process -Id $1 -ErrorAction SilentlyContinue).Path" 2>/dev/null | tr -d '\r'
}
esperar_cierre() { # pid segundos
    local i
    for ((i=0; i<$2; i++)); do
        [ "$(nombre_proceso "$1" | grep -ci '\.exe$')" = "0" ] && return 0
        sleep 1
    done
    return 1
}
# Cierra un proceso a la fuerza. Si Windows lo impide, pide permiso de administrador.
terminar_pid() { # pid nombre
    taskkill //F //T //PID "$1" >/dev/null 2>&1
    esperar_cierre "$1" 5 && return 0
    amarillo "Windows no deja cerrar $2 (PID $1). Acepte el permiso de administrador..."
    powershell.exe -NoProfile -Command \
      "Start-Process taskkill.exe -ArgumentList '/F /T /PID $1' -Verb RunAs -Wait -WindowStyle Hidden" >/dev/null 2>&1
    esperar_cierre "$1" 10 && return 0
    rojo "No se pudo cerrar $2 (PID $1). Reinicie la computadora y vuelva a ejecutar."
    return 1
}
# Inicia un programa oculto y separado de esta ventana
lanzar_oculto() {
    local exe="$1"; shift
    local argumentos=""
    [ $# -gt 0 ] && argumentos="-ArgumentList '$*'"   # PowerShell no acepta lista vacia
    powershell.exe -NoProfile -Command \
      "Start-Process -FilePath '$(win "$exe")' $argumentos -WindowStyle Hidden" >/dev/null 2>&1
}
esperar_puerto() { # puerto segundos
    local i
    for ((i=0; i<$2; i++)); do
        [ -n "$(pid_en_puerto "$1")" ] && return 0
        sleep 1
    done
    return 1
}
codigo_http() {
    curl -s -o /dev/null -w '%{http_code}' --max-time "${2:-10}" "$1" 2>/dev/null
}

# ---------- MySQL ----------
# Que el puerto 3306 este abierto no alcanza: MySQL puede quedar colgado, aceptar
# la conexion y no contestar nunca. "ping" da bien aunque la clave sea incorrecta.
mysql_responde() {
    timeout 10 "$XAMPP/mysql/bin/mysqladmin.exe" --no-defaults -h 127.0.0.1 -P 3306 \
        -u root --connect-timeout=4 ping >/dev/null 2>&1
}
esperar_mysql() { # segundos
    local fin=$((SECONDS + $1))
    while :; do
        mysql_responde && return 0
        [ $SECONDS -ge $fin ] && return 1
        sleep 1
    done
}
# PID del mysqld de XAMPP aunque todavia no escuche en el puerto
pid_mysql_xampp() {
    powershell.exe -NoProfile -Command \
      "(Get-Process mysqld -ErrorAction SilentlyContinue | Where-Object { \$_.Path -like '$(win "$XAMPP")\\*' } | Select-Object -First 1).Id" \
      2>/dev/null | tr -d '\r'
}

# Falso si el MySQL actual se inicio sin redirigir la salida (p. ej. desde el panel de
# XAMPP): su registro queda cortado antes de "ready" porque sigue dentro de una tabla.
registro_mysql_sano() {
    local registro="$XAMPP/mysql/data/mysql_error.log"
    [ -f "$registro" ] || return 0
    tac "$registro" | awk '/ready for connections/ {ok=1; exit} /Starting MariaDB/ {exit} END {exit !ok}'
}
# Apagado normal, sin riesgo para los datos
apagar_mysql() { # pid
    timeout 20 "$XAMPP/mysql/bin/mysqladmin.exe" --no-defaults -h 127.0.0.1 -P 3306 \
        -u root --connect-timeout=4 shutdown >/dev/null 2>&1 && esperar_cierre "$1" 60
}

# Copia completa de los datos, con MySQL detenido. Como maximo una por semana.
respaldar_datos() {
    local reciente destino necesita libre
    reciente=$(find "$XAMPP/mysql" -maxdepth 1 -type d -name 'data_respaldo_*' ! -name '*.parcial' -mtime -7 2>/dev/null | head -1)
    if [ -n "$reciente" ]; then
        echo "Ya hay una copia de los datos de esta semana: $(win "$reciente")"
        return 0
    fi
    destino="$XAMPP/mysql/data_respaldo_$(date +%Y%m%d_%H%M%S)"
    necesita=$(du -sk "$XAMPP/mysql/data" | cut -f1)
    libre=$(df -Pk "$XAMPP" | awk 'NR==2 {print $4}')
    if [ "$libre" -lt $((necesita * 2)) ]; then
        amarillo "No hay espacio en disco para copiar los datos completos."
        return 1
    fi
    echo "Copiando los datos antes de reparar (puede tardar unos minutos)..."
    if cp -r "$XAMPP/mysql/data" "$destino.parcial" && mv "$destino.parcial" "$destino"; then
        verde "Copia de los datos: $(win "$destino")"
        return 0
    fi
    amarillo "No se pudo completar la copia de los datos."
    return 1
}

# Revisa las tablas internas de MySQL (usuarios y permisos) y repara las danadas.
# No toca las bases del sistema. MySQL debe estar detenido.
reparar_tablas_sistema() {
    local datos="$XAMPP/mysql/data" chk="$XAMPP/mysql/bin/aria_chk.exe"
    local opciones=("--datadir=$(win "$datos")" "--tmpdir=$(win "$XAMPP/tmp")" -s)
    [ -x "$chk" ] || return 0
    if proceso_corriendo mysqld.exe; then
        amarillo "Hay otro MySQL abierto: no se revisan las tablas internas esta vez."
        return 0
    fi

    local tabla copia="" fallo=0
    for tabla in "$datos"/mysql/*.MAI; do
        [ -f "$tabla" ] || continue
        "$chk" "${opciones[@]}" -c "$(win "$tabla")" >/dev/null 2>&1 && continue

        if [ -z "$copia" ]; then
            copia="$XAMPP/mysql/tablas_sistema_respaldo_$(date +%Y%m%d_%H%M%S)"
            if ! { mkdir -p "$copia" && cp -r "$datos/mysql" "$copia/" && cp "$datos"/aria_log* "$copia/"; }; then
                rojo "No se pudieron respaldar las tablas internas; no se repara nada."
                return 1
            fi
        fi
        amarillo "Tabla interna danada: $(basename "$tabla" .MAI). Reparando..."
        "$chk" "${opciones[@]}" -r "$(win "$tabla")" >/dev/null 2>&1
        if ! "$chk" "${opciones[@]}" -c "$(win "$tabla")" >/dev/null 2>&1; then
            "$chk" "${opciones[@]}" --safe-recover "$(win "$tabla")" >/dev/null 2>&1
        fi
        if "$chk" "${opciones[@]}" -c "$(win "$tabla")" >/dev/null 2>&1; then
            verde "Reparada: $(basename "$tabla" .MAI)"
        else
            rojo "No se pudo reparar $(basename "$tabla" .MAI); se deja como estaba."
            cp "$copia/mysql/$(basename "$tabla" .MAI)".MA? "$datos/mysql/"
            fallo=1
        fi
    done
    [ -n "$copia" ] && echo "Tablas internas originales: $(win "$copia")"
    return $fallo
}

# Arranca mysqld y espera a que conteste de verdad
arrancar_mysql() {
    # Correccion: archivo .pid viejo de un cierre inesperado
    local f
    for f in "$XAMPP"/mysql/data/*.pid; do
        [ -f "$f" ] && { amarillo "Borrando PID viejo: $(basename "$f")"; rm -f "$f"; }
    done
    echo "Iniciando MySQL..."
    # La salida DEBE ir a archivos. Con solo "-WindowStyle Hidden" (y sin redirigir),
    # mysqld pierde su registro al arrancar y escribe los mensajes dentro de una tabla
    # interna cualquiera (mysql.db, proxies_priv...), danandola en cada inicio.
    powershell.exe -NoProfile -Command \
      "Start-Process -FilePath '$(win "$XAMPP/mysql/bin/mysqld.exe")' -ArgumentList '--defaults-file=$(win "$XAMPP/mysql/bin/my.ini") --standalone' -WindowStyle Hidden -RedirectStandardOutput '$(win "$XAMPP/tmp")\\mysql_salida.log' -RedirectStandardError '$(win "$XAMPP/tmp")\\mysql_errores.log'" >/dev/null 2>&1
    esperar_puerto 3306 60 && esperar_mysql 30
}

iniciar_mysql() {
    titulo "MySQL"
    local pid ruta
    pid=$(pid_en_puerto 3306)
    if [ -n "$pid" ] && [ "$(nombre_proceso "$pid")" != "mysqld.exe" ]; then
        rojo "El puerto 3306 esta ocupado por '$(nombre_proceso "$pid")' (PID $pid)."
        rojo "Cierre ese programa (otro MySQL/MariaDB instalado) y vuelva a ejecutar."
        return 1
    fi
    if [ -z "$pid" ]; then
        pid=$(pid_mysql_xampp)
        # Corre pero aun no escucha: puede estar recuperandose de un apagado brusco
        [ -n "$pid" ] && { echo "MySQL esta arrancando, esperando..."; esperar_puerto 3306 60; }
    fi

    if [ -n "$pid" ]; then
        if esperar_mysql 20; then
            if registro_mysql_sano; then
                verde "MySQL ya esta corriendo y responde (puerto 3306)."
                return 0
            fi
            amarillo "MySQL responde, pero se inicio de una forma que dana sus tablas internas"
            amarillo "(puede pasar al iniciarlo desde el panel de XAMPP). Reiniciandolo bien..."
            if ! apagar_mysql "$pid"; then
                amarillo "No se pudo apagar de forma normal; se deja como esta."
                mysql_responde && return 0
                return 1
            fi
            pid=""
        fi
    fi

    if [ -n "$pid" ]; then
        ruta=$(ruta_proceso "$pid")
        if [ -n "$ruta" ] && [[ "${ruta,,}" != "$(win "$XAMPP" | tr '[:upper:]' '[:lower:]')"\\* ]]; then
            rojo "El MySQL del puerto 3306 no es el de XAMPP y no responde: $ruta"
            rojo "Cierrelo y vuelva a ejecutar."
            return 1
        fi
        amarillo "MySQL esta corriendo pero NO responde (colgado). Reiniciandolo..."
        terminar_pid "$pid" "MySQL" || return 1
        respaldar_datos
    fi

    reparar_tablas_sistema

    local intento
    for intento in 1 2; do
        if arrancar_mysql; then
            verde "MySQL iniciado y respondiendo."
            return 0
        fi
        pid=$(pid_mysql_xampp)
        [ -z "$pid" ] && break       # se cerro solo: el motivo esta en el registro
        amarillo "MySQL arranco pero no responde (intento $intento de 2)."
        terminar_pid "$pid" "MySQL" || return 1
        reparar_tablas_sistema
    done

    rojo "MySQL no pudo iniciar. Ultimas lineas del registro:"
    local errlog
    errlog=$(ls -t "$XAMPP"/mysql/data/mysql_error.log "$XAMPP"/mysql/data/*.err 2>/dev/null | head -1)
    [ -n "$errlog" ] && tail -n 15 "$errlog"
    if [ -n "$errlog" ] && grep -qiE "crashed|corrupt" <(tail -n 40 "$errlog"); then
        amarillo "Parece un dano por apagado brusco. NO borre la carpeta C:\\xampp\\mysql\\data:"
        amarillo "ahi estan los datos. Copiela completa antes de intentar cualquier arreglo."
    fi
    return 1
}

# ---------- Apache ----------
cerrar_apache() {
    local pid
    pid=$(pid_en_puerto 80)
    [ -z "$pid" ] || [ "$(nombre_proceso "$pid")" != "httpd.exe" ] || terminar_pid "$pid" "Apache"
}
# El login usa PHP y la base de datos: si contesta, el sistema funciona completo
sitio_responde() {
    CODIGO_SITIO=$(codigo_http "http://127.0.0.1:$PUERTO_LOCAL/login.php" 15)
    [[ "$CODIGO_SITIO" =~ ^(200|301|302|303)$ ]]
}
comprobar_sitio() {
    sitio_responde && return 0
    amarillo "El sitio no responde (codigo $CODIGO_SITIO). Reiniciando Apache..."
    cerrar_apache && iniciar_apache && sitio_responde
}

iniciar_apache() {
    titulo "Apache"
    local pid80
    pid80=$(pid_en_puerto 80)
    if [ -n "$pid80" ] && [ "$(nombre_proceso "$pid80")" = "httpd.exe" ]; then
        verde "Apache ya esta corriendo (puerto 80)."
        if [ -z "$(pid_en_puerto $PUERTO_TUNEL)" ] || [ -z "$(pid_en_puerto $PUERTO_LOCAL)" ]; then
            amarillo "Pero no escucha en $PUERTO_TUNEL/$PUERTO_LOCAL (tunel/WiFi). Reiniciando Apache..."
            cerrar_apache || return 1
        else
            return 0
        fi
    elif [ -n "$pid80" ]; then
        rojo "El puerto 80 esta ocupado por '$(nombre_proceso "$pid80")' (PID $pid80)."
        rojo "Suele ser IIS, Skype o 'System' (World Wide Web Publishing). Detengalo y reintente."
        return 1
    fi

    # Correccion: el puerto del WiFi ocupado (p. ej. el viejo "php -S 0.0.0.0:8080")
    local pid_local
    pid_local=$(pid_en_puerto $PUERTO_LOCAL)
    if [ -n "$pid_local" ] && [ "$(nombre_proceso "$pid_local")" != "httpd.exe" ]; then
        if [ "$(nombre_proceso "$pid_local")" = "php.exe" ]; then
            amarillo "Cerrando el servidor PHP antiguo del puerto $PUERTO_LOCAL (ahora lo atiende Apache)."
            taskkill //F //PID "$pid_local" >/dev/null 2>&1
            sleep 1
        else
            rojo "El puerto $PUERTO_LOCAL esta ocupado por '$(nombre_proceso "$pid_local")' (PID $pid_local)."
            rojo "Cierre ese programa y vuelva a ejecutar."
            return 1
        fi
    fi

    # Correccion: httpd.pid viejo
    if ! proceso_corriendo httpd.exe && [ -f "$XAMPP/apache/logs/httpd.pid" ]; then
        amarillo "Borrando PID viejo de Apache."
        rm -f "$XAMPP/apache/logs/httpd.pid"
    fi

    # Correccion: revisar sintaxis antes de arrancar
    local sintaxis
    sintaxis=$("$XAMPP/apache/bin/httpd.exe" -t 2>&1)
    if ! echo "$sintaxis" | grep -q "Syntax OK"; then
        rojo "La configuracion de Apache tiene errores:"
        echo "$sintaxis"
        return 1
    fi

    echo "Iniciando Apache..."
    lanzar_oculto "$XAMPP/apache/bin/httpd.exe"
    if esperar_puerto 80 20; then
        verde "Apache iniciado."
        esperar_puerto $PUERTO_TUNEL 5 || amarillo "Aviso: el puerto $PUERTO_TUNEL (tunel) no esta escuchando."
        esperar_puerto $PUERTO_LOCAL 5 || amarillo "Aviso: el puerto $PUERTO_LOCAL (WiFi) no esta escuchando."
        return 0
    fi
    rojo "Apache no pudo iniciar. Ultimas lineas de error.log:"
    tail -n 15 "$XAMPP/apache/logs/error.log" 2>/dev/null
    return 1
}

# ---------- Tunel Cloudflare ----------
tunel_responde() {
    local c
    c=$(codigo_http "$URL_PUBLICA/login.php" 15)
    [[ "$c" =~ ^(200|301|302|303)$ ]]
}

iniciar_tunel() {
    titulo "Internet (Cloudflare)"

    [ -x "$CLOUDFLARED" ] || { rojo "No esta instalado cloudflared."; return 1; }
    [ -f "$CF_CONFIG" ]   || { rojo "Falta $CF_CONFIG"; return 1; }
    local cred
    cred=$(grep -i '^credentials-file:' "$CF_CONFIG" | sed 's/^[^:]*:[[:space:]]*//' | tr -d '\r')
    if [ -n "$cred" ] && [ ! -f "$(cygpath -u "$cred")" ]; then
        rojo "Falta el archivo de credenciales del tunel: $cred"
        return 1
    fi

    # Sin internet no tiene sentido seguir
    if [ "$(codigo_http https://www.cloudflare.com 8)" = "000" ]; then
        rojo "Sin conexion a Internet."
        return 1
    fi

    # El sitio interno del tunel debe responder
    local c
    c=$(codigo_http "http://127.0.0.1:$PUERTO_TUNEL/login.php" 8)
    if [[ ! "$c" =~ ^(200|301|302)$ ]]; then
        rojo "El sitio interno http://127.0.0.1:$PUERTO_TUNEL no responde (codigo $c)."
        return 1
    fi

    if proceso_corriendo cloudflared.exe; then
        echo "cloudflared ya esta corriendo, comprobando..."
        if tunel_responde; then verde "Tunel activo."; return 0; fi
        amarillo "El tunel corre pero no responde. Reiniciandolo..."
        taskkill //F //IM cloudflared.exe >/dev/null 2>&1
        sleep 2
    fi

    local protocolo
    for protocolo in http2 quic; do
        : > "$CF_LOG"
        echo "Iniciando tunel '$TUNEL' (protocolo $protocolo)..."
        lanzar_oculto "$CLOUDFLARED" \
          "--config \"$(win "$CF_CONFIG")\" --logfile \"$(win "$CF_LOG")\" --protocol $protocolo tunnel run $TUNEL"

        local i
        for ((i=0; i<30; i++)); do
            grep -q "Registered tunnel connection" "$CF_LOG" 2>/dev/null && break
            sleep 1
        done

        if grep -q "Registered tunnel connection" "$CF_LOG" 2>/dev/null; then
            # Cloudflare tarda unos segundos en enrutar
            for ((i=0; i<6; i++)); do
                tunel_responde && { verde "Tunel activo."; return 0; }
                sleep 3
            done
            amarillo "El tunel conecto pero $URL_PUBLICA no responde todavia."
        fi

        # Diagnostico de errores conocidos
        if grep -qiE "certificate|x509|clock|time" "$CF_LOG"; then
            amarillo "Error de certificado: revise que la fecha/hora de Windows sea correcta."
        fi
        if grep -qiE "Unauthorized|invalid tunnel credentials|tunnel not found" "$CF_LOG"; then
            rojo "Credenciales del tunel invalidas o tunel borrado. Ver INSTRUCCIONES_PUBLICAR_INTERNET.txt (pasos 2-5)."
            taskkill //F //IM cloudflared.exe >/dev/null 2>&1
            return 1
        fi
        amarillo "Fallo con $protocolo. Ultimas lineas del registro:"
        tail -n 5 "$CF_LOG"
        taskkill //F //IM cloudflared.exe >/dev/null 2>&1
        sleep 2
    done
    return 1
}

# ---------- Direcciones locales ----------
ip_lan() {
    # IP del adaptador con puerta de enlace (WiFi/cable real, no adaptadores virtuales)
    powershell.exe -NoProfile -Command \
      "(Get-NetIPConfiguration | Where-Object { \$_.IPv4DefaultGateway -and \$_.NetAdapter.Status -eq 'Up' } | Select-Object -First 1).IPv4Address.IPAddress" \
      2>/dev/null | tr -d '\r' | head -1
}

# =====================================================================
cd "$(dirname "$0")" || exit 1
printf '\033[1m SALUS INFIRMORUM - arranque del sistema \033[0m\n'

iniciar_mysql  || { rojo "No se puede continuar sin MySQL."; read -rp "Enter para salir"; exit 1; }
iniciar_apache || { rojo "No se puede continuar sin Apache."; read -rp "Enter para salir"; exit 1; }

if ! comprobar_sitio; then
    titulo "EL SISTEMA NO ESTA FUNCIONANDO"
    rojo " MySQL y Apache corren, pero el login no responde (codigo $CODIGO_SITIO)."
    echo " Revise: $(win "$XAMPP/php/logs/php_error_log")"
    echo "         $(win "$XAMPP/apache/logs/error.log")"
    read -rp "Enter para salir" _ || true
    exit 1
fi

MODO="local"
if [ $SOLO_LOCAL -eq 0 ]; then
    iniciar_tunel && MODO="internet"
fi

IP=$(ip_lan)
URL_LOCAL="http://localhost:$PUERTO_LOCAL/"

titulo "SISTEMA ACTIVO"
if [ "$MODO" = "internet" ]; then
    verde  " Modo: INTERNET (desde cualquier lugar)"
    echo   "   $URL_PUBLICA/"
    echo   "   Registro del tunel: $(win "$CF_LOG")"
    ABRIR="$URL_PUBLICA/"
else
    if proceso_corriendo cloudflared.exe; then
        amarillo " Modo: LOCAL (el tunel de Internet sigue corriendo de antes)"
    else
        amarillo " Modo: LOCAL (el tunel de Internet NO esta activo)"
    fi
    ABRIR="$URL_LOCAL"
fi
echo
echo " En esta computadora:  $URL_LOCAL"
echo " En el mismo WiFi (direccion fija, no cambia aunque cambie la IP):"
verde "                       http://$NOMBRE_PC.local:$PUERTO_LOCAL/"
[ -n "$IP" ] && echo " Por IP (puede cambiar): http://$IP:$PUERTO_LOCAL/"
echo
echo " Apache, MySQL y el tunel quedan corriendo en segundo plano."
echo " Para detenerlos: panel de XAMPP, o  taskkill /F /IM cloudflared.exe"

[ -z "$NO_ABRIR" ] && cmd //c start "" "$ABRIR" >/dev/null 2>&1
read -rp "Enter para cerrar esta ventana (el sistema sigue activo)" _ || true
