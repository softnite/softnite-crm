#!/usr/bin/env bash
# =============================================================================================================
#  Copy the live CRM from the old NTT server to the AWS server (13 Dec 2026). Dost runs it on the laptop through
#  COPY-CRM-AWS.cmd or:  powershell -ExecutionPolicy Bypass -File deploy\server\copy-crm-ntt-to-aws.ps1 probe|final
#
#    probe   names and sizes only — changes nothing anywhere
#    final   the CRM on NTT into maintenance mode (asks YES first), databases + files + .env copied, row counts
#    counts  only the row counts of both sides again
#
#  Data flows NTT → laptop → AWS through two SSH connections and is never saved on the laptop. Passwords and the .env
#  never show; only names, sizes and row counts. Both SSH keys must be in the agent (dost types the passphrases).
#  The same as the ERP's copy-ntt-to-aws.sh (softnite-erp repo), for the CRM's NTT user and AWS folder.
# =============================================================================================================
set -euo pipefail

MODE="${1:-}"
[[ "$MODE" =~ ^(probe|final|counts)$ ]] || { echo "Usage: bash copy-crm-ntt-to-aws.sh probe|final|counts"; exit 1; }
HERE="$(cd "$(dirname "$0")" && pwd)"

export SSH_AUTH_SOCK="${SOFTNITE_AGENT:-/tmp/softnite-aws.sock}"
OPTS=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=\"$HOME/.ssh/known_hosts\"" -o ServerAliveInterval=30)
on_ntt() { ssh "${OPTS[@]}" -p 2283 crm-softnite@103.139.75.99 "bash -s -- $*" < "$HERE/copy-crm-ntt-side.sh"; }
on_aws() { ssh "${OPTS[@]}" ubuntu@13.232.13.196 "bash /tmp/softnite-crm-aws-side.sh $*"; }

AGENT=0
ssh-add -l >/dev/null 2>&1 || AGENT=$?
if [[ $AGENT == 2 ]]; then
  rm -f "$SSH_AUTH_SOCK"
  eval "$(ssh-agent -a "$SSH_AUTH_SOCK" -t 50400)" >/dev/null
fi
for key in softnite_aws softnite_key; do
  print=$(ssh-keygen -lf "$HOME/.ssh/$key.pub" | awk '{print $2}')
  ssh-add -l 2>/dev/null | grep -qF "$print" || { echo "Passphrase for the key $key:"; ssh-add -t 50400 "$HOME/.ssh/$key"; }
done
echo "==> Keys in the agent:"
ssh-add -l | awk '{print "    " $3}'

echo "==> NTT (CRM): names and sizes"
PROBE=$(on_ntt probe)
grep -v '^NAMES ' <<<"$PROBE" | sed 's/^/    /'
read -r _ CENTRAL PREFIX < <(grep '^NAMES ' <<<"$PROBE")
[[ -n "${CENTRAL:-}" && -n "${PREFIX:-}" ]] || { echo "Could not read the database names on NTT."; exit 1; }
[[ "$MODE" == probe ]] && exit 0

if [[ "$MODE" == final ]]; then
  read -r -p "Put the LIVE CRM on NTT into maintenance mode and copy it to AWS now? Type YES: " ok
  [[ "$ok" == YES ]] || { echo "Stopped. Nothing changed."; exit 1; }
  on_ntt down
fi

scp -q "${OPTS[@]}" "$HERE/copy-crm-aws-side.sh" ubuntu@13.232.13.196:/tmp/softnite-crm-aws-side.sh

if [[ "$MODE" == final ]]; then
  echo "==> Databases: NTT → AWS ($(date '+%H:%M'))"
  on_ntt dump | on_aws import "$CENTRAL" "$PREFIX"
  echo "==> Files (storage/app): NTT → AWS ($(date '+%H:%M'))"
  on_ntt files | on_aws files
  echo "==> .env: NTT → AWS (not shown)"
  on_ntt env | on_aws env
fi

echo "==> Row counts per table (sessions, cache and queue tables left out)"
DIFF=$(diff <(on_ntt counts) <(on_aws counts "$CENTRAL" "$PREFIX") || true)
ssh "${OPTS[@]}" ubuntu@13.232.13.196 "rm -f /tmp/softnite-crm-aws-side.sh"
if [[ -z "$DIFF" ]]; then
  echo "    ALL COUNTS MATCH."
else
  echo "    Differences (< NTT, > AWS):"
  sed 's/^/    /' <<<"$DIFF" | head -40
fi
echo "Done $(date '+%H:%M'). Tell Claude: the CRM copy is done."
