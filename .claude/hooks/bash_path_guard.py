#!/usr/bin/env python3
"""PreToolUse-Guard fuer Bash-Aufrufe.

Lockert NIE blind: nur read-only Text-/Dateitools (cat, grep, find, ls, ...)
werden auto-erlaubt, und auch nur dann, wenn JEDES Pfad-Argument nachweislich
(realpath-aufgeloest, Symlinks/".." inbegriffen) innerhalb der bekannten
Projekt-/Test-Verzeichnisse liegt. Alles andere -> "defer", d.h. das bisherige
Verhalten (statische allowedTools-Regeln + Prompts) bleibt unveraendert.

Nicht entscheidbare Konstruktionen (Command-Substitution, Redirection,
Subshells, Hintergrundausfuehrung, unbekannte Kommandos) fuehren bewusst zu
"defer"/"ask" statt zu "allow" - im Zweifel fail-safe in Richtung "es aendert
sich nichts" bzw. "Rueckfrage", nie in Richtung "mehr erlauben als beweisbar".
"""
import json
import os
import re
import shlex
import sys

ALLOWED_ROOTS = [
    "/opt/local_ai_task_guide",
    "/opt/moodle-docker",
    "/opt/moodle",
    "/opt/ref/moo-gpt",
    "/tmp",
]

# Nur Kommandos, deren Argumente der Guard sicher als Pfade interpretieren kann
# UND die selbst keine Schreib-/Ausfuehrungswirkung haben.
SAFE_COMMANDS = {
    "cat", "grep", "egrep", "fgrep", "find", "ls", "head", "tail", "sed",
    "wc", "file", "stat", "sort", "uniq", "tree", "realpath", "dirname",
    "basename", "readlink", "cut", "column", "nl", "tac", "rev",
}

FIND_UNSAFE_FLAGS = {
    "-delete", "-exec", "-execdir", "-ok", "-okdir",
    "-fprintf", "-fprint0", "-fprint", "-fls", "-files0-from",
}

# Trennt Kommandoketten an &&, ||, |, ; - NICHT an einzelnem '&' (siehe unten).
SEGMENT_SPLIT_RE = re.compile(r"\|\||&&|\||;")
ENV_ASSIGN_RE = re.compile(r"^[A-Za-z_][A-Za-z0-9_]*=")

# Konstrukte, die statisches Parsen unmoeglich/unsicher machen:
# Redirection (< >), Command-Substitution ($( ) , Backticks), Hintergrund (&),
# Heredocs (<<). Schon eines davon -> sofort "defer".
UNSAFE_SYNTAX_RE = re.compile(r"[<>`]|\$\(|(?<!&)&(?!&)")


def _decision(permission_decision, reason=None):
    out = {
        "hookSpecificOutput": {
            "hookEventName": "PreToolUse",
            "permissionDecision": permission_decision,
        }
    }
    if reason:
        out["hookSpecificOutput"]["permissionDecisionReason"] = reason
    return out


DEFER = _decision("defer")


def _emit(decision):
    print(json.dumps(decision))
    sys.exit(0)


def _within_allowed_roots(path):
    resolved = os.path.realpath(path)
    for root in ALLOWED_ROOTS:
        if resolved == root or resolved.startswith(root + os.sep):
            return True
    return False


def _resolve(token, cwd):
    expanded = os.path.expanduser(token)
    if os.path.isabs(expanded):
        return expanded
    return os.path.join(cwd, expanded)


def main():
    try:
        payload = json.load(sys.stdin)
    except Exception:
        _emit(DEFER)

    if payload.get("tool_name") != "Bash":
        _emit(DEFER)

    tool_input = payload.get("tool_input") or {}
    command = tool_input.get("command") or ""
    cwd = payload.get("cwd") or os.getcwd()

    if not command.strip():
        _emit(DEFER)

    # Der Guard darf das Verhalten nur INNERHALB des bekannten Projekt-/
    # Test-Baums lockern. Sitzt die Session anderswo, passiert gar nichts.
    if not _within_allowed_roots(cwd):
        _emit(DEFER)

    if UNSAFE_SYNTAX_RE.search(command):
        _emit(DEFER)

    segments = [s.strip() for s in SEGMENT_SPLIT_RE.split(command) if s.strip()]
    if not segments:
        _emit(DEFER)

    saw_path_outside_roots = False

    for segment in segments:
        try:
            tokens = shlex.split(segment)
        except ValueError:
            _emit(DEFER)
        if not tokens:
            continue

        idx = 0
        while idx < len(tokens) and ENV_ASSIGN_RE.match(tokens[idx]):
            idx += 1
        if idx >= len(tokens):
            continue

        base = tokens[idx]
        args = tokens[idx + 1:]

        if base not in SAFE_COMMANDS:
            _emit(DEFER)

        if base == "find" and (FIND_UNSAFE_FLAGS & set(args)):
            _emit(DEFER)

        if base == "sed" and any(a == "-i" or a.startswith("-i") or a == "--in-place" for a in args):
            _emit(DEFER)

        for tok in args:
            if tok.startswith("-"):
                continue
            if not _within_allowed_roots(_resolve(tok, cwd)):
                saw_path_outside_roots = True

    if saw_path_outside_roots:
        _emit(_decision(
            "ask",
            "Bash-Guard: mindestens ein Pfad-Argument liegt ausserhalb der "
            "erlaubten Projekt-/Test-Verzeichnisse (" + ", ".join(ALLOWED_ROOTS) +
            ") - manuelle Bestaetigung noetig.",
        ))

    _emit(_decision(
        "allow",
        "Bash-Guard: read-only Text-/Dateitool, alle Pfad-Argumente liegen "
        "nachweislich innerhalb des Projekt-/Test-Baums.",
    ))


if __name__ == "__main__":
    main()
