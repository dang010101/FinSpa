"""Outil de migration ponctuel. Produit du SQL PDO lisible, aucun builder au runtime."""
import re,sys
from pathlib import Path
source=Path(sys.argv[1]); dest=Path(__file__).resolve().parent.parent
def quote(s): return "'"+s.replace('\\','\\\\').replace("'","\\'")+"'"
def args(s):
 out=[];start=0;level=0;q=None;esc=False
 for i,c in enumerate(s):
  if esc:esc=False;continue
  if q:
   if c=='\\':esc=True
   elif c==q:q=None
  elif c in "'\"":q=c
  elif c in '([{':level+=1
  elif c in ')]}':level-=1
  elif c==',' and level==0:out.append(s[start:i].strip());start=i+1
 out.append(s[start:].strip());return out
def balanced(s,i):
 level=0;q=None;esc=False
 for j in range(i,len(s)):
  c=s[j]
  if esc:esc=False;continue
  if q:
   if c=='\\':esc=True
   elif c==q:q=None
  elif c in "'\"":q=c
  elif c=='(':level+=1
  elif c==')':
   level-=1
   if level==0:return s[i+1:j],j+1
 raise ValueError(s[i:])
def chain(s,i):
 calls=[]
 while True:
  m=re.match(r'\s*->(\w+)\s*\(',s[i:])
  if not m:break
  name=m[1];p=i+m.end()-1;a,i=balanced(s,p);calls.append((name,args(a) if a.strip() else []))
 return calls,i
def lit(s):
 if len(s)>1 and s[0] in "'\"" and s[-1]==s[0]:return s[1:-1]
 raise ValueError('Expected static SQL identifier: '+s)
def cat(parts):
 merged=[]
 for x in parts:
  if isinstance(x,str) and merged and isinstance(merged[-1],str):merged[-1]+=x
  elif x!='':merged.append(x)
 return '.'.join(quote(x) if isinstance(x,str) else '('+x[0]+')' for x in merged) or "''"
def params(ps):return '['+', '.join(ps)+']'
def condition(calls):
 parts=[];ps=[]
 for name,a in calls:
  boolean=' OR ' if name.startswith('orWhere') else ' AND '
  name='where'+name[len('orWhere'):] if name.startswith('orWhere') else name
  if name=='when':
   cond,callback=a[:2];inner=callback.split('=>',1)[1].strip();cs,_=chain(inner,inner.find('->'));p,pms=condition(cs)
   if parts:parts.append((f'({cond}) ? '+quote(' AND ')+'.'+cat(p)+" : ''",))
   else:raise ValueError('initial when')
   ps.append('...(('+cond+') ? '+params(pms)+' : [])');continue
  if parts:parts.append(boolean)
  if name=='where' and a[0].startswith('fn'):
   inner=a[0].split('=>',1)[1].strip();cs,_=chain(inner,inner.find('->'));p,pms=condition(cs);parts+=['(',*p,')'];ps+=pms;continue
  col=lit(a[0])
  if name=='whereColumn':parts.append(col+' = '+lit(a[1]));continue
  if name in ['whereNull','whereNotNull']:parts.append(col+(' IS NULL' if name=='whereNull' else ' IS NOT NULL'));continue
  if name in ['whereIn','whereNotIn']:
   operator=' NOT IN (' if name=='whereNotIn' else ' IN (';v=a[1]
   if v.startswith('DB::table('):
    sq,sp,_=query(v,0,subquery=True);parts += [col+operator,*sq,')'];ps+=sp
   else:
    parts += [col+operator,(f'DB::placeholders({v})',),')'];ps.append('...array_values('+v+')')
   continue
  if name!='where':raise ValueError('condition '+str((name,a)))
  op=lit(a[1]) if len(a)==3 else '=';v=a[2] if len(a)==3 else a[1]
  if op not in ['=','!=','>','>=','<','<=','like']:raise ValueError(op)
  parts.append(col+' '+op+' ?');ps.append(v)
 return parts,ps
def query(s,i,subquery=False):
 assert s.startswith('DB::table(',i)
 t,j=balanced(s,i+len('DB::table'));table=lit(t);calls,end=chain(s,j)
 select=['*'];joins=[];conditions=[];orders=[];lock=False;limit=None;terminal=None;selectps=[]
 for name,a in calls:
  if name in ['where','whereIn','whereNotIn','whereNull','whereNotNull','whereColumn','orWhere','orWhereNotNull','when']:conditions.append((name,a))
  elif name in ['join','leftJoin']:joins.append((' LEFT JOIN ' if name=='leftJoin' else ' JOIN ')+lit(a[0])+' ON '+lit(a[1])+' '+lit(a[2])+' '+lit(a[3]))
  elif name=='select':select=[', '.join(lit(x) for x in a)]
  elif name=='selectRaw':select=[lit(a[0])]
  elif name=='selectSub':
   sq,sp,_=query(a[0],0,subquery=True);select += [', (',*sq,') AS '+lit(a[1])];selectps+=sp
  elif name in ['orderBy','orderByDesc']:orders.append(lit(a[0])+(' DESC' if name=='orderByDesc' or len(a)>1 and lit(a[1]).lower()=='desc' else ' ASC'))
  elif name=='lockForUpdate':lock=True
  elif name=='limit':limit=a[0]
  elif name in ['get','first','value','pluck','count','sum','exists','delete','update']:terminal=(name,a);break
  else:raise ValueError('query '+str((name,a)))
 if terminal is None and not subquery:raise ValueError('No terminal '+s[i:end])
 if terminal:
  name,a=terminal
  if name in ['value','pluck']:select=[', '.join(lit(x) for x in a)]
  elif name=='count':select=['COUNT('+ (lit(a[0]) if a else '*') +')']
  elif name=='sum':select=['COALESCE(SUM('+lit(a[0])+'),0)']
  elif name=='exists':select=['1'];limit='1'
  if name in ['first','value']:limit='1'
 else:name='get';a=[]
 if name=='update':
  assert a[0].startswith('[') and a[0].endswith(']'),a
  fields=[];values=[]
  for entry in args(a[0][1:-1]):
   k,v=entry.split('=>',1);fields.append(lit(k.strip())+'=?');values.append(v.strip())
  parts=['UPDATE '+table+' SET '+','.join(fields)];ps=values
 else:parts=['DELETE' if name=='delete' else 'SELECT ',*([] if name=='delete' else select),' FROM '+table,*joins];ps=selectps
 if conditions:
  cond,cp=condition(conditions);parts+=[' WHERE ',*cond];ps+=cp
 if orders:parts.append(' ORDER BY '+', '.join(orders))
 if limit:parts+=[' LIMIT ',(limit,) ]
 if lock:parts.append(' FOR UPDATE')
 if subquery:return parts,ps,end
 sql=cat(parts);p=params(ps)
 result={'get':f'DB::all({sql}, {p})','first':f'DB::one({sql}, {p})','value':f'DB::scalar({sql}, {p})','count':f'(int) DB::scalar({sql}, {p})','sum':f'DB::scalar({sql}, {p})','exists':f'(DB::scalar({sql}, {p}) !== null)','delete':f'DB::execute({sql}, {p})'}.get(name)
 if name=='pluck':result=f'array_column(DB::all({sql}, {p}), {a[0]}'+(', '+a[1] if len(a)>1 else '')+')'
 if name=='update':result=f'DB::execute({sql}, {p})'
 # Terminal only is consumed; remaining collection methods stay for explicit migration below.
 consumed=j
 for method,aa in calls:
  m=re.match(r'\s*->\w+\s*\(',s[consumed:]);_,consumed=balanced(s,consumed+m.end()-1)
  if method==name:break
 return result,consumed
names=['AvailabilityService','BookingService','CardService','CheckoutService','InventoryService','InvoiceVoidService']
for name in names:
 s=(source/f'app/Services/Spa/{name}.php').read_text(encoding='utf-8-sig')
 s=s.replace('use Carbon\\CarbonImmutable as Time;','use App\\Support\\Time;').replace('use Illuminate\\Support\\Facades\\DB;','use App\\Support\\Database as DB;').replace('use Illuminate\\Support\\Str;','use App\\Support\\Random;')
 i=0
 while True:
  start=s.find('DB::table(',i)
  if start<0:break
  replacement,end=query(s,start);s=s[:start]+replacement+s[end:];i=start+len(replacement)
 s=s.replace('Str::random(', 'Random::string(').replace('Str::uuid()', 'uuid()').replace('Str::isUuid(', 'Random::isUuid(')
 # Collections are converted to small array operations, never SQL builders.
 replacements={
  "$shifts->contains(fn ($s) => $this->availability->available($s, $service, $start, $end))":"(bool) array_filter($shifts, fn ($s) => $this->availability->available($s, $service, $start, $end))",
  "$details->pluck('ma_the_lieu_trinh')":"array_column($details, 'ma_the_lieu_trinh')",
  "$details->pluck('ma_chi_tiet_the')":"array_column($details, 'ma_chi_tiet_the')",
  "$appointments->pluck('ma_lich_lam_viec')->filter()":"array_values(array_filter(array_column($appointments, 'ma_lich_lam_viec')))",
  "$appointments->contains('trang_thai', 'in_progress')":"in_array('in_progress', array_column($appointments, 'trang_thai'), true)",
  "$details->isNotEmpty()":"(bool) $details", "$details->count()":"count($details)",
  "$details->contains(fn ($d) => ! $d->dang_hoat_dong || ! $d->danh_muc_active)":"(bool) array_filter($details, fn ($d) => ! $d->dang_hoat_dong || ! $d->danh_muc_active)",
  "$lines->pluck('tien_hang', 'ma_chi_tiet_hoa_don')->all()":"array_column($lines, 'tien_hang', 'ma_chi_tiet_hoa_don')",
  "$lines->isNotEmpty()":"(bool) $lines",
  "$lines->pluck('ma_san_pham')->filter()":"array_values(array_filter(array_column($lines, 'ma_san_pham')))",
  "$lines->pluck('ma_loai_the')->filter()":"array_values(array_filter(array_column($lines, 'ma_loai_the')))",
  "$lines->pluck('ma_dich_vu')->filter()->merge($benefits->pluck('ma_dich_vu'))->unique()":"array_values(array_unique(array_merge(array_filter(array_column($lines, 'ma_dich_vu')), array_column($benefits, 'ma_dich_vu'))))",
  "$shifts->filter()":"array_values(array_filter($shifts))",
  "$usage->pluck('ma_lich_hen')":"array_column($usage, 'ma_lich_hen')",
  "$usage->pluck('ma_su_dung_the')":"array_column($usage, 'ma_su_dung_the')",
  "$lines->contains('loai', 'san_pham')":"in_array('san_pham', array_column($lines, 'loai'), true)",
 }
 for a,b in replacements.items():s=s.replace(a,b)
 (dest/f'app/Services/Spa/{name}.php').write_text(s,encoding='utf-8')
 print(name)
