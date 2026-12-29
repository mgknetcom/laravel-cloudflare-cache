"""Prints the CHANGELOG.md section of one version, for the GitHub Release text.
Fails when the section is missing or empty, so a tag without changelog notes is not released.
Usage: python3 -I .github/scripts/release-notes.py v0.1.1"""
import os
import re
import sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))


def notes(version):
    version = version.removeprefix('v')
    text = open(os.path.join(ROOT, 'CHANGELOG.md'), encoding='utf-8').read()
    match = re.search(r'^## \[' + re.escape(version) + r'\][^\n]*\n(.*?)(?=^## \[|\Z)', text, flags=re.M | re.S)
    return match.group(1).strip() if match else ''


if __name__ == '__main__':
    if len(sys.argv) != 2:
        sys.exit('usage: release-notes.py <tag>')
    body = notes(sys.argv[1])
    if not body:
        sys.exit(f'CHANGELOG.md has no notes for {sys.argv[1]}')
    print(body)
