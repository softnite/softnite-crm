#!/usr/bin/env bash
# =============================================================================================================
#  Copy the live CRM from the AWS server to the new DigitalOcean server (18-19 Dec 2026), next to the ERP there.
#  Run on the laptop in Laragon's bash, with the softnite_aws key in the ssh-agent; both servers are reached through
#  the WireGuard VPN. First on DO: sudo bash aws-crm-setup.sh base (user, database login, PHP pool, Nginx).
#
#    bash copy-crm-aws-to-do.sh probe    # names and sizes only — changes nothing anywhere
#    bash copy-crm-aws-to-do.sh test     # day test: code + databases + files + .env; AWS keeps running as it is
#    bash copy-crm-aws-to-do.sh final    # move night: the CRM on AWS into maintenance mode and its cron off (asks
#                                        # first), then code + databases + files + .env
#    bash copy-crm-aws-to-do.sh counts   # only the row counts of both sides again
#
#  SINCE=@<epoch> before final sends only the files changed since then. The data flows AWS → laptop → DO through two
#  SSH connections and is never saved on the laptop; passwords and the .env never show. The same as the ERP's
#  copy-aws-to-do.sh (softnite-erp repo, docs/DO-MOVE-PLAN.md), for the CRM's folder and database user.
# =============================================================================================================
set -euo pipefail

MODE="${1:-}"
[[ "$MODE" =~ ^(probe|test|final|counts)$ ]] || { echo "Usage: bash copy-crm-aws-to-do.sh probe|test|final|counts"; exit 1; }
HERE="$(cd "$(dirname "$0")" && pwd)"

OLD="10.77.0.1"   OLD_KEY_NAME="13.232.13.196"   # AWS, through the VPN (known_hosts has it under its public IP)
NEW="10.77.0.11"  NEW_KEY_NAME="do-erp"          # DigitalOcean, through the VPN

export SSH_AUTH_SOCK="${SOFTNITE_AGENT:-/tmp/softnite-aws.sock}"
# the inner quotes matter: ssh splits this setting at spaces, and the laptop's folder is "MY PC"
OPTS=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=\"$HOME/.ssh/known_hosts\"" -o ServerAliveInterval=30)
# Reading on AWS runs as root (like the ERP's copy); only "down" changes anything, and it runs as crm, so the app can
# lift it again.
on_old() { ssh "${OPTS[@]}" -o HostKeyAlias=$OLD_KEY_NAME ubuntu@$OLD "sudo env CRM_DIR=/home/crm/public_html bash -s -- $*" < "$HERE/copy-crm-ntt-side.sh"; }
on_old_crm() { ssh "${OPTS[@]}" -o HostKeyAlias=$OLD_KEY_NAME crm@$OLD "bash -s -- $*" < "$HERE/copy-crm-ntt-side.sh"; }
old_admin() { ssh "${OPTS[@]}" -o HostKeyAlias=$OLD_KEY_NAME ubuntu@$OLD "$*"; }
new_admin() { ssh "${OPTS[@]}" -o HostKeyAlias=$NEW_KEY_NAME ubuntu@$NEW "$*"; }
on_new() { new_admin "bash /tmp/softnite-crm-aws-side.sh $*"; }

ssh-add -l >/dev/null 2>&1 || { echo "The server key is not in the agent: unlock it first (dost types the passphrase)."; exit 1; }

echo "==> AWS (CRM): names and sizes"
PROBE=$(on_old probe)
grep -v '^NAMES ' <<<"$PROBE" | sed 's/^/    /'
read -r _ CENTRAL PREFIX < <(grep '^NAMES ' <<<"$PROBE")
[[ -n "${CENTRAL:-}" && -n "${PREFIX:-}" ]] || { echo "Could not read the database names on AWS."; exit 1; }
echo "    DO free disk: $(new_admin "df -h / | awk 'NR==2 {print \$4}'")"
[[ "$MODE" == probe ]] && exit 0
new_admin "sudo test -s /root/crm-db.txt" || { echo "First on DO: sudo bash aws-crm-setup.sh base"; exit 1; }

if [[ "$MODE" == final ]]; then
  read -r -p "Put the LIVE CRM on AWS into maintenance mode and switch its cron off now? Type YES: " ok
  [[ "$ok" == YES ]] || { echo "Stopped. Nothing changed."; exit 1; }
  on_old_crm down
  old_admin "sudo rm -f /etc/cron.d/softnite-crm && echo '    AWS CRM cron is OFF'"
fi

scp -q "${OPTS[@]}" -o HostKeyAlias=$NEW_KEY_NAME "$HERE/copy-crm-aws-side.sh" ubuntu@$NEW:/tmp/softnite-crm-aws-side.sh
STARTED=$(date +%s)

if [[ "$MODE" != counts ]]; then
  echo "==> Code: AWS → DO ($(date '+%H:%M'))"
  on_old code | on_new code
  echo "==> Databases: AWS → DO ($(date '+%H:%M'))"
  on_old dump | on_new import "$CENTRAL" "$PREFIX"
  echo "==> Files (storage/app): AWS → DO ($(date '+%H:%M'))"
  on_old files ${SINCE:+"$SINCE"} | on_new files
  echo "==> .env: AWS → DO (not shown)"
  on_old env | on_new env "$MODE"
fi

echo "==> Row counts per table (sessions, cache and queue tables left out)"
DIFF=$(diff <(on_old counts) <(on_new counts "$CENTRAL" "$PREFIX") || true)
new_admin "rm -f /tmp/softnite-crm-aws-side.sh"
if [[ -z "$DIFF" ]]; then
  echo "    ALL COUNTS MATCH."
else
  echo "    Differences (< AWS, > DO):"
  sed 's/^/    /' <<<"$DIFF" | head -40
  [[ "$MODE" != final ]] && echo "    (On the day test AWS keeps working, so a few new rows on AWS are normal.)"
fi
echo "Done $(date '+%H:%M'). Files changed after this copy only: SINCE=@$STARTED bash copy-crm-aws-to-do.sh final"
