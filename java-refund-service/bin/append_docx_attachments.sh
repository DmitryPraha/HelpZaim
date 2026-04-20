#!/bin/zsh

set -euo pipefail

if [[ "$#" -lt 1 ]]; then
  echo "Usage: append_docx_attachments.sh <docx> [passport-path|-] [contract-path|-]" >&2
  exit 1
fi

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
source "$ROOT_DIR/bin/_runtime_env.sh"
CP_FILE="/tmp/helpzaim_docx_cp.txt"
RUNTIME_TMP_DIR="$(prepare_runtime_tmp_dir "${HELPZAIM_RUNTIME_TMP_DIR:-/tmp/helpzaim_java_runtime}")"
JAVA_OPTS="${JAVA_OPTS:--Djava.awt.headless=true -Djava.io.tmpdir=$RUNTIME_TMP_DIR -Djna.tmpdir=$RUNTIME_TMP_DIR -Xmx1024m}"

if [[ -z "${JAVA_BIN:-}" ]]; then
  JAVA_BIN="$(resolve_java_bin)"
fi

if [[ -z "${JAVA_BIN:-}" || ! -x "$JAVA_BIN" ]]; then
  echo "Java runtime not found for append_docx_attachments.sh" >&2
  exit 1
fi

MAVEN_BIN="${MAVEN_BIN:-$(resolve_maven_bin)}"

if [[ ! -d "$ROOT_DIR/target/classes" ]]; then
  cd "$ROOT_DIR"
  if ! run_maven "$MAVEN_BIN" -q -o -DskipTests compile; then
    run_maven "$MAVEN_BIN" -q -DskipTests compile
  fi
fi

if [[ ! -f "$CP_FILE" ]]; then
  cd "$ROOT_DIR"
  if ! run_maven "$MAVEN_BIN" -q -o -DskipTests dependency:build-classpath -Dmdep.outputFile="$CP_FILE"; then
    run_maven "$MAVEN_BIN" -q -DskipTests dependency:build-classpath -Dmdep.outputFile="$CP_FILE"
  fi
fi

CP="$ROOT_DIR/target/classes:$(cat "$CP_FILE")"

PASSPORT_PATH="${2:--}"
CONTRACT_PATH="${3:--}"

exec "$JAVA_BIN" ${=JAVA_OPTS} -cp "$CP" com.helpzaim.refund.tools.AppendDocxAttachmentsRunner "$1" "$PASSPORT_PATH" "$CONTRACT_PATH"
