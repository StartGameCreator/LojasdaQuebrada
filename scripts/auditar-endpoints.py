# Uso (na raiz do projeto): python3 scripts/auditar-endpoints.py   (analise estatica; falsos positivos: prefixo erp aninhado e reports/{kind})
import re,glob,sys
# --- rotas do Laravel (método, prefixo, uri) ---
src=open('routes/api.php').read()
routes=[]  # (methods, uri regex)
prefix_stack=[]
for line in src.split('\n'):
    m=re.search(r"->prefix\('(\w+)'\)->group",line)
    if m: prefix_stack.append(m.group(1))
    if re.match(r"^\s{4}\}\);",line) or re.match(r"^    \}\);",line): pass
    r=re.search(r"Route::(get|post|put|patch|delete|match)\((?:\[([^\]]*)\],\s*)?'([^']*)'",line)
    if r:
        verb=r.group(1); 
        methods=[x.strip().strip("'").upper() for x in r.group(2).split(',')] if verb=='match' else [verb.upper()]
        uri=r.group(3)
        # prefixo 'seller'/'admin': o bloco atual é o último aberto e ainda não fechado (8 espaços de indent = dentro de grupo)
        indent=len(line)-len(line.lstrip())
        routes.append((methods,uri,indent,line.strip()))
# decide prefixo pelo bloco: linhas com indent>=8 depois de "prefix('seller')" até o fechamento "    });"
cur=None; final=[]
for line in src.split('\n'):
    m=re.search(r"->prefix\('(\w+)'\)->group",line)
    if m: cur=m.group(1); continue
    if re.match(r"^    \}\);",line): cur=None
    r=re.search(r"Route::(get|post|put|patch|delete|match)\((?:\[([^\]]*)\],\s*)?'([^']*)'",line)
    if r:
        verb=r.group(1)
        methods=[x.strip().strip("'").upper() for x in r.group(2).split(',')] if verb=='match' else [verb.upper()]
        uri=r.group(3)
        if cur: uri='/'+cur+uri
        final.append((methods,uri))
def rx(uri): return re.compile('^'+re.sub(r'\{[^}]+\}','[^/]+',uri)+'$')
rts=[(m,rx(u),u) for m,u in final]
print(len(rts),'rotas lidas')
# --- chamadas do frontend ---
bad=[]
calls=0
for f in glob.glob('frontend/src/**/*.ts*',recursive=True):
    s=open(f).read()
    for m in re.finditer(r"api\.(get|post|put|patch|delete)(?:<[^>]*>)?\(\s*([`'\"])(.*?)\2",s):
        verb=m.group(1).upper(); path=m.group(3); calls+=1
        path=re.sub(r"\$\{[^}]+\}","1",path).split('?')[0]
        ok=any(verb in ms and r.match(path) for ms,r,_ in rts)
        if not ok: bad.append((f.replace('frontend/src/',''),verb,path))
    for m in re.finditer(r"downloadFile\(\s*([`'\"])(.*?)\1",s):
        path=re.sub(r"\$\{[^}]+\}","1",m.group(2)).split('?')[0]; calls+=1
        if not any('GET' in ms and r.match(path) for ms,r,_ in rts) and not any('POST' in ms and r.match(path) for ms,r,_ in rts): bad.append((f,'GET*',path))
print(calls,'chamadas do frontend conferidas')
for b in bad: print('SEM ROTA:',b)
if not bad: print('todas as chamadas têm rota correspondente')
