"""Checks the Markdown docs: every relative link and #anchor must resolve, and no text file in the
repository may contain the long dash (U+2014). Run from anywhere: python3 .github/scripts/check-docs.py"""
import glob
import os
import re
import subprocess
import sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
LONG_DASH = '\u2014'


def slug(heading):
    heading = re.sub(r'[^\w\- ]', '', heading.strip().lower(), flags=re.U)
    return heading.replace(' ', '-')


def without_code(text):
    return re.sub(r'```.*?```', '', text, flags=re.S)


def anchors(path):
    text = without_code(open(path, encoding='utf-8').read())
    return {slug(h) for h in re.findall(r'^#+\s+(.*)$', text, flags=re.M)}


def check_links():
    files = [os.path.join(ROOT, name) for name in ('README.md', 'README.bg.md', 'CHANGELOG.md', 'SECURITY.md')]
    files += glob.glob(os.path.join(ROOT, 'docs', '**', '*.md'), recursive=True)
    bad = 0
    for path in files:
        text = without_code(open(path, encoding='utf-8').read())
        for link in re.findall(r'\]\(([^)\s]+)\)', text):
            if re.match(r'https?:|mailto:', link):
                continue
            target_path, _, fragment = link.partition('#')
            target = os.path.normpath(os.path.join(os.path.dirname(path), target_path)) if target_path else path
            if not os.path.exists(target):
                print(f'missing link target: {os.path.relpath(path, ROOT)} -> {link}')
                bad += 1
            elif fragment and target.endswith('.md') and fragment not in anchors(target):
                print(f'missing anchor: {os.path.relpath(path, ROOT)} -> {link}')
                bad += 1
    print(f'links: {len(files)} files, {bad} broken')
    return bad


def check_dashes():
    tracked = subprocess.run(['git', 'ls-files'], cwd=ROOT, capture_output=True, text=True, check=True).stdout.split()
    bad = 0
    for name in tracked:
        if name.endswith(('.pdf', '.png', '.jpg', '.ico')):
            continue
        try:
            lines = open(os.path.join(ROOT, name), encoding='utf-8').read().splitlines()
        except (UnicodeDecodeError, FileNotFoundError):
            continue
        for number, line in enumerate(lines, 1):
            if LONG_DASH in line:
                print(f'long dash: {name}:{number}')
                bad += 1
    print(f'long dashes: {len(tracked)} files, {bad} found')
    return bad


if __name__ == '__main__':
    sys.exit(1 if check_links() + check_dashes() else 0)
