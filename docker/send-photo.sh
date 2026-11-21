#!/bin/sh
# Simule un email entrant (comme le redirecteur cPanel « Diriger vers un programme »).
# Usage : docker/send-photo.sh expediteur@exemple.test photo.jpg ["Titre de la photo"]
set -e
FROM=${1:?expéditeur requis}
FILE=${2:?fichier JPEG requis}
TITLE=${3:-Photo envoyée par email}
B="sg-$(date +%s)"
cd "$(dirname "$0")/.."
if docker compose version >/dev/null 2>&1; then DC="docker compose"; else DC="docker-compose"; fi
{
  printf 'From: %s\nTo: photo@singularite.test\nSubject: %s\nMIME-Version: 1.0\n' "$FROM" "$TITLE"
  printf 'Authentication-Results: mx.singularite.test; spf=pass; dkim=pass\n'
  printf 'Content-Type: multipart/mixed; boundary="%s"\n\n' "$B"
  printf -- '--%s\nContent-Type: text/plain; charset=utf-8\n\nBonjour\n' "$B"
  printf -- '--%s\nContent-Type: image/jpeg; name="photo.jpg"\nContent-Transfer-Encoding: base64\nContent-Disposition: attachment; filename="photo.jpg"\n\n' "$B"
  base64 "$FILE"
  printf -- '--%s--\n' "$B"
} | $DC exec -T -u app app php bin/mail-in.php
echo "Email traité. Réponses visibles dans MailHog : http://localhost:${MAILHOG_PORT:-8026}"
