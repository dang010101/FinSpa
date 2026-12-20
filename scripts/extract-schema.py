"""Công cụ chuyển đổi một lần: đọc migrations, xuất SQL tĩnh; không dùng trong runtime."""
import re, json, sys
from pathlib import Path
source = Path(sys.argv[1])
dest = Path(__file__).resolve().parent.parent / 'database'
dest.mkdir(exist_ok=True)
schema, sql, constraints = {}, [], []
for file in sorted((source/'database/migrations').glob('*.php')):
    text = file.read_text(encoding='utf-8-sig').split('public function down')[0]
    create = re.search(r"Schema::create\('([^']+)'", text)
    if create:
        table = create[1]
        cols, extras = [], []
        schema[table] = {}
        for stmt in re.findall(r'\$table->(.*?);', text, re.S):
            if re.match(r'(engine|charset|collation)\s*=',stmt): continue
            m = re.match(r"(\w+)\((.*?)\)(.*)",stmt,re.S)
            if not m: raise ValueError(stmt)
            kind,args,chain=m.groups()
            strings=re.findall(r"'([^']*)'",args)
            if kind in ('unique','index'):
                name=strings[-1]; fields=strings[:-1]
                extras.append(('UNIQUE KEY' if kind=='unique' else 'KEY')+' `'+name+'` ('+','.join('`'+x+'`' for x in fields)+')')
                continue
            if kind=='foreign':
                ref=re.search(r"references\('([^']+)'\).*?on\('([^']+)'\)",chain,re.S)
                extras.append(f'CONSTRAINT `{strings[1]}` FOREIGN KEY (`{strings[0]}`) REFERENCES `{ref[2]}` (`{ref[1]}`) ON DELETE RESTRICT')
                continue
            col=strings[0]
            numbers=re.findall(r',\s*(\d+)', args)
            types={'bigIncrements':'BIGINT UNSIGNED','foreignId':'BIGINT UNSIGNED','unsignedBigInteger':'BIGINT UNSIGNED','integer':'INT','smallInteger':'SMALLINT','tinyInteger':'TINYINT','boolean':'TINYINT(1)','dateTime':'DATETIME(6)','time':'TIME','date':'DATE','json':'JSON','text':'TEXT','string':f'VARCHAR({numbers[0] if numbers else 255})','char':f'CHAR({numbers[0] if numbers else 255})','decimal':f'DECIMAL({",".join(numbers)})'}
            if kind not in types: raise ValueError(kind)
            typ=types[kind]+(' UNSIGNED' if '->unsigned()' in chain else '')
            null='NULL' if '->nullable()' in chain else 'NOT NULL'
            definition=f'`{col}` {typ} {null}'
            default=re.search(r'->default\((.*?)\)',chain)
            if default: definition+=' DEFAULT '+{'true':'1','false':'0'}.get(default[1],default[1])
            if kind=='bigIncrements': definition+=' AUTO_INCREMENT PRIMARY KEY'
            cols.append(definition)
            schema[table][col]={'type':typ,'nullable':null=='NULL','default':default[1] if default else None,'primary':kind=='bigIncrements'}
            unique=re.search(r"->unique\('([^']+)'\)",chain)
            if unique: extras.append(f'UNIQUE KEY `{unique[1]}` (`{col}`)')
            ref=re.search(r"->constrained\('([^']+)',\s*'([^']+)'\)",chain)
            if ref: extras.append(f'CONSTRAINT `{table}_{col}_foreign` FOREIGN KEY (`{col}`) REFERENCES `{ref[1]}` (`{ref[2]}`) ON DELETE RESTRICT')
        sql.append(f'CREATE TABLE `{table}` (\n  '+',\n  '.join(cols+extras)+'\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;')
    for m in re.finditer(r'DB::statement\((([\'\"])(?:\\.|(?!\2).)*?\2)\);',text,re.S):
        statement=m[1][1:-1].replace('\\\"','"').replace("\\'", "'")
        if '$' not in statement: constraints.append(statement+';')
    if 'private const FLAGS' in text:
        flags=text.split('private const FLAGS')[1].split('];')[0]
        for table,col in re.findall(r"'([^']+)'\s*=>\s*'([^']+)'", flags):
            constraints.append(f'ALTER TABLE {table} ADD CONSTRAINT chk_{table}_boolean CHECK ({col} IN (0,1));')
assert len(schema)==24, len(schema)
(dest/'schema.sql').write_text('-- FinSpa PHP thuần / schema v1 / MySQL 8.4 InnoDB\n-- Chỉ import vào DB đích rỗng; không DROP/USE/tắt FK/CHECK.\nSET NAMES utf8mb4;\nSET time_zone = \'+00:00\';\n\n'+'\n\n'.join(sql+constraints)+'\n', encoding='utf-8')
(dest/'schema.json').write_text(json.dumps(schema,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(f'{len(schema)} tables, {sum(map(len,schema.values()))} columns including timestamps; {len(constraints)} additional constraints/indexes')
