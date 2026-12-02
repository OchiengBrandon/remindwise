#!/usr/bin/env python3
"""Lists UI strings used through __() / trans_choice() that are missing from lang/en.json (dev helper)."""
import json, re, pathlib, sys
root = pathlib.Path(__file__).resolve().parent.parent
en = json.load(open(root / 'lang/en.json'))
found = []
for path in list((root / 'app').rglob('*.php')) + list((root / 'resources/js').rglob('*.tsx')) + list((root / 'resources/js').rglob('*.ts')):
    if 'routes' in path.parts or 'actions' in path.parts or path.name.endswith('.test.ts') or path.name.endswith('.test.tsx'):
        continue
    for m in re.finditer(r"(?:__|trans_choice)\(\s*'((?:[^'\\]|\\.)*)'", path.read_text()):
        key = m.group(1).replace("\\'", "'")
        if key not in en and key not in found and '${' not in key:
            found.append(key)
json.dump(found, sys.stdout, ensure_ascii=False, indent=1)
