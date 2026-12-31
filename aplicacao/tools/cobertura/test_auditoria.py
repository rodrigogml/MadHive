"""Ensaios com um inventário sintético. Não dependem da raiz do levantamento."""

import csv
import json
import os
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import auditar
import censo


class CoverageTest(unittest.TestCase):
    def test_service_receives_only_relative_names_over_stdin(self):
        root = os.path.abspath('test-project')
        path = os.path.join(root, 'folder', 'example.log')
        result = subprocess.CompletedProcess('php', 0, stdout='text\n')
        with patch('auditar.subprocess.run', return_value=result) as call:
            chosen = {('.log', 'Texto'): (0, 7, path, 'text')}
            outcome = auditar.probe(root, chosen, workers=2)
            self.assertEqual(outcome['.log'], [('Texto', 0, 'text', 'text')])
            self.assertNotIn('example.log', str(call.call_args.args))
            self.assertEqual(json.loads(call.call_args.kwargs['input']), [['folder/example.log', 'text']])
            with self.assertRaises(ValueError):
                auditar.batch(root, [(0, 7, os.path.join(root, '..', 'other.log'), 'text')])
            result.stdout = 'text\nextra\n'
            with self.assertRaises(RuntimeError):
                auditar.batch(root, list(chosen.values()))

    def test_fallback_does_not_duplicate_the_sample(self):
        counts = censo.Counter({'Específico': 3, 'Específico fora': 1})
        row = auditar.row('.zip', 3, counts, [('Específico', 0, 'archive', '415/binary')])
        self.assertEqual(row[-3], 1)
        self.assertIn('415 → Hexadecimal', row[-2])
        self.assertEqual(row[-1], 'Com alternativa hexadecimal')
        failed = auditar.row('.zip', 3, counts, [('Específico', 0, 'archive', 'conteúdo privado')])
        self.assertNotIn('privado', str(failed))
        self.assertEqual(failed[-1], 'Verificar falha')
        samples = {('.zip', 'zip', False, 'zip', 1): [(0, 7, 'a.zip'), (1, 4096, 'b.zip')]}
        slot = ('.zip', 'Específico')
        original = {slot: (0, 7, 'a.zip', 'archive')}
        results = {'.zip': [('Específico', 0, 'archive', '415/binary')]}
        alternative = auditar.complement((None,) * 5 + (samples,), auditar.catalog(), original, results)
        self.assertEqual(alternative[slot], (1, 4096, 'b.zip', 'archive'))

    def test_rules(self):
        rules = censo.Rules()
        for name in ('.env.example', 'x.pem.bak', 'x.key.txt', 'id_ed25519', 'credentials.json', 'x-api-key.yml'):
            self.assertTrue(rules.restricted(name), name)
        for name in ('tokens.css', 'README', 'x.pdf', 'app.log.5'):
            self.assertFalse(rules.restricted(name), name)

    def test_header(self):
        self.assertEqual(censo.signature(b'', 0), 'empty')
        self.assertEqual(censo.signature(b'', 12), 'error')
        self.assertEqual(censo.signature(b'a\x00b', 3), 'binary')
        self.assertEqual(censo.signature(b'a\xc3', 3), 'text')
        self.assertEqual(censo.signature(b'a\xc3', 2), 'other')
        self.assertEqual(censo.signature(b'\xff\xfea\x00', 4), 'bom')
        self.assertEqual(censo.signature(b'RIFF1234WEBP', 12), 'webp')
        self.assertEqual(censo.signature(b'PK\x03\x04', 4), 'zip')
        self.assertEqual(censo.signature(b'SQLite format 3\0', 16), 'sqlite')

    def test_mixed_extensions_use_the_automatic_reader_even_for_unknown_bytes(self):
        formats = auditar.catalog()
        for ext, signature, bucket, expected in [
            ('dat', 'pdf', 50, 'Específico'), ('model', 'png', 5, 'Específico'),
            ('body', 'text', 1, 'Texto'), ('cache', 'zip', 128, 'Específico'),
            ('pth', 'binary', 1, 'Hexadecimal'), ('nib', 'mp4', 128, 'Hexadecimal'),
            ('tmp', 'empty', 1, 'Vazio'), ('tmp', 'text', 5, 'Parcial'),
        ]:
            self.assertEqual(auditar.grade(('.' + ext, ext, False, signature, bucket), formats), (expected, 'auto'))
        self.assertEqual(auditar.grade(('.cache', 'cache', True, 'text', 1), formats), ('Texto', 'text'))

    def test_extensionless_and_previously_manual_binaries(self):
        formats = auditar.catalog()
        for label, ext, named, head, expected in [
            ('(sem extensão)', '', False, 'sqlite', ('Específico', 'auto')),
            ('(sem extensão)', 'avulso', False, 'text', ('Texto', 'auto')),
            ('(sem extensão)', 'gitignore', True, 'text', ('Texto', 'text')),
            ('(sem extensão)', '', False, 'restricted', ('Restrito', None)),
            ('.sav', 'sav', False, 'binary', ('Hexadecimal', 'auto')),
            ('.uniqueid46', 'uniqueid46', False, 'zip', ('Específico', 'auto')),
            ('.uniqueid47', 'uniqueid47', False, 'binary', ('Hexadecimal', 'hex')),
        ]:
            self.assertEqual(auditar.grade((label, ext, named, head, 1), formats), expected)

    def test_grades(self):
        formats = auditar.catalog()
        for ext, kind, bucket, expected in [
            ('md', 'text', 1, 'Específico'), ('md', 'text', 2, 'Parcial'),
            ('txt', 'text', 2, 'Texto'), ('txt', 'text', 5, 'Parcial'),
            ('txt', 'bom', 1, 'Hexadecimal'),
            ('png', 'jpeg', 1, 'Hexadecimal'), ('jpg', 'jpeg', 5, 'Específico'),
            ('png', 'png', 50, 'Hexadecimal'), ('xlsx', 'zip', 128, 'Específico'),
            ('jar', 'zip', 129, 'Hexadecimal'), ('db', 'sqlite', 128, 'Específico'),
            ('abc', 'binary', 1, 'Hexadecimal'), ('abc', 'text', 1, 'Texto'),
            ('exe', 'text', 1, 'Hexadecimal'), ('py', 'error', 1, 'Erro'),
            ('env', 'restricted', 1, 'Restrito'), ('ts', 'empty', 1, 'Vazio'),
            ('worktree', 'precaution', 1, 'Precaução'),
        ]:
            actual, _ = auditar.grade(('.' + ext, ext, False, kind, bucket), formats)
            self.assertEqual(actual, expected, (ext, kind))
        self.assertEqual(auditar.grade(('(ponto final)', '', False, 'text', 1), formats), ('Nome inválido', None))

    def test_private_aliases_folders_and_no_content_leak(self):
        with tempfile.TemporaryDirectory() as tmp, patch('censo.DOCS', Path(tmp)), patch('auditar.DOCS', Path(tmp)):
            base = Path(tmp)
            public = base / 'inventario-extensoes.csv'
            private = base / 'local.csv'
            public.write_text('Extensão,Arquivos\n[sufixo local 1],2\n(sem extensão),1\n.txt,1\n', encoding='utf-8')
            private.write_text(public.read_text(encoding='utf-8').replace('[sufixo local 1]', '.anonimo'), encoding='utf-8')
            with self.assertRaises(ValueError):
                censo.inventory(public)
            root = base / 'projeto'
            hidden = root / 'build' / 'vendor' / '.git'
            hidden.mkdir(parents=True)
            (root / 'a.anonimo').write_bytes(b'\0' * 5000)
            (hidden / 'b.anonimo').write_bytes(b'\0')
            (root / '.env').write_bytes(b'confidencial')
            (root / 'guia.txt').write_bytes(b'guia')
            (root / 'extra.outrosufixo').write_bytes(b'\0')
            try:
                (root / 'vinculo').symlink_to(hidden, target_is_directory=True)
            except OSError:
                pass
            data = censo.scan(root, private)
            self.assertEqual(data[3]['read'], censo.PROBE + 6)
            self.assertEqual(data[3]['partial'], 1)
            counts, samples = auditar.select(data, auditar.catalog())
            self.assertEqual(sum(data[4].values()), 5)
            self.assertEqual(counts['(sem extensão)']['Restrito'], 1)
            slot = ('[sufixo local 1]', 'Hexadecimal')
            self.assertEqual(counts[slot[0]][slot[1]], 2)
            self.assertEqual(counts[slot[0]][slot[1] + ' fora'], 1)
            self.assertEqual(samples[slot][0], 0)
            self.assertEqual(len(samples), 3)
            report = base / 'resultado.csv'
            results = {slot[0]: [(slot[1], 0, 'hex', 'binary')], '.txt': [('Texto', 0, 'text', 'text')]}
            auditar.publish(data, counts, results, report)
            contents = report.read_text(encoding='utf-8')
            for secret in ('anonimo', 'outrosufixo', 'confidencial', 'guia', str(root)):
                self.assertNotIn(secret, contents)
            self.assertEqual(sum(int(row['Atual']) for row in csv.DictReader(contents.splitlines())), 5)


if __name__ == '__main__':
    unittest.main()
