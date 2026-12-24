#!/usr/bin/env bash
# Add Coolify and a Cloudflare Tunnel to a server prepared by setup-server.sh. Run on the server:
#   sudo bash setup-apps.sh
# Coolify manages showcase sites and apps. Its dashboard is not put on the internet: it is opened
# through SSH. The tunnel opens no address by itself: each one is added later in Cloudflare.
# It can be run again safely, for example to add the tunnel later or change its token.
set -Eeuo pipefail
umask 022
log=/var/log/setup-apps.log
tunnel=/srv/sites/cloudflare-tunnel
image=cloudflare/cloudflared:2026.12.2
step() { echo; echo "$*"; }
stop() { echo >&2; echo "SETUP NOT COMPLETE: $1" >&2; echo "It is safe to run the same command again." >&2; exit 1; }
trap 'stop "a step failed. The last lines of $log say why."' ERR

[ "$(id -u)" = 0 ] || stop "start it with sudo."
[ -d /srv/sites ] && [ "$(jq -r .ip /etc/docker/daemon.json 2>/dev/null)" = 127.0.0.1 ] || stop "run setup-server.sh first."
install -m 600 /dev/null "$log"

token=
if { : </dev/tty; } 2>/dev/null; then
    echo "Paste the Cloudflare Tunnel token, then press Enter. Nothing shows while you paste."
    echo "To add it later, or keep the one already here, just press Enter."
    IFS= read -rs pasted </dev/tty || pasted=
    echo
    # Cloudflare shows the token inside a full command, so accept that too.
    token=$(grep -oE 'eyJ[A-Za-z0-9_=-]{60,}' <<<"$pasted" | head -1) || token=
    [ -n "$token" ] || [ -z "$pasted" ] || stop "that is not a tunnel token. It starts with eyJ."
fi

step "1/3 Allowing Coolify to manage this server"
# Coolify runs in a container and signs in to its own host as root with its own key.
# Only the private container networks may do that. Root stays closed to the internet.
conf=/etc/ssh/sshd_config.d/01-coolify.conf
printf 'Match Address 10.0.0.0/8,172.16.0.0/12\n    PermitRootLogin prohibit-password\n' >"$conf"
if ! sshd -t >>"$log" 2>&1; then rm -f "$conf"; stop "the SSH settings were refused, so they were removed again."; fi
root_from() { sshd -T -C "user=root,host=x,addr=$1" | awk '$1=="permitrootlogin"{print $2}'; }
if [ "$(root_from 203.0.113.9)" != no ] || [ "$(root_from 10.0.1.5)" = no ]; then
    rm -f "$conf"
    stop "the SSH settings did not work as planned, so they were removed again."
fi
systemctl try-reload-or-restart ssh

step "2/3 Installing Coolify (this can take several minutes)"
if [ "$(docker inspect -f '{{.State.Health.Status}}' coolify 2>/dev/null)" = healthy ]; then
    echo "Already installed."
else
    curl -fsSL -o /root/coolify-install.sh https://cdn.coollabs.io/coolify/install.sh 2>>"$log"
    # The installer gives up after a minute of waiting; the longer wait below decides.
    bash /root/coolify-install.sh >>"$log" 2>&1 </dev/null || echo "Installer ended early." >>"$log"
fi
for _ in $(seq 60); do
    [ "$(docker inspect -f '{{.State.Health.Status}}' coolify 2>/dev/null)" != healthy ] || break
    sleep 5
done
[ "$(docker inspect -f '{{.State.Health.Status}}' coolify 2>/dev/null)" = healthy ] ||
    stop "Coolify did not start. The last lines of $log say why."

step "3/3 Starting the Cloudflare Tunnel"
if [ -n "$token" ]; then
    install -d -m 755 "$tunnel"
    install -m 400 -o 65532 -g 65532 /dev/null "$tunnel/token"
    printf %s "$token" >"$tunnel/token"
    cat >"$tunnel/compose.yaml" <<YAML
name: cloudflare-tunnel
services:
    cloudflared:
        image: $image
        command: tunnel --no-autoupdate run --token-file /run/tunnel-token
        volumes: ['./token:/run/tunnel-token:ro']
        networks: [coolify]
        read_only: true
        cap_drop: [ALL]
        security_opt: ['no-new-privileges:true']
        mem_limit: 256m
        restart: unless-stopped
networks:
    coolify: { external: true }
YAML
    # A site's restore script may have added a network for the tunnel. Keep it.
    extra=(); [ ! -e "$tunnel/compose.override.yaml" ] || extra=(-f "$tunnel/compose.override.yaml")
    docker compose -f "$tunnel/compose.yaml" "${extra[@]}" up -d --force-recreate >>"$log" 2>&1
fi
state="not added yet. Run the same command again when you have the token"
if [ -e "$tunnel/compose.yaml" ]; then
    state="started, but not connected yet. Check the token in Cloudflare"
    for _ in $(seq 12); do
        if docker compose -f "$tunnel/compose.yaml" logs cloudflared 2>/dev/null | grep -q 'Registered tunnel connection'; then
            state=connected
            break
        fi
        sleep 5
    done
fi

# Everything the containers publish must stay on this server.
open=$(ss -H -ltn | awk '{print $4}' | grep -vE '^(127\.|\[::1\])' | sed 's/.*://' | sort -un | grep -vx 22 | tr '\n' ' ' || true)

echo
echo "APPS PLATFORM READY"
echo "Coolify:  running, version $(docker exec coolify printenv COOLIFY_VERSION 2>/dev/null || docker inspect -f '{{.Config.Image}}' coolify | sed 's/.*://')"
echo "Tunnel:   $state"
echo "Memory:   $(free -m | awk '/^Mem/{print $3 " of " $2}') MB used"
echo "Disk:     $(df -h / | awk 'NR==2{print $4 " free of " $2}')"
echo "Listening beyond this server, besides sign-in: ${open:-nothing}"
echo "This summary shows no passwords or keys, so it is safe to paste in the chat."
