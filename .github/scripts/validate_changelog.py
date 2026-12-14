#!/usr/bin/env python3
"""Validate mandatory changelog updates on pull requests."""

from __future__ import annotations

import collections
import re
import subprocess
import sys


HEADING = re.compile(r"^###\\s+(CHG-[A-Z0-9-]+)\\s+—\\s+(.+?)\\s*$", re.MULTILINE)
CONFLICT = re.compile(r"^(?:<<<<<<<|=======|>>>>>>>)", re.MULTILINE)


def git_text(*args: str) -> str:
    result = subprocess.run(["git", *args], check=False, capture_output=True, text=True)
    if result.returncode != 0:
        return ""
    return result.stdout


def read_at(ref: str, path: str) -> str:
    return git_text("show", f"{ref}:{path}")


def main() -> int:
    if len(sys.argv) != 3:
        print("Usage: validate_changelog.py <base-sha> <head-sha>", file=sys.stderr)
        return 2

    base, head = sys.argv[1:3]
    changed = git_text("diff", "--name-only", f"{base}...{head}").splitlines()
    if not changed:
        print("No changed files; changelog validation is not applicable.")
        return 0

    if "docs/CHANGELOG.md" not in changed:
        print("ERROR: This PR changes files but does not update docs/CHANGELOG.md.")
        return 1

    base_log = read_at(base, "docs/CHANGELOG.md")
    head_log = read_at(head, "docs/CHANGELOG.md")
    if not head_log:
        print("ERROR: docs/CHANGELOG.md is missing or empty at the PR head.")
        return 1

    if CONFLICT.search(head_log):
        print("ERROR: docs/CHANGELOG.md contains Git conflict markers.")
        return 1

    base_ids = {match.group(1) for match in HEADING.finditer(base_log)}
    head_matches = list(HEADING.finditer(head_log))
    added = [match for match in head_matches if match.group(1) not in base_ids]

    if not added:
        print("ERROR: Add at least one new heading in the form '### CHG-AREA-NNN — Summary'.")
        return 1

    counts = collections.Counter(match.group(1) for match in added)
    duplicates = sorted(change_id for change_id, count in counts.items() if count > 1)
    if duplicates:
        print("ERROR: New Change IDs are duplicated in this PR: " + ", ".join(duplicates))
        return 1

    for match in added:
        next_heading = next(
            (candidate.start() for candidate in head_matches if candidate.start() > match.start()),
            len(head_log),
        )
        section = head_log[match.end():next_heading]
        if not re.search(r"^\\s*-\\s+\\S", section, re.MULTILINE):
            print(f"ERROR: {match.group(1)} must include at least one non-empty bullet describing the change.")
            return 1

    print("Changelog Policy passed.")
    print("New Change IDs: " + ", ".join(match.group(1) for match in added))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
