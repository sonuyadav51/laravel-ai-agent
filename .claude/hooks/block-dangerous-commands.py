#!/usr/bin/env python3
"""PreToolUse hook for Bash: blocks commands that are hard or impossible to undo.

Blocked: deleting the filesystem root, home or current folder; force pushes; pushing straight to
main or master; hard resets that drop work; piping a download into a shell; wiping disks;
dropping or truncating databases; chmod 777 on everything. Exit code 2 blocks the call and the
reason is shown to Claude so it can pick a safer way.
Allow a specific blocked command once by prefixing it with ALLOW_DANGEROUS=1 (the user should
type that, not Claude). Solo projects that push straight to main can set CLAUDE_ALLOW_PUSH_MAIN=1.
"""
import json, re, sys

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)
cmd = (data.get("tool_input") or {}).get("command", "") or ""
if not cmd or "ALLOW_DANGEROUS=1" in cmd:
    sys.exit(0)

RULES = [
    (r"\brm\s+(-[a-zA-Z]*r[a-zA-Z]*f|-[a-zA-Z]*f[a-zA-Z]*r|-r\s+-f|-f\s+-r)\s+(/|~|\$HOME|\.|\*|/\*)(\s|$)",
     "Deletes the whole filesystem, home folder or current folder. Delete specific paths instead."),
    (r"\bgit\s+push\b[^|;&]*(\s--force\b|\s-f\b|\s--force-with-lease\b)",
     "Force push rewrites shared history. Push a new commit, or ask the user to force push themselves."),
    (r"\bgit\s+push\b[^|;&]*\s(origin\s+)?(main|master)(\s|$)",
     "Pushes straight to main/master. Push a branch and open a pull request, or ask the user."),
    (r"\bgit\s+reset\s+--hard\b", "Hard reset throws away uncommitted work. Use git stash or a new branch."),
    (r"\bgit\s+clean\s+-[a-zA-Z]*f", "git clean -f deletes untracked files for good. List them with git clean -n first."),
    (r"\b(curl|wget)\b[^|]*\|\s*(sudo\s+)?(ba|z|da)?sh\b", "Pipes a download straight into a shell. Download, read, then run."),
    (r"\bmkfs(\.\w+)?\b|\bdd\s+[^|;&]*of=/dev/(sd|nvme|disk|hd)", "Formats or overwrites a disk."),
    (r":\(\)\s*\{\s*:\|:&\s*\};:", "Fork bomb."),
    (r"\b(DROP\s+(DATABASE|SCHEMA|TABLE)|TRUNCATE\s+TABLE)\b", "Drops or empties database data. Back up first and ask the user."),
    (r"\bchmod\s+(-R\s+)?777\s+/", "Makes system paths writable by everyone."),
]
import os
if os.environ.get("CLAUDE_ALLOW_PUSH_MAIN") == "1":
    RULES = [r for r in RULES if "main/master" not in r[1]]
for pattern, reason in RULES:
    if re.search(pattern, cmd, re.IGNORECASE):
        print(f"Blocked by safety hook: {reason}\nCommand: {cmd}", file=sys.stderr)
        sys.exit(2)
sys.exit(0)
