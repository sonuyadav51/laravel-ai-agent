#!/usr/bin/env python3
"""PreToolUse hook for Edit, Write, MultiEdit, NotebookEdit and Bash: blocks changes to files that
should never be edited by an AI agent: secrets (.env, keys, certificates), lock files (change them
through the package manager instead) and anything inside .git/. For Bash it catches shell writes to
those files too: > and >> redirects, tee, sed -i, cp, mv and truncate.
Add more patterns (comma separated globs) in the CLAUDE_PROTECT_EXTRA environment variable.
"""
import fnmatch, json, os, sys

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)
import re, shlex
ti = data.get("tool_input") or {}
if data.get("tool_name") == "Bash" or ("command" in ti and "file_path" not in ti):
    cmd = ti.get("command", "") or ""
    targets = re.findall(r">>?\s*([^\s;&|<>]+)", cmd)
    for seg in re.split(r"[;&|]+", cmd):
        try:
            words = shlex.split(seg)
        except ValueError:
            words = seg.split()
        if not words:
            continue
        if words[0] == "tee":
            targets += [w for w in words[1:] if not w.startswith("-")]
        elif words[0] == "sed" and any(w.startswith("-i") or w == "--in-place" for w in words[1:]):
            targets += [w for w in words[1:] if not w.startswith("-")][1:]
        elif words[0] in ("cp", "mv", "install") and len(words) >= 3:
            targets.append(words[-1])
        elif words[0] == "truncate":
            targets += [w for w in words[1:] if not w.startswith("-") and not w[:1].isdigit()]
    paths = [t.strip("'\"") for t in targets if t and not t.startswith("/dev/")]
else:
    paths = [ti.get("file_path") or ti.get("notebook_path") or ""]
paths = [p for p in paths if p]
if not paths:
    sys.exit(0)

SECRETS = [".env", ".env.*", "*.pem", "*.key", "*.p12", "*.pfx", "id_rsa", "id_ed25519", "*.keystore", "credentials.json", "secrets.*"]
LOCKS = ["package-lock.json", "yarn.lock", "pnpm-lock.yaml", "bun.lockb", "composer.lock", "poetry.lock", "Pipfile.lock", "Cargo.lock", "Gemfile.lock", "go.sum"]
extra = [p.strip() for p in os.environ.get("CLAUDE_PROTECT_EXTRA", "").split(",") if p.strip()]

def check(path):
    name = os.path.basename(path)
    norm = path.replace("\\", "/")
    def matches(globs):
        return any(fnmatch.fnmatch(name, g) or fnmatch.fnmatch(norm, g) for g in globs)
    if name in (".env.example", ".env.sample", ".env.dist"):
        return None
    if "/.git/" in f"/{norm}/" and not norm.endswith(".gitignore"):
        return "files inside .git/ are managed by git"
    if matches(SECRETS):
        return "it looks like a secrets file (keys, passwords, tokens). Ask the user to change it"
    if matches(LOCKS):
        return "it is a lock file. Change dependencies with the package manager (npm, composer, pip...) instead"
    if extra and matches(extra):
        return "it matches CLAUDE_PROTECT_EXTRA"
    return None

for path in paths:
    reason = check(path)
    if reason:
        print(f"Blocked by protect-files hook: {path} is protected because {reason}.", file=sys.stderr)
        sys.exit(2)
sys.exit(0)
