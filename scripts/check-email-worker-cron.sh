#!/usr/bin/env bash
set -euo pipefail
backend_path="${1:?Expected backend checkout path}"

# Accept the documented flock-based workers only: sharing a lock or a consumer
# would make email failures delay PDF processing again.
awk -v backendPath="$backend_path" '
  /^[[:space:]]*#/ { next }
  index($0, "cd " backendPath " && ") == 0 { next }
  !/[[:space:]]bin\/console[[:space:]]+messenger:consume/ { next }
  /messenger:consume/ {
    match($0, /messenger:consume[^\047\042]*/)
    command = substr($0, RSTART, RLENGTH)
    email = command ~ /[[:space:]]emails([[:space:]]|$)/
    pdf = command ~ /[[:space:]]async([[:space:]]|$)/
    failed = command ~ /[[:space:]]failed([[:space:]]|$)/
    if (command ~ /[[:space:]]--all([[:space:]]|$)/ || (email && (pdf || failed))) { shared = 1 }
    lock = ""
    for (i = 1; i < NF - 1; ++i) {
      if ($i == "flock" && $(i + 1) == "-n") { lock = $(i + 2); break }
    }
    if (pdf && !email && !failed && lock != "") { pdfLocks[lock] = 1 }
    if (email && !pdf && !failed && lock != "") { emailLocks[lock] = 1 }
  }
  END {
    if (shared || length(pdfLocks) == 0) { exit 1 }
    for (lock in emailLocks) { if (!(lock in pdfLocks)) { exit 0 } }
    exit 1
  }
'
