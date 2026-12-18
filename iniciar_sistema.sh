#!/usr/bin/env bash
# =====================================================================
#  SALUS INFIRMORUM - Levantar el sistema
#  1) Inicia MySQL y Apache (XAMPP), corrigiendo errores comunes.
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
iniciar_mysql() {
    titulo "MySQL"
    local pid
    pid=$(pid_en_puerto 3306)
    if [ -n "$pid" ]; then
        if [ "$(nombre_proceso "$pid")" = "mysqld.exe" ]; then
            verde "MySQL ya esta corriendo (puerto 3306)."
            return 0
        fi
        rojo "El puerto 3306 esta ocupado por '$(nombre_proceso "$pid")' (PID $pid)."
        rojo "Cierre ese programa (otro MySQL/MariaDB instalado) y vuelva a ejecutar."
        return 1
    fi

    # Correccion: archivo .pid viejo de un cierre inesperado
    if ! proceso_corriendo mysqld.exe; then
        for f in "$XAMPP"/mysql/data/*.pid; do
            [ -f "$f" ] && { amarillo "Borrando PID viejo: $(basename "$f")"; rm -f "$f"; }
        done
    fi

    echo "Iniciando MySQL..."
    lanzar_oculto "$XAMPP/mysql/bin/mysqld.exe" "--defaults-file=$(win "$XAMPP/mysql/bin/my.ini") --standalone"
    if esperar_puerto 3306 25; then
        verde "MySQL iniciado."
        return 0
    fi

    rojo "MySQL no pudo iniciar. Ultimas lineas del registro:"
    local errlog
    errlog=$(ls -t "$XAMPP"/mysql/data/*.err 2>/dev/null | head -1)
    [ -n "$errlog" ] && tail -n 15 "$errlog"
    if [ -n "$errlog" ] && grep -qiE "aria|crashed|corrupt" <(tail -n 40 "$errlog"); then
        amarillo "Parece una tabla/log danado por un apagado brusco."
        amarillo "Solucion habitual: restaurar desde C:\\xampp\\mysql\\backup (haga copia de 'data' antes)."
    fi
    return 1
}

# ---------- Apache ----------
iniciar_apache() {
    titulo "Apache"
    local pid80
    pid80=$(pid_en_puerto 80)
    if [ -n "$pid80" ] && [ "$(nombre_proceso "$pid80")" = "httpd.exe" ]; then
        verde "Apache ya esta corriendo (puerto 80)."
        if [ -z "$(pid_en_puerto $PUERTO_TUNEL)" ] || [ -z "$(pid_en_puerto $PUERTO_LOCAL)" ]; then
            amarillo "Pero no escucha en $PUERTO_TUNEL/$PUERTO_LOCAL (tunel/WiFi). Reiniciando Apache..."
            taskkill //F //IM httpd.exe >/dev/null 2>&1
            sleep 2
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

MODO="local"
if [ $SOLO_LOCAL -eq 0 ]; then
    iniciar_tunel && MODO="internet"
fi

IP=$(ip_lan)
URL_LOCAL="http://localhost:$PUERTO_LOCAL/"
c=$(codigo_http "http://127.0.0.1:$PUERTO_LOCAL/login.php" 8)
[[ "$c" =~ ^(200|301|302)$ ]] || amarillo "Aviso: el sitio local :$PUERTO_LOCAL respondio con codigo $c."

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
