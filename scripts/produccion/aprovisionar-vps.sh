#!/usr/bin/env bash
# Prepara un VPS Ubuntu 24.04 recién creado para ClickTap. Se ejecuta una sola vez, como root:
#
#   bash aprovisionar-vps.sh <usuario> "<clave pública SSH>"
#
# Crea el usuario que despliega (solo entra con clave SSH), cierra el acceso de root y por contraseña,
# deja el cortafuegos con SSH como único puerto abierto (el panel entra por Cloudflare Tunnel), activa
# fail2ban, las actualizaciones de seguridad automáticas y 2 GB de swap, e instala Docker con Compose.
#
# IMPORTANTE: antes de cerrar la sesión de root, comprueba en otra terminal que entras con el usuario nuevo.
# Si quedas fuera, usa la consola web del proveedor (Vultr > View Console).
set -euo pipefail

USUARIO="${1:-}"
CLAVE_SSH="${2:-}"

if [ "$(id -u)" -ne 0 ] || [ -z "$USUARIO" ] || [ -z "$CLAVE_SSH" ]; then
    echo "Uso (como root): $0 <usuario> \"<clave pública SSH>\"" >&2
    exit 1
fi
case "$CLAVE_SSH" in
    ssh-ed25519\ *|ssh-rsa\ *|ecdsa-sha2-*) ;;
    *)
        echo "La clave no parece una clave pública SSH (ssh-ed25519 ...)." >&2
        exit 1
        ;;
esac

export DEBIAN_FRONTEND=noninteractive

echo "[1/8] Sistema base y zona horaria..."
timedatectl set-timezone America/Santiago
apt-get update -q
apt-get -y -q upgrade
apt-get install -y -q ca-certificates curl git gnupg ufw fail2ban unattended-upgrades

echo "[2/8] Usuario $USUARIO con acceso por clave..."
if ! id "$USUARIO" >/dev/null 2>&1; then
    adduser --disabled-password --gecos "" "$USUARIO"
fi
usermod -aG sudo "$USUARIO"
# Sin contraseña que adivinar: sudo sin contraseña, igual que el usuario por defecto de las imágenes cloud.
echo "$USUARIO ALL=(ALL) NOPASSWD:ALL" > "/etc/sudoers.d/90-$USUARIO"
chmod 440 "/etc/sudoers.d/90-$USUARIO"
install -d -m 700 -o "$USUARIO" -g "$USUARIO" "/home/$USUARIO/.ssh"
touch "/home/$USUARIO/.ssh/authorized_keys"
grep -qxF "$CLAVE_SSH" "/home/$USUARIO/.ssh/authorized_keys" || echo "$CLAVE_SSH" >> "/home/$USUARIO/.ssh/authorized_keys"
chmod 600 "/home/$USUARIO/.ssh/authorized_keys"
chown "$USUARIO:$USUARIO" "/home/$USUARIO/.ssh/authorized_keys"

echo "[3/8] Cortafuegos: solo SSH..."
ufw default deny incoming
ufw default allow outgoing
ufw allow OpenSSH
ufw --force enable

echo "[4/8] fail2ban y actualizaciones de seguridad automáticas..."
systemctl enable --now fail2ban
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
APT::Periodic::AutocleanInterval "7";
EOF

echo "[5/8] Swap de 2 GB..."
if [ ! -f /swapfile ]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
echo 'vm.swappiness=10' > /etc/sysctl.d/90-clicktap.conf
sysctl -p /etc/sysctl.d/90-clicktap.conf

echo "[6/8] Docker y Docker Compose (repositorio oficial)..."
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
    > /etc/apt/sources.list.d/docker.list
apt-get update -q
apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
mkdir -p /etc/docker
cat > /etc/docker/daemon.json <<'EOF'
{
  "live-restore": true,
  "log-driver": "json-file",
  "log-opts": { "max-size": "10m", "max-file": "5" }
}
EOF
systemctl restart docker
usermod -aG docker "$USUARIO"

echo "[7/8] Carpetas de la aplicación, respaldos y registros..."
install -d -m 755 -o "$USUARIO" -g "$USUARIO" /opt/clicktap
install -d -m 700 -o "$USUARIO" -g "$USUARIO" /var/backups/clicktap
install -d -m 755 -o "$USUARIO" -g "$USUARIO" /var/log/clicktap

echo "[8/8] SSH: sin root ni contraseñas..."
# sshd usa el primer valor que encuentra: 01- se lee antes que 50-cloud-init.conf (que activa contraseñas).
cat > /etc/ssh/sshd_config.d/01-clicktap.conf <<EOF
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
AllowUsers $USUARIO
MaxAuthTries 3
X11Forwarding no
EOF
sshd -t
systemctl reload ssh || systemctl restart ssh

cat <<EOF

Listo. Antes de cerrar esta sesión, comprueba en otra terminal:
  ssh $USUARIO@<ip-del-vps>
Después, como $USUARIO:
  git clone <repositorio> /opt/clicktap && cd /opt/clicktap
y sigue docs/DESPLIEGUE_VPS.md.
EOF
