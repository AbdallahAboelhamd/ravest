import json, sys, io
sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding='utf-8')
d = json.load(open('figma_full.json', encoding='utf-8'))
targets = {
 'User App UI': ['بيانات الحساب','خدمة العملاء','نقاط المكافئة','طرق الدفع','عناوين العميل','بيانات المغسلة'],
 'Driver App UI': ['الصفحة الؤئيسية'],
 'Laundry App UI': ['الصفحة الؤئيسية','Home Page'],
}
def texts(n,a):
    if n.get('type')=='TEXT': a.append(n.get('characters',''))
    for c in n.get('children') or []: texts(c,a)
    return a
def find_all(n,name,out):
    if n.get('name')==name and n.get('type')=='FRAME': out.append(n)
    for c in n.get('children') or []: find_all(c,name,out)
for page in d['document']['children']:
    if page['name'] not in targets: continue
    print('#'*30, page['name'])
    for want in targets[page['name']]:
        found=[]; find_all(page,want,found)
        for i,f in enumerate(found):
            t=[x for x in texts(f,[]) if x.strip()]
            print(f"\n--- {f['name']} [{f['id']}] ({len(t)} texts) ---")
            print(' | '.join(t))
