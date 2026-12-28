#!/usr/bin/env bash
# Nahraje složku na hosting přes SFTP. Použití: deploy-sftp.sh <místní složka> [--dry-run]
# Proměnné: SFTP_HOST, SFTP_PORT, SFTP_USER, SFTP_DIR, volitelně SFTP_KEY a SFTP_KNOWN_HOSTS
set -euo pipefail

LOCAL_DIR="$1"
DRY_RUN="${2:-}"
KEY="${SFTP_KEY:-$HOME/.ssh/deploy_key}"
KNOWN="${SFTP_KNOWN_HOSTS:-$HOME/.ssh/known_hosts}"

lftp -f /dev/stdin <<LFTP
set cmd:fail-exit yes
set net:max-retries 3
set net:timeout 30
set sftp:auto-confirm no
set sftp:connect-program "ssh -a -x -i $KEY -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile=$KNOWN"
open -u $SFTP_USER, -p $SFTP_PORT sftp://$SFTP_HOST
cd $SFTP_DIR
cls -1 index.html ecomail-config.php
mirror --reverse --overwrite --no-perms --verbose $DRY_RUN --exclude-glob README.md --exclude-glob ecomail-config.php --exclude-glob .git* --exclude-glob .DS_Store $LOCAL_DIR .
bye
LFTP
