"""Chuyển template một lần sang PHP đọc được; không có compiler ở runtime."""
import re, sys
from pathlib import Path
source=Path(sys.argv[1])/'resources/views'
dest=Path(__file__).resolve().parent.parent/'views'
counter=0
def balanced(s,start):
    depth=0;quote=None;escape=False
    for i in range(start,len(s)):
        c=s[i]
        if escape:escape=False;continue
        if c=='\\' and quote:escape=True;continue
        if quote:
            if c==quote:quote=None
        elif c in '\"\'':quote=c
        elif c=='(':depth+=1
        elif c==')':
            depth-=1
            if depth==0:return s[start+1:i],i+1
    raise ValueError(s[start:start+100])
def splitargs(s):
    depth=0;quote=None;esc=False
    for i,c in enumerate(s):
        if esc:esc=False;continue
        if c=='\\' and quote:esc=True;continue
        if quote:
            if c==quote:quote=None
        elif c in '\"\'':quote=c
        elif c in '([':depth+=1
        elif c in ')]':depth-=1
        elif c==',' and depth==0:return s[:i],s[i+1:]
    return s,None
def component(m):
    name,raw=m.groups();attrs=[]
    for a in re.finditer(r'(:?[\w-]+)(?:="([^"]*)")?',raw):
        k,v=a.groups();dynamic=k.startswith(':');k=k.lstrip(':')
        if v is None:v='true'
        elif not dynamic:v=repr(v)
        attrs.append(repr(k)+'=>'+v)
    return "<?php component("+repr(name)+", ["+','.join(attrs)+"]); ?>"
for file in source.rglob('*.blade.php'):
    s=file.read_text(encoding='utf-8-sig')
    s=re.sub(r'\{\{--.*?--\}\}','',s,flags=re.S)
    s=re.sub(r'<x-([\w-]+)((?:[^"<>]|"[^"]*")*)\s*/>',component,s)
    s=s.replace('\\Carbon\\CarbonImmutable','\\App\\Support\\Time').replace('\\Illuminate\\Support\\Str::uuid()','uuid()')
    s=re.sub(r'\{!!\s*(.*?)\s*!!\}',r'<?= \1 ?>',s,flags=re.S)
    # JSON, pagination, component attributes are already trusted HTML producers.
    s=re.sub(r'\{\{\s*(.*?)\s*\}\}',lambda m:'<?= '+m[1]+' ?>' if '->links(' in m[1] or '$attributes->class(' in m[1] else '<?= e('+m[1]+') ?>',s,flags=re.S)
    out=[];i=0;loops=[];forelse=[];layout=False
    while i<len(s):
        m=re.search(r'@(extends|section|endsection|yield|stack|vite|include|php|endphp|props|foreach|endforeach|forelse|endforelse|empty|elseif|endif|if|else|switch|endswitch|case|default|break|continue|csrf|selected|checked|disabled|readonly|json|error|enderror)\b',s[i:])
        if not m:out.append(s[i:]);break
        a=i+m.start();b=i+m.end();name=m[1];out.append(s[i:a]);j=b
        while j<len(s) and s[j] in ' \t':j+=1
        expr=None
        if j<len(s) and s[j]=='(' and name not in ['else','empty','break','continue','csrf']:
            expr,b=balanced(s,j)
        if name=='extends':out.append('<?php $layout='+expr+'; ?>');layout=True
        elif name=='section':
            key,value=splitargs(expr)
            out.append('<?php $sections['+key+']='+value+'; ?>' if value is not None else '<?php ob_start(); ?>')
        elif name=='endsection':out.append("<?php $sections['content']=ob_get_clean(); ?>")
        elif name=='yield':
            key,value=splitargs(expr);out.append('<?= $sections['+key+'] ?? '+(value or "''")+' ?>')
        elif name=='stack':pass
        elif name=='vite':out.append('<?= frontend_assets() ?>')
        elif name=='include':out.append('<?php partial('+expr+', get_defined_vars()); ?>')
        elif name=='props':out.append('<?php extract('+expr+', EXTR_SKIP); ?>')
        elif name=='php':out.append('<?php '+(expr+'; ?>' if expr is not None else ''))
        elif name=='endphp':out.append('?>')
        elif name in ['if','elseif','switch','case']:
            out.append('<?php '+name+(' '+expr+':' if name=='case' else '('+expr+'):')+' ?>')
        elif name=='else':out.append('<?php else: ?>')
        elif name=='default':out.append('<?php default: ?>')
        elif name in ['endif','endswitch','break','continue']:out.append('<?php '+name+'; ?>')
        elif name=='foreach' or name=='forelse':
            counter+=1;ident=counter;loops.append(ident)
            pre=f'$parentLoop{ident}=$loop??null; $index{ident}=-1; '
            if name=='forelse':pre+=f'$empty{ident}=true; ';forelse.append(ident)
            inside=f'$loop=(object)["index"=>++$index{ident}]; '
            if name=='forelse':inside+=f'$empty{ident}=false; '
            out.append('<?php '+pre+'foreach('+expr+'): '+inside+'?>')
        elif name=='endforeach':
            ident=loops.pop();out.append(f'<?php endforeach; $loop=$parentLoop{ident}; ?>')
        elif name=='empty':
            ident=forelse[-1];loops.pop();out.append(f'<?php endforeach; $loop=$parentLoop{ident}; if($empty{ident}): ?>')
        elif name=='endforelse':forelse.pop();out.append('<?php endif; ?>')
        elif name=='csrf':out.append('<?= csrf_field() ?>')
        elif name in ['selected','checked','disabled','readonly']:out.append('<?= ('+expr+') ? '+repr(name)+' : "" ?>')
        elif name=='json':out.append('<?= json_html('+expr+') ?>')
        elif name=='error':out.append('<?php if($errors->has('+expr+')): $message=$errors->first('+expr+'); ?>')
        elif name=='enderror':out.append('<?php endif; ?>')
        i=b
    result=''.join(out)
    result=re.sub(r'(<\?php switch\(.*?\):) \?>\s*<\?php (case|default)',r'\1 \2',result,flags=re.S)
    result=result.replace('app(\\App\\Policies\\OperationsPolicy::class)', '(new \\App\\Policies\\OperationsPolicy())')
    result=result.replace('\\Illuminate\\Support\\Str::limit(', 'text_limit(')
    result=result.replace('collect(', 'view_list(')
    roles={'QUAN_LY':'quan_ly','KY_THUAT':'ky_thuat','LE_TAN':'le_tan','KE_TOAN':'ke_toan'}
    for key,value in roles.items():result=result.replace('\\App\\Models\\NhanVien::ROLE_'+key,repr(value))
    result=result.replace('\\App\\Models\\NhanVien::ROLE_LABELS','\\App\\Support\\RoleMatrix::LABELS')
    if layout:result+='\n<?php partial($layout, [], get_defined_vars()); ?>\n'
    path=dest/file.relative_to(source).with_name(file.name.replace('.blade.php','.php'));path.parent.mkdir(parents=True,exist_ok=True);path.write_text(result,encoding='utf-8')
print('Converted',len(list(dest.rglob('*.php'))),'PHP templates')
