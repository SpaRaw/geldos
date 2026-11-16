#!/bin/sh
# PreToolUse hook: remind Grep/Glob searches that the knowledge graph (graphify) answers cross-file questions.
# Fails open when graphify is not installed, so it never blocks work.
command -v graphify >/dev/null 2>&1 || exit 0
exec graphify hook-guard "$1"
