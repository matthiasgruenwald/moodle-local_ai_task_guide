#!/usr/bin/env bash
# Deploy-Script für local_ai_task_guide in der moodle-dev-Testumgebung (LXC 127).
# Holt den aktuellen dev-Stand und stößt das Moodle-Upgrade im laufenden Container an.
set -euo pipefail

PLUGIN_DIR="/opt/local_ai_task_guide"
DOCKER_DIR="/opt/moodle-docker"

export MOODLE_DOCKER_WWWROOT=/opt/moodle
export MOODLE_DOCKER_DB=mariadb
export MOODLE_DOCKER_WEB_PORT=0.0.0.0:8080
export MOODLE_DOCKER_WEB_HOST="$(ip -4 -o addr show eth0 | awk '{print $4}' | cut -d/ -f1)"

cd "$PLUGIN_DIR"
git pull

cd "$DOCKER_DIR"
bin/moodle-docker-compose exec -T webserver php admin/cli/upgrade.php --non-interactive
# upgrade.php ist ein No-op ohne Version-Bump und laesst dann die Caches stehen.
# Der Purge danach sorgt dafuer, dass db/hooks.php und db/services.php auch bei
# einem vergessenen Bump greifen (Issue #209).
bin/moodle-docker-compose exec -T webserver php admin/cli/purge_caches.php
