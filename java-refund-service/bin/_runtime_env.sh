#!/bin/zsh

resolve_java_bin() {
  local java_bin=""

  if [[ -x "/opt/homebrew/opt/openjdk/bin/java" ]]; then
    java_bin="/opt/homebrew/opt/openjdk/bin/java"
  elif [[ -x "/usr/local/opt/openjdk/bin/java" ]]; then
    java_bin="/usr/local/opt/openjdk/bin/java"
  else
    local java_home_candidate=""
    java_home_candidate="$({ /usr/libexec/java_home 2>/dev/null || true; } | tail -n 1)"
    if [[ -n "$java_home_candidate" && -x "$java_home_candidate/bin/java" ]]; then
      java_bin="$java_home_candidate/bin/java"
    else
      java_bin="$(command -v java || true)"
    fi
  fi

  print -r -- "$java_bin"
}

resolve_maven_bin() {
  local maven_bin=""

  if [[ -x "/opt/homebrew/bin/mvn" ]]; then
    maven_bin="/opt/homebrew/bin/mvn"
  elif [[ -x "/usr/local/bin/mvn" ]]; then
    maven_bin="/usr/local/bin/mvn"
  else
    maven_bin="$(command -v mvn || true)"
  fi

  print -r -- "$maven_bin"
}

run_maven() {
  local maven_bin="$1"
  shift

  if [[ -z "$maven_bin" || ! -x "$maven_bin" ]]; then
    echo "Maven runtime not found" >&2
    return 127
  fi

  "$maven_bin" "$@"
}

prepare_runtime_tmp_dir() {
  local tmp_dir="${1:-/tmp/helpzaim_java_runtime}"

  mkdir -p "$tmp_dir"
  export TMPDIR="$tmp_dir"

  print -r -- "$tmp_dir"
}
