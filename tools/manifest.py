#!/usr/bin/env python3
"""manifest.json = version + sha256 of every file that ships in the release zip (git archive).

  python3 tools/manifest.py           write manifest.json from the committed, exported files
  python3 tools/manifest.py check DIR compare an unpacked plugin folder with its manifest.json
"""
import hashlib, json, os, re, subprocess, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def git(*args):
    return subprocess.run(['git', '-C', ROOT, *args], check=True, capture_output=True, text=True).stdout


def main_file():
    return next(f for f in os.listdir(ROOT) if re.fullmatch(r'splet99-[a-z]+\.php', f))


def version(path):
    m = re.search(r'^\s*\*\s*Version:\s*(\S+)', open(path, encoding='utf-8').read(), re.M)
    return m.group(1) if m else ''


def sha(path):
    return hashlib.sha256(open(path, 'rb').read()).hexdigest()


def write():
    files = [f for f in git('ls-files', '-z').split('\0') if f and f != 'manifest.json']
    attrs = git('check-attr', 'export-ignore', '--', *files).splitlines()
    ignored = {line.split(': ')[0] for line in attrs if line.endswith(': set')}
    shipped = sorted(f for f in files if f not in ignored and not any(f.startswith(i + '/') for i in ignored))
    data = {'version': version(os.path.join(ROOT, main_file())), 'files': {f: sha(os.path.join(ROOT, f)) for f in shipped}}
    with open(os.path.join(ROOT, 'manifest.json'), 'w') as fh:
        json.dump(data, fh, indent=1, sort_keys=True)
        fh.write('\n')
    print(f"manifest.json: {data['version']}, {len(shipped)} files")


def check(folder):
    data = json.load(open(os.path.join(folder, 'manifest.json')))
    bad = []
    for rel, digest in data['files'].items():
        p = os.path.join(folder, rel)
        if not os.path.isfile(p):
            bad.append('missing ' + rel)
        elif sha(p) != digest:
            bad.append('changed ' + rel)
    for base, _, names in os.walk(folder):
        for n in names:
            rel = os.path.relpath(os.path.join(base, n), folder)
            if rel != 'manifest.json' and rel not in data['files']:
                bad.append('extra ' + rel)
    main = next(f for f in os.listdir(folder) if re.fullmatch(r'splet99-[a-z]+\.php', f))
    if version(os.path.join(folder, main)) != data['version']:
        bad.append('version in ' + main + ' is not ' + data['version'])
    print('\n'.join(bad) if bad else f"OK: {folder} matches manifest {data['version']}")
    return 1 if bad else 0


if __name__ == '__main__':
    sys.exit(check(sys.argv[2]) if sys.argv[1:2] == ['check'] else write())
