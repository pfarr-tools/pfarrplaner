#!/bin/sh
set -eu

# Der Node-Build-Target enthält bewusst keinen Browser. Die Suite nutzt den
# Debian-Chromium aus dem App-Image-Pfad; er wird beim ersten Lauf nachinstalliert.
if [ ! -x /usr/bin/chromium ]; then
  apt-get update
  apt-get install -y --no-install-recommends chromium
  rm -rf /var/lib/apt/lists/*
fi

exec "$@"
