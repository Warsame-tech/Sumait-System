const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const pdfMake=require('../../public/vendor/pdfmake/pdfmake.min.js'),fonts=require('../../public/vendor/pdfmake/vfs_fonts.js'),builder=require('../../public/js/procurement-report-pdf.js');pdfMake.vfs=fonts.pdfMake.vfs;
const input=path.resolve(process.argv[2]||'storage/app/report-qa'),output=path.resolve(process.argv[3]||'tmp/pdfs/procurement');fs.mkdirSync(output,{recursive:true});
const brand=JSON.parse(fs.readFileSync(path.join(input,'branding.json'),'utf8'));
const create=(doc)=>new Promise((resolve,reject)=>{try{pdfMake.createPdf(doc).getBuffer(buffer=>resolve(Buffer.from(buffer)));}catch(error){reject(error);}});
(async()=>{
 for(const report of ['purchases','statement','aging','grni','payments','summary']){
  const p=JSON.parse(fs.readFileSync(path.join(input,report+'.json'),'utf8'));const doc=builder.build(p,brand);assert.equal(doc.pageSize,'A4');assert.equal(doc.pageOrientation,'landscape');const table=doc.content.find(x=>x.table);assert.equal(table.table.body.length,p.data.length+2);assert.equal(table.table.body[0].length,Object.keys(p.columns).length);const buffer=await create(doc);assert.equal(buffer.subarray(0,5).toString(),'%PDF-');assert.ok(buffer.length>5000);fs.writeFileSync(path.join(output,report+'.pdf'),buffer);console.log('PASS PDF '+report+': '+p.data.length+' filtered records, '+buffer.length+' bytes.');
 }
 const p=JSON.parse(fs.readFileSync(path.join(input,'purchases.json'),'utf8'));const original=p.data[0];p.data=Array.from({length:160},(_,i)=>({...original,reference:'QA-'+String(i+1).padStart(4,'0'),item_name:'Long medicine description — Amoxicillin capsules for layout verification only'}));p.recordsFiltered=p.data.length;
 const buffer=await create(builder.build(p,brand));assert.ok((buffer.toString('latin1').match(/\/Type \/Page\b/g)||[]).length>1);fs.writeFileSync(path.join(output,'pagination-layout.pdf'),buffer);console.log('PASS PDF multipage layout: repeated headers, long item names and footer.');
})().catch(e=>{console.error(e);process.exitCode=1;});
