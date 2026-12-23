from pathlib import Path
import re,json,pdfplumber
from pypdf import PdfReader
from openpyxl import load_workbook
root=Path.cwd()
for name in ['purchases','statement','aging','grni','payments','summary']:
 p=json.loads((root/'storage/app/report-qa'/f'{name}.json').read_text())
 reader=PdfReader(root/'tmp/pdfs/procurement'/f'{name}.pdf')
 text=re.sub(r'\s+',' ',''.join(page.extract_text() or '' for page in reader.pages).replace('\u200b',''))
 assert p['title'] in text
 for row in p['data']:assert re.sub(r'\s+','',row.get('reference','')) in re.sub(r'\s+','',text)
 book=load_workbook(root/'storage/app/report-qa'/f'{name}.xlsx');sheet=book.active
 assert len(sheet._images)==1
 for c,key in enumerate(p['columns'],1):
  if key in p['totals']:assert sheet.cell(7+len(p['data']),c).value==p['totals'][key]
 with pdfplumber.open(root/'tmp/pdfs/procurement'/f'{name}.pdf') as pdf:
  for page in pdf.pages:
   assert all(ch['x0']>=24 and ch['x1']<=page.width-24 for ch in page.chars),(name,'text outside page margins')
 print('PASS',name,'PDF geometry, real references, XLSX logo and totals')
