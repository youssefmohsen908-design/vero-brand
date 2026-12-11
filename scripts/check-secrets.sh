#!/usr/bin/env bash
# Fails if something that must never be on GitHub is tracked (or about to be committed): .env files, private keys,
# database dumps, backups, uploaded receipts, or text that looks like a live secret. Deletes nothing.
#   bash scripts/check-secrets.sh                       # check the files git tracks (or all files outside a git repo)
# Install as a pre-commit hook (optional):   cp scripts/check-secrets.sh .git/hooks/pre-commit
set -uo pipefail
cd "$(dirname "$0")/.."

if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  files() { git ls-files -z --cached --others --exclude-standard; }
else
  files() { find . -type f -not -path './.git/*' -not -path '*/node_modules/*' -not -path '*/vendor/*' -print0 | sed -z 's|^\./||'; }
fi

bad=0
flag() { printf 'BLOCKED: %s\n' "$1" >&2; bad=1; }

while IFS= read -r -d '' f; do
  case "$f" in
    .env.example|.env.local.example|backend/.env.example) ;;
    .env|.env.*|*/.env|*/.env.*) flag "$f  (environment file with real secrets)";;
    *.pem|*.key|*.p12|*.pfx|*.jks|*.keystore|*.ppk|id_rsa*|id_ed25519*|id_ecdsa*) flag "$f  (private key / certificate)";;
    *.sql|*.dump|*.sql.gz|*.gpg|*.pass|*.bak|*.backup|backups/*|backup/*|dumps/*) flag "$f  (database dump or backup)";;
    backend/storage/app/private/*|backend/storage/app/public/*|backend/storage/logs/*) [ "$(basename "$f")" = ".gitkeep" ] || flag "$f  (uploaded files / logs)";;
    *credentials*.json|service-account*.json) flag "$f  (cloud credentials)";;
  esac
  case "$f" in *.png|*.jpg|*.jpeg|*.webp|*.gif|*.ico|*.woff|*.woff2|*.pdf|*.zip) continue;; esac
  if [ -f "$f" ] && grep -IEq -- '-----BEGIN ((RSA|EC|OPENSSH|DSA|ENCRYPTED) )?PRIVATE KEY-----|sk_live_[0-9A-Za-z]{16,}|AKIA[0-9A-Z]{16}|whsec_[0-9A-Za-z]{20,}' "$f"; then
    flag "$f  (contains what looks like a live secret)"
  fi
done < <(files)

if [ "$bad" -ne 0 ]; then
  echo "Fix: add the file to .gitignore, run 'git rm --cached <file>' (keeps it on disk) and rotate any secret that was exposed." >&2
  exit 1
fi
echo "OK: no secrets, keys, dumps, backups or uploads would be committed."
