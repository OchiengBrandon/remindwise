#!/usr/bin/env python3
"""Adds UI strings to lang/en.json and lang/sw.json from a JSON object {english: swahili} on stdin (dev helper)."""
import json, sys, pathlib
root = pathlib.Path(__file__).resolve().parent.parent
pairs = json.load(sys.stdin)
for name, swahili in (('en', False), ('sw', True)):
    path = root / f'lang/{name}.json'
    data = json.load(open(path))
    for en, sw in pairs.items():
        data.setdefault(en, sw if swahili else en)
    path.write_text(json.dumps(data, ensure_ascii=False, indent=4) + '\n')
print(f'{len(pairs)} strings')
