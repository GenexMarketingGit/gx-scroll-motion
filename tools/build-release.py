#!/usr/bin/env python3
"""Build only source-controlled runtime files on the package allowlist."""
import datetime, json, pathlib, re, subprocess, sys, zipfile
root=pathlib.Path(__file__).resolve().parents[1]
cfg=json.loads((root/'tools'/'release-config.json').read_text())
v=sys.argv[1] if len(sys.argv)>1 else ''
if not re.fullmatch(r'\d+\.\d+\.\d+',v): sys.exit('invalid version')
main=(root/cfg['main']).read_text()
def header(key):
    m=re.search(r'^\s*\*\s*'+re.escape(key)+r':\s*([^\r\n]+)$',main,re.M)
    return m[1].strip() if m else ''
if header('Version')!=v: sys.exit('version does not match plugin header')
if header('Update URI')!='https://github.com/'+cfg['repo']: sys.exit('Update URI does not match release repository')
notes=(root/'CHANGELOG.md').read_text()
m=re.search(r'^## '+re.escape(v)+r'\n(.*?)(?=^## |\Z)',notes,re.M|re.S)
changes=re.findall(r'^- (.+)$',m[1],re.M) if m else []
if not changes: sys.exit('changelog missing for '+v)
tracked=subprocess.check_output(['git','ls-files','-z'],cwd=root).decode().split('\0')
allow=cfg['roots']
paths=[p for p in tracked if p and any(p==k or p.startswith(k+'/') for k in allow) and pathlib.PurePath(p).name not in {'.DS_Store','.source'}]
if cfg['main'] not in paths or 'includes/class-gx-github-updates.php' not in paths: sys.exit('incomplete package')
allowed_suffix={'.php','.js','.css','.txt','.md','.png','.jpg','.jpeg','.svg','.gif','.webp','.pot','.po','.mo','.json','.html','.woff2','.woff',''}
# No private keys, source checkout data, logs, local settings, or arbitrary binaries.
for p in paths:
    f=root/p
    if not f.is_file() or f.is_symlink() or pathlib.PurePath(p).suffix.lower() not in allowed_suffix or any(part.startswith('.') for part in pathlib.PurePath(p).parts):
        sys.exit('unexpected runtime file '+p)
    if f.suffix.lower()=='.php': subprocess.run(['php','-l',str(f)],check=True,stdout=subprocess.DEVNULL)
    if f.suffix.lower() in {'.php','.js','.json','.md','.txt','.css','.html'}:
        b=f.read_bytes()
        secrets=[rb'-----BEGIN (?:RSA |OPENSSH |EC )?PRIVATE KEY-----',rb'(?:AKIA|ASIA)[A-Z0-9]{16}',rb'gh[opusr]_[A-Za-z0-9]{30,}',rb'sk-(?:proj-)?[A-Za-z0-9_-]{30,}',rb'AIza[0-9A-Za-z_-]{35}',rb'AC[0-9a-fA-F]{32}',rb'SK[0-9a-fA-F]{32}']
        if any(re.search(pat,b) for pat in secrets): sys.exit('potential credential in '+p)
dist=root/'dist';dist.mkdir(exist_ok=True)
archive=dist/(cfg['slug']+'.zip')
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED,compresslevel=9) as z:
    for p in sorted(paths):
        z.write(root/p,cfg['slug']+'/'+p)
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    assert all(p.startswith(cfg['slug']+'/') for p in z.namelist())
metadata={'version':v,'requires':header('Requires at least'),'requires_php':header('Requires PHP'),'tested':header('Tested up to'),'released':datetime.date.today().isoformat(),'changes':changes}
(dist/'update.json').write_text(json.dumps(metadata,indent=2)+'\n')
(dist/'notes.md').write_text('\n'.join('- '+c for c in changes)+'\n')
print(f'Built {archive.name}: {len(paths)} files; validated ZIP and PHP syntax')
