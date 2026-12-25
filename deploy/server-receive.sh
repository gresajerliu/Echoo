#!/bin/bash
# ECHOO - deploy/server-receive.sh (installed as /usr/local/sbin/echoo-receive)
# The only thing the GitHub Actions key may run: unpack code, then update.
set -euo pipefail
exec 9>/run/echoo-deploy.lock
flock -w 300 9
D=$(mktemp -d)
head -c 50000000 | tar -xzf - --no-same-owner -C "$D"
exec bash /usr/local/sbin/echoo-server-update "$D"
