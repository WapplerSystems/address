#!/usr/bin/env python3
"""Synchronise the Crowdin branch "main" with all release branches.

localize.typo3.org packages exactly one Crowdin branch ("main") for every
TYPO3 version, and a language pack replaces the extension's own translation
files completely. Therefore "main" holds the union of the source labels of
all maintained release branches, and the approved translations from "main"
are written back into each release branch (only the keys that branch knows).

Commands:
  upload-sources              union of all release branch sources -> Crowdin "main"
  export DIR                  approved translations of "main" -> DIR
  apply EXPORT_DIR REF TARGET write translations for git ref REF into TARGET

Environment: CROWDIN_PERSONAL_TOKEN, optional CROWDIN_PROJECT_ID,
CROWDIN_BRANCH (default "main"), RELEASE_BRANCHES (space separated git refs).
Only the Python standard library is used.
"""
import io
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET
import zipfile
from xml.sax.saxutils import escape

PROJECT_ID = os.environ.get('CROWDIN_PROJECT_ID', '425712')
CROWDIN_BRANCH = os.environ.get('CROWDIN_BRANCH', 'main')
RELEASE_BRANCHES = os.environ.get(
    'RELEASE_BRANCHES',
    'origin/release/v14 origin/release/v13 origin/release/v12 origin/release/v11',
).split()  # newest first: the newest wording of a label wins
LANGUAGE_DIR = 'Resources/Private/Language'
EXPORT_PATTERN = '/%original_path%/%two_letters_code%.%original_file_name%'
SKIP_LANGUAGES = {'t3', 'en'}  # in-context pseudo language, source language
API = 'https://api.crowdin.com/api/v2'


# ---------------------------------------------------------------- Crowdin API
def api(method, path, body=None, raw=None, headers=None):
    token = os.environ['CROWDIN_PERSONAL_TOKEN']
    url = path if path.startswith('http') else f'{API}/projects/{PROJECT_ID}{path}'
    request_headers = {'Authorization': f'Bearer {token}'}
    data = None
    if body is not None:
        data = json.dumps(body).encode()
        request_headers['Content-Type'] = 'application/json'
    if raw is not None:
        data = raw
    request_headers.update(headers or {})
    for attempt in range(30):
        request = urllib.request.Request(url, data=data, method=method, headers=request_headers)
        try:
            with urllib.request.urlopen(request) as response:
                content = response.read()
                return json.loads(content) if content else None
        except urllib.error.HTTPError as e:
            # Crowdin allows one build at a time and rate-limits bursts
            if e.code in (409, 429) and attempt < 29:
                time.sleep(10)
                continue
            raise RuntimeError(f'{method} {path}: HTTP {e.code} {e.read()[:500]!r}') from None
    raise RuntimeError(f'{method} {path}: gave up')


def paged(path):
    offset = 0
    while True:
        separator = '&' if '?' in path else '?'
        items = api('GET', f'{path}{separator}limit=500&offset={offset}')['data']
        yield from (item['data'] for item in items)
        if len(items) < 500:
            return
        offset += 500


def storage(name, content):
    return api('POST', f'{API}/storages', raw=content,
               headers={'Crowdin-API-FileName': name, 'Content-Type': 'application/octet-stream'})['data']['id']


def crowdin_branch_id():
    for branch in paged('/branches'):
        if branch['name'] == CROWDIN_BRANCH:
            return branch['id']
    return api('POST', '/branches', {'name': CROWDIN_BRANCH})['data']['id']


def language_directory_id(branch_id):
    directories = {d['path']: d['id'] for d in paged(f'/directories?branchId={branch_id}&recursion=1')}
    path, parent = f'/{CROWDIN_BRANCH}', None
    for name in LANGUAGE_DIR.split('/'):
        path += '/' + name
        if path not in directories:
            body = {'name': name, 'branchId': branch_id} if parent is None else {'name': name, 'directoryId': parent}
            directories[path] = api('POST', '/directories', body)['data']['id']
        parent = directories[path]
    return parent


# ----------------------------------------------------------------- XLIFF/git
def git_show(ref, path):
    try:
        return subprocess.check_output(['git', 'show', f'{ref}:{path}'], stderr=subprocess.DEVNULL)
    except subprocess.CalledProcessError:
        return None


def git_language_files(ref):
    output = subprocess.check_output(['git', 'ls-tree', '--name-only', f'{ref}:{LANGUAGE_DIR}']).decode()
    return [name for name in output.split() if name.endswith('.xlf')]


def split_name(file_name):
    """'de.locallang.xlf' -> ('de', 'locallang.xlf'); 'locallang.xlf' -> (None, 'locallang.xlf')"""
    match = re.match(r'^([a-z]{2}(?:[-_][A-Za-z]{2})?)\.(.+\.xlf)$', file_name)
    return (match.group(1), match.group(2)) if match else (None, file_name)


def parse_units(content):
    """Return {id: (source, target, state)} in document order."""
    units = {}
    for unit in ET.fromstring(content).iter():
        if not unit.tag.endswith('trans-unit'):
            continue
        source = target = state = None
        for child in unit:
            if child.tag.endswith('source'):
                source = ''.join(child.itertext())
            elif child.tag.endswith('target'):
                target = ''.join(child.itertext())
                state = child.get('state')
        units[unit.get('id')] = (source, target, state)
    return units


def is_real_translation(target, state):
    # Placeholder files carry English copies marked "needs-translation"
    return bool(target and target.strip()) and state in ('translated', 'final', None)


def attr(value):
    return escape(value, {'"': '&quot;'})


def render(units, language=None):
    lines = ['<?xml version="1.0" encoding="utf-8" standalone="yes"?>', '<xliff version="1.0">']
    target_language = f' target-language="{attr(language)}"' if language else ''
    lines.append(f'  <file source-language="en"{target_language} datatype="plaintext" original="messages" product-name="address">')
    lines += ['    <header/>', '    <body>']
    for key, source, target in units:
        lines.append(f'      <trans-unit id="{attr(key)}" resname="{attr(key)}" xml:space="preserve">')
        lines.append(f'        <source>{escape(source)}</source>')
        if target is not None:
            lines.append(f'        <target state="final">{escape(target)}</target>')
        lines.append('      </trans-unit>')
    lines += ['    </body>', '  </file>', '</xliff>', '']
    return '\n'.join(lines).encode()


def source_files(ref):
    return [name for name in git_language_files(ref) if split_name(name)[0] is None]


# ------------------------------------------------------------------ commands
def upload_sources():
    union = {}
    for ref in RELEASE_BRANCHES:
        for name in source_files(ref):
            units = parse_units(git_show(ref, f'{LANGUAGE_DIR}/{name}'))
            merged = union.setdefault(name, {})
            for key, (source, _, _) in units.items():
                merged.setdefault(key, source.strip())
    branch_id = crowdin_branch_id()
    directory_id = language_directory_id(branch_id)
    existing = {f['name']: f['id'] for f in paged(f'/files?directoryId={directory_id}')}
    for name, units in sorted(union.items()):
        if not units:
            continue  # Crowdin rejects empty files
        content = render([(key, source, None) for key, source in units.items()])
        storage_id = storage(name, content)
        if name in existing:
            api('PUT', f'/files/{existing[name]}', {'storageId': storage_id, 'updateOption': 'keep_translations_and_approvals'})
        else:
            api('POST', '/files', {'storageId': storage_id, 'name': name, 'directoryId': directory_id, 'type': 'xliff',
                                   'exportOptions': {'exportPattern': EXPORT_PATTERN}})
        print(f'source {name}: {len(units)} labels')


def export(target_dir):
    branch_id = crowdin_branch_id()
    build = api('POST', '/translations/builds',
                {'branchId': branch_id, 'exportApprovedOnly': True, 'skipUntranslatedStrings': True})['data']
    while build['status'] in ('created', 'inProgress'):
        time.sleep(3)
        build = api('GET', f"/translations/builds/{build['id']}")['data']
    if build['status'] != 'finished':
        raise RuntimeError(f"Crowdin build {build['id']}: {build['status']}")
    url = api('GET', f"/translations/builds/{build['id']}/download")['data']['url']
    with urllib.request.urlopen(url) as response:
        zipfile.ZipFile(io.BytesIO(response.read())).extractall(target_dir)
    print(f'exported approved translations of "{CROWDIN_BRANCH}" to {target_dir}')


def apply(export_dir, ref, target_dir):
    language_dir = os.path.join(target_dir, LANGUAGE_DIR)
    exported = {}
    export_language_dir = os.path.join(export_dir, LANGUAGE_DIR)
    for name in os.listdir(export_language_dir):
        language, base = split_name(name)
        if language and language not in SKIP_LANGUAGES:
            with open(os.path.join(export_language_dir, name), 'rb') as handle:
                exported[(language, base)] = {k: (s, t) for k, (s, t, st) in parse_units(handle.read()).items() if t and t.strip()}
    repo_files = git_language_files(ref)
    languages = {lang for lang, _ in exported} | {split_name(n)[0] for n in repo_files if split_name(n)[0]}
    languages -= SKIP_LANGUAGES | {None}
    written = removed = 0
    for base in source_files(ref):
        source_units = parse_units(git_show(ref, f'{LANGUAGE_DIR}/{base}'))
        for language in sorted(languages):
            path = os.path.join(language_dir, f'{language}.{base}')
            current = {}
            if os.path.exists(path):
                with open(path, 'rb') as handle:
                    current = {k: t for k, (s, t, st) in parse_units(handle.read()).items() if is_real_translation(t, st)}
            approved = exported.get((language, base), {})
            units = []
            for key, (source, _, _) in source_units.items():
                # Crowdin wins, unless this branch words the label differently from "main"
                # (older wording) and already has its own real translation for it.
                # A real translation that only exists in the repository is kept.
                target = current.get(key)
                if key in approved:
                    main_source, main_target = approved[key]
                    if target is None or (main_source or '').strip() == source.strip():
                        target = main_target
                if target is not None:
                    units.append((key, source.strip(), target.strip()))
            if units:
                content = render(units, language)
                old = open(path, 'rb').read() if os.path.exists(path) else None
                if old != content:
                    with open(path, 'wb') as handle:
                        handle.write(content)
                    written += 1
            elif os.path.exists(path):
                os.remove(path)  # placeholder file without a single real translation
                removed += 1
    print(f'{ref}: {written} files written, {removed} placeholder files removed')


if __name__ == '__main__':
    command, args = (sys.argv[1], sys.argv[2:]) if len(sys.argv) > 1 else ('', [])
    if command == 'upload-sources' and not args:
        upload_sources()
    elif command == 'export' and len(args) == 1:
        export(args[0])
    elif command == 'apply' and len(args) == 3:
        apply(*args)
    else:
        sys.exit(__doc__)
