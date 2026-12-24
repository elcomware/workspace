#!/usr/bin/env bash
# Prepare a new Ubuntu server for several websites. Run once, on the server itself:
#   bash setup-server.sh          when signed in as root (this creates a normal user, "deploy")
#   sudo bash setup-server.sh     when signed in as a normal user
# Updates the system, adds Docker, swap, a firewall and SSH protection. It installs no website,
# contains no passwords, and can be run again safely.
# After setup, only SSH is reachable from the internet. Websites come in through Cloudflare Tunnel.
set -Eeuo pipefail
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a LC_ALL=C.UTF-8
log=/var/log/setup-server.log
step() { echo; echo "$*"; }
stop() { echo >&2; echo "SETUP NOT COMPLETE: $1" >&2; echo "It is safe to run the same command again." >&2; exit 1; }
trap 'stop "a step failed. The last lines of $log say why."' ERR

[ "$(id -u)" = 0 ] || stop "start it as root, or with sudo."
. /etc/os-release
[ "$ID" = ubuntu ] && [[ $VERSION_ID = 24.04 || $VERSION_ID = 26.04 ]] || stop "this server runs $PRETTY_NAME, and the setup is for Ubuntu 24.04 or 26.04."
user=${SUDO_USER:-root}
[ "$user" != root ] || user=deploy
if ! id "$user" >/dev/null 2>&1; then
    # Signs in by key only: it has no password, so the key is what allows sudo.
    useradd --create-home --shell /bin/bash "$user"
fi
if [ "$user" = deploy ]; then
    echo 'deploy ALL=(ALL) NOPASSWD:ALL' >/etc/sudoers.d/90-deploy
    chmod 440 /etc/sudoers.d/90-deploy
fi
home=$(getent passwd "$user" | cut -d: -f6)
install -m 600 /dev/null "$log"

has_key() { [ -s "$home/.ssh/authorized_keys" ] && ssh-keygen -l -f "$home/.ssh/authorized_keys" >/dev/null 2>&1; }
if ! has_key && { : </dev/tty; } 2>/dev/null; then
    echo "Paste your PUBLIC key: one line that starts with ssh-ed25519, from the file ending in .pub."
    echo "To add it later, just press Enter."
    IFS= read -r key </dev/tty || key=
    key=${key%$'\r'}
    if [ -n "$key" ]; then
        [[ $key =~ ^(ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp[0-9]+)\ [A-Za-z0-9+/=]+(\ .*)?$ ]] && ssh-keygen -l -f - <<<"$key" >/dev/null 2>&1 ||
            stop "that is not a public key, so it was not added. Never paste a private key."
        install -d -m 700 -o "$user" -g "$user" "$home/.ssh"
        printf '%s\n' "$key" >>"$home/.ssh/authorized_keys"
        chown "$user:$user" "$home/.ssh/authorized_keys"
        chmod 600 "$home/.ssh/authorized_keys"
    fi
fi

step "1/5 Installing updates (this can take several minutes)"
apt_run() { apt-get -y -o DPkg::Lock::Timeout=600 -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold "$@" >>"$log" 2>&1; }
apt_run update
apt_run upgrade

step "2/5 Installing Docker and protection tools"
# Set before Docker first starts: small logs, and published ports that stay on this server.
if [ ! -e /etc/docker/daemon.json ]; then
    install -d -m 755 /etc/docker
    cat >/etc/docker/daemon.json <<'JSON'
{
    "ip": "127.0.0.1",
    "default-network-opts": { "bridge": { "com.docker.network.bridge.host_binding_ipv4": "127.0.0.1" } },
    "live-restore": true,
    "log-driver": "json-file",
    "log-opts": { "max-size": "10m", "max-file": "3" }
}
JSON
fi
apt_run install docker.io docker-compose-v2 docker-buildx ufw fail2ban unattended-upgrades qemu-guest-agent curl gnupg jq
systemctl enable --now docker >>"$log" 2>&1
docker info >>"$log" 2>&1
printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' >/etc/apt/apt.conf.d/20auto-upgrades

step "3/5 Adding spare memory on disk"
if [ -z "$(swapon --show --noheadings)" ] && [ ! -e /swapfile ]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile >>"$log"
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
    echo 'vm.swappiness=10' >/etc/sysctl.d/90-websites.conf
    sysctl -q -p /etc/sysctl.d/90-websites.conf
fi

step "4/5 Closing everything except sign-in"
ufw default deny incoming >>"$log"
ufw default allow outgoing >>"$log"
ufw allow OpenSSH >>"$log"
ufw --force enable >>"$log"
printf '[sshd]\nenabled = true\nbackend = systemd\nmaxretry = 5\nbantime = 1h\n' >/etc/fail2ban/jail.d/sshd.local
systemctl enable fail2ban >>"$log" 2>&1
systemctl restart fail2ban
conf=/etc/ssh/sshd_config.d/00-websites.conf
{
    # Root and passwords are switched off only when a key is in place, so nobody is locked out.
    if has_key; then printf 'PermitRootLogin no\nPasswordAuthentication no\nKbdInteractiveAuthentication no\n'; fi
} >"$conf"
install -d -m 755 /run/sshd
if ! sshd -t >>"$log" 2>&1; then rm -f "$conf"; stop "the SSH settings were refused, so they were removed again."; fi
systemctl try-reload-or-restart ssh
if has_key && [ "$(sshd -T | grep -cxE '(permitrootlogin|passwordauthentication) no')" != 2 ]; then
    stop "another SSH setting still allows passwords or root sign-in."
fi

step "5/5 Creating the folders for websites"
install -d -m 755 /srv/sites
install -d -m 700 /srv/backups

echo
echo "SERVER READY"
echo "System:   $PRETTY_NAME, $(uname -m), $(nproc) CPUs, $(free -m | awk '/^Mem/{print $2}') MB memory"
echo "Disk:     $(df -h / | awk 'NR==2{print $4 " free of " $2}')"
echo "Docker:   $(docker version -f '{{.Server.Version}}'), Compose $(docker compose version --short)"
echo "Firewall: $(ufw status | head -1 | cut -d' ' -f2), only sign-in (SSH) is open"
if has_key; then
    echo "Sign-in:  key only, as the user $user. Root and password sign-in are off."
    echo "          Keep this window open and test in a second window: ssh $user@SERVER-IP"
    echo "          If it fails, run here: sudo rm $conf && sudo systemctl restart ssh"
else
    echo "Sign-in:  still by password. Run the same command again to add your key."
fi
[ ! -e /run/reboot-required ] || echo "Restart:  needed to finish updates. After testing your sign-in, run: sudo reboot"
echo "This summary shows no passwords or keys, so it is safe to paste in the chat."
