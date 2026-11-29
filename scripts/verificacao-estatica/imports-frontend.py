import re,os,glob
bad=0
for f in glob.glob('frontend/src/**/*.ts*',recursive=True):
    for m in re.finditer(r"from\s+'(\.[^']+)'",open(f).read()):
        b=os.path.normpath(os.path.join(os.path.dirname(f),m.group(1)))
        if not any(os.path.exists(b+e) for e in ['','.ts','.tsx','/index.ts','/index.tsx','.css']): print('FALTA',f,m.group(1)); bad+=1
print('imports relativos quebrados:',bad); raise SystemExit(1 if bad else 0)
