#!/usr/bin/env bash
# One-time hardening for a fresh Ubuntu 24.04 server. Run as root:  sudo bash harden-server.sh deploy_user
#
# !! BEFORE RUNNING !! Make sure the deploy user already has your SSH public key in
# ~deploy_user/.ssh/authorized_keys and that you can log in with it from another terminal.
# This script DISABLES password login and root login over SSH; if no key is installed you lock yourself out.
set -euo pipefail
DEPLOY_USER="${1:?Usage: harden-server.sh <deploy_user>}"
id "$DEPLOY_USER" >/dev/null
[ -s "/home/$DEPLOY_USER/.ssh/authorized_keys" ] || { echo "No SSH key for $DEPLOY_USER. Aborting." >&2; exit 1; }
export DEBIAN_FRONTEND=noninteractive

apt-get update -y && apt-get -y upgrade
apt-get install -y ufw fail2ban unattended-upgrades nginx certbot python3-certbot-nginx \
  postgresql redis-server php8.3-fpm php8.3-{pgsql,redis,mbstring,xml,curl,zip,bcmath,intl,gd} gnupg

# --- Firewall: only SSH, HTTP, HTTPS ---
ufw default deny incoming; ufw default allow outgoing
ufw allow OpenSSH; ufw allow 'Nginx Full'
ufw --force enable

# --- SSH: keys only ---
cat > /etc/ssh/sshd_config.d/99-hardening.conf <<EOC
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
MaxAuthTries 3
LoginGraceTime 20
X11Forwarding no
AllowUsers $DEPLOY_USER
EOC
sshd -t && systemctl reload ssh

# --- fail2ban: ban IPs that brute-force SSH or the web login forms ---
cat > /etc/fail2ban/jail.d/vero.local <<'EOC'
[DEFAULT]
bantime = 1h
findtime = 10m
maxretry = 5
[sshd]
enabled = true
[nginx-limit-req]
enabled = true
EOC
systemctl enable --now fail2ban && systemctl restart fail2ban

# --- Automatic security updates ---
dpkg-reconfigure -f noninteractive unattended-upgrades

# --- PHP: production-safe settings ---
cat > /etc/php/8.3/fpm/conf.d/99-vero-hardening.ini <<'EOC'
expose_php = Off
display_errors = Off
log_errors = On
allow_url_include = Off
session.cookie_httponly = 1
session.use_strict_mode = 1
cgi.fix_pathinfo = 0
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec
upload_max_filesize = 6M
post_max_size = 8M
EOC
systemctl restart php8.3-fpm

# --- PostgreSQL listens on localhost only ---
grep -qE "^listen_addresses *= *'localhost'" /etc/postgresql/*/main/postgresql.conf || \
  sed -i "s/^#\?listen_addresses.*/listen_addresses = 'localhost'/" /etc/postgresql/*/main/postgresql.conf
systemctl restart postgresql

# --- Redis: localhost only, password required (set the same password as REDIS_PASSWORD in .env) ---
sed -i "s/^#\? *bind .*/bind 127.0.0.1 -::1/" /etc/redis/redis.conf
if ! grep -qE '^requirepass ' /etc/redis/redis.conf; then
  REDIS_PW="$(openssl rand -hex 24)"
  echo "requirepass $REDIS_PW" >> /etc/redis/redis.conf
  echo ">>> Redis password (put it in shared/.env as REDIS_PASSWORD): $REDIS_PW"
fi
systemctl enable --now redis-server && systemctl restart redis-server

# --- Queue worker (sends emails in the background) + scheduler (cleanup jobs) ---
install -m 644 "$(dirname "$0")/vero-queue.service" /etc/systemd/system/vero-queue.service
systemctl daemon-reload && systemctl enable vero-queue
echo "* * * * * www-data cd /var/www/vero-store/current/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/vero-scheduler
chmod 644 /etc/cron.d/vero-scheduler
echo "$DEPLOY_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm, /usr/bin/systemctl restart vero-queue" > /etc/sudoers.d/vero-deploy
chmod 440 /etc/sudoers.d/vero-deploy

# --- App folders ---
install -d -m 750 -o "$DEPLOY_USER" -g www-data /var/www/vero-store /var/www/vero-store/shared
install -d -m 700 -o "$DEPLOY_USER" /var/backups/vero
echo
echo "Done. Next: create the DB user, put shared/.env in place (chmod 600), install nginx config,"
echo "run: certbot --nginx -d your-domain.example, then deploy and set up deploy/backup.sh in cron."
