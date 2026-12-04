#!/bin/sh
set -e

chown -R www-data:www-data /var/www/html/data /var/www/html/logs

# Apache's default logs go to stdout/stderr, which is lost whenever the
# container is recreated. Point them at the persisted logs volume instead;
# APACHE_LOG_DIR is read by apache2-foreground via /etc/apache2/envvars.
export APACHE_LOG_DIR=/var/www/html/logs

# Hourly sheet sync, backgrounded; runs once immediately then every hour.
(
  while true; do
    su -s /bin/sh www-data -c "php /var/www/html/scripts/sync_sheet.php" >> /var/www/html/logs/sync.log 2>&1 || true
    sleep 3600
  done
) &

# Drains webhook_queue every 15s; one process at a time naturally serializes
# against Apps Script's own LockService.
(
  while true; do
    su -s /bin/sh www-data -c "php /var/www/html/scripts/process_webhook_queue.php" >> /var/www/html/logs/webhook_worker.log 2>&1 || true
    sleep 15
  done
) &

exec "$@"
