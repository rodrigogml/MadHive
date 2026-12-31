"""Compara o censo ao inventário público e prova leituras representativas pelo Laravel CLI."""

import argparse
import csv
import json
import os
import subprocess
from collections import Counter, defaultdict
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from censo import APP, CATALOG, DOCS, EXTRA, scan

CATEGORIES = ('Específico', 'Texto', 'Parcial', 'Hexadecimal', 'Vazio', 'Restrito', 'Precaução', 'Nome inválido', 'Erro')
LIMITS = {'markdown': 1, 'text': 2, 'image': 5, 'font': 5, 'media': 50, 'pdf': 50,
          'archive': 128, 'spreadsheet': 128, 'sqlite': 128}
TYPES = {'markdown': 'Markdown', 'text': 'Texto', 'image': 'Imagem', 'font': 'Fonte',
         'media': 'Mídia', 'pdf': 'PDF', 'archive': 'Pacote', 'spreadsheet': 'Planilha',
         'sqlite': 'SQLite', 'binary': 'Hexadecimal', 'page': 'Parcial'}
SIGNATURE = {'archive': 'zip', 'spreadsheet': 'zip', 'sqlite': 'sqlite', 'pdf': 'pdf'}
ALIASES = {'jpg': 'jpeg', 'opus': 'ogg'}


def catalog():
    rules = json.loads(CATALOG.read_text(encoding='utf-8'))
    return {ext: kind for kind in [*LIMITS, 'binary', 'auto'] for ext in rules[kind]}


def grade(key, formats):
    label, ext, named, head, bucket = key
    if head == 'restricted':
        return 'Restrito', None
    if head == 'precaution':
        return 'Precaução', None
    if label == '(ponto final)':
        return 'Nome inválido', None
    if head == 'error':
        return 'Erro', None
    default = 'auto' if label == '(sem extensão)' else 'manual'
    kind = formats.get(ext, 'text' if named else default)
    if kind == 'auto' and named:
        kind = 'text'
    if head == 'empty':
        return 'Vazio', kind
    # Para esta projeção só há evidência textual com UTF-8 válido. O serviço também pode
    # decodificar outras codificações, algo que a sondagem curta não tenta confirmar.
    if kind in ('text', 'markdown', 'manual', 'auto') and head == 'text':
        if bucket > LIMITS.get(kind, 2):
            return 'Parcial', kind
        return ('Específico' if kind == 'markdown' else 'Texto'), kind
    if kind == 'auto':
        # O censo estima o leitor pela assinatura, mas a sondagem deixa o serviço decidir.
        reader = formats.get(head)
        return ('Específico' if reader in LIMITS and bucket <= LIMITS[reader] else 'Hexadecimal'), kind
    signature = SIGNATURE.get(kind, ALIASES.get(ext, ext))
    if kind in LIMITS and kind not in ('text', 'markdown') and bucket <= LIMITS[kind] and head == signature:
        return 'Específico', kind
    return 'Hexadecimal', 'hex' if kind == 'manual' else kind


def select(scan_data, formats):
    _, _, _, _, profiles, candidates = scan_data
    counts = defaultdict(Counter)
    selected = {}
    for (key, group), count in profiles.items():
        label = key[0]
        category, mode = grade(key, formats)
        counts[label][category] += count
        if group == 0:
            counts[label][category + ' fora'] += count
        if not mode:
            continue
        # Uma amostra por linha e resultado previsto. Priorizar o recorte de trabalho e exemplares pequenos.
        for scope, size, path in candidates[key]:
            candidate = (scope, size, path, mode)
            slot = label, category
            if slot not in selected or candidate < selected[slot]:
                selected[slot] = candidate
    return counts, selected


def batch(root, samples):
    inputs = []
    for _, _, path, mode in samples:
        relative = os.path.relpath(path.removeprefix('\\\\?\\'), root).replace(os.sep, '/')
        if '..' in relative.split('/'):
            raise ValueError('A amostra não pertence à raiz do censo.')
        inputs.append([relative, mode])
    # O pipe evita arquivos temporários com nomes, sufixos privados ou conteúdo das leituras.
    command = ['php', 'tools/cobertura/amostras.php', root]
    proc = subprocess.run(command, input=json.dumps(inputs), cwd=APP, env={**os.environ, 'LOG_CHANNEL': 'null'},
                          stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, encoding='utf-8', timeout=300)
    lines = proc.stdout.splitlines()
    if proc.returncode or len(lines) != len(samples):
        raise RuntimeError('Falha na execução do serviço de leitura.')
    return lines


def probe(root, selected, workers):
    jobs = list(selected.items())
    parts = [jobs[i::workers] for i in range(min(workers, len(jobs)))]
    results = defaultdict(list)
    with ThreadPoolExecutor(max_workers=workers) as pool:
        tasks = [pool.submit(batch, root, [sample for _, sample in part]) for part in parts]
        for part, task in zip(parts, tasks):
            for ((label, category), (group, _, _, mode)), code in zip(part, task.result()):
                results[label].append((category, group, mode, code))
    return results


def complement(data, formats, selected, results):
    """Se a menor amostra falhou no formato previsto, testar outra sem apagar o resultado original."""
    alternatives = {}
    for label, probes in results.items():
        for category, _, _, code in probes:
            if category not in ('Específico', 'Texto') or '/' not in code:
                continue
            slot = (label, category)
            choices = []
            for key, saved in data[5].items():
                if key[0] != label or grade(key, formats)[0] != category:
                    continue
                for scope, size, path in saved:
                    if path != selected[slot][2]:
                        choices.append((scope, size, path, grade(key, formats)[1]))
            if choices:
                alternatives[slot] = max(choices, key=lambda item: item[1])
    return alternatives


def describe(results):
    attempts = []
    for category, group, mode, code in sorted(results):
        status, _, kind = code.rpartition('/')
        # Somente rótulos fixos saem do processo, mesmo em caso de erro de integração.
        result = TYPES.get(kind, 'Falha')
        if status in ('413', '415'):
            result = status + ' → ' + result
        scope = 'fora' if group == 0 else 'filtros'
        manual = ', manual' if mode in ('manual', 'hex') else ''
        attempts.append(f'{category} ({scope}{manual}) → {result}')
    return ' | '.join(attempts)


def row(label, base, counts, results):
    values = [counts[key] for key in CATEGORIES]
    outside = [counts[key + ' fora'] for key in CATEGORIES]
    if sum(values) == 0:
        decision = 'Ausente no censo'
    elif label == EXTRA:
        decision = 'Fora da base'
    elif not results:
        decision = ('Restrição do registro' if counts['Restrito'] else 'Precaução do censo' if counts['Precaução']
                    else 'Nome incompatível' if counts['Nome inválido'] else 'Sem acesso')
    elif any(code.split('/')[-1] not in TYPES for _, _, _, code in results):
        decision = 'Verificar falha'
    elif any('/binary' in code for _, _, _, code in results):
        decision = 'Com alternativa hexadecimal'
    else:
        decision = 'Leitura verificada'
    return [label, base, sum(values), *values, sum(outside), *outside, len(results), describe(results), decision]


def publish(data, counts, results, output):
    labels, start, end, totals, profiles, _ = data
    with open(DOCS / 'inventario-extensoes.csv', encoding='utf-8-sig', newline='') as stream:
        base = {item['Extensão']: int(item['Arquivos']) for item in csv.DictReader(stream)}
    rows = [row(label, base.get(label, 0), counts[label], results.get(label, []))
            for label in labels + ([EXTRA] if EXTRA in counts else [])]
    if sum(r[2] for r in rows) != sum(profiles.values()):
        raise ValueError('A classificação perdeu ou duplicou arquivos.')
    with open(output, 'w', encoding='utf-8', newline='') as stream:
        writer = csv.writer(stream, lineterminator='\n')
        writer.writerow(['Extensão', 'Base', 'Atual', *CATEGORIES, 'Fora dos filtros',
                         *(key + ' fora' for key in CATEGORIES), 'Amostras', 'Resultado PHP', 'Decisão'])
        writer.writerows(rows)
    print(start.isoformat(timespec='seconds'), end.isoformat(timespec='seconds'), dict(totals))
    print('Linhas por decisão:', dict(Counter(r[-1] for r in rows)))
    print('Contagens:', dict(sum(counts.values(), Counter())))
    print('Respostas:', dict(Counter(code for group in results.values() for *_, code in group)))


def audit(root, data, workers):
    formats = catalog()
    counts, selected = select(data, formats)
    print(len(selected), 'amostras de serviço', flush=True)
    results = probe(os.path.abspath(root), selected, workers)
    more = complement(data, formats, selected, results)
    for label, probes in probe(os.path.abspath(root), more, workers).items():
        results[label].extend(probes)
    publish(data, counts, results, DOCS / 'cobertura-extensoes.csv')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path, help='Raiz local autorizada')
    parser.add_argument('local', type=Path, help='Inventário local original, sem anonimização')
    parser.add_argument('--workers', type=int, default=4, choices=range(1, 9))
    args = parser.parse_args()
    try:
        audit(args.root, scan(args.root, args.local), args.workers)
    except Exception:
        raise SystemExit('Falha no censo. Confira a pasta, o inventário original e o ambiente PHP.')
