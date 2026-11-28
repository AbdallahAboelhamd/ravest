import json, re
d = json.load(open('figma_full.json'))
keywords = re.compile(r'settings|إعدادات|setting|profile|حسابي|account|تعديل|حساب', re.I)

def walk(node, page, ancestors):
    name = node.get('name','')
    path = ancestors + [name]
    if node.get('type') == 'TEXT':
        chars = node.get('characters','')
        if keywords.search(chars):
            yield (page, ' > '.join(path[-4:]), chars[:80])
    for c in node.get('children', []) or []:
        yield from walk(c, page, path)

for page in d['document']['children']:
    print('='*20, page['name'], '='*20)
    seen = set()
    for page_name, path, text in walk(page, page['name'], []):
        key = (path, text)
        if key in seen: continue
        seen.add(key)
        print(f"{path}  =>  {text!r}")
