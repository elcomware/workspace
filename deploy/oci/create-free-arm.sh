#!/usr/bin/env bash
# Keep asking Oracle for free Arm servers until they exist. Run in OCI Cloud Shell; safe to run again.
#   create-free-arm.sh       clients-01 and workspace-01, 1 CPU / 6 GB / 50 GB each
#   create-free-arm.sh one   elcomware-01, a single server of 2 CPU / 12 GB / 100 GB
# It only ever creates. Existing servers and the wpmdsvcn network are never touched.
set -uo pipefail
umask 077
case "${1:-two}" in
  two) servers=("clients-01 1 6 50 10.20.2.0/24" "workspace-01 1 6 50 10.20.1.0/24") ;;
  one) servers=("elcomware-01 2 12 100 10.20.3.0/24") ;;
  *) echo "Usage: $0 [one]" >&2; exit 2 ;;
esac
T=${OCI_TENANCY:?Run this in Oracle Cloud Shell}
FREE_CPU=2 FREE_MEMORY=12 FREE_DISK=200 SHAPE=VM.Standard.A1.Flex VCN=elcomware-apps
PAUSE=${PAUSE:-60} GAP=${GAP:-15}
key=$HOME/.ssh/elcomware-servers log=$HOME/free-arm.log
tags='{"managed-by":"elcomware-free-arm"}'
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
trap 'echo; echo "Stopped. Run the same command to carry on."; exit 130' INT TERM

say() { echo "$(date '+%d %b %H:%M:%S')  $*" | tee -a "$log"; }
stop() { say "STOPPED: $*"; exit 1; }
# Reads must succeed: an unread answer must never look like "nothing exists".
get() {
  local out try
  for try in 1 2 3 4; do
    if out=$(oci "$@" 2>"$work/read-error"); then echo "${out:-{\"data\":[]\}}"; return; fi
    sleep $((try * GAP))
  done
  return 1
}
make() { oci "$@" --freeform-tags "$tags" --query data.id --raw-output 2>"$work/make-error"; }

for tool in oci jq flock ssh-keygen; do command -v $tool >/dev/null || stop "$tool is missing. Run this in Oracle Cloud Shell."; done
mkdir -p "$HOME/.ssh"
exec 9>"$HOME/.free-arm.lock"; flock -n 9 || stop "this script is already running in another Cloud Shell tab."

compartments=$(get iam compartment list --compartment-id "$T" --compartment-id-in-subtree true --all) || stop "could not read the account: $(tail -c 300 "$work/read-error")"
mapfile -t compartments < <(echo "$T"; jq -r '.data[] | select(."lifecycle-state"=="ACTIVE") | .id' <<<"$compartments")

all() { # every item of one kind, across the whole account
  local c out
  for c in "${compartments[@]}"; do out=$(get "$@" --compartment-id "$c" --all) || return 1; jq -c '.data[]' <<<"$out"; done
}
instances() { all compute instance list >"$work/instances"; }
named() { jq -rs --arg n "$1" 'map(select(."display-name"==$n and (."lifecycle-state"|test("TERMINAT")|not)))[0] // empty | "\(.id) \(."lifecycle-state")"' "$work/instances"; }

# Refuse anything that would go over the Always Free allowance.
fits() { # cpu memory disk
  local used disk
  used=$(jq -rs --arg s "$SHAPE" 'map(select(.shape==$s and ."lifecycle-state"!="TERMINATED")."shape-config") | "\(map(.ocpus)|add // 0) \(map(."memory-in-gbs")|add // 0)"' "$work/instances")
  { all bv boot-volume list && all bv volume list; } >"$work/disks" || return 2
  disk=$(jq -s 'map(select(."lifecycle-state"!="TERMINATED")."size-in-gbs") | add // 0' "$work/disks")
  jq -en --argjson c "${used% *}" --argjson m "${used#* }" --argjson d "$disk" --argjson nc "$1" --argjson nm "$2" --argjson nd "$3" \
    "\$c+\$nc<=$FREE_CPU and \$m+\$nm<=$FREE_MEMORY and \$d+\$nd<=$FREE_DISK" >/dev/null && return 0
  say "In use: Arm ${used% *} of $FREE_CPU CPU and ${used#* } of $FREE_MEMORY GB, disk $disk of $FREE_DISK GB."; return 1
}

say "Checking what exists"
instances || stop "could not list your servers: $(tail -c 300 "$work/read-error")"
todo=()
for s in "${servers[@]}"; do
  read -r name _ <<<"$s"; found=$(named "$name")
  if [ -n "$found" ]; then say "$name already exists (${found#* }), so it is left alone."; else todo+=("$s"); fi
done
[ ${#todo[@]} -gt 0 ] || { say "Nothing to create."; exit 0; }
cpu=0 memory=0 disk=0
for s in "${todo[@]}"; do read -r _ c m d _ <<<"$s"; cpu=$((cpu + c)) memory=$((memory + m)) disk=$((disk + d)); done
fits $cpu $memory $disk; case $? in 1) stop "this would go over the Always Free allowance, so nothing was created." ;; 2) stop "could not read your disks, so nothing was created." ;; esac

limits=$(get limits value list --compartment-id "$T" --service-name compute --name standard-a1-core-count --all) || stop "could not read your Arm limits."
mapfile -t zones < <(jq -r '.data[] | select(.value>0 and ."availability-domain"!=null) | ."availability-domain"' <<<"$limits" | sort -u)
[ ${#zones[@]} -gt 0 ] || stop "your account has no Arm limit in any availability domain."
image=$(get compute image list --compartment-id "$T" --operating-system 'Canonical Ubuntu' --operating-system-version 24.04 --shape $SHAPE --sort-by TIMECREATED --sort-order DESC --all) || stop "could not read the Ubuntu images."
read -r image image_name < <(jq -r '.data[0] // empty | "\(.id) \(."display-name")"' <<<"$image")
[ -n "${image:-}" ] || stop "no Ubuntu 24.04 image for Arm was found."

vcns=$(get network vcn list --compartment-id "$T" --all) || stop "could not read your networks."
vcn=$(jq -r --arg n $VCN 'map(select(."display-name"==$n and ."lifecycle-state"=="AVAILABLE"))[0].id // empty' <<<"$(jq .data <<<"$vcns")")
echo
echo "This will create, all within Always Free:"
for s in "${todo[@]}"; do read -r name c m d _ <<<"$s"; echo "  server  $name: Arm, $c CPU, $m GB memory, $d GB disk, Ubuntu 24.04"; done
[ -n "$vcn" ] || echo "  network $VCN, separate from the demos, with nothing open to the internet"
echo "It will try: ${zones[*]}"
echo
if [ -z "$vcn" ]; then read -rp "Type yes to start: " answer </dev/stdin; [ "$answer" = yes ] || stop "nothing was created."; fi

# RSA, because Cloud Shell runs in FIPS mode and refuses ed25519 keys.
[ -f "$key" ] || ssh-keygen -q -t rsa -b 3072 -N '' -C elcomware-servers -f "$key" || stop "could not make the login key, so nothing was created."
if [ -z "$vcn" ]; then
  vcn=$(make network vcn create --compartment-id "$T" --display-name $VCN --cidr-blocks '["10.20.0.0/16"]' --dns-label elcomwareapps --wait-for-state AVAILABLE) || stop "could not create the network: $(tail -c 400 "$work/make-error")"
fi
part() { # kind, name, extra create options: reuse it when an earlier run made it
  local kind=$1 name=$2 list id; shift 2
  list=$(get network "$kind" list --compartment-id "$T" --vcn-id "$vcn" --all) || return 1
  id=$(jq -r --arg n "$name" '.data | map(select(."display-name"==$n and ."lifecycle-state"=="AVAILABLE"))[0].id // empty' <<<"$list")
  [ -n "$id" ] || id=$(make network "$kind" create --compartment-id "$T" --vcn-id "$vcn" --display-name "$name" --wait-for-state AVAILABLE "$@") || return 1
  echo "$id"
}
network_failed() { stop "could not prepare the network. Run the same command again. $(tail -c 400 "$work/make-error" 2>/dev/null)"; }
gateway=$(part internet-gateway "$VCN-out" --is-enabled true) || network_failed
routes=$(part route-table "$VCN-routes" --route-rules "[{\"destination\":\"0.0.0.0/0\",\"destinationType\":\"CIDR_BLOCK\",\"networkEntityId\":\"$gateway\"}]") || network_failed

why() { grep -E '^Error: |"(code|message|status)":' "$work/launch-error" | tr -s ' \n' ' ' | cut -c1-400; }
launch() { # name cpu memory disk subnet zone -> 0 accepted, 1 full, 2 slow down, 3 no limit here, 4 unclear, 5 give up
  local e=$work/launch-error
  timeout 180 oci --no-retry compute instance launch --compartment-id "$T" --availability-domain "$6" --display-name "$1" \
    --shape $SHAPE --shape-config "{\"ocpus\":$2,\"memoryInGBs\":$3}" --image-id "$image" --boot-volume-size-in-gbs "$4" \
    --subnet-id "$5" --assign-public-ip true --ssh-authorized-keys-file "$key.pub" --freeform-tags "$tags" >"$e" 2>&1
  # 2 means the command itself was wrong. That message is on normal output, and trying again cannot help.
  case $? in 0) return 0 ;; 2) return 5 ;; esac
  grep -qi 'out of host capacity\|OutOfHostCapacity\|OutOfCapacity' "$e" && return 1
  grep -qE 'TooManyRequests|"status": 429' "$e" && return 2
  grep -qE 'LimitExceeded|QuotaExceeded' "$e" && return 3
  grep -qE '"status": 4[0-9][0-9]' "$e" && return 5
  return 4
}

wait_running() { # id name
  local i state
  for i in $(seq 40); do
    state=$(get compute instance get --instance-id "$1" | jq -r '.data."lifecycle-state"')
    case $state in RUNNING) return 0 ;; TERMINATING | TERMINATED) return 1 ;; esac
    sleep "$GAP"
  done
  say "$2 is still starting. Check it in the Oracle console."; return 0
}

say "Using image $image_name"
say "Leave this tab open. Press Ctrl+C to stop; the same command carries on later."
for s in "${todo[@]}"; do
  read -r name c m d range <<<"$s"
  security=$(part security-list "$name-security" \
    --ingress-security-rules "[{\"source\":\"$range\",\"protocol\":\"6\",\"tcpOptions\":{\"destinationPortRange\":{\"min\":22,\"max\":22}}},{\"source\":\"0.0.0.0/0\",\"protocol\":\"1\",\"icmpOptions\":{\"type\":3,\"code\":4}}]" \
    --egress-security-rules '[{"destination":"0.0.0.0/0","protocol":"all"}]') || network_failed
  subnet=$(part subnet "$name-subnet" --cidr-block "$range" --route-table-id "$routes" --security-list-ids "[\"$security\"]") || network_failed

  round=0 slow=$PAUSE zones_left=("${zones[@]}")
  while :; do
    round=$((round + 1)) result="" limited=""
    for zone in "${zones_left[@]}"; do
      # Look first, every time: an earlier request may have worked although its answer was lost.
      if ! instances; then result+=" could not check your servers;"; break; fi
      found=$(named "$name")
      if [ -z "$found" ]; then
        fits "$c" "$m" "$d"; case $? in 1) stop "the free allowance is now used by something else." ;; 2) result+=" could not check your disks;"; break ;; esac
        launch "$name" "$c" "$m" "$d" "$subnet" "$zone"
        case $? in
          0) sleep "$GAP"; instances && found=$(named "$name"); [ -n "$found" ] || { result+=" $zone accepted, waiting to see it;"; break; } ;;
          1) result+=" ${zone##*:} full;" ;;
          2) result+=" Oracle asked us to slow down;"; limited=1; break ;;
          3) result+=" ${zone##*:} not allowed on this account;"; keep=(); for z in "${zones_left[@]}"; do [ "$z" = "$zone" ] || keep+=("$z"); done; zones_left=("${keep[@]}")
             [ ${#zones_left[@]} -gt 0 ] || stop "Oracle allows no Arm server in any domain. $(tail -c 400 "$work/launch-error")" ;;
          4) result+=" ${zone##*:} gave no clear answer: $(why)"; break ;;
          5) stop "the request was refused, and trying again will not help. $(why)" ;;
        esac
      fi
      if [ -n "$found" ]; then
        say "$name accepted by Oracle, starting up"
        wait_running "${found% *}" "$name" && break 2
        result+=" $name did not start;"
      fi
      sleep "$GAP"
    done
    if [ -n "$limited" ]; then slow=$((slow * 2 > 900 ? 900 : slow * 2)); else slow=$PAUSE; fi
    say "$name try $round:$result next try in ${slow}s"
    sleep "$slow"
  done
  say "CREATED: $name is running"
done
echo
say "FINISHED. The servers are ready for setup. Keep $key private; it is their login key."
