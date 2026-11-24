#!/usr/bin/env python3
"""Tokens and wall time per ticket from local subagent transcripts. Usage: agent-usage.py [since YYYY-MM-DD]"""
import glob, json, os, re, sys
from collections import defaultdict
from datetime import datetime

since = sys.argv[1] if len(sys.argv) > 1 else "2000-01-01"
root = os.path.expanduser("~/.claude/projects/" + re.sub(r"[^A-Za-z0-9]", "-", os.getcwd()))
keys = ("input_tokens", "cache_read_input_tokens", "cache_creation_input_tokens", "output_tokens")
parse = lambda s: datetime.fromisoformat(s.replace("Z", ""))


def lines(path):
    for line in open(path):
        try:
            yield json.loads(line)
        except json.JSONDecodeError:
            pass  # transcript still being written


tickets = defaultdict(lambda: [0, 0.0, 0, 0])  # tokens, seconds, spawns, poll turns
for path in glob.glob(root + "/*/subagents/*.jsonl"):
    try:
        agent = json.load(open(path[:-6] + ".meta.json"))["agentType"]
    except (OSError, KeyError, json.JSONDecodeError):
        continue
    if agent == "sprint-orchestrator":
        continue
    tokens = polls = 0
    stamps, ticket = [], None
    for d in lines(path):
        if "timestamp" in d:
            stamps.append(d["timestamp"])
        content = d.get("message", {}).get("content")
        if ticket is None and d.get("type") == "user" and isinstance(content, str):
            match = re.search(r"#(\d+)", content)
            ticket = match and match.group(1)
        if d.get("type") == "assistant":
            usage = d["message"].get("usage") or {}
            tokens += sum(usage.get(k) or 0 for k in keys)
            commands = [c["input"].get("command", "") for c in content or [] if c.get("type") == "tool_use" and c["name"] == "Bash"]
            polls += any(c.startswith(("until", "sleep")) for c in commands)
    if not ticket or not stamps or stamps[0] < since:
        continue
    t = tickets[ticket]
    t[0] += tokens
    t[1] += (parse(stamps[-1]) - parse(stamps[0])).total_seconds()
    t[2] += 1
    t[3] += polls

if not tickets:
    sys.exit("no tickets since " + since)
median = lambda i: sorted(t[i] for t in tickets.values())[len(tickets) // 2]
print(f"tickets {len(tickets)} | median per ticket: {median(0) / 1e6:.1f} Mtok, {median(1) / 60:.0f} agent-min, {median(2)} spawns, {median(3)} poll turns")
