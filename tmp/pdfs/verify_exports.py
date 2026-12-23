import json,re
from pathlib import Path
from pypdf import PdfReader
from openpyxl import load_workbook
root=Path.cwd()
for name in ['purchases','statement','aging','grni','payments','summary']:
    payload=json.loads((root/'storage/app/report-qa'/f'{name}.json').read_text())
    reader=PdfReader(root/'tmp/pdfs/procurement'/f'{name}.pdf')
    text=' '.join((page.extract_text() or '') for page in reader.pages)
    normalized=re.sub(r'\s+',' ',text)
    assert payload['title'] in normalized,(name,'PDF title missing')
    assert 'DR. SUMAIT HOSPITAL' in normalized,(name,'PDF branding missing')
    assert 'Accounting Reconciliation' in normalized,(name,'PDF reconciliation missing')
    assert abs(float(reader.pages[0].mediabox.width)-841.89)<1
    for row in payload['data']:
        assert row.get('reference','') in normalized,(name,'PDF reference missing')
    book=load_workbook(root/'storage/app/report-qa'/f'{name}.xlsx')
    sheet=book.active
    assert len(sheet._images)==1,(name,'XLSX logo missing')
    keys=list(payload['columns'])
    assert [sheet.cell(6,c+1).value for c in range(len(keys))]==list(payload['columns'].values())
    for r,row in enumerate(payload['data'],7):
        for c,key in enumerate(keys,1):
            expected='' if row.get(key) is None else str(row.get(key,''))
            assert str(sheet.cell(r,c).value or '')==expected,(name,r,key)
    for c,key in enumerate(keys,1):
        if key in payload['totals']:
            assert sheet.cell(7+len(payload['data']),c).value==payload['totals'][key]
    print(f'PASS {name}: PDF {len(reader.pages)} page(s), XLSX logo/headers/rows/totals match filtered data')
stress=PdfReader(root/'tmp/pdfs/procurement/pagination-layout.pdf')
assert len(stress.pages)>1
for page in stress.pages:
    assert 'Page ' in (page.extract_text() or '')
print('PASS multipage PDF:',len(stress.pages),'pages')
