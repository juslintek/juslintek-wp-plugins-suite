#!/bin/bash
set -e

echo "Juslintek Dev Environment Setup"
echo "==============================="

cd "$(dirname "$0")"

echo "Starting containers..."
docker compose up -d

PORT="${PORT:-8080}"

echo "Waiting for WordPress..."
ready=0
for _ in $(seq 1 30); do
  code=$(docker compose exec -T wordpress curl -sS -o /dev/null -w "%{http_code}" -H "Host: localhost:${PORT}" http://localhost/ 2>/dev/null || echo "000")
  if [ "$code" = "200" ] || [ "$code" = "301" ] || [ "$code" = "302" ]; then
    ready=1
    break
  fi
  sleep 2
done
if [ "$ready" -ne 1 ]; then
  echo "ERROR: WordPress did not become ready within 60s (last HTTP status: ${code})" >&2
  exit 1
fi

wp_exec() {
  docker compose exec -T wordpress wp --allow-root --path=/app/public "$@"
}

if ! wp_exec core is-installed >/dev/null 2>&1; then
  echo "Installing WordPress..."
  wp_exec core install \
    --url="http://localhost:${PORT}" \
    --title="Juslintek Dev" \
    --admin_user=admin \
    --admin_password=admin \
    --admin_email=dev@juslintek.local \
    --skip-email
else
  echo "WordPress already installed — skipping core install."
fi

for theme_cand in juslintek-theme juslintek gratis-theme; do
  if wp_exec theme is-installed "$theme_cand" >/dev/null 2>&1; then
    echo "Activating ${theme_cand}..."
    wp_exec theme activate "$theme_cand"
    break
  fi
done

activate_list=""
for plugin_cand in juslintek-cache gratis-cache juslintek-block-builder gratis-builder; do
  if wp_exec plugin is-installed "$plugin_cand" >/dev/null 2>&1; then
    activate_list="$activate_list $plugin_cand"
  fi
done
if [ -n "$activate_list" ]; then
  echo "Activating plugins:${activate_list}..."
  # shellcheck disable=SC2086
  wp_exec plugin activate $activate_list
fi

echo ""
echo "Juslintek Dev Environment Ready!"
echo "   Site:  http://localhost:${PORT}"
echo "   Admin: http://localhost:${PORT}/wp-admin"
echo "   User:  admin / admin"
echo ""
echo "WP-CLI usage:"
echo "   docker compose exec wordpress wp --allow-root <command>"
echo "   docker compose exec wordpress wp --allow-root juslintek-cache status"
