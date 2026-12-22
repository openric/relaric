#!/bin/bash
# RelaRiC - the one-off operations container (docker-compose.yml, profile operations): the settings the running
# container keeps in the state volume, then the command given, such as bin/restore or bin/demo-reset. This container
# alone is given PostgreSQL's superuser; it starts nothing else and is removed when the command ends.
# Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail
cd /var/www/relaric
[ -f /var/lib/relaric/.env ] || { echo "[operations] FATAL: no settings in the state volume; start relaric once first" >&2; exit 1; }
ln -sf /var/lib/relaric/.env .env
[ $# -gt 0 ] || { echo "[operations] give the command to run, such as bin/restore --from=/backups/<folder>" >&2; exit 2; }
exec "$@"
