#!/usr/bin/env python3
"""PreToolUse hook for Bash: before any `git commit`, scans the staged changes for secrets and for
words you never want in this repo, and blocks the commit if it finds any.

Secrets: AWS keys, private key blocks, GitHub, Slack, Stripe and OpenAI/Anthropic style tokens,
and staged .env or key files.
Forbidden words: one per line in .claude/forbidden-words.txt in the repo (for example a private
client or product name). Lines starting with # are comments.
"""
import json, os, re, subprocess, sys

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)
cmd = (data.get("tool_input") or {}).get("command", "") or ""
if not re.search(r"\bgit\b[^|;&]*\bcommit\b", cmd):
    sys.exit(0)
cwd = data.get("cwd") or os.getcwd()

def git(*args):
    r = subprocess.run(["git", *args], cwd=cwd, capture_output=True, text=True)
    return r.stdout if r.returncode == 0 else ""

files = [f for f in git("diff", "--cached", "--name-only", "--diff-filter=ACMR").splitlines() if f]
# `git commit -a` also commits tracked changes that are not staged yet.
if re.search(r"\scommit\b[^|;&]*\s-[a-zA-Z]*a", cmd):
    files += [f for f in git("diff", "--name-only", "--diff-filter=ACMR").splitlines() if f]
    diff = git("diff", "--cached", "-U0") + git("diff", "-U0")
else:
    diff = git("diff", "--cached", "-U0")
added = "\n".join(l[1:] for l in diff.splitlines() if l.startswith("+") and not l.startswith("+++"))

problems = []
for f in files:
    b = os.path.basename(f)
    if re.fullmatch(r"\.env(\..+)?", b) and b not in (".env.example", ".env.sample", ".env.dist") or re.search(r"\.(pem|key|p12|pfx)$|^id_(rsa|ed25519)$", b):
        problems.append(f"secret-looking file staged: {f}")

SECRET_PATTERNS = {
    "AWS access key": r"\bAKIA[0-9A-Z]{16}\b",
    "private key": r"-----BEGIN [A-Z ]*PRIVATE KEY-----",
    "GitHub token": r"\bgh[pousr]_[A-Za-z0-9]{30,}\b",
    "Slack token": r"\bxox[abprs]-[A-Za-z0-9-]{10,}\b",
    "Stripe live key": r"\b[sr]k_live_[A-Za-z0-9]{20,}\b",
    "OpenAI or Anthropic key": r"\bsk-(ant-|proj-)?[A-Za-z0-9_-]{30,}\b",
    "Google API key": r"\bAIza[0-9A-Za-z_-]{35}\b",
}
for label, pat in SECRET_PATTERNS.items():
    if re.search(pat, added):
        problems.append(f"{label} in the staged changes")

top = git("rev-parse", "--show-toplevel").strip() or cwd
wordfile = os.path.join(top, ".claude", "forbidden-words.txt")
if os.path.exists(wordfile):
    words = [w.strip() for w in open(wordfile, encoding="utf-8") if w.strip() and not w.startswith("#")]
    for w in words:
        if re.search(re.escape(w), added, re.IGNORECASE) or any(w.lower() in f.lower() for f in files):
            problems.append(f'forbidden word "{w}" (from .claude/forbidden-words.txt)')

if problems:
    print("Blocked by scan-commit hook. Fix these before committing:\n- " + "\n- ".join(problems), file=sys.stderr)
    sys.exit(2)
sys.exit(0)
