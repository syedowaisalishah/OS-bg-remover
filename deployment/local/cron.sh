#!/bin/sh
set -eu

until wp core is-installed --quiet >/dev/null 2>&1; do
	sleep 5
done

while :; do
	wp cron event run --due-now --quiet || true
	if wp plugin is-active woocommerce --quiet; then
		sh /opt/osbg/action-scheduler-runner.sh || true
	fi
	sleep 10
done
