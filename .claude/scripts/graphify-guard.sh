#!/bin/sh
# PreToolUse hook: steer Grep/Read/Glob toward the knowledge graph (graphify).
# Fails open when graphify is not installed, so it never blocks work.
command -v graphify >/dev/null 2>&1 || exit 0
exec graphify hook-guard "$1"
