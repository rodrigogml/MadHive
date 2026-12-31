"""Censo de leitura. Os caminhos de amostras existem somente na memória do processo."""

import codecs
import csv
import json
import os
import re
import stat
import time
from collections import Counter, defaultdict
from datetime import datetime
from pathlib import Path

APP = Path(__file__).resolve().parents[2]
DOCS = APP / 'docs' / 'documentos'
CATALOG = APP / 'resources' / 'document-formats.json'
MIB = 1024 * 1024
PROBE = 4096
EXTRA = '(outros sufixos agregados)'
HISTORY = {'.git', '.svn', '.hg', '.bzr'}
PACKAGES = set('vendor node_modules bower_components site-packages .venv venv pods third_party third-party .gradle .m2 .nuget packages-cache'.split())
GENERATED = set('bin obj dist build target out coverage __pycache__ .next .nuxt .cache .tox .angular .sass-cache .parcel-cache .pytest_cache .turbo generated temp tmp cache .idea .vs release debug'.split())
SENSITIVE_DIRS = {'.ssh', '.gnupg', '.aws', '.azure', '.kube', 'credentials', 'secrets', '.secrets', '.vault'}
SENSITIVE_WORDS = re.compile(r'(?:^|[-_. ])(?:passwords?|credentials?|secrets?|private[-_]?keys?|access[-_]?tokens?|api[-_]?keys?)(?:$|[-_. ])')


def inventory(local):
    def rows(file):
        with open(file, encoding='utf-8-sig', newline='') as stream:
            return list(csv.reader(stream))[1:]

    public = rows(DOCS / 'inventario-extensoes.csv')
    private = rows(local)
    if len(public) != len(private):
        raise ValueError('Inventários incompatíveis.')
    labels = {}
    for base, original in zip(public, private):
        if base[1:] != original[1:] or (base[0] != original[0] and not base[0].startswith('[sufixo local ')):
            raise ValueError('Inventários incompatíveis.')
        if original[0].startswith('['):
            raise ValueError('É necessário o inventário local original, antes da anonimização.')
        key = {'(sem extensão)': '', '(ponto final)': '.'}.get(original[0], original[0])
        labels[key] = base[0]
    if len(labels) != len(public):
        raise ValueError('Há sufixos repetidos.')
    return labels


class Rules:
    def __init__(self):
        registry = json.loads(CATALOG.read_text(encoding='utf-8'))
        self.names = set(registry['names'])
        self.automatic = set(registry['auto'])
        self.blocked = set(registry['blockedNames'])
        self.prefixes = tuple(registry['blockedPrefixes'])
        self.extensions = set(registry['blockedExtensions'])

    def restricted(self, name):
        return self.blocked_by_registry(name) or bool(SENSITIVE_WORDS.search(name))

    def blocked_by_registry(self, name):
        if name.startswith(self.prefixes) or name in self.blocked:
            return True
        if self.extensions.intersection(name.split('.')[1:]):
            return True
        if name not in self.names:
            return any(name[:m.start()] in self.blocked for m in re.finditer(r'\.', name))
        return False


def entries(root, counters):
    stack = [(root, 0, False)]
    while stack:
        directory, group, sensitive = stack.pop()
        try:
            with os.scandir(directory) as children:
                counters['dirs'] += 1
                for item in children:
                    try:
                        info = item.stat(follow_symlinks=False)
                        attr = getattr(info, 'st_file_attributes', 0)
                        if attr & stat.FILE_ATTRIBUTE_REPARSE_POINT or stat.S_ISLNK(info.st_mode):
                            counters['links'] += 1
                        elif stat.S_ISDIR(info.st_mode):
                            name = item.name.lower()
                            scope = 3 if name in HISTORY else 2 if name in PACKAGES else int(name in GENERATED)
                            stack.append((item.path, max(group, scope), sensitive or name in SENSITIVE_DIRS))
                        elif stat.S_ISREG(info.st_mode):
                            yield item, info.st_size, group, sensitive or bool(attr & 0x441000)
                    except OSError:
                        counters['stat_errors'] += 1
        except OSError:
            counters['dir_errors'] += 1


def signature(head, size):
    if not head:
        return 'empty' if size == 0 else 'error'
    for prefix, kind in SIGNATURES:
        if head.startswith(prefix):
            return kind
    if head[:4] == b'RIFF':
        return {b'WEBP': 'webp', b'WAVE': 'wav'}.get(head[8:12], 'binary')
    if head[4:8] == b'ftyp':
        return 'mp4'
    if head.startswith((codecs.BOM_UTF16_LE, codecs.BOM_UTF16_BE, codecs.BOM_UTF32_BE)):
        return 'bom'
    if head[0] == 255 and len(head) > 1 and head[1] & 224 == 224:
        return 'mp3'
    if CONTROL.search(head):
        return 'binary'
    try:
        codecs.utf_8_decode(head, 'strict', len(head) == size)
        return 'text'
    except UnicodeDecodeError:
        return 'other'


CONTROL = re.compile(rb'[\x00-\x08\x0b\x0e-\x1f]')
SIGNATURES = (
    (b'%PDF-', 'pdf'), (b'\x89PNG\r\n\x1a\n', 'png'), (b'\xff\xd8\xff', 'jpeg'),
    (b'GIF87a', 'gif'), (b'GIF89a', 'gif'), (b'BM', 'bmp'), (b'\0\0\1\0', 'ico'),
    (b'wOFF', 'woff'), (b'wOF2', 'woff2'), (b'OTTO', 'otf'), (b'\0\1\0\0', 'ttf'),
    (b'OggS', 'ogg'), (b'ID3', 'mp3'), (b'\x1aE\xdf\xa3', 'webm'),
    (b'SQLite format 3\0', 'sqlite'), (b'PK\3\4', 'zip'), (b'PK\5\6', 'zip'),
)


def scan(root, local):
    labels = inventory(local)
    rules = Rules()
    if os.name == 'nt':
        root = '\\\\?\\' + os.path.abspath(root)
    if stat.S_ISLNK(os.lstat(root).st_mode) or os.path.isjunction(root):
        raise ValueError('Use uma pasta regular.')
    started = datetime.now().astimezone()
    t0 = time.monotonic()
    totals = Counter()
    profiles = Counter()
    samples = defaultdict(list)
    for i, (item, size, group, protected) in enumerate(entries(root, totals), 1):
        name = item.name.lower()
        suffix = os.path.splitext(name)[1]
        label = labels.get(suffix, EXTRA)
        ext = name.rpartition('.')[2] if '.' in name else ''
        named = name in rules.names or (ext not in rules.automatic and bool(re.search(r'^dockerfile\.[^.]+$|\.log\.\d+$', name)))
        totals['bytes'] += size
        if rules.blocked_by_registry(name):
            kind = 'restricted'
        elif protected or SENSITIVE_WORDS.search(name) or (group == 3 and name in {'config', 'config.worktree'}):
            kind = 'precaution'
        else:
            try:
                with open(item.path, 'rb', buffering=0) as stream:
                    head = stream.read(PROBE)
                totals['read'] += len(head)
                totals['partial'] += int(size > len(head))
                kind = signature(head, size)
            except OSError:
                kind = 'error'
        bucket = next((k for k in (1, 2, 5, 50, 128) if size <= k * MIB), 129)
        key = (label, ext, named, kind, bucket)
        profiles[(key, group)] += 1
        if kind not in ('restricted', 'precaution', 'error'):
            saved = samples[key]
            if len(saved) < 3 or (group, size) < saved[-1][:2]:
                saved.append((group, size, item.path))
                saved.sort()
                del saved[3:]
        if i % 100_000 == 0:
            print(i, 'arquivos em', round(time.monotonic() - t0, 1), 's', flush=True)
    finished = datetime.now().astimezone()
    print(sum(profiles.values()), 'arquivos em', round(time.monotonic() - t0, 1), 's', dict(totals), flush=True)
    return list(labels.values()), started, finished, totals, profiles, samples
