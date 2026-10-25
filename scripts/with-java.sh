#!/usr/bin/env bash
# Menjalankan perintah dengan JDK yang valid (Firestore Emulator butuh Java 11+).
# macOS menyediakan /usr/bin/java sebagai stub, jadi pakai OpenJDK Homebrew bila ada.
set -euo pipefail

for candidate in /opt/homebrew/opt/openjdk@21/bin /opt/homebrew/opt/openjdk/bin /usr/local/opt/openjdk@21/bin /usr/local/opt/openjdk/bin; do
  if [ -x "$candidate/java" ]; then
    export PATH="$candidate:$PATH"
    break
  fi
done

exec "$@"
