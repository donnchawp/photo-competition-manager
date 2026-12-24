#!/bin/bash
#
# Succeeds when the wp-env tests container can run this checkout's tests as it is,
# so `make test` can skip `wp-env start`, which takes seconds even when nothing changed.
#
# Usage: tests-container-ready.sh <container>
#        tests-container-ready.sh --started   Record the config wp-env has just started with.

config=$(cat .wp-env.json .wp-env.override.json 2>/dev/null | cksum)

if [ "$1" = --started ]; then
	echo "$config" > .wp-env-started
	exit
fi

container=$1

# Never started from here, or with other settings.
[ "$(cat .wp-env-started 2>/dev/null)" = "$config" ] || exit 1

# Stopped or removed.
[ "$(docker inspect -f '{{.State.Running}}' "$container" 2>/dev/null)" = true ] || exit 1

# Started from another checkout, whose code it would test instead of this one's.
# Docker Desktop puts /host_mnt in front of the path.
mount=$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html/wp-content/pcm"}}{{.Source}}{{end}}{{end}}' "$container")
[ "${mount#/host_mnt}" = "$(pwd -P)" ]
