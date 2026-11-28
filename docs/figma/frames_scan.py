import json, re, io, sys
sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding='utf-8')
d = json.load(open('figma_full.json', encoding='utf-8'))
kw = re.compile(r'إعدادات|حسابي|بيانات الحساب|بيانات المغسلة|طرق الدفع|عناوين|لغة التطبيق|الأسئلة الشائعة|الشروط|سياسات|نقاط المكافئة|المكافآت|إشعارات|تسجيل الخروج|توثيق|الدفع|حساب')

def texts(n, acc):
    if n.get('type')=='TEXT': acc.append(n.get('characters',''))
    for c in n.get('children') or []: texts(c, acc)
    return acc

for page in d['document']['children']:
    print('='*25, page['name'], '='*25)
    for f in page.get('children') or []:
        if f.get('type') not in ('FRAME','SECTION'): continue
        t = ' | '.join(texts(f, []))
        hits = sorted(set(kw.findall(t)))
        if hits:
            print(f"{f['name']}  [{f['id']}]  hits={hits}")
