#!/usr/bin/env python3
"""PostToolUse hook: after Claude edits a .php file, run `php -l` on it and report syntax errors
back to Claude (exit 2) so it fixes them right away."""
import json, subprocess, sys

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)
path = (data.get("tool_input") or {}).get("file_path", "")
if not path.endswith(".php"):
    sys.exit(0)
r = subprocess.run(["php", "-l", path], capture_output=True, text=True)
if r.returncode != 0:
    print(f"PHP syntax error after your edit:\n{r.stdout.strip() or r.stderr.strip()}", file=sys.stderr)
    sys.exit(2)
sys.exit(0)
